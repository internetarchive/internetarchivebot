<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

class HistoryPatternTestAPI extends API {
	public static function matches( $url, $text ) {
		return preg_match( self::historyURLPattern( $url ), $text );
	}
}

$url = 'https://example.org/story1';
foreach ( [ $url, "[http://example.org/story1 Story]", "{{cite web|url=$url|title=A}}",
	"See ($url).", "$url#section", "$url</ref>", "''$url''", "<a href='$url'>link</a>" ] as $text ) {
	if ( HistoryPatternTestAPI::matches( $url, $text ) !== 1 ) {
		throw new RuntimeException( "Missed URL in $text" );
	}
}
foreach ( [ '0', '/more', '?page=2', '.html', '%20more', '-part', '&id=3', "'name", '.html}', '?x=y|' ] as $suffix ) {
	if ( HistoryPatternTestAPI::matches( $url, $url . $suffix ) !== 0 ) {
		throw new RuntimeException( "Matched a prefix of $url$suffix" );
	}
}

foreach ( [ "{{cite web|url=$url.|title=A}}", "[$url.)]", "https://other.example/$url" ] as $text ) {
	// A URL followed by punctuation inside a parameter should remain distinct.
	if ( HistoryPatternTestAPI::matches( $url, $text ) === 1 ) {
		throw new RuntimeException( "Matched a distinct URL in $text" );
	}
}
