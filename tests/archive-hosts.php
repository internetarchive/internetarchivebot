<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

const THROTTLECDXREQUESTS = false;

// The simulated availability response never reaches URL sanitization.
class ArchiveHostCheckerStub {
}
class_alias( ArchiveHostCheckerStub::class, 'Wikimedia\DeadlinkChecker\CheckIfDead' );

class ArchiveHostTestAPI extends API {
	public $submitted;
	public $lookup;

	public function __construct() {
		$this->db = (object)[ 'dbValues' => [] ];
	}

	protected function SavePageNow( $urls ) {
		$this->submitted = $urls;
		return [];
	}

	protected function lookupArchiveSnapshots( $urls, $cdxMaster, $centralised ) {
		$this->lookup = $urls;
		return [ 'results' => [] ];
	}
}

$api = new ArchiveHostTestAPI();
$urls = [
	'https://archive.org/',
	'https://WEB.ARCHIVE.ORG./web/',
	'https://myarchive.org/',
	'https://archive.org.example.com/'
];
foreach ( $urls as $id => $url ) {
	$api->db->dbValues[$id] = [ 'archived' => 0 ];
}
$api->requestArchive( $urls );
if ( $api->submitted !== [ 2 => $urls[2], 3 => $urls[3] ] ) {
	throw new RuntimeException( 'Only archive.org and its subdomains should be excluded' );
}

$api = new ArchiveHostTestAPI();
$data = [];
foreach ( $urls as $id => $url ) {
	$data[$id] = [ $url, null ];
}
$result = $api->retrieveArchive( $data );
if ( array_keys( $api->lookup ) !== [ 2, 3 ] ||
	$result['result'] !== [ 0 => false, 1 => false, 2 => null, 3 => null ] ||
	isset( $api->db->dbValues[2] ) || isset( $api->db->dbValues[3] ) ) {
	throw new RuntimeException( 'Unexpected exclusions or cache changes during archive retrieval' );
}
$api = new ArchiveHostTestAPI();
$api->retrieveArchive( [ 0 => $data[0], 1 => $data[1] ] );
if ( $api->lookup !== null ) {
	throw new RuntimeException( 'An empty lookup should be skipped' );
}
