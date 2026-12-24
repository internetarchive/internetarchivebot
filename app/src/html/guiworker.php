<?php
// This worker runs with the bot's own keys.  It must never run from a web request.
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit( 1 );
}
set_include_path( get_include_path() . PATH_SEPARATOR . dirname( __FILE__ ) . DIRECTORY_SEPARATOR );
date_default_timezone_set( "UTC" );
ini_set( 'memory_limit', '256M' );
$_ = PHP_BINARY;

if ( isset( $argv[2] ) ) {
	$workerName = $argv[2];
	define( 'UNIQUEID', $workerName );
} else {
	// $workerName = "worker1";
	die( "Error.  This is a CLI script.\n" );
}

if ( isset( $argv[3] ) ) {
	define( 'WIKIPEDIA', $argv[3] );
}

define( 'USEWEBINTERFACE', 0 );

require_once 'loader.php';
require_once __DIR__ . '/../Core/WorkerFailureTracker.php';

if ( function_exists( 'pcntl_exec' ) ) register_shutdown_function( function () {
	global $_, $argv; // note we need to reference globals inside a function
	// restart myself
	pcntl_exec( $_, $argv );
}
); else {
	echo "ERROR: pcntl_exec is not accessible.  The worker will die instead of restart.\n\n";
}

Memory::clean();

use Wikimedia\DeadlinkChecker\CheckIfDead;

$checkIfDead = new CheckIfDead();

$oauthObject = new OAuth();
$dbObject = new DB2();
echo "Begin run " . ( isset( $argv[1] ) ? ++$argv[1] : $argv[1] = 1 ) . "\n\n";

if ( !API::botLogon() ) exit( 1 );

DB::checkDB();

$meSQL =
	"SELECT `user_id` FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user WHERE `user_name` = '" . USERNAME . "' AND `wiki` = '" . WIKIPEDIA . "';";
$res = $dbObject->queryDB( $meSQL );
if ( $res ) {
	$userData = $res->fetch_assoc();
	$res->free();
	$me = new User( $dbObject, $oauthObject, $userData['user_id'], WIKIPEDIA );
} else {
	echo "ERROR: I don't exist on the interface for " . WIKIPEDIA . ".  Restarting after 1 minute.\n\n";
	sleep( 60 );
	exit( 3 );
}

$ch = curl_init();
// curl_setopt( $ch, CURLOPT_COOKIEFILE, COOKIE );
// curl_setopt( $ch, CURLOPT_COOKIEJAR, COOKIE );
curl_setopt( $ch, CURLOPT_USERAGENT, USERAGENT );
curl_setopt( $ch, CURLOPT_MAXCONNECTS, 100 );
curl_setopt( $ch, CURLOPT_MAXREDIRS, 10 );
curl_setopt( $ch, CURLOPT_ENCODING, 'gzip' );
curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
curl_setopt( $ch, CURLOPT_TIMEOUT, 100 );
curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 10 );
curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 0 );
curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 2 );
curl_setopt( $ch, CURLOPT_SAFE_UPLOAD, true );
curl_setopt( $ch, CURLOPT_DNS_USE_GLOBAL_CACHE, true );
curl_setopt( $ch, CURLOPT_DNS_CACHE_TIMEOUT, 60 );

while ( true ) {
	// Look for an existing task that's assigned to the worker.
	$sql =
		"SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue WHERE `queue_status` != 3 AND `queue_status` != 2 AND `assigned_worker` = '" .
		$dbObject->sanitize( $workerName ) . "';";
	$res = $dbObject->queryDB( $sql );
	if ( $res->num_rows() < 1 ) {
		// Use an Update statement to grab a task.  This lets us avoid race conditions and lock timeouts.
		$sql =
			"UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue SET `queue_id` = @id := `queue_id`, `wiki` = @wiki := `wiki`, `queue_user` = @user := `queue_user`, `status_timestamp` = CURRENT_TIMESTAMP, `queue_status` = @status := 1, `assigned_worker` = '" .
			$dbObject->sanitize( $workerName ) .
			"', `worker_finished` = @progress := `worker_finished`, `worker_target` = @total := `worker_target`, `run_stats` = @stats := `run_stats` WHERE `queue_status` = 0 AND `assigned_worker` IS NULL LIMIT 1;";
		if ( $dbObject->queryDB( $sql ) ) {
			if ( $dbObject->getAffectedRows() > 0 ) {
				$sql =
					"SELECT @id as queue_id, @wiki as wiki, @user as queue_user, @status as queue_status, @progress as worker_finished, @total as worker_target, @stats as run_stats;";
				$res2 = $dbObject->queryDB( $sql );
				if ( $jobData = $res2->fetch_assoc() ) {
					if ( WIKIPEDIA != $jobData['wiki'] ) {
						echo "Restarting worker... Worker is switching over to " . $jobData['wiki'] . "\n\n";
						$argv[2] = $workerName;
						$argv[3] = $jobData['wiki'];
						exit( -100 );
					}
				} else {
					echo "Unable to fetch reserved job.  Restarting...\n\n";
					exit( 1 );
				}
			} else {
				echo "No jobs to work on at the moment.  Sleeping for 1 minute.\n\n";
				sleep( 60 );
				continue;
			}
		} else {
			echo "No jobs to work on at the moment.  Sleeping for 1 minute.\n\n";
			sleep( 60 );
			continue;
		}
	} else {
		$jobData = $res->fetch_assoc();
		if ( WIKIPEDIA != $jobData['wiki'] ) {
			echo "Restarting worker... Worker is switching over to " . $jobData['wiki'] . "\n\n";
			$argv[2] = $workerName;
			$argv[3] = $jobData['wiki'];
			exit( -100 );
		}
		if ( $jobData['queue_status'] == 0 ) {
			$updateSQL =
				"UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue SET `queue_status` = 1 WHERE `queue_status` != 3 AND `queue_status` != 2 AND `assigned_worker` = '" .
				$dbObject->sanitize( $workerName ) . "';";
			$dbObject->queryDB( $updateSQL );
			$jobData['queue_status'] = 1;
		}
		$res->free();
	}

	$config = API::fetchConfiguration();

	if ( isset( $overrideConfig ) && is_array( $overrideConfig ) ) {
		foreach ( $overrideConfig as $variable => $value ) {
			if ( isset( $config[$variable] ) ) $config[$variable] = $value;
		}
	}

	API::escapeTags( $config );

	$jobID = $jobData['queue_id'];
	$userSQL =
		"SELECT `user_id` FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user WHERE `user_link_id` = " . $jobData['queue_user'] .
		" AND `wiki` = '" .
		$dbObject->sanitize( WIKIPEDIA ) . "';";
	if ( $userRes = $dbObject->queryDB( $userSQL ) ) {
		$userData = $userRes->fetch_assoc();
		$userRes->free();
		$userObject = new User( $dbObject, $oauthObject, $userData['user_id'], WIKIPEDIA );
		if ( !defined( 'REQUESTEDBY' ) ) define( 'REQUESTEDBY', $userObject->getUsername() );
		elseif ( REQUESTEDBY != $userObject->getUsername() ) {
			echo "Need to reassign worker to different user.  Restarting...\n\n";
			exit( -400 );
		}
	} else {
		echo "User data error detected.  Possible DB fault.  Restarting...\n\n";
		exit( 2 );
	}
	$runStats = unserialize( $jobData['run_stats'], [ 'allowed_classes' => false ] );
	$progressCount = $jobData['worker_finished'];
	$progressFinal = $jobData['worker_target'];
	$runStatus = $jobData['queue_status'];
	if ( !isset( $runStats['runstart'] ) ) $runStats['runstart'] = time();

	if ( !is_array( $runStats ) ) {
		echo "Run stats is corrupted.  Killing job and moving on...\n\n";
		$updateSQL = "UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue SET `queue_status` = 3 WHERE `queue_id` = $jobID;";
		if ( $userObject->hasEmail() && $userObject->getEmailBQKilled() ) {
			$mailObject = new HTMLLoader( "emailmain", $userObject->getLanguage() );
			$mailbodysubject = new HTMLLoader( "{{{bqmailjobkillmsg}}}", $userObject->getLanguage() );
			$mailbodysubject->assignAfterElement( "logobject", $jobID );
			$mailbodysubject->assignAfterElement( "joburl", ROOTURL . "index.php?page=viewjob&id={$jobID}"
			);
			$mailbodysubject->finalize();
			$mailObject->assignAfterElement( "rooturl", ROOTURL );
			$mailObject->assignAfterElement( "joburl", ROOTURL . "index.php?page=viewjob&id={$jobID}" );
			$mailObject->assignElement( "body", $mailbodysubject->getLoadedTemplate() );
			$mailObject->finalize();
			mailHTML( $userObject->getEmail(), preg_replace( '/\<.*?\>/i', "", $mailbodysubject->getLoadedTemplate() ),
			          $mailObject->getLoadedTemplate()
			);
		}
		if ( $dbObject->queryDB( $updateSQL ) ) {
			$dbObject->insertLogEntry( WIKIPEDIA, WIKIPEDIA, "bqchangestatus", "kill", $jobID, "",
			                           $me->getUserLinkID(), $runStatus, 3, "{{{botdatacorrupted}}}"
			);
			$me->setLastAction( time() );
		}
		continue;
	}

	$pagesSQL = "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueuepages WHERE `queue_id` = $jobID AND `status` = 'wait' ORDER BY `entry_id`;";
	if ( !$pagesRes = $dbObject->queryDB( $pagesSQL ) ) {
		echo "Unable to access page list.\n";
		exit( 100 );
	}

	$progressCount = $jobData['worker_target'] - $pagesRes->num_rows();
	$failures = new WorkerFailureTracker();
	$previousFailures = $runStats['tailFailures'] ?? [];
	unset( $runStats['tailFailures'] );
	$tailFailures = [];
	while ( $page = $pagesRes->fetch_assoc() ) {
		$runStatus = $jobData['queue_status'];
		switch ( $runStatus ) {
			case 0:
			case 1:
				$runStatus = 1;
				break;
			case 4:
				echo "Job suspended.  Sleeping for 1 minute...\n\n";
				sleep( 60 );
				break;
			case 3:
				echo "Job killed, moving on to another job...\n\n";
				break;
		}
		if ( $runStatus >= 3 ) break;

		if ( $page['status'] != "wait" ) continue;
		$get = [
			'action' => 'query',
			'titles' => $page['page_title'],
			'format' => 'json'
		];
		$get = http_build_query( $get );

		curl_setopt( $ch, CURLOPT_URL, API . "?$get" );
		curl_setopt( $ch, CURLOPT_HTTPHEADER,
		             [ $header = API::generateOAuthHeader( 'GET', API . "?$get" ) ]
		);
		curl_setopt( $ch, CURLOPT_HTTPGET, 1 );
		curl_setopt( $ch, CURLOPT_POST, 0 );
		$raw = $data = curl_exec( $ch );
		$data = json_decode( $data, true );
		$pageID = null;

		if ( isset( $data['query']['pages'] ) ) {
			foreach ( $data['query']['pages'] as $tpage ) {
				if ( isset( $tpage['missing'] ) || isset( $tpage['invalid'] ) || $tpage['ns'] < 0 ) {
					$progressCount++;
					$page['status'] = "skipped";
					$updateSQL =
						"UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueuepages SET `status` = '{$page['status']}', `status_timestamp` = CURRENT_TIMESTAMP WHERE `entry_id` = {$page['entry_id']}";
					if ( !$dbObject->queryDB( $updateSQL ) ) {
						sleep( 60 );
						exit( 4 );
					}
					break;
				} elseif ( isset( $tpage['pageid'] ) && is_int( $tpage['pageid'] ) && $tpage['pageid'] > 0 ) {
					$pageID = $tpage['pageid'];
					break;
				} else {
					echo "API error encountered during page validation.  Waiting 1 minute and restarting.\n\n";
					echo "Curl Error: " . curl_errno( $ch ) . ": " . curl_error( $ch ) . "\n\n";
					file_put_contents( "curlerrors",
						"Curl Error: " . curl_errno( $ch ) .
						": " . curl_error( $ch ) . "\nHeaders: $header\nURL: " . API .
						"\nGET: $get\nTimestamp: " . date( 'r' ) . "\nHost: " . php_uname( 'n' ) .
						"\n\n", FILE_APPEND
					);
					sleep( 60 );
					exit( 4 );
				}
			}
		} elseif ( empty( $page['page_title'] ) ) {
			$progressCount++;
			$page['status'] = "skipped";
			$updateSQL =
				"UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueuepages SET `status` = '{$page['status']}', `status_timestamp` = CURRENT_TIMESTAMP WHERE `entry_id` = {$page['entry_id']}";
			if ( !$dbObject->queryDB( $updateSQL ) ) {
				sleep( 60 );
				exit( 4 );
			}
			break;
		} elseif ( isset( $data['query']['normalized'] ) && empty( $data['query']['normalized']['to'] ) ) {
			$progressCount++;
			$page['status'] = "skipped";
			$updateSQL =
				"UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueuepages SET `status` = '{$page['status']}', `status_timestamp` = CURRENT_TIMESTAMP WHERE `entry_id` = {$page['entry_id']}";
			if ( !$dbObject->queryDB( $updateSQL ) ) {
				sleep( 60 );
				exit( 4 );
			}
			break;
		} else {
			echo "API error encountered during page validation.  Waiting 1 minute and restarting.\n";
			echo "Curl Error: " . curl_errno( $ch ) . ": " . curl_error( $ch ) . "\n\n";
			file_put_contents( "curlerrors",
			                   "Curl Error: " . curl_errno( $ch ) .
			                   ": " . curl_error( $ch ) . "\nHeaders: $header\nURL: " . API .
			                   "\nGET: $get\nTimestamp: " . date( 'r' ) . "\nHost: " . php_uname( 'n' ) . "\n\n",
			                   FILE_APPEND
			);
			sleep( 60 );
			exit( 4 );
		}

		if ( $page['status'] != "wait" ) continue;
		if ( $pageID === null ) {
			echo "API response did not contain a valid page ID.  Waiting 1 minute and restarting.\n\n";
			file_put_contents( "curlerrors",
			                   "Invalid page ID response.\nURL: " . API .
			                   "\nGET: $get\nTimestamp: " . date( 'r' ) . "\nHost: " . php_uname( 'n' ) . "\n\n",
			                   FILE_APPEND
			);
			sleep( 60 );
			exit( 4 );
		}

		$stats = API::analyzeWorkerPage( $tpage['title'], $pageID, $config, false, $failure );
		$entryID = (int)$page['entry_id'];
		if ( $stats === null ) {
			$retry = $previousFailures[$entryID] ?? null;
			if ( WorkerFailureTracker::repeatedFailure( $retry, $pageID, $failure ) ) {
				$stats = false;
			} elseif ( $retry !== null ) {
				$tailFailures[$entryID] = $retry;
			}
		}
		if ( $stats === null ) {
			$stop = $failures->recordFailure( $page );
			error_log( 'Consecutive GUI page failures: ' . count( $failures->pending() ) );
			if ( $stop ) {
				error_log( "Possible shared outage in job $jobID; leaving failed entries waiting" );
				sleep( 60 );
				exit( 4 );
			}
			continue;
		}

		// A normal result confirms progress is possible; only now finalize deferred entries.
		$resolved = $failures->resolve();
		$tailFailures = [];
		$progressCount += count( $resolved ) + 1;
		$page['status'] = $stats === false ? 'skipped' : 'complete';
		if ( $stats === false ) {
			$stats = [ 'revid' => 0 ];
		} else {
			if ( $stats['pagemodified'] === true ) $runStats['pagesModified']++;
			$runStats['pagesanalyzed']++;
			$runStats['linksanalyzed'] += $stats['linksanalyzed'];
			$runStats['linksarchived'] += $stats['linksarchived'];
			$runStats['linksrescued'] += $stats['linksrescued'];
			$runStats['linkstagged'] += $stats['linkstagged'];
			$runStats['waybacksadded'] += $stats['waybacksadded'];
			$runStats['othersadded'] += $stats['othersadded'];
		}

		// Commit page statuses and aggregate job progress together. Separate writes
		// could leave completed statistics for entries that are still waiting.
		$resolvedIDs = array_map( function ( $entry ) { return (int)$entry['entry_id']; }, $resolved );
		$resolvedIDs[] = $entryID;
		$schema = DB::quoteIdentifier( SECONDARYDB );
		$updateSQL =
			"UPDATE $schema.externallinks_botqueue AS q JOIN $schema.externallinks_botqueuepages AS p ON p.queue_id = q.queue_id" .
			" SET q.status_timestamp = CURRENT_TIMESTAMP, q.assigned_worker = '" . $dbObject->sanitize( $workerName ) .
			"', q.worker_finished = $progressCount, q.run_stats = '" . $dbObject->sanitize( serialize( $runStats ) ) .
			"', p.status = CASE WHEN p.entry_id = $entryID THEN '{$page['status']}' ELSE 'skipped' END" .
			", p.rev_id = CASE WHEN p.entry_id = $entryID THEN " . (int)$stats['revid'] . " ELSE 0 END" .
			", p.status_timestamp = CURRENT_TIMESTAMP WHERE q.queue_id = $jobID AND p.status = 'wait' AND p.entry_id IN (" .
			implode( ',', $resolvedIDs ) . ");";
		if ( !$dbObject->queryDB( $updateSQL ) ) {
			error_log( "Unable to save page progress for job $jobID; restarting" );
			sleep( 60 );
			exit( 4 );
		}
		$sql = "SELECT queue_status FROM $schema.externallinks_botqueue WHERE queue_id = $jobID;";
		if ( !( $jobRes = $dbObject->queryDB( $sql ) ) || !( $jobData = $jobRes->fetch_assoc() ) ) {
			error_log( "Unable to refresh job $jobID; restarting" );
			sleep( 60 );
			exit( 4 );
		}
		$jobRes->free();
		$runStatus = $jobData['queue_status'];
	}

	switch ( $runStatus ) {
		case 3:
		case 4:
			continue 2;
	}

	// Do not report completion while the last failures have not been resolved.
	if ( $failures->pending() ) {
		if ( $tailFailures || $previousFailures ) {
			$runStats['tailFailures'] = $tailFailures;
			$sql = "UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue SET run_stats = '" .
				$dbObject->sanitize( serialize( $runStats ) ) . "' WHERE queue_id = $jobID AND queue_status = 1" .
				" AND assigned_worker = '" . $dbObject->sanitize( $workerName ) . "'";
			if ( !$dbObject->queryDB( $sql ) ) error_log( "Unable to save retries for job $jobID" );
		}
		error_log( "Job $jobID ended with unresolved failures; leaving entries waiting" );
		sleep( 60 );
		exit( 4 );
	}

	if ( $progressCount == $progressFinal ) {
		echo "Finished job $jobID\n\n";
		$updateSQL =
			"UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue SET `queue_status` = 2, `status_timestamp` = CURRENT_TIMESTAMP, `run_stats` = '" .
			$dbObject->sanitize( serialize( $runStats ) ) .
			"', `worker_finished` = $progressCount WHERE `queue_id` = $jobID;";
		if ( $userObject->hasEmail() && $userObject->getEmailBQComplete() ) {
			$mailObject = new HTMLLoader( "emailmain", $userObject->getLanguage() );
			$mailbodysubject = new HTMLLoader( "{{{bqmailjobcompletemsg}}}", $userObject->getLanguage() );
			$mailbodysubject->assignAfterElement( "logobject", $jobID );
			$mailbodysubject->assignAfterElement( "joburl", ROOTURL . "index.php?page=viewjob&id={$jobID}"
			);
			$mailbodysubject->finalize();
			$mailObject->assignAfterElement( "rooturl", ROOTURL );
			$mailObject->assignAfterElement( "joburl", ROOTURL . "index.php?page=viewjob&id={$jobID}" );
			$mailObject->assignElement( "body", $mailbodysubject->getLoadedTemplate() );
			$mailObject->finalize();
			mailHTML( $userObject->getEmail(), preg_replace( '/\<.*?\>/i', "", $mailbodysubject->getLoadedTemplate() ),
			          $mailObject->getLoadedTemplate()
			);
		}
		if ( $dbObject->queryDB( $updateSQL ) ) {
			$dbObject->insertLogEntry( WIKIPEDIA, WIKIPEDIA, "bqchangestatus", "finish", $jobID, "",
			                           $me->getUserLinkID(), $runStatus, 2, ""
			);
			$me->setLastAction( time() );
		} else {
			echo "DB Error: " . $dbObject->getError() . ": " . $dbObject->getError( true ) . "\n";
		}
		$linksAnalyzed = $runStats['linksanalyzed'];
		$linksArchived = $runStats['linksarchived'];
		$linksFixed = $runStats['linksrescued'];
		$linksTagged = $runStats['linkstagged'];
		$runstart = $runStats['runstart'];
		$runend = time();
		$pagesAnalyzed = $runStats['pagesanalyzed'];
		$pagesModified = $runStats['pagesModified'];
		$waybackadded = $runStats['waybacksadded'];
		$otheradded = $runStats['othersadded'];
		DB::generateLogReport();
	}
}
