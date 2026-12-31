<?php
require_once __DIR__ . '/../app/src/html/Includes/QueueProgress.php';
define( 'SECONDARYDB', 'test' );
class DB {
	public $ok = true, $rows = 2, $queries = [];
	public static function quoteIdentifier( $v ) { return $v; }
	public function sanitize( $v ) { return addslashes( $v ); }
	public function queryDB( $sql, $primary = false ) {
		$this->queries[] = $sql;
		return $this->ok ? $this : false;
	}
	public function getAffectedRows() { return $this->rows; }
	public function num_rows() { return $this->rows; }
	public function free() {}
}
foreach ( [ 'complete', 'skipped' ] as $status ) {
	$db = new DB();
	$page = [ 'entry_id' => 8, 'status' => $status ];
	QueueProgress::record( $db, 'worker', 7, $page, 2, [], 123 );
	if ( count( $db->queries ) !== 1 ) throw new Exception( 'Split write' );
	foreach ( [ 'JOIN', 'p.entry_id = 8', "p.status = 'wait'", 'q.queue_id = 7', "p.status = '$status'", 'q.worker_finished = 2' ] as $part ) {
		if ( strpos( $db->queries[0], $part ) === false ) throw new Exception( $part );
	}
	if ( !QueueProgress::hasWaiting( $db, 7 ) ) throw new Exception( 'Premature completion' );
	$db->rows = 0;
	if ( QueueProgress::hasWaiting( $db, 7 ) ) throw new Exception( 'Empty queue' );
	foreach ( [ true, false ] as $ok ) {
		$db->ok = $ok;
		try { QueueProgress::record( $db, 'worker', 7, $page, 2, [] ); }
		catch ( RuntimeException $e ) { continue; }
		throw new Exception( 'Missed stale or failed write' );
	}
}
