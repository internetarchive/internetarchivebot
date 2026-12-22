<?php

/**
 * Defer page exceptions until another page returns normally. A streak of
 * exceptions may indicate a shared API or database outage.
 */
class WorkerFailureTracker {

	const FAILURE_LIMIT = 3;

	private $pending = [];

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
