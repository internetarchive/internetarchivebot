<?php
/*
	Copyright (c) 2015-2026, Maximilian Doerr, James Hare, Internet Archive
	This program is free software: you can redistribute it and/or modify
	it under the terms of the GNU Affero General Public License as published by
	the Free Software Foundation, either version 3 of the License, or
	(at your option) any later version.

	This program is distributed in the hope that it will be useful,
	but WITHOUT ANY WARRANTY; without even the implied warranty of
	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	GNU Affero General Public License for more details.

	You should have received a copy of the GNU Affero General Public License
	along with this program.  If not, see <https://www.gnu.org/licenses/agpl-3.0.html>.
*/

$namespace = 0;
if ( !empty( $argv[1] ) ) {
	$parts = explode( ':', $argv[1] );
	echo "Set to run on {$parts[0]}\n";
	define( 'WIKIPEDIA', $parts[0] );
	if ( !empty( $parts[1] ) ) {
		$namespace = intval( $parts[1] );
		echo "Namespace set to {$parts[1]}\n";
	}
}
if ( !empty( $argv[2] ) ) {
	echo "ID set to {$argv[2]}\n";
	define( 'UNIQUEID', $argv[2] );
	if ( UNIQUEID == "dead" ) $overrideConfig['page_scan'] = 1;
}

echo "----------STARTING UP SCRIPT----------\nStart Timestamp: " . date( 'r' ) . "\n\n";
echo "Initializing...\n";
require_once 'Core/init.php';

echo "Cleaning up temporary files...\n";
Memory::clean();

$locale = setlocale( LC_ALL, unserialize( BOTLOCALE ) );
if ( ( isset( $locales[BOTLANGUAGE] ) && !in_array( $locale, $locales[BOTLANGUAGE] ) ) ||
    !isset( $locales[BOTLANGUAGE] ) ) {
	// Uh-oh!! None of the locale definitions are supported on this system.
	echo "Missing locale for \"" . BOTLANGUAGE . "\"\n";
	if ( !method_exists( "IABotLocalization", "localize_" . BOTLANGUAGE ) ) {
		echo "No fallback function found, application will attempt to use \"en\"\n";
		$locale = setlocale( LC_ALL, $locales['en'] );
		if ( !in_array( $locale, $locales['en'] ) ) {
			echo "Missing locale for \"en\"\n";
			if ( !method_exists( "IABotLocalization", "localize_en" ) ) {
				echo "No fallback function found, application will use system default\n";
			} else {
				echo "Internal locale profile available in application.  Using that instead\n";
			}
		}
	} else {
		echo "Internal locale profile available in application.  Using that instead\n";
	}
	if ( isset( $locales[BOTLANGUAGE] ) ) unset( $locales[BOTLANGUAGE] );
}
if ( !API::botLogon() ) exit( 1 );

DB::checkDB();

if ( DB::checkpointCheckRun() === false ) die( "Can't get permission to run.\n" );
if ( is_int( DB::checkpointCheckRun() ) ) {
	echo "Not allowed to run for another " . DB::checkpointCheckRun() . " seconds.  Sleeping...\n";
	sleep( DB::checkpointCheckRun() );
}

$runpagecount = 0;
$lastpage = false;
if ( !empty( DB::getCheckpoint()['checkpoint'] ) ) {
	$lastpage = WorkerCheckpoint::lastPage( DB::getCheckpoint()['checkpoint'] );
}
if ( !empty( DB::getCheckpoint()['c'] ) ) {
	$tmp = WorkerCheckpoint::batch( DB::getCheckpoint()['c'] );
	if ( $tmp === false ) {
		error_log( 'Invalid saved page batch. Restarting the scan.' );
	}
	if ( empty( $tmp ) || ( empty( $tmp['return'] ) && empty( $tmp['pages'] ) ) ) {
		$return = [];
		$pages = false;
	} else {
		$return = $tmp['return'];
		$pages = $tmp['pages'];
	}
	$tmp = null;
	unset( $tmp );
} else {
	$pages = false;
	$return = [];
}
if ( $lastpage === false || empty( $lastpage ) || is_null( $lastpage ) ) $lastpage = false;

while ( true ) {
	if ( DB::checkpointCheckRun() === false ) die( "Can't get permission to run.\n" );
	if ( is_int( DB::checkpointCheckRun() ) ) {
		echo "Not allowed to run for another " . DB::checkpointCheckRun() . " seconds.  Sleeping...\n";
		sleep( DB::checkpointCheckRun() );
		continue;
	}
	echo "----------RUN TIMESTAMP: " . date( 'r' ) . "----------\n\n";
	$runstart = time();
	$tmp = false;
	if ( !empty( DB::getCheckpoint()['stats'] ) ) {
		$tmp = WorkerCheckpoint::stats( DB::getCheckpoint()['stats'] );
		if ( $tmp === false ) {
			error_log( 'Invalid saved statistics. Resetting run counters.' );
		}
	}
	if ( $tmp === false ) {
		$pagesAnalyzed = 0;
		$linksAnalyzed = 0;
		$linksFixed = 0;
		$linksTagged = 0;
		$pagesModified = 0;
		$linksArchived = 0;
		$waybackadded = 0;
		$otheradded = 0;
	} else {
		$pagesAnalyzed = $tmp['pagesAnalyzed'];
		$linksAnalyzed = $tmp['linksAnalyzed'];
		$linksFixed = $tmp['linksFixed'];
		$linksTagged = $tmp['linksTagged'];
		$pagesModified = $tmp['pagesModified'];
		$linksArchived = $tmp['linksArchived'];
		$runstart = $tmp['runstart'];
		$waybackadded = $tmp['waybacksAdded'];
		$otheradded = $tmp['othersAdded'];
		$tmp = null;
		unset( $tmp );
	}
	$iteration = 0;
	// Get started with the run
	do {
		echo "Loading updated configuration...\n";
		$config = API::fetchConfiguration( $junk, true, true );
		CiteMap::updateMaps();

		if ( isset( $overrideConfig ) && is_array( $overrideConfig ) ) {
			foreach ( $overrideConfig as $variable => $value ) {
				if ( isset( $config[$variable] ) ) $config[$variable] = $value;
			}
		}

		API::escapeTags( $config );

		if ( empty( $titles ) ) $titles =
			explode( '|', str_replace( "[\\s\\n_]+", " ", implode( "|", $config['deadlink_tags'] ) ) );
		foreach ( $titles as $t => $title ) {
			if ( empty( $title ) ) {
				unset( $titles[$t] );
				continue;
			}
			$titles[$t] = API::getTemplateNamespaceName() . ":" . $title;
		}

		$iteration++;
		if ( $iteration !== 1 ) {
			$lastpage = false;
			$pages = false;
		}
		// fetch the pages we want to analyze and edit.  This fetching process is done in batches to preserve memory.
		if ( DEBUG === true && $debugStyle == "test" ) {     // This fetches a specific page for debugging purposes
			echo "Fetching test pages...\n";
			$pages = [ $debugPage ];
		} elseif ( $config['page_scan'] ==
		          0
		) {                       // This fetches all the articles, or a batch of them.
			echo "Fetching";
			if ( DEBUG === true && is_int( $debugStyle ) && LIMITEDRUN === false ) echo " " . $debugStyle;
			echo " article pages...\n";

			if ( DEBUG === true && is_int( $debugStyle ) && LIMITEDRUN === false ) {
				$pages = API::getAllArticles( $debugStyle, $return, $namespace );
				if ( $pages === false ) {
					error_log( 'Page listing failed or stopped advancing. Preserving the last checkpoint.' );
					return;
				}
				$return = $pages[1];
				$pages = $pages[0];
			} elseif ( $iteration !== 1 || $pages === false ) {
				$pages = API::getAllArticles( 5000, $return, $namespace );
				if ( $pages === false ) {
					error_log( 'Page listing failed or stopped advancing. Preserving the last checkpoint.' );
					return;
				}
				$return = $pages[1];
				$pages = $pages[0];
				DB::setCheckpoint( [ 'c' => serialize( [ 'pages' => $pages, 'return' => $return ] ) ] );
			} else {
				// If the last page isn't in the list, none of the list has been worked on yet.
				$tcount = array_search( $lastpage['id'] ?? null, array_column( $pages, 'pageid' ), true );
				if ( $tcount !== false ) $pages = array_slice( $pages, $tcount );
			}
			echo "Round $iteration: Fetched " . count( $pages ) . " articles!!\n\n";
		} elseif ( $config['page_scan'] ==
		          1
		) {                       // This fetches only articles with a deadlink tag in it, or a batch of them
			echo "Fetching";
			if ( DEBUG === true && is_int( $debugStyle ) && LIMITEDRUN === false ) echo " " . $debugStyle;
			echo " articles with links marked as dead...\n";
			if ( DEBUG === true && is_int( $debugStyle ) && LIMITEDRUN === false ) {
				$pages = API::getTaggedArticles( $titles, $debugStyle, $return
				);
				if ( $pages === false ) {
					error_log( 'Page listing failed or stopped advancing. Preserving the last checkpoint.' );
					return;
				}
				$return = $pages[1];
				$pages = $pages[0];
			} elseif ( $iteration !== 1 || $pages === false ) {
				$pages = API::getTaggedArticles( $titles, 5000, $return
				);
				if ( $pages === false ) {
					error_log( 'Page listing failed or stopped advancing. Preserving the last checkpoint.' );
					return;
				}
				$return = $pages[1];
				$pages = $pages[0];
				DB::setCheckpoint( [ 'c' => serialize( [ 'pages' => $pages, 'return' => $return ] ) ] );
			} else {
				// If the last page isn't in the list, none of the list has been worked on yet.
				$tcount = array_search( $lastpage['id'] ?? null, array_column( $pages, 'pageid' ), true );
				if ( $tcount !== false ) $pages = array_slice( $pages, $tcount );
			}
			echo "Round $iteration: Fetched " . count( $pages ) . " articles!!\n\n";
		}

		// Create page retrieval batches
		$batches = [];
		foreach ( $pages as $tid => $tpage ) {
			$batches[] = $tpage['pageid'];
		}

		$batches = array_chunk( $batches, API::getTitlesLimit() );

		$contentBatch = [];
		$nextIndex = 0;

		// Begin page analysis
		foreach ( $pages as $tid => $tpage ) {
			if ( empty( $contentBatch ) ) {
				$fetchTime = time();
				$unhandledObjects = [];
				$contentBatch = API::getBatchText( $batches[$nextIndex], 'pageid', $unhandledObjects, true,
					$contentRevisionIDs );
				$nextIndex++;
			}
			// The wiki didn't give us the page's text.  That's not the page's fault, so start over without counting it.
			if ( !isset( $contentBatch[$tpage['pageid']] ) ) {
				error_log( "Couldn't get the text of page {$tpage['pageid']}.  Restarting." );
				exit( 1 );
			}
			// A page that keeps ending the worker must not hold up all the pages after it.
			if ( DEBUG === false || LIMITEDRUN === true ) {
				$start = WorkerCheckpoint::startPage(
					WorkerCheckpoint::lastPage( DB::getCheckpoint()['checkpoint'] ), $tpage['pageid'] );
				DB::setCheckpoint( [ 'checkpoint' => serialize( [ 'title' => $tpage['title'] ] + $start ) ] );
				if ( $start['skip'] ) {
					error_log( "Skipping page {$tpage['pageid']}.  It ended the worker 5 times in a row." );
					unset( $contentBatch[$tpage['pageid']] );
					continue;
				}
			}
			$pagesAnalyzed++;
			$runpagecount++;
			API::enableProfiling();
			$tmp = APIICLASS;
			$commObject =
				new $tmp( $tpage['title'], $tpage['pageid'], $config,
				          [ 'wikitext' => $contentBatch[$tpage['pageid']], 'time' => $fetchTime,
				            'revid' => $contentRevisionIDs[$tpage['pageid']] ?? false ]
				);
			$tmp = PARSERCLASS;
			$parser = new $tmp( $commObject );
			unset( $contentBatch[$tpage['pageid']] );
			$stats = $parser->analyzePage();
			$commObject->closeResources();
			$parser = $commObject = null;
			API::disableProfiling( $tpage['pageid'], $tpage['title'] );
			if ( $stats['pagemodified'] === true ) $pagesModified++;
			$linksAnalyzed += $stats['linksanalyzed'];
			$linksArchived += $stats['linksarchived'];
			$linksFixed += $stats['linksrescued'];
			$linksTagged += $stats['linkstagged'];
			$waybackadded += $stats['waybacksadded'];
			$otheradded += $stats['othersadded'];

			if ( DEBUG === false || LIMITEDRUN === true ) DB::setCheckpoint( [
				                                                                'stats' => serialize( [
					                                                                                      'linksAnalyzed' => $linksAnalyzed,
					                                                                                      'linksArchived' => $linksArchived,
					                                                                                      'linksFixed'    => $linksFixed,
					                                                                                      'linksTagged'   => $linksTagged,
					                                                                                      'pagesModified' => $pagesModified,
					                                                                                      'pagesAnalyzed' => $pagesAnalyzed,
					                                                                                      'runstart'      => $runstart,
					                                                                                      'waybacksAdded' => $waybackadded,
					                                                                                      'othersAdded'   => $otheradded
				                                                                                      ]
				                                                                )
			                                                                ] );
			if ( LIMITEDRUN === true && is_int( $debugStyle ) && $debugStyle === $runpagecount ) break;
		}

		unset( $pages );

	} while ( !empty( $return ) && DEBUG === false && LIMITEDRUN === false );
	$pages = false;
	$runend = time();
	echo "Printing log report, and starting new run...\n\n";
	if ( DEBUG === false && LIMITEDRUN === false ) DB::generateLogReport();
	DB::checkpointEndRun();

	// return instead of exiting so that acceptance tests will finish
	if ( DEBUG === true || LIMITEDRUN === true ) return;
}
