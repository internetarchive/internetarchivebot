<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$next = new ReflectionMethod( API::class, 'advanceContinuation' );
$next->setAccessible( true );
$resume = [];
$seen = [];
foreach ( [ 'first', 'second', 'first' ] as $index => $value ) {
	$token = [ 'continue' => '||', 'rvcontinue' => $value ];
	if ( $index === 2 ) $token = array_reverse( $token, true );
	$ok = $next->invokeArgs( null, [ &$resume, $token, &$seen ] );
	if ( $ok !== ( $index < 2 ) ) throw new RuntimeException( 'Unexpected pagination decision' );
}
foreach ( [ [], false, [ 'bad' => [] ] ] as $bad ) {
	if ( $next->invokeArgs( null, [ &$resume, $bad, &$seen ] ) ) {
		throw new RuntimeException( 'Invalid continuation accepted' );
	}
}

// Execute the caller regressions in an isolated process without native
// mysqli/curl extensions, so all database and HTTP responses are offline.
if ( extension_loaded( 'mysqli' ) || extension_loaded( 'curl' ) ) {
	if ( in_array( '--offline', $argv, true ) ) {
		throw new RuntimeException( 'Offline tests require PHP without mysqli and curl loaded' );
	}
	$php = escapeshellarg( PHP_BINARY ) . ' -n';
	$jsonProbe = 'exit( function_exists( "json_encode" ) ? 0 : 1 );';
	passthru( $php . ' -r ' . escapeshellarg( $jsonProbe ), $status );
	if ( $status === 1 ) {
		// PHP 7.4 can load JSON as a shared extension, which -n skips.
		$php .= ' -d ' . escapeshellarg( 'extension_dir=' . ini_get( 'extension_dir' ) ) . ' -d extension=json';
	} elseif ( $status !== 0 ) {
		throw new RuntimeException( "Unable to check JSON in the offline PHP process (exit $status)" );
	}
	passthru( $php . ' ' . escapeshellarg( __FILE__ ) . ' --offline', $status );
	exit( $status );
}

require_once __DIR__ . '/../app/src/Core/DB.php';

define( 'IAVERBOSE', false );
define( 'TESTMODE', false );
define( 'WIKIFARM', 'test' );
define( 'WIKIPEDIA', 'test' );
define( 'UNIQUEID', 'test' );
define( 'API', 'https://example.invalid/api.php' );
define( 'OAUTH', 'https://example.invalid/oauth' );
define( 'HOST', 'unused' );
define( 'USER', 'unused' );
define( 'PASS', 'unused' );
define( 'DB', 'unused' );
define( 'PORT', 3306 );
define( 'IABOTDBSSL', false );
$accessibleWikis = [ 'test' => [ 'i18nsource' => API ] ];

// Declare doubles at runtime, after checking the extension configuration.
if ( !extension_loaded( 'mysqli' ) && !extension_loaded( 'curl' ) ) {
	class mysqli {
		public $errno = 0;
		public $error = '';
	}

	function mysqli_query( $db, $query ) {
		global $dbReplies, $queries;
		$queries[] = $query;
		if ( !$dbReplies ) throw new RuntimeException( 'Unexpected extra SQL query' );
		[ $result, $db->errno, $db->error ] = array_shift( $dbReplies );
		return $result;
	}

	function mysqli_errno( $db ) {
 return $db->errno;
    }

	function mysqli_error( $db ) {
 return $db->error;
    }

	function mysqli_close( $db ) {
 return true;
    }

	function mysqli_init() {
 return new mysqli();
    }

	function mysqli_autocommit( $db, $enabled ) {
 return true;
    }

	function mysqli_real_connect( ...$args ) {
		global $reconnects;
		$reconnects++;
		return true;
	}

	foreach ( [ 'FOLLOWLOCATION', 'URL', 'HTTPGET', 'POST', 'POSTFIELDS', 'HTTPHEADER', 'WRITEFUNCTION', 'RETURNTRANSFER' ] as $i => $option ) {
		define( 'CURLOPT_' . $option, $i + 1 );
	}

	function curl_error( $handle ) {
 return '';
    }

	function curl_setopt( $handle, $option, $value ) {
		if ( $option === CURLOPT_URL ) $handle->url = $value;
		if ( $option === CURLOPT_WRITEFUNCTION ) $handle->writer = $value;
		if ( $option === CURLOPT_RETURNTRANSFER ) unset( $handle->writer );
		return true;
	}

	function curl_exec( $handle ) {
		global $httpReplies, $httpRequests;
		if ( !$httpReplies ) throw new RuntimeException( 'Unexpected extra HTTP request' );
		$httpRequests[] = $handle->url;
		$reply = array_shift( $httpReplies );
		if ( $reply === false ) return false;
		$body = is_string( $reply ) ? $reply : json_encode( $reply );
		if ( isset( $handle->writer ) ) return ( $handle->writer )( $handle, $body ) === strlen( $body );
		return $body;
	}

	function curl_getinfo( $handle ) {
		return [ 'http_code' => 200, 'request_size' => 0, 'size_download' => 0 ];
	}

	class MetricsDriver {
		public function createEntry( $time, $metrics ) {
        }
	}
}

function progressSetStatic( $class, $name, $value ) {
	$property = new ReflectionProperty( $class, $name );
	$property->setAccessible( true );
	$property->setValue( null, $value );
}

function progressCheck( $expected, $actual, $label ) {
	if ( $expected !== $actual ) throw new RuntimeException( $label . ': unexpected result' );
}

$httpRequests = [];
progressSetStatic( API::class, 'globalCurl_handle', new stdClass() );
progressSetStatic( API::class, 'metricsHandler', new MetricsDriver() );
progressSetStatic( API::class, 'titlesLimit', 1 );

foreach ( [ 'redirects', 'revisions' ] as $kind ) {
	$first = $kind === 'redirects' ? [ 'title' => 'Template:Alias A' ] : [ 'revid' => 101 ];
	$second = $kind === 'redirects' ? [ 'title' => 'Template:Alias B' ] : [ 'revid' => 102 ];
	$token = [ 'continue' => '||', ( $kind === 'redirects' ? 'rdcontinue' : 'rvcontinue' ) => 'next' ];
	$page = function ( $items, $continuation = null ) use ( $kind ) {
		$response = [ 'query' => [ 'pages' => [ [ $kind => $items ] ] ] ];
		if ( $continuation !== null ) $response['continue'] = $continuation;
		return $response;
	};
	$cases = [
		'complete' => [ [ $page( [ $first ], $token ), $page( [ $second ] ) ], [ $first, $second ] ],
		'stopped after results' => [
			[ $page( [ $first ], $token ), $page( [ $second ], $token ) ], [ $first, $second ]
		],
		'empty response after results' => [
			[ $page( [ $first ], $token ), $page( [], [] ) ], [ $first ]
		],
		'empty results' => [ [ $page( [], [] ) ], [] ],
	];
	foreach ( $cases as $label => [ $httpReplies, $expected ] ) {
		$titles = [ 'Template:Test' ];
		$actual = $kind === 'redirects' ? API::getRedirects( $titles ) : API::getPageHistory( 'Test' );
		progressCheck( $expected, $actual, "$kind: $label" );
		progressCheck( [], $httpReplies, "$kind: all expected requests consumed" );
	}
}

// Completed redirect chunks must not be lost when a later chunk stops.
$titles = [ 'Template:First', 'Template:Second' ];
$first = [ 'title' => 'Template:Alias A' ];
$second = [ 'title' => 'Template:Alias B' ];
$httpReplies = [
	[ 'query' => [ 'pages' => [ [ 'redirects' => [ $first ] ] ] ] ],
	[ 'query' => [ 'pages' => [ [ 'redirects' => [ $second ] ] ] ], 'continue' => [] ],
];
progressCheck( [ $first, $second ], API::getRedirects( $titles ), 'partial second redirect chunk' );
progressCheck( [], $httpReplies, 'redirect chunk requests consumed' );

// A failed listing must still be reported as failure rather than successful
// partial progress (the scan caller owns the checkpoint).
$httpReplies = [ [ 'query' => [ 'allpages' => [ [ 'pageid' => 1 ] ] ], 'continue' => [] ] ];
progressCheck( false, API::getAllArticles( 10, [] ), 'failed listing' );
progressCheck( [], $httpReplies, 'listing request consumed' );

// Exercise getSiteMatrix() through the same offline HTTP path as the other callers.
// Verify both the returned wiki and every outgoing query, including the immutable base parameters.
function matrixProgressScenario( $label, $replies, $expected, $queryTokens, $wiki = 'testwiki' ) {
	global $httpReplies, $httpRequests;
	$httpReplies = $replies;
	$httpRequests = [];
	progressCheck( $expected, API::getSiteMatrix( $wiki ), "$label: lookup result" );
	progressCheck( [], $httpReplies, "$label: all expected replies consumed" );
	$base = [
		'action' => 'sitematrix',
		'format' => 'json',
		'smtype' => 'language|special',
		'smstate' => 'all',
		'smlangprop' => 'code|name|site|dir|localname',
		'smsiteprop' => 'url|dbname|code|sitename|lang',
		'smlimit' => 'max'
	];
	progressCheck( count( $queryTokens ), count( $httpRequests ), "$label: request count" );
	foreach ( $httpRequests as $index => $url ) {
		progressCheck( API, strstr( $url, '?', true ), "$label: API endpoint" );
		parse_str( parse_url( $url, PHP_URL_QUERY ), $params );
		$expectedParams = $base + $queryTokens[$index];
		ksort( $params );
		ksort( $expectedParams );
		progressCheck( $expectedParams, $params, "$label: request $index parameters" );
	}
}

$site = [ 'dbname' => 'testwiki', 'url' => 'https://test.example.invalid', 'closed' => '' ];
$otherSite = [ 'dbname' => 'otherwiki', 'url' => 'https://other.example.invalid' ];
$ordinary = [ 'sitematrix' => [ 'count' => 1, [ 'site' => [ $site ] ] ] ];
$special = [ 'sitematrix' => [ 'specials' => [ $site ] ] ];
$miss = [ 'sitematrix' => [ 'count' => 1, [ 'site' => [ $otherSite ] ] ] ];
$tokenA = [ 'continue' => '||', 'smcontinue' => '2' ];
$tokenB = [ 'continue' => '||', 'smcontinue' => '5' ];
$firstPage = $miss + [ 'continue' => $tokenA ];
$secondPage = $miss + [ 'continue' => $tokenB ];

matrixProgressScenario( 'matrix first page', [ $ordinary ], $site, [ [] ] );
matrixProgressScenario( 'matrix special wiki', [ $special ], $site, [ [] ] );
matrixProgressScenario( 'matrix modern pagination', [ $firstPage, $secondPage, $ordinary ],
	$site, [ [], $tokenA, $tokenB ] );
matrixProgressScenario( 'matrix legacy pagination',
	[ $miss + [ 'query-continue' => [ 'sitematrix' => [ 'smcontinue' => 2 ] ] ], $special ],
	$site, [ [], [ 'smcontinue' => '2' ] ] );
matrixProgressScenario( 'matrix transition to legacy cursor does not reuse generic marker',
	[ $firstPage, $miss + [ 'query-continue' => [ 'sitematrix' => [ 'smcontinue' => 5 ] ] ], $special ],
	$site, [ [], $tokenA, [ 'smcontinue' => '5' ] ] );
matrixProgressScenario( 'matrix empty page with cursor',
	[ [ 'sitematrix' => [], 'continue' => $tokenA ], $ordinary ], $site, [ [], $tokenA ] );
matrixProgressScenario( 'matrix first-page match stops before another request',
	[ $ordinary + [ 'continue' => $tokenA ] ], $site, [ [] ] );
matrixProgressScenario( 'matrix valid final page without target', [ $firstPage, $miss ], false, [ [], $tokenA ] );

matrixProgressScenario( 'matrix repeated cursor', [ $firstPage, $firstPage ], false, [ [], $tokenA ] );
matrixProgressScenario( 'matrix nonconsecutive cursor cycle',
	[ $firstPage, $secondPage, $firstPage ], false, [ [], $tokenA, $tokenB ] );
matrixProgressScenario( 'matrix repeat ignores marker changes',
	[ $firstPage, $miss + [ 'continue' => [ 'smcontinue' => 2, 'continue' => 'different' ] ] ],
	false, [ [], $tokenA ] );
matrixProgressScenario( 'matrix continuation cannot overwrite API parameters',
	[ $miss + [ 'continue' => $tokenA + [ 'action' => 'edit', 'format' => 'xml', 'smlimit' => '1',
		'smtype' => 'special', 'unexpected' => 'value' ] ], $ordinary ],
	$site, [ [], $tokenA ] );
matrixProgressScenario( 'matrix malformed entries do not hide a later valid site',
	[ [ 'sitematrix' => [ 'count' => 4, null, [ 'site' => 'bad' ],
		[ 'site' => [ null, false, [ 'dbname' => [] ], $site ] ] ] ] ],
	$site, [ [] ] );

foreach ( [
	[], false, 'bad', [ 'continue' => '||' ], [ 'smcontinue' => null ], [ 'smcontinue' => [] ],
	[ 'smcontinue' => true ], [ 'smcontinue' => 1.5 ], [ 'smcontinue' => '' ],
	[ 'smcontinue' => 'next', 'continue' => [] ], [ 'smcontinue' => 'next', 'continue' => null ],
	[ 'smcontinue' => 'next', 'continue' => '' ],
] as $index => $invalid ) {
	matrixProgressScenario( "matrix malformed continuation $index", [ $miss + [ 'continue' => $invalid ] ],
		false, [ [] ] );
}
foreach ( [
	false, 'not valid JSON', 'null', '42', [ 'error' => [ 'code' => 'badvalue' ] ],
	[ 'error' => [ 'code' => 'maxlag' ] ] + $ordinary, [ 'error' => [] ] + $ordinary,
	[ 'sitematrix' => 'bad' ], [ 'query' => [] ], [],
] as $index => $failure ) {
	matrixProgressScenario( "matrix failed response $index", [ $failure ], false, [ [] ] );
}
matrixProgressScenario( 'matrix failure after valid page', [ $firstPage, false ], false, [ [], $tokenA ] );
matrixProgressScenario( 'matrix invalid wiki code', [], false, [], [] );

// The shared 10,000-continuation cap also bounds a traversal with unique cursors.
$matrixReplies = [];
$matrixTokens = [ [] ];
for ( $cursor = 1; $cursor <= 10001; $cursor++ ) {
	$nextToken = [ 'smcontinue' => (string)$cursor ];
	$matrixReplies[] = $miss + [ 'continue' => $nextToken ];
	if ( $cursor <= 10000 ) $matrixTokens[] = $nextToken;
}
matrixProgressScenario( 'matrix unique-cursor traversal cap', $matrixReplies, false, $matrixTokens );
unset( $matrixReplies, $matrixTokens );

$query = new ReflectionMethod( DB::class, 'query' );
$query->setAccessible( true );
$gone = [ false, 2006, 'connection lost' ];
$failed = [ false, 1064, 'query failed' ];
$success = [ true, 0, '' ];
$sql = 'SELECT 1';
foreach ( [
	'first success' => [ [ $success ], true, 0, '' ],
	'ordinary failure' => [ [ $failed ], null, 0, "MySQL Error on query: $sql\nERROR 1064: query failed\n" ],
	'retry success' => [ [ $gone, $success ], true, 1, '' ],
	'retry failure' => [ [ $gone, $failed ], null, 1, "MySQL Error on query: $sql\nERROR 1064: query failed\n" ],
	'retry still disconnected' => [
		[ $gone, $gone ], null, 1, "MySQL Error on query: $sql\nERROR 2006: connection lost\n"
	],
] as $label => [ $dbReplies, $expected, $expectedReconnects, $expectedOutput ] ) {
	progressSetStatic( DB::class, 'db', new mysqli() );
	$reconnects = 0;
	$queries = [];
	$expectedQueries = array_fill( 0, count( $dbReplies ), $sql );
	ob_start();
	try {
		$result = $query->invoke( null, $sql );
	} finally {
		$output = ob_get_clean();
	}
	progressCheck( $expected, $result, "$label: return value" );
	progressCheck( $expectedReconnects, $reconnects, "$label: reconnect count" );
	progressCheck( $expectedQueries, $queries, "$label: queries" );
	progressCheck( [], $dbReplies, "$label: responses consumed" );
	progressCheck( $expectedOutput, $output, "$label: error reporting" );
}

// Each statement in a multi-query operation gets its own single retry.
progressSetStatic( DB::class, 'db', new mysqli() );
$dbReplies = [ $gone, $success, $gone, $failed ];
$reconnects = 0;
$queries = [];
ob_start();
try {
	$result = $query->invoke( null, 'SELECT 1;SELECT 2;', true );
} finally {
	$output = ob_get_clean();
}
progressCheck( [ true, null ], $result, 'multi-query results' );
progressCheck( 2, $reconnects, 'multi-query reconnects' );
progressCheck( [ 'SELECT 1', 'SELECT 1', 'SELECT 2', 'SELECT 2' ], $queries, 'multi-query statements' );
progressCheck( [], $dbReplies, 'multi-query responses consumed' );
progressCheck( "MySQL Error on query: SELECT 2\nERROR 1064: query failed\n", $output, 'multi-query error' );
