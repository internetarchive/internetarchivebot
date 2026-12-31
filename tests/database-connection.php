<?php

// What the bot does when the database goes away.  The functions below stand in for PHP's own and, like PHP 8,
// throw an error for every use of a connection that was never made or is closed.

namespace DatabaseConnection;

class mysqli {
	public $open = false;
	public $errno = 0;
}

class mysqli_result {
	public $rows;

	public function __construct( array $rows ) {
		$this->rows = $rows;
	}
}

class API {
	public $page = 'Test';
	public $pageid = 42;

	public static function isArchive( $url, &$data ) {
		return true;
	}
}

class Server {
	// Whether the next attempts to connect work.  After the last one the server is gone for good.
	public static $connects = [];
	// Answers to the next queries: an error number, a list of rows, or true.  After the last one every query works.
	public static $answers = [];
	public static $log = [];

	public static function expect( array $connects, array $answers = [] ) {
		self::$connects = $connects;
		self::$answers = $answers;
		self::$log = [];
		( new \ReflectionProperty( DB::class, 'db' ) )->setValue( null, null );
	}

	public static function answer( $db, $query ) {
		check( $db );
		self::$log[] = $query;
		$answer = self::$answers ? array_shift( self::$answers ) : true;
		$db->errno = is_int( $answer ) ? $answer : 0;
		if ( is_int( $answer ) ) return false;

		return is_array( $answer ) ? new mysqli_result( $answer ) : $answer;
	}
}

function check( $db ) {
	if ( !( $db instanceof mysqli ) ) throw new \TypeError( 'Argument #1 ($mysql) must be of type mysqli' );
	if ( !$db->open ) throw new \Error( 'mysqli object is not fully initialized' );
}

function mysqli_init() {
	return new mysqli();
}

function mysqli_real_connect( $db ) {
	Server::$log[] = 'connect';
	return $db->open = (bool)array_shift( Server::$connects );
}

function mysqli_close( $db ) {
	check( $db );
	$db->open = false;
	return true;
}

function mysqli_select_db( $db ) {
	check( $db );
	return true;
}

function mysqli_autocommit( $db ) {
	check( $db );
	return true;
}

function mysqli_set_charset( $db ) {
	check( $db );
	return true;
}

function mysqli_errno( $db ) {
	check( $db );
	return $db->errno;
}

function mysqli_error( $db ) {
	check( $db );
	return 'error text';
}

function mysqli_escape_string( $db, string $text ) {
	check( $db );
	return addslashes( $text );
}

function mysqli_query( $db, $query ) {
	return Server::answer( $db, $query );
}

function mysqli_prepare( $db, $query ) {
	check( $db );
	return (object)[ 'db' => $db, 'query' => $query, 'result' => false ];
}

function mysqli_stmt_bind_param( $statement, $types, &...$values ) {
	return true;
}

function mysqli_stmt_execute( $statement ) {
	$statement->result = Server::answer( $statement->db, $statement->query );
	return $statement->result !== false;
}

function mysqli_stmt_field_count( $statement ) {
	return $statement->result instanceof mysqli_result ? 1 : 0;
}

function mysqli_stmt_get_result( $statement ) {
	return $statement->result;
}

function mysqli_stmt_errno( $statement ) {
	return $statement->db->errno;
}

function mysqli_stmt_error( $statement ) {
	return 'error text';
}

function mysqli_stmt_close( $statement ) {
	return true;
}

function mysqli_num_rows( mysqli_result $result ) {
	return count( $result->rows );
}

function mysqli_fetch_assoc( mysqli_result $result ) {
	return array_shift( $result->rows );
}

function mysqli_free_result( mysqli_result $result ) {
}

function same( $expected, $actual, $label ) {
	if ( $expected !== $actual ) {
		throw new \RuntimeException( "$label: expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}

/** Run something without its messages.  Returns "ended" if it would have ended the program. */
function quietly( callable $action ) {
	ob_start();
	try {
		return $action();
	} catch ( \Exception $e ) {
		same( 20000, $e->getCode(), 'Error number without a connection' );
		return 'ended';
	} finally {
		ob_end_clean();
	}
}

foreach ( [ 'HOST' => '', 'USER' => '', 'PASS' => '', 'PORT' => 1, 'DB' => 'main', 'SECONDARYDB' => 'second', 'IABOTDBSSL' => false,
	'TESTMODE' => false, 'IAVERBOSE' => false, 'WIKIPEDIA' => 'testwiki', 'UNIQUEID' => '' ] as $name => $value ) {
	define( $name, $value );
}

// Put the class into this namespace, so that it finds the functions above.
$source = file_get_contents( __DIR__ . '/../app/src/Core/DB.php' );
$source = str_replace( "'mysqli_stmt_bind_param'", "'" . __NAMESPACE__ . "\\mysqli_stmt_bind_param'", $source, $count );
same( 1, $count, 'Binding values' );
eval( 'namespace ' . __NAMESPACE__ . '; use Exception, mysqli_sql_exception; ?>' . $source );

// Every one of these has to work without an open connection, the first two with a plain query, the last with a prepared one.
$actions = [
	'configuration' => function () {
		return DB::getConfiguration( 'testwiki', 'wikiconfig' );
	},
	'edit failure'  => function () {
		return DB::logEditFailure( 'Title', null, "It's broken" );
	},
	'lookups'       => function () {
		return DB::collectCompletedAvailabilityRequests( [ 3 ] );
	},
];
$rows = [ [ 'config_key' => 'a', 'config_data' => 'i:1;', 'request_id' => 3 ] ];
foreach ( $actions as $label => $action ) {
	Server::expect( [ true ], [ $rows ] );
	$expected = $action();
	$queries = array_slice( Server::$log, 1 );
	if ( strpos( $queries[0], "''" ) !== false && $label != 'edit failure' ) {
		throw new \RuntimeException( "$label: values got lost without a connection" );
	}

	// No connection at all.
	Server::expect( [ false, true ], [ $rows ] );
	same( 'ended', quietly( $action ), "$label, no connection" );
	same( [ 'connect' ], Server::$log, "$label, no connection" );
	same( $expected, quietly( $action ), "$label, connection is back" );

	// MariaDB and MySQL have different numbers for a connection that timed out.
	foreach ( [ 2006, 4031 ] as $gone ) {
		Server::expect( [ true, true ], [ $gone, $rows ] );
		same( $expected, quietly( $action ), "$label, error $gone" );
		same( array_merge( [ 'connect', $queries[0], 'connect' ], $queries ), Server::$log, "$label, error $gone" );

		// It must not go on without a database, and not try forever.
		Server::expect( [ true ], [ $gone ] );
		same( 'ended', quietly( $action ), "$label, error $gone and no way back" );
		same( [ 'connect', $queries[0], 'connect' ], Server::$log, "$label, error $gone and no way back" );
	}

	// Any other error isn't a reason to connect again.
	Server::expect( [ true, true ], [ 1205 ] );
	try {
		quietly( $action );
	} catch ( \RuntimeException $e ) {
		// Missing configuration has its own error number.
	}
	same( [ 'connect', $queries[0] ], Server::$log, "$label, other error" );
}

// A setting that's already there isn't an error if it was only meant to be created.
Server::expect( [ true ], [ true, 1105 ] );
same( true, DB::setConfiguration( 'testwiki', 'wikiconfig', 'runpage', 'disable', true ), 'Setting to create' );
same( 0, strpos( end( Server::$log ), 'INSERT IGNORE INTO' ), 'Query for a setting to create' );
same( false, quietly( function () {
	return DB::setConfiguration( 'testwiki', 'wikiconfig', 'runpage', 'disable' );
} ), 'Setting that could not be saved' );

// Repeating a page after an edit conflict closes the connection before the page's own turn to close it.
Server::expect( [ true, true ], [ [] ] );
$db = new DB( new API() );
$db->closeResource();
$db->closeResource();
same( true, DB::accessArchiveCache( 'https://a.example/', 'https://b.example/' ), 'Query after closing' );

// Failed lookups count as "not in the database", and times that aren't known as empty.
$link = [ 'url' => 'https://example.org/', 'has_archive' => true, 'archive_url' => 'https://archive.example/1',
	'archive_time' => 'x', 'tagged_paywall' => false ];
Server::expect( [ true ], [ [], 1205, 1205 ] );
$db = new DB( new API() );
quietly( function () use ( $db, $link ) {
	$db->retrieveDBValues( $link, 1 );
} );
same( true, $db->dbValues[1]['createglobal'], 'Link that could not be looked up' );
// Nothing was ever loaded for this one.
$db->dbValues[2] = [ 'paywall_status' => 3 ];
Server::$log = [];
$db->updateDBValues();
same( 3, count( Server::$log ), 'Queries for a new link' );
if ( strpos( Server::$log[1], "'https://archive.example/1', '1', '4', DEFAULT, '1', '1', DEFAULT, DEFAULT, DEFAULT," ) === false ) {
	throw new \RuntimeException( 'Unknown archive time saved wrongly: ' . Server::$log[1] );
}

// PHP throws exceptions for database errors unless it's told not to before the first connection.
foreach ( [ 'Core/init.php' => 'DB::createConfigurationTable', 'statGen.php' => 'DB::createConfigurationTable',
	'update.php' => 'DB::', 'Cleanup Tools/cleanupDup.php' => 'DB::' ] as $file => $firstUse ) {
	$source = file_get_contents( __DIR__ . "/../app/src/$file" );
	$position = strpos( $source, 'mysqli_report( MYSQLI_REPORT_OFF );' );
	if ( $position === false || $position > strpos( $source, $firstUse ) ) {
		throw new \RuntimeException( "$file has to turn off exceptions for database errors" );
	}
}
