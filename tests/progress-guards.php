<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$next = new ReflectionMethod( API::class, 'advanceContinuation' );
$next->setAccessible( true );
$resume = [];
$seen = [];
foreach ( [ 'first', 'second', 'first' ] as $index => $value ) {
	$token = [ 'continue' => '||', 'rvcontinue' => $value ];
	if ( $index === 2 ) $token = array_reverse( $token, true );
	$ok = $next->invokeArgs( null, [ &$resume, $token, &$seen ] );
	if ( $ok !== ( $index < 2 ) ) throw new RuntimeException( 'Unexpected pagination decision' );
}
foreach ( [ [], false, [ 'bad' => [] ] ] as $bad ) {
	if ( $next->invokeArgs( null, [ &$resume, $bad, &$seen ] ) ) {
		throw new RuntimeException( 'Invalid continuation accepted' );
	}
}
