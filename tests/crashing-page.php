<?php

// Runs the bot's real main loop over a small pretend wiki, where some pages end the worker.  Every start of the
// worker only knows what the one before it saved.

require_once __DIR__ . '/../app/src/Core/WorkerCheckpoint.php';

const APIICLASS = CrashingPageObject::class;
const BOTLANGUAGE = 'en';
const DEBUG = false;
const LIMITEDRUN = false;
const PARSERCLASS = CrashingPageParser::class;
define( 'BOTLOCALE', serialize( 'C' ) );

class CrashingPageRunEnded extends Exception {
}

class CrashingPageObject {
	public $id;

	public function __construct( $title, $id, $config, $text ) {
		$this->id = $id;
	}

	public function closeResources() {
	}
}

class CrashingPageParser {
	private $id;

	public function __construct( $page ) {
		$this->id = $page->id;
	}

	public function analyzePage() {
		if ( CrashingPageWiki::$crashes > 0 ) {
			CrashingPageWiki::$crashes--;
			throw new RuntimeException( 'Any page ends the worker right now' );
		}
		if ( ( CrashingPageWiki::$badPages[$this->id] ?? 0 ) > 0 ) {
			CrashingPageWiki::$badPages[$this->id]--;
			throw new RuntimeException( "Page $this->id ends the worker" );
		}
		CrashingPageWiki::$analyzed[] = $this->id;

		return array_fill_keys( [ 'pagemodified', 'linksanalyzed', 'linksarchived', 'linksrescued', 'linkstagged',
			'waybacksadded', 'othersadded' ], 0 );
	}
}

// Stands in for the bot's API, DB, CiteMap and Memory classes.  The wiki has 12 pages, in lists of 5.
class CrashingPageWiki {
	public static $analyzed;
	// Page ID => how many times it ends the worker
	public static $badPages;
	// How many more times any page ends the worker
	public static $crashes;
	public static $pageScan;
	public static $saved;
	// Stop the worker once, right after it saved this list of pages
	public static $stopAfterList;

	public static function __callStatic( $name, $arguments ) {
		if ( $name === 'checkpointEndRun' ) throw new CrashingPageRunEnded();

		return [ 'botLogon' => true, 'checkpointCheckRun' => true, 'getCheckpoint' => self::$saved,
			'getTemplateNamespaceName' => 'Template', 'getTitlesLimit' => 2 ][$name] ?? null;
	}

	public static function setCheckpoint( $data ) {
		self::$saved = array_replace( self::$saved, $data );
		if ( isset( $data['c'] ) && --self::$stopAfterList === 0 ) throw new RuntimeException( 'Stopped' );

		return true;
	}

	public static function fetchConfiguration( &$isDefault = false ) {
		return [ 'page_scan' => self::$pageScan, 'deadlink_tags' => [ 'Dead link' ] ];
	}

	public static function getAllArticles( $limit, $resume ) {
		$first = $resume['from'] ?? 1;
		$pages = [];
		for ( $id = $first; $id <= min( 12, $first + 4 ); $id++ ) $pages[] = [ 'pageid' => $id, 'title' => "Page $id" ];

		return [ $pages, $id <= 12 ? [ 'from' => $id ] : [] ];
	}

	public static function getTaggedArticles( $titles, $limit, $resume ) {
		return self::getAllArticles( $limit, $resume );
	}

	public static function getBatchText( $ids, $type, &$unhandled, $handleLimits, &$revisionIDs ) {
		$revisionIDs = array_fill_keys( $ids, 1 );

		return array_fill_keys( $ids, 'text' );
	}
}
foreach ( [ 'API', 'CiteMap', 'DB', 'Memory' ] as $class ) class_alias( CrashingPageWiki::class, $class );

// Start the worker until it finishes its run.  Returns how many starts that took, or false if it's stuck.
function crashingPageRun() {
	$locales = [ 'en' => [ 'C' ] ];
	$namespace = 0;
	for ( $starts = 1; $starts <= 50; $starts++ ) {
		ob_start();
		try {
			require __DIR__ . '/../app/src/deadlink.php';
		} catch ( CrashingPageRunEnded $e ) {
			return $starts;
		} catch ( RuntimeException $e ) {
			continue;
		} finally {
			ob_end_clean();
		}
	}

	return false;
}

// Name => [ pages that end the worker, crashes on any page, list to stop after, expected starts, pages left out ]
$cases = [
	'No crashes' => [ [], 0, 0, 1, [] ],
	'A page that crashes once' => [ [ 4 => 1 ], 0, 0, 2, [] ],
	'A page that crashes 5 times' => [ [ 4 => 5 ], 0, 0, 6, [ 4 ] ],
	'A page that always crashes' => [ [ 4 => 99 ], 0, 0, 6, [ 4 ] ],
	'A last page that always crashes' => [ [ 12 => 99 ], 0, 0, 6, [ 12 ] ],
	'Three bad pages in a row' => [ [ 4 => 99, 5 => 99, 6 => 99 ], 0, 0, 16, [ 4, 5, 6 ] ],
	'Bad pages all over the place' => [ [ 1 => 99, 3 => 99, 5 => 99, 7 => 99 ], 0, 0, 21, [ 1, 3, 5, 7 ] ],
	'A problem that all pages share' => [ [], 30, 0, 31, [ 1, 2, 3 ] ],
	'Stopped after saving a new list' => [ [], 0, 2, 2, [] ]
];

$directory = sys_get_temp_dir() . '/iabot-crashing-page-' . getmypid();
mkdir( "$directory/Core", 0700, true );
file_put_contents( "$directory/Core/init.php", '<?php' );
$oldPath = set_include_path( $directory );
$oldLog = ini_set( 'error_log', "$directory/log" );
$oldLocale = setlocale( LC_ALL, 0 );
try {
	foreach ( $cases as $name => [ $badPages, $crashes, $stopAfterList, $starts, $leftOut ] ) {
		foreach ( [ 'all pages', 'tagged pages' ] as $scan => $kind ) {
			file_put_contents( "$directory/log", '' );
			CrashingPageWiki::$analyzed = [];
			CrashingPageWiki::$badPages = $badPages;
			CrashingPageWiki::$crashes = $crashes;
			CrashingPageWiki::$pageScan = $scan;
			CrashingPageWiki::$saved = [ 'c' => '', 'checkpoint' => '', 'stats' => '' ];
			CrashingPageWiki::$stopAfterList = $stopAfterList;
			$result = [ crashingPageRun(), CrashingPageWiki::$analyzed,
				substr_count( file_get_contents( "$directory/log" ), 'Skipping page' ) ];
			$expected = [ $starts, array_values( array_diff( range( 1, 12 ), $leftOut ) ), count( $leftOut ) ];
			if ( $result !== $expected ) {
				throw new RuntimeException( "$name, $kind: expected " . json_encode( $expected ) . ', got ' .
					json_encode( $result ) );
			}
		}
	}
} finally {
	setlocale( LC_ALL, $oldLocale );
	set_include_path( $oldPath );
	ini_set( 'error_log', $oldLog );
	unlink( "$directory/Core/init.php" );
	unlink( "$directory/log" );
	rmdir( "$directory/Core" );
	rmdir( $directory );
}

// A record that an older version saved counts as the first start.
if ( WorkerCheckpoint::startPage( [ 'title' => 'Page 7', 'id' => 7 ], 7 )['starts'] !== 2 ) {
	throw new RuntimeException( "The start before an update wasn't counted" );
}

echo "Crashing page regression tests passed.\n";
