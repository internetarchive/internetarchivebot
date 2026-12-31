<?php
// Run with php tests/page-functions.php.  Builds pages of the web interface from pretend data, without a database.
require_once __DIR__ . '/../app/src/html/Includes/HTMLLoader.php';
require_once __DIR__ . '/../app/src/html/Includes/pagefunctions.php';

set_error_handler( static function ( $level, $message, $file, $line ) {
	throw new ErrorException( $message, 0, $level, $file, $line );
} );

define( 'WIKIPEDIA', 'testwiki' );
define( 'SECONDARYDB', 'secondary' );
define( 'ROOTURL', 'https://example.org/' );

class DB {
	public static function quoteIdentifier( $name ) {
		return "`$name`";
	}

	public static function getConfiguration( $wiki, $type, $key = false ) {
		return $key == 'dateformat' ? [ 'syntax' => [ '@default' => [ 'format' => '%Y' ] ] ] : [];
	}
}

class PretendLanguages {
	public static function get() {
		return new self();
	}

	public function getDir( $langCode ) {
		return 'ltr';
	}
}
class_alias( 'PretendLanguages', 'Wikimedia\LanguageData\LanguageUtil' );

class DataGenerator {
	public static function strftime( $format, $time ) {
		return gmdate( 'Y', $time );
	}
}

class PretendResult {
	public function __construct( private $rows ) {
	}

	public function fetch_assoc() {
		return array_shift( $this->rows );
	}

	public function fetch_all() {
		return $this->rows;
	}

	public function free() {
	}
}

class PretendDatabase {
	// Rows to return for queries with a certain text.  False stands for a failed query.
	public $answers = [];

	public function queryDB( $query ) {
		foreach ( $this->answers as $text => $rows ) {
			if ( strpos( $query, $text ) !== false ) return is_array( $rows ) ? new PretendResult( $rows ) : $rows;
		}
		return new PretendResult( [] );
	}

	public function sanitize( $text ) {
		return addslashes( $text );
	}
}

class PretendUser {
	public function getLanguage() {
		return 'en';
	}

	public function getCSRFToken() {
		return 'token';
	}

	public function getChecksumToken() {
		return 'checksum';
	}
}

function validatePermission( $permission, $messageBox = true ) {
	return true;
}

function expectPageText( $label, $expected, $text ) {
	if ( strpos( $text, $expected ) === false ) {
		throw new RuntimeException( "$label: \"$expected\" is missing in:\n$text" );
	}
}

function buildPage( $function ) {
	global $mainHTML;
	$mainHTML = new HTMLLoader( '{{{{body}}}}', 'en' );
	$function();
	$mainHTML->finalize();
	return $mainHTML->getLoadedTemplate();
}

$accessibleWikis = [ WIKIPEDIA => [ 'rooturl' => 'https://example.org/' ] ];
$userObject = $oauthObject = new PretendUser();
$dbObject = new PretendDatabase();
$userCache = [];

// Values from the database can be null.
$loader = new HTMLLoader( 'a{{{{first}}}}b{{second}}c', 'en' );
$loader->assignElement( 'first', null );
$loader->assignAfterElement( 'second', null );
$loader->finalize();
if ( $loader->getLoadedTemplate() !== 'abc' ) throw new RuntimeException( 'A null value is not empty' );

// round() doesn't correct tiny errors of earlier calculations anymore, which must not change the progress shown.
$job = [
	'queue_id' => '1', 'wiki' => WIKIPEDIA, 'user_id' => null, 'user_name' => null,
	'queue_timestamp' => '2026-01-01 00:00:00', 'status_timestamp' => null, 'queue_status' => '1', 'run_stats' => '',
	'worker_finished' => '23', 'worker_target' => '160'
];
$loadedArguments = [];
$dbObject->answers = [ 'COUNT(*)' => [ [ 'count' => '1' ] ], 'worker_finished' => [ $job ] ];
expectPageText( 'job queue', '23/160 (14.38%)', buildPage( 'loadBotQueue' ) );

// Log entries without an object, and a log that can't be loaded
$entry = [
	'log_id' => '1', 'wiki' => WIKIPEDIA, 'locale' => WIKIPEDIA, 'log_type' => 'tos', 'log_action' => 'accept',
	'log_object' => '0', 'log_object_text' => null, 'log_from' => null, 'log_to' => null, 'log_user' => '5',
	'log_timestamp' => '2026-01-01 00:00:00', 'log_reason' => ''
];
$loadedArguments = [];
$dbObject->answers = [ 'externallinks_userlog' => [ $entry ] ];
expectPageText( 'log', '<li>2026 ', buildPage( 'loadLogViewer' ) );
$dbObject->answers = [ 'externallinks_userlog' => false ];
expectPageText( 'failed log', 'name="nextpage" disabled', buildPage( 'loadLogViewer' ) );

echo "Page functions: PASS\n";
