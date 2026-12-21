<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

class CaptureTestAPI extends API {
	public function __construct() {
		$this->db = (object)[ 'dbValues' => [ [ 'archived' => 0 ] ] ];
	}

	protected function SavePageNow( $urls ) {
		return $this->pollCaptureJobs( [ 0 => 'pending' ], [], 0 );
	}
}

$api = new CaptureTestAPI();
$result = $api->requestArchive( [ 'https://example.org/' ] );
if ( $result['result'] !== [ null ] || empty( $result['errors'][0] ) ||
	$api->db->dbValues[0] !== [ 'archived' => 0 ] ) {
	throw new RuntimeException( 'An expired capture must leave archive availability unknown' );
}

class CompletedCaptureTestAPI extends CaptureTestAPI {
	protected function SavePageNow( $urls ) {
		return $this->pollCaptureJobs( [ 0 => 'ready' ], [], hrtime( true ) + 10000000000 );
	}

	protected function captureStatus( $job, $remaining ) {
		return [ 'status' => 'success', 'timestamp' => '20200101000000', 'original_url' => 'https://example.org/' ];
	}
}

$api = new CompletedCaptureTestAPI();
$result = $api->requestArchive( [ 'https://example.org/' ] );
if ( $result['result'] !== [ true ] || $api->db->dbValues[0]['archived'] !== 1 ) {
	throw new RuntimeException( 'Completed capture was lost' );
}
