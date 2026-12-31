<?php
final class QueueStatus {
	public static function condition( $db, $job, $worker ) {
		return "queue_id = " . (int)$job . " AND queue_status = 1 AND assigned_worker = '" .
		       $db->sanitize( $worker ) . "'";
	}

	public static function active( $db, $job, $worker ) {
		$result = $db->queryDB( "SELECT 1 FROM " . DB::quoteIdentifier( SECONDARYDB ) .
		                       ".externallinks_botqueue WHERE " . self::condition( $db, $job, $worker ), true );
		if ( !$result ) throw new RuntimeException( 'Unable to verify queue status' );
		$active = $result->num_rows() === 1;
		$result->free();
		return $active;
	}
}
