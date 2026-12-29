<?php

// Run the actual GUI worker loop with local doubles and no live services.
if ( ( $argv[1] ?? '' ) === '--fixture' ) {
	$directory = $argv[2];
	$input = json_decode( file_get_contents( $directory . '/input.json' ), true );
	$state = $input['state'];
	$attempts = [];
	$updates = [];
	register_shutdown_function( function () use ( $directory, &$state, &$attempts, &$updates ) {
		file_put_contents( $directory . '/result.json', json_encode( compact( 'state', 'attempts', 'updates' ) ) );
	} );

	define( 'SECONDARYDB', 'fixture' );
	define( 'USERNAME', 'Bot' );
	define( 'USERAGENT', 'Worker test' );
	define( 'API', 'https://example.invalid/api.php' );
	foreach ( [
		'USERAGENT', 'MAXCONNECTS', 'MAXREDIRS', 'ENCODING', 'RETURNTRANSFER', 'TIMEOUT', 'CONNECTTIMEOUT',
		'FOLLOWLOCATION', 'SSL_VERIFYPEER', 'SSL_VERIFYHOST', 'SAFE_UPLOAD', 'DNS_USE_GLOBAL_CACHE', 'DNS_CACHE_TIMEOUT',
		'URL', 'HTTPHEADER', 'HTTPGET', 'POST'
	] as $i => $option ) {
		if ( !defined( 'CURLOPT_' . $option ) ) define( 'CURLOPT_' . $option, $i );
	}

	// PHP 8 removes disabled functions, so provide a no-op in that case.
	// PHP 7.4 retains disabled functions (calls warn without sleeping).
	if ( PHP_VERSION_ID >= 80000 ) {
		function sleep( $seconds ) {
		}
	}

	function curl_init() {
 return new stdClass();
    }

	function curl_setopt( $handle, $option, $value ) {
		if ( $option === CURLOPT_URL ) $handle->url = $value;
		return true;
	}

	function curl_exec( $handle ) {
		parse_str( parse_url( $handle->url, PHP_URL_QUERY ), $query );
		$id = (int)substr( $query['titles'], 5 );
		return json_encode( [ 'query' => [ 'pages' => [ $id => [
			'pageid' => $id, 'title' => $query['titles'], 'ns' => 0
		] ] ] ] );
	}

	class Memory {
		public static function clean() {
        }
	}
	class OAuth {
    }
	class FakeDeadlinkChecker {
    }
	class_alias( FakeDeadlinkChecker::class, 'Wikimedia\\DeadlinkChecker\\CheckIfDead' );
	class User {
		public function __construct( ...$args ) {
        }

		public function getUsername() {
 return 'Requester';
        }

		public function hasEmail() {
 return false;
        }

		public function getUserLinkID() {
 return 1;
        }

		public function setLastAction( $time ) {
        }
	}

	class DB {
		public static function checkDB() {
        }

		public static function quoteIdentifier( $identifier ) {
 return "`$identifier`";
        }

		public static function generateLogReport() {
 exit( 0 );
        }
	}

	class FakeResult {
		private $rows;

		public function __construct( $rows ) {
 $this->rows = array_values( $rows );
        }

		public function num_rows() {
 return count( $this->rows );
        }

		public function fetch_assoc() {
 return array_shift( $this->rows );
        }

		public function free() {
        }
	}

	class DB2 {
		private $progressWrites = 0;

		private function failProgressWrite() {
			$this->progressWrites++;
			$failure = $GLOBALS['input']['failWrite'];
			return $failure === true || $failure === $this->progressWrites;
		}

		public function sanitize( $value ) {
 return $value;
        }

		public function insertLogEntry( ...$args ) {
        }

		public function queryDB( $sql ) {
			$state =& $GLOBALS['state'];
			if ( strpos( $sql, 'externallinks_user WHERE' ) !== false ) return new FakeResult( [ [ 'user_id' => 1 ] ] );
			if ( strpos( $sql, 'SELECT * FROM `fixture`.externallinks_botqueue WHERE' ) === 0 ) {
				return new FakeResult( [ [
					'queue_id' => 1, 'queue_status' => $state['queueStatus'], 'wiki' => 'enwiki',
					'queue_user' => 1, 'worker_finished' => $state['progress'], 'worker_target' => count( $state['pages'] ),
					'run_stats' => serialize( $state['stats'] )
				] ] );
			}
			if ( strpos( $sql, 'SELECT * FROM `fixture`.externallinks_botqueuepages' ) === 0 ) {
				return new FakeResult( array_filter( $state['pages'], function ( $page ) { return $page['status'] === 'wait';
                } ) );
			}
			if ( preg_match( "/^UPDATE `fixture`.externallinks_botqueue SET run_stats = '([^']+)' WHERE/", $sql, $match ) ) {
				if ( $this->failProgressWrite() ) return false;
				$state['stats'] = unserialize( $match[1] );
				return true;
			}
			if ( strpos( $sql, 'UPDATE `fixture`.externallinks_botqueue AS q JOIN' ) === 0 ) {
				$GLOBALS['updates'][] = $sql;
				if ( $this->failProgressWrite() ) return false;
				if ( !preg_match( "/q.worker_finished = (\d+), q.run_stats = '([^']*)'/", $sql, $progress ) ||
					!preg_match( "/p.status = CASE WHEN p.entry_id = (\d+) THEN '(complete|skipped)' ELSE 'skipped' END/", $sql, $status ) ||
					!preg_match( '/p.entry_id IN \(([\d,]+)\)/', $sql, $ids ) ||
					!preg_match( '/p.rev_id = CASE WHEN p.entry_id = \d+ THEN (\d+) ELSE 0 END/', $sql, $revision ) ) {
					throw new RuntimeException( 'Unexpected GUI progress update: ' . $sql );
				}
				if ( strpos( $sql, "p.status = 'wait'" ) === false ) throw new RuntimeException( 'Missing wait-state guard' );
				foreach ( explode( ',', $ids[1] ) as $id ) {
					if ( $state['pages'][$id]['status'] !== 'wait' ) throw new RuntimeException( 'Page finalized twice' );
					$state['pages'][$id]['status'] = $id === $status[1] ? $status[2] : 'skipped';
					$state['pages'][$id]['rev_id'] = $id === $status[1] ? (int)$revision[1] : 0;
				}
				$state['progress'] = (int)$progress[1];
				$state['stats'] = unserialize( $progress[2] );
				return true;
			}
			if ( strpos( $sql, 'SELECT queue_status FROM' ) === 0 ) return new FakeResult( [ [ 'queue_status' => $state['queueStatus'] ] ] );
			if ( strpos( $sql, 'UPDATE `fixture`.externallinks_botqueue SET `queue_status` = 2' ) === 0 ) {
				$state['queueStatus'] = 2;
				return true;
			}
			throw new RuntimeException( 'Unexpected GUI query: ' . $sql );
		}
	}
	class API {
		public static function botLogon() {
 return true;
        }

		public static function fetchConfiguration() {
 return [];
        }

		public static function escapeTags( &$config ) {
        }

		public static function generateOAuthHeader( ...$args ) {
 return '';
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
				'pagemodified' => true, 'linksanalyzed' => 1, 'linksarchived' => 1, 'linksrescued' => 1,
				'linkstagged' => 1, 'waybacksadded' => 1, 'othersadded' => 1, 'revid' => 100 + $id
			];
		}
	}

	chdir( $directory );
	set_include_path( $directory );
	$argv = [ 'guiworker.php', 0, 'testworker', 'enwiki' ];
	require __DIR__ . '/../app/src/html/guiworker.php';
	exit( 0 );
}

require_once __DIR__ . '/fixtures/worker-outcomes.php';

function checkGui( $condition, $message ) {
	if ( !$condition ) throw new RuntimeException( $message );
}

function newGuiState( $count ) {
	$pages = [];
	for ( $id = 1; $id <= $count; $id++ ) {
		$pages[$id] = [ 'entry_id' => $id, 'status' => 'wait', 'page_title' => "Page $id", 'rev_id' => 0 ];
	}
	return [
		'queueStatus' => 1, 'progress' => 0, 'pages' => $pages, 'stats' => [
			'pagesModified' => 0, 'pagesanalyzed' => 0, 'linksanalyzed' => 0, 'linksarchived' => 0,
			'linksrescued' => 0, 'linkstagged' => 0, 'waybacksadded' => 0, 'othersadded' => 0, 'runstart' => 1
		]
	];
}

function runGui( $state, $outcomes, $failWrite = false ) {
	$directory = tempnam( sys_get_temp_dir(), 'iabot-worker-gui-' );
	unlink( $directory );
	mkdir( $directory );
	file_put_contents( $directory . '/loader.php', '<?php' );
	file_put_contents( $directory . '/input.json', json_encode( compact( 'state', 'outcomes', 'failWrite' ) ) );
	try {
		// On PHP 7.4, curl is an unloaded extension in the offline process;
		// disabling its functions when they do not exist is unnecessary.
		$disabled = PHP_VERSION_ID >= 80000 ? 'pcntl_exec,sleep,curl_init,curl_setopt,curl_exec' : 'pcntl_exec,sleep';
		exec( workerFixturePhp() . ' -d disable_functions=' . escapeshellarg( $disabled ) . ' ' . escapeshellarg( __FILE__ ) .
			' --fixture ' . escapeshellarg( $directory ) . ' 2>&1', $output, $status );
		checkGui( file_exists( $directory . '/result.json' ), "GUI fixture did not run:\n" . implode( "\n", $output ) );
		$result = json_decode( file_get_contents( $directory . '/result.json' ), true );
		$result['status'] = $status;
		$result['output'] = implode( "\n", $output );
		return $result;
	} finally {
		@unlink( $directory . '/result.json' );
		unlink( $directory . '/input.json' );
		unlink( $directory . '/loader.php' );
		rmdir( $directory );
	}
}

$initial = newGuiState( 5 );
$outage = runGui( $initial, [ 2 => 'exception', 3 => 'exception', 4 => 'exception' ] );
checkGui( $outage['status'] === 4 && $outage['attempts'] === [ 1, 2, 3, 4 ], 'GUI worker did not stop at threshold: ' . $outage['output'] );
checkGui( $outage['state']['queueStatus'] === 1 && $outage['state']['progress'] === 1 &&
	$outage['state']['stats']['pagesanalyzed'] === 1, 'GUI outage inflated progress or completed job' );
checkGui( array_column( $outage['state']['pages'], 'status' ) === [ 'complete', 'wait', 'wait', 'wait', 'wait' ],
	'GUI outage permanently skipped waiting entries' );
$restarted = runGui( $outage['state'], [] );
checkGui( $restarted['status'] === 0 && $restarted['attempts'] === [ 2, 3, 4, 5 ] &&
	$restarted['state']['queueStatus'] === 2 && $restarted['state']['progress'] === 5 &&
	$restarted['state']['stats']['pagesanalyzed'] === 5, 'GUI restart lost or double-counted work: ' . $restarted['output'] );

$isolated = runGui( newGuiState( 4 ), [ 1 => 'exception', 2 => 'false', 3 => 'exception' ] );
checkGui( $isolated['status'] === 0 && $isolated['state']['progress'] === 4 &&
	$isolated['state']['stats']['pagesanalyzed'] === 1, 'GUI normal false did not resolve streak' );
checkGui( array_column( $isolated['state']['pages'], 'status' ) === [ 'skipped', 'skipped', 'skipped', 'complete' ],
	'GUI isolated failures or normal false not finalized correctly' );
checkGui( array_column( $isolated['state']['pages'], 'rev_id' ) === [ 0, 0, 0, 104 ], 'Incorrect GUI revision IDs' );

$tail = runGui( newGuiState( 2 ), [ 2 => 'exception' ] );
checkGui( $tail['status'] === 4 && $tail['state']['queueStatus'] === 1 && $tail['state']['progress'] === 1 &&
	$tail['state']['pages'][2]['status'] === 'wait', 'GUI trailing failure was discarded' );

$first = runGui( newGuiState( 2 ), [ 2 => 'type' ] );
$second = runGui( $first['state'], [ 2 => 'type' ] );
checkGui( $second['status'] === 4 && $second['state']['progress'] === 1, 'Second failure advanced progress' );
$changed = runGui( $second['state'], [ 2 => 'other' ] );
checkGui( $changed['status'] === 4 && $changed['state']['pages'][2]['status'] === 'wait', 'Different error skipped' );
$third = runGui( $second['state'], [ 2 => 'type' ] );
checkGui( $third['status'] === 0 && $third['state']['pages'][2]['status'] === 'skipped' &&
	$third['state']['progress'] === 2 && $third['state']['stats']['pagesanalyzed'] === 1 &&
	!isset( $third['state']['stats']['tailFailures'] ), 'Repeated GUI error not resolved exactly once' );
for ( $i = 0; $i < 3; $i++ ) {
	$tail = runGui( $tail['state'], [ 2 => 'exception' ] );
	checkGui( $tail['status'] === 4 && $tail['state']['progress'] === 1, 'Service failure abandoned' );
}

$writeFailure = runGui( newGuiState( 2 ), [ 1 => 'exception' ], true );
checkGui( $writeFailure['status'] === 4 && $writeFailure['state'] === newGuiState( 2 ),
	'Failed GUI progress update finalized pages or inflated counters' );

// All four-page outcome combinations must produce the same durable prefix
// as the independent oracle, with exact statuses, revisions and counters.
$matrixRuns = 0;
foreach ( workerOutcomeCases() as $pattern => $case ) {
	$label = "GUI $pattern";
	$result = runGui( newGuiState( 4 ), $case['outcomes'] );
	$complete = $case['resolved'] === 4;
	$state = $result['state'];
	checkGui( $result['attempts'] === $case['attempts'], "$label: attempted pages" );
	checkGui( $result['status'] === ( $complete ? 0 : 4 ) && $state['queueStatus'] === ( $complete ? 2 : 1 ),
		"$label: incorrect job status: " . $result['output'] );
	checkGui( $state['progress'] === $case['resolved'], "$label: incorrect durable progress" );
	foreach ( $state['pages'] as $id => $page ) {
		$status = $id > $case['resolved'] ? 'wait' : ( $pattern[$id - 1] === 'S' ? 'complete' : 'skipped' );
		checkGui( $page['status'] === $status && $page['rev_id'] === ( $status === 'complete' ? 100 + $id : 0 ),
			"$label: wrong page $id status or revision" );
	}
	foreach ( [ 'pagesanalyzed', 'pagesModified', 'linksanalyzed', 'linksarchived', 'linksrescued',
		'linkstagged', 'waybacksadded', 'othersadded' ] as $key ) {
		checkGui( $state['stats'][$key] === $case['analyzed'], "$label: incorrect $key" );
	}
	$matrixRuns++;
	if ( $complete ) continue;
	$restart = runGui( $state, [] );
	$recovered = $restart['state'];
	checkGui( $restart['status'] === 0 && $recovered['queueStatus'] === 2 &&
		$restart['attempts'] === $case['remaining'] && $recovered['progress'] === 4, "$label: recovery failed" );
	foreach ( $recovered['pages'] as $id => $page ) {
		$expected = $id <= $case['resolved'] ? $state['pages'][$id] :
			array_replace( $state['pages'][$id], [ 'status' => 'complete', 'rev_id' => 100 + $id ] );
		checkGui( $page === $expected, "$label: restart rewrote or skipped page $id" );
	}
	foreach ( [ 'pagesanalyzed', 'pagesModified', 'linksanalyzed', 'linksarchived', 'linksrescued',
		'linkstagged', 'waybacksadded', 'othersadded' ] as $key ) {
		checkGui( $recovered['stats'][$key] === $case['analyzed'] + count( $case['remaining'] ),
			"$label: incorrect recovered $key" );
	}
	$matrixRuns++;
}

// Inject a failure at every page-progress write, not just the first.
// The previous successful commits must survive the outage.
foreach ( range( 1, 4 ) as $write ) {
	$result = runGui( newGuiState( 4 ), [], $write );
	$state = $result['state'];
	$label = "GUI write $write";
	checkGui( $result['status'] === 4 && $result['attempts'] === range( 1, $write ) &&
		$state['queueStatus'] === 1 && $state['progress'] === $write - 1 &&
		$state['stats']['pagesanalyzed'] === $write - 1, "$label: failed write advanced progress" );
	foreach ( $state['pages'] as $id => $page ) {
		checkGui( $page['status'] === ( $id < $write ? 'complete' : 'wait' ), "$label: wrong durable status" );
	}
	$restart = runGui( $state, [] );
	checkGui( $restart['status'] === 0 && $restart['attempts'] === range( $write, 4 ) &&
		$restart['state']['queueStatus'] === 2 && $restart['state']['progress'] === 4 &&
		$restart['state']['stats']['pagesanalyzed'] === 4, "$label: recovery lost or duplicated work" );
}

// The grouped update must not skip the earlier failed page if the later
// normal page's progress update itself fails.
$result = runGui( newGuiState( 3 ), [ 1 => 'exception', 2 => 'false' ], 1 );
checkGui( $result['status'] === 4 && $result['attempts'] === [ 1, 2 ] &&
	$result['state'] === newGuiState( 3 ), 'Failed grouped update finalized pending pages' );
$restart = runGui( $result['state'], [] );
checkGui( $restart['status'] === 0 && $restart['attempts'] === [ 1, 2, 3 ] &&
	$restart['state']['progress'] === 3 && $restart['state']['stats']['pagesanalyzed'] === 3,
	'Failed grouped update not recovered exactly once' );

echo "GUI outcome matrix: $matrixRuns worker executions passed.\n";

echo "GUI worker queue and restart tests passed.\n";
