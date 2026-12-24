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
