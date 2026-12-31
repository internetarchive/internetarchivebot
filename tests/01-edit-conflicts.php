<?php
require_once __DIR__ . '/../app/src/Core/parse.php';
class ConflictConnection {
	public static $closed = 0;
	public $page = 'Title', $pageid = 12, $config = [];

	public function __construct( $title, $id, $config ) {
	}

	public function closeResources() {
		self::$closed++;
	}
}
class ConflictParser extends Parser {
	public static $calls, $conflicts;

	public function __construct( $connection ) {
		$this->commObject = $connection;
	}

	protected function analyzeAttempt( &$links, $web, &$error ) {
		if ( !$web || $error !== false ) throw new Exception( 'Lost request state' );
		$links = [ ++self::$calls ];
		if ( self::$calls > self::$conflicts ) return [ 'revid' => 42 ];
		$error = 'editconflict: stale';
		return null;
	}
}
define( 'APIICLASS', ConflictConnection::class );
define( 'PARSERCLASS', ConflictParser::class );
foreach ( [ 0, 1, 2, 10 ] as $count ) {
	ConflictParser::$calls = ConflictConnection::$closed = 0;
	ConflictParser::$conflicts = $count;
	$parser = new ConflictParser( new ConflictConnection( 'Title', 12, [] ) );
	$result = $parser->analyzePage( $links, true, $error );
	if ( ConflictParser::$calls !== min( 3, $count + 1 ) || ConflictConnection::$closed !== min( 2, $count ) ||
	     $result['revid'] !== ( $count > 2 ? false : 42 ) || $links !== ( $count > 2 ? [] : [ $count + 1 ] ) ||
	     $error !== ( $count > 2 ? 'editconflict: stale' : false ) ) throw new Exception( 'Wrong retry result' );
}
