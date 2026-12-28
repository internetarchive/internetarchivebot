<?php

require_once __DIR__ . '/../app/src/Core/DB.php';

define( 'DISABLEEDITS', false );

class API {
	public static function isEnabled() {
		return true;
	}
}

class URLStorageTestDB extends DB {
	public function __construct( array $values ) {
		$this->dbValues = $this->odbValues = $values;
	}
}

$prefix = 'https://example.org/';
$boundary = $prefix . str_repeat( 'a', 767 - strlen( $prefix ) );
foreach ( [ $boundary, $prefix . str_repeat( 'é', 767 - strlen( $prefix ) ) ] as $url ) {
	$overlong = $url . 'b';
	if ( !DB::canStoreURL( $url ) || DB::canStoreURL( $overlong ) ) {
		throw new RuntimeException( 'The full URL length must fit the character limit' );
	}

	$db = new URLStorageTestDB( [
		1 => [ 'url' => $url, 'notified' => 0 ],
		2 => [ 'url' => $overlong, 'notified' => 0 ],
	] );
	if ( $db->setNotified( '2' ) !== false || $db->setNotified( '2:0' ) !== false ||
	     $db->dbValues[2]['notified'] !== 0 ) {
		throw new RuntimeException( 'A URL that is too long must not be marked notified' );
	}
	if ( $db->setNotified( '1:0' ) !== true || $db->dbValues[1]['notified'] !== 1 ||
	     $db->setNotified( '1' ) !== false ) {
		throw new RuntimeException( 'A URL that fits must be marked notified only once' );
	}

	// This fixture has no connection. An overlong row must be skipped before building any SQL.
	$db = new URLStorageTestDB( [
		1 => [ 'url' => $overlong, 'createglobal' => true, 'createlocal' => true ],
	] );
	$db->updateDBValues();
}
if ( DB::canStoreURL( '' ) || DB::canStoreURL( false ) ) {
	throw new RuntimeException( 'Empty or unavailable URL cannot be a storage key' );
}
