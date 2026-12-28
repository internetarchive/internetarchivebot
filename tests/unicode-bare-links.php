<?php

require_once __DIR__ . '/../app/src/Core/parse.php';
require_once __DIR__ . '/../app/src/Core/generator.php';

class API {
	public static function isArchive( $url, &$result ) {
		return false;
	}

	public static function isWikiToolURL( $url ) {
		return false;
	}
}

function large_preg_match( $regex, $text, &$matches ) {
	return preg_match( $regex, $text, $matches );
}

class UnicodeURLParser extends Parser {
	public function __construct() {
		$this->commObject = (object)[ 'config' => [
			'archive_tags' => [],
			'citation_tags' => [],
			'deadlink_tags' => [],
			'ignore_tags' => [],
			'inlang_tags' => [],
			'paywall_tags' => [],
		] ];
		$this->deadCheck = new class {
			public function sanitizeURL( $url ) {
				return $url;
			}
		};
	}

	public function analyzeURL( $url ) {
		$details = [ 'link_string' => $url, 'title' => '' ];
		$match = [ $url ];
		$this->analyzeBareURL( $details, $match );
		return $details;
	}
}

function expectURLDetails( $input, $details, $expected ) {
	foreach ( $expected as $field => $value ) {
		if ( !array_key_exists( $field, $details ) || $details[$field] !== $value ) {
			$actual = array_key_exists( $field, $details ) ? var_export( $details[$field], true ) : 'missing';
			throw new RuntimeException( "For $input, expected $field " . var_export( $value, true ) . ", got $actual" );
		}
	}
}

$parser = new UnicodeURLParser();
$cases = [
	'https://example.org/カフェ' => 'https://example.org/カフェ',
	'https://example.org/%E3%82%AB%E3%83%95%E3%82%A7' => 'https://example.org/%E3%82%AB%E3%83%95%E3%82%A7',
	'https://kotobank.jp/word/アガルタ-691636' => 'https://kotobank.jp/word/アガルタ-691636',
	'https://example.org/word/《カフェ》-123' => 'https://example.org/word/《カフェ》-123',
	'https://example.org/モーニング娘。' => 'https://example.org/モーニング娘。',
	'https://example.org/日本、東京' => 'https://example.org/日本、東京',
	'https://example.org/a.html。' => 'https://example.org/a.html',
	'https://example.org/a.pdf」参照' => 'https://example.org/a.pdf',
	'https://example.org/?id=5《標題》' => 'https://example.org/?id=5',
	'https://example.org/a、次の項目' => 'https://example.org/a',
	'https://example.org/a。b' => 'https://example.org/a',
	'https://example.org。' => 'https://example.org',
	'http://www。example。org/' => 'http://www。example。org/',
	'http://www。例子。org/' => 'http://www。例子。org/',
	'http://www。example。org/a.html。' => 'http://www。example。org/a.html',

	// Literal and escaped characters in paths, queries, and fragments.
	'https://example.org/' => 'https://example.org/',
	'https://example.org/a-b_1.html?x=2&y=3#section-4' => 'https://example.org/a-b_1.html?x=2&y=3#section-4',
	'https://example.org/中文/かな/한글。' => 'https://example.org/中文/かな/한글。',
	'https://example.org/café、notes' => 'https://example.org/café、notes',
	"https://example.org/cafe\u{0301}」notes" => "https://example.org/cafe\u{0301}」notes",
	'https://example.org/😀》notes' => 'https://example.org/😀》notes',
	'https://example.org/Ａ【附錄】' => 'https://example.org/Ａ【附錄】',
	'https://example.org/a：b。' => 'https://example.org/a：b。',
	'https://example.org/a，b' => 'https://example.org/a，b',
	'https://example.org/a-e%cc%81' => 'https://example.org/a-e%cc%81',
	'https://example.org/a%E3%80%82b' => 'https://example.org/a%E3%80%82b',
	'https://example.org/a%20b。' => 'https://example.org/a%20b',
	'https://example.org/a.html。、補足' => 'https://example.org/a.html',
	'https://example.org/a-【附錄】' => 'https://example.org/a-【附錄】',
	'https://example.org/?q=《標題》' => 'https://example.org/?q=《標題》',
	'https://example.org/?q=東京」参照' => 'https://example.org/?q=東京」参照',
	'https://example.org/?q=tokyo」参照' => 'https://example.org/?q=tokyo',
	'https://example.org/a#項目、詳細' => 'https://example.org/a#項目、詳細',
	'https://example.org/a#part-2、詳細' => 'https://example.org/a#part-2',
	'https://example.org/a?q=foo。bar' => 'https://example.org/a?q=foo',

	// Hostname separators and authority boundaries.
	'http://example。org' => 'http://example。org',
	'http://example。org。' => 'http://example。org',
	'HTTPS://A-B。EXAMPLE.org:8443/a』参照' => 'HTTPS://A-B。EXAMPLE.org:8443/a',
	'https://user:pass@www。example.org/a。' => 'https://user:pass@www。example.org/a',
	'https://www。example.org:8080?i=7、補足' => 'https://www。example.org:8080?i=7',
	'https://www。example.org/#part。notes' => 'https://www。example.org/#part',
	'https://www。example.org/a。b' => 'https://www。example.org/a',
	'https://www。example.org/日本、東京' => 'https://www。example.org/日本、東京',
	'https://例え。テスト/見出し。' => 'https://例え。テスト/見出し。',
	'https://www。例子.org/a。' => 'https://www。例子.org/a。',
	"https://cafe\u{0301}。example.org/" => "https://cafe\u{0301}。example.org/",
	'//www。example.org/a。' => '//www。example.org/a',
	'https://[2001:db8::1]:8443/a。' => 'https://[2001:db8::1]:8443/a',
	'https://127.0.0.1/a、次' => 'https://127.0.0.1/a',
];

foreach ( [ '、', '。', '」', '』', '】', '〉', '》', '〕' ] as $delimiter ) {
	$cases["https://example.org/$delimiter"] = 'https://example.org/';
	$unicodeURL = "https://example.org/日本$delimiter";
	$cases[$unicodeURL] = $unicodeURL;
}
foreach ( [ '「', '『', '【', '〈', '《', '〔' ] as $delimiter ) {
	$cases["https://example.org/a{$delimiter}標題"] = 'https://example.org/a';
	$cases["https://example.org/5{$delimiter}標題"] = 'https://example.org/5';
	$afterSlash = "https://example.org/{$delimiter}標題";
	$cases[$afterSlash] = $afterSlash;
}

foreach ( $cases as $input => $expected ) {
	expectURLDetails( $input, $parser->analyzeURL( $input ), [
		'url' => $expected,
		'original_url' => $expected,
		'link_string' => $input,
	] );
}

// Exercise URL extraction from wikitext before the bare-link punctuation rule.
$wikiCases = [
	[ 'See https://example.org/a.html。次項', 'https://example.org/a.html' ],
	[ 'https://kotobank.jp/word/アガルタ-691636', 'https://kotobank.jp/word/アガルタ-691636' ],
	[ 'https://example.org/word/《カフェ》-123', 'https://example.org/word/《カフェ》-123' ],
	[ 'https://example.org/a&#12290;続き', 'https://example.org/a' ],
	[ 'https://example.org/&#26085;本、東京', 'https://example.org/日本、東京' ],
	[ "https://example.org/日本\u{3000}下の説明", 'https://example.org/日本' ],
	[ "https://example.org/a.pdf\u{00A0}Details", 'https://example.org/a.pdf' ],
	[ 'https://example.org/日本</tvar>次項', 'https://example.org/日本' ],
	[ "https://example.org/a.html。''説明''", 'https://example.org/a.html' ],
	[ 'https://example.org/日本[[東京]]', 'https://example.org/日本' ],
	[ '[https://example.org/日本、東京 公式サイト]', 'https://example.org/日本、東京', [ 'title' => '公式サイト' ] ],
	[ 'http://www。example。org/a.html。', 'http://www。example。org/a.html' ],
	[ 'https://example.org/a#part-2、詳細', 'https://example.org/a#part-2', [ 'fragment' => 'part-2' ] ],
	[ 'https://example.org/a#項目。詳細', 'https://example.org/a#項目。詳細', [ 'fragment' => '項目。詳細' ] ],
];
foreach ( $wikiCases as $case ) {
	[ $input, $expected ] = $case;
	expectURLDetails( $input, $parser->getLinkDetails( $input, '' ), [
		'url' => $expected,
		'original_url' => $expected,
		'link_string' => $input,
		'link_type' => 'link',
	] + ( $case[2] ?? [] ) );
}
