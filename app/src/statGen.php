<?php

use Wikimedia\DeadlinkChecker\CheckIfDead;

define( 'IAVERBOSE', false );

echo "----------STARTING UP SCRIPT----------\nStart Timestamp: " . date( 'r' ) . "\n\n";

if ( !function_exists( 'pcntl_fork' ) ) die( "PCNTL extension missing.\n" );

$options = getopt( '', [ 'sample-rate:', 'sample-dir:' ] );
$sampleRate = filter_var( $options['sample-rate'] ?? 0, FILTER_VALIDATE_FLOAT,
                          [ 'options' => [ 'min_range' => 0, 'max_range' => 1 ] ]
);
$sampleDir = $options['sample-dir'] ?? 'revision_samples';
if ( $sampleRate === false || !is_string( $sampleDir ) ) {
	die( "Usage: php statGen.php [--sample-rate=<0-1>] [--sample-dir=<path>]\n" );
}
$sampleDir = rtrim( $sampleDir, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
if ( $sampleRate > 0 ) {
	if ( !function_exists( 'gzopen' ) ) die( "Zlib extension missing.\n" );
	if ( ( !is_dir( $sampleDir ) && !@mkdir( $sampleDir, 0755, true ) ) || !is_writable( $sampleDir ) ) {
		die( "Unable to write revision samples to $sampleDir\n" );
	}
	echo "Sampling " . ( $sampleRate * 100 ) . "% of revisions into $sampleDir\n";
}

echo "Initializing...\n";
define( 'USEWEBINTERFACE', 0 );
// Establish root path
@define( 'IABOTROOT', dirname( __FILE__, 1 ) . DIRECTORY_SEPARATOR );
date_default_timezone_set( "UTC" );
ini_set( 'memory_limit', '256M' );
require_once IABOTROOT . 'deadlink.config.inc.php';

if ( file_exists( IABOTROOT . 'deadlink.config.local.inc.php' ) ) {
	require_once IABOTROOT . 'deadlink.config.local.inc.php';
}
if ( !defined( 'TESTMODE' ) ) define( 'TESTMODE', false );
// The code checks what the database functions return.  PHP would throw exceptions instead since version 8.1.
mysqli_report( MYSQLI_REPORT_OFF );
require_once 'Core/DB.php';
@define( 'HOST', $host );
@define( 'PORT', $port );
@define( 'USER', $user );
@define( 'PASS', $pass );
@define( 'DB', $db );
@define( 'SECONDARYDB', $secondaryDB );
@define( 'IABOTDBSSL', $ssl );

require_once IABOTROOT . '../../vendor/autoload.php';
require_once IABOTROOT . 'Core/PublicCheckIfDead.php';

DB::createConfigurationTable();

$accessibleWikis = DB::getConfiguration( "global", "systemglobals-allwikis" );

ksort( $accessibleWikis );

$maxWikis = 3;

$wikiChildren = [];

$stats = [];

$childMax = 150;
$articleTimeout = 600;
$wikiTimeout = 1200;
$children = [];
$fileNames = [];

$externalIP = file_get_contents( "http://ipecho.net/plain" );
$hostName = gethostname();

$reattempts = 20;

pcntl_async_signals( true );

$checkIfDead = new PublicCheckIfDead( 30, 60, false, true, true );

foreach ( $accessibleWikis as $wikipedia => $data ) {
	if ( in_array( $wikipedia, [ 'mediawikiwiki' ] ) ) continue;

	while ( count( $wikiChildren ) >= $maxWikis ) {
		echo "A max of $maxWikis have been spawned.  Waiting...  (" . implode( ', ', array_flip( $wikiChildren ) ) .
		     ")\n";
		while ( true ) {
			$cid = pcntl_wait( $status );
			$normalExit = pcntl_wifexited( $status );
			$exitCode = pcntl_wexitstatus( $status );
			$sigTerm = pcntl_wifsignaled( $status );
			$termSig = pcntl_wtermsig( $status );

			if ( $normalExit && !$sigTerm && $exitCode === 0 ) {
				wikiFinished();
				echo "A wiki ($cid) exited normally, " . count( $wikiChildren ) . " resuming...  (" .
				     implode( ', ', array_flip( $wikiChildren ) ) . ")\n";
				if ( $cid !== -1 ) break;
			} else {
				wikiFinished();
				echo "ERROR: A wiki ($cid) exited abnormally.  Exit code: $exitCode; Termination signal: $termSig\n";
				if ( $cid !== -1 ) break;
			}
		}
	}

	wikirefork:
	$pid = pcntl_fork();

	if ( $pid == -1 || $pid == 0 ) {
		if ( $pid == -1 ) {
			echo "Error: Can't fork process.  Waiting...\n";
			$cid = pcntl_wait( $status );
			$normalExit = pcntl_wifexited( $status );
			$exitCode = pcntl_wexitstatus( $status );
			$sigTerm = pcntl_wifsignaled( $status );
			$termSig = pcntl_wtermsig( $status );

			if ( $normalExit && !$sigTerm && $exitCode === 0 ) {
				wikiFinished();
				echo "A wiki ($cid) exited normally, " . count( $wikiChildren ) . " resuming...  (" .
				     implode( ', ', array_flip( $wikiChildren ) ) . ")\n";
			} else {
				wikiFinished();
				echo "ERROR: A wiki ($cid) exited abnormally.  Exit code: $exitCode; Termination signal: $termSig\n";
			}
			goto wikirefork;
		}
		pcntl_alarm( $articleTimeout );

		pcntl_signal( SIGALRM, function ( $signal ) use ( $wikipedia ) {
			echo "ERROR: Timeout occurred on this wiki worker ($wikipedia)...\n";
			exit( 1 );
		} );

		define( 'WIKIPEDIA', $wikipedia );

		require_once 'html/loader.php';

		ini_set( 'memory_limit', '8G' );

		$dbObject = new DB2();

		$config = API::fetchConfiguration();
		$config['link_scan'] = 0;
		$config['tag_override'] = 1;

		API::escapeTags( $config );

		$tmp = APIICLASS;
		$commObject = new $tmp( 'Main Page', 0, $config );
		$tmp = PARSERCLASS;
		$parser = new $tmp( $commObject );
		$dbObject2 = new DB( $commObject );

		$ch = curl_init();
		// curl_setopt( $ch, CURLOPT_COOKIEFILE, COOKIE );
		// curl_setopt( $ch, CURLOPT_COOKIEJAR, COOKIE );
		curl_setopt( $ch, CURLOPT_USERAGENT, USERAGENT );
		curl_setopt( $ch, CURLOPT_MAXCONNECTS, 100 );
		curl_setopt( $ch, CURLOPT_MAXREDIRS, 20 );
		curl_setopt( $ch, CURLOPT_ENCODING, 'gzip' );
		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
		curl_setopt( $ch, CURLOPT_TIMEOUT, 30 );
		curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 1 );
		curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 0 );
		curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
		curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 2 );
		curl_setopt( $ch, CURLOPT_SAFE_UPLOAD, true );
		@curl_setopt( $ch, CURLOPT_DNS_USE_GLOBAL_CACHE, true );
		curl_setopt( $ch, CURLOPT_DNS_CACHE_TIMEOUT, 60 );
		curl_setopt( $ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1 );
		if ( PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION >= 7.3 ) {
			curl_setopt( $ch,
			             CURLOPT_SSLVERSION,
			             CURL_SSLVERSION_TLSv1_3
			);
		}

		// Let's figure out if we need a full run or not.
		$sql = "SELECT stat_timestamp FROM " . DB::quoteIdentifier( DB ) . ".externallinks_statistics WHERE stat_wiki = '" . WIKIPEDIA .
		       "' ORDER BY stat_timestamp DESC LIMIT 1;";

		$res = $dbObject->queryDB( $sql );
		if ( $res->num_rows() > 0 ) {
			$result = $res->fetch_assoc();
			$res->free();

			echo "Performing delta run and collecting stats starting from {$result['stat_timestamp']}\n";
			$delta = true;

			$query = [
				'action'       => 'query',
				'format'       => 'json',
				'list'         => 'allrevisions',
				'arvprop'      => 'ids|timestamp|flags|comment|user|userid',
				'arvslots'     => '*',
				'arvlimit'     => 'max',
				'arvuser'      => 'InternetArchiveBot',
				'arvdir'       => 'newer',
				'arvnamespace' => 0,
				'arvstart'     => date( 'Y-m-d\TH:i:s\Z', strtotime( $result['stat_timestamp'] ) ),
				'arvend'       => date( 'Y-m-d\T', strtotime( '-1 day' ) ) . "23:59:59Z"
			];
		} else {
			echo "Performing a full run\n";
			$delta = false;

			$query = [
				'action'       => 'query',
				'format'       => 'json',
				'list'         => 'allrevisions',
				'arvprop'      => 'ids|timestamp|flags|comment|user|userid',
				'arvslots'     => '*',
				'arvlimit'     => 'max',
				'arvuser'      => 'InternetArchiveBot',
				'arvdir'       => 'newer',
				'arvnamespace' => 0,
				'arvend'       => date( 'Y-m-d\T', strtotime( '-1 day' ) ) . "23:59:59Z"
			];
		}

		do {
			$get = http_build_query( $query );
			$url = API . "?$get";

			$attempts = 1;

			retryquery:
			curl_setopt( $ch, CURLOPT_TIMEOUT, 100 );
			curl_setopt( $ch, CURLOPT_URL, $url );
			curl_setopt( $ch, CURLOPT_HTTPGET, 1 );
			curl_setopt( $ch, CURLOPT_HTTPHEADER,
			             [ API::generateOAuthHeader( 'GET', $url ) ]
			);

			do {
				$data = curl_exec( $ch );
				$data = json_decode( $data, true );
				if ( $attempts <= $reattempts ) {
					$attempts++;
				} else {
					echo "ERROR: Aborting revision pull\n";
					break;
				}
			} while ( !$data );

			if ( !is_array( $data ) || isset( $data['error'] ) ) {
				echo "Data read failure.  Retrying...\nContent was:\n";
				var_dump( $data );
				usleep( 500000 );
				if ( $attempts <= $reattempts ) {
					$attempts++;
					goto retryquery;
				} else {
					echo "ERROR: Aborting revision pull\n";
					break;
				}
			}

			$reactiveEdits = 0;
			$proactiveEdits = 0;
			$deadEdits = 0;
			$unknownEdits = 0;
			$reactiveLinks = 0;
			$proactiveLinks = 0;
			$deadLinks = 0;
			$unknownLinks = 0;

			if ( !is_array( $data['query']['allrevisions'] ) ) {
				echo "Bad data detected.  Content received:\n";
				var_dump( $data );
				if ( $attempts <= $reattempts ) {
					$attempts++;
					goto retryquery;
				} else {
					echo "ERROR: Aborting revision pull\n";
					break;
				}
			}

			foreach ( $data['query']['allrevisions'] as $revisions )
				foreach ( $revisions['revisions'] as $revision ) {
					pcntl_alarm( $wikiTimeout );
					while ( count( $children ) >= $childMax ) {
						$cid = pcntl_wait( $status );
						$normalExit = pcntl_wifexited( $status );
						$exitCode = pcntl_wexitstatus( $status );
						$sigTerm = pcntl_wifsignaled( $status );
						$termSig = pcntl_wtermsig( $status );

						if ( $normalExit && !$sigTerm ) {
							$returnedStats = childFinished();
							mergeStats( $stats, $returnedStats );
							if ( $cid !== -1 ) break;
						} else {
							$returnedStats = childFinished();
							mergeStats( $stats, $returnedStats );
							echo "ERROR: A child ($cid) exited abnormally.  Exit code: $exitCode; Termination signal: $termSig\n";
							if ( $cid !== -1 ) break;
						}
					}

					$parentID = $revision['parentid'];
					$revID = $revision['revid'];
					$timestamp = $revision['timestamp'];

					$articleFilename = "$parentID-$revID-$timestamp-" . WIKIPEDIA;
					// random_int() reads from the OS, so forked wiki workers don't replay the same mt_rand() sequence.
					$sampleRevision = $sampleRate > 0 && random_int( 1, 1000000 ) <= $sampleRate * 1000000;

					refork:
					$pid = pcntl_fork();

					if ( $pid == -1 || $pid == 0 ) {
						if ( $pid == -1 ) {
							echo "ERROR: Can't fork process.  Waiting...\n";
							$cid = pcntl_wait( $status );
							$normalExit = pcntl_wifexited( $status );
							$exitCode = pcntl_wexitstatus( $status );
							$sigTerm = pcntl_wifsignaled( $status );
							$termSig = pcntl_wtermsig( $status );

							if ( $normalExit && !$sigTerm ) {
								$returnedStats = childFinished();
								mergeStats( $stats, $returnedStats );
								echo "A child ($cid) exited normally, resuming...\n";
							} else {
								$returnedStats = childFinished();
								mergeStats( $stats, $returnedStats );
								echo "ERROR: A child ($cid) exited abnormally.  Exit code: $exitCode; Termination signal: $termSig\n";
							}
							goto refork;
						}
						// Necessary to change sockets.  Otherwise the DB will be confused.
						$dbObject->reconnect();
						$ch = curl_init();
						// curl_setopt( $ch, CURLOPT_COOKIEFILE, COOKIE );
						// curl_setopt( $ch, CURLOPT_COOKIEJAR, COOKIE );
						curl_setopt( $ch, CURLOPT_USERAGENT, USERAGENT );
						curl_setopt( $ch, CURLOPT_MAXCONNECTS, 100 );
						curl_setopt( $ch, CURLOPT_MAXREDIRS, 20 );
						curl_setopt( $ch, CURLOPT_ENCODING, 'gzip' );
						curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
						curl_setopt( $ch, CURLOPT_TIMEOUT, 1 );
						curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 1 );
						curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 0 );
						curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
						curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 2 );
						curl_setopt( $ch, CURLOPT_SAFE_UPLOAD, true );
						@curl_setopt( $ch, CURLOPT_DNS_USE_GLOBAL_CACHE, true );
						curl_setopt( $ch, CURLOPT_DNS_CACHE_TIMEOUT, 60 );
						curl_setopt( $ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1 );
						if ( PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION >= 7.3 ) {
							curl_setopt( $ch,
							             CURLOPT_SSLVERSION,
							             CURL_SSLVERSION_TLSv1_3
							);
						}

						pcntl_alarm( $articleTimeout );

						pcntl_signal( SIGALRM, function ( $signal ) use ( &$parentID, &$revID, &$timestamp ) {
							echo "ERROR: Timeout occurred while trying to process revision $revID on " . WIKIPEDIA .
							     ".  Logging and moving on...\n";
							file_put_contents( 'missed_revisions.tsv', WIKIPEDIA . "\t$parentID\t$revID\n",
							                   FILE_APPEND
							);
							exit( 1 );
						} );

						$toOut = "$wikipedia - $timestamp";

						$timestamp = strtotime( $timestamp );

						$sectionJunk = false;

						do {
							$parentRevision = API::getPageText( $parentID, 'revid' );
						} while ( empty( $parentRevision ) );
						do {
							$botRevision = API::getPageText( $revID, 'revid' );
						} while ( empty( $botRevision ) );

						$parentLinks = $parser->getExternallinks( false, $parentRevision );
						$revisedLinks = $parser->getExternallinks( false, $botRevision );

						$reactiveLinksEdit = 0;
						$proactiveLinksEdit = 0;
						$deadLinksEdit = 0;
						$unknownLinksEdit = 0;

						$toScan = [];
						$stats = [];
						$previousAssessment = [];
						$urlDBResults = [];
						$observedChanges = [];
						$pendingScans = [];

						foreach ( $parentLinks as $tid => $linkData ) {
							$revisionLink = $revisedLinks[$tid];

							if ( $linkData == $revisionLink ) continue;

							$subID = 0;
							do {
								if ( !empty( $linkData['link_type'] ) ) {
									if ( $linkData['link_type'] == 'reference' ) {
										$subData = $linkData['reference'][$subID];
										$revisionData = $revisionLink['reference'][$subID];
										$subID++;
									} else {
										$subData = $linkData[$linkData['link_type']];
										$revisionData = $revisionLink[$revisionLink['link_type']];
									}
								} else {
									$subData = $linkData;
									$revisionData = $revisionLink;
								}

								$changeID = count( $observedChanges );
								$observedChanges[] = [
									'tid'            => $tid,
									'sub_id'         => ( $linkData['link_type'] ?? null ) == 'reference' ? $subID - 1 :
										null,
									'link_type'      => $linkData['link_type'] ?? null,
									'classification' => null,
									'before'         => $subData,
									'after'          => $revisionData
								];

								if ( $subData['tagged_dead'] === true && $subData['has_archive'] === false &&
								    $revisionData['has_archive'] === true ) {
									$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m',
									                                                                       $timestamp
									)][(int)strftime( '%d', $timestamp )]['deadlinks']++;
									$reactiveLinks++;
									$reactiveLinksEdit++;
									$observedChanges[$changeID]['classification'] = 'reactive';

									continue;
								}
								if ( $subData['tagged_dead'] === false && $revisionData['tagged_dead'] === true &&
								    $subData['has_archive'] === false && $revisionData['has_archive'] === false ) {
									$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m',
									                                                                       $timestamp
									)][(int)strftime( '%d', $timestamp )]['404links']++;
									$deadLinks++;
									$deadLinksEdit++;
									$observedChanges[$changeID]['classification'] = 'dead';

									continue;
								}
								if ( $subData['has_archive'] === false && $revisionData['has_archive'] === true ) {
									$sqlURL =
										"SELECT " . DB::quoteIdentifier( DB ) . ".externallinks_global.url_id as url_id,url,archive_url,has_archive,last_deadCheck,live_state,paywall_status,scan_time,scanned_dead,external_ip,reported_code FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_scan_log esl on " . DB::quoteIdentifier( DB ) . ".externallinks_global.url_id = esl.url_id JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_paywall ep on " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id = ep.paywall_id WHERE " . DB::quoteIdentifier( DB ) . ".externallinks_global.url = '" .
										$dbObject->sanitize( $revisionData['url'] ) .
										"' ORDER BY scan_time DESC LIMIT 1;";
									if ( ( $res = $dbObject->queryDB( $sqlURL ) ) &&
									    ( $result = $res->fetch_assoc() ) ) {
										$res->free();

										$urlDBResults[$result['url']] = $result;

										if ( !is_null( $result['scan_time'] ) ||
										    in_array( $result['live_state'], [ 0, 1, 2, 6, 7 ] ) ||
										    in_array( $result['paywall_status'], [ 2 ] ) ) {
											$lastScan = @strtotime( $result['scan_time'] );
										} else {
											$lastScan = 0;
											$toScan[] = $result['url'];
											$pendingScans[$changeID] = $result['url'];
										}
										if ( in_array( $result['live_state'], [ 0, 1, 2, 4, 6 ] ) ||
										    $result['paywall_status'] == 2 ) {
											$stats[$wikipedia][(int)strftime( '%Y', $timestamp
											)][(int)strftime( '%m',
											                   $timestamp
											)][(int)strftime( '%d', $timestamp )]['deadlinks']++;
											$reactiveLinks++;
											$reactiveLinksEdit++;
											$previousAssessment[$result['url']] = false;
											$observedChanges[$changeID]['classification'] = 'reactive';

											continue;
										} else {
											$stats[$wikipedia][(int)strftime( '%Y', $timestamp
											)][(int)strftime( '%m',
											                   $timestamp
											)][(int)strftime( '%d', $timestamp )]['livelinks']++;
											$proactiveLinks++;
											$proactiveLinksEdit++;
											$previousAssessment[$result['url']] = true;
											$observedChanges[$changeID]['classification'] = 'proactive';

											continue;
										}
									} else {
										$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m',
										                                                                       $timestamp
										)][(int)strftime( '%d', $timestamp )]['unknownlinks']++;
										$unknownLinks++;
										$unknownLinksEdit++;
										$observedChanges[$changeID]['classification'] = 'unknown';

										continue;
									}
								}
							} while ( $subID !== 0 && isset( $linkData['reference'][$subID] ) );
						}

						if ( !empty( $toScan ) ) {
							$scanResults = $checkIfDead->areLinksDead( $toScan );
							$scanErrors = $checkIfDead->getErrors();
							$scanData = $checkIfDead->getRequestDetails();
							$alreadyScanned = [];

							foreach ( $toScan as $scannedURL ) {
								unset( $liveState );
								if ( !empty( $scanErrors[$scannedURL] ) ) {
									$error = $scanErrors[$scannedURL];
								} else $error = null;

								if ( $scanResults[$scannedURL] ) {
									if ( $urlDBResults[$scannedURL]['live_state'] > 2 ) $liveState = 3;
									elseif ( $urlDBResults[$scannedURL]['live_state'] == 0 ) $liveState = 1;
									else $liveState = $urlDBResults[$scannedURL]['live_state'];

									$liveState--;
								} else {
									$liveState = 3;
								}

								if ( $previousAssessment[$scannedURL] && $scanResults[$scannedURL] ) {
									$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m',
									                                                                       $timestamp
									)][(int)strftime( '%d', $timestamp )]['livelinks']--;
									$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m',
									                                                                       $timestamp
									)][(int)strftime( '%d', $timestamp )]['deadlinks']++;
									$proactiveLinks--;
									$proactiveLinksEdit--;
									$reactiveLinks++;
									$reactiveLinksEdit++;
								} elseif ( !$previousAssessment[$scannedURL] && !$scanResults[$scannedURL] ) {
									$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m',
									                                                                       $timestamp
									)][(int)strftime( '%d', $timestamp )]['deadlinks']--;
									$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m',
									                                                                       $timestamp
									)][(int)strftime( '%d', $timestamp )]['livelinks']++;
									$reactiveLinks--;
									$reactiveLinksEdit--;
									$proactiveLinksEdit++;
									$proactiveLinks++;
								}

								if ( !in_array( $scannedURL, $alreadyScanned ) ) {
									$alreadyScanned[] = $scannedURL;
									$globalSQL =
										"UPDATE " . DB::quoteIdentifier( DB ) . ".externallinks_global SET last_deadCheck='" . date( 'Y-m-d H:i:s' ) .
										"',live_state=$liveState WHERE url_id = {$urlDBResults[$scannedURL]['url_id']};";
									$dbObject->queryDB( $globalSQL );
									if ( empty( $scanData[$scannedURL]['http_code'] ) )
										$scanData[$scannedURL]['http_code'] = 999;
									if ( !$dbObject2->logScanResults( $urlDBResults[$scannedURL]['url_id'],
									                                 $scanResults[$scannedURL], $externalIP,
									                                 $hostName, $scanData[$scannedURL]['http_code'],
									                                 $scanData[$scannedURL], $error
									) ) {
										echo "ATTENTION VARDUMP\n";
										var_dump( $urlDBResults );
										var_dump( $scanData );
										var_dump( $scanErrors );
										var_dump( $scanResults );
										var_dump( $scannedURL );
										var_dump( $toScan );
									}
								}
							}

							foreach ( $pendingScans as $changeID => $scannedURL ) {
								$observedChanges[$changeID]['classification'] =
									$scanResults[$scannedURL] ? 'reactive' : 'proactive';
							}
						}

						if ( $reactiveLinksEdit > 0 ) {
							$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m', $timestamp
							)][(int)strftime( '%d', $timestamp )]['reactiveedits']++;
							$toOut .= " - REACTIVE";
							$reactiveEdits++;
							$editType = 'reactive';
						} elseif ( $proactiveLinksEdit > 0 ) {
							$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m', $timestamp
							)][(int)strftime( '%d', $timestamp )]['proactiveedits']++;
							$toOut .= " - PROACTIVE";
							$proactiveEdits++;
							$editType = 'proactive';
						} elseif ( $deadLinksEdit > 0 ) {
							$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m', $timestamp
							)][(int)strftime( '%d', $timestamp )]['404edits']++;
							$toOut .= " - DEAD";
							$deadEdits++;
							$editType = 'dead';
						} else {
							$stats[$wikipedia][(int)strftime( '%Y', $timestamp )][(int)strftime( '%m', $timestamp
							)][(int)strftime( '%d', $timestamp )]['unknownedits']++;
							$toOut .= " - UNKNOWN";
							$unknownEdits++;
							$editType = 'unknown';
						}

						$toOut .= " - D:$reactiveLinks A:$proactiveLinks 404:$deadLinks U:$unknownLinks\n";

						echo $toOut;

						if ( $sampleRevision ) {
							$sampleScans = [];
							foreach ( $pendingScans as $scannedURL ) {
								$sampleScans[$scannedURL] = [
									'dead'    => $scanResults[$scannedURL],
									'error'   => $scanErrors[$scannedURL] ?? null,
									'details' => $scanData[$scannedURL] ?? null
								];
							}

							$sample = [
								'wiki'        => WIKIPEDIA,
								'sampled_at'  => date( 'c' ),
								'sample_rate' => $sampleRate,
								'page'        => [
									'pageid' => $revisions['pageid'],
									'ns'     => $revisions['ns'],
									'title'  => $revisions['title']
								],
								'revision'    => [
									'revid'     => $revID,
									'parentid'  => $parentID,
									'timestamp' => $revision['timestamp'],
									'user'      => $revision['user'] ?? null,
									'userid'    => $revision['userid'] ?? null,
									'comment'   => $revision['comment'] ?? null,
									'minor'     => isset( $revision['minor'] )
								],
								'edit_type'   => $editType,
								'link_counts' => [
									'reactive'  => $reactiveLinksEdit,
									'proactive' => $proactiveLinksEdit,
									'dead'      => $deadLinksEdit,
									'unknown'   => $unknownLinksEdit
								],
								'changes'     => array_values( array_filter( $observedChanges, function ( $change ) {
									return $change['before'] != $change['after'];
								} ) ),
								'url_records' => (object)$urlDBResults,
								'scans'       => (object)$sampleScans,
								'before'      => [ 'revid' => $parentID, 'wikitext' => $parentRevision ],
								'after'       => [ 'revid' => $revID, 'wikitext' => $botRevision ]
							];

							$sampleFile = $sampleDir . WIKIPEDIA . "-$revID.json";
							// Kept on one line, since bundleSamples() concatenates these into JSON Lines.
							$sampleJSON = json_encode( $sample, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE |
							                                    JSON_INVALID_UTF8_SUBSTITUTE
							);
							// Written under a temporary name first so bundleSamples() never picks up a partial file.
							if ( $sampleJSON === false ) {
								echo "ERROR: Unable to encode revision sample for $revID on " . WIKIPEDIA . ": " .
								     json_last_error_msg() . "\n";
							} elseif ( file_put_contents( "$sampleFile.tmp", $sampleJSON ) === false ||
							          !rename( "$sampleFile.tmp", $sampleFile ) ) {
								echo "ERROR: Unable to write revision sample $sampleFile\n";
							}
						}

						file_put_contents( $articleFilename, serialize( $stats ) );

						exit( 0 );
					} else {
						$children[] = $pid;
						$fileNames[$pid] = $articleFilename;
					}
				}
			if ( isset( $data['continue'] ) ) $query = array_replace( $query, $data['continue'] );
		} while ( isset( $data['continue'] ) );

		echo "Waiting for child workers...\n";

		while ( !empty( $children ) ) {
			pcntl_alarm( $wikiTimeout );
			$cid = pcntl_wait( $status );
			$normalExit = pcntl_wifexited( $status );
			$exitCode = pcntl_wexitstatus( $status );
			$sigTerm = pcntl_wifsignaled( $status );
			$termSig = pcntl_wtermsig( $status );

			if ( $normalExit && !$sigTerm && $exitCode === 0 ) {
				$returnedStats = childFinished();
				mergeStats( $stats, $returnedStats );
				echo "A child ($cid) exited normally, " . count( $children ) . " remaining...\n";
			} else {
				$returnedStats = childFinished();
				mergeStats( $stats, $returnedStats );
				echo "ERROR: A child ($cid) exited abnormally.  Exit code: $exitCode; Termination signal: $termSig\n";
			}
		}

		ksort( $stats[$wikipedia] );

		foreach ( $stats[$wikipedia] as $year => $yearEntries ) {
			ksort( $yearEntries );
			foreach ( $yearEntries as $month => $monthEntries ) {
				ksort( $monthEntries );
				foreach ( $monthEntries as $day => $data ) {
					$totalEdits = 0;
					if ( !empty( $data['reactiveedits'] ) ) {
						$totalEdits += $data['reactiveedits'];
						$reactiveEdits = $data['reactiveedits'];
					} else $reactiveEdits = 0;
					if ( !empty( $data['proactiveedits'] ) ) {
						$totalEdits += $data['proactiveedits'];
						$proactiveEdits = $data['proactiveedits'];
					} else $proactiveEdits = 0;
					if ( !empty( $data['unknownedits'] ) ) {
						$totalEdits += $data['unknownedits'];
						$unknownEdits = $data['unknownedits'];
					} else $unknownEdits = 0;
					if ( !empty( $data['404edits'] ) ) {
						$totalEdits += $data['404edits'];
						$deadEdits = $data['404edits'];
					} else $deadEdits = 0;

					$totalLinks = 0;
					if ( !empty( $data['deadlinks'] ) ) {
						$totalLinks += $data['deadlinks'];
						$deadLinks = $data['deadlinks'];
					} else $deadLinks = 0;
					if ( !empty( $data['livelinks'] ) ) {
						$totalLinks += $data['livelinks'];
						$liveLinks = $data['livelinks'];
					} else $liveLinks = 0;
					if ( !empty( $data['404links'] ) ) {
						$totalLinks += $data['404links'];
						$tagLinks = $data['404links'];
					} else $tagLinks = 0;
					if ( !empty( $data['unknownlinks'] ) ) {
						$totalLinks += $data['unknownlinks'];
						$unknownLinks = $data['unknownlinks'];
					} else $unknownLinks = 0;

					$sql =
						"REPLACE INTO " . DB::quoteIdentifier( DB ) . ".externallinks_statistics (`stat_wiki`, `stat_timestamp`, `stat_year`, `stat_month`, `stat_day`, `stat_key`, `stat_value`) VALUES ";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'TotalEdits',$totalEdits),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'TotalLinks',$totalLinks),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'ReactiveEdits',$reactiveEdits),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'ProactiveEdits',$proactiveEdits),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'DeadEdits',$deadEdits),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'UnknownEdits',$unknownEdits),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'LiveLinks',$liveLinks),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'DeadLinks',$deadLinks),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'TagLinks',$tagLinks),";
					$sql .= "('$wikipedia','$year-$month-$day',$year,$month,$day,'UnknownLinks',$unknownLinks);";

					if ( !$dbObject->queryDB( $sql ) ) {
						echo "\tERROR " . $dbObject->getError() . ": " . $dbObject->getError( true ) . "\n";
					}
				}
			}
		}

		unset( $stats[$wikipedia] );
		exit( 0 );
	} else {
		$wikiChildren[$wikipedia] = $pid;

		echo "Spawned $wikipedia; Number of children: " . count( $wikiChildren ) . "\n";
	}
}

while ( !empty( $wikiChildren ) ) {
	$cid = pcntl_wait( $status );
	$normalExit = pcntl_wifexited( $status );
	$exitCode = pcntl_wexitstatus( $status );
	$sigTerm = pcntl_wifsignaled( $status );
	$termSig = pcntl_wtermsig( $status );

	if ( $normalExit && !$sigTerm && $exitCode === 0 ) {
		wikiFinished();
		echo "A wiki ($cid) exited normally, " . count( $wikiChildren ) . " remaining...  (" .
		     implode( ', ', array_flip( $wikiChildren ) ) . ")\n";
	} else {
		wikiFinished();
		echo "ERROR: A wiki ($cid) exited abnormally.  Exit code: $exitCode; Termination signal: $termSig\n";
	}
}

if ( $sampleRate > 0 ) bundleSamples( $sampleDir );

function bundleSamples( $sampleDir ) {
	$sampleFiles = glob( $sampleDir . '*.json' );
	if ( empty( $sampleFiles ) ) {
		echo "No revision samples to bundle\n";

		return;
	}

	$bundleFile = $sampleDir . 'revision_samples-' . date( 'Ymd\THis\Z' ) . '.jsonl.gz';
	// Written under a temporary name first so the shipping process never picks up a partial bundle.
	if ( !( $bundle = gzopen( "$bundleFile.tmp", 'wb' ) ) ) {
		echo "ERROR: Unable to create $bundleFile.tmp; leaving the samples in place\n";

		return;
	}
	foreach ( $sampleFiles as $sampleFile ) {
		$sampleJSON = file_get_contents( $sampleFile );
		if ( $sampleJSON === false || !gzwrite( $bundle, rtrim( $sampleJSON, "\n" ) . "\n" ) ) {
			gzclose( $bundle );
			@unlink( "$bundleFile.tmp" );
			echo "ERROR: Unable to add $sampleFile to $bundleFile; leaving the samples in place\n";

			return;
		}
	}
	if ( !gzclose( $bundle ) || !rename( "$bundleFile.tmp", $bundleFile ) ) {
		@unlink( "$bundleFile.tmp" );
		echo "ERROR: Unable to write $bundleFile; leaving the samples in place\n";

		return;
	}

	foreach ( $sampleFiles as $sampleFile ) unlink( $sampleFile );
	echo "Bundled " . count( $sampleFiles ) . " revision samples into $bundleFile\n";
}

function wikiFinished() {
	global $wikiChildren;

	foreach ( $wikiChildren as $key => $child ) {
		if ( file_exists( "/proc/$child" ) === false ) {
			unset( $wikiChildren[$key] );
			echo "$key finished processing\n";
		}
	}
}

function childFinished() {
	global $children, $fileNames;

	$data = [];

	foreach ( $children as $key => $child ) {
		if ( file_exists( "/proc/$child" ) === false ) {
			$data[$child] = @unserialize( file_get_contents( $fileNames[$child] ) );
			@unlink( $fileNames[$child] );
			unset( $children[$key], $fileNames[$child] );
		}
	}

	return $data;
}

function mergeStats( &$stats, $toMerge ) {
	foreach ( $toMerge as $childID => $childData ) if ( !is_array( $childData ) ) return; else foreach ( $childData as $wikipedia => $wikipediaEntries )
		foreach ( $wikipediaEntries as $year => $yearEntries )
			foreach ( $yearEntries as $month => $monthEntries )
				foreach ( $monthEntries as $day => $data )
					foreach ( $data as $tid => $value ) @$stats[$wikipedia][$year][$month][$day][$tid] += $value;
}
