<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$method = new ReflectionMethod( API::class, 'validAvailabilityRow' );
$method->setAccessible( true );
$row = [ 'tag' => '4', 'archived_snapshots' => [] ];
$pending = [ 4 => 'request' ];
foreach ( [ 'bad', null, [ 'tag' => [] ], [ 'tag' => 5 ] + $row,
	[ 'archived_snapshots' => [ 'closest' => 'bad' ] ] + $row ] as $bad ) {
	if ( $method->invoke( null, $bad, $pending ) ) throw new RuntimeException( 'Invalid row accepted' );
}
if ( !$method->invoke( null, $row, $pending ) ) throw new RuntimeException( 'Empty result lost' );
$row['archived_snapshots']['closest'] = [ 'url' => 'https://example.org', 'timestamp' => '20240101000000' ];
if ( !$method->invoke( null, $row, $pending ) ) throw new RuntimeException( 'Snapshot lost' );
