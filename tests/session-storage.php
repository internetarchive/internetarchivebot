<?php

// Runs the interface's session class against a stand-in for the database.  The class is loaded into a namespace, so
// that its mysqli_...() calls end up at the functions below.

namespace SessionStorageTest;

use mysqli_sql_exception;
use RuntimeException;

const SESSIONSECRET = 'secret';

class Database {
	public static $rows = [];
	public static $failConnection = false;
	public static $failQueries = null;
	public static $log = [];
}

class Statement {
	public $query;
	public $parameters = [];
	public $result = [];
	public $output;
	public $num_rows = 0;
	public $affected_rows = 0;
}

function mysqli_init() {
	return new \stdClass();
}

function mysqli_real_connect( $connection ) {
	if ( Database::$failConnection ) throw new mysqli_sql_exception( 'Connection refused', 2002 );

	return $connection->connected = true;
}

function connected( $connection ) {
	// This is what PHP does for a connection that failed or was closed.
	if ( empty( $connection->connected ) ) throw new \Error( 'mysqli object is not fully initialized' );

	return true;
}

function mysqli_autocommit( $connection, $mode ) {
	return connected( $connection );
}

function mysqli_set_charset( $connection, $charset ) {
	return connected( $connection );
}

function mysqli_query( $connection, $query ) {
	return connected( $connection );
}

function mysqli_close( $connection ) {
	connected( $connection );
	$connection->connected = false;

	return true;
}

function mysqli_prepare( $connection, $query ) {
	connected( $connection );
	if ( Database::$failQueries !== null && strpos( $query, Database::$failQueries ) === 0 ) {
		throw new mysqli_sql_exception( 'Made to fail', 1105 );
	}
	$statement = new Statement();
	$statement->query = $query;

	return $statement;
}

function mysqli_stmt_bind_param( Statement $statement, $types, &...$parameters ) {
	$statement->parameters = $parameters;

	return true;
}

function mysqli_stmt_execute( Statement $statement ) {
	$id = $statement->parameters[0];
	$statement->result = [];
	if ( strpos( $statement->query, 'REPLACE' ) === 0 ) {
		Database::$rows[$id] = [ 'time' => $statement->parameters[1], 'data' => $statement->parameters[2],
		                         'session_key' => $statement->parameters[3] ];
	} elseif ( strpos( $statement->query, 'DELETE FROM externallinks_sessions WHERE id' ) === 0 ) {
		unset( Database::$rows[$id] );
	} elseif ( strpos( $statement->query, 'DELETE' ) === 0 ) {
		$count = count( Database::$rows );
		Database::$rows = array_filter( Database::$rows, function ( $row ) use ( $id ) {
			return $row['time'] >= $id;
		} );
		$statement->affected_rows = $count - count( Database::$rows );
	} elseif ( isset( Database::$rows[$id] ) ) {
		preg_match( '/^SELECT (\w+)/', $statement->query, $column );
		$row = [ 'id' => $id ] + Database::$rows[$id];
		$statement->result = [ $row[$column[1]] ];
	}
	$statement->num_rows = count( $statement->result );

	return true;
}

function mysqli_stmt_store_result( Statement $statement ) {
	return true;
}

function mysqli_stmt_bind_result( Statement $statement, &$output ) {
	$output = null;
	$statement->output = &$output;

	return true;
}

function mysqli_stmt_fetch( Statement $statement ) {
	if ( !$statement->result ) return null;
	$statement->output = array_shift( $statement->result );

	return true;
}

function mysqli_stmt_num_rows( Statement $statement ) {
	return $statement->num_rows;
}

function mysqli_stmt_affected_rows( Statement $statement ) {
	return $statement->affected_rows;
}

function error_log( $message ) {
	Database::$log[] = $message;

	return true;
}

function check( $condition, $message ) {
	if ( !$condition ) throw new RuntimeException( $message );
}

eval( 'namespace SessionStorageTest; use mysqli_sql_exception; use SessionHandlerInterface; use SessionIdInterface; ' .
      'use SessionUpdateTimestampHandlerInterface; ?>' . file_get_contents( __DIR__ . '/../app/src/html/Includes/session.php' )
);

$sessionUseDB = true;
$sessionHttpOnly = true;
$sessionSecure = false;
$sessionSSL = false;
$sessionLifeTime = '30 days';
$sessionHost = $sessionUser = $sessionPass = $sessionDB = '';
$sessionPort = 0;

// Tests run without a browser.  Collect the output, or PHP refuses to start another session.
ob_start();
ini_set( 'session.use_cookies', 0 );
ini_set( 'session.gc_probability', 0 );
$sessions = new Session();

function start( $sessions, $id ) {
	if ( session_status() === PHP_SESSION_ACTIVE ) session_write_close();
	unset( $GLOBALS['_SESSION'] );
	session_id( $id );
	$sessions->start();

	return session_status() === PHP_SESSION_ACTIVE;
}

foreach ( [ 0, 1 ] as $strict ) {
	// PHP 8.6 turns this on by default.
	if ( session_status() === PHP_SESSION_ACTIVE ) session_write_close();
	ini_set( 'session.use_strict_mode', $strict );
	Database::$rows = [];

	check( start( $sessions, '' ) && $_SESSION === [], 'A new visitor gets no empty session' );
	$id = session_id();
	$content = [ 'username' => "Jörg O'Neil", 'nested' => [ 1.5, null, "a\0b" ] ];
	$_SESSION = $content;
	session_write_close();
	check( array_keys( Database::$rows ) === [ $id ], 'The session was not stored' );
	check( strpos( base64_decode( Database::$rows[$id]['data'] ), 'username' ) === false, 'The session is not encrypted' );

	check( start( $sessions, $id ) && session_id() === $id && $_SESSION === $content, 'The session was lost' );

	// A visit that changes nothing still has to keep the session from expiring.
	Database::$rows[$id]['time'] = 1;
	session_write_close();
	check( Database::$rows[$id]['time'] > 1, 'The time of an unchanged session was not updated' );

	check( start( $sessions, 'unknown0unknown0unknown0' ) && $_SESSION === [], 'An unknown ID got a session' );
	$keptUnknownID = session_id() === 'unknown0unknown0unknown0';
	check( $strict ? !$keptUnknownID : $keptUnknownID, 'Strict mode has no effect on unknown IDs' );

	check( start( $sessions, $id ) && session_regenerate_id( true ) && session_id() !== $id && $_SESSION === $content,
	       'The session did not move to its new ID'
	);
	check( !isset( Database::$rows[$id] ), 'The session is still stored under its old ID' );

	$id = session_id();
	session_write_close();
	$stored = Database::$rows[$id];
	Database::$log = [];

	// Nobody is logged out for good because the database was away for a moment.
	Database::$failConnection = true;
	check( !start( $sessions, $id ) && $_SESSION === [], 'A session was started without a database' );
	Database::$failConnection = false;
	foreach ( [ 'SELECT data', 'SELECT session_key' ] as $query ) {
		Database::$failQueries = $query;
		check( !start( $sessions, $id ) && $_SESSION === [], "A session was started although \"$query\" failed" );
		Database::$failQueries = null;
	}
	check( count( Database::$log ) === 3, 'A database error was not logged' );
	check( Database::$rows[$id] === $stored, 'A session that could not be read was overwritten' );
	Database::$failQueries = 'SELECT id';
	check( start( $sessions, $id ) && session_id() === $id && $_SESSION === $content,
	       'The session was lost because its ID could not be checked'
	);
	Database::$log = [];
	Database::$failQueries = 'REPLACE';
	$_SESSION['new'] = 1;
	@session_write_close();
	check( count( Database::$log ) === 1 && Database::$rows[$id] === $stored, 'Failing to save the session was not noticed' );
	Database::$failQueries = null;
	check( start( $sessions, $id ) && $_SESSION === $content, 'The session was lost with the database' );

	Database::$rows['old'] = [ 'time' => 5, 'data' => '', 'session_key' => '' ];
	check( session_gc() === 1 && !isset( Database::$rows['old'] ), 'The wrong sessions were cleaned up' );
}
session_write_close();
ob_end_flush();

echo "Session storage regression tests passed.\n";
