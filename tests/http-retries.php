<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

define( 'WIKIPEDIA', 'testwiki' );
define( 'API', 'https://wiki.example/w/api.php' );
define( 'OAUTH', 'https://wiki.example/w/index.php?title=Special:OAuth' );
$localizationAPI = 'https://meta.example/w/api.php';
$accessibleWikis = [ WIKIPEDIA => [ 'i18nsource' => $localizationAPI ] ];

$retryDelay = new ReflectionMethod( API::class, 'retryDelay' );
$requestRetryTimeLimit = new ReflectionMethod( API::class, 'requestRetryTimeLimit' );
$requestWithRetries = new ReflectionMethod( API::class, 'requestWithRetries' );

$checks = 0;

function checkRetry( $name, $expected, $actual ) {
	global $checks;
	$checks++;
	if ( $expected !== $actual ) {
		throw new RuntimeException( $name . ': expected ' . var_export( $expected, true ) .
			', got ' . var_export( $actual, true ) );
	}
}

$now = gmmktime( 12, 0, 0, 12, 1, 2026 );
$httpDate = static function ( $offset ) use ( $now ) {
	return gmdate( 'D, d M Y H:i:s \G\M\T', $now + $offset );
};

// Retry only the same transient HTTP statuses as before; 400 and transport errors are not retried.
foreach ( [ 0, 100, 200, 204, 301, 304, 400, 401, 403, 404, 405, 410, 418, 422, 425, 499 ] as $status ) {
	checkRetry( "HTTP $status", null, $retryDelay->invoke( null, $status, '60', 8, $now ) );
}
foreach ( [ 408, 409, 500, 501, 502, 503, 504, 507, 599 ] as $status ) {
	checkRetry( "HTTP $status initial delay", 1, $retryDelay->invoke( null, $status, null, 1, $now ) );
	checkRetry( "HTTP $status growing delay", 16, $retryDelay->invoke( null, $status, null, 16, $now ) );
	checkRetry( "HTTP $status capped backoff", 60, $retryDelay->invoke( null, $status, null, 60, $now ) );
}

// Delay-seconds: normal values, boundaries, OWS, leading zeros and numbers too large for a PHP integer.
foreach ( [
	[ '0', 1 ], [ '1', 1 ], [ '2', 2 ], [ '59', 59 ], [ '60', 60 ], [ '61', 61 ],
	[ '299', 299 ], [ '300', 300 ], [ '599', 599 ], [ '600', 600 ], [ '601', 600 ], [ '900', 600 ],
	[ '000005', 5 ], [ " \t42\t ", 42 ], [ '000000', 1 ],
	[ (string)PHP_INT_MAX, 600 ], [ str_repeat( '9', 1000 ), 600 ],
	[ str_repeat( '0', 1000 ) . '27', 27 ]
] as $i => $case ) {
	checkRetry( "numeric Retry-After case $i", $case[1], $retryDelay->invoke( null, 429, $case[0], 1, $now ) );
}

// Invalid/missing headers must fall back to the growing delay, not an arbitrary relative date.
foreach ( [
	null, false, 12, [], '', ' ', "\t", 'bad', '-5', '+5', '3.5', '1e2', 'NaN', 'INF',
	'0x20', '1, 2', '1 2', 'tomorrow', '+10 minutes', '2026-12-01 12:02:00',
	"12\r\n", "12\0", "1\t2", str_repeat( 'a', 1000 ),
	'١٢', '１２', 'Tue, 31 Feb 2026 12:02:00 GMT',
	'Tue, 01 Dec 2026 25:00:00 GMT', 'Mon, 01 Dec 2026 12:02:00 GMT',
	'Tue, 01 Dec 2026 12:02:00 PST'
] as $i => $header ) {
	checkRetry( "invalid Retry-After case $i", 8, $retryDelay->invoke( null, 429, $header, 8, $now ) );
}

// HTTP-date must use GMT even if the process is configured for another time zone.
$originalZone = date_default_timezone_get();
date_default_timezone_set( 'Pacific/Auckland' );
try {
	foreach ( [
		[ -3600, 1 ], [ -1, 1 ], [ 0, 1 ], [ 1, 1 ], [ 23, 23 ], [ 60, 60 ],
		[ 299, 299 ], [ 600, 600 ], [ 601, 600 ], [ 86400, 600 ]
	] as $case ) {
		checkRetry( "HTTP-date offset $case[0]", $case[1], $retryDelay->invoke( null, 429, $httpDate( $case[0] ), 1, $now ) );
	}
	$obsoleteDate = gmdate( 'l, d-M-y H:i:s \G\M\T', $now + 35 );
	$asctimeDate = gmdate( 'D M ', $now + 35 ) .
		str_pad( gmdate( 'j', $now + 35 ), 2, ' ', STR_PAD_LEFT ) . gmdate( ' H:i:s Y', $now + 35 );
	checkRetry( 'RFC 850 date', 35, $retryDelay->invoke( null, 429, $obsoleteDate, 1, $now ) );
	checkRetry( 'asctime date', 35, $retryDelay->invoke( null, 429, $asctimeDate, 1, $now ) );
	checkRetry( 'expired date does not reset backoff', 32, $retryDelay->invoke( null, 429, $httpDate( -1 ), 32, $now ) );
} finally {
	date_default_timezone_set( $originalZone );
}
checkRetry( 'short header does not reset backoff', 16, $retryDelay->invoke( null, 429, '2', 16, $now ) );
checkRetry( 'long header overrides backoff', 120, $retryDelay->invoke( null, 429, '120', 60, $now ) );

// Exercise the actual retry loop with simulated transfers and a monotonic clock.
// A response is [status, Retry-After, body, optional transfer duration]. Repeat the final response if needed.
function runRetryScenario( $responses, $maxAttempts = 0, $metrics = false, $sleepEffects = [],
	$url = 'https://archive.example/api', $clockOrigin = 0
) {
	global $retryDelay, $requestRetryTimeLimit, $requestWithRetries, $now;
	$elapsed = 0;
	$attempts = [];
	$sleeps = [];
	$data = $requestWithRetries->invoke(
		null,
		static function ( $attemptMetrics, $backoff, &$delay ) use ( $responses, &$attempts, &$elapsed, $retryDelay, $now ) {
			$index = count( $attempts );
			if ( $index >= 320 ) throw new RuntimeException( 'Retry loop did not terminate' );
			$response = $responses[min( $index, count( $responses ) - 1 )];
			$attempts[] = [ 'time' => $elapsed, 'backoff' => $backoff, 'metrics' => $attemptMetrics ];
			$elapsed += $response[3] ?? 0;
			$delay = $retryDelay->invoke( null, $response[0], $response[1], $backoff, $now + (int)$elapsed );
			return $response[2];
		},
		$metrics, $maxAttempts,
		static function () use ( &$elapsed, $clockOrigin ) {
			return $clockOrigin + $elapsed;
		},
		static function ( $seconds ) use ( &$elapsed, &$sleeps, $sleepEffects ) {
			if ( !is_int( $seconds ) || $seconds <= 0 || count( $sleeps ) >= 320 ) {
				throw new RuntimeException( 'Invalid or unbounded sleep' );
			}
			$elapsed += $sleepEffects[count( $sleeps )] ?? $seconds;
			$sleeps[] = $seconds;
		},
		$requestRetryTimeLimit->invoke( null, $url )
	);
	return [ 'data' => $data, 'attempts' => $attempts, 'sleeps' => $sleeps, 'elapsed' => $elapsed ];
}

function checkScenario( $name, $expectedData, $expectedSleeps, $expectedAttempts, $scenario ) {
	checkRetry( "$name response", $expectedData, $scenario['data'] );
	checkRetry( "$name sleeps", $expectedSleeps, $scenario['sleeps'] );
	checkRetry( "$name attempt count", $expectedAttempts, count( $scenario['attempts'] ) );
	checkRetry( "$name attempt metrics", range( 1, $expectedAttempts ),
		array_map( static function ( $attempt ) { return $attempt['metrics']['aggregation_fields']['ra'];
        },
			$scenario['attempts'] )
	);
}

$unavailable = [ 503, null, 'service unavailable' ];
$success = [ 200, null, '{"success":true}' ];
$badRequest = [ 400, '60', '{"error":"bad request"}' ];
$defaultSleeps = [ 1, 2, 4, 8, 16, 32, 60, 60, 60 ];

$scenario = runRetryScenario( array_merge( array_fill( 0, 5, $unavailable ), [ $success ] ) );
checkScenario( 'recover after five failures', $success[2], [ 1, 2, 4, 8, 16 ], 6, $scenario );
checkRetry( 'recovery at 31 seconds', 31, $scenario['elapsed'] );

$scenario = runRetryScenario( [ $unavailable ] );
checkScenario( 'persistent third-party outage', null, $defaultSleeps, 10, $scenario );
checkRetry( 'backoff caps and attempt start times', [ 0, 1, 3, 7, 15, 31, 63, 123, 183, 243 ],
	array_column( $scenario['attempts'], 'time' ) );
checkRetry( 'backoff sequence', [ 1, 2, 4, 8, 16, 32, 60, 60, 60, 60 ],
	array_column( $scenario['attempts'], 'backoff' ) );
checkScenario( 'recover after several minutes', $success[2], $defaultSleeps, 10,
	runRetryScenario( array_merge( array_fill( 0, 9, $unavailable ), [ $success ] ) ) );
checkScenario( 'negative attempt limit uses default', null, $defaultSleeps, 10,
	runRetryScenario( [ $unavailable ], -1 ) );

// Recover on the first attempt after a 30-minute wiki outage.
$longOutage = array_merge( array_fill( 0, 35, $unavailable ), [ $success ] );
$wikiSleeps = array_merge( [ 1, 2, 4, 8, 16, 32 ], array_fill( 0, 29, 60 ) );
$scenario = runRetryScenario( $longOutage, 0, false, [], API );
checkScenario( 'wiki recovers after 30 minutes', $success[2], $wikiSleeps, 36, $scenario );
checkRetry( 'first attempt after the wiki recovers', 1803, $scenario['attempts'][35]['time'] );
checkScenario( 'same outage on a third-party endpoint', null, $defaultSleeps, 10, runRetryScenario( $longOutage ) );

foreach ( [ API, $localizationAPI, OAUTH, OAUTH . '/identify' ] as $wikiURL ) {
	checkScenario( "wiki honors a five-minute Retry-After at $wikiURL", $success[2], [ 300 ], 2,
		runRetryScenario( [ [ 429, '300', 'rate limited' ], $success ], 0, false, [], $wikiURL ) );
}
checkScenario( 'a third-party URL containing the wiki OAuth URL keeps its deadline', null, [], 1,
	runRetryScenario( [ [ 429, '300', 'rate limited' ], $success ], 0, false, [],
		'https://archive.example/?target=' . OAUTH . '/identify'
	) );
checkScenario( 'explicit wiki attempt limit', null, [ 1, 1 ], 3,
	runRetryScenario( $longOutage, 3, false, [], API ) );
checkScenario( 'wiki 400 returned immediately', $badRequest[2], [], 1,
	runRetryScenario( [ $badRequest, $success ], 0, false, [], API ) );

// Only the configured wiki endpoints get deadline-free retries.
$rateLimited = [ [ 429, '600', 'rate limited' ], $success ];
foreach ( [
	'archive API' => 'https://archive.example/api',
	'other wiki API' => 'https://other-wiki.example/w/api.php',
	'similar wiki hostname' => 'https://wiki.example.archive.example/w/api.php',
	'unrelated path on the configured wiki' => 'https://wiki.example/robots.txt',
	'longer OAuth title' => OAUTH . 'Other/identify',
	'encoded OAuth URL in an external query' => 'https://archive.example/?target=' . rawurlencode( OAUTH . '/identify' ),
	'longer localization endpoint' => $localizationAPI . '/extra',
] as $name => $url ) {
	checkScenario( "$name keeps its deadline", null, [], 1,
		runRetryScenario( $rateLimited, 0, false, [], $url ) );
}

$replacementLocalizationAPI = 'https://new-meta.example/w/api.php';
$accessibleWikis[WIKIPEDIA]['i18nsource'] = $replacementLocalizationAPI;
try {
	checkScenario( 'updated localization endpoint gets wiki retries', $success[2], [ 600 ], 2,
		runRetryScenario( $rateLimited, 0, false, [], $replacementLocalizationAPI ) );
	checkScenario( 'previous localization endpoint keeps its deadline', null, [], 1,
		runRetryScenario( $rateLimited, 0, false, [], $localizationAPI ) );
} finally {
	$accessibleWikis[WIKIPEDIA]['i18nsource'] = $localizationAPI;
}

// Both Retry-After formats use the remaining time after a transfer.
foreach ( [
	[ 'delay-seconds just inside the deadline', '297', 2, 297, true ],
	[ 'delay-seconds at the deadline', '298', 2, 298, false ],
	[ 'delay-seconds after the deadline', '299', 2, 299, false ],
	[ 'HTTP date just inside the deadline', $httpDate( 299 ), 2, 297, true ],
	[ 'HTTP date at the deadline', $httpDate( 300 ), 2, 298, false ],
	[ 'HTTP date after the deadline', $httpDate( 301 ), 2, 299, false ],
	[ 'HTTP date after a long transfer', $httpDate( 450 ), 310, 140, false ],
	[ 'HTTP date expired during a long transfer', $httpDate( 300 ), 310, 1, false ],
	[ 'oversized delay-seconds', '9999999999999999999', 3, 600, false ],
] as [ $name, $header, $transfer, $wait, $fits ] ) {
	$responses = [ [ 429, $header, 'rate limited', $transfer ], $success ];
	$scenario = runRetryScenario( $responses, 0, false, [], $localizationAPI, 50000 );
	checkScenario( "$name on the wiki", $success[2], [ $wait ], 2, $scenario );
	checkRetry( "$name attempt start times", [ 0, $transfer + $wait ], array_column( $scenario['attempts'], 'time' ) );
	checkScenario( "$name on a third-party endpoint", $fits ? $success[2] : null, $fits ? [ $wait ] : [], $fits ? 2 : 1,
		runRetryScenario( $responses, 0, false, [], 'https://archive.example/api', 50000 ) );
}

// The third-party deadline does not reset when another transfer begins.
$cumulativeTransfers = [
	[ 503, null, 'first failure', 100 ],
	[ 503, null, 'second failure', 100 ],
	[ 503, null, 'third failure', 96 ],
	$success,
];
$scenario = runRetryScenario( $cumulativeTransfers );
checkScenario( 'third-party deadline includes all transfers and waits', null, [ 1, 2 ], 3, $scenario );
checkRetry( 'third-party elapsed time on final failure', 299, $scenario['elapsed'] );
$scenario = runRetryScenario( $cumulativeTransfers, 0, false, [], OAUTH . '/identify' );
checkScenario( 'wiki retries after the cumulative deadline', $success[2], [ 1, 2, 4 ], 4, $scenario );
checkRetry( 'wiki attempt start times include previous transfers', [ 0, 101, 203, 303 ], array_column( $scenario['attempts'], 'time' ) );

$scenario = runRetryScenario( [
	[ 429, '600', 'rate limited' ], [ 503, '300', 'unavailable' ],
	[ 429, '0', 'rate limited' ], [ 409, null, 'conflict' ], $success,
], -1, false, [], API );
checkScenario( 'wiki backoff continues growing after a long Retry-After', $success[2], [ 600, 2, 4, 8 ], 5, $scenario );
checkRetry( 'wiki backoff is independent of Retry-After', [ 1, 2, 4, 8, 16 ], array_column( $scenario['attempts'], 'backoff' ) );

checkScenario( 'mixed retryable statuses', $success[2], [ 1, 2, 4, 8, 16 ], 6, runRetryScenario( [
	[ 500, null, 'error' ], [ 408, null, 'error' ], [ 409, null, 'error' ],
	[ 429, 'malformed', 'error' ], [ 504, null, 'error' ], $success
] ) );
checkScenario( '429 without Retry-After', null, $defaultSleeps, 10,
	runRetryScenario( [ [ 429, null, 'rate limited' ] ] ) );
checkScenario( '429 respects header and continues backoff', $success[2], [ 25, 2, 4 ], 4, runRetryScenario( [
	[ 429, '25', 'rate limited' ], [ 429, '0', 'rate limited' ], [ 429, 'invalid', 'rate limited' ], $success
] ) );
checkScenario( 'HTTP-date wait', $success[2], [ 12 ], 2,
	runRetryScenario( [ [ 429, $httpDate( 12 ), 'rate limited' ], $success ] ) );
checkScenario( 'HTTP-date accounts for transfer time', $success[2], [ 7 ], 2,
	runRetryScenario( [ [ 429, $httpDate( 12 ), 'rate limited', 5 ], $success ] ) );
checkScenario( 'Retry-After fits just inside window', $success[2], [ 299 ], 2,
	runRetryScenario( [ [ 429, '299', 'rate limited' ], $success ] ) );
foreach ( [ '300', '301', '600', '9999999999999999999' ] as $header ) {
	checkScenario( "Retry-After $header exceeds window", null, [], 1,
		runRetryScenario( [ [ 429, $header, 'rate limited' ], $success ] ) );
}
checkScenario( 'Retry-After exceeds remaining window after transfer', null, [], 1,
	runRetryScenario( [ [ 429, '299', 'rate limited', 1 ], $success ] ) );
checkScenario( 'no shortened wait near deadline', null, [ 1 ], 2,
	runRetryScenario( [ [ 503, null, 'unavailable', 297 ], $unavailable ] ) );
checkScenario( 'transfer consumes entire window', null, [], 1,
	runRetryScenario( [ [ 503, null, 'unavailable', 300 ] ] ) );
checkScenario( 'fractional time remaining cannot fit wait', null, [], 1,
	runRetryScenario( [ [ 503, null, 'unavailable', 299.5 ] ] ) );
checkScenario( 'in-flight success after deadline is returned', 'late success', [], 1,
	runRetryScenario( [ [ 200, null, 'late success', 301 ] ] ) );
checkScenario( 'oversleep consumes deadline', null, [ 1 ], 1, runRetryScenario( [ $unavailable, $success ], 0, false, [ 300 ] ) );
$scenario = runRetryScenario( [ [ 429, '10', 'rate limited' ], $success ], 0, false, [ 3, 7 ] );
checkScenario( 'interrupted sleep waits the rest of Retry-After', $success[2], [ 10, 7 ], 2, $scenario );
checkRetry( 'interrupted sleep second attempt time', 10, $scenario['attempts'][1]['time'] );

$scenario = runRetryScenario( [ [ 429, '10', 'rate limited' ], $success ], 0, false, [ 0, 3, 2, 5 ], API );
checkScenario( 'wiki waits through repeated interruptions', $success[2], [ 10, 10, 7, 5 ], 2, $scenario );
checkRetry( 'repeated interruptions do not advance the retry', 10, $scenario['attempts'][1]['time'] );

$responses = [ [ 429, '250', 'rate limited' ], $success ];
$sleepEffects = [ 200, 100 ];
checkScenario( 'interrupted third-party wait can reach its deadline', null, [ 250, 50 ], 1,
	runRetryScenario( $responses, 0, false, $sleepEffects ) );
$scenario = runRetryScenario( $responses, 0, false, $sleepEffects, API );
checkScenario( 'wiki retries after the same interrupted wait', $success[2], [ 250, 50 ], 2, $scenario );
checkRetry( 'wiki retry after an interrupted wait reaches five minutes', 300, $scenario['attempts'][1]['time'] );

// Explicit caller limits retain one-second ordinary waits, the Retry-After cap, and no default time budget.
foreach ( [ 1, 3, 10 ] as $limit ) {
	checkScenario( "explicit limit $limit", null, array_fill( 0, $limit - 1, 1 ), $limit,
		runRetryScenario( [ $unavailable ], $limit ) );
}
checkScenario( 'explicit limit returns success on last attempt', $success[2], [ 1, 1 ], 3,
	runRetryScenario( [ $unavailable, $unavailable, $success ], 3 ) );
checkScenario( 'explicit limit preserves Retry-After cap', $success[2], [ 600 ], 2,
	runRetryScenario( [ [ 429, '900', 'rate limited' ], $success ], 2 ) );
checkScenario( 'explicit limit can exceed default window', $success[2], [ 1 ], 2,
	runRetryScenario( [ [ 503, null, 'unavailable', 400 ], $success ], 2 ) );
checkScenario( 'explicit final rate limit does not sleep', null, [], 1,
	runRetryScenario( [ [ 429, '600', 'rate limited' ] ], 1 ) );
checkScenario( 'explicit caller keeps prior 503 delay', $success[2], [ 1 ], 2,
	runRetryScenario( [ [ 503, '600', 'unavailable' ], $success ], 2 ) );

$responses = [
	[ 503, null, 'slow failure', 301 ],
	[ 429, '600', 'rate limited' ],
	$unavailable,
	$success,
];
foreach ( [ API, 'https://archive.example/api' ] as $url ) {
	foreach ( [ 1 => [], 2 => [ 1 ], 3 => [ 1, 600 ], 4 => [ 1, 600, 1 ] ] as $limit => $waits ) {
		checkScenario( "explicit limit $limit after a long transfer at $url", $limit === 4 ? $success[2] : null,
			$waits, $limit, runRetryScenario( $responses, $limit, false, [], $url ) );
	}
}

// Return exact response values for non-retryable results, even if they are falsey.
foreach ( [ 'body', '', '0', false, null ] as $i => $body ) {
	checkScenario( "non-retryable falsey response $i", $body, [], 1, runRetryScenario( [ [ 200, null, $body ] ] ) );
}
checkScenario( '400 returned immediately', $badRequest[2], [], 1, runRetryScenario( [ $badRequest, $success ] ) );
checkScenario( '400 returned after transient failure', $badRequest[2], [ 1 ], 2,
	runRetryScenario( [ $unavailable, $badRequest ] ) );
checkScenario( 'HTTP 403 returned immediately', 'forbidden', [], 1, runRetryScenario( [ [ 403, '60', 'forbidden' ] ] ) );
checkScenario( 'status zero returns curl failure', false, [], 1, runRetryScenario( [ [ 0, null, false ] ] ) );
checkScenario( 'redirect returned immediately', 'redirect', [], 1, runRetryScenario( [ [ 302, null, 'redirect' ] ] ) );

// A terminal response still ends a wiki request after a long wait.
foreach ( [
	[ 0, null, false ], [ 200, null, '0' ], [ 204, null, '' ], [ 304, null, '' ],
	$badRequest, [ 401, '600', 'unauthorized' ], [ 403, null, 'forbidden' ],
	[ 404, null, 'missing' ], [ 410, null, 'gone' ],
] as $terminal ) {
	checkScenario( "wiki returns HTTP {$terminal[0]} after a long wait", $terminal[2], [ 600 ], 2,
		runRetryScenario( [ [ 429, '600', 'rate limited' ], $terminal ], 0, false, [], API ) );
}

// Every attempt retains caller-supplied metrics and uses a fresh attempt number.
$metrics = [ 'name' => 'wiki', 'group_fields' => [ 'cm' => 'example' ], 'aggregation_fields' => [ 'ra' => 99, 'batch_size' => 7 ] ];
$scenario = runRetryScenario( [ $unavailable, $unavailable, $success ], 0, $metrics );
checkScenario( 'metrics preserved', $success[2], [ 1, 2 ], 3, $scenario );
foreach ( $scenario['attempts'] as $i => $attempt ) {
	$expected = $metrics;
	$expected['aggregation_fields']['ra'] = $i + 1;
	checkRetry( "metrics attempt $i", $expected, $attempt['metrics'] );
}
checkRetry( 'caller metrics not mutated', 99, $metrics['aggregation_fields']['ra'] );

// Exceptions from the transport must still propagate rather than being retried or hidden.
$exception = new RuntimeException( 'simulated transport exception' );
try {
	$requestWithRetries->invoke( null,
		static function () use ( $exception ) { throw $exception;
        }, false, 0,
		static function () { return 0;
        },
		static function () { throw new LogicException( 'Unexpected sleep' );
        }, $requestRetryTimeLimit->invoke( null, 'https://archive.example/api' )
	);
	throw new LogicException( 'Transport exception was swallowed' );
} catch ( RuntimeException $caught ) {
	checkRetry( 'transport exception identity', $exception, $caught );
}

// There is no way to request a URL with a null byte, so there is no answer to it.
define( 'USERAGENT', 'test' );
$makeHTTPRequest = new ReflectionMethod( API::class, 'makeHTTPRequest' );
checkRetry( 'URL with a null byte', false,
	$makeHTTPRequest->invoke( null, "https://archive.example/api?url=https://site.example/\0", [], false, false )
);

echo "HTTP retry regression tests passed ($checks checks)\n";
