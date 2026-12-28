<?php

require_once __DIR__ . '/../app/src/Core/parse.php';

const USEADDITIONALSERVERS = true;
class UnavailableCheckDB {
	public $dbValues = [ [ 'url' => 'https://example.org/', 'url_id' => 1, 'live_state' => 2,
		'paywall_status' => 0, 'last_deadCheck' => 0 ] ];

	public function getPendingFalsePositiveIDs( $ids ) {
		return [];
	}
}

class UnavailableCheckParser extends Parser {
	public function __construct() {
		$this->commObject = (object)[ 'config' => [ 'verify_dead' => 1, 'tag_override' => 0 ], 'db' => new UnavailableCheckDB() ];
		$this->deadCheck = new class {
			public function parseURL( $url ) {
				return parse_url( $url );
			}

			public function areLinksDead( $urls ) {
				return null;
			}

			public function getErrors() {
				return [];
			}

			public function getRequestDetails() {
				return [];
			}
		};
	}
}

$parser = new UnavailableCheckParser();
$before = $parser->commObject->db->dbValues;
$result = $parser->updateLinkInfo( [ [ 'url' => 'https://example.org/', 'tagged_dead' => false ] ] );
if ( $result[0]['is_dead'] !== null || $parser->commObject->db->dbValues !== $before ) {
	throw new RuntimeException( 'An unavailable check must preserve the previous link state' );
}
