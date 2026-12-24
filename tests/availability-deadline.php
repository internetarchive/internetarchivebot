<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

class DB {
	public static $rows = [];
	public static $count = '0';
	public static $readFailure = false;
	public static $polls = [];
	public static $countReads = 0;
	public static $cleared = [];
	public static $inserts = [];

	public static function reset( $initialCount = '0' ) {
		self::$rows = self::$polls = self::$cleared = self::$inserts = [];
		self::$count = $initialCount;
		self::$readFailure = false;
		self::$countReads = 0;
	}

	public static function getAvailabilityCompletionCount() {
		self::$countReads++;
		return self::$count;
	}

	public static function collectCompletedAvailabilityRequests( $ids ) {
		self::$polls[] = $ids;
		if ( self::$readFailure ) return false;
		$completed = [];
		foreach ( $ids as $id ) {
			if ( empty( self::$rows[$id]['request_status'] ) ) continue;
			$completed[$id] = self::$rows[$id];
			unset( self::$rows[$id] );
			self::$cleared[] = $id;
		}
		return $completed;
	}

	public static function addAvailabilityRequest( $payload ) {
		return self::$inserts[$payload];
	}
}

function expectSame( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $message . ': expected ' . var_export( $expected, true ) .
		                            ', got ' . var_export( $actual, true ) );
	}
}

function row( $status, $data = null ) {
	return [ 'request_status' => $status, 'response_data' => $data ];
}

function runWait( $name, $ids, $events, $expected, $expectedTime, $initialCount = '0', $step = 60 ) {
	DB::reset( $initialCount );
	$time = 0;
	$applyEvent = static function ( $time ) use ( $events ) {
		$event = $events[$time] ?? [];
		if ( array_key_exists( 'count', $event ) ) DB::$count = $event['count'];
		if ( isset( $event['readFailure'] ) ) DB::$readFailure = $event['readFailure'];
		foreach ( $event['rows'] ?? [] as $id => $row ) DB::$rows[$id] = $row;
		foreach ( $event['remove'] ?? [] as $id ) unset( DB::$rows[$id] );
	};
	$applyEvent( 0 );
	$clock = static function () use ( &$time ) {
		return $time;
	};
	$pause = static function () use ( &$time, $step, $applyEvent, $name ) {
		$time += $step;
		if ( $time > 1800 ) throw new RuntimeException( "$name did not finish" );
		$applyEvent( $time );
	};
	$method = new ReflectionMethod( API::class, 'waitForAvailability' );
	$method->setAccessible( true );
	$rows = $method->invoke( null, $ids, $clock, $pause );
	expectSame( $expected, $rows, "$name: retained terminal rows" );
	expectSame( $expectedTime, $time, "$name: elapsed seconds" );
	expectSame( array_keys( $expected ), DB::$cleared, "$name: only terminal rows consumed once" );

	return DB::$polls;
}

$success = row( 1, 'response' );
$failure = row( 2 );
$pending = row( 0 );

putenv( 'IABOT_AVAILABILITY_BATCH_IDLE_SECONDS' );
runWait( 'empty batch', [], [], [], 0 );
expectSame( [], DB::$polls, 'empty batch performs no row reads' );
expectSame( 0, DB::$countReads, 'empty batch performs no counter reads' );

runWait( 'already complete', [ 4, 5 ], [ 0 => [ 'rows' => [ 4 => $success, 5 => $failure ] ] ],
         [ 4 => $success, 5 => $failure ], 0 );

runWait( 'stalled from the start', [ 4 ], [ 0 => [ 'rows' => [ 4 => $pending ] ] ], [], 300 );

runWait( 'busy queue for over twelve minutes', [ 4 ], [
	240 => [ 'count' => '13' ], 480 => [ 'count' => '14' ], 720 => [ 'count' => '15' ],
	780 => [ 'count' => '16', 'rows' => [ 4 => $success ] ],
], [ 4 => $success ], 780, '12' );

putenv( 'IABOT_AVAILABILITY_BATCH_IDLE_SECONDS=600' );
runWait( 'busy queue with abandoned request', [ 4, 5 ], [
	240 => [ 'count' => '1', 'rows' => [ 4 => $success ] ],
	480 => [ 'count' => '2' ], 720 => [ 'count' => '3' ]
], [ 4 => $success ], 840 );
runWait( 'collect before batch timeout', [ 4 ], [
	240 => [ 'count' => '1' ], 480 => [ 'count' => '2' ], 600 => [ 'rows' => [ 4 => $success ] ]
], [ 4 => $success ], 600 );
putenv( 'IABOT_AVAILABILITY_BATCH_IDLE_SECONDS=10' );
runWait( 'ignore unsafe short limit', [ 4 ], [ 240 => [ 'count' => '1' ] ], [], 540 );
putenv( 'IABOT_AVAILABILITY_BATCH_IDLE_SECONDS' );

runWait( 'external completion followed by stall', [ 4 ], [ 240 => [ 'count' => '1' ] ], [], 540 );

runWait( 'new enqueues and pending updates are not progress', [ 4 ], [
	60 => [ 'rows' => [ 8 => $pending ] ],
	240 => [ 'rows' => [ 4 => [ 'request_status' => 0, 'request_update' => 'later' ], 9 => $pending ] ],
], [], 300 );

runWait( 'progress exactly at inactivity boundary', [ 4 ], [
	300 => [ 'count' => '1' ], 600 => [ 'count' => '2', 'rows' => [ 4 => $success ] ],
], [ 4 => $success ], 600 );

runWait( 'progress just before inactivity boundary', [ 4 ], [
	298 => [ 'count' => '1' ], 598 => [ 'count' => '2', 'rows' => [ 4 => $success ] ],
], [ 4 => $success ], 598, '0', 2 );

$polls = runWait( 'partial success and failure are preserved despite missing request', [ 4, 5, 6 ], [
	0 => [ 'rows' => [ 4 => $pending, 5 => $pending, 6 => $pending ] ],
	60 => [ 'count' => '1', 'rows' => [ 4 => $success ] ],
	120 => [ 'count' => '2', 'rows' => [ 5 => $failure ], 'remove' => [ 6 ] ],
], [ 4 => $success, 5 => $failure ], 420 );
expectSame( [ 5, 6 ], $polls[2], 'collected ID is excluded from next poll' );
expectSame( [ 6 ], $polls[3], 'terminal failure is excluded from subsequent polls' );

runWait( 'incremental collection survives later row expiry', [ 4, 5 ], [
	60 => [ 'count' => '1', 'rows' => [ 4 => $success ] ],
	240 => [ 'count' => '2', 'remove' => [ 4 ] ],
	480 => [ 'count' => '3' ],
	720 => [ 'count' => '4', 'rows' => [ 5 => $failure ] ],
], [ 4 => $success, 5 => $failure ], 720 );

runWait( 'own terminal result counts even if global read is unavailable', [ 4, 5 ], [
	120 => [ 'rows' => [ 4 => $failure ] ],
], [ 4 => $failure ], 420, null );

runWait( 'first successful counter read is only a baseline', [ 4 ], [
	240 => [ 'count' => '1000' ],
], [], 300, null );

runWait( 'intermittent read failure keeps previous baseline', [ 4 ], [
	60 => [ 'count' => null, 'readFailure' => true ],
	120 => [ 'count' => '21', 'readFailure' => false ],
], [], 420, '20' );

runWait( 'persistent database read failures do not reset inactivity', [ 4, 5 ], [
	60 => [ 'count' => '1', 'rows' => [ 4 => $success ] ],
	120 => [ 'count' => null, 'readFailure' => true ],
], [ 4 => $success ], 360 );

runWait( 'counter decrease is not progress', [ 4 ], [
	240 => [ 'count' => '0' ],
], [], 300, '20' );

runWait( 'counter can advance after a reset', [ 4 ], [
	60 => [ 'count' => '0' ],
	240 => [ 'count' => '1' ],
], [], 540, '20' );

runWait( 'unsigned BIGINT increments remain distinguishable', [ 4 ], [
	240 => [ 'count' => '18446744073709551615' ],
], [], 540, '18446744073709551614' );

runWait( 'decimal digit boundary', [ 4 ], [ 240 => [ 'count' => '10' ] ], [], 540, '9' );

runWait( 'duplicate numeric-string IDs are collected once', [ 'a' => '4', 'b' => 4 ], [
	0 => [ 'rows' => [ 4 => $success ] ],
], [ 4 => $success ], 0 );
expectSame( [ [ 4 ] ], DB::$polls, 'duplicate IDs are deduplicated' );

// Exercise the actual queued API path without using cURL or the network.
$curl = new ReflectionProperty( API::class, 'globalCurl_handle' );
$curl->setAccessible( true );
$curl->setValue( null, new stdClass() );
DB::reset();
DB::$inserts = [ 'bad' => false, 'zero' => 0, 'string-zero' => '0' ];
$result = API::CDXQuery( [ 'a' => 'bad', 'b' => 'zero', 'c' => 'string-zero' ], false );
expectSame( [ 'a' => null, 'b' => null, 'c' => null ], $result['results'], 'all failed queue inserts are unknown' );
expectSame( array_fill_keys( [ 'a', 'b', 'c' ], 'Availability request was not queued' ),
            $result['runtime_errors'], 'each failed insert has a runtime error' );
expectSame( [], DB::$polls, 'no polling when every insert failed' );
expectSame( 0, DB::$countReads, 'no count reads when every insert failed' );

DB::reset();
$snapshot = [ 'url' => 'https://example.com/', 'timestamp' => '20200101000000' ];
DB::$inserts = [ 'bad' => false, 'ok' => '4', 'failed' => 5, 'empty' => 6, 'api-error' => 7 ];
DB::$rows = [
	4 => row( 1, serialize( [ 'archived_snapshots' => [ 'closest' => $snapshot ] ] ) ),
	5 => row( 2 ),
	6 => row( 1, serialize( [ 'archived_snapshots' => [] ] ) ),
	7 => row( 1, serialize( [ 'archived_snapshots' => [], 'runtime_error' => 'temporary API error' ] ) ),
];
$result = API::CDXQuery( [ 'not-queued' => 'bad', 'snapshot' => 'ok', 'failed' => 'failed',
                         'no-snapshot' => 'empty', 'api-error' => 'api-error' ], false );
expectSame( [ 'not-queued' => null, 'snapshot' => $snapshot, 'failed' => null,
              'no-snapshot' => false, 'api-error' => null ], $result['results'],
            'mixed inserts preserve request tags and result semantics' );
expectSame( [ 'not-queued' => 'Availability request was not queued', 'api-error' => 'temporary API error' ],
            $result['runtime_errors'], 'mixed inserts preserve individual runtime errors' );
expectSame( [ [ 4, 5, 6, 7 ] ], DB::$polls, 'poll only successfully inserted IDs' );
$curl->setValue( null, null );

echo "Availability queue polling regression tests passed.\n";
