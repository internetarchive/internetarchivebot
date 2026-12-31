<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

function expectVefsafn( $url, $expected ) {
	$actual = API::resolveVefsafnURL( $url );
	if ( $actual !== $expected ) {
		throw new RuntimeException( "Unexpected result for $url: " . var_export( $actual, true ) );
	}
}

// The current form is accepted unchanged.
$current = 'https://vefsafn.is/is/20260308012321/https://www.visindavefur.is/svar.php?id=27245';
expectVefsafn( $current, [
	'archive_url' => $current,
	'url' => 'https://www.visindavefur.is/svar.php?id=27245',
	'archive_time' => 1772933001,
	'archive_host' => 'vefsafn'
] );

// The retired wayback host is converted to the current form, keeping
// the original URL's scheme intact.
foreach ( [ 'http', 'https' ] as $scheme ) {
	expectVefsafn( "$scheme://wayback.vefsafn.is/wayback/20060413000000/http://x.is/", [
		'archive_url' => 'https://vefsafn.is/is/20060413000000/http://x.is/',
		'url' => 'http://x.is/',
		'archive_time' => 1144886400,
		'archive_host' => 'vefsafn',
		'convert_archive_url' => true
	] );
}

// A replay modifier survives the conversion.
expectVefsafn( 'http://wayback.vefsafn.is/wayback/20060413000000id_/http://x.is/', [
	'archive_url' => 'https://vefsafn.is/is/20060413000000id_/http://x.is/',
	'url' => 'http://x.is/',
	'archive_time' => 1144886400,
	'archive_host' => 'vefsafn',
	'convert_archive_url' => true
] );

// A converted URL resolves again as the current form, with no further conversion.
$converted = API::resolveVefsafnURL( 'http://wayback.vefsafn.is/wayback/20060413000000/http://x.is/' );
$again = API::resolveVefsafnURL( $converted['archive_url'] );
if ( isset( $again['convert_archive_url'] ) || $again['archive_url'] !== $converted['archive_url'] ||
	$again['archive_time'] !== $converted['archive_time'] ) {
	throw new RuntimeException( 'A converted Vefsafn URL should be stable' );
}

// Invalid or partial timestamps are not treated as archives.
foreach ( [
	'http://wayback.vefsafn.is/wayback/2006/http://x.is/',
	'http://wayback.vefsafn.is/wayback/20061340000000/http://x.is/',
	'http://wayback.vefsafn.is/wayback/20060413000000/'
] as $url ) {
	expectVefsafn( $url, [] );
}
