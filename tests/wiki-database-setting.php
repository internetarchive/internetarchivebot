<?php

// The name of a wiki database is saved for nearly every wiki, but only the web interface and its worker use it.
$source = file_get_contents( __DIR__ . '/../app/src/Core/init.php' );
if ( !preg_match( '/^\tif \( !isset\( \$useWikiDB \) \).*?(?=^\t\$farmgroup)/ms', $source, $match ) ||
     !preg_match( '/^\$isInterface = .*$/m', $source, $match2 ) ) {
	throw new RuntimeException( 'The setting is not read where it was' );
}
$read = function ( $callingFile, $setting ) use ( $match, $match2 ) {
	$accessibleWikis = [ 'testwiki' => [ 'usewikidb' => $setting ] ];
	eval( $match2[0] . $match[0] );

	return $useWikiDB;
};
define( 'WIKIPEDIA', 'testwiki' );

$check = function ( $files, $named ) use ( $read ) {
	foreach ( $files as $file ) {
		foreach ( [ [ 'replica', $named ? 'replica' : false ], [ '0', false ], [ 0, false ], [ false, false ], [ '2', '2' ] ] as [ $setting, $expected ] ) {
			$actual = $read( $file, $setting );
			if ( $actual !== $expected ) {
				throw new RuntimeException( "$file got " . var_export( $actual, true ) . ' for ' . var_export( $setting, true ) );
			}
		}
	}
};
$check( [ 'deadlink.php', 'statGen.php', 'availability.php' ], false );
$check( [ 'guiworker.php' ], true );
define( 'USEWEBINTERFACE', 1 );
$check( [ 'index.php', 'api.php' ], true );
