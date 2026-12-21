<?php

require_once __DIR__ . '/../app/src/Core/DB.php';

$prefix = 'https://example.org/';
$boundary = $prefix . str_repeat( 'a', 767 - strlen( $prefix ) );
foreach ( [ $boundary, $prefix . str_repeat( 'é', 767 - strlen( $prefix ) ) ] as $url ) {
	if ( !DB::canStoreURL( $url ) || DB::canStoreURL( $url . 'b' ) ) {
		throw new RuntimeException( 'The full URL length must fit the character limit' );
	}
}
if ( DB::canStoreURL( '' ) || DB::canStoreURL( false ) ) {
	throw new RuntimeException( 'Empty or unavailable URL cannot be a storage key' );
}
