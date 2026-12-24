<?php

require_once __DIR__ . '/../app/src/Core/APII.php';
require_once __DIR__ . '/../app/src/Core/WorkerFailureTracker.php';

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
		$this->id = $id;
	}

	public function closeResources() {
		self::$closed[] = $this->id;
		if ( $this->id === 6 ) throw new RuntimeException( 'Cleanup failed' );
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
		return [ 'pagemodified' => false ];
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

echo "Worker isolation and failure tracking tests passed.\n";
