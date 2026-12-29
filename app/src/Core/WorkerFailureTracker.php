<?php

/**
 * Defer page exceptions until another page returns normally. A streak of
 * exceptions may indicate a shared API or database outage.
 */
class WorkerFailureTracker {

	public const FAILURE_LIMIT = 3;

	private $pending = [];

	/** Count matching failures of the same page across worker restarts. */
	public static function repeatedFailure( &$state, $id, $failure ) {
		if ( $failure === null ) {
			$state = null;
			return false;
		}
		$count = 1;
		if ( is_array( $state ) && ( $state['id'] ?? null ) === $id &&
		     ( $state['error'] ?? null ) === $failure && in_array( $state['count'] ?? null, [ 1, 2 ], true ) ) {
			$count += $state['count'];
		}
		$state = [ 'id' => $id, 'error' => $failure, 'count' => $count ];
		if ( $count < self::FAILURE_LIMIT ) return false;
		error_log( "Skipping page $id after $count identical trailing parser errors: $failure" );
		return true;
	}

	public function recordFailure( array $page ) {
		$this->pending[] = $page;
		return count( $this->pending ) >= self::FAILURE_LIMIT;
	}

	public function pending() {
		return $this->pending;
	}

	/** Call only on a normal analysis result (including false). */
	public function resolve() {
		$pending = $this->pending;
		$this->pending = [];
		return $pending;
	}

	/** Keep the unresolved tail of the previous batch in the durable page list. */
	public function checkpointBatch( array $pages, array $continuation ) {
		$pages = array_merge( $this->pending, $pages );
		return [
			'c' => serialize( [ 'pages' => $pages, 'return' => $continuation ] ),
			'checkpoint' => self::pageCheckpoint( $pages[0] ?? null )
		];
	}

	/** Advance the saved cursor and statistics only after a normal result. */
	public static function checkpointAfter( array $pages, $index, array $continuation, array $stats ) {
		$checkpoint = [
			'checkpoint' => self::pageCheckpoint( $pages[$index + 1] ?? null ),
			'stats' => serialize( $stats )
		];
		if ( !isset( $pages[$index + 1] ) ) {
			$checkpoint['c'] = serialize( [ 'pages' => [], 'return' => $continuation ] );
		}
		return $checkpoint;
	}

	public static function resumePages( array $pages, $lastPage ) {
		$pages = array_values( $pages );
		if ( is_array( $lastPage ) ) {
			foreach ( $pages as $index => $page ) {
				if ( isset( $lastPage['id'] ) ? $lastPage['id'] == $page['pageid'] :
					isset( $lastPage['title'] ) && $lastPage['title'] === $page['title'] ) {
					return array_slice( $pages, $index );
				}
			}
		}
		// If the stored cursor cannot be found, replay the saved batch rather than skip work.
		return $pages;
	}

	private static function pageCheckpoint( $page ) {
		return $page === null ? '' : serialize( [ 'title' => $page['title'], 'id' => $page['pageid'] ] );
	}
}
