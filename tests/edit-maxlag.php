<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$method = new ReflectionMethod( API::class, 'retryLaggedEdit' );
$method->setAccessible( true );
foreach ( [ 1 => true, 2 => true, 3 => false, 4 => false ] as $attempt => $expected ) {
	if ( $method->invoke( null, 'maxlag', $attempt ) !== $expected ||
		$method->invoke( null, 'badtoken', $attempt ) ) throw new RuntimeException( 'Wrong retry decision' );
}
