<?php

// Test the real checkpoint UPDATE builder with a mysqli double. Use -n so
// that the standalone regression does not require a running database.
if ( extension_loaded( 'mysqli' ) ) {
	if ( ( $argv[1] ?? '' ) === '--no-extensions' ) {
		echo "Checkpoint SQL test requires mysqli to be a loadable extension.\n";
		exit( 0 );
	}
	passthru( escapeshellarg( PHP_BINARY ) . ' -n ' . escapeshellarg( __FILE__ ) . ' --no-extensions', $status );
	exit( $status );
}

if ( !extension_loaded( 'mysqli' ) ) {
	class mysqli {
    }

	function mysqli_escape_string( $connection, $value ) {
 return addslashes( $value );
    }

	function mysqli_query( $connection, $query ) {
		$GLOBALS['queries'][] = $query;
		return !$GLOBALS['failQuery'];
	}

	function mysqli_errno( $connection ) {
 return 1234;
    }

	function mysqli_error( $connection ) {
 return 'Simulated checkpoint write failure';
    }
}

const SECONDARYDB = 'fixture';
const TESTMODE = false;
const IAVERBOSE = false;

require_once __DIR__ . '/../app/src/Core/DB.php';

class WorkerCheckpointDB extends DB {
	public static function initialize() {
		self::$db = new mysqli();
		self::$checkPoint = [ 'checkpoint_id' => 7, 'checkpoint' => 'old', 'stats' => '', 'c' => '' ];
	}
}

WorkerCheckpointDB::initialize();
$queries = [];
$failQuery = false;
$data = [ 'checkpoint' => 'page', 'stats' => 'stats', 'c' => "O'Reilly" ];
if ( !DB::setCheckpoint( $data ) || $queries !== [
	"UPDATE `fixture`.externallinks_checkpoints SET `checkpoint`='page', `stats`='stats', `c`='O\\'Reilly' WHERE checkpoint_id = 7;"
] || DB::getCheckpoint() !== array_merge( [ 'checkpoint_id' => 7 ], $data ) ) {
	throw new RuntimeException( 'Checkpoint fields not committed in one valid UPDATE' );
}
$failQuery = true;
ob_start();
$success = DB::setCheckpoint( [ 'checkpoint' => 'next', 'stats' => 'new' ] );
ob_end_clean();
if ( $success || DB::getCheckpoint() !== array_merge( [ 'checkpoint_id' => 7 ], $data ) ) {
	throw new RuntimeException( 'Failed checkpoint write changed cached checkpoint' );
}

// Single-field checkpoint updates must retain the other saved fields,
// and a successful retry after an error must update the in-memory cache.
$failQuery = false;
$previous = DB::getCheckpoint();
$cases = [
	[ [ 'stats' => 'updated stats' ], " `stats`='updated stats'" ],
	[ [ 'checkpoint' => "Café's checkpoint" ], " `checkpoint`='Café\\'s checkpoint'" ],
	[ [ 'c' => '' ], " `c`=''" ],
	[ [ 'stats' => '0', 'checkpoint' => '', 'c' => 'next batch' ], " `stats`='0', `checkpoint`='', `c`='next batch'" ],
];
foreach ( $cases as [ $fields, $assignmentSQL ] ) {
	$before = count( $queries );
	if ( !DB::setCheckpoint( $fields ) || count( $queries ) !== $before + 1 ) {
		throw new RuntimeException( 'Checkpoint write was not a single statement' );
	}
	$expected = "UPDATE `fixture`.externallinks_checkpoints SET$assignmentSQL WHERE checkpoint_id = 7;";
	$previous = array_replace( $previous, $fields );
	if ( end( $queries ) !== $expected || DB::getCheckpoint() !== $previous ) {
		throw new RuntimeException( 'Single-field update lost cache fields or invalid SQL generated' );
	}
}

echo "Atomic checkpoint SQL tests passed.\n";
