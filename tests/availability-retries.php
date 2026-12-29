<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

// Drive the production availability loop and its HTTP retry loop with a fake server,
// monotonic clock and sleep callback. No network requests or real sleeps occur.
function checkAvailabilityRetry( $name, $expected, $actual ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $name . ': expected ' . var_export( $expected, true ) .
			', got ' . var_export( $actual, true ) );
	}
}

function availabilityRetryResponse( $code, $rows = [], $duration = 0, $retryAfter = null, $headers = [] ) {
	return [
		'code' => $code,
		'error' => $code === 0 ? 'Connection timed out' : '',
		'headers' => $headers,
		'runtime_error' => array_change_key_case( $headers, CASE_LOWER )['x-archive-wayback-runtime-error'] ?? false,
		'body' => json_encode( [ 'results' => $rows ] ),
		'retry_after' => $retryAfter,
		'duration' => $duration,
	];
}

function runAvailabilityRetryScenario( $respond, $post, $centralized = false, $interruptSleep = false ) {
	$batch = new ReflectionMethod( API::class, 'queryAvailabilityBatch' );
	$http = new ReflectionMethod( API::class, 'requestWithRetries' );
	$delayMethod = new ReflectionMethod( API::class, 'retryDelay' );
	if ( PHP_VERSION_ID < 80100 ) {
		$batch->setAccessible( true );
		$http->setAccessible( true );
		$delayMethod->setAccessible( true );
	}
	$time = 0;
	$rounds = [];
	$transfers = [];
	$sleeps = [];
	$clock = static function () use ( &$time ) {
		return $time;
	};
	$pause = static function ( $seconds ) use ( &$time, &$sleeps, &$interruptSleep ) {
		if ( $seconds <= 0 || count( $sleeps ) >= 500 ) throw new RuntimeException( 'Invalid or unbounded sleep' );
		$sleeps[] = $seconds;
		if ( $interruptSleep && $seconds > 1 ) {
			$interruptSleep = false;
			$time++;
		} else {
			$time += $seconds;
		}
	};

	$request = static function ( $pending, $maxAttempts ) use (
		$respond, &$time, &$rounds, &$transfers, $http, $delayMethod, $clock, $pause, $centralized
	) {
		checkAvailabilityRetry( 'HTTP attempt limit', $centralized ? 3 : 1, $maxAttempts );
		$rounds[] = [ 'time' => $time, 'tags' => array_keys( $pending ), 'maxAttempts' => $maxAttempts ];
		$response = null;
		$body = $http->invoke(
			null,
			static function ( $metrics, $backoff, &$delay ) use (
				$respond, $pending, &$time, &$transfers, &$response, $delayMethod
			) {
				$index = count( $transfers );
				if ( $index >= 100 ) throw new RuntimeException( 'Unbounded HTTP transfers' );
				$transfers[] = [ 'time' => $time, 'tags' => array_keys( $pending ) ];
				$response = $respond( $time, $pending, $index );
				$time += $response['duration'];
				$delay = $delayMethod->invoke(
					null, $response['code'], $response['retry_after'], $backoff, 1700000000 + $time
				);
				return $delay === null ? $response['body'] : null;
			},
			[], $maxAttempts, $clock, $pause, 300
		);
		$response['body'] = (string)$body;
		return $response;
	};

	$initial = [ 'error' => false, 'results' => [], 'headers' => '', 'code' => 0, 'runtime_errors' => [] ];
	[ $result, $remaining, $lastBody ] = $batch->invoke( null, $post, $centralized, $initial, $request, $clock, $pause );
	return [
		'result' => $result,
		'remaining' => $remaining,
		'lastBody' => $lastBody,
		'rounds' => $rounds,
		'transfers' => $transfers,
		'sleeps' => $sleeps,
		'time' => $time,
	];
}

$one = [ 'a' => 'url=example.org/a&tag=a' ];
$two = $one + [ 'b' => 'url=example.org/b&tag=b' ];
$snapshot = [ 'url' => 'https://example.org/a', 'timestamp' => '20240101000000' ];
$rowA = [ 'tag' => 'a', 'archived_snapshots' => [ 'closest' => $snapshot ] ];
$rowB = [ 'tag' => 'b', 'archived_snapshots' => [] ];
$successA = availabilityRetryResponse( 200, [ $rowA ] );
$successB = availabilityRetryResponse( 200, [ $rowB ] );
$unavailable = availabilityRetryResponse( 503 );
$timeout = availabilityRetryResponse( 0, [], 300 );

$never = static function () {
	throw new RuntimeException( 'Unexpected HTTP transfer' );
};
$scenario = runAvailabilityRetryScenario( $never, [] );
checkAvailabilityRetry( 'empty batch', [], $scenario['rounds'] );

$scenario = runAvailabilityRetryScenario( static function () use ( $rowA, $rowB ) {
	return availabilityRetryResponse( 200, [ $rowA, $rowB ] );
}, $two );
checkAvailabilityRetry( 'ordinary snapshot and no-snapshot results', [ 'a' => $snapshot, 'b' => false ],
	$scenario['result']['results'] );
checkAvailabilityRetry( 'ordinary response needs one HTTP transfer', 1, count( $scenario['transfers'] ) );
checkAvailabilityRetry( 'ordinary response needs no sleep', [], $scenario['sleeps'] );

$scenario = runAvailabilityRetryScenario( static function ( $time, $pending ) use ( $successA, $successB ) {
	return isset( $pending['a'] ) ? $successA : $successB;
}, $two );
checkAvailabilityRetry( 'successful responses are preserved', [ 'a' => $snapshot, 'b' => false ],
	$scenario['result']['results'] );
checkAvailabilityRetry( 'resolved tag is not sent again', [ [ 'a', 'b' ], [ 'b' ] ],
	array_column( $scenario['rounds'], 'tags' ) );
checkAvailabilityRetry( 'successful partial reply needs no backoff', [], $scenario['sleeps'] );

// Fast 503 outages recover even after the 10-, 13- and 28-minute windows discussed in review.
foreach ( [ 600, 780, 1680 ] as $outage ) {
	$scenario = runAvailabilityRetryScenario( static function ( $time ) use ( $outage, $unavailable, $successA ) {
		return $time < $outage ? $unavailable : $successA;
	}, $one );
	checkAvailabilityRetry( "recover from $outage second outage", [ 'a' => $snapshot ], $scenario['result']['results'] );
	if ( $scenario['time'] < $outage || $scenario['time'] > $outage + 60 ) {
		throw new RuntimeException( 'Recovery did not occur at the next capped-backoff attempt' );
	}
	checkAvailabilityRetry( 'direct requests have no nested retries', count( $scenario['rounds'] ),
		count( $scenario['transfers'] ) );
}
$scenario = runAvailabilityRetryScenario( static function () use ( $unavailable ) {
	return $unavailable;
}, $one );
$starts = array_merge( [ 0, 1, 3, 7, 15, 31 ], range( 63, 1743, 60 ) );
checkAvailabilityRetry( 'persistent 503 uses growing, capped backoff', $starts, array_column( $scenario['transfers'], 'time' ) );
checkAvailabilityRetry( 'persistent direct failure stays a total failure', [], $scenario['result']['results'] );
checkAvailabilityRetry( 'persistent direct failure retains diagnostics', 503, $scenario['result']['code'] );
checkAvailabilityRetry( 'persistent direct failure leaves the URL pending', $one, $scenario['remaining'] );

// Respect even long Retry-After values without restarting another inner five-minute budget.
$rateLimited = availabilityRetryResponse( 429, [], 0, '600' );
$scenario = runAvailabilityRetryScenario( static function ( $time ) use ( $rateLimited, $successA ) {
	return $time < 780 ? $rateLimited : $successA;
}, $one );
checkAvailabilityRetry( 'rate limit recovery', [ 'a' => $snapshot ], $scenario['result']['results'] );
checkAvailabilityRetry( '600-second Retry-After respected', [ 0, 600, 1200 ],
	array_column( $scenario['transfers'], 'time' ) );
$scenario = runAvailabilityRetryScenario( static function () use ( $rateLimited ) {
	return $rateLimited;
}, $one );
checkAvailabilityRetry( 'no retry scheduled at inactivity boundary', [ 0, 600, 1200 ],
	array_column( $scenario['transfers'], 'time' ) );
checkAvailabilityRetry( 'no truncated Retry-After wait', [ 600, 600 ], $scenario['sleeps'] );
checkAvailabilityRetry( 'persistent rate limit remains unknown', [], $scenario['result']['results'] );

$scenario = runAvailabilityRetryScenario( static function ( $time ) use ( $successA ) {
	return $time < 120 ? availabilityRetryResponse( 429, [], 0, '120' ) : $successA;
}, $one, false, true );
checkAvailabilityRetry( 'interrupted Retry-After waits for remainder', [ 120, 119 ], $scenario['sleeps'] );
checkAvailabilityRetry( 'interrupted wait does not retry early', [ 0, 120 ], array_column( $scenario['transfers'], 'time' ) );

// Transfers count toward the inactivity budget, but an in-flight success is still accepted.
$scenario = runAvailabilityRetryScenario( static function ( $time ) use ( $timeout, $rowA ) {
	if ( $time + 300 < 1680 ) return $timeout;
	return availabilityRetryResponse( 200, [ $rowA ], max( 0, 1680 - $time ) );
}, $one );
checkAvailabilityRetry( 'recover from a 28-minute connection outage', 1680, $scenario['time'] );
checkAvailabilityRetry( '28-minute recovery result', [ 'a' => $snapshot ], $scenario['result']['results'] );
$scenario = runAvailabilityRetryScenario( static function () use ( $timeout ) {
	return $timeout;
}, $one );
checkAvailabilityRetry( 'persistent transfer timeout start times', [ 0, 301, 603, 907, 1215, 1531 ],
	array_column( $scenario['transfers'], 'time' ) );
checkAvailabilityRetry( 'in-flight transfer may finish after the budget', 1831, $scenario['time'] );
checkAvailabilityRetry( 'connection failure retains diagnostics', 'Connection timed out', $scenario['result']['error'] );
checkAvailabilityRetry( 'connection failure does not prove absence', [], $scenario['result']['results'] );

// Progress renews the inactivity budget, but only unfinished requests are retried.
$scenario = runAvailabilityRetryScenario( static function ( $time, $pending ) use ( $rateLimited, $successA, $successB ) {
	if ( isset( $pending['a'] ) ) return $time < 1200 ? $rateLimited : $successA;
	return $time < 2400 ? $rateLimited : $successB;
}, $two );
checkAvailabilityRetry( 'partial progress permits a 40-minute batch', 2400, $scenario['time'] );
checkAvailabilityRetry( 'long batch completes both lookups', [ 'a' => $snapshot, 'b' => false ],
	$scenario['result']['results'] );
checkAvailabilityRetry( 'progress renews the budget and drops resolved tags',
	[ [ 'a', 'b' ], [ 'a', 'b' ], [ 'a', 'b' ], [ 'b' ], [ 'b' ], [ 'b' ] ],
	array_column( $scenario['rounds'], 'tags' ) );

$scenario = runAvailabilityRetryScenario( static function ( $time, $pending ) use ( $successA, $rateLimited ) {
	return isset( $pending['a'] ) ? $successA : $rateLimited;
}, $two );
checkAvailabilityRetry( 'partial result survives persistent outage', [ 'a' => $snapshot, 'b' => null ],
	$scenario['result']['results'] );
checkAvailabilityRetry( 'only unresolved URL remains pending', [ 'b' => $two['b'] ], $scenario['remaining'] );

foreach ( [ 400, 401, 403, 404 ] as $code ) {
	$scenario = runAvailabilityRetryScenario( static function () use ( $code ) {
		return availabilityRetryResponse( $code );
	}, $one );
	checkAvailabilityRetry( "non-retryable HTTP $code stops", 1, count( $scenario['transfers'] ) );
	checkAvailabilityRetry( "non-retryable HTTP $code is not a negative lookup", [], $scenario['result']['results'] );
}

$runtimeError = [ 'tag' => 'a', 'archived_snapshots' => [], 'error' => [ 'code' => 'timeout' ] ];
$scenario = runAvailabilityRetryScenario( static function () use ( $runtimeError ) {
	return availabilityRetryResponse( 200, [ $runtimeError ] );
}, $one );
checkAvailabilityRetry( 'per-URL error attempt limit retained', 3, count( $scenario['transfers'] ) );
checkAvailabilityRetry( 'terminal per-URL error remains unknown', [ 'a' => null ], $scenario['result']['results'] );
checkAvailabilityRetry( 'per-URL error reason preserved', [ 'a' => 'timeout' ], $scenario['result']['runtime_errors'] );
$scenario = runAvailabilityRetryScenario( static function ( $time, $pending, $index ) use ( $runtimeError, $successA ) {
	return $index < 2 ? availabilityRetryResponse( 200, [ $runtimeError ] ) : $successA;
}, $one );
checkAvailabilityRetry( 'snapshot recovery clears runtime error', [], $scenario['result']['runtime_errors'] );
checkAvailabilityRetry( 'snapshot recovery result', [ 'a' => $snapshot ], $scenario['result']['results'] );

// The direct cap is still 50 rounds even when each successful partial reply renews the clock.
$many = [];
for ( $i = 0; $i < 51; $i++ ) {
	$many[$i] = "url=example.org/$i&tag=$i";
}
$scenario = runAvailabilityRetryScenario( static function ( $time, $pending ) {
	return availabilityRetryResponse( 200, [
		[ 'tag' => array_key_first( $pending ), 'archived_snapshots' => [] ]
	] );
}, $many );
checkAvailabilityRetry( 'direct round cap', 50, count( $scenario['transfers'] ) );
checkAvailabilityRetry( 'last unresolved tag remains unknown', null, $scenario['result']['results'][50] );
checkAvailabilityRetry( 'earlier negative lookups preserved', array_fill( 0, 50, false ),
	array_slice( $scenario['result']['results'], 0, 50 ) );

// The queue worker retains its previous three rounds, three HTTP attempts per round,
// fixed HTTP backoff, outer no-progress delay and per-ID result format.
$scenario = runAvailabilityRetryScenario( static function () use ( $unavailable ) {
	return $unavailable;
}, $one, true );
checkAvailabilityRetry( 'centralized retry rounds unchanged', [ 0, 3, 7 ], array_column( $scenario['rounds'], 'time' ) );
checkAvailabilityRetry( 'centralized HTTP attempts unchanged', [ 0, 1, 2, 3, 4, 5, 7, 8, 9 ],
	array_column( $scenario['transfers'], 'time' ) );
checkAvailabilityRetry( 'centralized total failure returns every tag', [ 'a' => null ], $scenario['result']['results'] );
$scenario = runAvailabilityRetryScenario( static function () {
	return availabilityRetryResponse( 429, [], 0, '120' );
}, $one, true );
checkAvailabilityRetry( 'centralized rate-limit retries unchanged', 9, count( $scenario['transfers'] ) );
checkAvailabilityRetry( 'centralized rate-limit timing unchanged', 723, $scenario['time'] );
$scenario = runAvailabilityRetryScenario( static function () use ( $timeout ) {
	return $timeout;
}, $one, true );
checkAvailabilityRetry( 'centralized transport failures unchanged', [ 0, 301, 603 ],
	array_column( $scenario['transfers'], 'time' ) );
$scenario = runAvailabilityRetryScenario( static function () use ( $runtimeError ) {
	return availabilityRetryResponse( 200, [ $runtimeError ] );
}, $two, true );
checkAvailabilityRetry( 'centralized terminal row and missing tag', [ 'a' => $runtimeError, 'b' => null ],
	$scenario['result']['results'] );
$scenario = runAvailabilityRetryScenario( static function () use ( $rowA, $rowB ) {
	return availabilityRetryResponse( 200, [ $rowA, $rowB ] );
}, $two, true );
checkAvailabilityRetry( 'centralized successful full response unchanged', [ 'a' => $rowA, 'b' => $rowB ],
	$scenario['result']['results'] );

echo "Availability retry regression tests passed.\n";
