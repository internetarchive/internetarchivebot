<?php

require_once __DIR__ . '/../app/src/Core/parse.php';
require_once __DIR__ . '/../app/src/Core/generator.php';

class API {
	public static function isArchive( $url, &$result ) {
		return false;
	}
}

function large_preg_match( $regex, $text, &$matches ) {
	return preg_match( $regex, $text, $matches );
}

class UnicodeURLParser extends Parser {
	public function __construct() {
		$this->commObject = (object)[ 'config' => [ 'inlang_tags' => [] ] ];
	}

	public function readURL( $url ) {
		$details = [ 'link_string' => $url, 'title' => '' ];
		$match = [ $url ];
		$this->analyzeBareURL( $details, $match );
		return $details['url'];
	}
}

$parser = new UnicodeURLParser();
foreach ( [ 'https://example.org/カフェ', 'https://example.org/%E3%82%AB%E3%83%95%E3%82%A7' ] as $url ) {
	if ( $parser->readURL( $url ) !== $url ) throw new RuntimeException( 'Unicode URL was truncated' );
}
