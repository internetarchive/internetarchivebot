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

$stats = array_fill_keys( [ 'pagesAnalyzed', 'linksAnalyzed', 'linksFixed', 'linksTagged', 'pagesModified',
	'linksArchived', 'waybacksAdded', 'othersAdded' ], 0 );
$stats['runstart'] = 123;
$stats['pagesAnalyzed'] = 7;
if ( WorkerCheckpoint::stats( serialize( $stats ) ) !== $stats ) throw new RuntimeException( 'Valid run lost' );
unset( $stats['runstart'] );
if ( WorkerCheckpoint::stats( serialize( $stats ) ) !== false ) throw new RuntimeException( 'Missing run start accepted' );
