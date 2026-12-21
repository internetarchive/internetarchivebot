<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

const USEWIKIDB = false;
const IAVERBOSE = false;
const WIKIFARM = 'test';

class HistoryContinuationTestAPI extends API {
	public $calls = 0;
	public $responses;

	public function __construct( $responses ) {
		$this->page = 'Example';
		$this->history = [ [ 'revid' => 1 ], [ 'revid' => 2 ], [ 'revid' => 3 ] ];
		$this->responses = $responses;
	}

	protected function fetchRevisionBatch( $params, $metricsArray ) {
		$previous = $this->responses[$this->calls - 1]['continue'] ?? [];
		if ( !isset( $this->responses[$this->calls] ) || $params['rvstartid'] !== 1 ||
			$params['rvendid'] !== 3 || array_intersect_assoc( $previous, $params ) !== $previous ) {
			throw new RuntimeException( 'Wrong continuation request' );
		}

		return $this->responses[$this->calls++];
	}
}

function historyTestResponse( $text, $date, $token = null ) {
	$revision = [ 'timestamp' => $date, 'slots' => [ 'main' => [ '*' => $text ] ] ];
	$result = [ 'query' => [ 'pages' => [ [ 'revisions' => [ $revision ] ] ] ] ];
	if ( $token !== null ) $result['continue'] = [ 'continue' => '||', 'rvcontinue' => $token ];

	return $result;
}

$responses = [
	historyTestResponse( 'https://example.org/a', '2020-01-01T00:00:00Z', 'next' ),
	historyTestResponse( 'https://example.org/a https://example.org/b', '2020-01-02T00:00:00Z', 'final' ),
	historyTestResponse( 'https://example.org/c', '2020-01-03T00:00:00Z' )
];
$urls = [ '1:2' => 'https://example.org/a', 5 => 'https://example.org/b', 7 => 'https://example.org/c' ];
$api = new HistoryContinuationTestAPI( $responses );
$times = $api->getTimesAdded( $urls );
if ( $times !== [ '1:2' => 1577836800, 5 => 1577923200, 7 => 1578009600 ] || $api->calls !== 3 ) {
	throw new RuntimeException( 'Expected the earliest match across all three batches' );
}
$api = new HistoryContinuationTestAPI( $responses );
$api->getTimesAdded( [ $urls['1:2'] ] );
if ( $api->calls !== 1 ) {
	throw new RuntimeException( 'Requested another batch after all URLs were found' );
}
$api = new HistoryContinuationTestAPI( $responses );
if ( $api->getTimesAdded( [ 'https://example.org/missing' ] ) !== [ null ] || $api->calls !== 3 ) {
	throw new RuntimeException( 'Expected an unknown date after exhausting the range' );
}
$repeating = [ $responses[0], $responses[0] ];
$api = new HistoryContinuationTestAPI( $repeating );
if ( $api->getTimesAdded( [ 'https://example.org/missing' ] ) !== [ null ] || $api->calls !== 2 ) {
	throw new RuntimeException( 'Repeated token should stop with an unknown date' );
}
$api = new HistoryContinuationTestAPI( [ [ 'error' => [ 'code' => 'test' ] ] ] );
if ( $api->getTimesAdded( [ $urls['1:2'] ] ) !== [ null ] ) {
	throw new RuntimeException( 'Failed history request should return an unknown date' );
}

$empty = [ 'continue' => [ 'continue' => '||', 'rvcontinue' => 'skip' ] ];
$api = new HistoryContinuationTestAPI( [ $empty, $responses[0] ] );
if ( $api->getTimesAdded( [ $urls['1:2'] ] ) !== [ 1577836800 ] || $api->calls !== 2 ) {
	throw new RuntimeException( 'An empty batch with continuation should be followed' );
}
$badTime = historyTestResponse( $urls['1:2'], 'invalid', 'skip' );
$api = new HistoryContinuationTestAPI( [ $badTime, $responses[0] ] );
if ( $api->getTimesAdded( [ $urls['1:2'] ] ) !== [ 1577836800 ] || $api->calls !== 2 ) {
	throw new RuntimeException( 'An invalid timestamp should not end a search' );
}

foreach ( [ historyTestResponse( $urls['1:2'], [], 'skip' ),
	historyTestResponse( [], '2020-01-01T00:00:00Z', 'skip' ) ] as $malformed ) {
	$api = new HistoryContinuationTestAPI( [ $malformed, $responses[0] ] );
	if ( $api->getTimesAdded( [ $urls['1:2'] ] ) !== [ 1577836800 ] || $api->calls !== 2 ) {
		throw new RuntimeException( 'Malformed revision data should be skipped' );
	}
}
$api = new HistoryContinuationTestAPI( [ [ 'continue' => [ 'rvcontinue' => [] ] ] ] );
if ( $api->getTimesAdded( [ $urls['1:2'] ] ) !== [ null ] || $api->calls !== 1 ) {
	throw new RuntimeException( 'An invalid continuation must stop the search' );
}
