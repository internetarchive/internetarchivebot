<?php

// Exercise the actual CLI loop in a subprocess, with in-memory API and DB doubles.
// No network, live wiki, database, or production configuration is needed.
if ( ( $argv[1] ?? '' ) === '--fixture' ) {
	$directory = $argv[2];
	$input = json_decode( file_get_contents( $directory . '/input.json' ), true );
	$state = $input['checkpoint'];
	$attempts = [];
	$fetches = [];
	$ended = false;
	$writes = 0;
	register_shutdown_function( function () use ( $directory, &$state, &$attempts, &$fetches, &$ended ) {
		file_put_contents( $directory . '/result.json', json_encode( compact( 'state', 'attempts', 'fetches', 'ended' ) ) );
	} );

	define( 'DEBUG', $input['limited'] );
	define( 'LIMITEDRUN', $input['limited'] );
	define( 'BOTLOCALE', serialize( [ 'C' ] ) );
	define( 'BOTLANGUAGE', 'en' );
	$debugStyle = $input['limit'];
	$locales = [ 'en' => [ 'C' ] ];

	class Memory {
		public static function clean() {}
	}

	class CiteMap {
		public static function updateMaps() {}
	}

	class DB {
		public static function checkDB() {}
		public static function checkpointCheckRun() { return true; }
		public static function getCheckpoint() { return $GLOBALS['state']; }
		public static function setCheckpoint( $changes ) {
			if ( ++$GLOBALS['writes'] === $GLOBALS['input']['failWrite'] ) return false;
			$GLOBALS['state'] = array_replace( $GLOBALS['state'], $changes );
			return true;
		}
		public static function generateLogReport() {}
		public static function checkpointEndRun() {
			$GLOBALS['ended'] = true;
			exit( 0 );
		}
	}

	class API {
		public static function botLogon() { return true; }
		public static function fetchConfiguration( &$junk, $force, $reload ) {
			return [ 'page_scan' => $GLOBALS['input']['pageScan'], 'deadlink_tags' => [ 'Dead link' ] ];
		}
		public static function escapeTags( &$config ) {}
		public static function getTemplateNamespaceName() { return 'Template'; }
		public static function getTitlesLimit() { return 2; }
		public static function getAllArticles( $limit, $resume, $namespace ) {
			$index = $resume['batch'] ?? 0;
			$GLOBALS['fetches'][] = $index;
			$batches = $GLOBALS['input']['batches'];
			if ( !isset( $batches[$index] ) ) throw new RuntimeException( 'Unexpected batch fetch' );
			$pages = array_map( function ( $id ) { return [ 'pageid' => $id, 'title' => "Page $id" ]; }, $batches[$index] );
			return [ $pages, isset( $batches[$index + 1] ) ? [ 'batch' => $index + 1 ] : [] ];
		}
		public static function getTaggedArticles( &$titles, $limit, $resume ) {
			return self::getAllArticles( $limit, $resume, 0 );
		}
		public static function getBatchText( $ids, $type, &$unhandled, $flag, &$revisions ) {
			$revisions = array_fill_keys( $ids, 1 );
			return array_fill_keys( $ids, 'wikitext' );
		}
		public static function analyzeWorkerPage( $title, $id, $config, $cached = false, &$failure = null ) {
			$failure = null;
			$GLOBALS['attempts'][] = $id;
			$outcome = $GLOBALS['input']['outcomes'][$id] ?? 'success';
			if ( $outcome === 'exception' ) return null;
			if ( $outcome === 'type' || $outcome === 'other' ) {
				$failure = 'TypeError:parser.php:' . ( $outcome === 'type' ? 10 : 20 );
				return null;
			}
			if ( $outcome === 'false' ) return false;
			return [
				'pagemodified' => true, 'linksanalyzed' => 1, 'linksarchived' => 1,
				'linksrescued' => 1, 'linkstagged' => 1, 'waybacksadded' => 1, 'othersadded' => 1
			];
		}
	}

	chdir( $directory );
	set_include_path( $directory );
	$argv = [ 'deadlink.php' ];
	require __DIR__ . '/../app/src/deadlink.php';
	exit( 0 );
}

function checkCli( $condition, $message ) {
	if ( !$condition ) throw new RuntimeException( $message );
}

function runCli( $batches, $outcomes, $checkpoint = [], $overrides = [] ) {
	$directory = tempnam( sys_get_temp_dir(), 'iabot-worker-cli-' );
	unlink( $directory );
	mkdir( $directory );
	mkdir( $directory . '/Core' );
	file_put_contents( $directory . '/Core/init.php', '<?php' );
	$input = array_replace( compact( 'batches', 'outcomes', 'checkpoint' ), [
		'pageScan' => 0, 'limited' => false, 'limit' => 0, 'failWrite' => 0
	], $overrides );
	file_put_contents( $directory . '/input.json', json_encode( $input ) );
	try {
		exec( escapeshellarg( PHP_BINARY ) . ' -n ' . escapeshellarg( __FILE__ ) .
			' --fixture ' . escapeshellarg( $directory ) . ' 2>&1', $output, $status );
		checkCli( file_exists( $directory . '/result.json' ), "Worker fixture did not run:\n" . implode( "\n", $output ) );
		$result = json_decode( file_get_contents( $directory . '/result.json' ), true );
		$result['status'] = $status;
		$result['output'] = implode( "\n", $output );
		return $result;
	} finally {
		@unlink( $directory . '/result.json' );
		unlink( $directory . '/input.json' );
		unlink( $directory . '/Core/init.php' );
		rmdir( $directory . '/Core' );
		rmdir( $directory );
	}
}

function savedPage( $result ) {
	return unserialize( $result['state']['checkpoint'] )['id'];
}

function analyzed( $result ) {
	return isset( $result['state']['stats'] ) ? unserialize( $result['state']['stats'] )['pagesAnalyzed'] : 0;
}

foreach ( [ 0, 1 ] as $pageScan ) {
	$outage = runCli( [ [ 1, 2 ], [ 3, 4, 5 ] ], [
		2 => 'exception', 3 => 'exception', 4 => 'exception'
	], [], [ 'pageScan' => $pageScan ] );
	checkCli( $outage['status'] === 1 && !$outage['ended'], 'Outage marked run complete' );
	checkCli( $outage['attempts'] === [ 1, 2, 3, 4 ], 'Circuit breaker did not stop at third failure' );
	checkCli( savedPage( $outage ) === 2 && analyzed( $outage ) === 1, 'Outage lost checkpoint or inflated statistics' );
	$restarted = runCli( [], [], $outage['state'], [ 'pageScan' => $pageScan ] );
	checkCli( $restarted['status'] === 0 && $restarted['ended'], 'Recovered run did not finish' );
	checkCli( $restarted['attempts'] === [ 2, 3, 4, 5 ] && analyzed( $restarted ) === 5, 'Restart lost or double-counted pages' );
	checkCli( $restarted['fetches'] === [], 'Restart discarded durable page list' );
}

$isolated = runCli( [ [ 1, 2, 3, 4, 5, 6 ] ], [
	1 => 'exception', 2 => 'exception', 3 => 'false', 4 => 'exception', 5 => 'exception'
] );
checkCli( $isolated['status'] === 0 && $isolated['ended'] && analyzed( $isolated ) === 1, 'Normal false did not reset failure streak' );
checkCli( $isolated['attempts'] === [ 1, 2, 3, 4, 5, 6 ], 'Isolated exceptions stopped remaining work' );

$tail = runCli( [ [ 1, 2 ] ], [ 2 => 'exception' ] );
checkCli( $tail['status'] === 1 && !$tail['ended'] && savedPage( $tail ) === 2, 'Trailing failure discarded' );
$retry = runCli( [], [], $tail['state'] );
checkCli( $retry['status'] === 0 && $retry['attempts'] === [ 2 ] && analyzed( $retry ) === 2, 'Trailing failure not retried' );

$emptyTail = runCli( [ [ 1 ], [], [ 2, 3, 4 ] ], [ 1 => 'exception', 2 => 'exception', 3 => 'exception' ] );
checkCli( $emptyTail['status'] === 1 && savedPage( $emptyTail ) === 1, 'Empty batch cleared pending failure' );
checkCli( $emptyTail['attempts'] === [ 1, 2, 3 ], 'Empty batch reset circuit breaker' );

$limit = runCli( [ [ 1, 2 ] ], [ 1 => 'exception' ], [], [ 'limited' => true, 'limit' => 1 ] );
checkCli( $limit['status'] === 1 && !$limit['ended'] && $limit['attempts'] === [ 1 ] && savedPage( $limit ) === 1,
	'Limited-run failure discarded or ignored limit' );

$first = runCli( [ [ 1, 2 ] ], [ 2 => 'type' ] );
$second = runCli( [], [ 2 => 'type' ], $first['state'] );
checkCli( $second['status'] === 1 && savedPage( $second ) === 2, 'Second failure advanced cursor' );
$changed = runCli( [], [ 2 => 'other' ], $second['state'] );
checkCli( $changed['status'] === 1 && !$changed['ended'], 'Different error skipped' );
$third = runCli( [], [ 2 => 'type' ], $second['state'] );
checkCli( $third['status'] === 0 && $third['ended'] && analyzed( $third ) === 1 &&
	$third['attempts'] === [ 2 ], 'Repeated trailing failure did not advance safely' );
for ( $i = 0; $i < 3; $i++ ) {
	$tail = runCli( [], [ 2 => 'exception' ], $tail['state'] );
	checkCli( $tail['status'] === 1 && savedPage( $tail ) === 2, 'Service failure abandoned' );
}

$writeFailure = runCli( [ [ 1, 2 ] ], [], [], [ 'failWrite' => 2 ] );
checkCli( $writeFailure['status'] === 1 && !$writeFailure['ended'] && $writeFailure['attempts'] === [ 1 ],
	'Worker proceeded after failed progress write' );
checkCli( savedPage( $writeFailure ) === 1 && analyzed( $writeFailure ) === 0, 'Uncommitted checkpoint advanced' );

$finished = runCli( [], [], $isolated['state'] );
checkCli( $finished['ended'] && $finished['fetches'] === [] && $finished['attempts'] === [],
	'Completed batch restarted full scan before end-of-run bookkeeping' );

echo "CLI worker checkpoint and restart tests passed.\n";
