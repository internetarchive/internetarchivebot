<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$method = new ReflectionMethod( API::class, 'retryDelay' );
$method->setAccessible( true );
foreach ( [ [ 200, null, null ], [ 400, null, null ], [ 408, null, 1 ], [ 503, null, 1 ],
	[ 429, '20', 20 ], [ 429, 'bad', 1 ], [ 429, '900', 600 ] ] as $case ) {
	if ( $method->invoke( null, $case[0], $case[1] ) !== $case[2] ) {
		throw new RuntimeException( 'Unexpected retry decision' );
	}
}
