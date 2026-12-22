<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

class DB {
	public static function accessArchiveCache( $url ) {
		return $url;
	}
}

$method = new ReflectionMethod( API::class, 'acceptResolverURL' );
$method->setAccessible( true );
$seen = [];
$url = 'https://example.org/';
if ( !$method->invokeArgs( null, [ $url, &$seen ] ) || $method->invokeArgs( null, [ $url, &$seen ] ) ||
	$method->invokeArgs( null, [ [], &$seen ] ) || $method->invokeArgs( null, [ '', &$seen ] ) ) {
	throw new RuntimeException( 'Invalid cache transition' );
}
if ( API::resolveWikiwixURL( $url, false ) !== [] || API::resolveFreezepageURL( $url ) !== [] ||
	API::toBase( 62 ) !== '10' ) {
	throw new RuntimeException( 'Unexpected cache or conversion result' );
}

foreach ( [ PHP_INT_MAX, (string)PHP_INT_MAX, 62.0, '00062', 0, '0' ] as $number ) {
	if ( API::to10( API::toBase( $number ) ) !== (int)$number ) {
		throw new RuntimeException( 'Integer precision lost during base conversion' );
	}
}
foreach ( [ -1, 1.5, '1.5', '1e3', PHP_INT_MAX . '0', INF, NAN, false, [] ] as $invalid ) {
	if ( API::toBase( $invalid ) !== '' ) throw new RuntimeException( 'Invalid whole number accepted' );
}
if ( API::toBase( 15, 1 ) !== '' || API::toBase( 15, 63 ) !== '' ) {
	throw new RuntimeException( 'Invalid base accepted' );
}
