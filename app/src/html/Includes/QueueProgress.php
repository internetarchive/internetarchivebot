<?php
final class QueueProgress {
	public static function record( $db, $worker, $job, $page, $progress, $stats, $revision = 0 ) {
		$schema = DB::quoteIdentifier( SECONDARYDB );
		$job = (int)$job;
		$id = (int)$page['entry_id'];
		$status = $page['status'];
		if ( !in_array( $status, [ 'complete', 'skipped' ], true ) ) throw new InvalidArgumentException();
		// A single InnoDB statement commits both rows or neither.
		$sql = "UPDATE $schema.externallinks_botqueue q JOIN $schema.externallinks_botqueuepages p " .
		       "ON p.queue_id = q.queue_id SET p.status = '$status', p.rev_id = " . (int)$revision .
		       ", p.status_timestamp = CURRENT_TIMESTAMP, q.status_timestamp = CURRENT_TIMESTAMP, " .
		       "q.worker_finished = " . (int)$progress . ", q.run_stats = '" . $db->sanitize( serialize( $stats ) ) .
		       "' WHERE q.queue_id = $job AND q.assigned_worker = '" . $db->sanitize( $worker ) .
		       "' AND p.entry_id = $id AND p.status = 'wait'";
		if ( !$db->queryDB( $sql ) || $db->getAffectedRows() < 1 ) {
			throw new RuntimeException( 'Could not record progress. Reload the job before continuing.' );
		}
	}

	public static function hasWaiting( $db, $job ) {
		$sql = "SELECT 1 FROM " . DB::quoteIdentifier( SECONDARYDB ) .
		       ".externallinks_botqueuepages WHERE queue_id = " . (int)$job . " AND status = 'wait' LIMIT 1";
		$result = $db->queryDB( $sql, true );
		if ( !$result ) throw new RuntimeException( 'Unable to verify page completion' );
		$waiting = $result->num_rows() > 0;
		$result->free();
		return $waiting;
	}
}
