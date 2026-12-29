<?php

// Offline bootstrap for the deadlink.php checkpoint tests.
define( 'BOTLOCALE', serialize( 'C' ) );
define( 'BOTLANGUAGE', 'en' );
define( 'DEBUG', false );
define( 'LIMITEDRUN', false );

class Memory {
	public static function clean() {
    }
}

class DB {
	public static $row;

	public static function checkDB() {
    }

	public static function checkpointCheckRun() {
 return true;
    }

	public static function getCheckpoint() {
 return self::$row;
    }
}

class CheckpointsLoaded extends RuntimeException {
}

class API {
	public static function botLogon() {
 return true;
    }

	public static function fetchConfiguration( &$junk, $refresh, $local ) {
		throw new CheckpointsLoaded();
	}
}
