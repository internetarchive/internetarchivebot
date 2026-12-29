<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

class HistoryPatternTestAPI extends API {
	public static function matches( $url, $text ) {
		return preg_match( self::historyURLPattern( $url ), $text );
	}
}

$url = 'https://example.org/story1';
foreach ( [ $url, "[http://example.org/story1 Story]", "{{cite web|url=$url|title=A}}",
	"See ($url).", "$url#section", "$url</ref>", "''$url''", "<a href='$url'>link</a>", "https://other.example/$url" ] as $text ) {
	if ( HistoryPatternTestAPI::matches( $url, $text ) !== 1 ) {
		throw new RuntimeException( "Missed URL in $text" );
	}
}
foreach ( [ '0', '/more', '?page=2', '.html', '%20more', '-part', '&id=3', "'name", '.html}', '?x=y|' ] as $suffix ) {
	if ( HistoryPatternTestAPI::matches( $url, $url . $suffix ) !== 0 ) {
		throw new RuntimeException( "Matched a prefix of $url$suffix" );
	}
}

// Revision text may put East Asian prose or punctuation directly after a URL.
foreach ( [
	"[$url\u{3000}Title]",
	"[$url\u{3000}記事]",
	"{$url}。次の文",
	"（{$url}）",
	"<ref>$url.</ref>",
	"($url)</ref>",
	"[$url.)]",
	"{{cite web|url=$url.|title=A}}",
] as $text ) {
	if ( HistoryPatternTestAPI::matches( $url, $text ) !== 1 ) {
		throw new RuntimeException( "Missed a URL at a prose boundary in $text" );
	}
}

// Archive links can contain the only occurrence of the original URL in a revision.
$url = 'https://www.bbc.co.uk/news';
$archive = 'https://web.archive.org/web/2016/http://www.bbc.co.uk/news';
foreach ( [ $archive, "[$archive BBC]", "{{webarchive|url=$archive}}",
	"$archive#section", 'https://web.archive.org/web/20160101000000/HTTPS://www.bbc.co.uk/news' ] as $text ) {
	if ( HistoryPatternTestAPI::matches( $url, $text ) !== 1 ) {
		throw new RuntimeException( "Missed original URL in archive link $text" );
	}
}
foreach ( [ "[$archive/uk-123 BBC]", "{{webarchive|url=$archive.html}}",
	"$archive?edition=uk", "$archive-longer", "$archive&foo=bar" ] as $text ) {
	if ( HistoryPatternTestAPI::matches( $url, $text ) !== 0 ) {
		throw new RuntimeException( "Matched a URL prefix inside archive link $text" );
	}
}

// Both serialized forms of a non-breaking space must behave like ordinary whitespace.
foreach ( [ '&nbsp;', "\xC2\xA0" ] as $space ) {
	foreach ( [ "$url$space", "$url{$space}text", "[$url{$space}Label]", "See ($url).$space",
		"$url'$space", "$url''{$space}text", "$url.{$space}Next", "$archive{$space}BBC" ] as $text ) {
		if ( HistoryPatternTestAPI::matches( $url, $text ) !== 1 ) {
			throw new RuntimeException( "Missed URL before non-breaking space in $text" );
		}
	}
}
foreach ( [ '&nbsp=1', '&nbspx;', '%C2%A0', '.html&nbsp;', '/more' . "\xC2\xA0" ] as $suffix ) {
	if ( HistoryPatternTestAPI::matches( $url, $url . $suffix ) !== 0 ) {
		throw new RuntimeException( "Matched a prefix of $url$suffix" );
	}
}

// Exercise the same boundaries across different literal URL shapes.
foreach ( [
	'https://example.org',
	'http://example.org:8080/article/',
	'https://example.org/a+b~c(1).html',
	'https://example.org/search?q=one.two&n=2',
	'https://example.org/a%20b%2Fc',
	'https://[2001:db8::1]:8443/article',
	"https://example.org/caf\xC3\xA9",
] as $url ) {
	foreach ( [ '', "\r\nNext", "\tNext", '&nbsp;Next', "\xC2\xA0Next", '#section',
		']', '}}', '|title=A', '"', "''bold", '). More' ] as $suffix ) {
		if ( HistoryPatternTestAPI::matches( $url, $url . $suffix ) !== 1 ) {
			throw new RuntimeException( "Missed complete URL $url before suffix " . var_export( $suffix, true ) );
		}
	}
	foreach ( [ 'x', '/more', '?page=2', '&id=3', '.html', '%2F', '-more', '_more', ':8081',
		'&amp;id=3', '&nbspx;' ] as $suffix ) {
		if ( HistoryPatternTestAPI::matches( $url, $url . $suffix ) !== 0 ) {
			throw new RuntimeException( "Matched prefix $url before suffix " . var_export( $suffix, true ) );
		}
	}
}

// Only HTTP/HTTPS scheme variants are interchangeable; URL bodies stay literal.
foreach ( [
	[ 'http://example.org/News', 'HTTPS://example.org/News' ],
	[ 'https://example.org/search?q=a+b&n=2', 'http://example.org/search?q=a+b&n=2' ],
	[ 'https://example.org/news#section', 'https://example.org/news#section]' ],
	[ 'https://example.org/a~b', '{{cite web|url=https://example.org/a~b|title=A}}' ],
] as $case ) {
	if ( HistoryPatternTestAPI::matches( $case[0], $case[1] ) !== 1 ) {
		throw new RuntimeException( "Missed equivalent URL " . var_export( $case, true ) );
	}
}
foreach ( [
	[ 'https://example.org/News', 'https://example.org/news' ],
	[ 'https://example.org/file.html', 'https://example.org/fileXhtml' ],
	[ 'https://example.org/a+b', 'https://example.org/aaab' ],
	[ 'https://example.org/a(1)', 'https://example.org/a1' ],
	[ 'https://example.org/a~b', 'https://example.org/aXb' ],
	[ 'https://example.org/search?q=a+b&n=2', 'https://example.org/search?q=a%20b&n=2' ],
	[ 'https://example.org/search?q=a+b&n=2', 'https://example.org/search?n=2&q=a+b' ],
	[ 'https://example.org/news#section', 'https://example.org/news#section2' ],
	[ 'https://example.org/a%20b', 'https://example.org/a%2520b' ],
	[ 'https://example.org/news', 'ftp://example.org/news' ],
] as $case ) {
	if ( HistoryPatternTestAPI::matches( $case[0], $case[1] ) !== 0 ) {
		throw new RuntimeException( "Matched a different URL " . var_export( $case, true ) );
	}
}

// Different Wayback replay modifiers and nested snapshots must preserve the ending boundary.
$url = 'http://example.org/news';
foreach ( [
	'https://web.archive.org/web/20161231235959/',
	'https://web.archive.org/web/20161231235959id_/',
	'https://web.archive.org/web/20161231235959if_/',
	'https://web.archive.org/web/20161231235959im_/',
	'https://web.archive.org/web/20201231235959/https://web.archive.org/web/20161231235959/',
] as $prefix ) {
	$archived = $prefix . $url;
	foreach ( [ $archived, "[$archived Label]", "[$archived&nbsp;Label]",
		"[$archived\xC2\xA0Label]", "$archived#section" ] as $text ) {
		if ( HistoryPatternTestAPI::matches( $url, $text ) !== 1 ) {
			throw new RuntimeException( "Missed archived URL in $text" );
		}
	}
	foreach ( [ '/more', '.html', '?edition=uk', '&id=3' ] as $suffix ) {
		$text = '[' . $prefix . $url . $suffix . ' Label]';
		if ( HistoryPatternTestAPI::matches( $url, $text ) !== 0 ) {
			throw new RuntimeException( "Matched a prefix inside archived URL in $text" );
		}
	}
}

// A rejected earlier occurrence must not hide a valid later occurrence in the same revision.
foreach ( [
	"$url/more\n[$url News]",
	"[$url.html Other] {{cite web|url=$url|title=News}}",
	"$url?edition=uk\n$url&nbsp;News",
	"\xFF unrelated revision bytes\n$url",
] as $text ) {
	if ( HistoryPatternTestAPI::matches( $url, $text ) !== 1 ) {
		throw new RuntimeException( "Missed valid occurrence in " . var_export( $text, true ) );
	}
}
foreach ( [ "$url/more\n$url.html", "$url?edition=uk\n$url&amp;id=3", '', 'No links here.' ] as $text ) {
	if ( HistoryPatternTestAPI::matches( $url, $text ) !== 0 ) {
		throw new RuntimeException( "Matched non-existent complete URL in " . var_export( $text, true ) );
	}
}
