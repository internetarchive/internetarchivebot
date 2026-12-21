<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

class DB {
	public static $cleared = [];

	public static function getAvailabilityRequestIDs( $ids, $pending = false, $clear = false ) {
		if ( $clear ) self::$cleared = $ids;
		return [ 2 => [ 'request_status' => 1 ], 3 => [ 'request_status' => 0 ] ];
	}
}

$method = new ReflectionMethod( API::class, 'waitForAvailability' );
$method->setAccessible( true );
$rows = $method->invoke( null, [ 2, 3, 4 ], 0 );
if ( DB::$cleared !== [ 2 ] || empty( $rows[2]['request_status'] ) ||
	$method->invoke( null, [], 0 ) !== [] ) {
	throw new RuntimeException( 'Only completed availability results should be cleared' );
}
