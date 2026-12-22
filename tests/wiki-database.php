<?php

require_once __DIR__ . '/../app/src/Core/APII.php';
require_once __DIR__ . '/../app/src/Core/DB.php';

const DB = 'bot_database';
const WIKIDB = 'separate_wiki';
const REVISIONTABLE = 'wiki_revision';
const TEXTTABLE = 'wiki_text';

class HistoryDatabaseTestAPI extends API {
	public static function sql() {
		return self::revisionHistoryQuery( 42 );
	}
}

$sql = HistoryDatabaseTestAPI::sql();
if ( strpos( $sql, DB ) !== false || strpos( $sql, 'FROM `wiki_revision` AS r' ) === false ||
	strpos( $sql, 'JOIN `wiki_text` AS t ON r.rev_text_id = t.old_id' ) === false ||
	strpos( $sql, 'r.rev_page = 42' ) === false ||
	strpos( $sql, 'ORDER BY r.rev_timestamp ASC, r.rev_id ASC' ) === false ) {
	throw new RuntimeException( "Unexpected wiki history query: $sql" );
}
