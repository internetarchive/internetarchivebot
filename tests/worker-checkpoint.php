<?php

require_once __DIR__ . '/../app/src/Core/WorkerCheckpoint.php';

foreach ( [ 'bad', serialize( 1 ), serialize( 'text' ), serialize( [] ) ] as $bad ) {
	if ( WorkerCheckpoint::stats( $bad, true ) !== false || WorkerCheckpoint::batch( $bad ) !== false ) {
		throw new RuntimeException( 'Invalid state accepted' );
	}
}
$stats = array_fill_keys( [ 'pagesanalyzed', 'linksanalyzed', 'linksrescued', 'linkstagged', 'linksarchived',
	'waybacksadded', 'othersadded', 'pagesModified' ], 0 );
if ( !isset( WorkerCheckpoint::stats( serialize( $stats ), true )['runstart'] ) ) {
	throw new RuntimeException( 'Valid new job rejected' );
}
$stats['pagesModified'] = [];
if ( WorkerCheckpoint::stats( serialize( $stats ), true ) !== false ) throw new RuntimeException( 'Invalid counter' );
$batch = [ 'return' => [], 'pages' => [ [ 'title' => 'Page', 'pageid' => 1 ] ] ];
if ( WorkerCheckpoint::batch( serialize( $batch ) ) !== $batch ) throw new RuntimeException( 'Valid batch lost' );
$batch['return'] = 'invalid';
if ( WorkerCheckpoint::batch( serialize( $batch ) ) !== false ) throw new RuntimeException( 'Bad resume accepted' );
