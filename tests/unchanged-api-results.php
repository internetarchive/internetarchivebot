<?php
// Results of the API class that newer PHP versions would change without a word.
// Set DEADLINKCHECKER_ROOT to a local DeadlinkChecker checkout to test it before a dependency release.

if ( getenv( 'DEADLINKCHECKER_ROOT' ) ) {
	require_once getenv( 'DEADLINKCHECKER_ROOT' ) . '/src/CheckIfDead.php';
} else {
	require_once __DIR__ . '/../vendor/autoload.php';
}
require_once __DIR__ . '/../app/src/Core/APII.php';

const DBCLASS = 'UnchangedResultsDB';
const TESTMODE = false;
const RUNPAGE = false;
const DISABLEEDITS = false;
const NOBOTS = false;
const VERSION = 'test';

class UnchangedResultsDB {
	public function __construct( $api = null ) {
	}

	public function closeResource() {
	}
}

class DB {
	public static $failures = [];

	public static function logEditFailure( $page, $text, $error ) {
		self::$failures[] = $error;
	}
}

function replaceMagicInitWords( $text ) {
	return $text;
}

function checkResult( $label, $expected, $actual ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( "$label: expected " . var_export( $expected, true ) . ", got " .
			var_export( $actual, true ) );
	}
}

function staticAPIProperty( $name ) {
	return new ReflectionProperty( API::class, $name );
}

set_error_handler( static function ( $severity, $message, $file, $line ) {
	throw new ErrorException( $message, 0, $severity, $file, $line );
} );
date_default_timezone_set( 'UTC' );
// In UTF-8 locales macOS counts parts of Greek letters as control characters, and parse_url() replaces those.
setlocale( LC_CTYPE, 'C' );

// Dates that PHP 7 couldn't read
foreach ( [ '2012-12-30' => gmmktime( 0, 0, 0, 12, 30, 2012 ), '2012-12-30-123456' => false, '20121230-12:34:56' => false,
	'2013-322' => false, 'soon' => false ] as $date => $expected ) {
	checkResult( "Archive time $date", $expected, API::parseArchiveTime( $date ) );
}

// A time right after the date is no time zone offset.
$time = gmmktime( 12, 34, 56, 12, 30, 2012 );
foreach ( [ '2012.12.30-123456', '2012-12-30-123456', '20121230123456' ] as $date ) {
	$archive = API::resolveArchiveIsURL( "https://archive.today/$date/http://a.example/", false );
	checkResult( "$date time", $time, $archive['archive_time'] );
	checkResult( "$date link", 'https://archive.today/20121230123456/http://a.example/', $archive['archive_url'] );
}
$archive = API::resolveUKWebArchiveURL( 'http://www.webarchive.org.uk/wayback/archive/2012-12-30+12:34:56/http://a.example/' );
checkResult( 'time after a plus sign', false, $archive['archive_time'] );

// 1970 counts as a missing time.
$data = [];
checkResult( 'archive from 1970', false,
	API::isArchive( 'https://web.archive.org/web/19700101000000/http://a.example/', $data ) );
checkResult( 'flag for the archive from 1970', true, $data['invalid_archive'] ?? null );

// The Greek capital sigma has two small forms.
checkResult( 'capital sigma', true, API::isSnapshotOf( 'http://a.example/ΝΟΜΟΣ', 'http://a.example/νομοσ' ) );

// Whole numbers only, and without a warning about the size.
checkResult( 'empty number', false, API::to10( '' ) );
checkResult( 'number that is too big', '', API::toBase( 1e19 ) );
checkResult( 'biggest number', PHP_INT_MAX, API::to10( API::toBase( PHP_INT_MAX ) ) );

// A limit needs a number.
$rateLimit = staticAPIProperty( 'rateLimit' );
$page = [ 'wikitext' => false, 'time' => 0 ];
foreach ( [ '', '0', 0, false, 'per day', ' per minute', '0 per minute' ] as $limit ) {
	new API( 'Page', 1, [ 'rate_limit' => $limit ], $page );
	checkResult( 'rate limit ' . var_export( $limit, true ), false, $rateLimit->getValue() );
}
$api = new API( 'Page', 1, [ 'rate_limit' => '2 per minute' ], $page );
checkResult( 'rate limit with a number', '2 per minute', $rateLimit->getValue() );

// The oldest edit has expired, but there are still too many.  The control character stops the edit after the wait.
$now = time();
staticAPIProperty( 'lastEdits' )->setValue( null, [ $now - 62 => [ 1 ], $now - 59 => [ 2 ], $now - 58 => [ 3 ] ] );
ob_start();
checkResult( 'edit', false, API::edit( 'Page', "text\x01", 'summary' ) );
$output = ob_get_clean();
checkResult( 'waited', true, strpos( $output, 'RATE LIMIT: Sleeping for -' ) !== false );
checkResult( 'reached the end', [ 'generated edit contains invalid control characters' ], DB::$failures );

// A word without a value disappears.
checkResult( 'missing value', 'a:  b', $api->getConfigText( 'a: {error} {problem}', [ 'error' => null, 'problem' => 'b' ] ) );

// Closing the resources closes the connections, so nothing else may hold on to the handle.
$handle = staticAPIProperty( 'globalCurl_handle' );
define( 'USERAGENT', 'test' );
( new ReflectionMethod( API::class, 'initGlobalCurlHandle' ) )->invoke( null );
$reference = WeakReference::create( $handle->getValue() );
$api->closeResources();
checkResult( 'handle after closing', null, $reference->get() );
