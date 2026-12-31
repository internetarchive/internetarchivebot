<?php

final class WorkerCheckpoint {
	private static function decode( $raw ) {
		if ( !is_string( $raw ) ) return false;
		$value = @unserialize( $raw, [ 'allowed_classes' => false ] );
		return is_array( $value ) ? $value : false;
	}

	public static function lastPage( $raw ) {
		$page = self::decode( $raw );
		return is_string( $page['title'] ?? null ) ? $page : false;
	}

	public static function batch( $raw ) {
		$batch = self::decode( $raw );
		if ( !is_array( $batch['return'] ?? null ) || !is_array( $batch['pages'] ?? null ) ) return false;
		foreach ( $batch['return'] as $token ) {
			if ( !is_scalar( $token ) ) return false;
		}
		foreach ( $batch['pages'] as $page ) {
			if ( !is_string( $page['title'] ?? null ) || !is_int( $page['pageid'] ?? null ) ) return false;
		}
		return $batch;
	}

	/**
	 * Decide whether to analyze the next page or to skip it, and return the record to save before starting on it.
	 *
	 * A page that was analyzed to the end is followed by another one, so a page that's started again and again keeps
	 * ending the worker.  After 5 starts it's skipped.  If 3 pages in a row had to be skipped, the pages are probably
	 * not to blame, so nothing more is skipped until a page works again.
	 *
	 * @param array|false $last The saved record of the page started last
	 * @param int|string $id The page that's about to be started
	 *
	 * @return array The record to save.  'skip' tells whether to skip the page.
	 */
	public static function startPage( $last, $id ) {
		$again = ( $last['id'] ?? null ) === $id;
		$starts = $again ? ( $last['starts'] ?? 1 ) + 1 : 1;
		$skipped = $again || !empty( $last['skip'] ) ? ( $last['skipped'] ?? 0 ) : 0;
		$skip = $starts > 5 && $skipped < 3;

		return [ 'id' => $id, 'starts' => $starts, 'skip' => $skip, 'skipped' => $skipped + (int)$skip ];
	}

	public static function stats( $raw, $gui = false ) {
		$stats = self::decode( $raw );
		if ( !$stats ) return false;
		if ( $gui && !array_key_exists( 'runstart', $stats ) ) $stats['runstart'] = time();
		$keys = $gui ?
			[ 'pagesanalyzed', 'linksanalyzed', 'linksrescued', 'linkstagged', 'linksarchived',
				'waybacksadded', 'othersadded' ] :
			[ 'pagesAnalyzed', 'linksAnalyzed', 'linksFixed', 'linksTagged', 'linksArchived',
				'waybacksAdded', 'othersAdded' ];
		foreach ( array_merge( $keys, [ 'runstart', 'pagesModified' ] ) as $key ) {
			if ( !is_int( $stats[$key] ?? null ) || $stats[$key] < 0 ) return false;
		}
		return $stats;
	}
}
