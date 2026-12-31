<?php

// The interface's database class has to survive a lost connection, with exceptions for database errors (the interface
// and its worker) and without them (statGen.php).  It's loaded into a namespace, so that its mysqli_...() calls end up at
// the functions below.

namespace InterfaceDatabaseTest;

use Exception;
use mysqli_sql_exception;
use RuntimeException;

const HOST = '', USER = '', PASS = '', DB = 'bot', SECONDARYDB = 'bot', PORT = 0, IABOTDBSSL = false;

class Server {
	public static $exceptions = false;
	public static $available = true;
	public static $connections = 0;
	public static $queries = [];
}

class DB {
	public static function quoteIdentifier( $name ) {
		return "`$name`";
	}
}

class DBResHandler {
}

function mysqli_init() {
	return (object)[ 'connected' => null, 'error' => 0 ];
}

// PHP does the same: an exception, or false.
function failed( $error ) {
	if ( Server::$exceptions ) throw new mysqli_sql_exception( 'Made to fail', $error );

	return false;
}

function mysqli_real_connect( $connection ) {
	if ( !Server::$available ) return failed( 2002 );
	Server::$connections++;

	return $connection->connected = true;
}

function connected( $connection ) {
	// This is what PHP does for a connection that failed or was closed.
	if ( $connection->connected === null ) throw new \Error( 'mysqli object is not fully initialized' );

	return $connection->connected;
}

function mysqli_connect_errno() {
	return 2002;
}

function mysqli_connect_error() {
	return 'Connection refused';
}

function mysqli_autocommit( $connection, $mode ) {
	return connected( $connection );
}

function mysqli_set_charset( $connection, $charset ) {
	return connected( $connection );
}

function mysqli_query( $connection, $query ) {
	if ( !connected( $connection ) ) return failed( $connection->error );
	Server::$queries[] = $query;

	return true;
}

function mysqli_prepare( $connection, $query ) {
	return connected( $connection ) ? $connection : failed( $connection->error );
}

function mysqli_stmt_bind_param( $statement, $types, &...$parameters ) {
	return true;
}

function mysqli_stmt_execute( $statement ) {
	return true;
}

function mysqli_stmt_close( $statement ) {
	return true;
}

function mysqli_errno( $connection ) {
	connected( $connection );

	return $connection->error;
}

function mysqli_error( $connection ) {
	return (string)mysqli_errno( $connection );
}

function mysqli_escape_string( $connection, string $text ) {
	connected( $connection );

	return addslashes( $text );
}

function mysqli_close( $connection ) {
	connected( $connection );
	$connection->connected = null;

	return true;
}

function error_log( $message ) {
	return true;
}

// Only used to call the class's queries by name
function call_user_func_array( $function, $parameters ) {
	return ( __NAMESPACE__ . "\\$function" )( ...$parameters );
}

function check( $condition, $message ) {
	if ( !$condition ) throw new RuntimeException( $message );
}

eval( 'namespace InterfaceDatabaseTest; use Exception; use mysqli; use mysqli_sql_exception; ?>' .
      file_get_contents( __DIR__ . '/../app/src/html/Includes/DB2.php' )
);

$database = new DB2();
$property = new \ReflectionProperty( DB2::class, 'db' );
$disconnect = function ( $error ) use ( $database, $property ) {
	$property->getValue( $database )->connected = false;
	$property->getValue( $database )->error = $error;
};
$calls = [
	function () use ( $database ) {
		return $database->queryDB( 'UPDATE test' );
	},
	function () use ( $database ) {
		return $database->executePrepared( 'UPDATE test SET a = ?', 'i', [ 1 ] );
	}
];

$message = function ( $call ) {
	try {
		return $call();
	} catch ( Exception $e ) {
		return $e->getCode();
	}
};

foreach ( [ false, true ] as Server::$exceptions ) {
	foreach ( $calls as $call ) {
		// The server's own message about an idle connection has a different number.
		foreach ( [ 2006, 4031 ] as $error ) {
			$disconnect( $error );
			$connections = Server::$connections;
			check( $call() === true && Server::$connections === $connections + 1, "Didn't reconnect after error $error" );
		}
		// Other errors end the page or the worker, where they are exceptions.
		$disconnect( 1064 );
		check( $message( $call ) === ( Server::$exceptions ? 1064 : false ) && Server::$connections === $connections + 1,
		       'Another error was handled wrongly'
		);

		// Nothing works without the server.
		$disconnect( 2006 );
		Server::$available = false;
		check( $message( $call ) === 20000, 'The failed reconnection was not reported' );
		Server::$available = true;
		$database->reconnect();
		check( $call() === true, "Didn't reconnect when the server came back" );
	}
}

// Values that aren't known are stored as empty text.
check( $database->sanitize( null ) === '', 'Null was not escaped as an empty text' );
$database->insertLogEntry( 'wiki', 'wiki', 'type', 'action', null, null, null, null, 0, null );
check( strpos( end( Server::$queries ), "'action', '', '', '', DEFAULT, '0', '' );" ) !== false,
       'Unexpected log entry: ' . end( Server::$queries )
);

echo "Interface database regression tests passed.\n";
