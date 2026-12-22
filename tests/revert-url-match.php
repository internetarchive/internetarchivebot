<?php

require_once __DIR__ . '/../app/src/Core/APII.php';
require_once __DIR__ . '/../app/src/Core/parse.php';
require_once __DIR__ . '/../app/src/Core/FalsePositives.php';
require_once __DIR__ . '/../app/src/Core/Memory.php';

class RevertTestMemory extends Memory {
	public function __construct( $links ) {
		$this->fileContents = $links;
	}

	public function __destruct() {
	}
}

$parser = ( new ReflectionClass( Parser::class ) )->newInstanceWithoutConstructor();
$current = [ 'url' => 'https://example.org/a', 'newdata' => [ 'tagged_dead' => true ] ];
$history = new class {
	public $links;

	public function get( $unpack ) {
		return $this->links;
	}
};
foreach ( [ $parser, new FalsePositives( null, null ) ] as $checker ) {
	foreach ( [ 'reference', 'link' ] as $type ) {
		$new = [ 'link_type' => $type, $type => $type === 'reference' ? [ $current ] : $current ];
		$old = [ 'url' => 'https://example.org/b', 'tagged_dead' => true ];
		$history->links = [ [ 'link_type' => 'reference', 'reference' => [ $old ] ] ];
		if ( $checker->isEditReversed( $new, [ 12 => $history ] ) !== false ) {
			throw new RuntimeException( 'Unrelated dead link counted as a revert' );
		}
		$history->links[0]['reference'][0]['url'] = $current['url'];
		if ( $checker->isEditReversed( $new, [ 12 => $history ] ) !== 12 ) {
			throw new RuntimeException( 'Matching revert missed' );
		}
	}
}

$api = ( new ReflectionClass( API::class ) )->newInstanceWithoutConstructor();
$api->history = [ [ 'revid' => 13, 'user' => 'Example', 'userid' => 42 ] ];
$old = [ 'url' => $current['url'], 'tagged_dead' => true ];
$unrelated = [ 'url' => 'https://example.org/b', 'tagged_dead' => false ];
$base = new RevertTestMemory( [ [ 'link_type' => 'reference', 'reference' => [ $old ] ] ] );
$next = new RevertTestMemory( [ [ 'link_type' => 'reference', 'reference' => [ $unrelated ] ] ] );
$new = [ 'link_type' => 'reference', 'reference' => [ $current ] ];
if ( $api->getRevertingUser( $new, [ 12 => $base, 13 => $next ], 12 ) !== false ) {
	throw new RuntimeException( 'An unrelated revision cannot identify a reverting user' );
}
$reverted = [ 'url' => $current['url'], 'tagged_dead' => false ];
$next = new RevertTestMemory( [ [ 'link_type' => 'link', 'link' => $reverted ] ] );
if ( $api->getRevertingUser( $new, [ 12 => $base, 13 => $next ], 12 ) !==
	[ 'name' => 'Example', 'userid' => 42 ] ) {
	throw new RuntimeException( 'A real revert must still identify the correct user' );
}
if ( API::isReverted( $unrelated, $current ) !== false ||
	API::isReverted( [ [ 'link_type' => 'link', 'link' => $unrelated ] ], $current, $reverted ) !== false ) {
	throw new RuntimeException( 'Missing URL in original revision cannot confirm a revert' );
}

$ignored = [ 'url' => $current['url'], 'tagged_dead' => true, 'ignore' => true ];
if ( API::findRevisionLink( [ [ 'link_type' => 'reference', 'reference' => [ $ignored, $unrelated ] ] ],
	$current['url'] ) !== null ) {
	throw new RuntimeException( 'An ignored reference cannot identify a revert' );
}
if ( API::findRevisionLink( [ 'metadata', [ 'link_type' => 'link', 'link' => $old ] ],
	$current['url'] ) !== $old ) {
	throw new RuntimeException( 'Standalone links must be found after metadata' );
}
