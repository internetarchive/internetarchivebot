<?php

require_once __DIR__ . '/../app/src/Core/APII.php';

const PROFILINGENABLED = false;
const APIICLASS = WorkerTestClient::class;
const PARSERCLASS = WorkerTestParser::class;

class WorkerTestClient {
	public static $closed = 0;
	public $id;

	public function __construct( $title, $id, $config, $cached ) {
		$this->id = $id;
	}

	public function closeResources() {
		self::$closed++;
	}
}

class WorkerTestParser {
	private $client;

	public function __construct( $client ) {
		$this->client = $client;
	}

	public function analyzePage() {
		if ( $this->client->id === 1 ) throw new TypeError( 'Simulated failure' );
		return [ 'pagemodified' => false ];
	}
}

if ( API::analyzeWorkerPage( 'First', 1, [] ) !== false ||
	API::analyzeWorkerPage( 'Second', 2, [] ) !== [ 'pagemodified' => false ] || WorkerTestClient::$closed !== 2 ) {
	throw new RuntimeException( 'Failure isolation or cleanup failed' );
}
