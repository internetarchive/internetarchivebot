<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

$read = new ReflectionMethod( API::class, 'readResponse' );
$read->setAccessible( true );
$error = new ReflectionProperty( API::class, 'lastResponseError' );
$error->setAccessible( true );
$sample = str_repeat( 'response data', 4096 );
$size = strlen( $sample );
$file = tempnam( sys_get_temp_dir(), 'iabot-response-' );
try {
	file_put_contents( $file, $sample );
	$handle = curl_init( 'file://' . $file );
	$exceeded = false;
	if ( $read->invokeArgs( null, [ $handle, $size - 1, &$exceeded ] ) !== false ||
	    !$exceeded || strpos( $error->getValue(), 'limit' ) === false
	) {
		throw new RuntimeException( 'Reject oversized transfers without returning partial data' );
	}
	if ( $read->invokeArgs( null, [ $handle, $size, &$exceeded ] ) !== $sample ||
	    $exceeded || $error->getValue() !== '' || curl_exec( $handle ) !== $sample
	) {
		throw new RuntimeException( 'Accept responses at the limit and restore ordinary cURL reads' );
	}

	unlink( $file );
	if ( $read->invokeArgs( null, [ $handle, $size, &$exceeded ] ) !== false ||
	    $exceeded || $error->getValue() === ''
	) {
		throw new RuntimeException( 'Preserve cURL errors that are unrelated to the limit' );
	}
} finally {
	if ( is_file( $file ) ) unlink( $file );
}

$revision = new ReflectionMethod( API::class, 'readLegacyRevisionText' );
$revision->setAccessible( true );
$row = [ 'old_flags' => 'utf-8,gzip', 'old_text' => gzdeflate( $sample ) ];
if ( $revision->invoke( null, $row, $size ) !== $sample ||
    $revision->invoke( null, $row, $size - 1 ) !== false ||
    $revision->invoke( null, [ 'old_flags' => 'gzip', 'old_text' => 'invalid' ], $size ) !== false ||
    $revision->invoke( null, [ 'old_flags' => 'external,gzip', 'old_text' => 'ref' ], $size ) !== false ||
    $revision->invoke( null, [ 'old_flags' => 'utf-8', 'old_text' => $sample ], $size ) !== $sample
) {
	throw new RuntimeException( 'Revision decoding must distinguish bounded, unreadable and plain text' );
}
