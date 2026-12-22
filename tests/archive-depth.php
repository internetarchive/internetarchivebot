<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$method = new ReflectionMethod( API::class, 'resolveArchiveChain' );
$method->setAccessible( true );
$url = 'https://example.org/';
foreach ( [ [ $url => true ], array_fill( 0, 8, true ) ] as $seen ) {
	$data = [];
	$args = [ $url, &$data, false, &$seen ];
	if ( !$method->invokeArgs( null, $args ) || empty( $data['archive_partially_validated'] ) ||
		empty( $data['invalid_archive'] ) || isset( $data['url'] ) ) {
		throw new RuntimeException( 'Resolution must stop without guessing the original' );
	}
}
