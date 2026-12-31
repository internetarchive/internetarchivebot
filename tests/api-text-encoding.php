<?php

// The API repairs text that is not UTF-8 before it sends it as JSON.  api.php runs a whole request when it's loaded, so
// only take the function from it.

$source = file_get_contents( __DIR__ . '/../app/src/html/api.php' );
if ( !preg_match( '/^function json_prepare_array\(.*?^}/ms', $source, $function ) ) {
	throw new RuntimeException( 'json_prepare_array() not found' );
}
eval( $function[0] );

$texts = [
	''                       => '',
	"plain\0 text\n"         => "plain\0 text\n",
	'Köln, 東京 and 😀'         => 'Köln, 東京 and 😀',
	"K\xF6ln"                => 'Köln',
	"\x80 5, \x93quoted\x94" => '€ 5, “quoted”',
	"K\xF6ln and Köln"       => 'Köln and Köln',
	"\x81\x8D\x8F\x90\x9D"   => "\u{0081}\u{008D}\u{008F}\u{0090}\u{009D}",
	"\xE6\x9D"               => "æ\u{009D}",
	"cut off \xF0\x9F\x98"   => 'cut off ðŸ˜',
	"\xFF\xFE"               => 'ÿþ',
	// These aren't valid, but have the form of UTF-8 characters.
	"\xC0\x80 \xED\xA0\x80"  => "\xC0\x80 \xED\xA0\x80"
];
foreach ( $texts as $text => $expected ) {
	$actual = json_prepare_array( (string)$text );
	if ( $actual !== $expected ) {
		throw new RuntimeException( 'Text ' . bin2hex( $text ) . ' turned into ' . bin2hex( $actual ) );
	}
}

$data = [ 'number' => 5, 'null' => null, 'list' => [ true, 1.5, "\xE9" ] ];
if ( json_prepare_array( $data ) !== [ 'number' => 5, 'null' => null, 'list' => [ true, 1.5, 'é' ] ] ) {
	throw new RuntimeException( 'Values that are not text changed' );
}

echo "API text encoding regression tests passed.\n";
