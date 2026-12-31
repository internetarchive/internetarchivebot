<?php
// php tests/checker-integration.php after composer install, or set DEADLINKCHECKER_ROOT
// to a local DeadlinkChecker checkout to test it before a dependency release.
use Wikimedia\DeadlinkChecker\CheckIfDead;

if ( getenv( 'DEADLINKCHECKER_ROOT' ) ) {
	require_once getenv( 'DEADLINKCHECKER_ROOT' ) . '/src/CheckIfDead.php';
} else {
	require_once __DIR__ . '/../vendor/autoload.php';
}
require_once __DIR__ . '/../app/src/Core/parse.php';
require_once __DIR__ . '/../app/src/Core/PublicCheckIfDead.php';
define( 'USEADDITIONALSERVERS', false );

function checkInteraction( $label, $expected, $actual ) {
	global $checks;
	$checks++;
	if ( $expected !== $actual ) {
		throw new RuntimeException( "$label: expected " . var_export( $expected, true ) .
			", got " . var_export( $actual, true ) );
	}
}

// Supply transport data only. The real checker parses hosts, classifies responses
// and exposes its error and detail maps to the bot.
class RecordedChecker extends CheckIfDead {
	public $responses = [];
	public $calls = [];

	public function areLinksDead( $urls ) {
		$this->calls[] = $urls;
		$this->errors = $this->details = $results = [];
		foreach ( $urls as $url ) {
			if ( !array_key_exists( $url, $this->responses ) ) {
				throw new LogicException( "Unexpected request: $url" );
			}
			if ( $this->responses[$url] === null ) return null;
			[ $code, $seconds ] = $this->responses[$url];
			$this->details[$url] = [ 'http_code' => $code, 'total_time' => $seconds ];
			$normalized = $this->sanitizeURL( $url );
			$results[$url] = $this->processCurlResults( [
				'url' => $normalized, 'rawurl' => $url, 'effective_url' => $normalized,
				'http_version' => CURL_HTTP_VERSION_NONE, 'http_code' => $code,
				'curl_error' => 0, 'curl_error_msg' => '', 'exec_time' => $seconds * 1000000
			], true );
		}
		return $results;
	}
}

class RecordedScanDB {
	public $dbValues = [];
	public $scans = [];
	public $pending = [];

	public function logScanResults( $id, $result, $ip, $host, $code, $details, $error ) {
		$this->scans[] = [ $id, $result, $code, $details, $error, $ip ];
	}

	public function getPendingFalsePositiveIDs( $ids ) {
		return array_intersect( $this->pending, $ids );
	}
}

class CheckerIntegrationParser extends Parser {
	public $pauses = 0;

	public function __construct( $checker, $db ) {
		$this->deadCheck = $checker;
		$this->commObject = (object)[ 'config' => [ 'verify_dead' => 1, 'tag_override' => 0 ], 'db' => $db ];
	}

	protected function pauseBetweenCheckRounds() {
		$this->pauses++;
	}

	public function schedule( &$urls ) {
		return $this->checkLinksWithinHostBudget( $urls );
	}
}

// updateLinkInfo reads the external address for its scan log. Intercept that
// lookup in this standalone process and reject every other HTTP destination.
class RecordedAddress {
	public $context;
	private $remaining = '192.0.2.1';

	public function stream_open( $path, $mode, $options, &$openedPath ) {
		if ( $path !== 'http://ipecho.net/plain' ) throw new LogicException( $path );
		return true;
	}

	public function stream_stat() {
		return [];
	}

	public function stream_read( $count ) {
		$data = substr( $this->remaining, 0, $count );
		$this->remaining = substr( $this->remaining, $count );
		return $data;
	}

	public function stream_eof() {
		return $this->remaining === '';
	}
}

$checks = 0;
$db = new RecordedScanDB();
$checker = new RecordedChecker();
$parser = new CheckerIntegrationParser( $checker, $db );
$urls = [
	7 => 'https://a.example/late', 9 => 'http://A.example/first', 13 => 'https://a.example/second',
	21 => 'https://b.example/one', 23 => 'https://b.example/two', 25 => 'https://b.example/three'
];
foreach ( [ 7 => 30, 9 => 1, 13 => 20, 21 => 2, 23 => 3, 25 => 4 ] as $id => $age ) {
	$db->dbValues[$id] = [ 'last_deadCheck' => $age ];
}
foreach ( [ 9 => [ 404, 119.5 ], 13 => [ 429, 0.5 ], 21 => [ 200, 1 ],
	23 => [ 410, 2 ], 25 => [ 406, 3 ] ] as $id => $response ) {
	$checker->responses[$urls[$id]] = $response;
}
$scheduled = $urls;
[ $results, $errors, $details ] = $parser->schedule( $scheduled );
checkInteraction( 'rounds', [ [ 9, 21 ], [ 13, 23 ], [ 25 ] ], array_map( 'array_keys', $checker->calls ) );
checkInteraction( 'pause between rounds', 2, $parser->pauses );
checkInteraction( 'defer only exhausted host', [ 9, 13, 21, 23, 25 ], array_keys( $scheduled ) );
checkInteraction( 'URL keys and tri-state', [
	$urls[9] => true, $urls[21] => false, $urls[13] => null, $urls[23] => true, $urls[25] => null
], $results );
checkInteraction( 'durations', [ 119.5, 1, 0.5, 2, 3 ], array_column( $details, 'total_time' ) );
checkInteraction( 'errors survive later rounds', [ $urls[9] => 'RESPONSE CODE: 404',
	$urls[13] => 'RESPONSE CODE: 429', $urls[23] => 'RESPONSE CODE: 410',
	$urls[25] => 'RESPONSE CODE: 406' ], $errors );

if ( !stream_wrapper_unregister( 'http' ) ) throw new RuntimeException( 'Cannot isolate HTTP' );
try {
	if ( !stream_wrapper_register( 'http', RecordedAddress::class ) ) throw new RuntimeException( 'HTTP fixture' );
	// Status, previous state, domain policy, dead tag, paywall tag, pending report,
	// expected checker result, stored state, visible verdict, cached archive flag.
	$cases = [
		'recovered' => [ 200, 1, 0, false, false, false, false, 3, false, 2 ],
		'dead tag recovered' => [ 200, 0, 0, true, false, false, false, 3, false, 2 ],
		'first failure' => [ 404, 4, 0, false, false, false, true, 2, null, 0 ],
		'second failure' => [ 410, 2, 0, false, false, false, true, 1, null, 0 ],
		'confirmed' => [ 404, 1, 0, false, false, false, true, 0, true, 0 ],
		'tag confirmed' => [ 503, 3, 0, true, false, false, true, 0, true, 0 ],
		'pending report' => [ 404, 1, 0, false, false, true, true, 0, null, 0 ],
		'paywall' => [ 403, 1, 1, false, false, false, true, 5, null, 0 ],
		'domain alone' => [ 404, 1, 1, false, false, false, true, 0, true, 0 ],
		'citation paywall' => [ 404, 1, 0, false, true, false, true, 5, null, 0 ],
		'rate limited' => [ 429, 3, 0, false, false, false, null, 3, false, 0 ],
		'refused' => [ 406, 0, 0, true, false, false, null, 0, true, 0 ],
		'transport unavailable' => [ null, 2, 0, false, false, false, null, 2, null, 0 ]
	];
	foreach ( $cases as $label => $case ) {
		[ $code, $old, $policy, $tag, $paywall, $pending, $raw, $state, $visible, $archive ] = $case;
		$url = "https://example.org/$label?x=1&y=2";
		$db = new RecordedScanDB();
		$db->pending = $pending ? [ 42 ] : [];
		$db->dbValues[8] = [ 'url_id' => 42, 'url' => $url, 'last_deadCheck' => 1,
			'live_state' => $old, 'paywall_status' => $policy, 'archived' => 0 ];
		$checker = new RecordedChecker();
		$checker->responses[$url] = $code === null ? null : [ $code, 0.25 ];
		$parser = new CheckerIntegrationParser( $checker, $db );
		$before = time();
		$links = $parser->updateLinkInfo( [ 8 => [ 'url' => $url, 'tagged_dead' => $tag, 'tagged_paywall' => $paywall ] ] );
		$row = $db->dbValues[8];
		checkInteraction( "$label batch", [ [ 8 => $url ] ], $checker->calls );
		checkInteraction( "$label verdict", $visible, $links[8]['is_dead'] );
		checkInteraction( "$label state", $state, $row['live_state'] );
		checkInteraction( "$label archive", $archive, $row['archived'] );
		checkInteraction( "$label timestamp", true, $raw === null ? $row['last_deadCheck'] === 1 :
			$row['last_deadCheck'] >= $before && $row['last_deadCheck'] <= time() );
		$error = $code >= 400 ? "RESPONSE CODE: $code" : null;
		checkInteraction( "$label log", $code === null ? [] : [ [ 42, $raw, $code,
			[ 'http_code' => $code, 'total_time' => 0.25 ], $error, '192.0.2.1' ] ], $db->scans );
	}
} finally {
	stream_wrapper_restore( 'http' );
}

// A redirect can name a host with a null byte.  There is no such host, and nothing to look up.
$redirectHost = new ReflectionMethod( PublicCheckIfDead::class, 'getRedirectHost' );
$hostStatus = new ReflectionMethod( PublicCheckIfDead::class, 'getHostStatus' );
$checker = new PublicCheckIfDead();
checkInteraction( 'null byte in the host of a redirect', "a\0b.example",
	$host = $redirectHost->invoke( $checker, ' http://a%00b.example/' )
);
checkInteraction( 'status of a host with a null byte', 'unresolvable', $hostStatus->invoke( $checker, $host ) );

echo "$checks interaction checks passed\n";
