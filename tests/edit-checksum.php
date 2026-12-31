<?php

// Saves edits with the bot's real code on a pretend wiki.  Like MediaWiki, it cleans up the text and then checks
// its hash.  Within this namespace, the functions and classes below stand in for PHP's curl functions, the
// metrics, the bot's database and its own text clean-up.

namespace EditChecksum;

use ReflectionProperty;
use RuntimeException;

const API = 'https://example.org/w/api.php';
const DISABLEEDITS = false;
const IAVERBOSE = false;
const NOBOTS = false;
const OAUTH = 'https://example.org/oauth';
const RUNPAGE = false;
const TESTMODE = false;
const UNIQUEID = 'test';
const USERAGENT = 'test';
const VERSION = 'test';
const WIKIFARM = 'test';
const WIKIPEDIA = 'testwiki';

class MetricsDriver {
	public function createEntry() {
	}
}

class DB {
	public static $failures = [];

	public static function logEditFailure( $title, $text, $reason ) {
		self::$failures[] = $reason;
	}
}

// Older than the wiki's: leaves an accent without a letter in front of it alone.
class TextCleaner {
	public static function cleanUp( $text ) {
		return $text;
	}
}
class_alias( TextCleaner::class, __NAMESPACE__ . '\UtfNormal\Validator' );

class Wiki {
	public static $options = [];

	public static $edits = [];

	// Whether the text gets damaged on its way to the wiki
	public static $damage = false;

	public static $protected = false;

	public static function answer( $request ) {
		if ( $request['action'] === 'query' ) return [ 'query' => [ 'tokens' => [ 'csrftoken' => 'token' ] ] ];
		self::$edits[] = $request;
		$warnings = [];
		$name = isset( $request['appendtext'] ) ? 'appendtext' : 'text';
		$text = $request[$name] . ( self::$damage ? '?' : '' );
		$clean = preg_replace( '/(?<=\n)\x{033A}/u', "\u{25CC}\u{033A}", $text );
		if ( $clean !== $text ) {
			$warnings = [ 'warnings' => [ 'edit' => [ '*' =>
				"The value passed for \"$name\" contains invalid or non-normalized data. Textual data should be valid." ] ] ];
		}
		if ( isset( $request['md5'] ) && $request['md5'] !== md5( $clean ) ) {
			return [ 'error' => [ 'code' => 'badmd5', 'info' => 'The supplied MD5 hash was incorrect.' ] ] + $warnings;
		}
		if ( self::$protected ) {
			return [ 'error' => [ 'code' => 'protectedpage', 'info' => 'This page is protected.' ] ] + $warnings;
		}

		return [ 'edit' => [ 'result' => 'Success', 'newrevid' => 12 ] ] + $warnings;
	}
}

function curl_init() {
	return true;
}

function curl_setopt( $handle, $option, $value ) {
	Wiki::$options[$option] = $value;
}

function curl_exec( $handle ) {
	$request = Wiki::$options[CURLOPT_POSTFIELDS] ?? [];
	if ( !Wiki::$options[CURLOPT_POST] ) parse_str( parse_url( Wiki::$options[CURLOPT_URL], PHP_URL_QUERY ), $request );

	return json_encode( Wiki::answer( $request ) );
}

function curl_getinfo( $handle ) {
	return [ 'http_code' => 200, 'request_size' => 0, 'size_download' => 0 ];
}

eval( 'namespace ' . __NAMESPACE__ . '; ?>' . file_get_contents( __DIR__ . '/../app/src/Core/APII.php' ) );

$accessibleWikis = [ WIKIPEDIA => [ 'i18nsource' => API ] ];
$metrics = new ReflectionProperty( API::class, 'metricsHandler' );
$metrics->setAccessible( true );
$metrics->setValue( null, new MetricsDriver() );

$plain = "First line.\n== Heading ==";
$accent = "First line.\n\u{033A}\n== Heading ==";
// Name => [ text, section, damaged on the way, protected page, expected hashes sent, expected result, logged failure ]
$cases = [
	'A normal edit' => [ $plain, false, false, false, [ true ], 12, null ],
	'An accent without a letter' => [ $accent, false, false, false, [ true, false ], 12, null ],
	'An accent in appended text' => [ $accent, 'append', false, false, [ true, false ], 12, null ],
	'A text damaged on the way' => [ $plain, false, true, false, [ true ], false, 'badmd5' ],
	'An accent on a protected page' => [ $accent, false, false, true, [ true, false ], false, 'protectedpage' ]
];
foreach ( $cases as $name => [ $text, $section, Wiki::$damage, Wiki::$protected, $hashes, $expected, $failure ] ) {
	Wiki::$edits = DB::$failures = [];
	ob_start();
	$result = API::edit( 'Page', $text, 'Summary', false, false, true, $section );
	ob_end_clean();
	$sent = array_map( static function ( $edit ) {
		return isset( $edit['md5'] );
	}, Wiki::$edits );
	$logged = array_map( static function ( $reason ) {
		return explode( ':', $reason )[0];
	}, DB::$failures );
	if ( $result !== $expected || $sent !== $hashes || $logged !== ( $failure ? [ $failure ] : [] ) ||
		array_unique( array_column( Wiki::$edits, 'text' ) ) !== [ $text ] ) {
		throw new RuntimeException( "$name: got " . json_encode( [ $result, $sent, $logged ] ) );
	}
}

echo "Edit checksum regression tests passed.\n";
