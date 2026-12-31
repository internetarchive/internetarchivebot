<?php
/*
	Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive

	This file is part of IABot's Framework.

	IABot is free software: you can redistribute it and/or modify
	it under the terms of the GNU Affero General Public License as published by
	the Free Software Foundation, either version 3 of the License, or
	(at your option) any later version.

	InternetArchiveBot is distributed in the hope that it will be useful,
	but WITHOUT ANY WARRANTY; without even the implied warranty of
	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	GNU Affero General Public License for more details.

	You should have received a copy of the GNU Affero General Public License
	along with InternetArchiveBot.  If not, see <https://www.gnu.org/licenses/agpl-3.0.html>.
*/

/**
 * @file
 * API object
 * @author    Maximilian Doerr (Cyberpower678)
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
 */

use Wikimedia\DeadlinkChecker\CheckIfDead;
use function Sentry\captureException;

/**
 * API class
 * Manages the core functions of IABot including communication to external APIs
 * The API class initialized per page, and destroyed at the end of it's use.
 * It also manages the page data for every thread, and handles DB and parser calls.
 *
 * @author    Maximilian Doerr (Cyberpower678)
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
 */
class API {

	/**
	 * How many times a URL is submitted to Save Page Now before giving up for this run
	 */
	private const SPN_SUBMIT_ATTEMPTS = 5;

	/**
	 * How long, in seconds, a job's status can go without a usable answer before giving up on the job.
	 * Jobs that Save Page Now reports as pending are waited on for as long as they take.
	 */
	private const SPN_STATUS_UNANSWERED_LIMIT = 300;

	/**
	 * Save Page Now errors that are temporary, so the URL can be submitted again on a later run
	 */
	private const SPN_TEMPORARY_ERRORS = [
		'error:user-session-limit', 'error:celery', 'error:soft-time-limit-exceeded', 'error:proxy-error',
		'error:browsing-timeout', 'error:no-browsers-available', 'error:redis-error', 'error:capture-location-error',
		'error:unexpected-response', 'error:status-unanswered'
	];

	/**
	 * Stores the global curl handle for the bot.
	 *
	 * @var CurlHandle|null
	 * @access protected
	 * @static
	 * @staticvar
	 */
	protected static $globalCurl_handle = null;

	/**
	 * Stores the states of the last Curl request
	 *
	 * @var array
	 * @access protected
	 * @static
	 * @staticvar
	 */
	protected static $lastCurlStats = [];

	/**
	 * A CAPTCHA answer to send with the next edit, as [ 'id' => …, 'word' => … ].  It's used for one edit only.
	 *
	 * @var array|null
	 * @access public
	 * @static
	 */
	public static $captchaAnswer = null;

	/**
	 * The CAPTCHA the wiki asked for when it refused the last edit, as the edit API returned it.
	 *
	 * @var array|null
	 * @access protected
	 * @static
	 */
	protected static $lastEditCaptcha = null;

	/**
	 * A flag that determines if the profiler is enabled.
	 *
	 * @var resource
	 * @access protected
	 * @static
	 * @staticvar
	 */
	protected static $profiling_enabled = false;

	/**
	 * Stores cached data on users
	 *
	 * @var array
	 * @access protected
	 * @static
	 * @staticvar
	 */
	protected static $userAPICache = [];

	/**
	 * Stores the limit on the number of titles that can be passed to the API
	 *
	 * @var array
	 * @access protected
	 * @static
	 */
	protected static $titlesLimit = false;

	/**
	 * Stores the local name of the namespaces
	 *
	 * @var array
	 * @access protected
	 * @static
	 */
	protected static $namespaces = false;

	/**
	 * Stores the general site information of the wiki: server, script path and article path
	 *
	 * @var array|false
	 * @access protected
	 * @static
	 */
	protected static $siteGeneral = false;

	/**
	 * Stores the page redirects to the final destination
	 *
	 * @var array
	 * @access protected
	 * @static
	 */
	protected static $redirects = false;

	/**
	 * Temporarily stores the resolved value of a template.  Values remain for 1 hour.
	 *
	 * @var array
	 * @access protected
	 * @static
	 */
	protected static $templateURLCache = [];

	/**
	 * Temporarily stores the template data of a template.  Values remain for 1 hour.
	 *
	 * @var array
	 * @access protected
	 * @static
	 */
	protected static $cachedTemplateData = [];

	/**
	 * Stores the list of Categories to lookup
	 *
	 * @access public
	 * @var DB
	 */
	protected static $categories = false;
	protected static $categoryPages = [];

	/**
	 * Stores the last edits made within the edit period, if applicable
	 *
	 * @access protected
	 * @var DB
	 */
	protected static $lastEdits = [];

	/**
	 * Stores the rate limit
	 *
	 * @access protected
	 * @var mixed
	 */
	protected static $rateLimit = false;

	/**
	 * Configuration variables as set on Wikipedia, as well as page and page id variables.
	 *
	 * @var mixed
	 * @access public
	 */
	public $page, $pageid, $config;

	/**
	 * Stores the page content for the page being analyzed
	 *
	 * @var string
	 * @access public
	 */
	public $content = "";

	/**
	 * Stores the page content retrieval time for the page being analyzed
	 *
	 * @var int
	 * @access public
	 */
	public $contentFetchTime = 0;

	/**
	 * Revision ID belonging to the page content being analyzed.
	 *
	 * @var int|false
	 * @access public
	 */
	public $contentRevisionID = false;

	/**
	 * Stores the revids of the page's history
	 *
	 * @var array
	 * @access public
	 */
	public $history = [];

	/**
	 * Stores the bot's DB class
	 *
	 * @access public
	 * @var DB
	 */
	public $db;

	/**
	 * Stores the metrics driver to send analytics to a resource
	 *
	 * @access protected
	 * @var MetricsDriver
	 */
	protected static $metricsHandler;

	/**
	 * Constructor function for the API class.
	 * Initializes the DB class and loads the page
	 * contents of the page.
	 *
	 * @param string $page
	 * @param int $pageid
	 * @param array $config associative array of config key/values, as specified in deadlink.php
	 *
	 * @access    public
	 * @throws Exception
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public function __construct( $page, $pageid, $config, $cachedContent = false ) {
		$pageid = filter_var( $pageid, FILTER_VALIDATE_INT,
			[ 'options' => [ 'min_range' => 0, 'max_range' => PHP_INT_MAX ] ]
		);
		if ( $pageid === false ) throw new InvalidArgumentException( "Page ID must be a non-negative integer." );
		$this->page = $page;
		$this->pageid = $pageid;
		$this->config = $config;
		if ( $cachedContent === false ) {
			$this->contentFetchTime = time();
			$sectionID = false;
			$this->content = self::getPageText( $pageid, 'pageid', $sectionID, false, false,
				$this->contentRevisionID );
		} else {
			$this->content = $cachedContent['wikitext'];
			$this->contentFetchTime = $cachedContent['time'];
			$this->contentRevisionID = $cachedContent['revid'] ?? false;
		}
		if ( is_string( $this->content ) ) {
			$this->contentRevisionID = filter_var( $this->contentRevisionID, FILTER_VALIDATE_INT,
				[ 'options' => [ 'min_range' => 1 ] ] );
			if ( $this->contentRevisionID === false )
				throw new UnexpectedValueException( "Page content is missing its revision ID." );
		}
		// A limit without a number, such as "per day", counts as no limit.
		if ( (float)$config['rate_limit'] != 0 ) self::$rateLimit = $config['rate_limit'];
		else self::$rateLimit = false;
		$tmp = DBCLASS;
		$this->db = new $tmp( $this );
	}

	/**
	 * Retrieve the wikitext of multiple pages
	 *
	 * @param array $objects Page IDs or Titles to fetch
	 * @param string $objectType Fetch based on page ID, revision ID, or page title
	 *
	 * @access    public
	 * @static
	 * @param array $revisionIDs Revision IDs keyed like the returned page content
	 * @return array Page content
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getBatchText( $objects, $objectType = 'pagetitle', &$unhandledObjects = [],
		$handleLimitations = true, &$revisionIDs = []
	) {
		$returnArray = [];
		$revisionIDs = [];
		while ( !empty( $objects ) ) {
			$queryArray = [
				'action' => 'query',
				'prop' => 'revisions',
				'rvprop' => 'content|ids',
				'rvslots' => '*',
			];
			if ( !isset( $batch ) ) $batch = $objects;
			switch ( $objectType ) {
				case 'pagetitle':
					$queryArray['titles'] = implode( '|', $batch );
					break;
				case 'pageid':
					$queryArray['pageids'] = implode( '|', $batch );
					break;
				default:
					return false;
			}
			$queryArray['format'] = 'json';
			if ( IAVERBOSE ) {
				echo "Making query: " . http_build_query( $queryArray );
			}
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'mediawiki_api',
					'ract' => 'query',
					'sact' => 'revisions',
					'cm' => "APII::getBatchText()"
				],
				'aggregation_fields' => [
					'batch_size' => count( $batch )
				]
			];
			$parseData =
				json_decode( self::makeHTTPRequest( API, $queryArray, true, true, [], [], $metricsArray ), true );
			if ( !empty( $parseData['error']['code'] ) && $parseData['error']['code'] == "toomanyvalues" ) {
				$limit = filter_var( $parseData['error']['limit'] ?? null, FILTER_VALIDATE_INT );
				if ( $limit < 1 || $limit >= count( $batch ) ) {
					$unhandledObjects = $objects;
					break;
				}
				$batch = array_slice( $objects, 0, $limit );
				continue;
			}
			$previousCount = count( $objects );
			$normalizedTitles = [];
			foreach ( $parseData['query']['normalized'] ?? [] as $normalization ) {
				$normalizedTitles[$normalization['from']] = $normalization['to'];
			}
			if ( !empty( $parseData['query']['pages'] ) ) foreach ( $parseData['query']['pages'] as $pageData ) {
				switch ( $objectType ) {
					case 'pagetitle':
						foreach ( $batch as $requestedTitle ) {
							if ( ( $normalizedTitles[$requestedTitle] ?? $requestedTitle ) !== $pageData['title'] ) continue;
							$revisionIDs[$requestedTitle] = $pageData['revisions'][0]['revid'] ?? false;
							if ( isset( $pageData['revisions'][0]['slots']['main']['*'] ) )
								$returnArray[$requestedTitle] = $pageData['revisions'][0]['slots']['main']['*'];
							elseif ( strpos( $parseData['warnings']['result']['*'] ?? '', "truncated" ) === false )
								$returnArray[$requestedTitle] = false;
							if ( isset( $returnArray[$requestedTitle] ) ||
								empty( $parseData['warnings']['result']['*'] ) ||
								strpos( $parseData['warnings']['result']['*'], "truncated" ) !== false ) {
								$objectIndex = array_search( $requestedTitle, $objects, true );
								if ( $objectIndex !== false ) unset( $objects[$objectIndex] );
							}
						}
						break;
					case 'pageid':
						$revisionIDs[$pageData['pageid']] = $pageData['revisions'][0]['revid'] ?? false;
						if ( isset( $pageData['revisions'][0]['slots']['main']['*'] ) )
							$returnArray[$pageData['pageid']] = $pageData['revisions'][0]['slots']['main']['*'];
						elseif ( strpos( $parseData['warnings']['result']['*'] ?? '', "truncated" ) === false )
							$returnArray[$pageData['pageid']] = false;
						if ( !empty( $returnArray[$pageData['pageid']] ) ||
							empty( $parseData['warnings']['result']['*'] ) ||
							strpos( $parseData['warnings']['result']['*'], "truncated" ) === false )
							unset( $objects[array_search( $pageData['pageid'], $objects )] );
						break;
				}
			}
			$diff = count( $batch ) - count( $objects );
			if ( isset( $limit ) ) $batch = array_slice( $objects, 0, $limit );
			else $batch = $objects;
			$unhandledObjects = $objects;
			if ( count( $objects ) === $previousCount ) break;
			if ( !$handleLimitations && $diff !== 0 ) break;
		}

		return $returnArray;
	}

	public static function loadMetricsHandler() {
		if ( !( self::$metricsHandler instanceof MetricsDriver ) ) {
			if ( defined( 'METRICSDRIVER' ) ) {
				$tmp = METRICSDRIVER;
			} else $tmp = "Dummy";
			self::$metricsHandler = new $tmp( unserialize( METRICSCONFIG ) );
			self::$metricsHandler->initialize();
		}
	}

	/**
	 * Retrieve the page content
	 *
	 * @param string $page Page title to fetch
	 * @param bool|string $forceURL URL to force the function to use.
	 * @param int|false $revisionID Revision ID belonging to the returned page content
	 *
	 * @access    public
	 * @static
	 * @return string Page content
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getPageText( $object, $objectType = 'pagetitle', &$sectionID = false, $returnHTML = false,
		$forceURL = false, &$revisionID = false
	) {
		$revisionID = false;
		if ( $sectionID !== false || $returnHTML !== false ) {
			$queryArray = [
				'action' => 'parse'
			];
			if ( !$returnHTML ) $queryArray['prop'] = 'wikitext';
			else $queryArray['prop'] = 'text';
			switch ( $objectType ) {
				case 'pagetitle':
					$queryArray['page'] = $object;
					$parseArray['page'] = $object;
					break;
				case 'pageid':
					$queryArray['pageid'] = $object;
					$parseArray['pageid'] = $object;
					break;
				case 'revid':
					$queryArray['oldid'] = $object;
					$parseArray['oldid'] = $object;
					break;
				default:
					return false;
			}
			if ( is_numeric( $sectionID ) ) $queryArray['section'] = $sectionID;
			elseif ( $sectionID !== false ) {
				$parseArray['action'] = 'parse';
				$parseArray['prop'] = 'sections';
				if ( IAVERBOSE ) {
					echo "Making query: " . http_build_query( $parseArray );
				}
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'parse',
						'sact' => 'sections',
						'cm' => "APII::getPageText()"
					],
					'aggregation_fields' => [
					]
				];
				$sectionData =
					json_decode( self::makeHTTPRequest( API, $parseArray, false, true, [], [], $metricsArray ), true );
				foreach ( $sectionData['parse']['sections'] as $section ) {
					if ( $section['line'] == $sectionID ) $sectionID = $queryArray['section'] = $section['index'];
				}
			}
			$queryArray['format'] = 'json';
			if ( !$forceURL ) {
				if ( IAVERBOSE ) {
					echo "Making query: " . http_build_query( $queryArray );
				}
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'parse',
						'sact' => $queryArray['prop'],
						'cm' => "APII::getPageText()"
					],
					'aggregation_fields' => [
					]
				];
				$parseData =
					json_decode( self::makeHTTPRequest( API, $queryArray, false, true, [], [], $metricsArray ), true );
			} else {
				if ( IAVERBOSE ) {
					echo "Making query: $forceURL?" . http_build_query( $queryArray );
				}
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'custom_endpoint',
						'ract' => 'parse',
						'sact' => $queryArray['prop'],
						'cm' => "APII::getPageText()"
					],
					'aggregation_fields' => [
					]
				];
				$parseData =
					json_decode( self::makeHTTPRequest( $forceURL, $queryArray, false, true, [], [], $metricsArray ),
						true
					);
				if ( $parseData === null ) $parseData = false;
			}
			if ( $returnHTML && isset( $parseData['parse']['text']['*'] ) ) return $parseData['parse']['text']['*'];
			elseif ( isset( $parseData['parse']['wikitext']['*'] ) ) return $parseData['parse']['wikitext']['*'];
			else return false;
		} else {
			$queryArray = [
				'action' => 'query',
				'prop' => 'revisions',
				'rvprop' => 'content|ids',
				'rvslots' => '*',
			];
			switch ( $objectType ) {
				case 'pagetitle':
					$queryArray['titles'] = $object;
					break;
				case 'pageid':
					$queryArray['pageids'] = $object;
					break;
				case 'revid':
					$queryArray['revids'] = $object;
					break;
				default:
					return false;
			}
			$queryArray['format'] = 'json';
			if ( !$forceURL ) {
				if ( IAVERBOSE ) {
					echo "Making query: " . http_build_query( $queryArray );
				}
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'query',
						'sact' => 'revisions',
						'cm' => "APII::getPageText()"
					],
					'aggregation_fields' => [
					]
				];
				$parseData =
					json_decode( self::makeHTTPRequest( API, $queryArray, false, true, [], [], $metricsArray ), true );
			} else {
				if ( IAVERBOSE ) {
					echo "Making query: $forceURL?" . http_build_query( $queryArray );
				}
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'custom_endpoint',
						'ract' => 'query',
						'sact' => 'revisions',
						'cm' => "APII::getPageText()"
					],
					'aggregation_fields' => [
					]
				];
				$parseData =
					json_decode( self::makeHTTPRequest( $forceURL, $queryArray, false, true, [], [], $metricsArray ),
						true
					);
				if ( $parseData === null ) $parseData = false;
			}
			if ( !empty( $parseData['query']['pages'] ) ) foreach ( $parseData['query']['pages'] as $pageData ) {
				if ( isset( $pageData['revisions'][0]['slots']['main']['*'] ) ) {
					$revisionID = $pageData['revisions'][0]['revid'] ?? false;
					return $pageData['revisions'][0]['slots']['main']['*'];
				} else return false;
			}
		}
	}

	/**
	 * Check if a list of pages exist locally
	 *
	 * @access    private
	 * @static
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 *
	 * @param       $url      Endpoint to query
	 * @param array $query Params to send
	 * @param bool $usePOST How to send those params
	 * @param bool $useOAuth Authenticate with OAuth
	 * @param array $keys Optional OAuth keys to pass
	 *
	 * @return bool|string Query results
	 * @throws Exception
	 */
	private static function makeHTTPRequest( $url, $query = [], $usePOST = false, $useOAuth = true, $keys = [],
		$headers = [], $metricsArray = false, $maxAttempts = 0
	) {
		// curl can't request a URL with a null byte, and since PHP 8 it's an error to try.  So there is no answer to it.
		if ( strpos( $url, "\0" ) !== false ) return false;
		$data = self::requestWithRetries(
			static function ( $attemptMetrics, $backoff, &$delay ) use ( $url, $query, $usePOST, $useOAuth, $keys, $headers ) {
				return self::requestOnce( $url, $query, $usePOST, $useOAuth, $keys, $headers, $attemptMetrics, $backoff,
					$delay
				);
			},
			$metricsArray, $maxAttempts,
			static function () { return hrtime( true ) / 1e9;
            },
			static function ( $seconds ) { sleep( $seconds );
			},
			self::requestRetryTimeLimit( $url )
		);

		// Callers hand the answer to json_decode() or preg_match(), and PHP is about to refuse null there.
		return $data ?? false;
	}

	private static function requestRetryTimeLimit( $url ) {
		global $accessibleWikis;
		// Wiki callers can interpret an empty response as missing data.
		if ( $url === API || $url === ( $accessibleWikis[WIKIPEDIA]['i18nsource'] ?? null ) ||
		     $url === OAUTH || strpos( $url, OAUTH . '/' ) === 0 ) {
			return null;
		}
		return 300;
	}

	private static function requestWithRetries( $request, $metricsArray, $maxAttempts, $clock, $sleep, $timeLimit ) {
		$metricsArray = $metricsArray ?: [];
		// Count transfer time as well as sleeps; an in-flight request keeps its own transfer timeout.
		$deadline = $maxAttempts > 0 || $timeLimit === null ? null : $clock() + $timeLimit;
		$backoff = 1;
		for ( $attempt = 1; ; $attempt++ ) {
			$metricsArray['aggregation_fields']['ra'] = $attempt;
			$delay = null;
			$data = $request( $metricsArray, $backoff, $delay );
			if ( $delay === null ) return $data;
			if ( $maxAttempts > 0 && $attempt >= $maxAttempts ) return null;

			$retryAt = $clock() + $delay;
			// Do not shorten Retry-After (or the backoff) just to squeeze in another attempt.
			if ( $deadline !== null && $retryAt >= $deadline ) return null;
			// A sleep interrupted by a signal must not cause an early retry.
			while ( ( $remaining = $retryAt - $clock() ) > 0 ) {
				$sleep( (int)ceil( $remaining ) );
			}
			if ( $deadline !== null && $clock() >= $deadline ) return null;
			if ( $maxAttempts <= 0 ) $backoff = min( $backoff * 2, 60 );
		}
	}

	private static function retryDelay( $code, $retryAfter, $backoff = 1, $now = null ) {
		if ( $code == 429 ) {
			$seconds = self::retryAfterSeconds( $retryAfter, $now ?? time() );
			return max( $backoff, $seconds ?? 0 );
		}
		if ( $code >= 500 || in_array( $code, [ 408, 409 ] ) ) return $backoff;
		return null;
	}

	private static function retryAfterSeconds( $retryAfter, $now ) {
		if ( !is_string( $retryAfter ) ) return null;
		$retryAfter = trim( $retryAfter, " \t" );
		if ( $retryAfter === '' ) return null;
		// HTTP delay-seconds is an unsigned decimal integer. Cap before casting to avoid integer overflow.
		if ( strspn( $retryAfter, '0123456789' ) === strlen( $retryAfter ) ) {
			$digits = ltrim( $retryAfter, '0' );
			return strlen( $digits ) > 3 ? 600 : min( (int)$digits, 600 );
		}

		// Accept HTTP dates (including the obsolete formats), not arbitrary relative dates accepted by strtotime.
		// Reject invalid or oversized values before sending them to PHP's date parser.
		if ( strlen( $retryAfter ) > 40 || preg_match( '/[\x00-\x1f\x7f]/', $retryAfter ) ) return null;
		$timezone = new DateTimeZone( 'GMT' );
		foreach ( [ 'D, d M Y H:i:s \G\M\T', 'l, d-M-y H:i:s \G\M\T', 'D M j H:i:s Y' ] as $format ) {
			$value = $retryAfter;
			if ( $format === 'D M j H:i:s Y' ) {
				// asctime pads a single-digit day with a space.
				$value = preg_replace( '/^([A-Za-z]{3} [A-Za-z]{3})  ([0-9] )/', '$1 $2', $value );
			}
			$date = DateTimeImmutable::createFromFormat( '!' . $format, $value, $timezone );
			if ( $date !== false && $date->format( $format ) === $value ) {
				return (int)max( 0, min( 600, (float)$date->format( 'U' ) - $now ) );
			}
		}
		return null;
	}

	private static function requestOnce( $url, $query, $usePOST, $useOAuth, $keys, $headers, $metricsArray, $backoff,
		&$delay
	) {
		global $accessibleWikis;
		if ( $usePOST ) $metricsArray['group_fields']['rm'] = 'POST';
		else $metricsArray['group_fields']['rm'] = 'GET';
		$tmpMetrics = $metricsArray;
		if ( is_null( self::$globalCurl_handle ) ) self::initGlobalCurlHandle();
		if ( in_array( $url, [ API, $accessibleWikis[WIKIPEDIA]['i18nsource'] ] ) || strpos( $url, OAUTH ) !== false ) {
			curl_setopt( self::$globalCurl_handle, CURLOPT_FOLLOWLOCATION, 0 );
		} else {
			curl_setopt( self::$globalCurl_handle, CURLOPT_FOLLOWLOCATION, 1 );
		}
		if ( $usePOST ) {
			curl_setopt( self::$globalCurl_handle, CURLOPT_URL, $url );
			curl_setopt( self::$globalCurl_handle, CURLOPT_HTTPGET, 0 );
			curl_setopt( self::$globalCurl_handle, CURLOPT_POST, 1 );
			curl_setopt( self::$globalCurl_handle, CURLOPT_POSTFIELDS, $query );
		} else {
			if ( !empty( $query ) ) {
				$get = http_build_query( $query );
				curl_setopt( self::$globalCurl_handle, CURLOPT_URL, $url . "?$get" );
			} else {
				curl_setopt( self::$globalCurl_handle, CURLOPT_URL, $url );
			}
			curl_setopt( self::$globalCurl_handle, CURLOPT_HTTPGET, 1 );
			curl_setopt( self::$globalCurl_handle, CURLOPT_POST, 0 );
		}
		// Always set the headers, even when there are none, so the ones from the last request on this shared handle
		// don't get sent along.
		$requestHeaders = [];
		if ( $useOAuth ) {
			if ( $usePOST ) {
				$requestHeaders = [ self::generateOAuthHeader( 'POST', $url, $keys ) ];
			} else {
				if ( isset( $get ) ) {
					$requestHeaders = [ self::generateOAuthHeader( 'GET', $url . "?$get", $keys ) ];
				} else {
					$requestHeaders = [ self::generateOAuthHeader( 'GET', $url, $keys ) ];
				}
			}
		}
		if ( !empty( $headers ) ) {
			$requestHeaders = $headers;
		}
		curl_setopt( self::$globalCurl_handle, CURLOPT_HTTPHEADER, $requestHeaders );
		global $curlLastHeaders;
		$curlLastHeaders = [];
		$startTime = microtime( true );
		$data = curl_exec( self::$globalCurl_handle );
		$curlData = curl_getinfo( self::$globalCurl_handle );
		$tmpMetrics['aggregation_fields']['rt'] = microtime( true ) - $startTime;
		$tmpMetrics['group_fields']['rc'] = $curlData['http_code'];
		$tmpMetrics['aggregation_fields']['reqs'] = $curlData['request_size'];
		$tmpMetrics['aggregation_fields']['ress'] = $curlData['size_download'];
		$tmpMetrics['group_fields']['host'] = gethostname();
		$tmpMetrics['group_fields']['wiki'] = WIKIPEDIA;
		$tmpMetrics['group_fields']['wid'] = UNIQUEID;
		if ( !( self::$metricsHandler instanceof MetricsDriver ) ) self::loadMetricsHandler();
		self::$metricsHandler->createEntry( microtime( true ), $tmpMetrics );
		$delay = self::retryDelay( $curlData['http_code'], $curlLastHeaders['retry-after'][0] ?? null, $backoff );
		if ( $delay !== null ) return null;
		if ( !empty( $curlData['redirect_url'] ) ) {
			if ( $url == API ) {
				echo "Config Error: The API is located elsewhere.  Updating configuration and terminating!\n";
				$accessibleWikis[WIKIPEDIA]['apiurl'] = $curlData['redirect_url'];
				DB::setConfiguration( 'global', 'systemglobals-allwikis', WIKIPEDIA, $accessibleWikis[WIKIPEDIA] );
				exit( 1 );
			}
			if ( strpos( $url, OAUTH ) !== false ) {
				echo "Config Error: The OAuth module is located elsewhere.  Updating configuration and terminating!\n";
				$piece = str_replace( OAUTH, '', $url );
				$accessibleWikis[WIKIPEDIA]['oauthurl'] = str_replace( $piece, '', $curlData['redirect_url'] );
				DB::setConfiguration( 'global', 'systemglobals-allwikis', WIKIPEDIA, $accessibleWikis[WIKIPEDIA] );
				exit( 1 );
			}
			if ( $url == $accessibleWikis[WIKIPEDIA]['i18nsource'] ) {
				echo "Config Error: The meta wiki is located elsewhere.  Updating configuration and terminating!\n";
				$accessibleWikis[WIKIPEDIA]['i18nsource'] = $curlData['redirect_url'];
				DB::setConfiguration( 'global', 'systemglobals-allwikis', WIKIPEDIA, $accessibleWikis[WIKIPEDIA] );
				exit( 1 );
			}
		}

		return $data;
	}

	/**
	 * Create and setup a global curl handle
	 *
	 * @access    protected
	 * @static
	 * @return void
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	protected static function initGlobalCurlHandle() {
		global $curlLastHeaders;
		self::$globalCurl_handle = curl_init();
		curl_setopt( self::$globalCurl_handle, CURLOPT_USERAGENT, USERAGENT );
		curl_setopt( self::$globalCurl_handle, CURLOPT_MAXCONNECTS, 100 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_MAXREDIRS, 20 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_ENCODING, 'gzip' );
		curl_setopt( self::$globalCurl_handle, CURLOPT_RETURNTRANSFER, 1 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_TIMEOUT, 300 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_CONNECTTIMEOUT, 10 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_FOLLOWLOCATION, 0 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_SSL_VERIFYPEER, true );
		curl_setopt( self::$globalCurl_handle, CURLOPT_SSL_VERIFYHOST, 2 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS );
		curl_setopt( self::$globalCurl_handle, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS );
		curl_setopt( self::$globalCurl_handle, CURLOPT_DNS_CACHE_TIMEOUT, 60 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1 );
		curl_setopt( self::$globalCurl_handle, CURLOPT_HEADERFUNCTION,
			function ( $curl, $header ) use ( &$curlLastHeaders ) {
				$len = strlen( $header );
				$header = explode( ':', $header, 2 );
				if ( count( $header ) < 2 ) // ignore invalid headers
					return $len;
				$curlLastHeaders[strtolower( trim( $header[0] ) )][] = trim( $header[1] );

				return $len;
			}
		);
	}

	/**
	 * Generates a header field to be sent during MW
	 * API BOT Requests
	 *
	 * @param string $method CURL Method being used
	 * @param string $url URL being CURLed to.
	 *
	 * @access    public
	 * @static
	 * @return string Header field
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function generateOAuthHeader( $method, $url, $keys = [] ) {
		if ( !empty( $keys['consumerkey'] ) && !empty( $keys['consumersecret'] ) && !empty( $keys['accesstoken'] ) &&
			!empty( $keys['accesssecret'] ) ) {
			$headerArr = [
				// OAuth information
				'oauth_consumer_key' => $keys['consumerkey'],
				'oauth_token' => $keys['accesstoken'],
				'oauth_version' => '1.0',
				'oauth_nonce' => md5( microtime() . mt_rand() ),
				'oauth_timestamp' => time(),
				// We're using secret key signatures here.
				'oauth_signature_method' => 'HMAC-SHA1',
			];
			$signature =
				@self::generateSignature( $method, $url, $headerArr, $keys['consumersecret'], $keys['accesssecret'] );
		} elseif ( defined( 'CONSUMERKEY' ) && defined( 'ACCESSTOKEN' ) ) {
			$headerArr = [
				// OAuth information
				'oauth_consumer_key' => CONSUMERKEY,
				'oauth_token' => ACCESSTOKEN,
				'oauth_version' => '1.0',
				'oauth_nonce' => md5( microtime() . mt_rand() ),
				'oauth_timestamp' => time(),
				// We're using secret key signatures here.
				'oauth_signature_method' => 'HMAC-SHA1',
			];
			$signature = @self::generateSignature( $method, $url, $headerArr );
		} else return "";
		$headerArr['oauth_signature'] = $signature;
		$header = [];
		foreach ( $headerArr as $k => $v ) {
			$header[] = rawurlencode( $k ) . '="' . rawurlencode( $v ) . '"';
		}
		$header = 'Authorization: OAuth ' . join( ', ', $header );
		unset( $headerArr );

		return $header;
	}

	/**
	 * Signs the OAuth header field
	 *
	 * @param string $method CURL method being used
	 * @param string $url URL being CURLed to
	 * @param array $params parameters of the OAUTH header and the URL parameters
	 *
	 * @access    protected
	 * @static
	 * @return base64 encoded signature
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	protected static function generateSignature( $method, $url, $params = [], $consumerSecret = false,
		$accessSecret = false
	) {
		$parts = parse_url( $url );
		// We need to normalize the endpoint URL
		$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] : 'http';
		$host = isset( $parts['host'] ) ? $parts['host'] : '';
		$port = isset( $parts['port'] ) ? $parts['port'] : ( $scheme == 'https' ? '443' : '80' );
		$path = isset( $parts['path'] ) ? $parts['path'] : '';
		if ( ( $scheme == 'https' && $port != '443' ) ||
			( $scheme == 'http' && $port != '80' )
		) {
			// Only include the port if it's not the default
			$host = "$host:$port";
		}
		// Also the parameters
		$pairs = [];
		parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $query );
		$query += $params;
		unset( $query['oauth_signature'] );
		if ( $query ) {
			$query = array_combine(
			// rawurlencode follows RFC 3986 since PHP 5.3
				array_map( 'rawurlencode', array_keys( $query ) ),
				array_map( 'rawurlencode', array_values( $query ) )
			);
			ksort( $query, SORT_STRING );
			foreach ( $query as $k => $v ) {
				$pairs[] = "$k=$v";
			}
		}
		$toSign = rawurlencode( strtoupper( $method ) ) . '&' .
			rawurlencode( "$scheme://$host$path" ) . '&' .
			rawurlencode( join( '&', $pairs ) );
		if ( $accessSecret && $consumerSecret ) {
			$key = rawurlencode( $consumerSecret ) . '&' . rawurlencode( $accessSecret );
		} else $key = rawurlencode( CONSUMERSECRET ) . '&' . rawurlencode( ACCESSSECRET );

		return base64_encode( hash_hmac( 'sha1', $toSign, $key, true ) );
	}

	/**
	 * Check if a list of pages exist locally
	 *
	 * @access    public
	 * @static
	 *
	 * @param array List of pages to check for
	 *
	 * @return array Whether or not each page exists
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function pagesExist( $pageList ) {
		$returnArray = [];
		if ( empty( $pageList ) ) return $returnArray;
		$sliced = true;
		$pageLists = array_chunk( $pageList, self::getTitlesLimit() );
		do {
			$previousCount = count( $pageList );
			if ( !$sliced ) $pageLists = [ $pageList ];
			foreach ( $pageLists as $subList ) {
				$params = [
					'action' => "query",
					'format' => "json",
					'titles' => implode( '|', $subList )
				];
				$out = http_build_query( $params );
				if ( IAVERBOSE ) echo "Making query: $out\n";
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'query',
						'sact' => '',
						'cm' => "APII::pagesExist()"
					],
					'aggregation_fields' => [
						'batch_size' => count( $subList )
					]
				];
				$data = self::makeHTTPRequest( API, $params, true, true, [], [], $metricsArray );
				$data = json_decode( $data, true );
				if ( isset( $data['error']['code'] ) && $data['error']['code'] == 'toomanyvalues' ) {
					$limit = filter_var( $data['error']['limit'] ?? null, FILTER_VALIDATE_INT,
						[ 'options' => [ 'min_range' => 1 ] ] );
					if ( $limit === false || $limit >= count( $subList ) ) {
						throw new UnexpectedValueException( "Invalid MediaWiki titles limit in toomanyvalues response" );
					}
					$sliced = true;
					$pageLists = array_chunk( $pageList, $limit );
					break;
				}
				if ( empty( $data['query']['pages'] ) || !is_array( $data['query']['pages'] ) ) {
					throw new UnexpectedValueException( "Invalid MediaWiki pages response" );
				}
				foreach ( $data['query']['pages'] as $pageInfo ) {
					if ( !isset( $pageInfo['title'] ) ) continue;
					$pageListID = array_search( $pageInfo['title'], $pageList );
					if ( $pageListID === false ) {
						$normalizedTitles = $data['query']['normalized'] ?? [];
						if ( !is_array( $normalizedTitles ) ) $normalizedTitles = [];
						foreach ( $normalizedTitles as $normalized ) {
							if ( isset( $normalized['from'], $normalized['to'] ) &&
							     $pageInfo['title'] == $normalized['to'] ) {
								$pageListID = array_search( $normalized['from'], $pageList );
								break;
							}
						}
					}
					if ( $pageListID === false ) continue;
					$returnArray[$pageList[$pageListID]] = !isset( $pageInfo['missing'] );
					unset( $pageList[$pageListID] );
				}
				$sliced = false;
			}
			if ( !$sliced && count( $pageList ) == $previousCount ) {
				throw new UnexpectedValueException( "MediaWiki pages response did not resolve any requested titles" );
			}
		} while ( !empty( $pageList ) );

		return $returnArray;
	}

	/**
	 * Get the limit of titles that can be passed in the titles parameter
	 *
	 * @access    public
	 * @static
	 * @return int The number of titles that can be passed without errors
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getTitlesLimit() {
		if ( self::$titlesLimit === false ) {
			$params = [
				'action' => 'paraminfo',
				'modules' => 'query',
				'format' => 'json'
			];
			$get = http_build_query( $params );
			if ( IAVERBOSE ) echo "Making query: $get\n";
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'mediawiki_api',
					'ract' => 'paraminfo',
					'sact' => '',
					'cm' => "APII::getTitlesLimit()"
				],
				'aggregation_fields' => [
				]
			];
			$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
			$data = json_decode( $data, true );
			$parameters = $data['paraminfo']['modules'][0]['parameters'] ?? null;
			if ( !is_array( $parameters ) ) {
				throw new UnexpectedValueException( "Invalid MediaWiki query paraminfo response" );
			}
			foreach ( $parameters as $params ) {
				if ( isset( $params['name'] ) && $params['name'] == "titles" ) {
					$limit = filter_var( $params['limit'] ?? null, FILTER_VALIDATE_INT,
						[ 'options' => [ 'min_range' => 1 ] ] );
					if ( $limit === false ) break;
					self::$titlesLimit = $limit;
					return self::$titlesLimit;
				}
			}
			throw new UnexpectedValueException( "Invalid MediaWiki titles limit in query paraminfo response" );
		}

		return self::$titlesLimit;
	}

	/**
	 * Find out who reverted the text and why
	 *
	 * @param int userID The user ID to look up
	 *
	 * @access    public
	 * @static
	 * @return array User information
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getUser( $userID ) {
		if ( isset( self::$userAPICache[$userID] ) ) return self::$userAPICache[$userID];
		$params = [
			'action' => 'query',
			'list' => 'users',
			'ususerids' => $userID,
			'usprop' => 'groups|rights|registration|editcount|blockinfo|centralids',
			'format' => 'json'
		];
		$get = http_build_query( $params );
		if ( IAVERBOSE ) echo "Making query: $get\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'query',
				'sact' => 'users',
				'cm' => "APII::getUser()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
		$data = json_decode( $data, true );
		self::$userAPICache[$userID] = $data['query']['users'][0];

		return $data['query']['users'][0];
	}

	/**
	 * Determine if a user is blocked sitewide, locally or globally.  A partial block only covers certain pages,
	 * namespaces or actions, and MediaWiki still enforces it on every edit made on the user's behalf.
	 *
	 * @param string $username User to look up
	 *
	 * @access    public
	 * @static
	 * @return bool False only when every block on the user is confirmed to be partial
	 */
	public static function hasSitewideBlock( $username ) {
		$params = [
			'action' => 'query',
			'list' => 'blocks|globalblocks',
			'bkusers' => $username,
			'bkprop' => 'id|flags',
			'bgtargets' => $username,
			'format' => 'json',
			'formatversion' => 2
		];
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'query',
				'sact' => 'blocks|globalblocks',
				'cm' => "APII::hasSitewideBlock()"
			],
			'aggregation_fields' => [
			]
		];
		$data = json_decode( (string)self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray, 3 ),
			true
		);
		// When the blocks can't be looked up, keep treating the user as blocked.
		if ( !isset( $data['query']['blocks'] ) || !is_array( $data['query']['blocks'] ) ) return true;
		// Wikis without global blocking drop that list from the result, which leaves nothing to check there.
		if ( !empty( $data['query']['globalblocks'] ) ) return true;
		// A block the local list doesn't show still applies.
		if ( empty( $data['query']['blocks'] ) ) return true;
		foreach ( $data['query']['blocks'] as $block ) {
			if ( empty( $block['partial'] ) ) return true;
		}

		return false;
	}

	/**
	 * Verify tokens and keys and authenticate as defined user, USERNAME
	 * Uses OAuth
	 *
	 * @access    public
	 * @static
	 * @return bool Successful login
	 *
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function botLogon() {
		echo "Logging on as " . USERNAME . "...";
		$error = "";
		$url = OAUTH . '/identify';
		if ( IAVERBOSE ) echo "Making query: $url\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'oauth',
				'sact' => 'identify',
				'cm' => "APII::botLogon()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( $url, [], true, true, [], [], $metricsArray );
		if ( !$data ) {
			$error = 'Curl error: ' . htmlspecialchars( curl_error( self::$globalCurl_handle ) );
			goto loginerror;
		}
		$err = json_decode( $data );
		if ( is_object( $err ) && isset( $err->error ) && $err->error === 'mwoauthdatastore-access-token-not-found' ) {
			// We're not authorized!
			$error = "Missing authorization or authorization failed";
			goto loginerror;
		}
		// There are three fields in the response
		$fields = explode( '.', $data );
		if ( count( $fields ) !== 3 ) {
			$error = 'Invalid identify response: ' . htmlspecialchars( $data );
			goto loginerror;
		}
		// Validate the header. MWOAuth always returns alg "HS256".
		$header = base64_decode( strtr( $fields[0], '-_', '+/' ), true );
		if ( $header !== false ) {
			$header = json_decode( $header );
		}
		if ( !is_object( $header ) || $header->typ !== 'JWT' || $header->alg !== 'HS256' ) {
			$error = 'Invalid header in identify response: ' . htmlspecialchars( $data );
			goto loginerror;
		}
		// Verify the signature
		$sig = base64_decode( strtr( $fields[2], '-_', '+/' ), true );
		$check = hash_hmac( 'sha256', $fields[0] . '.' . $fields[1], CONSUMERSECRET, true );
		if ( $sig !== $check ) {
			$error = 'JWT signature validation failed: ' . htmlspecialchars( $data );
			goto loginerror;
		}
		// Decode the payload
		$payload = base64_decode( strtr( $fields[1], '-_', '+/' ), true );
		if ( $payload !== false ) {
			$payload = json_decode( $payload );
		}
		if ( !is_object( $payload ) ) {
			$error = 'Invalid payload in identify response: ' . htmlspecialchars( $data );
			goto loginerror;
		}
		if ( USERNAME == $payload->username ) {
			echo "Success!!\n\n";

			return true;
		} else {
			loginerror:
			echo "Failed!!\n";
			if ( !empty( $error ) ) {
				echo "ERROR: $error\n";
			} else echo "ERROR: The bot logged into the wrong username.\n";

			return false;
		}
	}

	/**
	 * Fetches the wiki configuration values.
	 *
	 * @access    Public
	 * @static
	 * @return array Loaded configuration from on wiki.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function fetchConfiguration( &$isDefined = false, $getCiteDefinitions = true, $force = false ) {
		$config = self::getDefaultConfiguration();
		$configDB = DB::getConfiguration( WIKIPEDIA, "wikiconfig" );
		$archiveTemplates = CiteMap::getMaps( WIKIPEDIA, $force, 'archive' );
		if ( $getCiteDefinitions === true ) {
			$tmp = CiteMap::getMaps( WIKIPEDIA, $force );
			foreach ( $tmp as $key => $object ) {
				if ( is_null( $object ) ) continue;
				if ( !$object->isDisabled() ) $templateList[] = "{{{$key}}}";
			}
			unset( $tmp );
		}
		if ( isset( $configDB['deadlink_tags_data'] ) && !( $configDB['deadlink_tags_data'] instanceof CiteMap ) ) {
			$configDB['deadlink_tags_data'] = CiteMap::getMaps( WIKIPEDIA, $force, 'dead' );
		}
		$configDB['archive_tags'] = [];
		$configDB['sarchive_tags'] = [];
		$configDB['aarchive_tags'] = [];
		foreach ( $archiveTemplates as $name => $template ) {
			$name = str_replace( " ", "_", $name );
			$configDB['all_archives'][$name] = $template;
			if ( isset( $configDB["darchive_$name"] ) ) {
				$configDB['using_archives'][] = $name;
				$configDB['archive_tags'] = array_merge( $configDB['archive_tags'], $configDB["darchive_$name"] );
				if ( $template['templatebehavior'] == 'swallow' ) {
					$configDB['sarchive_tags'] = array_merge( $configDB['sarchive_tags'], $configDB["darchive_$name"] );
				} else {
					$configDB['aarchive_tags'] = array_merge( $configDB['aarchive_tags'], $configDB["darchive_$name"] );
				}
			}
		}
		if ( !isset( $configDB['deprecated_archives'] ) ) {
			$configDB['deprecated_archives'] = [];
		}
		$isDefined = empty( self::getMissingConfiguration( $configDB ) );
		foreach ( $config as $name => $defaultValue ) {
			if ( !isset( $configDB[$name] ) ) $configDB[$name] = $config[$name];
		}
		$config = $configDB;
		// Wikis on farms that already save new links to the Wayback Machine never submit live links themselves.
		if ( defined( 'FARMAUTOARCHIVES' ) && FARMAUTOARCHIVES ) $config['archive_alive'] = 0;
		self::$rateLimit = $config['rate_limit'];
		if ( (float)self::$rateLimit == 0 ) self::$rateLimit = false;
		if ( isset( $templateList ) ) {
			$config['citation_tags'] = $templateList;
		} else $config['citation_tags'] = [];

		return $config;
	}

	/**
	 * The bot's built-in value for each wiki setting.  Every key here, except those
	 * optionalConfigurationKeys() lists, has to be stored for a wiki before the bot runs on it.
	 *
	 * @return array
	 */
	public static function getDefaultConfiguration() {
		return [
			'link_scan' => 0,
			'dead_only' => 2,
			'tag_override' => 1,
			'page_scan' => 0,
			'archive_by_accessdate' => 1,
			'touch_archive' => 0,
			'notify_on_talk' => 1,
			'notify_on_talk_only' => 0,
			'notify_error_on_talk' => 1,
			'tag_only' => 0,
			'talk_message_header' => "Links modified on main page",
			'talk_message' => "Please review the links modified on the main page...",
			'talk_message_header_talk_only' => "Links needing modification on main page",
			'talk_message_talk_only' => "Please review and fix the links I found needing fixing...",
			'talk_error_message' => "There were problems archiving a few links on the page.",
			'talk_error_message_header' => "Notification of problematic links",
			'talk_message_verbose' => 0,
			'deadlink_tags' => [],
			'dateformat' => [],
			'templatebehavior' => "append",
			'ignore_tags' => [ "{{cbignore}}" ],
			'talk_only_tags' => [ "{{cbtalkonly}}" ],
			'no_talk_tags' => [ "{{cbnotalk}}" ],
			'inlang_tags' => [ "{{in lang}}" ],
			'ref_bounds' => [],
			'paywall_tags' => [],
			'archive_tags' => [],
			'sarchive_tags' => [],
			'aarchive_tags' => [],
			'notify_domains' => [],
			'verify_dead' => 1,
			'archive_alive' => 1,
			'convert_archives' => 1,
			'convert_archives_encoding' => 1,
			'leave_archive_urls' => 0,
			'convert_to_cites' => 1,
			'mladdarchivetalkonly' => "{link}->{newarchive}",
			'mltaggedtalkonly' => "{link}",
			'mltagremovedtalkonly' => "{link}",
			'mladdarchive' => "{link}->{newarchive}",
			'mlmodifyarchive' => "{link}->{newarchive}<--{oldarchive}",
			'mlfix' => "{link}",
			'mltagged' => "{link}",
			'mltagremoved' => "{link}",
			'mldefault' => "{link}",
			'plerror' => "{problem}: {error}",
			'maineditsummary' => "Fixing dead links",
			'errortalkeditsummary' => "Errors encountered during archiving",
			'talkeditsummary' => "Links have been altered",
			'tag_cites' => 1,
			'rate_limit' => false
		];
	}

	/**
	 * The wiki settings named in getDefaultConfiguration() that a wiki does not have to store.
	 * fetchConfiguration() builds the three archive tag lists itself, from the archive templates.
	 * Settings added after wikis were set up are listed too, so they fall back to their default instead of
	 * making every wiki count as not set up.
	 *
	 * @return array
	 */
	public static function optionalConfigurationKeys() {
		return [ 'ref_bounds', 'rate_limit', 'archive_tags', 'sarchive_tags', 'aarchive_tags', 'leave_archive_urls' ];
	}

	/**
	 * The settings a wiki still has to store before the bot will run on it.
	 *
	 * @param array $configDB The wiki's stored settings, as DB::getConfiguration() returns them.
	 *
	 * @return array Names of the missing settings; empty when the wiki is set up.
	 */
	public static function getMissingConfiguration( $configDB ) {
		$missing = [];
		foreach ( self::getDefaultConfiguration() as $name => $defaultValue ) {
			if ( !isset( $configDB[$name] ) && !in_array( $name, self::optionalConfigurationKeys() ) ) {
				$missing[] = $name;
			}
		}

		return $missing;
	}

	public static function isWikiClosed( $wiki ) {
		$matrix = self::getSiteMatrix( $wiki );

		return isset( $matrix['closed'] );
	}

	public static function getSiteMatrix( $wikiCode ) {
		$params = [
			'action' => 'sitematrix',
			'format' => 'json',
			'smtype' => 'language|special',
			'smstate' => 'all',
			'smlangprop' => 'code|name|site|dir|localname',
			'smsiteprop' => 'url|dbname|code|sitename|lang',
			'smlimit' => 'max'
		];
		do {
			$get = http_build_query( $params );
			if ( IAVERBOSE ) echo "Making query: $get\n";
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'mediawiki_api',
					'ract' => 'sitematrix',
					'sact' => 'language|special',
					'cm' => "APII::getSiteMatrix()"
				],
				'aggregation_fields' => [
				]
			];
			$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray, 1 );
			if ( !is_string( $data ) ) return false;
			$data = json_decode( $data, true );
			if ( ( $data['error']['code'] ?? '' ) == 'badvalue' ) {
				return false;
			}
			if ( empty( $data['sitematrix'] ) || !is_array( $data['sitematrix'] ) ) return false;
			$siteMatrix = $data['sitematrix'];
			foreach ( $siteMatrix as $tid => $siteData ) {
				if ( is_int( $tid ) ) $sites = $siteData['site'] ?? [];
				elseif ( $tid === 'specials' ) $sites = $siteData;
				else continue;
				if ( !is_array( $sites ) ) continue;
				foreach ( $sites as $site ) {
					if ( isset( $site['dbname'] ) && $site['dbname'] == $wikiCode ) return $site;
				}
			}
			$continuation = $data['continue'] ?? ( $data['query-continue']['sitematrix'] ?? false );
			if ( is_array( $continuation ) && isset( $continuation['smcontinue'] ) ) {
				$params = array_replace( $params, $continuation );
			} else {
				$continuation = false;
			}
		} while ( $continuation !== false );

		return false;
	}

	/**
	 * Fetches the final redirect location of a redirecting page.
	 *
	 * @param string $pageTitle The title of the page to follow, including the namespace
	 *
	 * @access    Public
	 * @static
	 * @return string Final page destination or false on failure
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getRedirectRoot( $pageTitle ) {
		if ( isset( self::$redirects[$pageTitle] ) ) return self::$redirects[$pageTitle];
		$params = [
			'action' => "query",
			'format' => "json",
			'redirects' => "1",
			'titles' => $pageTitle
		];
		$get = http_build_query( $params );
		if ( IAVERBOSE ) echo "Making query: $get\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'query',
				'sact' => '',
				'cm' => "APII::getRedirectRoot()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
		$data = json_decode( $data, true );
		$endTarget = $pageTitle;
		if ( !empty( $data['query']['normalized'] ) ) {
			foreach ( $data['query']['normalized'] as $redirect ) {
				if ( $redirect['from'] == $endTarget ) $endTarget = $redirect['to'];
			}
		}
		if ( !empty( $data['query']['redirects'] ) ) {
			foreach ( $data['query']['redirects'] as $redirect ) {
				if ( $redirect['from'] == $endTarget ) $endTarget = $redirect['to'];
			}
		}
		if ( !self::$redirects ) self::$redirects = [];
		self::$redirects[$pageTitle] = $endTarget;

		return $endTarget;
	}

	private static function decodeCitoidMap( $text ) {
		if ( !is_string( $text ) ) return [];
		$map = json_decode( $text, true );
		if ( !is_array( $map ) ) return [];
		return array_filter( $map, static function ( $name ) {
			return is_string( $name ) && trim( $name, " {}\t\r\n" ) !== '';
		} );
	}

	/**
	 * Fetches the onwiki citoid JSON values.
	 *
	 * @access    Public
	 * @static
	 * @return array Fetched citoid and respective template data from the wiki.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function retrieveCitoidDefinitions() {
		$returnArray = [];
		$citoidMapTypes = self::getPageText( "MediaWiki:Citoid-template-type-map.json" );
		$citoidMapTypes = self::decodeCitoidMap( $citoidMapTypes );
		if ( $citoidMapTypes ) {
			$returnArray['mapped_templates'] = $citoidMapTypes;
			$returnArray['unique_templates'] = array_unique( $citoidMapTypes, SORT_REGULAR );
			$templateData = self::getTemplateData( $returnArray['unique_templates'] );
			foreach ( $returnArray['unique_templates'] as $cite ) {
				if ( !empty( $templateData[$cite] ) ) $returnArray['template_data'][$cite] = $templateData[$cite];
			}
		}

		return $returnArray;
	}

	/**
	 * Fetches the templatedata JSON values.
	 *
	 * @access    Public
	 * @static
	 * @return array Fetched template data from the wiki.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getTemplateData( $templates, $force = false ) {
		$returnArray = [];
		$toLookup = [];
		foreach ( $templates as $tid => $template ) {
			$ttemplates[$tid] = trim( $template, "{}" );
			if ( !isset( self::$cachedTemplateData[self::getTemplateNamespaceName() . ":{$ttemplates[$tid]}"] ) ||
				$force ||
				time() - self::$cachedTemplateData[self::getTemplateNamespaceName() . ":{$ttemplates[$tid]}"][1] >
				3600 )
				if ( !in_array( self::getTemplateNamespaceName() . ":{$ttemplates[$tid]}", $toLookup ) ) $toLookup[] =
					self::getTemplateNamespaceName() . ":{$ttemplates[$tid]}";
		}
		while ( !empty( $toLookup ) ) {
			$batch = isset( $limit ) ? array_slice( $toLookup, 0, $limit ) : $toLookup;
			$params = [
				'action' => "templatedata",
				'format' => "json",
				'includeMissingTitles' => "1",
				'lang' => "en",
				'redirects' => "1",
				'titles' => implode( '|', $batch )
			];
			$get = http_build_query( $params );
			if ( IAVERBOSE ) echo "Making query: $get\n";
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'mediawiki_api',
					'ract' => 'templatedata',
					'sact' => '',
					'cm' => "APII::getTemplateData()"
				],
				'aggregation_fields' => [
				]
			];
			$data = self::makeHTTPRequest( API, $params, true, true, [], [], $metricsArray );
			$data = json_decode( $data, true );
			if ( !empty( $data['error']['code'] ) && $data['error']['code'] == "toomanyvalues" ) {
				$limit = $data['error']['limit'];
				$batch = array_slice( $toLookup, 0, $limit );
				continue;
			}
			if ( !empty( $data['error']['code'] ) && $data['error']['code'] == "templatedata-corrupt" ) {
				if ( count( $batch ) == 1 ) {
					self::$cachedTemplateData[$batch[0]] = [ false, time() ];
					unset( $toLookup[array_search( $batch[0], $toLookup )] );
					continue;
				}
				$limit = 1;
				continue;
			}
			if ( !empty( $data['pages'] ) ) {
				foreach ( $data['pages'] as $pageData ) {
					if ( isset( $pageData['missing'] ) ) self::$cachedTemplateData[$pageData['title']][0] = false;
					else self::$cachedTemplateData[$pageData['title']][0] = $pageData;
					self::$cachedTemplateData[$pageData['title']][1] = time();
				}
			} else {
				foreach ( $batch as $tid => $template ) {
					self::$cachedTemplateData[$template][0] = false;
					self::$cachedTemplateData[$template][1] = time();
				}
			}
			if ( !isset( $data['normalized'] ) ) $data['normalized'] = [];
			if ( !isset( $data['redirects'] ) ) $data['redirects'] = [];
			foreach ( $data['normalized'] as $normed ) {
				self::$cachedTemplateData[$normed['from']] =
					self::$cachedTemplateData[$normed['to']] ?? [ false, time() ];
			}
			foreach ( $data['redirects'] as $normed ) {
				self::$cachedTemplateData[$normed['from']] = [ false, time() ];
			}
			foreach ( $batch as $template ) {
				if ( !isset( self::$cachedTemplateData[$template] ) )
					self::$cachedTemplateData[$template] = [ false, time() ];
				unset( $toLookup[array_search( $template, $toLookup )] );
			}
			if ( empty( $data['pages'] ) ) break;
		}
		foreach ( $templates as $tid => $template ) {
			$returnArray[$template] =
				self::$cachedTemplateData[self::getTemplateNamespaceName() . ":{$ttemplates[$tid]}"][0];
		}

		return $returnArray;
	}

	/**
	 * Get name of Template namespace
	 *
	 * @access    public
	 * @static
	 * @return string The name of the Template namespace
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getTemplateNamespaceName() {
		return self::getNamespaceName( 10 );
	}

	/**
	 * Get name of a namespace
	 *
	 * @access    public
	 * @static
	 * @return string The name of the Template namespace
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getNamespaceName( $namespace ) {
		if ( self::$namespaces === false ) {
			$params = [
				'action' => 'query',
				'meta' => 'siteinfo',
				'format' => 'json',
				'siprop' => 'namespaces|general'
			];
			$get = http_build_query( $params );
			if ( IAVERBOSE ) echo "Making query: $get\n";
			$tried = 0;
			do {
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'query',
						'sact' => 'siteinfo',
						'cm' => "APII::getNamespaceName()"
					],
					'aggregation_fields' => [
					]
				];
				$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
				$data = json_decode( $data, true );
				$tried++;
			} while ( empty( $data['query']['namespaces'] ) && $tried < 10 );
			if ( empty( $data['query']['namespaces'] ) ) return false;
			self::$namespaces = $data['query']['namespaces'];
			if ( !empty( $data['query']['general'] ) ) self::$siteGeneral = $data['query']['general'];
		}
		if ( isset( self::$namespaces[$namespace] ) ) {
			return self::$namespaces[$namespace]['*'];
		} else return false;
	}

	/**
	 * Determine if a URL points to a script page (index.php, api.php, ...) or a special page of the wiki being edited.
	 * These are live tools, histories and diffs, not sources, so there is nothing to check or archive.
	 * Everything is derived from the wiki's own site information.
	 *
	 * @param string $url URL to test
	 *
	 * @access    public
	 * @static
	 * @return bool True if the URL is one of the wiki's own tool pages
	 */
	public static function isWikiToolURL( $url ) {
		// Loading the namespaces also loads the general site information.
		if ( self::getNamespaceName( -1 ) === false || empty( self::$siteGeneral['server'] ) ) return false;
		$server = self::$siteGeneral['server'];
		if ( strpos( $server, '//' ) === 0 ) $server = "https:$server";
		$wikiHost = parse_url( $server, PHP_URL_HOST );
		$parts = parse_url( $url );
		if ( empty( $wikiHost ) || empty( $parts['host'] ) ||
			strcasecmp( rtrim( $parts['host'], '.' ), $wikiHost ) !== 0 ) return false;
		$path = rawurldecode( $parts['path'] ?? '' );
		$scriptPath = rtrim( self::$siteGeneral['scriptpath'] ?? '', '/' );
		if ( preg_match( '~^' . preg_quote( $scriptPath, '~' ) . '/[^/]+\.php(?:/|$)~i', $path ) ) return true;
		$articlePrefix = explode( '$1', self::$siteGeneral['articlepath'] ?? '' )[0];
		if ( $articlePrefix === '' || strpos( $path, $articlePrefix ) !== 0 ) return false;
		$title = str_replace( '_', ' ', substr( $path, strlen( $articlePrefix ) ) );
		foreach ( [ self::$namespaces[-1]['*'] ?? '', self::$namespaces[-1]['canonical'] ?? '' ] as $special ) {
			if ( $special !== '' && stripos( $title, str_replace( '_', ' ', $special ) . ':' ) === 0 ) return true;
		}

		return false;
	}

	/**
	 * Get name of Module namespace
	 *
	 * @access    public
	 * @static
	 * @return string The name of the Module namespace
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getModuleNamespaceName() {
		return self::getNamespaceName( 828 );
	}

	/**
	 * Retrieves a batch of articles from Wikipedia
	 *
	 * @param int $limit How many articles to return in a batch
	 * @param array $resume Where to resume in the batch retrieval process
	 * @param int $namespace Which namespace the bot should operate in
	 *
	 * @access    public
	 * @static
	 * @return array A list of pages with respective page IDs.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getAllArticles( $limit, array $resume, $namespace = 0 ) {
		$returnArray = [];
		$seen = [];
		while ( true ) {
			$params = [
				'action' => 'query',
				'list' => 'allpages',
				'format' => 'json',
				'apnamespace' => $namespace,
				'apfilterredir' => 'nonredirects',
				'aplimit' => $limit - count( $returnArray )
			];
			if ( defined( 'APPREFIX' ) ) $params['apprefix'] = APPREFIX;
			$params = array_merge( $params, $resume );
			$get = http_build_query( $params );
			if ( IAVERBOSE ) echo "Making query: $get\n";
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'mediawiki_api',
					'ract' => 'query',
					'sact' => 'allpages',
					'cm' => "APII::getAllArticles()"
				],
				'aggregation_fields' => [
				]
			];
			$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
			$data = json_decode( $data, true );
			if ( !is_array( $data['query']['allpages'] ?? null ) ) return false;
			$returnArray = array_merge( $returnArray, $data['query']['allpages'] );
			if ( isset( $data['continue'] ) ) {
				if ( !self::advanceContinuation( $resume, $data['continue'], $seen ) ) return false;
			} else {
				$resume = [];
				break;
			}
			if ( $limit <= count( $returnArray ) ) break;
		}

		return [ $returnArray, $resume ];
	}

	private static function advanceContinuation( &$resume, $next, &$seen ) {
		if ( !is_array( $next ) || !$next || count( $seen ) >= 10000 ) return false;
		foreach ( $next as $value ) {
			if ( !is_scalar( $value ) ) return false;
		}
		ksort( $next );
		$key = json_encode( $next );
		if ( $key === false || isset( $seen[$key] ) || $resume == $next ) return false;
		$seen[$key] = true;
		$resume = $next;
		return true;
	}

	/**
	 * Edit a page on Wikipedia
	 *
	 * @param string $page Page name of page to edit
	 * @param string $text Content of edit to post to the page
	 * @param string $summary Edit summary to print for the revision
	 * @param bool $minor Mark as a minor edit
	 * @param string $timestamp Timestamp to check for edit conflicts
	 * @param bool $bot Mark as a bot edit
	 * @param mixed $section Edit a specific section or create a "new" section
	 * @param string $title Title of new section being created
	 * @param string $error Error message passback, if error occurred.
	 * @param array $keys Pass custom keys to make the edit from a different account
	 * @param int|false $pageid Page ID to edit instead of the supplied title
	 * @param int|false $baserevid Revision ID of the content used to build this edit
	 *
	 * @access    public
	 * @static
	 * @return mixed Revid if successful, else false
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 */
	public static function edit( $page, $text, $summary, $minor = false, $timestamp = false, $bot = true,
		$section = false, $title = "", &$error = null, $keys = [], $pageid = false, $baserevid = false
	) {
		if ( $baserevid !== false ) {
			$baserevid = filter_var( $baserevid, FILTER_VALIDATE_INT,
				[ 'options' => [ 'min_range' => 1 ] ] );
			if ( $baserevid === false ) throw new InvalidArgumentException( "Base revision ID must be a positive integer." );
		}
		// A CAPTCHA answer goes with this edit only, even if the edit is never sent.
		$captchaAnswer = self::$captchaAnswer;
		self::$captchaAnswer = null;
		self::$lastEditCaptcha = null;
		if ( TESTMODE ) {
			echo $text;

			return false;
		}
		if ( !self::isEnabled() || DISABLEEDITS === true ) {
			$error = "BOT IS DISABLED";
			echo "ERROR: BOT IS DISABLED!!\n";

			return false;
		}
		if ( NOBOTS === true && self::nobots( $text ) ) {
			$error = "RESTRICTED BY NOBOTS";
			echo "ERROR: RESTRICTED BY NOBOTS!!\n";
			DB::logEditFailure( $page, $text, $error );

			return false;
		}
		$summary .= " #IABot (v" . VERSION . ")";
		if ( defined( "REQUESTEDBY" ) ) {
			global $jobID;
			$summary .= " ([[User:" . REQUESTEDBY . "|" . REQUESTEDBY . "]]";
			if ( !empty( $jobID ) ) $summary .= " - $jobID";
			$summary .= ")";
		}
		// Enforce set rate limits
		if ( !empty( self::$lastEdits ) ) {
			if ( self::$rateLimit !== false ) {
				do {
					$rate = explode( " per ", self::$rateLimit );
					$number = (float)$rate[0];
					$period = $rate[1];
					$expired = strtotime( "-1 $period" );
					$numberLastEdits = 0;
					unset( $sleepPeriod, $lastTime );
					foreach ( self::$lastEdits as $time => $revIDs ) {
						if ( !isset( $sleepPeriod ) && isset( $lastTime ) ) $sleepPeriod = $lastTime - $expired;
						if ( $time < $expired ) {
							unset( self::$lastEdits[$time] );
						} else $numberLastEdits += count( $revIDs );
						$lastTime = $time;
					}
					if ( !isset( $sleepPeriod ) && isset( $lastTime ) ) $sleepPeriod = $lastTime - $expired;
					if ( $numberLastEdits >= $number ) {
						echo "RATE LIMIT: Sleeping for $sleepPeriod second(s)...\n";
						// The period is negative when the oldest edit has just expired.  Then count again right away.
						sleep( max( 0, $sleepPeriod ) );
					}
				} while ( $numberLastEdits >= $number );
			} else {
				self::$lastEdits = [];
			}
		}
		if ( preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text ) ) {
			$error = "generated edit contains invalid control characters";
			echo "EDIT ERROR: The generated edit contains invalid control characters.\n";
			DB::logEditFailure( $page, $text, $error );

			return false;
		}
		$text = UtfNormal\Validator::cleanUp( $text );
		$post = [
			'action' => 'edit', 'text' => $text, 'format' => 'json', 'summary' => $summary,
			'md5' => md5( $text ), 'maxlag' => '5'
		];
		if ( $pageid === false ) $post['title'] = $page;
		else $post['pageid'] = $pageid;
		if ( $minor ) {
			$post['minor'] = 'yes';
		} else {
			$post['notminor'] = 'yes';
		}
		if ( $baserevid !== false ) $post['baserevid'] = $baserevid;
		elseif ( $timestamp ) $post['basetimestamp'] = $timestamp;
		if ( $timestamp ) {
			$post['starttimestamp'] = $timestamp;
		}
		if ( $bot ) {
			$post['bot'] = 'yes';
		}
		if ( is_array( $captchaAnswer ) && isset( $captchaAnswer['id'], $captchaAnswer['word'] ) ) {
			$post['captchaid'] = (string)$captchaAnswer['id'];
			$post['captchaword'] = (string)$captchaAnswer['word'];
		}
		if ( $section == "new" ) {
			$post['section'] = "new";
			$post['sectiontitle'] = $title;
			$post['redirect'] = "yes";
		} elseif ( $section == "append" ) {
			$post['appendtext'] = $text;
			$post['redirect'] = "yes";
		}
		$params = [
			'action' => 'query',
			'meta' => 'tokens',
			'format' => 'json'
		];
		$get = http_build_query( $params );
		if ( IAVERBOSE ) echo "Making query: $get\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'query',
				'sact' => 'tokens',
				'cm' => "APII::edit()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( API, $params, false, true, $keys, [], $metricsArray );
		$data = json_decode( $data, true );
		$post['token'] = $data['query']['tokens']['csrftoken'] ?? null;
		repeatEditRequest:
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'edit',
				'sact' => '',
				'cm' => "APII::edit()"
			],
			'aggregation_fields' => [
			]
		];
		$data2 = self::makeHTTPRequest( API, $post, true, true, $keys, [], $metricsArray );
		if ( IAVERBOSE ) echo "Posting to: " . API . "\n";
		$data = json_decode( $data2, true );
		if ( isset( $data['edit'] ) && $data['edit']['result'] == "Success" && !isset( $data['edit']['nochange'] ) ) {
			if ( self::$rateLimit !== false ) {
				self::$lastEdits[time()][] = $data['edit']['newrevid'];
			}

			return $data['edit']['newrevid'];
		} elseif ( isset( $data['error']['code'] ) ) {
			$error = "{$data['error']['code']}: ";
			if ( $data['error']['code'] == "spamblacklist" &&
			     !empty( $data['error']['spamblacklist']['matches'] ) &&
			     is_array( $data['error']['spamblacklist']['matches'] ) ) {
				$matches = array_filter( $data['error']['spamblacklist']['matches'], 'is_string' );
				if ( !empty( $matches ) ) $error .= "Blocked link(s): " . implode( ", ", $matches ) . ". ";
			}
			$error .= $data['error']['info'];
			echo "EDIT ERROR: $error\n";
			DB::logEditFailure( $page, $text, $error );
			if ( $data['error']['code'] == "maxlag" ) {
				sleep( 5 );
				goto repeatEditRequest;
			}
			print_r( $data );
			echo "Response: $data2\n";

			return false;
		} elseif ( isset( $data['edit'] ) && isset( $data['edit']['nochange'] ) ) {
			$error = "article remained unchanged";
			echo "EDIT ERROR: The article remained unchanged!!\n";
			DB::logEditFailure( $page, $text, $error );

			return false;
		} elseif ( isset( $data['edit'] ) && isset( $data['edit']['spamblacklist'] ) ) {
			$error = "triggered blacklist: " . $data['edit']['spamblacklist'];
			echo "EDIT ERROR: Triggered the spam blacklist: {$data['edit']['spamblacklist']}\n";
			DB::logEditFailure( $page, $text, $error );

			return false;
		} elseif ( isset( $data['edit']['captcha'] ) ) {
			// Keep what the wiki asked for, so a person running the bot from the interface can answer it.
			self::$lastEditCaptcha = is_array( $data['edit']['captcha'] ) ? $data['edit']['captcha'] : null;
			$error = "Need CAPTCHA: This edit requires a CAPTCHA input which is not supported.";
			echo "EDIT ERROR: The edit was unsuccessful because a CAPTCHA is required for this edit.\n";
			DB::logEditFailure( $page, $text, $error );

			return false;
		} elseif ( isset( $data['edit'] ) && $data['edit']['result'] != "Success"
		) {
			$error = "";
			if ( isset( $data['edit']['code'] ) ) $error .= $data['edit']['code'];
			if ( isset( $data['edit']['info'] ) ) {
				if ( !empty( $error ) ) {
					$error .= ": " . $data['edit']['info'];
				} else $error .= $data['edit']['info'];
			}
			if ( empty( $error ) ) {
				$error = "unknown error";
				echo "EDIT ERROR: The edit was unsuccessful for some unknown reason!\n";
			} else {
				echo "EDIT ERROR: $error\n";
			}
			print_r( $data );
			echo "Response: $data2\n";
			DB::logEditFailure( $page, $text, $error );

			return false;
		} else {
			$error = "bad response";
			echo "EDIT ERROR: Received a bad response from the API.\nResponse: $data2\n";
			DB::logEditFailure( $page, $text, $error );

			return false;
		}
	}

	/**
	 * Describe the CAPTCHA the wiki asked for on the last edit, so a person can answer it through the interface.
	 * Only a CAPTCHA with an ID and either an image on the wiki or a written question can be passed on.  Others,
	 * such as hCaptcha, only work on the wiki itself.
	 *
	 * @access public
	 * @static
	 * @return array|false 'id', 'type', and either 'url' of the image or 'question'.  False if it can't be passed on.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getEditCaptchaChallenge() {
		$captcha = self::$lastEditCaptcha;
		if ( !is_array( $captcha ) || !isset( $captcha['id'] ) || !is_scalar( $captcha['id'] ) ) return false;
		$id = (string)$captcha['id'];
		if ( !self::isValidCaptchaID( $id ) ) return false;
		$challenge = [ 'id' => $id, 'type' => ( isset( $captcha['type'] ) && is_string( $captcha['type'] ) ) ?
			$captcha['type'] : '' ];
		$wiki = parse_url( API );
		if ( !empty( $captcha['url'] ) && is_string( $captcha['url'] ) ) {
			if ( preg_match( '~^/(?!/)~', $captcha['url'] ) ) {
				// The wiki gives a path on itself.
				$challenge['url'] = $wiki['scheme'] . '://' . $wiki['host'] .
				                    ( isset( $wiki['port'] ) ? ':' . $wiki['port'] : '' ) . $captcha['url'];
			} elseif ( preg_match( '~^https?://~i', $captcha['url'] ) &&
			           strcasecmp( (string)parse_url( $captcha['url'], PHP_URL_HOST ), $wiki['host'] ) === 0 ) {
				$challenge['url'] = $captcha['url'];
			} else return false;
		} elseif ( isset( $captcha['question'] ) && is_string( $captcha['question'] ) ) {
			// A question can contain HTML.  Only its text is passed on.
			$question = trim( html_entity_decode( strip_tags( $captcha['question'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( $question === '' ) return false;
			$challenge['question'] = $question;
		} else return false;

		return $challenge;
	}

	/**
	 * Check that a CAPTCHA ID has the form the wiki gives them, before it's put into a form or sent back.
	 *
	 * @param string $id The CAPTCHA ID
	 *
	 * @access public
	 * @static
	 * @return bool
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function isValidCaptchaID( $id ) {
		return is_string( $id ) && preg_match( '/^[\w.\-]{1,128}$/', $id ) === 1;
	}

	/**
	 * Checks if the bot is enabled
	 *
	 * @access    protected
	 * @static
	 * @return bool Whether bot is enabled on the runpage.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function isEnabled() {
		if ( RUNPAGE === true ) {
			$runpage = DB::getConfiguration( WIKIPEDIA, "wikiconfig", "runpage" );
			if ( $runpage == "enable" ) {
				return true;
			} else return false;
		}
		if ( RUNPAGE === false ) return true;
	}

	/**
	 * Check if the bot is being repelled from a nobots template
	 *
	 * @param string $text Page text to check.
	 *
	 * @access    protected
	 * @static
	 * @return bool Whether it should follow nobots exception.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	protected static function nobots( $text ) {
		if ( strpos( $text, "{{nobots}}" ) !== false ) return true;
		if ( strpos( $text, "{{bots}}" ) !== false ) return false;
		if ( preg_match( '/\{\{bots\s*\|\s*allow\s*=\s*(.*?)\s*\}\}/i', $text, $allow ) ) {
			if ( $allow[1] == "all" ) return false;
			if ( $allow[1] == "none" ) return true;
			$allow = array_map( 'trim', explode( ',', $allow[1] ) );
			if ( !is_null( USERNAME ) && in_array( trim( USERNAME ), $allow ) ) {
				return false;
			}

			return true;
		}
		if ( preg_match( '/\{\{(no)?bots\s*\|\s*deny\s*=\s*(.*?)\s*\}\}/i', $text, $deny ) ) {
			if ( $deny[2] == "all" ) return true;
			if ( $deny[2] == "none" ) return false;
			$allow = array_map( 'trim', explode( ',', $deny[2] ) );
			if ( ( !is_null( USERNAME ) && in_array( trim( USERNAME ), $allow ) ) ||
				( !is_null( TASKNAME ) && in_array( trim( TASKNAME ), $allow ) )
			) {
				return true;
			}

			return false;
		}

		return false;
	}

	/**
	 * Get a batch of articles with confirmed dead links
	 *
	 * @param string $titles A list of dead link titles separate with a pipe (|)
	 * @param int $limit How big of a batch to return
	 * @param array $resume Where to resume in the batch retrieval process
	 *
	 * @access    public
	 * @static
	 * @return array A list of pages with respective page IDs.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getTaggedArticles( &$titles, $limit, array $resume ) {
		$returnArray = [];
		foreach ( array_chunk( $titles, self::getTitlesLimit(), true ) as $cutTitles ) {
			$seen = [];
			while ( true ) {
				$params = [
					'action' => 'query',
					'prop' => 'transcludedin',
					'format' => 'json',
					'tinamespace' => 0,
					'tilimit' => $limit - count( $returnArray ),
					'titles' => implode( '|', $cutTitles )
				];
				$params = array_merge( $params, $resume );
				$get = http_build_query( $params );
				if ( IAVERBOSE ) echo "Making query: $get\n";
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'query',
						'sact' => 'transcludedin',
						'cm' => "APII::getTaggedArticles()"
					],
					'aggregation_fields' => [
					]
				];
				$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
				$data = json_decode( $data, true );
				if ( !is_array( $data['query']['pages'] ?? null ) ) return false;
				if ( !empty( $data['query']['pages'] ) ) {
					foreach ( $data['query']['pages'] as $template ) {
						if ( isset( $template['transcludedin'] ) ) {
							$returnArray =
								array_merge( $returnArray, $template['transcludedin'] );
						}
					}
				}
				if ( isset( $data['continue'] ) ) {
					if ( !self::advanceContinuation( $resume, $data['continue'], $seen ) ) return false;
				} else {
					$resume = [];
					$titles = array_slice( $titles, self::getTitlesLimit() );
					break;
				}
				if ( $limit <= count( $returnArray ) ) break;
			}
		}

		return [ $returnArray, $resume ];
	}

	/**
	 * Get a batch of articles from a category and its sub categories
	 *
	 * @param array $titles A list of category titles
	 * @param array $resume Where to resume in the batch retrieval process
	 * @param bool $recurse Whether this is a recursive lookup
	 * @param int|false $limit Stop fetching once more than this many distinct pages are found. False for no limit.
	 *
	 * @access    public
	 * @static
	 * @return array A list of pages with respective page IDs. False if a category lookup fails.
	 *     When $limit is exceeded, the list is cut short and has more than $limit entries.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getArticlesFromCategory( array $titles, array $resume = [], $recurse = false, $limit = false ) {
		if ( self::$categories === false || $recurse === false ) {
			self::$categories = [];
			self::$categoryPages = [];
		}
		foreach ( $titles as $title ) {
			if ( in_array( $title, self::$categories, true ) ) continue;
			self::$categories[] = $title;
			$subcategories = [];
			$seen = [];
			while ( true ) {
				$params = [
					'action' => 'query',
					'list' => 'categorymembers',
					'format' => 'json',
					'cmnamespace' => '0|14',
					'cmlimit' => 'max',
					'cmtitle' => $title,
				];
				$params = array_merge( $params, $resume );
				$get = http_build_query( $params );
				if ( IAVERBOSE ) echo "Making query: $get\n";
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'query',
						'sact' => 'categorymembers',
						'cm' => "APII::getArticlesFromCategory()"
					],
					'aggregation_fields' => [
					]
				];
				$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray, 3 );
				$data = json_decode( $data, true );
				if ( !isset( $data['query']['categorymembers'] ) || !is_array( $data['query']['categorymembers'] ) ) {
					if ( $recurse === false ) self::resetCategoryLookup();
					return false;
				}
				foreach ( $data['query']['categorymembers'] as $categorymember ) {
					if ( !isset( $categorymember['ns'], $categorymember['title'] ) ) {
						if ( $recurse === false ) self::resetCategoryLookup();
						return false;
					}
					if ( $categorymember['ns'] == 14 ) $subcategories[] = $categorymember['title'];
					elseif ( $categorymember['ns'] == 0 ) self::$categoryPages[$categorymember['title']] = $categorymember;
				}
				// Past the caller's limit the list can only be rejected, so stop fetching.
				if ( $limit !== false && count( self::$categoryPages ) > $limit ) break 2;
				if ( isset( $data['continue'] ) ) {
					if ( !self::advanceContinuation( $resume, $data['continue'], $seen ) ) return false;
				} else {
					$resume = [];
					break;
				}
			}
			foreach ( $subcategories as $subcategory ) {
				if ( self::getArticlesFromCategory( [ $subcategory ], [], true, $limit ) === false ) {
					if ( $recurse === false ) self::resetCategoryLookup();
					return false;
				}
				if ( $limit !== false && count( self::$categoryPages ) > $limit ) break 2;
			}
		}
		// Nested lookups add to the shared list; only the outermost call returns it.
		if ( $recurse === true ) return true;

		$returnArray = array_values( self::$categoryPages );
		self::resetCategoryLookup();

		return $returnArray;
	}

	/**
	 * Clear the state shared by a category lookup and its nested lookups
	 *
	 * @access    protected
	 * @static
	 * @return void
	 */
	protected static function resetCategoryLookup() {
		self::$categories = false;
		self::$categoryPages = [];
	}

	/**
	 * Checks if the user is logged on
	 *
	 * @access    public
	 * @static
	 * @return bool Also returns false on failure
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function isLoggedOn() {
		$params = [
			'action' => 'query',
			'meta' => 'userinfo',
			'format' => 'json'
		];
		$get = http_build_query( $params );
		if ( IAVERBOSE ) echo "Making query: $get\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'query',
				'sact' => 'userinfo',
				'cm' => "APII::isLoggedOn()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
		$data = json_decode( $data, true );
		if ( $data['query']['userinfo']['name'] == USERNAME ) {
			return true;
		} else return false;
	}

	/**
	 * Resolves a template into an external link
	 *
	 * @param string $template Template to resolve
	 * @param string $title Source page title used when expanding page variables
	 *
	 * @access    public
	 * @static
	 * @return mixed URL if successful, false on failure.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveExternalLink( $template, $title = "" ) {
		$cacheKey = $title . "\n" . $template;
		foreach ( self::$templateURLCache as $minuteEpoch => $set ) {
			$expired = round( ( time() - 3600 ) / 60, 0 );
			if ( $minuteEpoch <= $expired ) {
				unset( self::$templateURLCache[$minuteEpoch] );
				continue;
			}
			if ( isset( $set[$cacheKey] ) ) return $set[$cacheKey];
		}
		$url = false;
		$params = [
			'action' => 'parse',
			'format' => 'json',
			'text' => $template,
			'contentmodel' => 'wikitext'
		];
		if ( $title !== "" ) $params['title'] = $title;
		$get = http_build_query( $params );
		if ( IAVERBOSE ) echo "Making query: $get\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'parse',
				'sact' => '',
				'cm' => "APII::resolveExternalLink()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( API, $params, true, true, [], [], $metricsArray );
		$data = json_decode( $data, true );
		if ( isset( $data['parse']['externallinks'] ) && !empty( $data['parse']['externallinks'] ) ) {
			if ( count( $data['parse']['externallinks'] ) > 1 ) {
				foreach ( $data['parse']['externallinks'] as $eLink ) {
					if ( strpos( $template, $eLink ) !== false ) {
						$url = $eLink;
						break;
					}
				}
			} else $url = $data['parse']['externallinks'][0];
		}
		self::$templateURLCache[round( time() / 60, 0 )][$cacheKey] = $url;

		return $url;
	}

	/**
	 * Resolves a template into an external link
	 *
	 * @param string $wikitext Wikitext to parse
	 *
	 * @access    public
	 * @static
	 * @return mixed Parser output
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function wikitextToHTML( $wikitext ) {
		$params = [
			'action' => 'parse',
			'format' => 'json',
			'text' => $wikitext,
			'contentmodel' => 'wikitext',
			'disablelimitreport' => 1,
			'disableeditsection' => 1,
			'disabletoc' => 1,
			'prop' => 'text'
		];
		$get = http_build_query( $params );
		if ( IAVERBOSE ) echo "Making query: $get\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'parse',
				'sact' => 'text',
				'cm' => "APII::wikitextToHTML()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( API, $params, true, true, [], [], $metricsArray );
		$data = json_decode( $data, true );
		if ( isset( $data['parse']['text'] ) && !empty( $data['parse']['text'] ) ) {
			return $data['parse']['text']['*'];
		}

		return false;
	}

	/**
	 * Resolves the output of the given wikitext
	 *
	 * @param string $text Template/text to resolve
	 *
	 * @access    public
	 * @static
	 * @return mixed URL if successful, false on failure.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveWikitext( $text ) {
		$params = [
			'action' => 'parse',
			'format' => 'json',
			'prop' => 'text',
			'text' => $text,
			'contentmodel' => 'wikitext'
		];
		$get = http_build_query( $params );
		if ( IAVERBOSE ) echo "Making query: $get\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'parse',
				'sact' => 'text',
				'cm' => "APII::resolveWikitext()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( API, $params, true, true, [], [], $metricsArray );
		$data = json_decode( $data, true );
		if ( isset( $data['parse']['text']['*'] ) && !empty( $data['parse']['text']['*'] ) ) {
			$text = $data['parse']['text']['*'];
			// Some 10,000 characters are too much for these patterns.  The result is null then, which counts as no text.
			$text = (string)preg_replace( '/\<\!\-\-(?:.|\n)*?\-\-\>/i', "", $text );
			$text = str_ireplace( "<div class=\"mw-parser-output\"><p>", "", $text );
			$text = (string)preg_replace( "/\<\/p\>(.|\n)*?\<\/div\>/i", "", $text );
			$text = trim( $text );
			if ( substr( $text, 0, 3 ) == "<p>" && substr( $text, -4, 4 ) == "</p>" ) {
				$text = substr( $text, 3, strlen( $text ) - 7 );
			}

			return $text;
		}

		return false;
	}

	/**
	 * Escape the regex for all the tags and get redirect tags
	 *
	 * @param array $config Configuration array
	 *
	 * @access    public
	 * @static
	 * @return void
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function escapeTags( &$config ) {
		$marray = $tarray = [];
		$toEscape = [];
		foreach ( $config as $id => $value ) {
			if ( strpos( $id, "tags" ) !== false && strpos( $id, "tags_data" ) === false ) {
				$toEscape[$id] = $value;
			}
		}
		foreach ( $config['all_archives'] as $archiveName => $junk ) {
			$archiveName = str_replace( " ", "_", $archiveName );
			if ( !empty( $config['darchive_' . $archiveName] ) ) {
				$toEscape['darchive_' . $archiveName] = $config['darchive_' . $archiveName];
			}
		}
		foreach ( $toEscape as $id => $escapee ) {
			$tarray = [];
			$tarray1 = [];
			$tarray2 = [];
			$marray = [];
			$marray1 = [];
			$marray2 = [];
			if ( $id != "ref_tags" ) {
				foreach ( $escapee as $tag ) {
					$marray[] =
						self::getTemplateNamespaceName() . ":" . str_replace( "{", "", str_replace( "}", "", $tag ) );
					$tarray[] = str_replace( " ", '[\s\n_]+', preg_quote( trim( $tag, "\t\n\r\0\x0B{}" ), '/' ) );
				}
			} else {
				foreach ( $escapee as $tag ) {
					[ $start, $end ] = @explode( ";", $tag );
					if ( $start === null || $end === null ) continue;
					$marray1[] =
						self::getTemplateNamespaceName() . ":" . str_replace( "{", "", str_replace( "}", "", $start ) );
					$marray2[] =
						self::getTemplateNamespaceName() . ":" . str_replace( "{", "", str_replace( "}", "", $end ) );
					$tarray1[] = str_replace( " ", '[\s\n_]+', preg_quote( trim( $start, "\t\n\r\0\x0B{}" ), '/' ) );
					$tarray2[] = str_replace( " ", '[\s\n_]+', preg_quote( trim( $end, "\t\n\r\0\x0B{}" ), '/' ) );
				}
			}
			if ( $id != "ref_tags" ) {
				$visited = [];
				do {
					$marray = array_values( array_diff( $marray, $visited ) );
					if ( !$marray ) break;
					$visited = array_merge( $visited, $marray );
					$redirects = API::getRedirects( $marray );
					$marray = [];
					foreach ( $redirects as $tag ) {
						$marray[] = $tag['title'];
						$tarray[] = str_replace( " ", '[\s\n_]+',
							preg_quote( preg_replace( '/^.*?\:/i', "", $tag['title'] ), '/' )
						);
					}
				} while ( !empty( $redirects ) );
			} else {
				$visited = [];
				do {
					$marray1 = array_values( array_diff( $marray1, $visited ) );
					if ( !$marray1 ) break;
					$visited = array_merge( $visited, $marray1 );
					$redirects = API::getRedirects( $marray1 );
					$marray1 = [];
					foreach ( $redirects as $tag ) {
						$marray1[] = $tag['title'];
						$tarray1[] = str_replace( " ", '[\s\n_]+',
							preg_quote( preg_replace( '/^.*?\:/i', "", $tag['title'] ),
								'/'
							)
						);
					}
				} while ( !empty( $redirects ) );
				$visited = [];
				do {
					$marray2 = array_values( array_diff( $marray2, $visited ) );
					if ( !$marray2 ) break;
					$visited = array_merge( $visited, $marray2 );
					$redirects = API::getRedirects( $marray2 );
					$marray2 = [];
					foreach ( $redirects as $tag ) {
						$marray2[] = $tag['title'];
						$tarray2[] = str_replace( " ", '[\s_]+',
							preg_quote( preg_replace( '/^.*?\:/i', "", $tag['title'] ),
								'/'
							)
						);
					}
				} while ( !empty( $redirects ) );
			}
			if ( $id == "ref_tags" ) {
				if ( !empty( $tarray1 ) && !empty( $tarray2 ) ) {
					$toEscape['ref_bounds'][] =
						[ 'template', $tarray1, $tarray2 ];
				}
			} else {
				$toEscape[$id] = $tarray;
			}
		}
		unset( $marray, $tarray );
		foreach ( $toEscape as $id => $value ) {
			$config[$id] = $value;
		}
	}

	/**
	 * Get a list of templates that redirect to the given titles
	 *
	 * @param array $titles A list of pages titles to look up
	 *
	 * @access    public
	 * @return array A list of templates that redirect to the given titles
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getRedirects( &$titles ) {
		$returnArray = [];
		$resume = [];
		foreach ( array_chunk( $titles, self::getTitlesLimit(), true ) as $cutTitles ) {
			$seen = [];
			while ( true ) {
				$params = [
					'action' => 'query',
					'format' => 'json',
					'prop' => 'redirects',
					'list' => '',
					'meta' => '',
					'rdprop' => 'title',
					'rdnamespace' => 10,
					'rdshow' => '',
					'rdlimit' => 5000,
					'titles' => implode( '|', $cutTitles )
				];
				$params = array_merge( $params, $resume );
				$get = http_build_query( $params );
				if ( IAVERBOSE ) echo "Making query: $get\n";
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'query',
						'sact' => 'redirects',
						'cm' => "APII::getRedirects()"
					],
					'aggregation_fields' => [
					]
				];
				$data = self::makeHTTPRequest( API, $params, true, true, [], [], $metricsArray );
				$data = json_decode( $data, true );
				if ( isset( $data['query']['pages'] ) ) {
					foreach ( $data['query']['pages'] as $template ) {
						if ( isset( $template['redirects'] ) ) {
							$returnArray =
								array_merge( $returnArray, $template['redirects'] );
						}
					}
				}
				if ( isset( $data['continue'] ) ) {
					if ( !self::advanceContinuation( $resume, $data['continue'], $seen ) ) return $returnArray;
				} else {
					$resume = [];
					$titles = array_slice( $titles, self::getTitlesLimit() );
					break;
				}
			}
		}

		return $returnArray;
	}

	/**
	 * Check to see if a Wikiwix archive exists
	 *
	 * @access    public
	 *
	 * @param string $url A Wikiwix URL that goes to an archive.
	 *
	 * @return bool Whether it exists or no
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function WikiwixExists( $url ) {
		$queryURL = "http://archive.wikiwix.com/cache/?url=$url&apiresponse=1";
		if ( ( $exists = DB::accessArchiveCache( $queryURL ) ) !== false ) {
			return unserialize( $exists, [ 'allowed_classes' => false ] );
		}
		if ( IAVERBOSE ) echo "Making query: $queryURL\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'wikiwix',
				'ract' => 'cache',
				'sact' => '',
				'cm' => "APII::WikiwixExists()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( $queryURL, [], false, false, [], [], $metricsArray, 10 );
		if ( $data == "cant connect db" ) return false;
		$data = json_decode( $data, true );
		$exists = ( $data['status'] ?? null ) < 400;
		DB::accessArchiveCache( $url, serialize( $exists ) );

		return $exists;
	}

	/**
	 * Retrieves URL information given a Catalonian Archive URL
	 *
	 * @access    public
	 *
	 * @param string $url A Catalonian Archive URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveCatalonianArchiveURL( $url ) {
		$checkIfDead = new CheckIfDead();
		$returnArray = [];
		if ( preg_match( '/\/\/(?:www\.)?padi.cat(?:\:8080)?\/wayback\/(\d*?)\/(\S*)/i', $url, $match
		) ) {
			$returnArray['archive_url'] =
				"http://padi.cat:8080/wayback/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $checkIfDead->sanitizeURL( $match[2], true );
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "catalonianarchive";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Run the CheckIfDead class on an external server
	 *
	 * @param string $server URL to the server to call.
	 * @param array $toValidate A list of URLs to check.
	 *
	 * @access    public
	 * @static
	 * @return array Server results.  False on failure.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function runCIDServer( $server, $toValidate = [] ) {
		if ( IAVERBOSE ) echo "Posting to $server\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'external_cid',
				'ract' => 'test_links',
				'sact' => '',
				'cm' => "APII::runCIDServer()"
			],
			'aggregation_fields' => [
				'batch_size' => count( $toValidate )
			]
		];
		$toValidate = implode( "\n", $toValidate );
		$params = [
			'urls' => $toValidate,
			'authcode' => CIDAUTHCODE
		];
		$data = self::makeHTTPRequest( $server, $params, true, false, [], [], $metricsArray );
		$returnArray = json_decode( $data, true );

		return $returnArray;
	}

	/**
	 * Enables system profiling
	 *
	 * @access    public
	 * @static
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 */
	public static function enableProfiling() {
		if ( PROFILINGENABLED === true && self::$profiling_enabled === false ) {
			$options = [
				'ignored_functions' => [ 'API::disableProfiling', 'API::enableProfiling' ]
			];
			if ( function_exists( "xhprof_enable" ) ) {
				xhprof_enable( 6, $options );
				self::$profiling_enabled = true;
			} elseif ( function_exists( "tideways_xhprof_enable" ) ) {
				tideways_xhprof_enable( 6, $options );
				self::$profiling_enabled = true;
			} else echo "Error: Profiling functions are not available!\n";
		}
	}

	/**
	 * Disables system profiling and saves result
	 *
	 * @access    public
	 * @static
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 */
	public static function disableProfiling( $pageid, $title ) {
		if ( self::$profiling_enabled === true ) {
			$xhprof_object = new XHProfRuns_Default();
			if ( function_exists( "xhprof_disable" ) ) {
				$xhprof_data = xhprof_disable();
				self::$profiling_enabled = false;
			} elseif ( function_exists( "tideways_xhprof_disable" ) ) {
				$xhprof_data = tideways_xhprof_disable();
				self::$profiling_enabled = false;
			} else echo "Error: Something is wrong with the installed profile modules!\n";
			if ( !empty( $xhprof_data ) ) {
				$inclusiveData = xhprof_compute_inclusive_times( $xhprof_data );
				$runTime = $inclusiveData['main()']['wt'];
				if ( $runTime > 5000000 ) {
					$ignoreFunctions = [
						'Wikimedia\DeadlinkChecker\CheckIfDead::areLinksDead',
						'Wikimedia\DeadlinkChecker\CheckIfDead::performFullRequest', 'API::runCIDServer'
					];
					foreach ( $ignoreFunctions as $function ) {
						if ( isset( $inclusiveData[$function]['wt'] ) ) $runTime -= $inclusiveData[$function]['wt'];
					}
					if ( isset( $inclusiveData['curl_exec'] ) &&
						$inclusiveData['curl_exec']['ct'] <= 10 ) {
						$runTime -= $inclusiveData['curl_exec']['wt'];
					}
					if ( $runTime > 5000000 ) {
						$xhprof_object->save_run( $xhprof_data,
							"botworker-" .
							WIKIPEDIA . "-" .
							$pageid . "-" .
							$title
						);
					}
				}
			}
		}
	}

	/**
	 * Retrieve the page contents of specific revisions
	 *
	 * @param array Revisions IDs to fetch
	 *
	 * @access    public
	 * @return array API response
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public function getBotRevisions() {
		if ( empty( $this->history ) ) $this->history = self::getPageHistory( $this->page );
		$returnArray = [];
		foreach ( $this->history as $revision ) {
			if ( isset( $revision['user'] ) && $revision['user'] == TASKNAME ) $returnArray[] = $revision['revid'];
		}

		return $returnArray;
	}

	/** Retrieve one batch of revision content for an access date lookup. */
	protected function fetchRevisionBatch( $params, $metricsArray ) {
		if ( IAVERBOSE ) echo "Making query " . http_build_query( $params ) . "\n";
		$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );

		return json_decode( $data, true );
	}

	/**
	 * Get the revision IDs of a page
	 *
	 * @param string $page Page title to fetch history for
	 *
	 * @access    public
	 * @static
	 * @return array Revision history
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getPageHistory( $page ) {
		$returnArray = [];
		$resume = [];
		$seen = [];
		while ( count( $returnArray ) < 50000 ) {
			$params = [
				'action' => 'query',
				'prop' => 'revisions',
				'format' => 'json',
				'rvdir' => 'newer',
				'rvprop' => 'ids|user|userid',
				'rvlimit' => 'max',
				'titles' => $page
			];
			$params = array_merge( $params, $resume );
			$get = http_build_query( $params );
			if ( IAVERBOSE ) echo "Making query: $get\n";
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'mediawiki_api',
					'ract' => 'query',
					'sact' => 'revisions',
					'cm' => "APII::getPageHistory()"
				],
				'aggregation_fields' => [
				]
			];
			$data = self::makeHTTPRequest( API, $params, true, true, [], [], $metricsArray );
			$data = json_decode( $data, true );
			if ( isset( $data['query']['pages'] ) ) {
				foreach ( $data['query']['pages'] as $template ) {
					if ( isset( $template['revisions'] ) ) {
						$returnArray =
							array_merge( $returnArray, $template['revisions'] );
					}
				}
			}
			if ( isset( $data['continue'] ) ) {
				if ( !self::advanceContinuation( $resume, $data['continue'], $seen ) ) return $returnArray;
			} else {
				$resume = [];
				break;
			}
			$data = null;
			unset( $data );
		}

		return $returnArray;
	}

	/**
	 * Get revision text for page history after given Rev ID
	 *
	 * @param int $lastID The oldest ID to fetch from the page history
	 *
	 * @access    public
	 * @return array User information or false if the reversion wasn't actually a revert
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public function getRevTextHistory( $lastID ) {
		if ( empty( $this->history ) ) $this->history = self::getPageHistory( $this->page );
		$revisions = [];
		$toFetch = [];
		foreach ( $this->history as $revision ) {
			if ( $revision['revid'] < $lastID ) continue;
			if ( !isset( $revision['*'] ) ) {
				$toFetch[] = $revision['revid'];
			} else $revisions[$revision['revid']] = $revision;
		}
		if ( !empty( $toFetch ) ) {
			$data = self::getRevisionText( $toFetch );
			foreach ( $data['query']['pages'][$this->pageid]['revisions'] as $revision ) {
				foreach ( $this->history as $id => $hrevision ) {
					if ( $hrevision['revid'] == $revision['revid'] ) {
						if ( isset( $revision['texthidden'] ) ) continue;
						$this->history[$id]['*'] = $revision['slots']['main']['*'];
						$this->history[$id]['timestamp'] = $revision['timestamp'];
						$this->history[$id]['contentformat'] = $revision['slots']['main']['contentformat'];
						$this->history[$id]['contentmodel'] = $revision['slots']['main']['contentmodel'];
						$revisions[$revision['revid']] = $this->history[$id];
						break;
					}
				}
			}
		}
		ksort( $revisions );

		return $revisions;
	}

	/**
	 * Retrieve the page contents of specific revisions
	 *
	 * @param array Revisions IDs to fetch
	 *
	 * @access    public
	 * @static
	 * @return array API response
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function getRevisionText( $revisions ) {
		$params = [
			'action' => 'query',
			'prop' => 'revisions',
			'format' => 'json',
			'rvprop' => 'timestamp|content|ids',
			'rvslots' => '*',
			'revids' => implode( '|', $revisions )
		];
		$get = http_build_query( $params );
		if ( IAVERBOSE ) echo "Making query: $get\n";
		// Fetch revisions of needle location in page history.  Scan for the presence of URL.
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'mediawiki_api',
				'ract' => 'query',
				'sact' => 'revisions',
				'cm' => "APII::getRevisionText()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
		$data = json_decode( $data, true );

		return $data;
	}

	/**
	 * Find out who reverted the text and why
	 *
	 * @param string Newstring to search
	 * @param string Old string to search
	 *
	 * @access    public
	 * @return array User information or false if the reversion wasn't actually a revert or the reverter is an IP
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public function getRevertingUser( $newlink, $oldLinks, $lastID ) {
		if ( empty( $this->history ) ) $this->history = self::getPageHistory( $this->page );
		if ( !isset( $oldLinks[$lastID] ) ) return false;
		foreach ( $oldLinks as $revID => $links ) {
			$links = $links->get( true );
			if ( $lastID >= $revID ) continue;
			if ( $newlink['link_type'] == "reference" ) {
				foreach ( $newlink['reference'] as $tid => $link ) {
					if ( !is_numeric( $tid ) ) continue;
					if ( !isset( $link['newdata'] ) ) continue;
					$oldLink = self::findRevisionLink( $links, $link['url'] );
					if ( is_array( $oldLink ) && self::isReverted( $oldLinks[$lastID], $link, $oldLink ) ) {
						foreach ( $this->history as $revision ) {
							if ( $revision['revid'] != $revID ) continue;
							if ( !isset( $revision['user'] ) || !isset( $revision['userid'] ) ) return false;

							return [ 'name' => $revision['user'], 'userid' => $revision['userid'] ];
						}
					}
				}
			} else {
				$link = $newlink[$newlink['link_type']];
				$oldLink = self::findRevisionLink( $links, $link['url'] );
				if ( is_array( $oldLink ) && self::isReverted( $oldLinks[$lastID], $link, $oldLink ) ) {
					foreach ( $this->history as $revision ) {
						if ( $revision['revid'] != $revID ) continue;
						if ( !isset( $revision['user'] ) || !isset( $revision['userid'] ) ) return false;

						return [ 'name' => $revision['user'], 'userid' => $revision['userid'] ];
					}
				}
			}
		}

		return false;
	}

	/** Locate the same URL in a parsed revision, ignoring metadata and ignored links. */
	public static function findRevisionLink( $links, $url ) {
		if ( !is_array( $links ) ) return null;
		foreach ( $links as $revLink ) {
			if ( !isset( $revLink['link_type'] ) ) continue;
			if ( $revLink['link_type'] === "reference" ) {
				foreach ( $revLink['reference'] ?? [] as $id => $candidate ) {
					if ( !is_numeric( $id ) || isset( $candidate['ignore'] ) ) continue;
					if ( isset( $candidate['url'] ) && $candidate['url'] === $url ) return $candidate;
				}
			} else {
				$candidate = $revLink[$revLink['link_type']] ?? null;
				if ( !isset( $candidate['ignore'] ) && isset( $candidate['url'] ) &&
				    $candidate['url'] === $url ) return $candidate;
			}
		}
		return null;
	}

	/**
	 * Compare the links and determine if it was reversed
	 *
	 * @param $oldLink                   Link from a revision
	 * @param $link                      Link being changed
	 * @param $intermediateRevisionLinks A collection of links from an intermediate revision
	 *
	 * @access    public
	 * @static
	 * @return bool Whether the change was reversed
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function isReverted( $oldLink, $link, $intermediateRevisionLink = false ) {
		if ( $oldLink instanceof Memory ) $oldLink = $oldLink->get( true );
		if ( $intermediateRevisionLink !== false ) {
			if ( ( $intermediateRevisionLink['url'] ?? null ) !== $link['url'] ) return false;
			$oldLink = self::findRevisionLink( $oldLink, $link['url'] );
		}
		if ( !isset( $oldLink['url'] ) || $oldLink['url'] !== $link['url'] ) return false;
		if ( isset( $link['newdata']['has_archive'] ) && $oldLink['has_archive'] === false ) {
			return false;
		} elseif ( isset( $link['newdata']['archive_url'] ) &&
			$link['newdata']['archive_url'] != $oldLink['archive_url'] ) {
			return false;
		} elseif ( isset( $link['newdata']['has_archive'] ) ) {
			if ( $intermediateRevisionLink === false ) return true;
			if ( $oldLink['has_archive'] === true && $intermediateRevisionLink['has_archive'] === true ) {
				return false;
			} elseif ( $intermediateRevisionLink['has_archive'] === false ) return true;
		}
		if ( isset( $link['newdata']['tagged_dead'] ) && $link['newdata']['tagged_dead'] === true &&
			$oldLink['tagged_dead'] === false ) {
			return false;
		} elseif ( isset( $link['newdata']['tagged_dead'] ) && $link['newdata']['tagged_dead'] === false &&
			$oldLink['tagged_dead'] === true ) {
			return false;
		} elseif ( isset( $link['newdata']['tagged_dead'] ) ) {
			if ( $intermediateRevisionLink === false ) return true;
			if ( $oldLink['tagged_dead'] === true && $intermediateRevisionLink['tagged_dead'] === true ) {
				return false;
			} elseif ( $intermediateRevisionLink['tagged_dead'] === false ) return true;
		}
	}

	/**
	 * Submit URLs to be archived
	 *
	 * @access    public
	 *
	 * @param array $urls A collection of URLs to be archived.  Index keys are preserved.
	 *
	 * @return array results of the archive process including errors
	 *
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 */
	public function requestArchive( $urls ) {
		$getURLs = [];
		$returnArray = [ 'result' => [], 'errors' => [] ];
		foreach ( $urls as $id => $url ) {
			// Skip over archive.org URLs
			if ( self::isHostOf( parse_url( $url, PHP_URL_HOST ), 'archive.org' ) ) {
				$returnArray['result'][$id] = null;
				continue;
			}
			// See if we already attempted this in the DB, or if a snapshot already exists.  We don't want to keep hammering the server.
			if ( $this->db->dbValues[$id]['archived'] == 1 ||
				( isset( $this->db->dbValues[$id]['archivable'] ) && $this->db->dbValues[$id]['archivable'] == 0 )
			) {
				$returnArray['result'][$id] = null;
				continue;
			}
			// If it doesn't then proceed.
			$getURLs[$id] = $url;
		}
		$res = $this->SavePageNow( $getURLs );
		$errorIDs = [];
		if ( $res !== false ) {
			foreach ( $res as $id => $result ) {
				if ( $result['success'] === false ) {
					if ( $result['archivable'] == 1 ) {
						$errorIDs[] = $id;
					} else {
						$this->db->dbValues[$id]['archivable'] = 0;
						$this->db->dbValues[$id]['archive_failure'] = $result['error']['status_ext'];
					}
					$returnArray['result'][$id] = false;
					$returnArray['errors'][$id] = $result['error']['status_ext'];
				} else {
					$this->db->dbValues[$id]['archived'] = 1;
					$this->db->dbValues[$id]['has_archive'] = 1;
					$this->db->dbValues[$id]['archive_url'] = $result['archive_url'];
					$this->db->dbValues[$id]['archive_time'] = $result['archive_time'];
					$returnArray['result'][$id] = true;
				}
			}
		}
		if ( !empty( $errorIDs ) ) {
			global $sentryDSN;
			if ( !empty( $sentryDSN ) ) {
				foreach ( $errorIDs as $tid ) {
					try {
						throw new SPNException(
							"Job ID: {$res[$tid]['error']['job_id']}\nException: {$res[$tid]['error']['exception']}", 1
						);
					} catch ( SPNException $e ) {
						captureException( $e );
					}
				}
			} else {
				$body = "While running numerous SPN2 jobs, server-side errors were encountered:\r\n";
				foreach ( $errorIDs as $tid ) {
					$body .= "Error running URL " . $getURLs[$tid] . "\r\n";
					$body .= "	Exception: {$res[$tid]['error']['exception']}\r\n";
					$body .= "	Status: {$res[$tid]['error']['status_ext']}\r\n";
					$body .= "	Job ID: {$res[$tid]['error']['job_id']}\r\n";
					$body .= "	Error message: {$res[$tid]['error']['message']}\r\n\r\n";
				}
				self::sendMail( TO, FROM, "Errors encountered while submitting URLs for archiving!!", $body );
			}
		}
		$res = null;
		unset( $res );

		return $returnArray;
	}

	/**
	 * Execute SPN2 with provided list of URLs to capture
	 *
	 * @access    protected
	 *
	 * @param array $data A collection of URLs to submit to the Wayback Machine.
	 *
	 * @return array Result data and errors encountered during the process.  Index keys are preserved.
	 *
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 */
	protected function SavePageNow( $urls ) {
		if ( !defined( 'WAYBACKACCESSKEY' ) || !defined( 'WAYBACKACCESSSECRET' ) || empty( WAYBACKACCESSKEY ) ||
			empty( WAYBACKACCESSSECRET ) ) {
			echo "ERROR: Must have valid credentials in order to save to the Wayback Machine.\n";

			return false;
		}
		$jobQueueData = [];
		$returnArray = [];
		$requestHeaders[] = "Authorization: LOW " . WAYBACKACCESSKEY . ":" . WAYBACKACCESSSECRET;
		$requestHeaders[] = "Accept: application/json";
		$post['capture_outlinks'] = 1;
		$apiURL = "https://web.archive.org/save";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'archive_spn',
				'ract' => 'save',
				'sact' => '',
				'cm' => "APII::SavePageNow()"
			],
			'aggregation_fields' => [
				'batch_size' => count( $urls )
			]
		];
		// Once Save Page Now stops giving answers we understand, it will most likely do the same for the rest of the
		// batch, so the remaining URLs get the same error without being sent.
		$unexpectedResponse = false;
		foreach ( $urls as $tid => $url ) {
			if ( $unexpectedResponse !== false ) {
				$returnArray[$tid] = self::getSPNError( [
					                                        'status_ext' => 'error:unexpected-response',
					                                        'message'    => "Not sent, since an earlier URL got this answer: " .
					                                                        $unexpectedResponse['error']['message']
				                                        ]
				);
				continue;
			}
			$post['url'] = $url;
			for ( $attempt = 1; $attempt <= self::SPN_SUBMIT_ATTEMPTS; $attempt++ ) {
				// Give Save Page Now a little more time with each attempt.
				if ( $attempt > 1 ) sleep( 2 * ( $attempt - 1 ) );
				if ( IAVERBOSE ) echo "Posting to $apiURL\n";
				$response = self::makeHTTPRequest( $apiURL, $post, true, false, [], $requestHeaders, $metricsArray, 1 );
				$httpCode = curl_getinfo( self::$globalCurl_handle, CURLINFO_HTTP_CODE );
				$data = is_string( $response ) ? json_decode( $response, true ) : null;
				if ( !empty( $data['job_id'] ) ) {
					$jobQueueData[$tid] = $data['job_id'];
					unset( $returnArray[$tid] );
					break;
				} elseif ( isset( $data['status'] ) && $data['status'] == "error" ) {
					$returnArray[$tid] = self::getSPNError( $data );
					// Too many captures are running for the account.  Wait for some of them to finish, then try again.
					if ( ( $data['status_ext'] ?? '' ) != "error:user-session-limit" ) break;
				} else {
					$returnArray[$tid] = self::getSPNError( [
						                                        'status_ext' => 'error:unexpected-response',
						                                        'message'    => "HTTP $httpCode: " .
						                                                        self::summarizeResponse( $response )
					                                        ]
					);
				}
			}
			if ( isset( $returnArray[$tid] ) ) {
				echo "Save Page Now couldn't take $url: {$returnArray[$tid]['error']['status_ext']} " .
				     "({$returnArray[$tid]['error']['message']})\n";
				if ( $returnArray[$tid]['error']['status_ext'] == 'error:unexpected-response' ) {
					$unexpectedResponse = $returnArray[$tid];
				}
			}
		}

		// Wait for as long as Save Page Now reports a job as pending.  Only give up on a job when its status can't be
		// read for SPN_STATUS_UNANSWERED_LIMIT seconds in a row.
		$metricsArray['group_fields']['ract'] = 'status';
		$lastAnswered = array_fill_keys( array_keys( $jobQueueData ), time() );
		while ( !empty( $jobQueueData ) ) {
			sleep( 2 );
			foreach ( $jobQueueData as $tid => $job ) {
				if ( IAVERBOSE ) echo "Posting to $apiURL/status\n";
				$response = self::makeHTTPRequest( "$apiURL/status", [ 'job_id' => $job ], true, false, [], $requestHeaders,
				                                   $metricsArray, 1
				);
				$httpCode = curl_getinfo( self::$globalCurl_handle, CURLINFO_HTTP_CODE );
				$data = is_string( $response ) ? json_decode( $response, true ) : null;
				$status = $data['status'] ?? null;
				if ( $status == "success" ) {
					$returnArray[$tid]['archive_url'] =
						"https://web.archive.org/web/{$data['timestamp']}/{$data['original_url']}";
					$returnArray[$tid]['archive_time'] = strtotime( $data['timestamp'] );
					$returnArray[$tid]['success'] = true;
					unset( $jobQueueData[$tid] );
				} elseif ( $status == "error" ) {
					$returnArray[$tid] = self::getSPNError( $data + [ 'job_id' => $job ] );
					echo "Save Page Now couldn't take {$urls[$tid]}: {$returnArray[$tid]['error']['status_ext']} " .
					     "({$returnArray[$tid]['error']['message']})\n";
					unset( $jobQueueData[$tid] );
				} elseif ( $status == "pending" ) {
					$lastAnswered[$tid] = time();
				} elseif ( time() - $lastAnswered[$tid] >= self::SPN_STATUS_UNANSWERED_LIMIT ) {
					$message = "No usable status for " . self::SPN_STATUS_UNANSWERED_LIMIT . " seconds.  Last answer: HTTP " .
					           "$httpCode: " . self::summarizeResponse( $response );
					$returnArray[$tid] = self::getSPNError( [
						                                        'status_ext' => 'error:status-unanswered',
						                                        'message'    => $message, 'job_id' => $job
					                                        ]
					);
					echo "Save Page Now couldn't take {$urls[$tid]}: error:status-unanswered ($message)\n";
					unset( $jobQueueData[$tid] );
				}
			}
		}

		return $returnArray;
	}

	/**
	 * Build a failed Save Page Now result from an error answer
	 *
	 * @access    protected
	 * @static
	 *
	 * @param array $error The error.  Missing fields are filled in, so callers can rely on status_ext, message, job_id
	 *                     and exception being there.
	 *
	 * @return array The result, with success set to false and archivable set to 1 if the error is temporary
	 *
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 */
	protected static function getSPNError( $error ) {
		$error = array_merge( [
			                      'status' => 'error', 'status_ext' => 'error:unknown', 'message' => '', 'job_id' => null,
			                      'exception' => null
		                      ], $error
		);

		return [
			'success' => false,
			'archivable' => in_array( $error['status_ext'], self::SPN_TEMPORARY_ERRORS, true ) ? 1 : 0,
			'error' => $error
		];
	}

	/**
	 * Shorten a response body so it fits on one line of output
	 *
	 * @access    protected
	 * @static
	 *
	 * @param string|null|bool $response The response body
	 *
	 * @return string The first 200 characters of the response's text
	 *
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 */
	protected static function summarizeResponse( $response ) {
		if ( !is_string( $response ) || trim( $response ) === '' ) return "no response body";
		$text = trim( preg_replace( '/\s+/', ' ', html_entity_decode( preg_replace( '/<[^>]*>/', ' ', $response ) ) ) );

		return mb_strlen( $text ) > 200 ? mb_substr( $text, 0, 200 ) . "..." : $text;
	}

	/**
	 * Send an email
	 *
	 * @param string $to Who to send it to
	 * @param string $from Who to mark it from
	 * @param string $subject Subject line to set
	 * @param string $email Body of email
	 *
	 * @access    public
	 * @static
	 * @return bool True on successful
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function sendMail( $to, $from, $subject, $email ) {
		if ( !ENABLEMAIL ) return false;
		echo "Sending a message to $to...";
		$headers = [];
		$headers[] = "MIME-Version: 1.0";
		$headers[] = "Content-type: text/plain; charset=iso-8859-1";
		$headers[] = "Reply-To: <>";
		$headers[] = "X-Mailer: PHP/" . phpversion();
		$headers[] = "Useragent: " . USERAGENT;
		$headers[] = "X-Accept-Language: en-us, en";
		$tmp = EMAILDRIVER;
		$mailer = new $tmp( unserialize( EMAILCONFIG ) );
		$mailer->initialize();
		$to = array_map( 'trim', explode( ',', $to ) );
		$from = array_map( 'trim', explode( ' <', $from ) );
		if ( count( $from ) == 1 ) $from = [
			'IABot Mailer',
			$from[0]
		]; else [
			$from[0],
			trim( $from[1], '<> ' )
		];
		$success =
			$mailer->setSender( $from[0], $from[1] )->setRecipient( $to )->setSubject( $subject )->setBody( $email )
				->setHeaders( $headers )->send();
		if ( $success ) {
			echo "Success!!\n";
		} else echo "Failed!!\n";

		return $success;
	}

	private static function validAvailabilityRow( $row, $pending ) {
		if ( !is_array( $row ) ) return false;
		$tag = $row['tag'] ?? null;
		if ( !( is_int( $tag ) || is_string( $tag ) ) || !isset( $pending[$tag] ) ) return false;
		if ( !is_array( $row['archived_snapshots'] ?? null ) ) return false;
		if ( !array_key_exists( 'closest', $row['archived_snapshots'] ) ) return true;
		$snapshot = $row['archived_snapshots']['closest'];
		return is_array( $snapshot ) && is_string( $snapshot['url'] ?? null ) &&
			trim( $snapshot['url'] ) !== '' && is_string( $snapshot['timestamp'] ?? null ) &&
			preg_match( '/^[0-9]{14}\z/', $snapshot['timestamp'] ) === 1;
	}

	/**
	 * Checks whether the given URLs have respective archives
	 *
	 * @access    public
	 *
	 * @param array $urls A collection of URLs to checked.
	 *
	 * @return array containing result data and errors.  Index keys are preserved.
	 *
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 */
	public function isArchived( $urls ) {
		$getURLs = [];
		$loopLimit = 10;
		$returnArray = [ 'result' => [], 'errors' => [] ];
		$cdxMaster = !(bool)THROTTLECDXREQUESTS;
		$centralised = false;
		foreach ( $urls as $id => $url ) {
			// See if the DB can already tell us.
			if ( isset( $this->db->dbValues[$id]['archived'] ) && $this->db->dbValues[$id]['archived'] == 1 ) {
				if ( $this->db->dbValues[$id]['archivable'] != 1 ) {
					$this->db->dbValues[$id]['archivable'] = 1;
				}
				$returnArray['result'][$id] = true;
				continue;
			} elseif ( isset( $this->db->dbValues[$id]['archived'] ) && $this->db->dbValues[$id]['archived'] == 0 ) {
				$returnArray['result'][$id] = false;
				continue;
			}
			// If not, proceed to the API call.  We're looking to see if an archive exists with codes 200, 203, and 206.
			$url = urlencode( $url );
			$getURLs[$id] = "url=$url&statuscodes=200&statuscodes=203&statuscodes=206&tag=$id";
		}
		$counter = 0;
		while ( !empty( $getURLs ) ) {
			$counter++;
			$res = self::CDXQuery( $getURLs, $cdxMaster, $centralised );
			if ( !empty( $res['results'] ) ) {
				foreach ( $getURLs as $id => $post ) {
					if ( !is_null( $res['results'][$id] ) ) {
						unset( $getURLs[$id] );
						if ( isset( $res['runtime_errors'][$id] ) ) {
							$returnArray['errors'][$id] = $res['runtime_errors'][$id];
						}
						if ( $res['results'][$id]['available'] === true ) {
							// It exists, return and mark it in the DB.
							$returnArray['result'][$id] = true;
							$this->db->dbValues[$id]['archived'] = 1;
							$this->db->dbValues[$id]['archivable'] = 1;
						} else {
							// It doesn't exist, return and mark it in the DB.
							$returnArray['result'][$id] = false;
							$this->db->dbValues[$id]['has_archive'] = 0;
							$this->db->dbValues[$id]['archived'] = 0;
						}
					} elseif ( isset( $res['runtime_errors'][$id] ) ) {
						// The API flagged an error.  Leave the status unknown and nothing saved, so the next run asks again.
						$returnArray['result'][$id] = null;
						$returnArray['errors'][$id] = $res['runtime_errors'][$id];
						unset( $getURLs[$id] );
					} else {
						$returnArray['result'][$id] = null;
						if ( $counter === $loopLimit ) {
							$returnArray['errors'][$id]['post'] = $post;
							$returnArray['errors'][$id]['error'] = "Received a bad response after $loopLimit attempts";
						}
					}
				}
			} else {
				foreach ( $getURLs as $id => $junk ) {
					$returnArray['result'][$id] = null;
				}
				$returnArray['errors']['query_error'] = $res['error'];
				$returnArray['errors']['query_http_code'] = $res['code'];

				return $returnArray;
			}
			$res = null;
			unset( $res );
			if ( $counter === $loopLimit ) break;
		}

		return $returnArray;
	}

	/**
	 * Turn the error field of an availability API result into one line of text
	 *
	 * @param array|string $error The result's error field, such as {"code": "timeout", "message": "..."}
	 *
	 * @access    private
	 * @static
	 * @return string The error code, followed by the message when there is one.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	private static function describeAvailabilityError( $error ) {
		if ( !is_array( $error ) ) return (string)$error;
		$code = $error['code'] ?? 'unknown_error';

		return empty( $error['message'] ) ? $code : "$code: {$error['message']}";
	}

	/**
	 * Wait until our requests complete or the shared availability queue stops progressing.
	 * The optional clock (monotonic seconds) and sleep callback make polling testable.
	 */
	private static function waitForAvailability( $ids, $clock = null, $pause = null ) {
		if ( !$ids ) return [];
		$clock = $clock ?? static function () {
			return hrtime( true ) / 1000000000;
		};
		$pause = $pause ?? static function () {
			sleep( 2 );
		};
		$remaining = array_fill_keys( $ids, true );
		$completed = [];
		$lastProgress = $clock();
		$lastCount = DB::getAvailabilityCompletionCount();

		while ( $remaining ) {
			// Collect finished rows now so long-running batches do not lose old responses.
			$rows = DB::collectCompletedAvailabilityRequests( array_keys( $remaining ) );
			$progress = false;
			if ( $rows !== false ) {
				foreach ( $rows as $id => $row ) {
					if ( !isset( $remaining[$id] ) || empty( $row['request_status'] ) ) continue;
					$completed[$id] = $row;
					unset( $remaining[$id] );
					$progress = true;
				}
			}
			if ( !$remaining ) break;

			// The persistent counter includes other clients' completions, even if their rows
			// have already been deleted. Compare decimal strings to avoid BIGINT overflow.
			$count = DB::getAvailabilityCompletionCount();
			if ( $count !== null ) {
				if ( $lastCount !== null &&
				     ( strlen( $count ) > strlen( $lastCount ) ||
				       ( strlen( $count ) === strlen( $lastCount ) && strcmp( $count, $lastCount ) > 0 ) ) ) {
					$progress = true;
				}
				$lastCount = $count;
			}
			$now = $clock();
			if ( $progress ) $lastProgress = $now;
			// The worker can retry connection timeouts for up to 28 minutes.
			if ( $now - $lastProgress >= 30 * 60 ) break;
			$pause();
		}

		return $completed;
	}

	/**
	 * Run a query on the wayback API version 2
	 *
	 * @param array $post a bunch of post parameters for each URL
	 *
	 * @access    public
	 * @static
	 * @return array Result data and errors encountered during the process.  Index keys are preserved.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function CDXQuery( $post = [], $isMaster = true, $centralized = false ) {
		$returnArray = [ 'error' => false, 'results' => [], 'headers' => "", 'code' => 0, 'runtime_errors' => [] ];
		if ( is_null( self::$globalCurl_handle ) ) self::initGlobalCurlHandle();
		if ( !defined( 'CDXENDPOINT' ) ) {
			$url = "http://archive.org/wayback/available";
		} else $url = CDXENDPOINT;
		$initialPost = $post;
		if ( !$isMaster ) {
			$queuedRequests = [];
			foreach ( $post as $tid => $payload ) {
				$requestID = DB::addAvailabilityRequest( $payload );
				if ( !$requestID ) {
					$returnArray['results'][$tid] = null;
					$returnArray['runtime_errors'][$tid] = 'Availability request was not queued';
					continue;
				}
				$queuedRequests[$tid] = $requestID;
			}
			$result = self::waitForAvailability( $queuedRequests );
			foreach ( $queuedRequests as $tid => $requestID ) {
				if ( empty( $result[$requestID]['request_status'] ) ) {
					$returnArray['results'][$tid] = null;
					$returnArray['runtime_errors'][$tid] = 'Availability request did not complete before the inactivity limit';
					continue;
				}
				// Failed requests have no response data, so key by our own tag rather than the stored one.
				$data = isset( $result[$requestID]['response_data'] ) ?
					unserialize( $result[$requestID]['response_data'], [ 'allowed_classes' => false ] ) : false;
				if ( isset( $data['archived_snapshots']['closest'] ) ) {
					// A snapshot wins over any error.
					$returnArray['results'][$tid] = $data['archived_snapshots']['closest'];
					continue;
				}
				$lookupError = $data['runtime_error'] ??
				               ( empty( $data['error'] ) ? false : self::describeAvailabilityError( $data['error'] ) );
				if ( $lookupError !== false ) {
					// The lookup failed, so an empty answer doesn't prove there's no snapshot.
					$returnArray['results'][$tid] = null;
					$returnArray['runtime_errors'][$tid] = $lookupError;
				} elseif ( isset( $data['archived_snapshots'] ) ) {
					$returnArray['results'][$tid] = false;
				} else $returnArray['results'][$tid] = null;
			}
		} else {
			if ( SKIPSOFT404 ) {
				foreach ( $post as $tid => $payload ) {
					parse_str( $payload, $parameters );
					if ( !empty( $parameters['url'] ) && !isset( $parameters['skipsoft404'] ) ) {
						$post[$tid] .= "&skipsoft404=1";
					}
				}
			}
			if ( !$centralized ) {
				$limit = 50;
			} else $limit = 3;
			// How many times to ask about a URL whose lookup keeps failing before leaving it unknown.
			$errorAttemptLimit = 3;
			$errorAttempts = [];
			$i = 0;
			$bom = pack( 'H*', 'EFBBBF' );
			while ( !empty( $post ) && $i < $limit ) {
				$i++;
				$tpost = implode( "\n", $post );
				$tpost = str_replace( $bom, '', $tpost );
				curl_setopt( self::$globalCurl_handle, CURLOPT_HEADER, 1 );
				if ( IAVERBOSE ) echo "Posting to $url\n";
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'archive_availabilityapi',
						'ract' => 'request_archive',
						'sact' => '',
						'cm' => "APII::CDXQuery()"
					],
					'aggregation_fields' => [
						'urls_requested' => count( $post )
					]
				];
				$data =
					self::makeHTTPRequest( $url, $tpost, true, false, [], [ "Wayback-Api-Version: 2" ], $metricsArray, $limit );
				curl_setopt( self::$globalCurl_handle, CURLOPT_HEADER, 0 );
				$header_size = curl_getinfo( self::$globalCurl_handle, CURLINFO_HEADER_SIZE );
				$returnArray['headers'] = self::http_parse_headers( substr( $data, 0, $header_size ) );
				$returnArray['error'] = curl_error( self::$globalCurl_handle );
				$returnArray['code'] = curl_getinfo( self::$globalCurl_handle, CURLINFO_HTTP_CODE );
				// Header names can arrive in any case, so look this one up case-insensitively.
				$runtimeError = array_change_key_case( $returnArray['headers'], CASE_LOWER )
				                ['x-archive-wayback-runtime-error'] ?? false;
				$t = trim( substr( $data, $header_size ) );
				$data = json_decode( $t, true );
				$pendingCount = count( $post );
				$results = ( is_array( $data ) && is_array( $data['results'] ?? null ) ) ? $data['results'] : [];
				foreach ( $results as $result ) {
					if ( !self::validAvailabilityRow( $result, $post ) ) continue;
					$tag = $result['tag'];
					// A snapshot wins over any error.  Without one, an error means the lookup failed,
					// so the empty answer doesn't prove there's no snapshot.
					$lookupError = false;
					if ( !isset( $result['archived_snapshots']['closest'] ) ) {
						if ( !empty( $result['error'] ) ) {
							$lookupError = self::describeAvailabilityError( $result['error'] );
						} elseif ( $runtimeError !== false ) $lookupError = $runtimeError;
					}
					if ( $lookupError !== false ) {
						$returnArray['runtime_errors'][$tag] = $lookupError;
						$returnArray['results'][$tag] = null;
						$errorAttempts[$tag] = ( $errorAttempts[$tag] ?? 0 ) + 1;
						// Leave it queued so the next attempt asks again.
						if ( $errorAttempts[$tag] < $errorAttemptLimit ) continue;
						// Still failing, so stop asking.  The status stays unknown and the next run asks again.
						// The central worker gets the failed answer itself, so the waiting client sees the error.
						if ( $centralized ) $returnArray['results'][$tag] = $result;
					} else {
						unset( $returnArray['runtime_errors'][$tag] );
						if ( $centralized ) {
							$returnArray['results'][$tag] = $result;
						} elseif ( isset( $result['archived_snapshots']['closest'] ) ) {
							$returnArray['results'][$tag] = $result['archived_snapshots']['closest'];
						} else $returnArray['results'][$tag] = false;
					}
					unset( $post[$tag] );
				}
				// Back off before retrying when this attempt resolved nothing, instead of hammering the API.
				if ( !empty( $post ) && count( $post ) === $pendingCount && $i < $limit ) sleep( min( $i, 10 ) );
			}
			$body = "";
			// Queue workers need an entry for every pending URL. Direct callers use an empty
			// result to detect a total failure, so only fill in omissions on partial replies.
			if ( $centralized || !empty( $returnArray['results'] ) ) {
				$returnArray['results'] += array_fill_keys( array_keys( $post ), null );
			}
			// Report URLs that never got a usable answer, even when the API responded with a 200.
			if ( !empty( $post ) ) {
				global $sentryDSN;
				$body .= "Executing user: " . USERNAME . "\n";
				$body .= "Public IP: " . file_get_contents( "http://ipecho.net/plain" ) . "\n";
				$body .= "Machine Host Name: " . gethostname() . "\n\n";
				$body .= "Error running POST:\r\n";
				$body .= "  Initial Payload: " . implode( "\r\n", $initialPost ) . "\r\n";
				$body .= "  Final Payload: " . implode( "\r\n", $post ) . "\r\n";
				$body .= "  On URL: $url\r\n";
				$body .= "  Using Headers: \"Wayback-Api-Version: 2\"\r\n";
				$body .= "	Response Code: " . $returnArray['code'] . "\r\n";
				$body .= "	Headers:\r\n";
				foreach ( $returnArray['headers'] as $header => $value ) $body .= "		$header: $value\r\n";
				$body .= "	Curl Errors Encountered: " . $returnArray['error'] . "\r\n";
				$body .= "	Body:\r\n";
				$body .= "$t\r\n\r\n";
				if ( !empty( $sentryDSN ) ) {
					try {
						throw new AvailabilityException( $body, $returnArray['code'] );
					} catch ( AvailabilityException $e ) {
						captureException( $e );
					}
				} else {
					self::sendMail( TO, FROM, "Errors encountered while querying the availability API!!", $body );
				}
			}
		}

		// Always return what was gathered; a bad final attempt must not discard earlier results.
		return $returnArray;
	}

	/**
	 * Parse the http headers returned in a request
	 *
	 * @param string $header header string returned from a web request.
	 *
	 * @access    protected
	 * @return array Associative array of the header
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	protected static function http_parse_headers( $header ) {
		$header = preg_replace( '/http\/\d\.\d\s\d{3}.*?\n/i', "", $header );
		$header = explode( "\n", $header );
		$returnArray = [];
		foreach ( $header as $id => $item ) $header[$id] = explode( ":", $item, 2 );
		foreach ( $header as $id => $item ) if ( count( $item ) == 2 ) $returnArray[trim( $item[0] )] = trim( $item[1] );

		return $returnArray;
	}

	/**
	 * Retrieve respective archives of the given URLs
	 *
	 * @access    public
	 *
	 * @param array $data A collection of URLs to search for.
	 *
	 * @return array Result data and errors encountered during the process. Index keys are preserved.
	 *
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 */
	public function retrieveArchive( $data ) {
		$checkIfDead = new CheckIfDead();
		$returnArray = [ 'result' => [], 'errors' => [] ];
		$getURLs = [];
		$cdxMaster = !(bool)THROTTLECDXREQUESTS;
		$centralised = false;
		// Check to see if the DB can deliver the needed information already
		foreach ( $data as $id => $item ) {
			// Skip over archive.org URLs
			if ( self::isHostOf( parse_url( $item[0], PHP_URL_HOST ), 'archive.org' ) ) {
				$returnArray['result'][$id] = false;
				$this->db->dbValues[$id]['has_archive'] = 0;
				$this->db->dbValues[$id]['archived'] = 0;
				continue;
			}
			if ( isset( $this->db->dbValues[$id]['has_archive'] ) && $this->db->dbValues[$id]['has_archive'] == 1 ) {
				if ( API::isArchive( $this->db->dbValues[$id]['archive_url'], $metadata ) &&
					!isset( $metadata['invalid_archive'] ) &&
					( empty( $metadata['url'] ) || self::isSnapshotOf( $metadata['url'], $item[0] ) ) ) {
					$returnArray['result'][$id]['archive_url'] = $this->db->dbValues[$id]['archive_url'];
					$returnArray['result'][$id]['archive_time'] = $this->db->dbValues[$id]['archive_time'];
					unset( $metadata );
					continue;
				} else {
					// If we have metadata, it means we are choosing to ignore what's in the DB.
					$metadatas[$id] = $metadata;
					unset( $metadata );
				}
			} elseif ( isset( $this->db->dbValues[$id]['archived'] ) && $this->db->dbValues[$id]['archived'] == 0 ) {
				$returnArray['result'][$id] = false;
				$this->db->dbValues[$id]['has_archive'] = 0;
				continue;
			}
			// If not proceed to API calls
			$url = $item[0];
			$time = $item[1];
			$url = urlencode( $url );
			// Fetch a snapshot preceding the time a URL was accessed on wiki.
			$getURLs[$id] = "url=$url" . ( !is_null( $time ) ? "&timestamp=" . date( 'YmdHis', $time ) : "" ) .
				"&closest=before&statuscodes=200&statuscodes=203&statuscodes=206&tag=$id";
		}
		if ( empty( $getURLs ) ) return $returnArray;
		$res = $this->lookupArchiveSnapshots( $getURLs, $cdxMaster, $centralised );
		if ( !empty( $res['results'] ) ) {
			foreach ( $getURLs as $id => $post ) {
				if ( !is_null( $res['results'][$id] ) ) {
					$match = [];
					if ( !empty( $res['results'][$id] ) ) {
						preg_match( '/\/\/(?:web\.|wayback\.)?archive\.org(?:\/web)?\/(\d*?)\/(\S*)/i',
							str_replace( " ", "%20", $res['results'][$id]['url'] ), $match
						);
					}
					// A snapshot of some other page is no archive of this one.  Look further instead of using it.
					if ( !empty( $match ) && self::isSnapshotOf( $match[2], $data[$id][0] ) ) {
						// We have a result.  Save it in the DB, and return the value.
						$this->db->dbValues[$id]['archive_url'] =
						$returnArray['result'][$id]['archive_url'] = "https://web.archive.org/web/" . $match[1] . "/" .
							$checkIfDead->sanitizeURL( $match[2], true, true
							);
						$this->db->dbValues[$id]['archive_time'] =
						$returnArray['result'][$id]['archive_time'] = strtotime( $res['results'][$id]['timestamp'] );
						$this->db->dbValues[$id]['has_archive'] = 1;
						$this->db->dbValues[$id]['archived'] = 1;
						$this->db->dbValues[$id]['archivable'] = 1;
						unset( $getURLs[$id] );
					} else {
						// We don't see if we can get an archive from after the access time.
						$url = urlencode( $data[$id][0] );
						$time = $data[$id][1];
						$getURLs[$id] =
							"url=$url" . ( !is_null( $time ) ? "&timestamp=" . date( 'YmdHis', $time ) : "" ) .
							"&closest=after&statuscodes=200&statuscodes=203&statuscodes=206&tag=$id";
					}
				} else {
					$getURLs[$id] = "url=" . urlencode( $data[$id][0] ) .
						( !is_null( $data[$id][1] ) ? "&timestamp=" . date( 'YmdHis', $data[$id][1] ) :
							"" ) .
						"&statuscodes=200&statuscodes=203&statuscodes=206&tag=$id";
				}
			}
		} else {
			foreach ( $getURLs as $id => $junk ) {
				$returnArray['result'][$id] = null;
			}

			return $returnArray;
		}
		$res = null;
		unset( $res );
		if ( !empty( $getURLs ) ) {
			$res = $this->lookupArchiveSnapshots( $getURLs, $cdxMaster, $centralised );
			if ( !empty( $res['results'] ) ) {
				foreach ( $getURLs as $id => $post ) {
					if ( isset( $res['runtime_errors'][$id] ) ) {
						$returnArray['errors'][$id] = $res['runtime_errors'][$id];
					}
					if ( !is_null( $res['results'][$id] ) ) {
						$match = [];
						if ( !empty( $res['results'][$id] ) ) {
							preg_match( '/\/\/(?:web\.|wayback\.)?archive\.org(?:\/web)?\/(\d*?)\/(\S*)/i',
								str_replace( " ", "%20", $res['results'][$id]['url'] ), $match
							);
						}
						if ( !empty( $res['results'][$id] ) &&
							( empty( $match ) || !self::isSnapshotOf( $match[2], $data[$id][0] ) ) ) {
							// The API answered with a snapshot of a different page.  That doesn't prove there is
							// no archive of this one, so leave it unknown and don't record anything.
							$returnArray['result'][$id] = null;
							$returnArray['errors'][$id] = "Snapshot " . $res['results'][$id]['url'] .
								" does not match " . $data[$id][0];
						} elseif ( !empty( $res['results'][$id] ) ) {
							// We have a result.  Save it in the DB, and return the value.
							$this->db->dbValues[$id]['archive_url'] =
							$returnArray['result'][$id]['archive_url'] =
								"https://web.archive.org/web/" . $match[1] . "/" .
									$checkIfDead->sanitizeURL( $match[2],
										true, true
									);
							$this->db->dbValues[$id]['archive_time'] =
							$returnArray['result'][$id]['archive_time'] =
								strtotime( $res['results'][$id]['timestamp'] );
							$this->db->dbValues[$id]['has_archive'] = 1;
							$this->db->dbValues[$id]['archived'] = 1;
							$this->db->dbValues[$id]['archivable'] = 1;
						} elseif ( !isset( $metadatas[$id] ) ) {
							// No results.  Mark so in the DB and return it.
							$returnArray['result'][$id] = false;
							$this->db->dbValues[$id]['has_archive'] = 0;
							$this->db->dbValues[$id]['archived'] = 0;
						} else {
							$returnArray['result'][$id] = false;
						}
					} else {
						$returnArray['result'][$id] = null;
					}
				}
			} else {
				foreach ( $getURLs as $id => $junk ) {
					$returnArray['result'][$id] = null;
				}

				return $returnArray;
			}
			$res = null;
			unset( $res );
		}

		return $returnArray;
	}

	/** Look up available snapshots for the requested URLs. */
	protected function lookupArchiveSnapshots( $urls, $cdxMaster, $centralised ) {
		return self::CDXQuery( $urls, $cdxMaster, $centralised );
	}

	/**
	 * Determine if a snapshot's original URL is the same resource as the URL being cited.
	 * Archives normalize URLs before matching captures, so differences in scheme, a leading www., default ports,
	 * letter case, percent-encoding, trailing slashes, fragments, and query parameter order are ignored.
	 *
	 * @param string $snapshotURL The original URL recorded with the snapshot
	 * @param string $url The URL being cited
	 *
	 * @access    public
	 * @static
	 * @return bool False only when the two URLs clearly point to different resources.
	 */
	public static function isSnapshotOf( $snapshotURL, $url ) {
		$snapshotKey = self::snapshotComparisonKey( $snapshotURL );
		$urlKey = self::snapshotComparisonKey( $url );
		// When either URL can't be broken down, there is nothing to compare, so don't reject the snapshot.
		if ( $snapshotKey === false || $urlKey === false ) return true;

		return $snapshotKey === $urlKey;
	}

	/**
	 * Build the normalized form of a URL that isSnapshotOf() compares.
	 *
	 * @param string $url URL to normalize
	 *
	 * @access    protected
	 * @static
	 * @return string|false The comparison key, or false if the URL has no host.
	 */
	protected static function snapshotComparisonKey( $url ) {
		$url = trim( html_entity_decode( (string)$url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$url = preg_replace( '/#.*/s', '', $url );
		for ( $i = 0; $i < 3 && ( $decoded = rawurldecode( $url ) ) !== $url; $i++ ) $url = $decoded;
		if ( !preg_match( '~^(?:[a-z][a-z0-9+.\-]*:)?//~i', $url ) ) $url = "http://$url";
		$parts = parse_url( $url );
		if ( empty( $parts['host'] ) ) return false;
		$host = strtolower( rtrim( $parts['host'], '.' ) );
		if ( preg_match( '/[^\x00-\x7F]/', $host ) ) {
			// Archives store internationalized hosts in punycode.  Without intl the two forms can't be compared.
			if ( !function_exists( 'idn_to_ascii' ) ) return false;
			$host = idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 ) ?: $host;
		}
		$host = preg_replace( '/^www\d*\./', '', $host );
		$port = ( isset( $parts['port'] ) && !in_array( (int)$parts['port'], [ 80, 443 ] ) ) ? ':' . $parts['port'] : '';
		$path = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';
		$query = '';
		if ( isset( $parts['query'] ) ) {
			$pairs = array_filter( explode( '&', str_replace( '+', ' ', $parts['query'] ) ), 'strlen' );
			sort( $pairs );
			if ( !empty( $pairs ) ) $query = '?' . implode( '&', $pairs );
		}

		$key = $host . $port . $path . $query;

		// Every capital sigma counts as σ.  Since PHP 8.3 mb_strtolower() makes it ς at the end of a word.
		$key = str_replace( 'Σ', 'σ', $key );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $key, 'UTF-8' ) : strtolower( $key );
	}

	/**
	 * Check if a host is the given domain or one of its subdomains.  A plain substring check would also accept
	 * look-alike hosts, such as freezepage.com.example.org.
	 *
	 * @param string $host The host to check
	 * @param string $domain The domain it should belong to
	 *
	 * @access    protected
	 * @static
	 * @return bool
	 */
	protected static function isHostOf( $host, $domain ) {
		$host = strtolower( rtrim( (string)$host, '.' ) );
		$domain = strtolower( $domain );
		if ( $host === $domain ) return true;

		return strlen( $host ) > strlen( $domain ) &&
		       substr_compare( $host, ".$domain", -( strlen( $domain ) + 1 ) ) === 0;
	}

	/**
	 * Determine if the URL is a common archive, and attempts to resolve to original URL.
	 *
	 * @param string $url The URL to test
	 * @param array $data The data about the URL to pass back
	 * @param bool $force Force lookups instead of using cached resolver data
	 *
	 * @access    public
	 * @static
	 * @return bool True if it is an archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function isArchive( $url, &$data, $force = false ) {
		$seen = [];
		if ( $data !== false ) return self::resolveArchiveChain( $url, $data, $force, $seen );
		// PHP is about to stop turning false into an array when something is added to it.
		$found = [];
		if ( !self::resolveArchiveChain( $url, $found, $force, $seen ) ) return false;
		$data = $found;

		return true;
	}

	private static function resolveArchiveChain( $url, &$data, $force, &$seen ) {
		// Keep one budget across providers, including aliases returned by a resolver.
		if ( !is_string( $url ) || $url === '' ) return false;
		if ( count( $seen ) >= 8 || isset( $seen[$url] ) ) {
			$data['archive_partially_validated'] = true;
			$data['archive_url'] = $url;
			$data['invalid_archive'] = true;
			$data['archive_time'] = 'x';
			return true;
		}
		$seen[$url] = true;
		// A hacky check for HTML encoded pipes
		$url = str_replace( "&#124;", "|", $url );
		$url = preg_replace( '/#.*/', '', $url );
		$checkIfDead = new CheckIfDead();
		$parts = $checkIfDead->parseURL( $url );
		if ( empty( $parts['host'] ) ) return false;
		// Archives are only ever fetched over HTTP(S).
		if ( !empty( $parts['scheme'] ) && !in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) return false;
		if ( self::isHostOf( $parts['host'], "europarchive.org" ) ||
			self::isHostOf( $parts['host'], "internetmemory.org" ) ) {
			$resolvedData = self::resolveEuropaURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "webarchive.org.uk" ) ) {
			$resolvedData = self::resolveUKWebArchiveURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "archive.is" ) ||
			self::isHostOf( $parts['host'], "archive.today" ) ||
			self::isHostOf( $parts['host'], "archive.fo" ) ||
			self::isHostOf( $parts['host'], "archive.li" ) ||
			self::isHostOf( $parts['host'], "archive.vn" ) ||
			self::isHostOf( $parts['host'], "archive.md" ) ||
			self::isHostOf( $parts['host'], "archive.ph" )
		) {
			$resolvedData = self::resolveArchiveIsURL( $url, $force );
			if ( empty( $resolvedData['archive_url'] ) ) return false;
			$data['iarchive_url'] = $resolvedData['archive_url'];
			$data['invalid_archive'] = true;
		} elseif ( self::isHostOf( $parts['host'], "mementoweb.org" ) ) {
			$resolvedData = self::resolveMementoURL( $url );
		} elseif ( preg_match( '/^(?:www\.)?megalodon\.jp$/i', $parts['host'] ) ) {
			$resolvedData = self::resolveMegalodonURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "webcitation.org" ) ) {
			$resolvedData = self::resolveWebCiteURL( $url, $force );
			if ( empty( $resolvedData['archive_url'] ) ) return false;
			$data['iarchive_url'] = $resolvedData['archive_url'];
			$data['invalid_archive'] = true;
		} elseif ( self::isHostOf( $parts['host'], "yorku.ca" ) ) {
			$resolvedData = self::resolveYorkUURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "archive-it.org" ) ) {
			$resolvedData = self::resolveArchiveItURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "arquivo.pt" ) ) {
			$resolvedData = self::resolveArquivoURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "loc.gov" ) ) {
			$resolvedData = self::resolveLocURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "webharvest.gov" ) ) {
			$resolvedData = self::resolveWebharvestURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "bibalex.org" ) ) {
			$resolvedData = self::resolveBibalexURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "collectionscanada.gc.ca" ) || self::isHostOf( $parts['host'], "collectionscanada.ca" ) ) {
			$resolvedData = self::resolveCollectionsCanadaURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "veebiarhiiv.digar.ee" ) ) {
			$resolvedData = self::resolveVeebiarhiivURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "vefsafn.is" ) ) {
			$resolvedData = self::resolveVefsafnURL( $url );
		} elseif ( in_array( $parts['host'], [ "warp.ndl.go.jp", "warp.da.ndl.go.jp" ], true ) ) {
			$resolvedData = self::resolveWARPURL( $url );
			if ( !empty( $resolvedData ) ) {
				$data['iarchive_url'] = $url;
				$data['invalid_archive'] = true;
			}
		} elseif ( self::isHostOf( $parts['host'], "proni.gov.uk" ) ) {
			$resolvedData = self::resolveProniURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "uni-lj.si" ) ) {
			$resolvedData = self::resolveSpletniURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "stanford.edu" ) ) {
			$resolvedData = self::resolveStanfordURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "nationalarchives.gov.uk" ) ) {
			$resolvedData = self::resolveNationalArchivesURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "parliament.uk" ) ) {
			$resolvedData = self::resolveParliamentUKURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "nlb.gov.sg" ) ) {
			$resolvedData = self::resolveWASURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "perma.cc" ) || self::isHostOf( $parts['host'], "perma-archives.org" ) ) {
			$resolvedData = self::resolvePermaCCURL( $url, $force );
			if ( isset( $resolvedData['archive_partially_validated'] ) ) {
				$data['iarchive_url'] = $url;
				$data['invalid_archive'] = true;
			}
		} elseif ( self::isHostOf( $parts['host'], "bac-lac.gc.ca" ) ) {
			$resolvedData = self::resolveLACURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "webcache.googleusercontent.com" ) ) {
			$resolvedData = self::resolveGoogleURL( $url );
			if ( empty( $resolvedData['archive_url'] ) ) return false;
			$data['iarchive_url'] = $resolvedData['archive_url'];
			$data['invalid_archive'] = true;
		} elseif ( self::isHostOf( $parts['host'], "nla.gov.au" ) ) {
			$resolvedData = self::resolveNLAURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "wikiwix.com" ) ) {
			$resolvedData = self::resolveWikiwixURL( $url, $force );
		} elseif ( self::isHostOf( $parts['host'], "freezepage.com" ) ) {
			$resolvedData = self::resolveFreezepageURL( $url, $force );
		} elseif ( self::isHostOf( $parts['host'], "webrecorder.io" ) ||
			strcasecmp( $parts['host'], "conifer.rhizome.org" ) === 0 ) {
			$resolvedData = self::resolveWebRecorderURL( $url );
		} elseif ( self::isHostOf( $parts['host'], "webarchive.org.uk" ) ) {
			$resolvedData = self::resolveWebarchiveUKURL( $url );
		} elseif ( self::isHostOf( $parts['host'], 'ghostarchive.org' ) ) {
			$resolvedData = self::resolveGhostArchive( $url, $force );
			if ( isset( $resolvedData['archive_partially_validated'] ) ) {
				$data['iarchive_url'] = $url;
				$data['invalid_archive'] = true;
			}
		} elseif ( self::isHostOf( $parts['host'], "archive.org" ) ||
			self::isHostOf( $parts['host'], "waybackmachine.org" )
		) {
			$resolvedData = self::resolveWaybackURL( $url );
			// A time of 0, from a link with 19700101000000, is as unknown as "x".
			if ( isset( $resolvedData['archive_time'] ) && in_array( $resolvedData['archive_time'], [ "x", 0 ], true ) ) {
				$data['iarchive_url'] = $resolvedData['archive_url'];
				$data['invalid_archive'] = true;
			}
		} else return false;
		if ( !is_array( $resolvedData ) ||
			( isset( $resolvedData['url'] ) && !is_string( $resolvedData['url'] ) ) ||
			( isset( $resolvedData['archive_url'] ) && !is_string( $resolvedData['archive_url'] ) ) ) return false;
		if ( !isset( $resolvedData['archive_partially_validated'] ) ) {
			if ( empty( $resolvedData['url'] ) ) return false;
			if ( empty( $resolvedData['archive_url'] ) ) return false;
			if ( empty( $resolvedData['archive_time'] ) ) return false;
		} else {
			$data['archive_partially_validated'] = true;
		}
		if ( !empty( $resolvedData['archive_time'] ) ) {
			if ( $resolvedData['archive_time'] < 820454400 || $resolvedData['archive_time'] > time() ) {
				$data['iarchive_url'] = $resolvedData['archive_url'];
				$data['invalid_archive'] = true;
				$resolvedData['archive_time'] = "x";
			}
		}
		if ( empty( $resolvedData['archive_host'] ) ) return false;
		if ( isset( $resolvedData['convert_archive_url'] ) ) {
			$data['convert_archive_url'] = $resolvedData['convert_archive_url'];
		}
		if ( isset( $resolvedData['converted_encoding_only'] ) ) {
			$data['converted_encoding_only'] = $resolvedData['converted_encoding_only'];
		}
		if ( !empty( $resolvedData['url'] ) && self::resolveArchiveChain( $resolvedData['url'], $temp, false, $seen ) ) {
			if ( empty( $temp['url'] ) ) {
				$data['archive_partially_validated'] = true;
				$data['invalid_archive'] = true;
				$data['archive_url'] = $url;
				$data['archive_time'] = 'x';
				$data['archive_type'] = 'invalid';
				$data['old_archive'] = $url;
				$data['iarchive_url'] = $url;
				unset( $data['url'], $data['archive_host'] );
				return true;
			}
			$data['url'] = $checkIfDead->sanitizeURL( $temp['url'], true );
			if ( !isset( $temp['invalid_archive'] ) && isset( $data['invalid_archive'] ) ) {
				$resolvedData['archive_url'] = $temp['archive_url'];
				$resolvedData['archive_time'] = $temp['archive_time'];
				$resolvedData['archive_host'] = $temp['archive_host'];
				unset( $data['invalid_archive'], $data['iarchive_url'] );
			}
			$data['archive_url'] = $resolvedData['archive_url'];
			$data['archive_time'] = $resolvedData['archive_time'];
			$data['archive_host'] = $resolvedData['archive_host'];
			if ( !empty( $resolvedData['aliases'] ) ) {
				if ( !isset( $data['aliases'] ) ) $data['aliases'] = [];
				$data['aliases'] = array_merge( $data['aliases'], $resolvedData['aliases'] );
			}
			if ( isset( $resolvedData['fast_resolve'] ) ) $data['fast_resolve'] = $resolvedData['fast_resolve'];
		} else {
			if ( !empty( $resolvedData['url'] ) ) $data['url'] = $checkIfDead->sanitizeURL( $resolvedData['url'], true );
			$data['archive_url'] = $resolvedData['archive_url'];
			if ( !empty( $resolvedData['archive_time'] ) ) $data['archive_time'] = $resolvedData['archive_time'];
			else $data['archive_time'] = "x";
			$data['archive_host'] = $resolvedData['archive_host'];
			if ( !empty( $resolvedData['aliases'] ) ) $data['aliases'] = $resolvedData['aliases'];
			if ( isset( $resolvedData['fast_resolve'] ) ) $data['fast_resolve'] = $resolvedData['fast_resolve'];
		}
		$data['old_archive'] = $url;
		if ( isset( $data['invalid_archive'] ) ) {
			$data['archive_type'] = "invalid";
			unset( $data['archive_host'] );
		}

		return true;
	}

	/**
	 * Retrieves URL information given a Europarchive URL
	 *
	 * @access    public
	 *
	 * @param string $url A Europarchive URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveEuropaURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/(?:collection\.europarchive\.org|collections\.internetmemory\.org)\/nli\/(\d*)\/(\S*)/i',
			$url, $match
		) ) {
			/*$returnArray['archive_url'] = "http://collections.internetmemory.org/nli/" . $match[1] . "/" .
			                              $match[2];*/
			$returnArray['archive_url'] = "https://wayback.archive-it.org/10702/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			// $returnArray['archive_host'] = "europarchive";
			$returnArray['archive_host'] = "archiveit";
			$returnArray['force'] = true;
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a UK Web Archive URL
	 *
	 * @access    public
	 *
	 * @param string $url A UK Web Archive URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveUKWebArchiveURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/www\.webarchive\.org\.uk\/wayback\/archive\/([^\s\/]*)(?:\/(\S*))?/i', $url, $match ) ) {
			$returnArray['archive_url'] = "https://www.webarchive.org.uk/wayback/archive/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = self::parseArchiveTime( $match[1] );
			$returnArray['archive_host'] = "ukwebarchive";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Read the date in an archive URL or template, except for two forms that PHP 7 couldn't read: a date that a time
	 * follows directly, as in 2012-12-30-123456, which newer versions take for a time zone offset with seconds, and a year
	 * with the number of a day.
	 *
	 * @param string $time The date as it's written there
	 *
	 * @access    public
	 * @static
	 * @return int|false The timestamp, or false if it can't be read
	 */
	public static function parseArchiveTime( $time ) {
		return preg_match( '/[+-]\d\d:?\d\d:?\d\d$|^\d{4}-\d{3}$/', $time ) ? false : strtotime( $time );
	}

	/**
	 * Check if a URL points to one of archive.today's domains, over HTTP(S).
	 *
	 * @param string $url The URL to check
	 *
	 * @access    protected
	 * @static
	 * @return bool
	 */
	protected static function isArchiveTodayURL( $url ) {
		$checkIfDead = new CheckIfDead();
		$parts = $checkIfDead->parseURL( $url );
		if ( empty( $parts['host'] ) ) return false;
		if ( !empty( $parts['scheme'] ) && !in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) {
			return false;
		}
		foreach ( [ 'archive.is', 'archive.today', 'archive.fo', 'archive.li', 'archive.vn', 'archive.md', 'archive.ph' ]
		          as $domain ) {
			if ( self::isHostOf( $parts['host'], $domain ) ) return true;
		}

		return false;
	}

	/**
	 * Retrieves URL information given an archive.is URL
	 *
	 * @access    public
	 *
	 * @param string $url An archive.is URL that goes to an archive.
	 * @param bool $force
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveArchiveIsURL( $url, $force ) {
		$checkIfDead = new CheckIfDead();
		$returnArray = [];
		$hops = 0;
		$startURL = $url;
		archiveisrestart:
		if ( preg_match( '/\/\/((?:www\.)?archive.(?:is|today|fo|li|vn|ph|md))\/([0-9.\-\:]*?)\/(\S+)/i', $url, $match
		) ) {
			if ( ( $timestamp = self::parseArchiveTime( $match[2] ) ) === false ) {
				$timestamp =
					strtotime( $match[2] = ( is_numeric( preg_replace( '/[\.\-\:\s]/i', "", $match[2] ) ) ?
						preg_replace( '/[\.\-\s]/i', "", $match[2] ) : $match[2] )
					);
			}
			$oldurl = $match[3];
			$returnArray['archive_time'] = $timestamp;
			$returnArray['url'] = $oldurl;
			if ( isset( $aliasURLs ) ) foreach ( $aliasURLs as $tURL ) {
				$returnArray['aliases'][] = $checkIfDead->sanitizeURL( $tURL, true );
			}
			$returnArray['archive_url'] = "https://archive.today/" . $match[2] . "/" . $match[3];
			$returnArray['archive_host'] = "archiveis";
			if ( isset( $fastResolve ) ) $returnArray['fast_resolve'] = $fastResolve;
			else $returnArray['fast_resolve'] = false;
			if ( $returnArray['fast_resolve'] || isset( $originalURL ) ) $returnArray['convert_archive_url'] = true;
			if ( isset( $originalURL ) ) DB::accessArchiveCache( $originalURL, $returnArray['archive_url'] );

			return $returnArray;
		}
		// Only ever fetch archive.today pages, and don't follow links forever.
		if ( ++$hops > 5 || !self::isArchiveTodayURL( $url ) ) goto archiveisgiveup;
		if ( !$force && ( $newURL = DB::accessArchiveCache( $url ) ) !== false ) {
			$url = $newURL;
			$fastResolve = true;
			goto archiveisrestart;
		}
		if ( IAVERBOSE ) echo "Making query: $url\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'archive.today',
				'ract' => 'resolve_archive',
				'sact' => '',
				'cm' => "APII::resolveArchiveIsUrl()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( $url, [], false, false, [], [], $metricsArray, 10 );
		if ( preg_match( '/\<input id\=\"SHARE_LONGLINK\".*?value\=\"(.*?)\"\/\>/i', $data, $match ) ) {
			$originalURL = $url;
			// These flags leave &#039; alone, as the default did before PHP 8.1.
			if ( preg_match( '/>Redirected from<\/td>.*?readonly value="(.*?)"/im', $data, $aMatch ) ) {
				$aliasURLs[] = htmlspecialchars_decode( $aMatch[1], ENT_COMPAT | ENT_HTML401 );
			}
			$url = htmlspecialchars_decode( $match[1], ENT_COMPAT | ENT_HTML401 );
			$fastResolve = false;
			goto archiveisrestart;
		}
		archiveisgiveup:
		if ( !self::isArchiveTodayURL( $url ) ) $url = $startURL;
		if ( empty( $returnArray ) ) {
			// Archive provider is not responding to queries
			if ( preg_match( '/\/\/((?:www\.)?archive.(?:is|today|fo|li|vn|ph|md))/i', $url, $match ) ) {
				$returnArray['archive_url'] = $url;
				$returnArray['archive_host'] = "archiveis";
				$returnArray['archive_partially_validated'] = true;
				$returnArray['fast_resolve'] = false;
			}
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a memento URL
	 *
	 * @access    public
	 *
	 * @param string $url A memento URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveMementoURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/timetravel\.mementoweb\.org\/(?:memento|api\/json)\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = "https://timetravel.mementoweb.org/memento/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "memento";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Megalodon URL.
	 *
	 * Megalodon does not expose a stable documented lookup or capture interface, so this
	 * resolver only recognizes and normalizes existing replay and reference URLs.
	 *
	 * @access    public
	 *
	 * @param string $url A Megalodon URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveMegalodonURL( $url ) {
		$returnArray = [];
		if ( preg_match(
			'/^https?:\/\/(?:www\.)?megalodon\.jp\/(ref\/)?(\d{4})-(\d{4})-(\d{4})-(\d{2})\/((?:https?|ftp):\/\/.+)$/i',
			$url,
			$match
		) ) {
			$timestamp = $match[2] . $match[3] . $match[4] . $match[5];
			$date = DateTime::createFromFormat( '!YmdHis', $timestamp, new DateTimeZone( 'UTC' ) );
			$errors = DateTime::getLastErrors();
			if ( $date === false || ( $errors !== false &&
				( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) ) {
				return $returnArray;
			}

			$originalURL = html_entity_decode( $match[6], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$returnArray['archive_url'] = "https://megalodon.jp/" . $match[1] . $match[2] . "-" . $match[3] .
				"-" . $match[4] . "-" . $match[5] . "/" . $originalURL;
			$returnArray['url'] = $originalURL;
			$returnArray['archive_time'] = $date->getTimestamp();
			$returnArray['archive_host'] = "megalodon";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a webcite URL
	 *
	 * @access    public
	 *
	 * @param string $url A webcite URL that goes to an archive.
	 * @param bool $force
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveWebCiteURL( $url, $force ) {
		$checkIfDead = new CheckIfDead();
		$returnArray = [];
		$visited = [];
		webcitebegin:
		if ( !self::acceptResolverURL( $url, $visited ) ) return [];
		unset( $oldurl, $timestamp, $args );
		// Try and decode the information from the URL first
		if ( preg_match( '/\/\/(?:www\.)?webcitation.org\/(query|\S*?)\?(\S+)/i', $url, $match ) ) {
			if ( $match[1] != "query" ) {
				$args['url'] = rawurldecode( preg_replace( "/url\=/i", "", $match[2], 1 ) );
				if ( strlen( $match[1] ) === 9 ) {
					$timestamp = substr( (string)self::to10( $match[1], 62 ), 0, 10 );
				} else $timestamp = substr( $match[1], 0, 10 );
			} else {
				$args = explode( '&', $match[2] );
				$temp = [];
				foreach ( $args as $arg ) {
					$arg = explode( '=', $arg, 2 );
					if ( !isset( $arg[1] ) ) continue;
					$temp[urldecode( $arg[0] )] = urldecode( $arg[1] );
				}
				$args = $temp;
				if ( isset( $args['id'] ) ) {
					if ( strlen( $args['id'] ) === 9 ) {
						$timestamp =
							substr( (string)self::to10( $args['id'], 62 ), 0, 10 );
					} else $timestamp = substr( $args['id'], 0, 10 );
				} elseif ( isset( $args['date'] ) ) $timestamp = self::parseArchiveTime( $args['date'] );
			}
			if ( isset( $args['url'] ) ) {
				$oldurl = $args['url'];
				$oldurl = str_replace( "[", "%5b", $oldurl );
				$oldurl = str_replace( "]", "%5d", $oldurl );
			}
			if ( isset( $oldurl ) && isset( $timestamp ) && $timestamp !== false ) {
				$returnArray['archive_time'] = $timestamp;
				$returnArray['url'] = $oldurl;
				if ( $match[1] == "query" ) {
					$returnArray['archive_url'] = "https:" . $match[0];
				} else {
					$returnArray['archive_url'] = "https://www.webcitation.org/{$match[1]}?url=$oldurl";
				}
				$returnArray['archive_host'] = "webcite";
				if ( isset( $fastResolve ) ) $returnArray['fast_resolve'] = $fastResolve;
				else $returnArray['fast_resolve'] = false;
				if ( $returnArray['fast_resolve'] ) $returnArray['convert_archive_url'] = true;

				return $returnArray;
			}
		}
		if ( !$force && ( $newURL = DB::accessArchiveCache( $url ) ) !== false && !empty( $newURL ) ) {
			$url = $newURL;
			$fastResolve = true;
			goto webcitebegin;
		}
		if ( preg_match( '/\/\/(?:www\.)?webcitation.org\/query\?(\S*)/i', $url, $match ) ) {
			$query = "https:" . $match[0] . "&returnxml=true";
		} elseif ( preg_match( '/\/\/(?:www\.)?webcitation.org\/(\S*)/i', $url, $match ) ) {
			$query = "https://www.webcitation.org/query?returnxml=true&id=" . $match[1];
		} else return $returnArray;
		if ( IAVERBOSE ) echo "Making query: $query\n";
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'webcitation',
				'ract' => 'resolve_archive',
				'sact' => '',
				'cm' => "APII::resolveWebCiteURL()"
			],
			'aggregation_fields' => [
			]
		];
		$data = self::makeHTTPRequest( $query, [], false, false, [], [], $metricsArray );
		$data = preg_replace( '/\<br\s\/\>\n\<b\>.*? on line \<b\>\d*\<\/b\>\<br\s\/\>/i', "", $data );
		$data = trim( $data );
		$xml_parser = xml_parser_create();
		xml_parse_into_struct( $xml_parser, $data, $vals );
		$webciteID = false;
		$webciteURL = false;
		foreach ( $vals as $val ) {
			if ( $val['tag'] == "TIMESTAMP" && isset( $val['value'] ) ) {
				$returnArray['archive_time'] =
					strtotime( $val['value'] );
			}
			if ( $val['tag'] == "ORIGINAL_URL" && isset( $val['value'] ) ) $returnArray['url'] = $val['value'];
			if ( $val['tag'] == "REDIRECTED_TO_URL" && isset( $val['value'] ) ) {
				$returnArray['url'] = $val['value'];
			}
			if ( $val['tag'] == "WEBCITE_ID" && isset( $val['value'] ) ) $webciteID = $val['value'];
			if ( $val['tag'] == "WEBCITE_URL" && isset( $val['value'] ) ) $webciteURL = $val['value'];
			if ( $val['tag'] == "RESULT" && $val['type'] == "close" ) break;
		}
		if ( empty( $returnArray['url'] ) || empty( $returnArray['archive_time'] ) ||
		     ( $webciteURL === false && $webciteID === false ) ) {
			return [
				'archive_url' => $url,
				'archive_host' => 'webcite',
				'archive_partially_validated' => true,
				'fast_resolve' => false
			];
		}
		if ( $webciteURL !== false ) {
			$returnArray['archive_url'] =
				$webciteURL . "?url=" . $checkIfDead->sanitizeURL( $returnArray['url'], true );
		} elseif ( is_string( $webciteID ) && ( $encodedID = self::toBase( $webciteID, 62 ) ) !== '' ) {
			$returnArray['archive_url'] =
				"https://www.webcitation.org/" . $encodedID . "?url=" .
				$checkIfDead->sanitizeURL( $returnArray['url'] );
		} else return [];
		$returnArray['archive_host'] = "webcite";
		$returnArray['convert_archive_url'] = true;
		DB::accessArchiveCache( $url, $returnArray['archive_url'] );
		$returnArray['fast_resolve'] = false;

		return $returnArray;
	}

	/**
	 * Convert any base number, up to 62, to base 10.  Only does whole numbers.
	 *
	 * @access public
	 * @static
	 *
	 * @param     $num Based number to convert
	 * @param int $b Base to convert from
	 *
	 * @return string New base 10 number
	 */
	public static function to10( $num, $b = 62 ) {
		$base = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
		$limit = strlen( $num );
		// An empty string gives false.  Since PHP 8.0 strpos() would find it at position 0.
		$res = $limit > 0 ? strpos( $base, $num[0] ) : false;
		for ( $i = 1; $i < $limit; $i++ ) {
			$res = $b * $res + strpos( $base, $num[$i] );
		}

		return $res;
	}

	/**
	 * Convert a base 10 number to any base up to 62.  Only does whole numbers.
	 *
	 * @access public
	 * @static
	 *
	 * @param     $num Decimal to convert
	 * @param int $b Base to convert to
	 *
	 * @return string New base number
	 */
	public static function toBase( $num, $b = 62 ) {
		if ( !is_int( $b ) || $b < 2 || $b > 62 ) return '';
		if ( is_string( $num ) ) {
			if ( !preg_match( '/^[0-9]+$/D', $num ) ) return '';
			$digits = ltrim( $num, '0' );
			$num = (int)$digits;
			if ( $digits !== '' && (string)$num !== $digits ) return '';
		} elseif ( is_float( $num ) ) {
			// The generator also passes whole numbers returned by floor().
			if ( !is_finite( $num ) || $num < 0 || $num >= PHP_INT_MAX || (float)(int)$num !== $num ) return '';
			$num = (int)$num;
		}
		if ( !is_int( $num ) || $num < 0 ) return '';
		$base = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
		$res = '';
		do {
			$res = $base[$num % $b] . $res;
			$num = intdiv( $num, $b );
		} while ( $num );

		return $res;
	}

	/**
	 * Retrieves URL information given a York University URL
	 *
	 * @access    public
	 *
	 * @param string $url A York University URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveYorkUURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/digital\.library\.yorku\.ca\/wayback\/(\d*)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = "https://digital.library.yorku.ca/wayback/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "yorku";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Archive It URL
	 *
	 * @access    public
	 *
	 * @param string $url An Archive It URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveArchiveItURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/(?:wayback\.)?archive-it\.org\/(\d*|all)\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] =
				"https://wayback.archive-it.org/" . $match[1] . "/" . $match[2] . "/" .
				$match[3];
			$returnArray['url'] = $match[3];
			$returnArray['archive_time'] = strtotime( $match[2] );
			$returnArray['archive_host'] = "archiveit";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given an Arquivo URL
	 *
	 * @access    public
	 *
	 * @param string $url A Arquivo URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveArquivoURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/arquivo.pt\/(?:wayback|noFrame)\/(?:wayback|replay\/)?(\d*?)(?:mp_)?\/(\S*)/i', $url,
			$match
		) ) {
			$returnArray['archive_url'] =
				"http://arquivo.pt/wayback/" . $match[1] . "/" . $match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "arquivo";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a LOC URL
	 *
	 * @access    public
	 *
	 * @param string $url A LOC URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveLocURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/webarchive.loc.gov\/(?:all\/|lcwa\d{4}\/)(\d*?)\/(\S*)/i', $url, $match ) ) {
			$archiveScheme = stripos( $url, "https://" ) === 0 ? "https://" : "http://";
			$returnArray['archive_url'] = $archiveScheme . "webarchive.loc.gov/all/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "loc";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Webharvest URL
	 *
	 * @access    public
	 *
	 * @param string $url A Webharvest URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveWebharvestURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/(?:www.)?webharvest.gov\/(.*?)\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = "https://www.webharvest.gov/" . $match[1] . "/" . $match[2] . "/" .
				$match[3];
			$returnArray['url'] = $match[3];
			$returnArray['archive_time'] = strtotime( $match[2] );
			$returnArray['archive_host'] = "warbharvest";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Bibalex URL
	 *
	 * @access    public
	 *
	 * @param string $url A Bibalex URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveBibalexURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/(?:web\.)?(?:archive|petabox)\.bibalex\.org(?:\:80)?(?:\/web)?\/(\d*?)\/(\S*)/i', $url,
			$match
		) ) {
			$returnArray['archive_url'] = "http://web.archive.bibalex.org/web/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "bibalex";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Collections Canada URL
	 *
	 * @access    public
	 *
	 * @param string $url A Collections Canada URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveCollectionsCanadaURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/(?:www\.)?collectionscanada(?:\.gc)?\.ca\/(?:archivesweb|webarchives)\/(\d*?)\/(\S*)/i',
			$url, $match
		) ) {
			/*$returnArray['archive_url'] =
				"https://www.collectionscanada.gc.ca/webarchives/" . $match[1] . "/" .
				$match[2];*/
			$returnArray['archive_url'] =
				"http://webarchive.bac-lac.gc.ca:8080/wayback/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			// $returnArray['archive_host'] = "collectionscanada";
			$returnArray['archive_host'] = "lacarchive";
			$returnArray['force'] = true;
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Veebiarhiiv URL
	 *
	 * @access    public
	 *
	 * @param string $url A Veebiarhiiv URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveVeebiarhiivURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/veebiarhiiv\.digar\.ee\/a\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = "http://veebiarhiiv.digar.ee/a/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "veebiarhiiv";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Vefsafn URL
	 *
	 * @access    public
	 *
	 * @param string $url A Vefsafn URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveVefsafnURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/^(?:https?:)?\/\/(?:www\.)?vefsafn\.is\/(?:is|en)\/(\d{14})(?:[a-z_]+)?\/((?:https?|ftp):\/\/\S+)/i', $url, $match ) ) {
			$date = DateTime::createFromFormat( '!YmdHis', $match[1], new DateTimeZone( 'UTC' ) );
			$errors = DateTime::getLastErrors();
			if ( $date === false || ( $errors !== false &&
				( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) ) return $returnArray;
			$returnArray['archive_url'] = $url;
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = $date->getTimestamp();
			$returnArray['archive_host'] = "vefsafn";
		} elseif ( preg_match( '/\/\/wayback\.vefsafn\.is\/wayback\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = "http://wayback.vefsafn.is/wayback/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "vefsafn";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Recognize WARP captures whose archived date is not in the URL.
	 *
	 * @param string $url A National Diet Library WARP replay URL.
	 * @return array Partially validated archive details.
	 */
	public static function resolveWARPURL( $url ) {
		if ( !preg_match( '/^https?:\/\/warp(?:\.da)?\.ndl\.go\.jp\/(?:collections\/content\/)?info:ndljp\/pid\/\d+\/\S+$/i', $url ) ) return [];

		return [
			'archive_url' => $url,
			'archive_host' => 'warp',
			'archive_partially_validated' => true
		];
	}

	/**
	 * Retrieves URL information given a Proni URL
	 *
	 * @access    public
	 *
	 * @param string $url A Proni URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveProniURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/webarchive\.proni\.gov\.uk\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			/*$returnArray['archive_url'] = "http://webarchive.proni.gov.uk/" . $match[1] . "/" .
			                              $match[2];*/
			$returnArray['archive_url'] = "https://wayback.archive-it.org/11112/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			// $returnArray['archive_host'] = "proni";
			$returnArray['archive_host'] = "archiveit";
			$returnArray['force'] = true;
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Spletni URL
	 *
	 * @access    public
	 *
	 * @param string $url A Spletni URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveSpletniURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/nukrobi2\.nuk\.uni-lj\.si:8080\/wayback\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = "http://nukrobi2.nuk.uni-lj.si:8080/wayback/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "spletni";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Stanford URL
	 *
	 * @access    public
	 *
	 * @param string $url A Stanford URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveStanfordURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/(?:sul-)?swap(?:\-prod)?\.stanford\.edu\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] =
				"https://swap.stanford.edu/" . $match[1] . "/" . $match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "stanford";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a National Archives URL
	 *
	 * @access    public
	 *
	 * @param string $url A National Archives URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveNationalArchivesURL( $url ) {
		$returnArray = [];
		// The UK Government Web Archive serves snapshots under a /ukgwa/ path prefix.
		// Keep the prefix so recognized links are not rewritten to the legacy form.
		if ( preg_match( '/\/\/(?:yourarchives|webarchive)\.nationalarchives\.gov\.uk\/(ukgwa\/)?(\d*?)\/(\S*)/i',
			$url, $match
		) ) {
			$archiveScheme = stripos( $url, "https://" ) === 0 ? "https://" : "http://";
			$returnArray['archive_url'] = $archiveScheme . "webarchive.nationalarchives.gov.uk/" .
				strtolower( $match[1] ) . $match[2] . "/" . $match[3];
			$returnArray['url'] = $match[3];
			$returnArray['archive_time'] = strtotime( $match[2] );
			$returnArray['archive_host'] = "nationalarchives";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Parliament UK URL
	 *
	 * @access    public
	 *
	 * @param string $url A Parliament UK URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveParliamentUKURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/webarchive\.parliament\.uk\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = "http://webarchive.parliament.uk/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "parliamentuk";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a WAS URL
	 *
	 * @access    public
	 *
	 * @param string $url A WAS URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveWASURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/eresources\.nlb\.gov\.sg\/webarchives\/wayback\/(\d*?)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] =
				"http://eresources.nlb.gov.sg/webarchives/wayback/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "was";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Perma CC URL
	 *
	 * @access    public
	 *
	 * @param string $url A Perma CC URL that goes to an archive.
	 * @param bool $force
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolvePermaCCURL( $url, $force ) {
		$returnArray = [];
		$inputURL = trim( (string)$url );
		if ( $inputURL === '' ) {
			return $returnArray;
		}
		/*
		 * Parse any supported Perma URL in one pass.
		 *
		 * Returned types:
		 *
		 *   modern_short:
		 *       https://perma.cc/GUID
		 *
		 *   modern_long:
		 *       https://perma.cc/GUID?url=...&ts=YYYYMMDDHHMMSS
		 *
		 *   legacy_warc:
		 *       https://perma-archives.org/warc/YYYYMMDDHHMMSS/https://...
		 *
		 *   legacy_guid:
		 *       A deprecated perma-archives.org form containing a GUID.
		 */
		$parsePermaURL = static function ( $candidateURL ) {
			$result = [
				'matched' => false,
				'type' => false,
				'guid' => false,
				'short_url' => false,
				'metadata_present' => false,
				'metadata_valid' => false,
				'url' => false,
				'archive_time' => false,
				'canonical_url' => false,
				'needs_replacement' => false,
				'raw' => false
			];
			if ( !is_string( $candidateURL ) ) {
				return $result;
			}
			$candidateURL = html_entity_decode(
				trim( $candidateURL ),
				ENT_QUOTES | ENT_HTML5,
				'UTF-8'
			);
			$result['raw'] = $candidateURL;
			/*
			 * One top-level match determines the URL family and captures all
			 * available fields. PREG_UNMATCHED_AS_NULL lets the branches be
			 * distinguished without additional pattern scans.
			 */
			if (
				preg_match(
					'~
				\A
				(?:(?:https?:)?//)
				(?:
					perma\.cc/
					(?<modern_guid>[^/?\#]+)
					/?
					(?:\?(?<modern_query>[^\#]*))?
				|
					perma-archives\.org/
					(?:warc/)?
					(?:
						(?<legacy_timestamp>[0-9]{14})/
						(?<legacy_url>https?://.+)
					|
						(?<legacy_guid>[^/?\#]+)
						(?:/(?<legacy_tail>.*))?
					)
				)
				\z
				~isxD',
					$candidateURL,
					$match,
					PREG_UNMATCHED_AS_NULL
				) !== 1
			) {
				return $result;
			}
			$result['matched'] = true;
			$rawGuid = null;
			$timestamp = null;
			$originalURL = null;
			if ( $match['modern_guid'] !== null ) {
				$rawGuid = $match['modern_guid'];
				if (
					$match['modern_query'] === null ||
					$match['modern_query'] === ''
				) {
					$result['type'] = 'modern_short';
				} else {
					$result['type'] = 'modern_long';
					$result['metadata_present'] = true;
					/*
					 * Parse the query exactly once. Unknown, duplicated,
					 * malformed, or array-shaped fields make the metadata
					 * untrusted, but do not prevent GUID extraction.
					 */
					$queryValues = [];
					$queryValid = true;
					foreach (
						explode( '&', $match['modern_query'] )
						as $queryPart
					) {
						if ( $queryPart === '' ) {
							$queryValid = false;
							break;
						}
						$nameValue = explode( '=', $queryPart, 2 );
						if ( count( $nameValue ) !== 2 ) {
							$queryValid = false;
							break;
						}
						$name = strtolower(
							rawurldecode( $nameValue[0] )
						);
						if (
							( $name !== 'url' && $name !== 'ts' ) ||
							array_key_exists( $name, $queryValues )
						) {
							$queryValid = false;
							break;
						}
						$queryValues[$name] = rawurldecode(
							$nameValue[1]
						);
					}
					if (
						$queryValid &&
						count( $queryValues ) === 2 &&
						isset(
							$queryValues['url'],
							$queryValues['ts']
						)
					) {
						$originalURL = $queryValues['url'];
						$timestamp = $queryValues['ts'];
					}
				}
			} elseif ( $match['legacy_timestamp'] !== null ) {
				$result['type'] = 'legacy_warc';
				$result['metadata_present'] = true;
				$result['needs_replacement'] = true;
				$timestamp = $match['legacy_timestamp'];
				$originalURL = $match['legacy_url'];
			} else {
				$result['type'] = 'legacy_guid';
				$result['needs_replacement'] = true;
				$rawGuid = $match['legacy_guid'];
			}
			/*
			 * Normalize the GUID once, regardless of which URL form supplied it.
			 *
			 * Historical unhyphenated 9–11-character GUIDs retain their exact
			 * case. Other forms are uppercased and grouped from the right in
			 * four-character segments.
			 */
			if ( $rawGuid !== null ) {
				$rawGuid = rawurldecode( $rawGuid );
				if (
					preg_match(
						'/^[0-9A-Za-z-]{6,11}$/D',
						$rawGuid
					) !== 1
				) {
					$result['matched'] = false;

					return $result;
				}
				if (
					strpos( $rawGuid, '-' ) === false &&
					strlen( $rawGuid ) >= 9
				) {
					$guid = $rawGuid;
				} else {
					$compactGuid = strtoupper(
						str_replace( '-', '', $rawGuid )
					);
					if (
						preg_match(
							'/^[0-9A-Z]{6,11}$/D',
							$compactGuid
						) !== 1
					) {
						$result['matched'] = false;

						return $result;
					}
					$guidParts = [];
					for (
						$position = strlen( $compactGuid );
						$position > 0;
						$position -= 4
					) {
						array_unshift(
							$guidParts,
							substr(
								$compactGuid,
								max( 0, $position - 4 ),
								min( 4, $position )
							)
						);
					}
					$guid = implode( '-', $guidParts );
				}
				$result['guid'] = $guid;
				$result['short_url'] =
					'https://perma.cc/' . $guid;
			}
			/*
			 * Validate embedded metadata once, regardless of whether it came
			 * from a modern long form or a legacy WARC form.
			 */
			if (
				$result['metadata_present'] &&
				$timestamp !== null &&
				$originalURL !== null &&
				preg_match(
					'/^[0-9]{14}$/D',
					$timestamp
				) === 1
			) {
				$year = (int)substr( $timestamp, 0, 4 );
				$month = (int)substr( $timestamp, 4, 2 );
				$day = (int)substr( $timestamp, 6, 2 );
				$hour = (int)substr( $timestamp, 8, 2 );
				$minute = (int)substr( $timestamp, 10, 2 );
				$second = (int)substr( $timestamp, 12, 2 );
				$originalURL = html_entity_decode(
					trim( $originalURL ),
					ENT_QUOTES | ENT_HTML5,
					'UTF-8'
				);
				if (
					checkdate( $month, $day, $year ) &&
					$hour <= 23 &&
					$minute <= 59 &&
					$second <= 59 &&
					preg_match(
						'~
						\A
						https?://
						[^/?\#\x00-\x20\x7F]+
						(?:[/?\#][^\x00-\x20\x7F]*)?
						\z
						~ixD',
						$originalURL
					) === 1
				) {
					$archiveTime = gmmktime(
						$hour,
						$minute,
						$second,
						$month,
						$day,
						$year
					);
					if (
						$archiveTime !== false &&
						gmdate( 'YmdHis', $archiveTime ) ===
						$timestamp
					) {
						$result['metadata_valid'] = true;
						$result['url'] = $originalURL;
						$result['archive_time'] = $archiveTime;
						if ( $result['guid'] !== false ) {
							$result['canonical_url'] =
								$result['short_url'] . '?' .
								http_build_query(
									[
										'url' => $originalURL,
										'ts' => $timestamp
									],
									'',
									'&',
									PHP_QUERY_RFC3986
								);
						}
					}
				}
			}

			return $result;
		};
		/*
		 * Parse the submitted URL exactly once.
		 */
		$input = $parsePermaURL( $inputURL );
		if ( !$input['matched'] ) {
			return $returnArray;
		}
		$guid = $input['guid'];
		$shortURL = $input['short_url'];
		/*
		 * Preserve metadata from a GUID-less legacy input in case no alias
		 * cache entry can recover its GUID.
		 */
		$unresolvableLegacy =
			$input['type'] === 'legacy_warc' &&
			$input['metadata_valid']
				? $input
				: false;
		$resolvedURL = false;
		$archiveTime = false;
		$fastResolve = false;
		$cacheKeyUsed = false;
		$cacheValueUsed = false;
		$cachedType = false;
		/*
		 * Prefer the canonical short-form cache key. Only consult the exact
		 * input alias when the short key misses or no GUID was available.
		 */
		$cacheKeys = [];
		if ( $shortURL !== false ) {
			$cacheKeys[] = $shortURL;
		}
		if ( !in_array( $inputURL, $cacheKeys, true ) ) {
			$cacheKeys[] = $inputURL;
		}
		foreach ( $cacheKeys as $cacheKey ) {
			$cachedRaw = DB::accessArchiveCache( $cacheKey );
			if (
				$cachedRaw === false ||
				!is_string( $cachedRaw )
			) {
				continue;
			}
			/*
			 * Each retrieved cache value is parsed exactly once.
			 */
			$cached = $parsePermaURL( $cachedRaw );
			if ( !$cached['matched'] ) {
				continue;
			}
			/*
			 * A modern cache value can recover the GUID for a timestamp-only
			 * legacy alias.
			 */
			if ( $cached['guid'] !== false ) {
				if (
					$guid !== false &&
					!hash_equals( $guid, $cached['guid'] )
				) {
					continue;
				}
				if ( $guid === false ) {
					$guid = $cached['guid'];
					$shortURL = $cached['short_url'];
				}
			}
			if (
				$cached['type'] === 'legacy_warc' &&
				$cached['metadata_valid'] &&
				$guid === false
			) {
				$unresolvableLegacy = $cached;
				continue;
			}
			/*
			 * Forced validation may recover the GUID from cache, but must not
			 * trust cached destination or timestamp metadata.
			 */
			if ( $force ) {
				continue;
			}
			if ( !$cached['metadata_valid'] ) {
				continue;
			}
			if (
				$cached['type'] !== 'modern_long' &&
				$cached['type'] !== 'legacy_warc'
			) {
				continue;
			}
			/*
			 * A legacy WARC value needs the GUID supplied by its short-form
			 * cache key or alias.
			 */
			if ( $guid === false ) {
				continue;
			}
			$resolvedURL = $cached['url'];
			$archiveTime = $cached['archive_time'];
			$fastResolve = true;
			$cacheKeyUsed = $cacheKey;
			$cacheValueUsed = $cached['raw'];
			$cachedType = $cached['type'];
			goto permaccresolved;
		}
		/*
		 * A timestamp-only WARC URL exposes its old destination and timestamp,
		 * but cannot produce a functioning replay URL without a GUID.
		 */
		if ( $guid === false ) {
			if ( $unresolvableLegacy !== false ) {
				return [
					'archive_time' =>
						$unresolvableLegacy['archive_time'],
					'url' =>
						$unresolvableLegacy['url'],
					'archive_host' => 'permacc',
					'archive_url' =>
						$unresolvableLegacy['raw'],
					'fast_resolve' => false,
					'archive_needs_replacement' => true,
					'invalid_archive' => true,
					'iarchive_url' => $unresolvableLegacy['raw'],
					'archive_failure_reason' =>
						'permacc_missing_guid'
				];
			}
			if ( $input['needs_replacement'] ) {
				return [
					'archive_host' => 'permacc',
					'archive_url' => $inputURL,
					'fast_resolve' => false,
					'invalid_archive' => true,
					'iarchive_url' => $inputURL,
					'archive_needs_replacement' => true,
					'archive_failure_reason' =>
						'permacc_missing_guid'
				];
			}

			return $returnArray;
		}
		$shortURL = 'https://perma.cc/' . $guid;
		$returnArray = [
			'archive_url' => $inputURL,
			'archive_host' => 'permacc',
			'archive_partially_validated' => true
		];
		if (
			!defined( 'PERMACC_API_KEY' ) ||
			!is_string( PERMACC_API_KEY ) ||
			PERMACC_API_KEY === ''
		) {
			return $returnArray;
		}
		$metricsArray = [
			'name' => WIKIFARM,
			'group_fields' => [
				'ep' => 'permacc',
				'ract' => 'resolve_archive',
				'sact' => 'api',
				'cm' => 'APII::resolvePermaCCURL()'
			],
			'aggregation_fields' => []
		];
		$requestHeaders = [
			'Authorization: ApiKey ' . PERMACC_API_KEY,
			'Accept: application/json'
		];
		$queryURL =
			'https://api.perma.cc/v1/archives/' .
			rawurlencode( $guid ) .
			'/';
		if ( IAVERBOSE ) {
			echo "Making query: $queryURL\n";
		}
		$apiResponse = self::makeHTTPRequest(
			$queryURL,
			[],
			false,
			false,
			[],
			$requestHeaders,
			$metricsArray
		);
		$apiData = is_string( $apiResponse )
			? json_decode( $apiResponse, true )
			: null;
		if (
			is_array( $apiData ) &&
			isset(
				$apiData['guid'],
				$apiData['url'],
				$apiData['creation_timestamp']
			) &&
			is_string( $apiData['guid'] ) &&
			is_string( $apiData['url'] ) &&
			is_string( $apiData['creation_timestamp'] )
		) {
			/*
			 * Reuse the one parser for GUID normalization. This occurs only
			 * after an external request, where its cost is negligible.
			 */
			$apiReference = $parsePermaURL(
				'https://perma.cc/' .
				rawurlencode( $apiData['guid'] )
			);
			if (
				$apiReference['matched'] &&
				$apiReference['guid'] !== false &&
				hash_equals( $guid, $apiReference['guid'] )
			) {
				try {
					$apiDate = new DateTimeImmutable(
						$apiData['creation_timestamp']
					);
					$resolvedURL = $apiData['url'];
					$archiveTime = $apiDate->getTimestamp();
				} catch ( Exception $exception ) {
					$resolvedURL = false;
					$archiveTime = false;
				}
			}
		}
		/*
		 * The API denies public records belonging to unrelated users or
		 * organizations, so fall back to the public replay wrapper.
		 */
		if (
			$resolvedURL === false ||
			$archiveTime === false
		) {
			$metricsArray['group_fields']['sact'] =
				'html_fallback';
			$requestHeaders = [
				'Authorization: ApiKey ' . PERMACC_API_KEY,
				'Accept: text/html'
			];
			if ( IAVERBOSE ) {
				echo "Making query: $shortURL\n";
			}
			$html = self::makeHTTPRequest(
				$shortURL,
				[],
				false,
				false,
				[],
				$requestHeaders,
				$metricsArray
			);
			if (
				!is_string( $html ) ||
				$html === ''
			) {
				return $returnArray;
			}
			if (
				preg_match(
					'~\bvar\s+archive\s*=\s*\{' .
					'[^}]*\bguid\s*:\s*' .
					'(["\'])' .
					'([0-9A-Za-z-]{6,11})' .
					'\1~is',
					$html,
					$htmlGuidMatch
				) !== 1
			) {
				return $returnArray;
			}
			$htmlReference = $parsePermaURL(
				'https://perma.cc/' .
				rawurlencode( $htmlGuidMatch[2] )
			);
			if (
				!$htmlReference['matched'] ||
				$htmlReference['guid'] === false ||
				!hash_equals(
					$guid,
					$htmlReference['guid']
				)
			) {
				return $returnArray;
			}
			if (
				preg_match(
					'~insertLocalDateTime\(' .
					'[^,]+,\s*' .
					'([1-9][0-9]*)\s*,~i',
					$html,
					$timeMatch
				) !== 1 ||
				preg_match(
					'~<input\b' .
					'(?=[^>]*\bid\s*=\s*' .
					'(["\'])source_url\1)' .
					'(?=[^>]*\bvalue\s*=\s*' .
					'(["\'])(.*?)\2)' .
					'[^>]*>~is',
					$html,
					$urlMatch
				) !== 1
			) {
				return $returnArray;
			}
			$resolvedURL = html_entity_decode(
				$urlMatch[3],
				ENT_QUOTES | ENT_HTML5,
				'UTF-8'
			);
			$archiveTime = (int)$timeMatch[1];
		}
		/*
		 * Validate externally obtained metadata once, after either the API or
		 * HTML path succeeds.
		 */
		$resolvedURL = trim( (string)$resolvedURL );
		if (
			$archiveTime <= 0 ||
			preg_match(
				'~
				\A
					https?://
					[^/?\#\x00-\x20\x7F]+
					(?:[/?\#][^\x00-\x20\x7F]*)?
				\z
				~ixD',
				$resolvedURL
			) !== 1
		) {
			return $returnArray;
		}
		$fastResolve = false;
		permaccresolved:
		$archiveURL =
			'https://perma.cc/' .
			$guid .
			'?' .
			http_build_query(
				[
					'url' => $resolvedURL,
					'ts' => gmdate(
						'YmdHis',
						$archiveTime
					)
				],
				'',
				'&',
				PHP_QUERY_RFC3986
			);
		$returnArray = [
			'archive_time' => $archiveTime,
			'url' => $resolvedURL,
			'archive_host' => 'permacc',
			'archive_url' => $input['type'] === 'modern_short' ? $inputURL : $archiveURL,
			'fast_resolve' => $fastResolve
		];
		if ( $inputURL !== $returnArray['archive_url'] ) {
			$returnArray['convert_archive_url'] = true;
		}
		if ( $fastResolve ) {
			/*
			 * Avoid writes on ordinary modern cache hits. Write only when
			 * migrating a legacy value, repairing noncanonical data, or
			 * populating a missing short-form key from an alias hit.
			 */
			if (
				$cachedType === 'legacy_warc' ||
				$cacheKeyUsed !== $shortURL ||
				$cacheValueUsed !== $archiveURL
			) {
				DB::accessArchiveCache(
					$shortURL,
					$archiveURL
				);
			}
			if (
				$cacheKeyUsed !== false &&
				$cacheKeyUsed !== $shortURL &&
				$cacheValueUsed !== $archiveURL
			) {
				DB::accessArchiveCache(
					$cacheKeyUsed,
					$archiveURL
				);
			}
		} else {
			/*
			 * Verified network resolution always refreshes the authoritative
			 * short-form mapping.
			 */
			DB::accessArchiveCache(
				$shortURL,
				$archiveURL
			);
			if (
				$inputURL !== $shortURL &&
				$inputURL !== $archiveURL
			) {
				DB::accessArchiveCache(
					$inputURL,
					$archiveURL
				);
			}
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Library and Archives Canada (LAC) URL
	 *
	 * @access    public
	 *
	 * @param string $url A Library and Archives Canada (LAC) URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveLACURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/webarchive\.bac\-lac\.gc\.ca\:8080\/wayback\/(\d*)\/(\S*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = "http://webarchive.bac-lac.gc.ca:8080/wayback/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "lacarchive";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a google web cache URL
	 *
	 * @access    public
	 *
	 * @param string $url A google web cache URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveGoogleURL( $url ) {
		if ( preg_match( '~(?:https?:)?//(?:webcache\.)?google(?:usercontent)?\.com/.*?[?&]q=cache:(?:[^:/\s]+:)?(https?://[^+&\s]+)~i',
		                 $url, $match ) ) {
			return [
				'archive_url' => $url,
				'url' => urldecode( $match[1] ),
				'archive_time' => "x",
				'archive_host' => "google"
			];
		}
		$returnArray = [];
		if ( preg_match( '/(?:https?\:)?\/\/(?:webcache\.)?google(?:usercontent)?\.com\/.*?\:(?:(?:.*?\:(.*?)\+.*?)|(.*))/i',
			$url,
			$match
		) ) {
			$returnArray['archive_url'] = $url;
			if ( !empty( $match[1] ) ) {
				$returnArray['url'] = "http://" . urldecode( $match[1] );
			} elseif ( !empty( $match[2] ) ) {
				$returnArray['url'] = urldecode( $match[2] );
			}
			$returnArray['archive_time'] = "x";
			$returnArray['archive_host'] = "google";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a NLA Australia URL
	 *
	 * @access    public
	 *
	 * @param string $url A NLA Australia URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveNLAURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/((?:pandora|(?:content\.)?webarchive|trove)\.)?nla\.gov\.au\/(pan\/\d{4,7}\/|nph\-wb\/|nph-arch\/\d{4}\/|gov\/(?:wayback\/)?|awa\/|wayback\/)([a-z])?(\d{4}\-(?:[a-z]{3,9}|\d{1,2})\-\d{1,2}|\d{8}\-\d{4}|\d{4,14})\/((?:(?:https?\:)?\/\/|www\.)\S*)/i',
			$url,
			$match
		) ) {
			$returnArray['archive_url'] =
				"https://" . $match[1] . "nla.gov.au/" . $match[2] . ( isset( $match[3] ) ? $match[3] : "" ) .
				$match[4] . "/" . $match[5];
			// Hack.  Strtotime fails with certain date stamps
			$match[4] = preg_replace( '/jan(uary)?/i', "01", $match[4] );
			$match[4] = preg_replace( '/feb(ruary)?/i', "02", $match[4] );
			$match[4] = preg_replace( '/mar(ch)?/i', "03", $match[4] );
			$match[4] = preg_replace( '/apr(il)?/i', "04", $match[4] );
			$match[4] = preg_replace( '/may/i', "05", $match[4] );
			$match[4] = preg_replace( '/jun(e)?/i', "06", $match[4] );
			$match[4] = preg_replace( '/jul(y)?/i', "07", $match[4] );
			$match[4] = preg_replace( '/aug(ust)?/i', "08", $match[4] );
			$match[4] = preg_replace( '/sep(tember)?/i', "09", $match[4] );
			$match[4] = preg_replace( '/oct(ober)?/i', "10", $match[4] );
			$match[4] = preg_replace( '/nov(ember)?/i', "11", $match[4] );
			$match[4] = preg_replace( '/dec(ember)?/i', "12", $match[4] );
			$match[4] = strtotime( $match[4] );
			$returnArray['url'] = $match[5];
			$returnArray['archive_time'] = $match[4];
			$returnArray['archive_host'] = "nla";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Wikiwix URL
	 *
	 * @access    public
	 *
	 * @param string $url A Wikiwix URL that goes to an archive.
	 * @param bool $force
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveWikiwixURL( $url, $force ) {
		$returnArray = [];
		$visited = [];
		wikiwixbegin:
		if ( !self::acceptResolverURL( $url, $visited ) ) return [];
		if ( preg_match( '/archive\.wikiwix\.com\/cache\/(\d{14})\/(.*)/i', $url, $match ) ) {
			$returnArray['archive_url'] = $url;
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "wikiwix";
			if ( isset( $fastResolve ) ) $returnArray['fast_resolve'] = $fastResolve;
			else $returnArray['fast_resolve'] = false;
			if ( $returnArray['fast_resolve'] ) $returnArray['convert_archive_url'] = true;
		} elseif ( !$force && ( $newURL = DB::accessArchiveCache( $url ) ) !== false ) {
			$url = $newURL;
			$fastResolve = true;
			goto wikiwixbegin;
		} elseif ( preg_match( '/\/\/(?:www\.|archive\.)?wikiwix\.com\/cache\/(?:(?:display|index)\.php(?:.*?)?)?\?url\=(.*)/i',
			$url, $match
		) ) {
			$returnArray['archive_url'] =
				"http://archive.wikiwix.com/cache/?url=" . urldecode( $match[1] ) . "&apiresponse=1";
			if ( IAVERBOSE ) echo "Making query: {$returnArray['archive_url']}\n";
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'wikiwix',
					'ract' => 'resolve_archive',
					'sact' => '',
					'cm' => "APII::resolveWikiwixURL()"
				],
				'aggregation_fields' => [
				]
			];
			$data = self::makeHTTPRequest( $returnArray['archive_url'], [], false, false, [], [], $metricsArray, 10 );
			if ( $data == "can't connect db" ) return [];
			$data = json_decode( $data, true );
			if ( !is_numeric( $data['status'] ?? null ) || $data['status'] >= 400 ||
				!is_numeric( $data['timestamp'] ?? null ) || !is_string( $data['longformurl'] ?? null ) ||
				empty( $data['longformurl'] ) ) return [];
			$returnArray['url'] = $match[1];
			$returnArray['archive_time'] = $data['timestamp'];
			$returnArray['archive_url'] = $data['longformurl'];
			$returnArray['archive_host'] = "wikiwix";
			DB::accessArchiveCache( $url, $returnArray['archive_url'] );
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
			$returnArray['fast_resolve'] = false;
		}

		return $returnArray;
	}

	private static function acceptResolverURL( $url, &$visited ) {
		if ( !is_string( $url ) || trim( $url ) === '' || preg_match( '/[\x00-\x1f\x7f]/', $url ) ||
			count( $visited ) >= 5 || isset( $visited[$url] ) ) return false;
		$visited[$url] = true;
		return true;
	}

	/**
	 * Retrieves URL information given a freezepage URL
	 *
	 * @access    public
	 *
	 * @param string $url A freezepage URL that goes to an archive.
	 * @param bool $force
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveFreezepageURL( $url, $force = false ) {
		if ( !$force && ( $newURL = DB::accessArchiveCache( $url ) ) !== false ) {
			if ( !is_string( $newURL ) ) return [];
			$data = @unserialize( $newURL, [ 'allowed_classes' => false ] );
			if ( !is_array( $data ) || !is_string( $data['url'] ?? null ) ||
				!is_string( $data['archive_url'] ?? null ) || !is_numeric( $data['archive_time'] ?? null ) ) return [];
			$data['fast_resolve'] = true;

			return $data;
		}
		$returnArray = [];
		// Try and decode the information from the URL first
		if ( preg_match( '/^(?:(?:https?:)?\/\/)?(?:www\.)?freezepage\.com\/\S*/i', $url, $match ) ) {
			if ( IAVERBOSE ) echo "Making query: $url\n";
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'freezepage',
					'ract' => 'resolve_archive',
					'sact' => '',
					'cm' => "APII::resolveFreezepageURL()"
				],
				'aggregation_fields' => [
				]
			];
			$data = self::makeHTTPRequest( $url, [], false, false, [], [], $metricsArray, 10 );
			if ( preg_match( '/\<a.*?\>((?:ftp|http).*?)\<\/a\> as of (.*?) \<a/i', $data, $match ) ) {
				$returnArray['archive_url'] = $url;
				$returnArray['url'] = htmlspecialchars_decode( $match[1], ENT_COMPAT | ENT_HTML401 );
				$returnArray['archive_time'] = strtotime( $match[2] );
				$returnArray['archive_host'] = "freezepage";
			}
			DB::accessArchiveCache( $url, serialize( $returnArray ) );
			$returnArray['fast_resolve'] = false;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Web Recorder URL
	 *
	 * @access    public
	 *
	 * @param string $url A Web Recorder URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveWebRecorderURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/(webrecorder\.io|conifer\.rhizome\.org)\/(.*?)\/(.*?)\/(\d*).*?\/(\S*)/i',
			$url, $match
		) ) {
			$returnArray['archive_url'] =
				"https://" . $match[1] . "/" . $match[2] . "/" . $match[3] . "/" . $match[4] . "/" . $match[5];
			$returnArray['url'] = $match[5];
			$returnArray['archive_time'] = strtotime( $match[4] );
			$returnArray['archive_host'] = "webrecorder";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Webarchive UK URL
	 *
	 * @access    public
	 *
	 * @param string $url A Webarchive UK URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveWebarchiveUKURL( $url ) {
		$returnArray = [];
		if ( preg_match( '/\/\/(?:webarchive\.org\.uk)\/wayback\/archive\/(\d*)(?:mp_)?\/(\S*)/i',
			$url, $match
		) ) {
			$returnArray['archive_url'] = "https://www.webarchive.org/wayback/archive/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "webarchiveuk";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Ghostarchive URL
	 *
	 * @access    public
	 *
	 * @param string $url A Ghostarchive URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveGhostArchive( $url, $force = false ) {
		$returnArray = [];
		if ( preg_match( '~^https?://(?:www\.)?ghostarchive\.org/iarchive/([^/?#]+)/([^/?#]+)/([^/?#]+)/?(?:\?[^#]*)?(?:#.*)?$~i', $url, $match ) ) {
			$returnArray = [
				'archive_url' => $url,
				'archive_host' => 'ghostarchive',
				'archive_partially_validated' => true
			];
			$longURL = 'https://ghostarchive.org/iarchive/ilongurl/' . $match[1] . '/' . $match[2] . '/' . $match[3];
			$metricsArray = [ 'name' => WIKIFARM, 'group_fields' => [
				'ep' => 'ghostarchive', 'ract' => 'resolve_archive', 'sact' => '',
				'cm' => "APII::resolveGhostArchive()"
			] ];
			$source = self::makeHTTPRequest( $longURL, [], false, false, [], [], $metricsArray, 1 );
			if ( is_string( $source ) && preg_match( '~^https?://(?:www\.)?ghostarchive\.org/archive/\d{4,14}/(https?://\S+)$~i', trim( $source ), $long ) )
				$returnArray['url'] = html_entity_decode( $long[1], ENT_QUOTES | ENT_HTML5, "UTF-8" );

			return $returnArray;
		}
		if ( preg_match( '/(?:ghostarchive\.org)\/archive\/(\d*)\/(\S*)/i',
			$url, $match
		) ) {
			$returnArray['archive_url'] = "https://ghostarchive.org/archive/" . $match[1] . "/" .
				$match[2];
			$returnArray['url'] = $match[2];
			$returnArray['archive_time'] = strtotime( $match[1] );
			$returnArray['archive_host'] = "ghostarchive";
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
		} elseif ( preg_match( '/(?:ghostarchive\.org)\/archive/i', $url, $junk ) ) {
			if ( !$force && ( $cachedURL = DB::accessArchiveCache( $url ) ) !== false ) {
				$returnArray = self::resolveGhostArchive( $cachedURL, true );
				if ( !empty( $returnArray ) ) {
					$returnArray['archive_url'] = $url;
					unset( $returnArray['convert_archive_url'] );
					return $returnArray;
				}
			}
			$timestampRegex = '/<(?:span|i)>(?:Archived on|Archive date): (.*?)<\/(?:span|i)>/i';
			$urlRegex = '/name="term" .*? value="(.*?)"(?: type="text"|>)/i';
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'ghostarchive',
					'ract' => 'resolve_archive',
					'sact' => '',
					'cm' => "APII::resolveGhostArchive()"
				],
				'aggregation_fields' => [
				]
			];
			$source = self::makeHTTPRequest( $url, [], false, false, [], [], $metricsArray );
			if ( preg_match( $timestampRegex, $source, $timestamp ) && preg_match( $urlRegex, $source, $newUrl ) ) {
				$timestamp = strtotime( $timestamp[1] );
				$newUrl = $newUrl[1];
				$normalizedURL = "https://ghostarchive.org/archive/" . date( 'YmdHis', $timestamp ) . "/$newUrl";
				$returnArray['archive_url'] = $url;
				$returnArray['url'] = $newUrl;
				$returnArray['archive_time'] = $timestamp;
				$returnArray['archive_host'] = "ghostarchive";
				DB::accessArchiveCache( $url, $normalizedURL );
			}
			if ( empty( $returnArray ) && preg_match( '~^https?://(?:www\.)?ghostarchive\.org/archive/[A-Za-z0-9_-]+/?(?:\?.*)?$~i', $url ) ) {
				$returnArray = [
					'archive_url' => $url,
					'archive_host' => 'ghostarchive',
					'archive_partially_validated' => true
				];
			}
		}

		return $returnArray;
	}

	/**
	 * Retrieves URL information given a Wayback URL
	 *
	 * @access    public
	 *
	 * @param string $url A Wayback URL that goes to an archive.
	 *
	 * @return array Details about the archive.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public static function resolveWaybackURL( $url ) {
		$checkIfDead = new CheckIfDead();
		$returnArray = [];
		if ( preg_match( '/\/\/(?:www\.|(?:www\.|classic\-|replay\.?)?(?:web)?(?:\-beta|\.wayback)?\.|wayback\.|liveweb\.)?(?:archive|waybackmachine)\.org(?:\/web)?(?:\/(\d*?)(?:\-)?(?:id_|re_|fw_)?)?(?:\/_embed)?\/(\S*)/i',
			$url,
			$match
		) ) {
			if ( empty( $match[1] ) ) {
				$nocodeAURL = "https://web.archive.org/web/" . $match[2];
				if ( !preg_match( '/(?:http|ftp|www\.)/i', $match[2] ) ) return $returnArray;
				$returnArray['archive_url'] =
					"https://web.archive.org/web/" . $checkIfDead->sanitizeURL( $match[2], false, true );
				$returnArray['url'] = $checkIfDead->sanitizeURL( $match[2], true );
				$returnArray['archive_time'] = "x";
			} else {
				$nocodeAURL = "https://web.archive.org/web/" . $match[1] . "/" . $match[2];
				$returnArray['archive_url'] =
					"https://web.archive.org/web/" . $match[1] . "/" .
					$checkIfDead->sanitizeURL( $match[2], false, true );
				$returnArray['url'] = $match[2];
				// A replay selector is not a capture timestamp until all fourteen digits are known.
				if ( strlen( $match[1] ) >= 4 && strlen( $match[1] ) < 14 ) {
					$returnArray['archive_url'] = $url;
					$returnArray['archive_time'] = "x";
					$returnArray['archive_partially_validated'] = true;
					$returnArray['archive_host'] = "wayback";

					return $returnArray;
				}
				if ( strlen( $match[1] ) >= 4 ) {
					$match[1] = str_pad( $match[1], 14, "0", STR_PAD_RIGHT );
				} else return [];
				$returnArray['archive_time'] = strtotime( $match[1] );
			}
			$returnArray['archive_host'] = "wayback";
			if ( preg_match( '/\/\d+(?:\-)?fw_\//i', $url ) ) $returnArray['archive_url'] = $url;
			if ( $url != $returnArray['archive_url'] ) $returnArray['convert_archive_url'] = true;
			if ( $url == $nocodeAURL && $nocodeAURL != $returnArray['archive_url'] ) {
				$returnArray['converted_encoding_only'] = true;
			}
		}

		return $returnArray;
	}

	/** Match a complete URL in a citation, bracketed link or plain text. */
	protected static function historyURLPattern( $url ) {
		$pattern = preg_quote( $url, '~' );
		if ( preg_match( '~^https?://~i', $url, $scheme ) ) {
			$pattern = '(?i:https?)://' . preg_quote( substr( $url, strlen( $scheme[0] ) ), '~' );
		}
		// A URL may be embedded in an archive URL, so only check its end.
		// Reject URL characters that follow directly or after punctuation.
		// Treat other bytes as delimiters, including adjacent non-ASCII prose.
		$end = '(?!(?!\x27\x27)[.,;:!?)\x27*]*(?!&(?:nbsp|lt|gt|quot|\#\w+);)[\w/%&=+\~@$(-])';
		return '~' . $pattern . $end . '~';
	}

	/**
	 * Retrieves the times specific URLs were added to a wiki page
	 *
	 * @param array $urls A list of URLs to look up
	 *
	 * @access    public
	 * @return array Addition timestamps, or null when unknown.  Array keys are preserved.
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public function getTimesAdded( $urls ) {
		$processArray = [];
		$queryArray = [];
		$returnArray = [];
		$urlPatterns = [];
		foreach ( $urls as $tid => $url ) {
			$returnArray[$tid] = null;
			if ( empty( $url ) ) {
				unset( $urls[$tid] );
				continue;
			}
			$urlPatterns[$tid] = self::historyURLPattern( $url );
		}
		if ( empty( $urls ) ) return $returnArray;
		// Use the database to execute the search if available
		$db = false;
		if ( USEWIKIDB !== false && !empty( REVISIONTABLE ) && !empty( TEXTTABLE ) ) {
			$db = self::connectWikiDatabase();
		}
		if ( $db !== false ) {
			$query = self::revisionHistoryQuery( $this->pageid );
			if ( IAVERBOSE ) echo "Making query: $query\n";
			try {
				$res = mysqli_query( $db, $query, MYSQLI_USE_RESULT );
			} catch ( mysqli_sql_exception $e ) {
				// Strict mysqli reports query failures as exceptions. Fall back to the API in either mode.
				$res = false;
			}
			while ( $res !== false && ( $row = mysqli_fetch_assoc( $res ) ) ) {
				$flags = explode( ',', $row['old_flags'] );
				// Unreadable earlier revisions make later matches unreliable. Ask the API for the remaining URLs.
				if ( in_array( 'external', $flags, true ) ) break;
				if ( in_array( 'gzip', $flags ) ) {
					$text = @gzinflate( $row['old_text'] );
					if ( $text === false ) break;
				} else {
					$text = $row['old_text'];
				}
				if ( IAVERBOSE ) echo "Scanning revision time {$row['rev_timestamp']}\n";
				if ( empty( $urls ) ) break;
				foreach ( $urls as $tid => $url ) {
					if ( preg_match( $urlPatterns[$tid], $text ) === 1 ) {
						$returnArray[$tid] = strtotime( $row['rev_timestamp'] ) ?: null;
						unset( $urls[$tid] );
						continue;
					}
				}
			}
			if ( $res !== false ) mysqli_free_result( $res );
			unset( $res );
			mysqli_close( $db );
			if ( empty( $urls ) ) {
				return $returnArray;
			} else {
				echo "ERROR: Not all URLs were found in the revision history with the DB.  Re-attempting with API.\n";
			}
		} elseif ( USEWIKIDB !== false ) {
			echo "ERROR: Wiki database usage failed.  Defaulting to API Binary search...\n";
		}
		// Retrieve page history of page if not already saved.  No page text is saved.
		if ( empty( $this->history ) ) $this->history = self::getPageHistory( $this->page );
		$range = count( $this->history );
		if ( $range === 0 ) return $returnArray;
		foreach ( $urls as $tid => $url ) {
			$processArray[$tid]['upper'] = $range - 1;
			$processArray[$tid]['lower'] = 0;
			$processArray[$tid]['needle'] = round( $range / 2 ) - 1;
			$processArray[$tid]['useQuery'] = -1;
		}
		// Do a binary sweep of the page history with all the URLs at once.  This minimizes the bandwidth and time consumed.
		if ( IAVERBOSE ) echo "Performing binary sweep of page history via API\n";
		if ( $range >= 100 ) {
			// Revisions whose text can't be read, because it's hidden or the wiki doesn't know the revision.
			$unreadable = [];
			// URLs whose last probe couldn't be read.  They get several probes in the next round.
			$missed = [];
			// Each round probes the middle of every range that is still wide, all in one request.  A probe that can't
			// be read is replaced by readable revisions near it, so hidden revisions never stall the search.
			for ( $round = 1; $round <= 48; $round++ ) {
				$revs = [];
				$candidates = [];
				foreach ( $processArray as $tid => $search ) {
					if ( $search['upper'] - $search['lower'] <= 20 ) continue;
					$candidates[$tid] = self::pickSearchNeedles( $search['lower'], $search['upper'], $unreadable,
						isset( $missed[$tid] ) ? 4 : 1
					);
					foreach ( $candidates[$tid] as $needle ) $revs[$needle] = $this->history[$needle]['revid'];
				}
				if ( empty( $revs ) ) break;
				if ( IAVERBOSE ) echo "On binary search round $round\n";
				$params = [
					'action' => 'query',
					'prop' => 'revisions',
					'format' => 'json',
					'rvprop' => 'timestamp|content|ids',
					'rvslots' => '*',
					'revids' => implode( '|', $revs )
				];
				$get = http_build_query( $params );
				if ( IAVERBOSE ) echo "Making query $get\n";
				// Fetch revisions of needle location in page history.  Scan for the presence of URL.
				$metricsArray = [
					'name' => WIKIFARM,
					'group_fields' => [
						'ep' => 'mediawiki_api',
						'ract' => 'query',
						'sact' => 'revisions',
						'cm' => "APII::getTimesAdded()"
					],
					'aggregation_fields' => [
					]
				];
				$data = self::makeHTTPRequest( API, $params, false, true, [], [], $metricsArray );
				$data = json_decode( $data, true );
				// No usable answer at all, so stop here.  The ranges found so far are still correct.
				if ( !is_array( $data ) || !isset( $data['query'] ) ) break;
				$texts = [];
				$cannotRead = [];
				if ( isset( $data['query']['pages'] ) && is_array( $data['query']['pages'] ) ) {
					foreach ( $data['query']['pages'] as $template ) {
						if ( !isset( $template['revisions'] ) || !is_array( $template['revisions'] ) ) continue;
						foreach ( $template['revisions'] as $revision ) {
							if ( !isset( $revision['revid'] ) ) continue;
							if ( isset( $revision['slots']['main']['*'] ) ) {
								$texts[$revision['revid']] = $revision['slots']['main']['*'];
							} else $cannotRead[$revision['revid']] = true;
						}
					}
				}
				if ( isset( $data['query']['badrevids'] ) && is_array( $data['query']['badrevids'] ) ) {
					foreach ( $data['query']['badrevids'] as $badRevision ) {
						if ( isset( $badRevision['revid'] ) ) $cannotRead[$badRevision['revid']] = true;
					}
				}
				// The scan of each URL happens here.  Its first readable probe, in order of preference, moves its range.
				foreach ( $candidates as $tid => $needles ) {
					$probe = false;
					foreach ( $needles as $needle ) {
						if ( isset( $texts[$revs[$needle]] ) ) {
							$probe = $needle;
							break;
						}
						// Hidden text or an unknown revision.  One the answer simply left out, because it was cut
						// short, is asked for again.
						if ( isset( $cannotRead[$revs[$needle]] ) ) $unreadable[$needle] = true;
					}
					if ( $probe === false ) {
						$missed[$tid] = true;
						continue;
					}
					unset( $missed[$tid] );
					$processArray[$tid]['needle'] = $probe;
					if ( preg_match( $urlPatterns[$tid], $texts[$revs[$probe]] ) !== 1 ) {
						// Not there yet, so it was added after this revision.
						$processArray[$tid]['lower'] = $probe + 1;
					} else {
						// Already there, so it was added in this revision or before it.
						$processArray[$tid]['upper'] = $probe;
					}
				}
			}
		}
		// Group each URL into a revision group.  Some may share the same revision range group.  No need to pull from the API more than once.
		foreach ( $processArray as $tid => $link ) {
			$tid2 = -1;
			foreach ( $queryArray as $tid2 => $query ) {
				if ( $query['lower'] == $link['lower'] && $query['upper'] == $link['upper'] ) {
					$processArray[$tid]['useQuery'] = $tid2;
					break;
				}
			}
			if ( $processArray[$tid]['useQuery'] === -1 ) {
				$queryArray[$tid2 + 1] = [ 'lower' => $link['lower'], 'upper' => $link['upper'] ];
				$processArray[$tid]['useQuery'] = $tid2 + 1;
			}
		}
		// Run each revision group range
		foreach ( $queryArray as $tid => $bounds ) {
			$params = [
				'action' => 'query',
				'prop' => 'revisions',
				'format' => 'json',
				'rvdir' => 'newer',
				'rvprop' => 'timestamp|content',
				'rvslots' => '*',
				'rvlimit' => 'max',
				'rvstartid' => $this->history[$bounds['lower']]['revid'],
				'rvendid' => $this->history[$bounds['upper']]['revid'],
				'titles' => $this->page
			];
			$metricsArray = [
				'name' => WIKIFARM,
				'group_fields' => [
					'ep' => 'mediawiki_api',
					'ract' => 'query',
					'sact' => 'revisions',
					'cm' => "APII::getTimesAdded()"
				],
				'aggregation_fields' => [
				]
			];
			$pending = [];
			foreach ( $processArray as $tid2 => $tmp ) {
				if ( $tmp['useQuery'] === $tid ) $pending[$tid2] = $urlPatterns[$tid2];
			}
			$resume = [];
			$seen = [];
			do {
				$data = $this->fetchRevisionBatch( $params + $resume, $metricsArray );
				if ( !is_array( $data ) || isset( $data['error'] ) ) break;
				$pages = $data['query']['pages'] ?? [];
				if ( !is_array( $pages ) ) break;
				foreach ( $pages as $page ) {
					if ( !is_array( $page['revisions'] ?? null ) ) continue;
					foreach ( $page['revisions'] as $revision ) {
						$text = $revision['slots']['main']['*'] ?? null;
						if ( !is_string( $text ) || !is_string( $revision['timestamp'] ?? null ) ) continue;
						$timestamp = strtotime( $revision['timestamp'] );
						if ( $timestamp === false ) continue;
						foreach ( $pending as $id => $pattern ) {
							if ( preg_match( $pattern, $text ) === 1 ) {
								$returnArray[$id] = $timestamp;
								unset( $pending[$id] );
							}
						}
						if ( !$pending ) break 2;
					}
				}
				$resume = $data['continue'] ?? [];
				if ( !is_array( $resume ) || !$resume || count( $seen ) >= 10000 ) break;
				foreach ( $resume as $value ) {
					if ( !is_string( $value ) && !is_int( $value ) ) break 2;
				}
				ksort( $resume );
				$key = json_encode( $resume );
				if ( $key === false || isset( $seen[$key] ) ) break;
				$seen[$key] = true;
			} while ( $pending );
		}

		return $returnArray;
	}

	/**
	 * Pick the revisions to probe next in getTimesAdded()'s binary search: the middle of the range first, then
	 * readable revisions at growing distances from it, so a run of hidden revisions is passed in a few steps.
	 * A probe is never the range's last revision, so every probe narrows the range.
	 *
	 * @param int $lower Index in the page history of the first revision that may have added the URL
	 * @param int $upper Index in the page history of the last revision that may have added the URL
	 * @param array $unreadable Indexes of revisions whose text can't be read, as keys
	 * @param int $count How many revisions to pick at most
	 *
	 * @access protected
	 * @static
	 * @return array Indexes to probe, in order of preference.  Empty if no revision in the range can be read.
	 */
	protected static function pickSearchNeedles( $lower, $upper, $unreadable, $count = 1 ) {
		$picked = [];
		$middle = intdiv( $lower + $upper, 2 );
		for ( $offset = 0; $offset < $upper - $lower && count( $picked ) < $count; $offset = $offset ? $offset * 2 : 1 ) {
			foreach ( [ $middle + $offset, $middle - $offset ] as $needle ) {
				if ( $needle >= $lower && $needle < $upper && !isset( $unreadable[$needle] ) &&
				     !in_array( $needle, $picked, true ) && count( $picked ) < $count ) {
					$picked[] = $needle;
				}
			}
		}
		// Too few of those were readable, so fill up with any readable revisions that are left.
		for ( $needle = $lower; $needle < $upper && count( $picked ) < $count; $needle++ ) {
			if ( !isset( $unreadable[$needle] ) && !in_array( $needle, $picked, true ) ) $picked[] = $needle;
		}

		return $picked;
	}

	/** Connect to the wiki database, leaving the API available if the connection fails. */
	protected static function connectWikiDatabase() {
		try {
			$db = mysqli_init();
			if ( !$db || !mysqli_real_connect( $db, WIKIHOST, WIKIUSER, WIKIPASS, WIKIDB, WIKIPORT, '',
			                                  WIKIDBSSL ? MYSQLI_CLIENT_SSL : 0 ) ) return false;

			return $db;
		} catch ( mysqli_sql_exception $e ) {
			return false;
		}
	}

	/**
	 * Read the legacy revision/text schema in the selected wiki database.
	 * Newer MediaWiki schemas use slots/content; a failed legacy query falls back to the API.
	 */
	protected static function revisionHistoryQuery( $pageID ) {
		$revision = DB::quoteIdentifier( REVISIONTABLE );
		$text = DB::quoteIdentifier( TEXTTABLE );

		return "SELECT r.rev_timestamp, t.old_flags, t.old_text FROM $revision AS r " .
			"JOIN $text AS t ON r.rev_text_id = t.old_id WHERE r.rev_page = " . (int)$pageID .
			" ORDER BY r.rev_timestamp ASC, r.rev_id ASC";
	}

	/**
	 * Creates a log entry at the central API as specified in the configuration file.
	 *
	 * @param array $magicwords A list of words to replace the API call with.
	 *
	 * @access    public
	 * @return bool True on success, false on failure, null if disabled
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public function logCentralAPI( $magicwords ) {
		if ( LOGAPI === true && self::isEnabled() && DISABLEEDITS === false ) {
			// The values go into a URL, so encode them.  Otherwise a page title could add or override query parameters.
			// Timestamps stay as they are, because getConfigText() formats those itself.
			$urlMagicWords = [];
			foreach ( $magicwords as $magicword => $value ) {
				$urlMagicWords[$magicword] = is_string( $value ) && stripos( $magicword, 'timestamp' ) === false ?
					rawurlencode( $value ) : $value;
			}
			$url = $this->getConfigText( APICALL, $urlMagicWords );
			if ( is_null( self::$globalCurl_handle ) ) self::initGlobalCurlHandle();
			curl_setopt( self::$globalCurl_handle, CURLOPT_HTTPGET, 1 );
			curl_setopt( self::$globalCurl_handle, CURLOPT_POST, 0 );
			curl_setopt( self::$globalCurl_handle, CURLOPT_URL, $url );
			curl_setopt( self::$globalCurl_handle, CURLOPT_FOLLOWLOCATION, 1 );
			curl_setopt( self::$globalCurl_handle, CURLOPT_HTTPHEADER, [] );
			if ( IAVERBOSE ) echo "Making query: $url\n";
			$data = curl_exec( self::$globalCurl_handle );
			switch ( strtolower( trim( DECODEMETHOD ) ) ) {
				case 'json_decode':
					$data = json_decode( $data, true );
					break;
				case 'unserialize':
					$data = unserialize( $data, [ 'allowed_classes' => false ] );
					break;
				default:
					return false;
			}
			if ( $data == EXPECTEDRETURN ) {
				return true;
			} else return false;
		} else return null;
	}

	/**
	 * Replaces magic word place holders with actual values.
	 * Uses a parameter string or returns the complete given string
	 * if the parameter doesn't match
	 *
	 * @param string $value A parameter or string to handle.
	 * @param array $magicwords A list of magic words and associative values to replace with.
	 *
	 * @access    public
	 * @return string Completed string
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public function getConfigText( $value, $magicwords = [] ) {
		if ( isset( $this->config[$value] ) ) {
			$string = $this->config[$value];
		} else $string = $value;
		$string = str_replace( "\\n", "\n", $string );
		foreach ( $magicwords as $magicword => $value ) {
			if ( $magicword === 'counts' && is_array( $value ) ) continue;
			$string = str_ireplace( "{{$magicword}}", $value ?? "", $string );
		}
		$string = str_replace( "\:", "ESCAPEDCOLON", $string );
		while ( preg_match( '/\{([^{}:]*timestamp)\:([^{}]*)\}/i', $string, $match ) ) {
			if ( isset( $magicwords[$match[1]] ) ) {
				if ( !empty( $match[2] ) && $match[2] != "automatic" ) {
					$string =
						str_replace( $match[0], DataGenerator::strftime( $match[2], $magicwords[$match[1]] ), $string );
				} elseif ( isset( $magicwords['timestampauto'] ) ) {
					$string =
						str_replace( $match[0],
							DataGenerator::strftime( $magicwords['timestampauto'], $magicwords[$match[1]] ),
							$string
						);
				} else $string = str_replace( $match[0], $magicwords[$match[1]], $string );
			} else {
				if ( !empty( $match[2] ) && $match[2] != "automatic" ) {
					$string =
						str_replace( $match[0], DataGenerator::strftime( $match[2], time() ), $string );
				} elseif ( isset( $magicwords['timestampauto'] ) ) {
					$string =
						str_replace( $match[0], DataGenerator::strftime( $magicwords['timestampauto'], time() ), $string
						);
				} else $string = str_replace( $match[0], time(), $string );
			}
		}
		while ( preg_match( '/\{permadead\:(.*?)\:(.*?)\}/i', $string, $match ) ) {
			if ( isset( $magicwords['permadead'] ) && $magicwords['permadead'] === true ) {
				$string =
					str_replace( $match[0], $match[1], $string );
			} else $string = str_replace( $match[0], $match[2], $string );
		}
		while ( preg_match( '/\{deadvalues\:(.*?)\:(.*?)(?:\:(.*?))?(?:\:(.*?))?\}/i', $string, $match ) ) {
			if ( isset( $magicwords['is_dead'] ) ) switch ( $magicwords['is_dead'] ) {
				case "yes":
					$string = str_replace( $match[0], explode( ";;", $match[1] )[0], $string );
					break;
				case "no":
					$string = str_replace( $match[0], explode( ";;", $match[2] )[0], $string );
					break;
				case "usurp":
					if ( isset( $match[3] ) ) {
						$string = str_replace( $match[0], explode( ";;", $match[3] )[0], $string );
						break;
					} else {
						$string = str_replace( $match[0], explode( ";;", $match[1] )[0], $string );
						break;
					}
			} else {
				$string = str_replace( $match[0], "", $string );
			}
		}
		while ( preg_match( '/\{df\:(.*?)\}/i', $string, $match ) ) {
			if ( isset( $magicwords['timestampauto'] ) ) {
				$rules = explode( ";;;", $match[1] );
				foreach ( $rules as $rule ) {
					$rule = explode( ";;", $rule );
					if ( $rule[0] == $magicwords['timestampauto'] ) {
						$string = str_replace( $match[0], $rule[1] ?? "", $string );
						break;
					}
				}
				$string = str_replace( $match[0], "", $string );
			} else $string = str_replace( $match[0], "", $string );
		}
		while ( preg_match( '/\$\$TIMESTAMP\$(.*?)\$\$/', $string, $timeFormat ) ) {
			if ( !empty( $timeFormat[1] ) && $timeFormat[1] != "automatic" ) {
				$string =
					str_replace( $timeFormat[0], DataGenerator::strftime( $timeFormat[1], time() ), $string );
			} elseif ( isset( $magicwords['timestampauto'] ) ) {
				$string =
					str_replace( $timeFormat[0], DataGenerator::strftime( $magicwords['timestampauto'], time() ),
						$string
					);
			} else $string = str_replace( $timeFormat[0], time(), $string );
		}
		while ( preg_match( '/\{ifany\:([a-z][a-z0-9_]*)\:([^{}]*)\}/i', $string, $match ) ) {
			$counter = strtolower( $match[1] );
			$include = isset( $magicwords['counts'][$counter] ) &&
			           is_int( $magicwords['counts'][$counter] ) && $magicwords['counts'][$counter] > 0;
			$string = str_replace( $match[0], $include ? $match[2] : "", $string );
		}
		$string = str_replace( "ESCAPEDCOLON", ":", $string );

		return replaceMagicInitWords( $string );
	}

	public static function flushMetrics() {
		self::$metricsHandler->flushEntries();
	}

	/**
	 * Close the resource handles
	 *
	 * @access    public
	 * @return void
	 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
	 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
	 * @author    Maximilian Doerr (Cyberpower678)
	 */
	public function closeResources() {
		$this->db->closeResource();
		// This is the only reference to the handle, so its connections are closed right here.
		self::$globalCurl_handle = null;
		$this->db = null;
	}
}
