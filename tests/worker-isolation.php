<?php

require_once __DIR__ . '/../app/src/Core/APII.php';
require_once __DIR__ . '/../app/src/Core/WorkerFailureTracker.php';
require_once __DIR__ . '/../app/src/Core/WorkerCheckpoint.php';

const PROFILINGENABLED = false;
const APIICLASS = WorkerTestClient::class;
const PARSERCLASS = WorkerTestParser::class;

function checkWorker( $condition, $message ) {
	if ( !$condition ) throw new RuntimeException( $message );
}

class WorkerTestClient {
	public static $closed = [];
	public $id;

	public function __construct( $title, $id, $config, $cached ) {
		checkWorker( API::workerManagesCheckpoint(), 'Checkpoint ownership not set during construction' );
		if ( $id === 4 ) throw new RuntimeException( 'Client construction failed' );
		if ( $id === 11 ) throw new TypeError( 'Setup type error' );
		$this->id = $id;
	}

	public function closeResources() {
		self::$closed[] = $this->id;
		if ( $this->id === 6 || $this->id === 10 ) throw new RuntimeException( 'Cleanup failed' );
	}
}

class WorkerTestParser {
	private $client;

	public function __construct( $client ) {
		$this->client = $client;
		if ( $client->id === 5 ) throw new RuntimeException( 'Parser construction failed' );
	}

	public function analyzePage() {
		checkWorker( API::workerManagesCheckpoint(), 'Parser is allowed to advance worker checkpoint' );
		if ( $this->client->id === 1 ) throw new TypeError( 'Simulated failure' );
		if ( $this->client->id === 2 ) return false;
		if ( $this->client->id === 3 ) return 'unexpected result';
		if ( $this->client->id === 8 ) throw new ArithmeticError( 'Arithmetic failure' );
		if ( $this->client->id === 9 ) throw new RuntimeException( 'Service failure' );
		if ( $this->client->id === 10 ) $this->throwWithArgument( 'private-test-argument' );
		return [ 'pagemodified' => false ];
	}

	private function throwWithArgument( $argument ) {
		throw new TypeError( 'Failure with argument' );
	}
}

$logFile = tempnam( sys_get_temp_dir(), 'iabot-worker-' );
$oldLog = ini_get( 'error_log' );
ini_set( 'error_log', $logFile );
try {
	checkWorker( API::analyzeWorkerPage( 'Exception', 1, [], false, $failure ) === null, 'Exception not differentiated' );
	checkWorker( !API::workerManagesCheckpoint(), 'Checkpoint ownership leaked after exception' );
	$before = file_get_contents( $logFile );
	checkWorker( strpos( $before, 'TypeError: Simulated failure' ) !== false, 'Missing exception message' );
	checkWorker( strpos( $before, 'Stack trace:' ) !== false && strpos( $before, 'WorkerTestParser->analyzePage()' ) !== false,
		'Missing stack trace' );
	checkWorker( strpos( $failure, 'TypeError:' ) === 0, 'Parser failure not identified' );
	checkWorker( API::analyzeWorkerPage( 'False', 2, [] ) === false, 'Normal false treated as failure' );
	clearstatcache( true, $logFile );
	checkWorker( file_get_contents( $logFile ) === $before, 'Normal false was logged as an error' );
	checkWorker( API::analyzeWorkerPage( 'Unexpected', 3, [] ) === null, 'Unexpected type accepted' );
	checkWorker( API::analyzeWorkerPage( 'Client constructor', 4, [], false, $failure ) === null && $failure === null, 'Client constructor failure not isolated' );
	checkWorker( API::analyzeWorkerPage( 'Parser constructor', 5, [] ) === null, 'Parser constructor failure not isolated' );
	checkWorker( API::analyzeWorkerPage( 'Cleanup', 6, [] ) === [ 'pagemodified' => false ], 'Cleanup replaced analysis result' );
	checkWorker( API::analyzeWorkerPage( 'Success', 7, [] ) === [ 'pagemodified' => false ], 'Success after failure lost' );
	checkWorker( !API::workerManagesCheckpoint(), 'Checkpoint ownership leaked after success' );
	checkWorker( WorkerTestClient::$closed === [ 1, 2, 3, 5, 6, 7 ], 'Cleanup missed an initialized client' );
	clearstatcache( true, $logFile );
	$log = file_get_contents( $logFile );
	foreach ( [ 'No page statistics', 'Client construction failed', 'Parser construction failed', 'Cleanup failed' ] as $message ) {
		checkWorker( strpos( $log, $message ) !== false, "Missing diagnostic: $message" );
	}
	foreach ( [ 8 => 'ArithmeticError:', 9 => null, 10 => 'TypeError:', 11 => null ] as $id => $prefix ) {
		$failure = 'stale failure';
		checkWorker( API::analyzeWorkerPage( "Page $id", $id, [], false, $failure ) === null,
			"Page $id did not return the exception sentinel" );
		checkWorker( $prefix === null ? $failure === null : strpos( $failure, $prefix ) === 0,
			"Page $id produced an incorrect repeatable-error fingerprint" );
		checkWorker( !API::workerManagesCheckpoint(), "Page $id leaked checkpoint ownership" );
	}
	checkWorker( API::analyzeWorkerPage( 'Success after exceptions', 12, [], false, $failure ) === [ 'pagemodified' => false ] &&
		$failure === null, 'Normal result lost or stale fingerprint leaked' );
	checkWorker( WorkerTestClient::$closed === [ 1, 2, 3, 5, 6, 7, 8, 9, 10, 12 ],
		'Exception and cleanup combination lost or duplicated cleanup' );
	clearstatcache( true, $logFile );
	$log = file_get_contents( $logFile );
	checkWorker( strpos( $log, 'Failure with argument' ) !== false &&
		strpos( $log, 'throwWithArgument()' ) !== false &&
		strpos( $log, 'private-test-argument' ) === false, 'Stack trace leaked argument data' );
} finally {
	ini_set( 'error_log', $oldLog );
	unlink( $logFile );
}

$first = [ 'title' => 'First', 'pageid' => 1 ];
$second = [ 'title' => 'Second', 'pageid' => 2 ];
$third = [ 'title' => 'Third', 'pageid' => 3 ];
$fourth = [ 'title' => 'Fourth', 'pageid' => 4 ];
$continuation = [ 'apcontinue' => 'Next' ];
$tracker = new WorkerFailureTracker();
checkWorker( !$tracker->recordFailure( $first ), 'One exception should not stop the worker' );
checkWorker( !$tracker->recordFailure( $second ), 'Two exceptions should not stop the worker' );
$batch = $tracker->checkpointBatch( [ $third, $fourth ], $continuation );
checkWorker( unserialize( $batch['checkpoint'] )['id'] === 1, 'First unresolved page lost across batch boundary' );
checkWorker( unserialize( $batch['c'] ) === [
	'pages' => [ $first, $second, $third, $fourth ], 'return' => $continuation
], 'Pending pages or continuation lost across batch boundary' );
checkWorker( $tracker->recordFailure( $third ), 'Three consecutive exceptions should stop the worker' );
checkWorker( $tracker->pending() === [ $first, $second, $third ], 'Failed entries were discarded' );
checkWorker( WorkerFailureTracker::resumePages( unserialize( $batch['c'] )['pages'],
	unserialize( $batch['checkpoint'] ) ) === [ $first, $second, $third, $fourth ], 'Restart skipped failed pages' );
checkWorker( $tracker->resolve() === [ $first, $second, $third ], 'Resolved entries lost or reordered' );
checkWorker( $tracker->pending() === [], 'Normal result failed to reset streak' );
checkWorker( !$tracker->recordFailure( $fourth ), 'Streak counter did not reset' );
checkWorker( $tracker->checkpointBatch( [], [] )['checkpoint'] === serialize( [ 'title' => 'Fourth', 'id' => 4 ] ),
	'Trailing failure lost when no pages returned' );

$checkpoint = WorkerFailureTracker::checkpointAfter( [ $third, $fourth ], 0, $continuation, [ 'pagesAnalyzed' => 1 ] );
checkWorker( unserialize( $checkpoint['checkpoint'] )['id'] === 4, 'Progress did not point to next page' );
checkWorker( unserialize( $checkpoint['stats'] ) === [ 'pagesAnalyzed' => 1 ], 'Statistics not committed with cursor' );
checkWorker( !isset( $checkpoint['c'] ), 'Page list rewritten unnecessarily mid-batch' );
$checkpoint = WorkerFailureTracker::checkpointAfter( [ $third, $fourth ], 1, $continuation, [] );
checkWorker( $checkpoint['checkpoint'] === '' && unserialize( $checkpoint['c'] ) === [
	'pages' => [], 'return' => $continuation
], 'Completed batch did not preserve continuation' );
checkWorker( WorkerFailureTracker::resumePages( [ $first, $second ], [ 'id' => 2, 'title' => 'Renamed' ] ) === [ $second ],
	'Resume failed after page rename' );
checkWorker( WorkerFailureTracker::resumePages( [ $first, $second ], [ 'title' => 'Second' ] ) === [ $second ],
	'Legacy title-only checkpoint not supported' );
checkWorker( WorkerFailureTracker::resumePages( [ $first, $second ], [ 'id' => 999 ] ) === [ $first, $second ],
	'Unknown cursor silently skipped pages' );

// GUI entries remain pending until a normal result permits finalization.
$tracker = new WorkerFailureTracker();
$waiting = [ 'entry_id' => 111, 'status' => 'wait' ];
checkWorker( !$tracker->recordFailure( $waiting ) && $tracker->pending() === [ $waiting ], 'GUI failure not deferred' );
checkWorker( $tracker->resolve() === [ $waiting ] && $tracker->pending() === [], 'GUI failure not released on normal result' );

// Persisted retry evidence must match both the page and failure exactly.
// Malformed or stale retry records must never authorize skipping a page.
$error = 'TypeError:parser.php:10';
$otherError = 'TypeError:parser.php:20';
foreach ( [
	null, false, 2, 'invalid', [], [ 'id' => 1, 'error' => $error ],
	[ 'id' => 2, 'error' => $error, 'count' => 2 ],
	[ 'id' => '1', 'error' => $error, 'count' => 2 ],
	[ 'id' => 1, 'error' => $otherError, 'count' => 2 ],
	[ 'id' => 1, 'error' => $error, 'count' => 0 ],
	[ 'id' => 1, 'error' => $error, 'count' => -1 ],
	[ 'id' => 1, 'error' => $error, 'count' => 3 ],
	[ 'id' => 1, 'error' => $error, 'count' => '2' ],
	[ 'id' => 1, 'error' => $error, 'count' => 2.0 ],
	[ 'id' => 1, 'error' => $error, 'count' => true ]
] as $record ) {
	$retry = $record;
	checkWorker( !WorkerFailureTracker::repeatedFailure( $retry, 1, $error ) &&
		$retry === [ 'id' => 1, 'error' => $error, 'count' => 1 ],
		'Malformed or mismatching retry evidence was accepted: ' . var_export( $record, true ) );
}
foreach ( [ 1, 2 ] as $count ) {
	$retry = [ 'id' => 1, 'error' => $error, 'count' => $count ];
	checkWorker( WorkerFailureTracker::repeatedFailure( $retry, 1, $error ) === ( $count === 2 ) &&
		$retry['count'] === $count + 1, 'Matching retry did not advance exactly once' );
}
$retry = [ 'id' => 1, 'error' => $error, 'count' => 2 ];
checkWorker( !WorkerFailureTracker::repeatedFailure( $retry, 1, null ) && $retry === null,
	'Service error did not clear parser retry evidence' );
checkWorker( !WorkerFailureTracker::repeatedFailure( $retry, 1, $error ) && $retry['count'] === 1,
	'Parser failure after service outage inherited old retry count' );

// Round-trip the actual checkpoint payload through master's safe decoder.
// The new retry metadata, continuation and page identity must survive.
$retryPage = [ 'title' => "Café's page", 'pageid' => 9,
	'tailFailure' => [ 'id' => 9, 'error' => $error, 'count' => 2 ] ];
$nextPage = [ 'title' => 'Renamed page', 'pageid' => 10 ];
$tracker = new WorkerFailureTracker();
$tracker->recordFailure( $retryPage );
$saved = $tracker->checkpointBatch( [ $nextPage ], [ 'continue' => '-||', 'apcontinue' => 'Next' ] );
$decoded = WorkerCheckpoint::batch( $saved['c'] );
checkWorker( $decoded === [ 'pages' => [ $retryPage, $nextPage ], 'return' => [ 'continue' => '-||', 'apcontinue' => 'Next' ] ],
	'Validated checkpoint discarded retry metadata or continuation' );
checkWorker( WorkerCheckpoint::lastPage( $saved['checkpoint'] ) === [ 'title' => "Café's page", 'id' => 9 ],
	'Validated checkpoint changed non-ASCII page identity' );
foreach ( [
	[ null, [ $retryPage, $nextPage ] ],
	[ false, [ $retryPage, $nextPage ] ],
	[ [], [ $retryPage, $nextPage ] ],
	[ [ 'title' => 'Missing' ], [ $retryPage, $nextPage ] ],
	[ [ 'id' => 99, 'title' => 'Renamed page' ], [ $retryPage, $nextPage ] ],
	[ [ 'id' => '10', 'title' => 'Old page title' ], [ $nextPage ] ],
	[ [ 'title' => 'Renamed page' ], [ $nextPage ] ],
	[ [ 'id' => 9, 'title' => 'Wrong title' ], [ $retryPage, $nextPage ] ]
] as [ $cursor, $expected ] ) {
	checkWorker( WorkerFailureTracker::resumePages( [ 4 => $retryPage, 8 => $nextPage ], $cursor ) === $expected,
		'Resume with sparse keys or changed identity failed: ' . var_export( $cursor, true ) );
}
checkWorker( WorkerFailureTracker::resumePages( [], [ 'id' => 9 ] ) === [], 'Empty resume created a page' );
foreach ( [ [], [ 'apcontinue' => 'Next' ] ] as $continuation ) {
	$finished = WorkerFailureTracker::checkpointAfter( [ $retryPage ], 0, $continuation, [] );
	checkWorker( $finished['checkpoint'] === '' &&
		WorkerCheckpoint::batch( $finished['c'] ) === [ 'pages' => [], 'return' => $continuation ],
		'Validated completed batch lost its distinct empty-list state' );
}

echo "Worker isolation and failure tracking tests passed.\n";
