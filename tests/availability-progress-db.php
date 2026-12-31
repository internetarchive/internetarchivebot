<?php

// Opt-in integration test against a disposable local MySQL/MariaDB instance.
// IABOT_TEST_MYSQL_SOCKET=/path/to/socket php tests/availability-progress-db.php
$socket = getenv( 'IABOT_TEST_MYSQL_SOCKET' );
if ( !$socket ) {
	echo "Skipping availability progress database test (IABOT_TEST_MYSQL_SOCKET not set).\n";
	exit( 0 );
}
if ( !extension_loaded( 'mysqli' ) ) throw new RuntimeException( 'mysqli is required' );

require_once __DIR__ . '/../app/src/Core/DB.php';

function expectSame( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $message . ': expected ' . var_export( $expected, true ) .
		                            ', got ' . var_export( $actual, true ) );
	}
}

mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
$connection = mysqli_connect( 'localhost', getenv( 'IABOT_TEST_MYSQL_USER' ) ?: 'root',
                              getenv( 'IABOT_TEST_MYSQL_PASSWORD' ) ?: '', null, 0, $socket );
$schema = 'iabot_availability_test_' . bin2hex( random_bytes( 8 ) );
$database = DB::quoteIdentifier( $schema );
mysqli_query( $connection, "CREATE DATABASE $database" );
try {
	define( 'SECONDARYDB', $schema );
	define( 'TESTMODE', false );
	define( 'IAVERBOSE', false );
	$db = new ReflectionProperty( DB::class, 'db' );
	$db->setAccessible( true );
	$db->setValue( null, $connection );

	DB::createAvailabilityRequestQueue();
	expectSame( '0', DB::getAvailabilityCompletionCount(), 'new queue starts at zero' );
	expectSame( false, DB::addAvailabilityRequest( '' ), 'empty payload is not queued' );
	$first = DB::addAvailabilityRequest( 'url=example.com' );
	$second = DB::addAvailabilityRequest( 'url=example.org' );
	$third = DB::addAvailabilityRequest( 'url=example.net' );
	if ( !$first || !$second || !$third ) throw new RuntimeException( 'Unable to queue test requests' );
	expectSame( '0', DB::getAvailabilityCompletionCount(), 'inserting requests is not progress' );
	expectSame( [], DB::collectCompletedAvailabilityRequests( [ $first, $second, $third ] ), 'pending rows not returned' );

	DB::updateAvailabilityRequest( $first, null, [ 'retry' => true ] );
	expectSame( '0', DB::getAvailabilityCompletionCount(), 'nonterminal data update does not advance count' );

	$response = [ 'tag' => 'first', 'archived_snapshots' => [] ];
	DB::updateAvailabilityRequest( $first, true, $response );
	expectSame( '1', DB::getAvailabilityCompletionCount(), 'success advances count' );
	DB::updateAvailabilityRequest( $first, true, [ 'duplicate' => true ] );
	DB::updateAvailabilityRequest( $first, false );
	DB::updateAvailabilityRequest( 0, false );
	expectSame( '1', DB::getAvailabilityCompletionCount(), 'duplicate and missing requests do not advance count' );

	$rows = DB::collectCompletedAvailabilityRequests( [ $first, $second ] );
	expectSame( [ $first ], array_keys( $rows ), 'partially completed batch returns only its completed row' );
	expectSame( 1, (int)$rows[$first]['request_status'], 'first terminal status preserved' );
	expectSame( $response, unserialize( $rows[$first]['response_data'], [ 'allowed_classes' => false ] ),
	            'terminal response preserved despite duplicate update' );
	expectSame( '1', DB::getAvailabilityCompletionCount(), 'collecting and deleting a row preserves progress' );
	expectSame( [], DB::collectCompletedAvailabilityRequests( [ $first, $second ] ), 'consumed row not returned twice' );
	$pendingIDs = array_keys( DB::getPendingAvailabilityRequests() );
	sort( $pendingIDs );
	expectSame( [ $second, $third ], $pendingIDs, 'pending requests not deleted' );

	DB::updateAvailabilityRequest( $third, false );
	expectSame( '2', DB::getAvailabilityCompletionCount(), 'terminal failure advances count' );
	expectSame( [], DB::collectCompletedAvailabilityRequests( [ $second ] ), 'unrelated completion not consumed' );
	$rows = DB::collectCompletedAvailabilityRequests( [ $third ] );
	expectSame( 2, (int)$rows[$third]['request_status'], 'terminal failure is collected' );
	expectSame( '2', DB::getAvailabilityCompletionCount(), 'unrelated completion remains observable after collection' );

	DB::createAvailabilityRequestQueue();
	expectSame( '2', DB::getAvailabilityCompletionCount(), 'reinitialization does not reset count' );
	expectSame( [], DB::collectCompletedAvailabilityRequests( [] ), 'empty selection is harmless' );

	// Adjacent large IDs must not be confused by numeric-string/float coercion.
	mysqli_query( $connection, "ALTER TABLE $database.externallinks_availability_requests AUTO_INCREMENT = 9007199254740992" );
	$largeFirst = DB::addAvailabilityRequest( 'url=example.com/large-first' );
	$largeSecond = DB::addAvailabilityRequest( 'url=example.com/large-second' );
	DB::updateAvailabilityRequest( $largeFirst, true, [] );
	DB::updateAvailabilityRequest( $largeSecond, true, [] );
	expectSame( [ $largeSecond ], array_keys( DB::collectCompletedAvailabilityRequests( [ (string)$largeSecond ] ) ),
	            'only the exact large request ID is consumed' );
	expectSame( [ $largeFirst ], array_keys( DB::collectCompletedAvailabilityRequests( [ (string)$largeFirst ] ) ),
	            'adjacent large ID remains available' );
	expectSame( '4', DB::getAvailabilityCompletionCount(), 'large IDs count correctly' );

	// Exercise the full unsigned range without relying on PHP's integer size.
	mysqli_query( $connection, "UPDATE $database.externallinks_availability_progress
		SET completion_count = 18446744073709551614 WHERE singleton_id = 1" );
	DB::updateAvailabilityRequest( $second, true, [] );
	expectSame( '18446744073709551615', DB::getAvailabilityCompletionCount(), 'BIGINT precision preserved' );
	expectSame( [ $second ], array_keys( DB::collectCompletedAvailabilityRequests( [ $second ] ) ),
	            'last request collected' );
	expectSame( [], DB::getPendingAvailabilityRequests(), 'all requests finished' );
	mysqli_query( $connection, "DELETE FROM $database.externallinks_availability_progress" );
	expectSame( null, DB::getAvailabilityCompletionCount(), 'missing counter row is not reported as zero' );

	// In mysqli strict mode, polling failures must be handled as unavailable readings.
	mysqli_query( $connection, "DROP TABLE $database.externallinks_availability_progress" );
	expectSame( null, DB::getAvailabilityCompletionCount(), 'failed counter query is not progress' );
	mysqli_query( $connection, "DROP TABLE $database.externallinks_availability_requests" );
	expectSame( false, DB::collectCompletedAvailabilityRequests( [ $first ] ), 'failed row query is not an empty success' );
} finally {
	mysqli_query( $connection, "DROP DATABASE $database" );
	mysqli_close( $connection );
}

echo "Availability progress database regression tests passed.\n";
