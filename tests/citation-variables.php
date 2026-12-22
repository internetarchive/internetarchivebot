<?php

require_once __DIR__ . '/../app/src/Core/CiteMap.php';

$map = ( new ReflectionClass( CiteMap::class ) )->newInstanceWithoutConstructor();
if ( $map->fillVariables( [ 'url' => 'example/{epoch}' ], 'see {url}' ) !== 'see example/{epoch}' ||
	$map->fillVariables( [], '{epoch}' ) !== '{epoch}' ) throw new RuntimeException( 'Missing or rescanned token' );
foreach ( [ '{unknown}' => '{unknown}', 'date {epoch} {unknown} {epoch}' => 'date 123 {unknown} 123',
	'{epoch}' => 123, 'plain' => 'plain' ] as $input => $expected ) {
	if ( $map->fillVariables( [ 'archive_time' => 123 ], $input ) !== $expected ) {
		throw new RuntimeException( 'Unexpected placeholder substitution' );
	}
}
