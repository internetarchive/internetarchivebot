<?php

require_once __DIR__ . '/../app/src/Core/APII.php';
require_once __DIR__ . '/../app/src/Core/parse.php';
require_once __DIR__ . '/../app/src/Core/FalsePositives.php';

$comm = (object)[ 'db' => (object)[ 'dbValues' => [
	[ 'live_state' => 1 ], [ 'live_state' => 1 ]
] ] ];
$parser = ( new ReflectionClass( Parser::class ) )->newInstanceWithoutConstructor();
$parser->commObject = $comm;
foreach ( [ $parser, new FalsePositives( $comm, null ) ] as $checker ) {
	$allow = true;
	$checker->isLikelyFalsePositive( 0, [ 'tagged_dead' => true, 'tag_type' => 'parameter' ], $allow );
	if ( $allow ) {
		throw new RuntimeException( 'Expected the first modification to be suppressed' );
	}
	$checker->isLikelyFalsePositive( 1, [ 'tagged_dead' => false ], $allow );
	if ( !$allow ) {
		throw new RuntimeException( 'The previous link suppressed an independent edit' );
	}
}

$method = new ReflectionMethod( Parser::class, 'discardProposedEdit' );
$method->setAccessible( true );
$modified = [ '1:0' => [ 'type' => 'fix' ], '1:1' => [ 'type' => 'tagged' ],
	'1:2' => [ 'type' => 'tagged' ] ];
$stats = [ 'rescued' => 1, 'tagged' => 2, 'archived' => 0 ];
$rescued = 1;
$tagged = 2;
$notrescued = 1;
foreach ( [ '1:0' => false, '1:1' => false, '1:2' => true, '1:3' => false ] as $key => $hasArchive ) {
	$args = [ $key, [ 'has_archive' => $hasArchive ], &$modified, &$stats, &$rescued, &$tagged, &$notrescued ];
	$method->invokeArgs( $parser, $args );
}
if ( $modified || $rescued !== 0 || $tagged !== 0 || $notrescued !== 0 ||
	$stats !== [ 'rescued' => 0, 'tagged' => 0, 'archived' => 0 ] ) {
	throw new RuntimeException( 'Discarded edits must not be counted or reported' );
}
