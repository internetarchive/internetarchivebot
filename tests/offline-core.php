<?php
// Run with php tests/offline-core.php. No wiki, database or credentials required.
require_once __DIR__ . '/../app/src/Core/APII.php';
require_once __DIR__ . '/../app/src/Core/generator.php';
require_once __DIR__ . '/../app/src/Core/parse.php';

function expectCoreValue( $label, $expected, $actual ) {
	global $checks;
	$checks++;
	if ( $actual !== $expected ) {
		throw new RuntimeException( "$label: expected " . var_export( $expected, true ) .
			", got " . var_export( $actual, true ) );
	}
}

class OfflineCoreParser extends Parser {
	public function __construct() {
		$this->commObject = (object)[ 'config' => [
			'ref_bounds' => [], 'deadlink_tags' => [ 'dead link' ], 'archive_tags' => [ 'wayback' ],
			'ignore_tags' => [], 'paywall_tags' => [], 'aarchive_tags' => [], 'sarchive_tags' => [],
			'citation_tags' => [ 'cite web' ]
		] ];
	}

	public function filtered( $text, $trim ) {
		return $this->filterText( $text, $trim );
	}

	public function editAt( $text, $offset, $replacement ) {
		return $this->replaceSourceText( 'URL', $replacement, $offset, $text );
	}
}

$checks = 0;
$parser = new OfflineCoreParser();
expectCoreValue( 'empty input', [], $parser->getTemplateParameters( '' ) );
foreach ( [
	'[[Article|display]]', '{{lang|fr|été}}', '[https://example.org/?a=b label]',
	'before {{outer|k={{inner|a=b}}}} after', 'α [[A|B]] and [[C|D]]',
	'https://example.org/?a=b&c=d', '<nowiki>x|y=z</nowiki>', 'a<!-- |b=c -->d',
	'0', '', '東京', "a\nb"
] as $value ) {
	$input = "first|title=$value|second|year=2026";
	$params = $parser->getTemplateParameters( $input );
	expectCoreValue( 'cache ' . $value, $params, $parser->getTemplateParameters( $input ) );
	unset( $params['__FORMAT__'] );
	expectCoreValue( $input, [ 1 => 'first', 'title' => $value, 2 => 'second', 'year' => '2026' ], $params );
}
expectCoreValue( 'format majority', ' {key} = {value} ',
	$parser->getTemplateParameters( ' a = b | c = d |e=f' )['__FORMAT__'] );
expectCoreValue( 'last key wins', 'new', $parser->getTemplateParameters( 'k=old|k=new' )['k'] );
foreach ( [ 'source', 'syntaxhighlight', 'code', 'nowiki', 'pre', 'ourworldindatamirror' ] as $tag ) {
	$text = " A<$tag>hidden\ntext</$tag>B<!-- note --> ";
	expectCoreValue( $tag, ' AB ', $parser->filtered( $text, false ) );
	expectCoreValue( "$tag trimmed", 'AB', $parser->filtered( $text, true ) );
	expectCoreValue( "$tag unclosed", "A<$tag>B", $parser->filtered( "A<$tag>B", true ) );
}

// Offsets refer to the original byte string, even after out-of-order edits.
foreach ( [ [ 0, 1, 2 ], [ 2, 0, 1 ], [ 1, 2, 0 ] ] as $order ) {
	$parser = new OfflineCoreParser();
	$text = 'URL URL URL';
	foreach ( $order as $index ) {
		$text = $parser->editAt( $text, 4 * $index, [ 'longer', '', 'é' ][$index] );
	}
	expectCoreValue( 'edit order ' . implode( $order ), 'longer  é', $text );
}

$url = 'https://example.org/a';
$old = [ 'url' => $url, 'has_archive' => true, 'archive_url' => 'snapshot', 'tagged_dead' => true ];
$ignored = [ 'ignore' => true ] + $old;
$history = [
	[], [ 'link_type' => 'link', 'link' => $ignored ],
	[ 'link_type' => 'reference', 'reference' => [ 'metadata' => $ignored, 3 => $ignored, 9 => $old ] ]
];
expectCoreValue( 'nested candidate', $old, API::findRevisionLink( $history, $url ) );
expectCoreValue( 'direct candidate', $old, API::findRevisionLink( [
	[ 'link_type' => 'link', 'link' => $old ]
], $url ) );
foreach ( [ false, [], [ [] ], [ $history[1] ], [ [ 'link_type' => 'reference' ] ],
	[ [ 'link_type' => 'reference', 'reference' => [ 'metadata' => $old ] ] ] ] as $missing ) {
	expectCoreValue( 'no eligible candidate', null, API::findRevisionLink( $missing, $url ) );
}
foreach ( [ 'has_archive', 'tagged_dead' ] as $key ) {
	$proposal = [ 'url' => $url, 'newdata' => [ $key => true ] ];
	$removed = [ $key => false ] + $old;
	expectCoreValue( "$key restored", true, API::isReverted( $old, $proposal ) );
	expectCoreValue( "$key absent", false, API::isReverted( $removed, $proposal ) );
	expectCoreValue( "$key unchanged", false, API::isReverted( $history, $proposal, $old ) );
	expectCoreValue( "$key removed", true, API::isReverted( $history, $proposal, $removed ) );
	expectCoreValue( "$key unrelated", false, API::isReverted( $history, $proposal, [ 'url' => 'other' ] ) );
}
expectCoreValue( 'different capture', false, API::isReverted( $old,
	[ 'url' => $url, 'newdata' => [ 'has_archive' => true, 'archive_url' => 'different' ] ] ) );

class OfflineArchiveAPI extends API {
	public $submitted;
	public $response;

	public function __construct() {
		$this->db = (object)[ 'dbValues' => [] ];
	}

	protected function SavePageNow( $urls ) {
		$this->submitted = $urls;
		return $this->response;
	}
}

$api = new OfflineArchiveAPI();
$pending = [ 'archived' => 0 ];
$api->db->dbValues = [ 4 => [ 'archived' => 1 ], 6 => $pending + [ 'archivable' => 0 ],
	9 => $pending, 12 => $pending ];
$capture = [ 'archive_url' => 'https://web.archive.org/web/20260101/' . $url, 'archive_time' => 1767225600 ];
$api->response = [
	9 => [ 'success' => true ] + $capture,
	12 => [ 'success' => false, 'archivable' => 0, 'error' => [ 'status_ext' => 'excluded' ] ]
];
$eligible = [ 9 => $url, 12 => 'https://notarchive.org/file' ];
$result = $api->requestArchive( [
	1 => 'https://archive.org/', 2 => 'https://WEB.ARCHIVE.ORG./web/', 4 => $url . 'b', 6 => $url . 'c'
] + $eligible );
expectCoreValue( 'submission keys', $eligible, $api->submitted );
expectCoreValue( 'per-link outcome', [ 1 => null, 2 => null, 4 => null, 6 => null, 9 => true, 12 => false ],
	$result['result'] );
expectCoreValue( 'failure reason', [ 12 => 'excluded' ], $result['errors'] );
expectCoreValue( 'stored capture', [ 'archived' => 1, 'has_archive' => 1 ] + $capture, $api->db->dbValues[9] );
expectCoreValue( 'stored exclusion', $pending + [ 'archivable' => 0, 'archive_failure' => 'excluded' ],
	$api->db->dbValues[12] );
$api->response = [];
expectCoreValue( 'repeat skips both', [ 9 => null, 12 => null ], $api->requestArchive( $eligible )['result'] );
expectCoreValue( 'no resubmission', [], $api->submitted );
echo "$checks checks passed\n";
