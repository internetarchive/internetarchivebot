<?php
// Results of the parser that newer PHP versions would change without a message, or end with an error.
require_once __DIR__ . '/../app/src/Core/parse.php';

class API {
	public static $archiveURL;

	public static function isArchive( $url, &$data ) {
		// The parser asks about the archive first, and then about the page it was made from.
		if ( strpos( $url, 'web.archive.org' ) !== false ) self::$archiveURL = $url;

		return false;
	}
}

class DataGenerator {
	public static function fetchTemplateRegex( $names, $optional = true ) {
		return '/\{\{\s*(' . ( $names ? implode( '|', $names ) : 'no template' ) . ')\s*(?:\|([^{}]*))' .
			( $optional === true ? '?' : '' ) . '\}\}/ui';
	}

	public static function strptime( $date, $format ) {
		return strtotime( $date );
	}

	public static function strptimetoepoch( $time ) {
		return $time;
	}
}

function large_preg_match( $pattern, string $subject, &$matches, int $flags = 0, int $offset = 0 ) {
	return preg_match( $pattern, $subject, $matches, $flags, $offset );
}

class CiteMap {
	public static function findMapObject( $name ) {
		return new self();
	}

	public function getMap() {
		return [
			'params' => [ 'url', 'access-date' ],
			'data' => [ [ 'mapto' => [ 0 ] ], [ 'mapto' => [ 1 ] ] ],
			'services' => [ '@default' => [ 'url' => [ 0 ], 'access_date' => [ [ 'index' => 1 ] ] ] ]
		];
	}
}

class ArchiveMapStub {
	public function getMap() {
		return [
			'params' => [ 'url', 'date' ],
			'data' => [ [ 'mapto' => [ 0 ] ], [ 'mapto' => [ 1 ] ] ],
			'services' => [ '@wayback' => [
				'url' => [ 0 ], 'archive_date' => [ [ 'index' => 1, 'type' => 'microepoch' ] ]
			] ]
		];
	}
}

class PHP8Parser extends Parser {
	public function __construct() {
		$this->commObject = (object)[ 'content' => 'https://example.org/', 'page' => 'Test', 'config' => [
			'ref_bounds' => [], 'deadlink_tags' => [ 'dead link' ], 'archive_tags' => [ 'wayback' ],
			'ignore_tags' => [], 'paywall_tags' => [], 'inlang_tags' => [], 'aarchive_tags' => [ 'wayback' ],
			'sarchive_tags' => [], 'citation_tags' => [ 'cite web' ], 'templatebehavior' => 'append',
			'darchive_Test' => [ 'wayback' ], 'all_archives' => [ 'Test' => [
				'templatebehavior' => 'append', 'archivetemplatedefinitions' => new ArchiveMapStub()
			] ]
		] ];
		$this->generator = new class {
			public function retrieveDateFormat() {
				return '';
			}
		};
	}

	public function citation( $text ) {
		$details = [ 'link_string' => $text, 'remainder' => '', 'has_archive' => false ];
		$match = [];
		preg_match( DataGenerator::fetchTemplateRegex( [ 'cite web' ], false ), $text, $match );
		$this->analyzeCitation( $details, $match );

		return $details;
	}

	public function remainder( $link, $remainder ) {
		$details = [ 'link_string' => $link, 'link_type' => 'link', 'url' => $link, 'has_archive' => false ];
		$this->analyzeRemainder( $details, $remainder );

		return $details;
	}

	public function filtered( $text ) {
		return $this->filterText( $text );
	}

	public function replaced( $search, $text ) {
		return $this->replaceSourceText( $search, 'NEW', 4, $text );
	}
}

function expectParserValue( $label, $expected, $actual ) {
	if ( $actual !== $expected ) {
		throw new RuntimeException( "$label: expected " . var_export( $expected, true ) . ", got " .
			var_export( $actual, true ) );
	}
}

define( 'IAVERBOSE', false );
date_default_timezone_set( 'UTC' );
$parser = new PHP8Parser();
$url = 'https://example.org/';

// An empty text is found in every text.
expectParserValue( 'no remainder', false, isset( $parser->remainder( $url, '' )['remainder_inline'] ) );
expectParserValue( 'remainder elsewhere', false, isset( $parser->remainder( $url, ' x' )['remainder_inline'] ) );
expectParserValue( 'remainder inside', true, isset( $parser->remainder( "$url x", ' x' )['remainder_inline'] ) );
expectParserValue( 'nothing to replace', 'one two', $parser->replaced( '', 'one two' ) );
expectParserValue( 'text to replace', 'one NEW', $parser->replaced( 'two', 'one two' ) );

// The number 0 no longer equals "x", the mark for an unknown access date.
expectParserValue( 'date 1970-01-01', 'x', $parser->citation( "{{cite web|url=$url|access-date=1970-01-01}}" )['access_time'] );
expectParserValue( 'date 1970-01-02', 86400,
	$parser->citation( "{{cite web|url=$url|access-date=1970-01-02}}" )['access_time'] );

// A hidden revision has no text.  It isn't replaced by the text of the page.
expectParserValue( 'hidden revision', [ 'count' => 0 ], $parser->getExternalLinks( false, null ) );

// Text where a number belongs, and a template without parameters.
foreach ( [ '{{wayback|url=' . $url . '|date=soon}}', '{{wayback|url=' . $url . '|date=}}' ] as $archive ) {
	$details = $parser->remainder( $url, $archive );
	expectParserValue( $archive, 'x invalid', "{$details['archive_url']} {$details['archive_type']}" );
}

expectParserValue( 'no parameters', [], $parser->remainder( $url, '{{wayback}}' )['archive_template']['parameters'] );

// Single quotes in an archive template stay encoded.
$parser->remainder( $url, '{{wayback|url=https://example.org/it&#39;s|date=1262304000}}' );
expectParserValue( 'single quote', 'https://web.archive.org/web//https://example.org/it&#39;s', API::$archiveURL );

// PHP gives up on passages as long as this and returns null.
expectParserValue( 'long comment', '', $parser->filtered( '<!--' . str_repeat( 'x', 2000000 ) . '-->' ) );
expectParserValue( 'short comment', 'ab', $parser->filtered( 'a<!-- x -->b' ) );
