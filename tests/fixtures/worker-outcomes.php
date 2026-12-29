<?php

// Shared, independent oracle for the CLI and GUI subprocess regressions.
function workerOutcomeCases() {
	for ( $case = 0; $case < 81; $case++ ) {
		$pattern = strtr( str_pad( base_convert( (string)$case, 10, 3 ), 4, '0', STR_PAD_LEFT ), '012', 'SFE' );
		$outcomes = [];
		$names = [ 'S' => 'success', 'F' => 'false', 'E' => 'exception' ];
		foreach ( str_split( $pattern ) as $index => $outcome ) {
			$outcomes[$index + 1] = $names[$outcome];
		}
		// A third consecutive exception stops the run. The last normal result
		// determines the durable prefix, independently of pagination.
		$stop = strpos( $pattern, 'EEE' );
		$attempted = $stop === false ? $pattern : substr( $pattern, 0, $stop + 3 );
		$resolved = strlen( rtrim( $attempted, 'E' ) );
		yield $pattern => [
			'outcomes' => $outcomes,
			'attempts' => range( 1, strlen( $attempted ) ),
			'resolved' => $resolved,
			'analyzed' => substr_count( substr( $attempted, 0, $resolved ), 'S' ),
			'remaining' => array_slice( [ 1, 2, 3, 4 ], $resolved )
		];
	}
}

// PHP 7.4 installations can load JSON as a shared extension. Keep other
// native extensions disabled so the fixtures' HTTP and DB doubles work.
function workerFixturePhp() {
	static $php = null;
	if ( $php !== null ) return $php;
	$php = escapeshellarg( PHP_BINARY ) . ' -n';
	$probe = 'exit( function_exists( "json_encode" ) ? 0 : 1 );';
	exec( $php . ' -r ' . escapeshellarg( $probe ), $output, $status );
	if ( $status === 1 ) {
		$php .= ' -d ' . escapeshellarg( 'extension_dir=' . ini_get( 'extension_dir' ) ) . ' -d extension=json';
	} elseif ( $status !== 0 ) {
		throw new RuntimeException( 'Unable to probe offline PHP (exit ' . $status . ')' );
	}
	return $php;
}
