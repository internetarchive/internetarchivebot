<?php

require_once __DIR__ . '/../app/src/Core/WorkerCheckpoint.php';

foreach ( [ 'bad', serialize( 1 ), serialize( 'text' ), serialize( [] ) ] as $bad ) {
	if ( WorkerCheckpoint::stats( $bad, true ) !== false || WorkerCheckpoint::batch( $bad ) !== false ) {
		throw new RuntimeException( 'Invalid state accepted' );
	}
}
$guiStats = array_fill_keys( [ 'pagesanalyzed', 'linksanalyzed', 'linksrescued', 'linkstagged', 'linksarchived',
	'waybacksadded', 'othersadded', 'pagesModified' ], 0 );
$before = time();
$newJob = WorkerCheckpoint::stats( serialize( $guiStats ), true );
if ( !$newJob || $newJob['runstart'] < $before || $newJob['runstart'] > time() ) {
	throw new RuntimeException( 'Valid new job rejected' );
}
$batch = [ 'return' => [], 'pages' => [ [ 'title' => 'Page', 'pageid' => 1 ] ] ];
if ( WorkerCheckpoint::batch( serialize( $batch ) ) !== $batch ) throw new RuntimeException( 'Valid batch lost' );
$batch['return'] = 'invalid';
if ( WorkerCheckpoint::batch( serialize( $batch ) ) !== false ) throw new RuntimeException( 'Bad resume accepted' );

$page = [ 'title' => 'Café', 'pageid' => 12 ];
if ( WorkerCheckpoint::lastPage( serialize( $page ) ) !== $page ) throw new RuntimeException( 'Last page lost' );
foreach ( [ null, false, 'broken', serialize( [] ), serialize( [ 'title' => 4 ] ) ] as $raw ) {
	if ( WorkerCheckpoint::lastPage( $raw ) !== false ) throw new RuntimeException( 'Invalid last page accepted' );
}

$batch = [ 'return' => [ 'continue' => '-||', 'apcontinue' => 'Next' ], 'pages' => [ $page ] ];
foreach ( [ [ 'return' => [ [] ] ], [ 'return' => [ null ] ], [ 'pages' => false ],
	[ 'pages' => [ $page, [ 'title' => 'Missing ID' ] ] ],
	[ 'pages' => [ [ 'title' => 'Page', 'pageid' => '12' ] ] ],
	[ 'pages' => [ [ 'title' => null, 'pageid' => 12 ] ] ] ] as $invalid ) {
	if ( WorkerCheckpoint::batch( serialize( $invalid + $batch ) ) !== false ) {
		throw new RuntimeException( 'Malformed batch accepted: ' . json_encode( $invalid ) );
	}
}

$stats = array_combine( [ 'pagesAnalyzed', 'linksAnalyzed', 'linksFixed', 'linksTagged', 'pagesModified',
	'linksArchived', 'waybacksAdded', 'othersAdded' ], range( 1, 8 ) );
$stats['runstart'] = 123;
$guiStats['runstart'] = 0;
foreach ( [ $stats, $guiStats ] as $mode => $valid ) {
	if ( WorkerCheckpoint::stats( serialize( $valid ), (bool)$mode ) !== $valid ) {
		throw new RuntimeException( 'Existing counters or start time changed' );
	}
	foreach ( $valid as $key => $value ) {
		$invalid = $valid;
		unset( $invalid[$key] );
		if ( !( $mode && $key === 'runstart' ) && WorkerCheckpoint::stats( serialize( $invalid ), (bool)$mode ) !== false ) {
			throw new RuntimeException( "Missing $key accepted" );
		}
		foreach ( [ -1, '0', 1.5, null, false, [] ] as $bad ) {
			$invalid[$key] = $bad;
			if ( WorkerCheckpoint::stats( serialize( $invalid ), (bool)$mode ) !== false ) {
				throw new RuntimeException( "Invalid $key accepted in mode $mode" );
			}
		}
	}
}

// Run the real startup code, stopping before the first configuration request.
function testWorkerStartup( $row, $expectedBatch, $expectedStats, $case ) {
	DB::$row = $row;
	$locales = [ 'en' => [ 'C' ] ];
	$before = time();
	ob_start();
	try {
		require __DIR__ . '/../app/src/deadlink.php';
		throw new RuntimeException( "$case stopped before loading configuration" );
	} catch ( CheckpointsLoaded $e ) {
		if ( $return !== $expectedBatch['return'] || $pages !== $expectedBatch['pages'] ) {
			throw new RuntimeException( "$case restored the wrong scan position" );
		}
		$counters = [ $pagesAnalyzed, $linksAnalyzed, $linksFixed, $linksTagged, $pagesModified,
			$linksArchived, $waybackadded, $otheradded ];
		if ( $counters !== ( $expectedStats ? range( 1, 8 ) : array_fill( 0, 8, 0 ) ) ) {
			throw new RuntimeException( "$case restored the wrong counters" );
		}
		if ( $expectedStats ? $runstart !== 123 : ( $runstart < $before || $runstart > time() ) ) {
			throw new RuntimeException( "$case restored the wrong start time" );
		}
	} finally {
		ob_end_clean();
	}
}

$fixtures = __DIR__ . '/fixtures/worker';
require_once $fixtures . '/Core/init.php';
$oldPath = set_include_path( $fixtures );
$log = tempnam( sys_get_temp_dir(), 'iab-worker-' );
$oldLog = ini_set( 'error_log', $log );
$oldLocale = setlocale( LC_ALL, 0 );
try {
	$fresh = [ 'return' => [], 'pages' => false ];
	$completed = [ 'return' => [], 'pages' => [] ];
	$batches = [ 'missing' => '', 'empty' => serialize( $completed ),
		'corrupt' => 'broken', 'valid' => serialize( $batch ) ];
	$runs = [ 'missing' => '', 'corrupt' => 'broken', 'valid' => serialize( $stats ) ];
	foreach ( $batches as $kind => $c ) {
		foreach ( $runs as $state => $raw ) {
			file_put_contents( $log, '' );
			$case = "Batch $kind, statistics $state";
			// A completed scan must not fetch the first batch again on restart.
			$expectedBatch = $kind === 'valid' ? $batch : ( $kind === 'empty' ? $completed : $fresh );
			testWorkerStartup( [ 'c' => $c, 'stats' => $raw ], $expectedBatch,
				$state === 'valid', $case );
			$messages = file_get_contents( $log );
			if ( substr_count( $messages, 'Invalid saved page batch' ) !== (int)( $kind === 'corrupt' ) ||
			     substr_count( $messages, 'Invalid saved statistics' ) !== (int)( $state === 'corrupt' ) ) {
				throw new RuntimeException( "$case produced unexpected logs: $messages" );
			}
		}
	}
} finally {
	setlocale( LC_ALL, $oldLocale );
	set_include_path( $oldPath );
	ini_set( 'error_log', $oldLog );
	unlink( $log );
}
