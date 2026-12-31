<?php
// New source text for links, without a wiki or a database.
require_once __DIR__ . '/../app/src/Core/APII.php';
require_once __DIR__ . '/../app/src/Core/generator.php';
require_once __DIR__ . '/../app/src/Core/localization.php';

function replaceMagicInitWords( $text ) {
	return $text;
}

function expectText( $label, $expected, $actual ) {
	if ( $actual !== $expected ) {
		throw new RuntimeException( "$label: expected " . var_export( $expected, true ) . ", got " .
			var_export( $actual, true ) );
	}
}

class TextGenerator extends DataGenerator {
	public function __construct( $commObject ) {
		$this->commObject = $commObject;
	}

	public function retrieveDateFormat( $default = false ) {
		return '%Y';
	}
}

class TextAPI extends API {
	public function __construct() {
		$this->config = [ 'deadlink_tags' => [ 'dead link' ], 'archive_tags' => [ 'wayback' ], 'ignore_tags' => [] ];
	}
}

$generator = new TextGenerator( new TextAPI() );

// The search text can be missing, or the place it was found at can lie behind the end of the text.
foreach ( [
	[ [ '', 'x', 'abc' ], 'abc', 0 ], [ [ '', 'x', 'abc', 1, 0, 'def' ], 'def', 0 ],
	[ [ 'b', 'x', 'abab', 1, 2 ], 'abax', 1 ], [ [ 'b', 'x', 'abab', 1, 3, 'ab ab' ], 'ab ax', 1 ],
	[ [ 'ab', 'x', 'ab', 1, 9, 'ab ab' ], 'x ab', 1 ], [ [ 'ab', 'x', 'ab', 1, 40, 'ab ab' ], 'x ab', 1 ],
	[ [ 'q', 'x', 'abab', 1, 3, 'ab ab' ], 'ab ab', 0 ]
] as $id => [ $arguments, $text, $replaced ] ) {
	$count = null;
	array_splice( $arguments, 3, 0, [ &$count ] );
	expectText( "replacement $id", $text, DataGenerator::str_replace( ...$arguments ) );
	expectText( "replacement count $id", $replaced, $count );
}

// A link whose own address got lost keeps its text, and a broken character in the text behind it is no error.
$link = [
	'link_string' => '[http://example.org/ A]', 'remainder' => "\xC3", 'has_archive' => false, 'is_archive' => false,
	'archive_type' => '', 'link_type' => 'link', 'tagged_dead' => false,
	'newdata' => [ 'has_archive' => true, 'is_archive' => true, 'archive_type' => 'link', 'archive_url' => 'http://archive.org/' ]
];
expectText( 'link without its address', '[http://example.org/ A]',
	$generator->generateString( [ 'link_type' => 'externallink', 'externallink' => $link ] ) );
expectText( 'link with its address', '[http://archive.org/ A]',
	$generator->generateString( [ 'link_type' => 'externallink', 'externallink' => [ 'original_url' => 'http://example.org/' ] + $link ] ) );

// The time of an archive can be unknown, and the first of several other parameters can be gone from the rules.
$map = [
	'params' => [ 'url', 'archive-url', 'bot', 'id' ],
	'data' => [
		[ 'mapto' => [ 0 ], 'valueString' => '{url}' ], [ 'mapto' => [ 1 ], 'valueString' => '{archiveurl}' ],
		[ 'mapto' => [ 2 ], 'valueString' => 'IABot {microepochbase62}' ]
	],
	'services' => [ '@default' => [ 'url' => [ 0 ], 'archive_url' => [ 1 ], 'other' => [ 1 => 2 ] ] ]
];
$link = [
	'link_template' => [ 'template_map' => $map, 'parameters' => [ 'url' => 'http://example.org/' ] ],
	'url' => 'http://example.org/', 'string' => '', 'link_string' => '', 'remainder' => '', 'access_time' => 'x',
	'title' => 'A', 'tagged_dead' => false, 'is_dead' => true, 'has_archive' => false, 'is_archive' => false,
	'link_type' => 'template', 'newdata' => [ 'archive_time' => 'x', 'archive_url' => 'http://archive.org/' ]
];
expectText( 'citation is filled', true, $generator->generateNewCitationTemplate( $link ) );
expectText( 'citation parameters', [ 'url' => 'http://example.org/', 'archive-url' => 'http://archive.org/', 'bot' => 'IABot 0' ],
	$link['newdata']['link_template']['parameters'] );
$link['newdata']['archive_time'] = 1300000000;
unset( $link['newdata']['link_template'], $link['link_template']['template_map']['services']['@default']['other'] );
$link['link_template']['template_map']['services']['@default']['other'] = [ 2 ];
$generator->generateNewCitationTemplate( $link );
expectText( 'citation with a time', 'IABot 5x9ECL2Bs', $link['newdata']['link_template']['parameters']['bot'] );

// Every language translates its months both ways.
foreach ( get_class_methods( 'IABotLocalization' ) as $method ) {
	if ( substr( $method, -7 ) === '_extend' ) continue;
	foreach ( [ 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October',
		'November', 'December' ] as $month ) {
		expectText( "$method $month", $month,
			IABotLocalization::$method( IABotLocalization::$method( $month ), true ) );
	}
}
