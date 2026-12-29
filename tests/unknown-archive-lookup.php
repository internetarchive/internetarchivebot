<?php

// Analyzes a page with dead links where some archive lookups end without an answer.  That doesn't mean
// there's no archive, so those links must be left alone instead of being tagged as dead.

require_once __DIR__ . '/../app/src/Core/APII.php';
require_once __DIR__ . '/../app/src/Core/parse.php';
require_once __DIR__ . '/../app/src/Core/generator.php';

const AUTOFPREPORT = false;
const DEBUG = true;
const LIMITEDRUN = false;
const WIKIPEDIA = 'testwiki';

class UnknownLookupDB {
	public $dbValues = [];

	public static function getConfiguration() {
		return [ '{{dead link}}' ];
	}

	public function updateDBValues() {
	}
}
class_alias( UnknownLookupDB::class, 'DB' );

class UnknownLookupChecker {
	public function parseURL( $url ) {
		return parse_url( $url );
	}

	public function sanitizeURL( $url ) {
		return $url;
	}
}
class_alias( UnknownLookupChecker::class, 'Wikimedia\DeadlinkChecker\CheckIfDead' );

class UnknownLookupAPI extends API {
	public $answers;
	public $lookups = [];

	public function __construct( $text, $answers, $tagOnly ) {
		$this->page = 'Test page';
		$this->pageid = 1;
		$this->content = $text;
		$this->answers = $answers;
		$this->db = new UnknownLookupDB();
		$this->config = [
			'archive_alive' => 0, 'archive_by_accessdate' => 1, 'convert_archives' => 1,
			'convert_archives_encoding' => 1, 'convert_to_cites' => 0, 'dead_only' => 2,
			'deadlink_tags_data' => null, 'link_scan' => 0, 'notify_domains' => [], 'notify_error_on_talk' => 0,
			'notify_on_talk_only' => 0, 'tag_cites' => 1, 'tag_only' => $tagOnly, 'tag_override' => 1,
			'templatebehavior' => 'append', 'touch_archive' => 0
		];
	}

	public function retrieveArchive( $data ) {
		$this->lookups = array_merge( $this->lookups, array_keys( $data ) );

		return [ 'result' => array_intersect_key( $this->answers, $data ), 'errors' => [] ];
	}
}

class UnknownLookupGenerator extends DataGenerator {
	public function __construct() {
	}

	// Keeps the page text as it is, so the analysis ends without an edit.
	public function generateString( $link ) {
		return $link['string'];
	}
}

class UnknownLookupParser extends Parser {
	private $links;

	public function __construct( $api, $links ) {
		$this->commObject = $api;
		$this->generator = new UnknownLookupGenerator();
		$this->links = $links;
	}

	public function getExternalLinks( $referenceOnly = false, $text = false, $webRequest = false ) {
		return $this->links + [ 'count' => count( $this->links ) ];
	}
}

function unknownLookupLink( $name, $changes = [] ) {
	$string = "[http://example.com/$name $name]";

	return $changes + [
		'access_time' => 'x', 'archive_type' => '', 'has_archive' => false, 'is_archive' => false,
		'is_dead' => true, 'link_string' => $string, 'link_type' => 'link', 'offset' => 0, 'permanent_dead' => false,
		'remainder' => '', 'string' => $string, 'tag_type' => '', 'tagged_dead' => false, 'title' => $name,
		'url' => "http://example.com/$name"
	];
}

function unknownLookupRun( $answers, $tagOnly ) {
	$text = '';
	$links = [];
	foreach ( [ 'found', 'none', 'unknown', 'missing' ] as $id => $name ) {
		$link = unknownLookupLink( $name, [ 'offset' => strlen( $text ) ] );
		$links[$id] = [ 'link_type' => 'link', 'string' => $link['string'], 'link' => $link ];
		$text .= $link['string'] . "\n";
	}
	// A reference with two sources: one without an answer and one without an archive
	$sources = [ unknownLookupLink( 'reference-unknown' ), unknownLookupLink( 'reference-none' ) ];
	$string = '<ref>' . $sources[0]['string'] . $sources[1]['string'] . '</ref>';
	$links[4] = [ 'link_type' => 'reference', 'string' => $string,
		'reference' => $sources + [ 'offset' => strlen( $text ) ] ];
	$text .= $string . "\n";
	// A source with a working snapshot in the wrong place isn't looked up and keeps its snapshot.
	$link = unknownLookupLink( 'own-archive', [
		'archive_time' => 1577836800, 'archive_type' => 'invalid',
		'archive_url' => 'https://web.archive.org/web/20200101000000/http://example.com/own-archive',
		'has_archive' => true, 'offset' => strlen( $text )
	] );
	$links[5] = [ 'link_type' => 'link', 'string' => $link['string'], 'link' => $link ];
	$text .= $link['string'] . "\n";

	$api = new UnknownLookupAPI( $text, $answers, $tagOnly );
	$parser = new UnknownLookupParser( $api, $links );
	$modified = [];
	ob_start();
	try {
		$parser->analyzePage( $modified );
	} finally {
		ob_end_clean();
	}
	ksort( $modified );

	return [ array_map( 'strval', $api->lookups ), array_combine( array_keys( $modified ),
		array_column( $modified, 'type' ) ) ];
}

function unknownLookupExpect( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( "$message: expected " . var_export( $expected, true ) . ', got ' .
			var_export( $actual, true ) );
	}
}

$snapshot = [
	'archive_url' => 'https://web.archive.org/web/20200101000000/http://example.com/found',
	'archive_time' => 1577836800
];
// There's no entry for link 3 at all.
$answers = [ 0 => $snapshot, 1 => false, 2 => null, '4:0' => null, '4:1' => false ];

[ $lookups, $changes ] = unknownLookupRun( $answers, 0 );
unknownLookupExpect( [ '0', '1', '2', '3', '4:0', '4:1' ], $lookups, 'Lookups' );
unknownLookupExpect( [ '0:0' => 'addarchive', '1:0' => 'tagged', '4:1' => 'tagged', '5:0' => 'fix' ], $changes,
	'Only an answered lookup may change a link' );

// A wiki that only wants tags has no lookups, so every dead link without an archive is tagged.
[ $lookups, $changes ] = unknownLookupRun( $answers, 1 );
unknownLookupExpect( [], $lookups, 'Lookups on a wiki that only wants tags' );
unknownLookupExpect( [ '0:0' => 'tagged', '1:0' => 'tagged', '2:0' => 'tagged', '3:0' => 'tagged',
	'4:0' => 'tagged', '4:1' => 'tagged' ], $changes, 'Every dead link is tagged on a wiki that only wants tags' );

echo "Unknown archive lookup regression tests passed.\n";
