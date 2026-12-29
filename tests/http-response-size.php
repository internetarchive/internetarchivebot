<?php

// This file is both the standalone regression test and its loopback HTTP fixture.
// The fixture runs in a separate PHP process and never contacts an external service.
if ( PHP_SAPI === 'cli-server' ) {
	if ( $_SERVER['REQUEST_URI'] === '/health' ) {
		echo 'response-size fixture ready';
		return;
	}

	$status = (int)($_GET['status'] ?? 200);
	$size = (int)($_GET['size'] ?? 0);
	http_response_code( $status );
	header( 'Content-Type: application/octet-stream' );
	if ( $status === 429 ) header( 'Retry-After: ' . (int)($_GET['retry_after'] ?? 1) );

	if ( ( $_GET['encoding'] ?? '' ) === 'gzip' ) {
		$compressed = gzencode( str_repeat( 'x', $size ), 1 );
		header( 'Content-Encoding: gzip' );
		header( 'Content-Length: ' . strlen( $compressed ) );
		echo $compressed;
	} else {
		header( 'Content-Length: ' . $size );
		$chunk = str_repeat( 'x', 65536 );
		while ( $size > 0 ) {
			$length = min( $size, strlen( $chunk ) );
			echo substr( $chunk, 0, $length );
			$size -= $length;
		}
	}
	return;
}

require_once __DIR__ . '/../app/src/Core/APII.php';

define( 'WIKIPEDIA', 'testwiki' );
define( 'API', 'https://wiki.example/w/api.php' );
define( 'OAUTH', 'https://wiki.example/w/index.php?title=Special:OAuth' );
define( 'UNIQUEID', 'response-size-test' );
define( 'USERAGENT', 'IABot response size regression test' );
$accessibleWikis = [ WIKIPEDIA => [ 'i18nsource' => 'https://meta.example/w/api.php' ] ];

// Capture the actual transfer metrics without loading the database or metrics backend.
class MetricsDriver {
	public $entries = [];

	public function createEntry( $timestamp, $metrics ) {
		$this->entries[] = $metrics;
	}
}

$metrics = new MetricsDriver();
$reflection = new ReflectionClass( API::class );
$methods = [];
foreach ( [ 'initGlobalCurlHandle', 'makeHTTPRequest', 'requestOnce', 'requestWithRetries' ] as $name ) {
	$methods[$name] = $reflection->getMethod( $name );
	if ( PHP_VERSION_ID < 80100 ) $methods[$name]->setAccessible( true );
}
$metricsProperty = $reflection->getProperty( 'metricsHandler' );
$handleProperty = $reflection->getProperty( 'globalCurl_handle' );
$errorProperty = $reflection->getProperty( 'lastResponseError' );
if ( PHP_VERSION_ID < 80100 ) {
	foreach ( [ $metricsProperty, $handleProperty, $errorProperty ] as $property ) {
		$property->setAccessible( true );
	}
}
$metricsProperty->setValue( null, $metrics );
$methods['initGlobalCurlHandle']->invoke( null );
$handle = $handleProperty->getValue();
// Keep even a failing fixture test bounded, and do not use an environment HTTP proxy.
curl_setopt( $handle, CURLOPT_TIMEOUT, 5 );
curl_setopt( $handle, CURLOPT_CONNECTTIMEOUT, 2 );
curl_setopt( $handle, CURLOPT_PROXY, '' );

$checks = 0;
$scenarios = 0;
$limit = 32 * 1024 * 1024;

function checkResponse( $name, $condition ) {
	global $checks;
	$checks++;
	if ( !$condition ) throw new RuntimeException( $name );
}

function checkAttempts( $name, $statuses ) {
	global $metrics;
	checkResponse( "$name: HTTP status sequence",
		array_map( static function ( $entry ) { return $entry['group_fields']['rc']; }, $metrics->entries ) === $statuses
	);
	checkResponse( "$name: attempt numbers",
		array_map( static function ( $entry ) { return $entry['aggregation_fields']['ra']; }, $metrics->entries )
			=== range( 1, count( $statuses ) )
	);
	foreach ( $metrics->entries as $entry ) {
		checkResponse( "$name: caller metrics retained", $entry['group_fields']['cm'] === 'response-size-test' );
	}
}

function checkBody( $name, $data, $size ) {
	checkResponse( "$name: complete response length", is_string( $data ) && strlen( $data ) === $size );
	checkResponse( "$name: complete response contents", strspn( $data, 'x' ) === $size );
}

function responseQuery( $status, $size, $encoding, $retryAfter = 1 ) {
	return [ 'status' => $status, 'size' => $size, 'encoding' => $encoding, 'retry_after' => $retryAfter ];
}

function responseMetrics() {
	return [ 'group_fields' => [ 'cm' => 'response-size-test' ] ];
}

function terminalResponse( $url, $status, $size, $encoding ) {
	global $methods, $metrics, $errorProperty, $limit, $scenarios;
	$scenarios++;
	$name = "HTTP $status, $encoding, $size bytes";
	$metrics->entries = [];
	$data = $methods['makeHTTPRequest']->invoke( null, $url, responseQuery( $status, $size, $encoding ),
		false, false, [], [], responseMetrics(), 2
	);
	checkAttempts( $name, [ $status ] );
	if ( $size > $limit ) {
		checkResponse( "$name: rejected without partial data", $data === false );
		checkResponse( "$name: size limit diagnostic", strpos( $errorProperty->getValue(), 'limit' ) !== false );
	} else {
		checkBody( $name, $data, $size );
		checkResponse( "$name: prior transfer diagnostic cleared", $errorProperty->getValue() === '' );
		if ( $encoding === 'gzip' && $size >= 4096 ) {
			$wireBytes = $metrics->entries[0]['aggregation_fields']['ress'];
			checkResponse( "$name: decoded response larger than wire payload", $wireBytes > 0 && $wireBytes < $size );
		}
	}
}

// Use the real requestOnce transport inside the real retry loop, with a simulated
// clock so checking backoff and recovery never adds real sleeps to the test.
function retryResponse( $url, $status, $encoding, $recover ) {
	global $methods, $metrics, $errorProperty, $scenarios;
	$scenarios++;
	$name = "HTTP $status, $encoding, " . ( $recover ? 'recovery' : 'exhaustion' );
	$metrics->entries = [];
	$now = 0;
	$sleeps = [];
	$bodySize = 8192;
	$data = $methods['requestWithRetries']->invoke( null,
		static function ( $attemptMetrics, $backoff, &$delay ) use ( $methods, $url, $status, $encoding, $recover,
			$bodySize
		) {
			$code = $recover && $attemptMetrics['aggregation_fields']['ra'] === 2 ? 200 : $status;
			return $methods['requestOnce']->invokeArgs( null,
				[ $url, responseQuery( $code, $bodySize, $encoding, 3 ), false, false, [], [], $attemptMetrics,
					$backoff, &$delay ]
			);
		},
		responseMetrics(), 2,
		static function () use ( &$now ) { return $now; },
		static function ( $seconds ) use ( &$now, &$sleeps ) {
			if ( $seconds < 1 || count( $sleeps ) >= 2 ) {
				throw new RuntimeException( 'Unexpected retry delay' );
			}
			$sleeps[] = $seconds;
			$now += $seconds;
		},
		300
	);
	checkAttempts( $name, [ $status, $recover ? 200 : $status ] );
	checkResponse( "$name: correct retry delay", $sleeps === [ $status === 429 ? 3 : 1 ] );
	checkResponse( "$name: no size-limit error", $errorProperty->getValue() === '' );
	if ( $recover ) {
		checkBody( $name, $data, $bodySize );
	} else {
		checkResponse( "$name: retry exhaustion", $data === null );
	}
}

// Reserve an ephemeral loopback address, then start PHP's local HTTP server.
$socket = stream_socket_server( 'tcp://127.0.0.1:0', $errno, $errstr );
if ( $socket === false ) throw new RuntimeException( "Cannot reserve fixture port: $errstr" );
$address = stream_socket_get_name( $socket, false );
fclose( $socket );
$log = tempnam( sys_get_temp_dir(), 'iabot-http-fixture-' );
if ( $log === false ) throw new RuntimeException( 'Cannot create fixture log' );
$server = null;
$health = null;
try {
	$server = proc_open(
		[ PHP_BINARY, '-d', 'output_buffering=0', '-d', 'zlib.output_compression=0',
			'-d', 'memory_limit=128M', '-S', $address, __FILE__ ],
		[ 0 => [ 'pipe', 'r' ], 1 => [ 'file', $log, 'a' ], 2 => [ 'file', $log, 'a' ] ],
		$pipes,
		__DIR__
	);
	if ( !is_resource( $server ) ) throw new RuntimeException( 'Cannot start HTTP fixture' );
	fclose( $pipes[0] );
	$base = 'http://' . $address;
	$health = curl_init( $base . '/health' );
	curl_setopt_array( $health, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CONNECTTIMEOUT_MS => 100,
		CURLOPT_TIMEOUT_MS => 200,
		CURLOPT_PROXY => ''
	] );
	$ready = false;
	for ( $i = 0; $i < 100; $i++ ) {
		if ( !proc_get_status( $server )['running'] ) break;
		if ( curl_exec( $health ) === 'response-size fixture ready' ) {
			$ready = true;
			break;
		}
		usleep( 20000 );
	}
	if ( !$ready ) throw new RuntimeException( 'HTTP fixture did not start: ' . file_get_contents( $log ) );

	$url = $base . '/response';
	foreach ( [ 'identity', 'gzip' ] as $encoding ) {
		// Exercise the production 32 MiB cap rather than a smaller injected limit,
		// including a subsequent successful read on the same handle.
		foreach ( [ 0, 1, 8192, $limit - 1, $limit, $limit + 1, 8192 ] as $size ) {
			terminalResponse( $url, 200, $size, $encoding );
		}

		foreach ( [ 400, 401, 403, 404 ] as $status ) {
			terminalResponse( $url, $status, 8192, $encoding );
		}

		// The HTTP status must never cause a retry when the transfer exceeded
		// the cap, even if the status would ordinarily be retried.
		foreach ( [ 400, 408, 409, 429, 500, 503 ] as $status ) {
			terminalResponse( $url, $status, $limit + 1, $encoding );
		}
		terminalResponse( $url, 200, 1, $encoding );

		foreach ( [ 408, 409, 429, 500, 503 ] as $status ) {
			retryResponse( $url, $status, $encoding, true );
			retryResponse( $url, $status, $encoding, false );
		}
	}

	// Also exercise makeHTTPRequest's complete wrapper using ordinary small
	// retryable responses. Its two-attempt limit keeps real waits to one second.
	foreach ( [ 429, 503 ] as $status ) {
		$scenarios++;
		$metrics->entries = [];
		$data = $methods['makeHTTPRequest']->invoke( null, $url, responseQuery( $status, 8192, 'gzip' ),
			false, false, [], [], responseMetrics(), 2
		);
		checkAttempts( "HTTP $status wrapper", [ $status, $status ] );
		checkResponse( "HTTP $status wrapper: retry limit", $data === null );
	}
	terminalResponse( $url, 200, 8192, 'gzip' );
} finally {
	if ( $health !== null ) curl_close( $health );
	curl_close( $handle );
	if ( is_resource( $server ) ) {
		proc_terminate( $server );
		proc_close( $server );
	}
	unlink( $log );
}
echo "HTTP response size regression tests passed ($scenarios scenarios, $checks checks)\n";
