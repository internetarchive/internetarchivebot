<?php
// The rules for reading citation templates, built and stored without a wiki or a database.
require_once __DIR__ . '/../app/src/Core/CiteMap.php';

define( 'WIKIPEDIA', 'testwiki' );
define( 'DISABLECONFIGUPDATE', false );

class DB {
	public static $stored = [];

	public static function getConfiguration( $wiki, $role, $key = false ) {
		$values = array_map( 'unserialize', self::$stored[$wiki][$role] ?? [] );
		return $key === false ? $values : ( $values[$key] ?? [] );
	}

	public static function setConfiguration( $wiki, $role, $key, $data ) {
		if ( $data === null ) unset( self::$stored[$wiki][$role][$key] );
		else self::$stored[$wiki][$role][$key] = serialize( $data );
		return true;
	}
}

class API {
	public static $templates = [];
	public static $pages = [];

	public static function getTemplateNamespaceName() {
		return 'Template';
	}

	public static function getModuleNamespaceName() {
		return 'Module';
	}

	public static function getTemplateData( $templates ) {
		$found = [];
		foreach ( $templates as $template ) $found[$template] = self::$templates[$template] ?? false;
		return $found;
	}

	public static function retrieveCitoidDefinitions() {
		return [];
	}

	public static function pagesExist( $pages ) {
		return array_fill_keys( $pages, true );
	}

	public static function getPageText( $page ) {
		return self::$pages[$page] ?? false;
	}

	public static function getBatchText( $pages ) {
		return array_fill_keys( $pages, 'text' );
	}
}

function expectRules( $label, $expected, $actual ) {
	if ( $actual !== $expected ) {
		throw new RuntimeException( "$label: expected " . var_export( $expected, true ) . ", got " .
			var_export( $actual, true ) );
	}
}

/** Builds the rules of a wiki from its general rule and the parameters of its templates. */
function updatedRules( $rule, $templates ) {
	API::$templates = $templates;
	DB::$stored = [ 'global' => [ 'citation-rules' => [
		'template-list' => serialize( array_map( function ( $name ) {
			return "{{{$name}}}";
		}, array_keys( $templates ) ) )
	] ] ];
	$global = ( new ReflectionClass( CiteMap::class ) )->newInstanceWithoutConstructor();
	foreach ( [ 'formalName' => 'Template:__GLOBAL__', 'informalName' => '__GLOBAL__', 'string' => $rule,
		'classification' => 'cite' ] as $name => $value ) {
		( new ReflectionProperty( CiteMap::class, $name ) )->setValue( $global, $value );
	}
	DB::setConfiguration( WIKIPEDIA, 'citation-rules', '__GLOBAL__', $global );
	DB::setConfiguration( WIKIPEDIA, 'citation-rules', '__TEMPLATE__', 'Cite web' );

	return CiteMap::getMaps( WIKIPEDIA, true );
}

// A rule for one archive on top of the general ones: the archive gets a copy of everything known so far.
$params = [ 'url' => [ 'required' => true ], 'title' => [], 'archive-url' => [], 'wayb' => [] ];
$maps = updatedRules( 'url={url}|title={title}|archive-url={archiveurl}|{@wayback|wayb={archivetimestamp:%Y}}',
	[ 'Cite web' => [ 'params' => $params ], '0' => [ 'params' => $params ] ] );
expectRules( 'archive with its own rule', [
	'@default' => '{{Cite web|archive-url={archiveurl}|url={url}|title={title}}}',
	'@wayback' => '{{Cite web|wayb={archivetimestamp:%Y}}}'
], $maps['Cite web']->renderMap() );
expectRules( 'general rules of that archive', [ 'url', 'title', 'archive_url', 'archive_date' ],
	array_keys( CiteMap::getGlobalMap()['services']['@wayback'] ) );

// {{0}} pads numbers.  PHP turns the name into a number, which must not make it a citation template.
expectRules( 'template 0 stays disabled', true, $maps[0]->isDisabled() );
expectRules( 'template 0 has no rules', [], $maps[0]->getMap() );
expectRules( 'template 0 stays stored', true, isset( DB::$stored[WIKIPEDIA]['citation-rules'][0] ) );

// What was stored loads again without a message and stays the same.
foreach ( DB::$stored[WIKIPEDIA]['citation-rules'] as $name => $data ) {
	expectRules( "stored rules of $name", $data, serialize( unserialize( $data ) ) );
}

// A module that takes its list of values from somewhere else must not stop the update.
API::$pages = [
	'Module:Cite/Configuration' => "citation_config.aliases = {\n\t['URL'] = 'url',\n\t['UrlStatus'] = 'url-status',\n}\n" .
		"citation_config.defaults = { ['UrlStatus'] = 'dead' }\n" .
		"citation_config.keywords = { ['url-status'] = {'dead', 'live'} }\n",
	'Module:Cite' => "if in_array (UrlStatus, cfg.live) then\n\tlocal arch_text = cfg.messages['archived'];\n"
];
$maps = updatedRules( '#CS[[Cite/Configuration]]', [ 'Cite web' => [ 'params' => $params + [ 'url-status' => [] ] ] ] );
expectRules( 'list from somewhere else',
	[ '@default' => '{{Cite web|archive-url={archiveurl}|url={url}|url-status={deadvalues:dead;;live:::yes}}}' ], $maps['Cite web']->renderMap() );

$map = new CiteMap( 'Wayback', false, 'archive' );
expectRules( 'first requirement', true, $map->addAssertion( 'archive_url' ) );
expectRules( 'same requirement', false, $map->addAssertion( 'archive_url' ) );
