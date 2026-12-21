<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$method = new ReflectionMethod( API::class, 'smallerTemplateBatch' );
$method->setAccessible( true );
foreach ( [ null, false, true, 0, -1, [], 'bad', 1.5, '3', 4 ] as $bad ) {
	if ( $method->invoke( null, $bad, 3 ) !== false ) throw new RuntimeException( 'Bad limit accepted' );
}
if ( $method->invoke( null, '2', 3 ) !== 2 ) throw new RuntimeException( 'Valid limit rejected' );
