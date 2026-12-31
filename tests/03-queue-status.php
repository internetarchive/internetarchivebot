<?php
require_once __DIR__ . '/../app/src/html/Includes/QueueStatus.php';
define( 'SECONDARYDB', 'test' );
class DB {
	public $rows = 0;
	public function sanitize( $v ) { return addslashes( $v ); }
	public static function quoteIdentifier( $v ) { return $v; }
	public function queryDB( $query, $primary ) {
		if ( !$primary || strpos( $query, "queue_id = 7 AND queue_status = 1 AND assigned_worker = 'worker'" ) === false )
			throw new Exception( 'Missing owner or status guard' );
		return $this->rows < 0 ? false : $this;
	}
	public function num_rows() { return $this->rows; }
	public function free() {}
}
$db = new DB();
foreach ( [ 1, 0, 1, 0 ] as $rows ) {
	$db->rows = $rows;
	if ( QueueStatus::active( $db, 7, 'worker' ) !== ( $rows === 1 ) ) throw new Exception( 'Stale status' );
}
$db->rows = -1;
try { QueueStatus::active( $db, 7, 'worker' ); }
catch ( RuntimeException $e ) { exit( 0 ); }
throw new Exception( 'Failed read accepted' );
