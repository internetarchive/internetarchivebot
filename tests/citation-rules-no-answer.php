<?php

// Updates citation rules with the bot's real code on a pretend wiki, where any request can go unanswered.
// Within this namespace, the functions and classes below stand in for PHP's curl functions, the metrics
// and the bot's database.

namespace CitationRulesNoAnswer;

use ReflectionProperty;
use RuntimeException;
use UnexpectedValueException;

const API = 'https://example.org/w/api.php';
const OAUTH = 'https://example.org/oauth';
const WIKIPEDIA = 'testwiki';
const WIKIFARM = 'test';
const UNIQUEID = 'test';
const USERAGENT = 'test';
const IAVERBOSE = false;
const DISABLECONFIGUPDATE = false;

class MetricsDriver {
	public function createEntry() {
	}
}

class DB {
	public static $rules = [];

	public static function getConfiguration( $wiki ) {
		if ( $wiki === 'global' ) return [ '{{Cite book}}', '{{Cite news}}', '{{Cite web}}' ];

		return array_map( 'unserialize', self::$rules );
	}

	public static function setConfiguration( $wiki, $role, $key, $data ) {
		if ( $wiki === 'global' ) return true;
		if ( $data === null ) unset( self::$rules[$key] );
		else self::$rules[$key] = serialize( $data );

		return true;
	}
}

class Wiki {
	public static $options = [];

	public static $pages = [
		'Module:Cite' => 'return cite',
		'Module:Cite/Configuration' => "local aliases = { ['Title'] = 'title', ['URL'] = 'url' }",
		'Template:Cite book' => '{{#invoke:Cite|book}}',
		'Template:Cite news' => '{{#invoke:Cite|news}}',
		'Template:Cite web' => '{{#invoke:Cite|web}}'
	];

	public static $parameters = [ 'title' => [ 'aliases' => [] ], 'url' => [ 'aliases' => [] ] ];

	public static $hasTemplateData = true;

	public static $requests = 0;

	// The numbers of the requests that get no answer
	public static $unanswered = [];

	public static function answer( $request ) {
		if ( $request['action'] === 'templatedata' && !self::$hasTemplateData ) {
			return [ 'error' => [ 'code' => 'badvalue' ] ];
		}
		$pages = [];
		foreach ( explode( '|', $request['titles'] ) as $title ) {
			$page = [ 'title' => $title ];
			if ( !isset( self::$pages[$title] ) ) $page['missing'] = '';
			elseif ( $request['action'] === 'templatedata' ) {
				if ( $title === 'Template:Cite news' ) $page['notemplatedata'] = '';
				else $page['params'] = self::$parameters;
			} elseif ( isset( $request['prop'] ) ) {
				$page['revisions'] = [ [ 'revid' => 1, 'slots' => [ 'main' => [ '*' => self::$pages[$title] ] ] ] ];
			}
			$pages[] = $page;
		}

		return $request['action'] === 'templatedata' ? [ 'pages' => $pages ] : [ 'query' => [ 'pages' => $pages ] ];
	}
}

function curl_init() {
	return true;
}

function curl_setopt( $handle, $option, $value ) {
	Wiki::$options[$option] = $value;
}

function curl_exec( $handle ) {
	Wiki::$requests++;
	if ( in_array( Wiki::$requests, Wiki::$unanswered ) ) return false;
	$request = Wiki::$options[CURLOPT_POSTFIELDS] ?? [];
	if ( !Wiki::$options[CURLOPT_POST] ) parse_str( parse_url( Wiki::$options[CURLOPT_URL], PHP_URL_QUERY ), $request );

	return json_encode( Wiki::answer( $request ) );
}

function curl_getinfo( $handle ) {
	$code = in_array( Wiki::$requests, Wiki::$unanswered ) ? 0 : 200;

	return [ 'http_code' => $code, 'request_size' => 0, 'size_download' => 0 ];
}

foreach ( [ 'APII', 'CiteMap' ] as $file ) {
	eval( 'namespace ' . __NAMESPACE__ . '; use UnexpectedValueException; ?>' .
		file_get_contents( __DIR__ . "/../app/src/Core/$file.php" ) );
}

function setStatic( $class, $name, $value ) {
	$property = new ReflectionProperty( $class, $name );
	$property->setAccessible( true );
	$property->setValue( null, $value );
}

// Update the stored rules like a bot that has just started. Returns why the update stopped, or an empty string.
function updateRules( $unanswered = [] ) {
	setStatic( API::class, 'cachedTemplateData', [] );
	setStatic( CiteMap::class, 'sources', [] );
	setStatic( CiteMap::class, 'lastSourceUpdate', [] );
	setStatic( CiteMap::class, 'requireUpdate', true );
	Wiki::$requests = 0;
	Wiki::$unanswered = $unanswered;
	try {
		CiteMap::getMaps( WIKIPEDIA, true );
	} catch ( UnexpectedValueException $e ) {
		return $e->getMessage();
	}

	return '';
}

$accessibleWikis = [ WIKIPEDIA => [ 'i18nsource' => API ] ];
setStatic( API::class, 'namespaces', [ 10 => [ '*' => 'Template' ], 828 => [ '*' => 'Module' ] ] );
setStatic( API::class, 'titlesLimit', 50 );
setStatic( API::class, 'metricsHandler', new MetricsDriver() );

// Someone entered a rule for Cite web. The others follow the wiki's configuration page, Cite news without TemplateData.
$texts = [ '__GLOBAL__' => '#CS[[Cite/Configuration]]', 'Cite web' => 'url|link={url}|title={title}' ];
foreach ( [ '__GLOBAL__', 'Cite book', 'Cite news', 'Cite web' ] as $name ) {
	$rule = new CiteMap( $name );
	if ( isset( $texts[$name] ) ) $rule->loadMapString( $texts[$name] );
	DB::$rules[$name] = serialize( $rule );
}
$stopped = updateRules();
$stored = DB::$rules;
$requests = Wiki::$requests;
foreach ( [ 'Cite book', 'Cite news', 'Cite web' ] as $name ) {
	if ( $stopped || !isset( unserialize( $stored[$name] ?? 'N;' )->getMap()['services']['@default']['url'] ) ) {
		throw new RuntimeException( "The update of $name should have worked: $stopped" );
	}
}

// The stored rules stay as they are when one request goes unanswered, or that one and all after it.
for ( $i = 1; $i <= $requests; $i++ ) {
	foreach ( [ [ $i ], range( $i, 100 ) ] as $unanswered ) {
		DB::$rules = $stored;
		updateRules( $unanswered );
		foreach ( [ '__GLOBAL__', 'Cite book', 'Cite news', 'Cite web' ] as $name ) {
			if ( ( DB::$rules[$name] ?? '' ) !== $stored[$name] ) {
				throw new RuntimeException( "The rule for $name changed after request $i of $requests got no answer" );
			}
		}
	}
}

// Real answers still count: changed parameters are picked up, and a deleted template loses its rule.
DB::$rules = $stored;
Wiki::$parameters['url']['aliases'][] = 'weblink';
unset( Wiki::$pages['Template:Cite news'] );
if ( updateRules() !== '' || strpos( DB::$rules['Cite book'], 'weblink' ) === false ||
	isset( DB::$rules['Cite news'] ) || !isset( DB::$rules['Cite web'] ) ) {
	throw new RuntimeException( 'The update should follow what the wiki says' );
}

// A wiki without TemplateData rejects the request. That is an answer, so the bot has to keep running there.
Wiki::$hasTemplateData = false;
if ( updateRules() !== '' ) throw new RuntimeException( 'Stopped on a wiki without TemplateData' );
