<?php

// Page views must not wait for other wikis: they show stored names, and missing ones are fetched after the page is sent.

define( 'WIKIPEDIA', 'enwiki' );
require_once __DIR__ . '/../app/src/html/Includes/HTMLLoader.php';

class DB {
	public static $stored = [];

	public static function getConfiguration( $wiki, $role, $key = false ) {
		return self::$stored[$role][$key] ?? [];
	}

	public static function setConfiguration( $wiki, $role, $key, $data ) {
		self::$stored[$role][$key] = $data;
	}
}

class NamesLoader extends HTMLLoader {
	public static $requests = [];
	public static $broken = [];

	public function __construct( $langCode ) {
		$this->langCode = $langCode;
		$this->i18n = [];
	}

	public function name( $key ) {
		return $this->i18n[$key] ?? null;
	}

	// Stands in for the wikis.  Only the first one knows any names, and an unknown message is shown in brackets.
	protected static function postToWiki( $url, $post ) {
		self::$requests[] = $url;
		if ( in_array( $url, self::$broken ) ) return false;
		$known = [ '{{int:Project-localized-name-enwiki}}' => 'Englische Wikipedia', '{{#language:fr|de}}' => 'Französisch' ];
		$text = $url == 'first' ? strtr( $post['text'], $known ) : $post['text'];
		$text = preg_replace( [ '/\{\{int:(.*?)\}\}/', '/\{\{#language:(.*?)\|.*?\}\}/' ], [ '⧼$1⧽', 'Name of $1' ], $text );

		return json_encode( [ 'parse' => [ 'text' => [ '*' => "<div><p>$text\n</p></div>" ] ] ] );
	}
}

function expectSame( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( "$message: expected " . var_export( $expected, true ) . ', got ' .
		                            var_export( $actual, true ) );
	}
}

function viewPage( $langCode ) {
	global $languages;
	$languages = DB::getConfiguration( 'global', 'languages', $langCode );
	$loader = new NamesLoader( $langCode );
	$before = count( NamesLoader::$requests );
	$loader->loadWikisi18n();
	$loader->loadLanguages();
	expectSame( $before, count( NamesLoader::$requests ), 'A page view asked another wiki' );

	return $loader;
}

$wiki = static function ( $source, $language ) {
	return [ 'i18nsource' => $source, 'i18nsourcename' => $source . '-', 'language' => $language ];
};
$accessibleWikis = [ 'enwiki' => $wiki( 'first', 'en' ), 'frwiki' => $wiki( 'first', 'fr' ),
	'other' => $wiki( 'second', 'en' ), 'closed' => $wiki( 'third', 'en' ) + [ 'disabled' => true ] ];
DB::$stored['wiki-languages']['en'] = [ 'first-enwikiname' => 'enwiki - English Wikipedia' ];
// Serbian Wikipedia once turned the English list into Cyrillic.
DB::$stored['languages']['en'] = [ 'en' => 'ен - Енглисх', 'fr' => 'fr - French' ];

// The first view in a language falls back to the English names, then to the ID.
$page = viewPage( 'de' );
expectSame( 'enwiki - English Wikipedia', $page->name( 'first-enwikiname' ), 'English name' );
expectSame( 'frwiki', $page->name( 'first-frwikiname' ), 'ID as a last resort' );
expectSame( 'closed', $page->name( 'third-closedname' ), 'Disabled wiki' );
expectSame( [ 'en', 'fr - French' ], [ $languages['en'], $languages['fr'] ], 'Names without their code are not used' );

// One wiki doesn't answer.  Everything the others say is still saved, and nothing is made up for the missing name.
NamesLoader::$broken = [ 'second' ];
NamesLoader::refreshNames();
expectSame( [ 'first', 'second', 'first' ], NamesLoader::$requests, 'Every source is asked once, disabled ones never' );
expectSame( [ 'first-enwikiname' => 'enwiki - Englische Wikipedia', 'first-frwikiname' => 'frwiki' ],
	DB::$stored['wiki-languages']['de'], 'Saved wiki names' );
expectSame( 'fr - Französisch', DB::$stored['languages']['de']['fr'], 'Saved language name' );

// More views on the same day show the saved names and don't ask again, although one is still missing.
$page = viewPage( 'de' );
expectSame( 'enwiki - Englische Wikipedia', $page->name( 'first-enwikiname' ), 'Translated name' );
expectSame( 'other', $page->name( 'second-othername' ), 'Still missing' );
NamesLoader::refreshNames();
expectSame( 3, count( NamesLoader::$requests ), 'Asked twice on one day' );

// A day later it asks again.  Names that don't get an answer this time are kept.
NamesLoader::$broken = [ 'first' ];
DB::$stored['wiki-languages-lastcheck']['de'] -= 86400;
viewPage( 'de' );
NamesLoader::refreshNames();
expectSame( 5, count( NamesLoader::$requests ), 'Next day' );
expectSame( [ 'first-enwikiname' => 'enwiki - Englische Wikipedia', 'first-frwikiname' => 'frwiki', 'second-othername' => 'other' ],
	DB::$stored['wiki-languages']['de'], 'Old names are kept' );

// The broken English list repairs itself.
NamesLoader::$broken = [];
viewPage( 'en' );
NamesLoader::refreshNames();
expectSame( 'en - Name of en', DB::$stored['languages']['en']['en'], 'Repaired name' );
echo "Name loading tests passed.\n";
