<?php

require_once __DIR__ . '/../app/src/Core/parse.php';

class BracketProgressParser extends Parser {
	public function __construct() {
	}

	public function brackets( $text, &$inside ) {
		$pos = 0;
		return $this->parseGetBrackets( $text, [ [ '[', ']' ] ], [], [], $pos, $inside );
	}
}

$parser = new BracketProgressParser();
$inside = [];
if ( $parser->brackets( '[label]', $inside ) !== [ '[' => 0, ']' => 6 ] ) {
	throw new RuntimeException( 'Ordinary brackets were not found' );
}
$inside = [ 0 => '[' ];
if ( $parser->brackets( 'label', $inside ) !== [] || $inside !== [ 0 => '[' ] ) {
	throw new RuntimeException( 'Exhaustion should preserve previously collected offsets' );
}
$inside = [];
if ( $parser->brackets( '[unfinished', $inside ) !== [] ) {
	throw new RuntimeException( 'A missing close bracket must stay unmatched' );
}
