<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$method = new ReflectionMethod( API::class, 'decodeCitoidMap' );
$method->setAccessible( true );
foreach ( [ false, '{', 'true', '"text"', '[null,[],42," "]' ] as $bad ) {
	if ( $method->invoke( null, $bad ) !== [] ) throw new RuntimeException( 'Invalid map accepted' );
}
if ( $method->invoke( null, '{"a":"Cite web","b":{}}' ) !== [ 'a' => 'Cite web' ] ) {
	throw new RuntimeException( 'Lost a valid template' );
}
