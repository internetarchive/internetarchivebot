<?php

// What a source looks like after its archive got a new address, or after another archive replaced it.

require_once __DIR__ . '/../app/src/Core/parse.php';
require_once __DIR__ . '/../app/src/Core/generator.php';

const IAVERBOSE = false;
const WIKIPEDIA = 'testwiki';

const PAGE = 'http://example.org/a';
const OLD = 'http://web.archive.org/web/20050301135513/';
const CURRENT = 'https://web.archive.org/web/20050301135513/';
const RETIRED = 'https://archive.today/20050301135513/';
const REPLACEMENT = 'https://web.archive.org/web/20220113121224/';

// Like the link checker, which the archive resolvers use as well
function encodeURL( $url ) {
	return preg_replace_callback( '/[^!#-;=?-Z_a-z~]/', function ( $character ) {
		return rawurlencode( $character[0] );
	}, $url );
}

class API {
	public $config;
	public $content = '';
	public $page = 'Test';

	public static function isArchive( $url, &$data ) {
		$url = preg_replace( '/#.*/', '', $url );
		if ( !preg_match( '/^https?:\/\/(web\.archive\.org\/web|archive\.today)\/(\d{14})\/(.+)$/', $url, $match ) ) return false;
		$data['url'] = $match[3];
		$data['old_archive'] = $url;
		$data['archive_url'] = encodeURL( preg_replace( '/^http:/', 'https:', $url ) );
		if ( strpos( $url, 'http:' ) === 0 ) $data['convert_archive_url'] = true;
		$data['archive_time'] = gmmktime( substr( $match[2], 8, 2 ), substr( $match[2], 10, 2 ), substr( $match[2], 12, 2 ),
			substr( $match[2], 4, 2 ), substr( $match[2], 6, 2 ), substr( $match[2], 0, 4 ) );
		if ( $match[1] === 'archive.today' ) {
			$data['invalid_archive'] = true;
			$data['archive_type'] = 'invalid';
		} else $data['archive_host'] = 'wayback';

		return true;
	}

	public static function isWikiToolURL( $url ) {
		return false;
	}

	public static function resolveExternalLink( $url, $page ) {
		return str_replace( '{{=}}', '=', $url );
	}

	public static function toBase( $number, $base ) {
		return base_convert( $number, 10, 36 );
	}

	public function getConfigText( $value, $magicwords = [] ) {
		$value = str_replace( '{date}', gmdate( 'Y-m-d', $magicwords['archivetimestamp'] ), $value );
		foreach ( [ 'url', 'archiveurl', 'title', 'is_dead' ] as $word ) {
			if ( isset( $magicwords[$word] ) ) $value = str_replace( "{{$word}}", $magicwords[$word], $value );
		}

		return $value;
	}
}

class DB {
	public static function getConfiguration( $wiki, $type, $key ) {
		return [ '{{Webarchive}}' ];
	}
}

class CiteMap {
	public static $citation = null;
	private $map;

	// One service, and one field per parameter
	public function __construct( $fields ) {
		$this->map = [ 'params' => [], 'data' => [], 'services' => [ '@default' => [] ] ];
		foreach ( $fields as $category => $field ) {
			$this->map['services']['@default'][$category] = [ count( $this->map['params'] ) ];
			$this->map['data'][] = [ 'mapto' => [ count( $this->map['params'] ) ], 'valueString' => $field[1] ];
			$this->map['params'][] = $field[0];
		}
	}

	public function getMap() {
		return $this->map;
	}

	public static function getDefaultTemplate() {
		return self::$citation === null ? '' : 'cite web';
	}

	public static function getDefaultTitle() {
		return 'Archived copy';
	}

	public static function findMapObject( $name ) {
		return self::$citation;
	}
}

function large_preg_match( $regex, $text, &$matches, $flags = 0, $offset = 0 ) {
	return preg_match( $regex, $text, $matches, $flags, $offset );
}

class TestGenerator extends DataGenerator {
	public function retrieveDateFormat( $default = false ) {
		return '%Y-%m-%d';
	}
}

class TestParser extends Parser {
	public function __construct() {
		$this->commObject = new API();
		$this->commObject->config = [
			'archive_tags' => [ 'webarchive' ], 'aarchive_tags' => [ 'webarchive' ], 'sarchive_tags' => [],
			'deadlink_tags' => [ 'dead link' ], 'deadlink_tags_data' => [], 'ignore_tags' => [], 'inlang_tags' => [],
			'paywall_tags' => [], 'citation_tags' => [], 'ref_bounds' => [], 'convert_to_cites' => 0,
			'darchive_webarchive' => [ 'webarchive' ], 'using_archives' => [ 'webarchive' ], 'deprecated_archives' => [],
			'templatebehavior' => 'append',
			'all_archives' => [ 'webarchive' => [
				'archivetemplatedefinitions' => new CiteMap( [
					'archive_url' => [ 'url', '{archiveurl}' ], 'archive_date' => [ 'date', '{date}' ]
				] ),
				'templatebehavior' => 'append'
			] ]
		];
		$this->generator = new TestGenerator( $this->commObject );
		$this->deadCheck = new class {
			public function sanitizeURL( $url ) {
				return encodeURL( preg_replace( '/#.*/', '', $url ) );
			}

			public function cleanURL( $url ) {
				return preg_replace( '/^https?:\/\//', '', $url );
			}

			public function parseURL( $url ) {
				return parse_url( $url );
			}
		};
	}

	// Does for every outdated archive what analyzePage() does, without a wiki or a database
	public function update( $text ) {
		$this->commObject->content = $text;
		$links = array_filter( $this->getExternalLinks( false, $text ), 'is_array' );
		foreach ( array_reverse( $links, true ) as $tid => $link ) {
			$type = $link['link_type'];
			$sources = $type === 'reference' ? array_filter( $link[$type], 'is_array' ) : [ $link[$type] ];
			foreach ( $sources as $id => $source ) {
				$outdated = isset( $source['convert_archive_url'] ) || ( $source['archive_type'] ?? '' ) === 'invalid';
				if ( !$outdated ) continue;
				// Without a usable archive of its own, the link gets the one that the lookup finds.
				$url = $this->hasUsableArchive( $source ) ? $source['archive_url'] : REPLACEMENT . $source['url'];
				$archive = $modified = [];
				API::isArchive( $url, $archive );
				$source += [ 'is_reference' => $type === 'reference', 'is_dead' => null ];
				$this->rescueLink( $source, $modified, $archive, $tid, $id );
				if ( $type === 'reference' ) $link[$type][$id] = $source;
				else $link[$type] = $source;
			}
			if ( !DataGenerator::newIsNew( $link ) ) continue;
			$text = substr_replace( $text, $this->generator->generateString( $link ), $link[$type]['offset'],
				strlen( $link['string'] ) );
		}

		return $text;
	}

	public function setConfig( $config ) {
		$this->commObject->config = $config + $this->commObject->config;
	}
}

$checks = 0;

function expectUpdate( $parser, $label, $text, $expected = null ) {
	global $checks;
	$checks++;
	$actual = $parser->update( $text );
	if ( $actual !== ( $expected ?? $text ) ) {
		throw new RuntimeException( "$label\n  text:     $text\n  expected: " . ( $expected ?? 'no change' ) .
			"\n  actual:   $actual" );
	}
}

$parser = new TestParser();
$link = '[' . PAGE . ' Title]';
$template = function ( $archive, $date = '2005-03-01', $more = '' ) {
	return '{{Webarchive|url=' . $archive . PAGE . " |date=$date $more}}";
};

// A template next to a link outside references keeps its place.
foreach ( [ "* $link ", "* $link, Publisher ", "* $link of the choir, 2005. ", "* $link , Publisher ", '* ' . PAGE . ' ',
	"| $link " ] as $start ) {
	foreach ( [ ' after', "\n* next", '; after', '' ] as $end ) {
		expectUpdate( $parser, 'new address', $start . $template( OLD ) . $end, $start . $template( CURRENT ) . $end );
		expectUpdate( $parser, 'other archive', $start . $template( RETIRED ) . $end,
			$start . $template( REPLACEMENT, '2022-01-13' ) . $end );
		expectUpdate( $parser, 'current address', $start . $template( CURRENT ) . $end );
	}
}
expectUpdate( $parser, 'no space before the template', "* $link" . $template( OLD ), "* $link " . $template( CURRENT ) );
expectUpdate( $parser, 'more fields', "* $link " . $template( OLD, '2005-03-01', '|title=Old title ' ),
	"* $link " . $template( CURRENT, '2005-03-01', '|title=Old title ' ) );
expectUpdate( $parser, 'dead link tag after the template', "* $link " . $template( OLD ) . ' {{dead link}}',
	"* $link " . $template( CURRENT ) . ' {{dead link}}' );

// An archive of another page only gets its new address.
expectUpdate( $parser, 'archive of another page', '* [http://example.org/other Title] ' . $template( OLD ) . ' after',
	'* [http://example.org/other Title] ' . $template( CURRENT ) . ' after' );

// A template before its link gets the new address where it is.
expectUpdate( $parser, 'template before its link', '* ' . $template( OLD ) . "$link after", '* ' . $template( CURRENT ) . "$link after" );

// The template stays as it is when the wiki has none for the archive.
$parser->setConfig( [ 'using_archives' => [] ] );
foreach ( [ OLD, RETIRED ] as $archive ) {
	expectUpdate( $parser, 'no suitable template', "* $link " . $template( $archive ) . ' after' );
}
$parser->setConfig( [ 'using_archives' => [ 'webarchive' ] ] );

// Plain archive links outside references
foreach ( [ OLD => CURRENT, RETIRED => REPLACEMENT ] as $archive => $new ) {
	expectUpdate( $parser, 'archive link', '* [' . $archive . PAGE . ' Title] after', '* [' . $new . PAGE . ' Title] after' );
	expectUpdate( $parser, 'archive link with a fragment', '* [' . $archive . PAGE . '#part Title] after',
		'* [' . $new . PAGE . '#part Title] after' );
	expectUpdate( $parser, 'archive link, text and tag', '* [' . $archive . PAGE . ' Title] of the choir {{dead link}} after',
		'* [' . $new . PAGE . ' Title] of the choir after' );
}

// The URL of the archived page stays as it is written.
foreach ( [ '/a?q=augabrún', '/a?q=augabr%C3%BAn', '/a?id{{=}}5', '/%F3flekka%F0/', '/(a)' ] as $path ) {
	foreach ( [ '* [%s Title] after', 'Text.<ref>[%s Title], page 3</ref>' ] as $text ) {
		expectUpdate( $parser, 'written URL', sprintf( str_replace( '%F', '%%F', $text ), OLD . "http://example.org$path" ),
			sprintf( $text, CURRENT . "http://example.org$path" ) );
	}
}
foreach ( [ '&lt;%s&gt;, page 3', '„%s“, page 3' ] as $text ) {
	expectUpdate( $parser, 'sign after the URL', 'Text.<ref>' . sprintf( $text, OLD . PAGE ) . '</ref>',
		'Text.<ref>' . sprintf( $text, CURRENT . PAGE ) . '</ref>' );
}

// Inside references, an archive link gets its new address, and everything else stays.
foreach ( [ '[%s Title]', '[%s Title], Publisher, page 3', 'Publisher, %s, page 3', '[%s#part Title], page 3',
	'[%1$s Title], page 3; [%1$sb Second], page 4' ] as $body ) {
	expectUpdate( $parser, 'capital tag', 'Text.<Ref>' . sprintf( $body, OLD . PAGE ) . '</Ref> after',
		'Text.<Ref>' . sprintf( $body, CURRENT . PAGE ) . '</Ref> after' );
	expectUpdate( $parser, 'archive link in a reference', 'Text.<ref>' . sprintf( $body, OLD . PAGE ) . '</ref> after',
		'Text.<ref>' . sprintf( $body, CURRENT . PAGE ) . '</ref> after' );
	foreach ( [ CURRENT, RETIRED, str_replace( 'https:', 'http:', RETIRED ) ] as $archive ) {
		expectUpdate( $parser, 'archive link that stays', 'Text.<ref>' . sprintf( $body, $archive . PAGE ) . '</ref> after' );
	}
}
// Tags can belong to another link in the reference.
foreach ( [ '{{dead link}}', ' {{dead link}}', $template( CURRENT ) ] as $tags ) {
	expectUpdate( $parser, 'tags after the reference', 'Text.<ref>[' . OLD . 'http://example.org/b Second], page 3; ' .
		"$link, page 4</ref>$tags after" );
}
foreach ( [ ' ', ', Publisher ', ' of the choir, 2005. ' ] as $between ) {
	expectUpdate( $parser, 'template in a reference', "Text.<ref>$link$between" . $template( OLD ) . '</ref> after',
		"Text.<ref>$link$between" . $template( CURRENT ) . '</ref> after' );
}

// A citation made from an archive link names the archived page as its URL, and leaves open whether that page still works.
CiteMap::$citation = new CiteMap( [ 'url' => [ 'url', '{url}' ], 'title' => [ 'title', '{title}' ],
	'archive_url' => [ 'archive-url', '{archiveurl}' ], 'deadvalues' => [ 'url-status', '{is_dead}' ] ] );
$parser->setConfig( [ 'convert_to_cites' => 1 ] );
foreach ( [ '[%s Title]' => 'Title', '%s' => 'Archived copy' ] as $body => $title ) {
	foreach ( [ '', '#part' ] as $fragment ) {
		expectUpdate( $parser, 'citation', 'Text.<ref>' . sprintf( $body, OLD . PAGE . $fragment ) . '</ref> after',
			'Text.<ref>{{cite web |url=' . PAGE . "$fragment |title=$title |archive-url=" . CURRENT . PAGE .
			"$fragment |url-status=usurp}}</ref> after" );
	}
}
expectUpdate( $parser, 'no citation with other text', 'Text.<ref>[' . OLD . PAGE . ' Title], page 3</ref>',
	'Text.<ref>[' . CURRENT . PAGE . ' Title], page 3</ref>' );

echo "$checks checks passed\n";
