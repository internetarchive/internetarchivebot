<?php
/*
	Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive

	This file is part of IABot's Framework.

	IABot is free software: you can redistribute it and/or modify
	it under the terms of the GNU Affero General Public License as published by
	the Free Software Foundation, either version 3 of the License, or
	(at your option) any later version.

	InternetArchiveBot is distributed in the hope that it will be useful,
	but WITHOUT ANY WARRANTY; without even the implied warranty of
	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	GNU Affero General Public License for more details.

	You should have received a copy of the GNU Affero General Public License
	along with InternetArchiveBot.  If not, see <https://www.gnu.org/licenses/agpl-3.0.html>.
*/

class DB2 {

	protected $db = false;

	protected $offloaded;

	protected $offloadedDBs = [];

	protected $offloadedTables;

	protected $offloadDBConnectError = false;

	public function __construct() {
		if ( !$this->connect() ) {
			if ( !headers_sent() ) header( "HTTP/2 500 Internal Server Error", true, 500 );
			echo "Failed to connect to the database.\nIt is vital for the operation of this interface. Exiting...";
			exit( 10000 );
		}
		$this->createUserLogTable();
		$this->createUserTable();
		$this->createUserFlagsTable();
		$this->createBotQueueTable();
		$this->createBotQueuePagesTable();
		$this->createFPReportTable();
		$this->createUserPreferencesTable();
		if ( defined( 'IABOTOFFLOADEDTABLES' ) ) {
			$this->offloaded = unserialize( IABOTOFFLOADEDTABLES );
			foreach ( $this->offloaded as $connectionData ) {
				$this->offloadedTables = [];
				foreach ( $connectionData['offload'] as $table => $junk ) {
					$this->offloadedTables[$table] = [];
				}
			}
		}
	}

	// Keep database logins out of var_dump() and print_r() output.
	public function __debugInfo() {
		$info = get_object_vars( $this );
		if ( is_array( $info['offloaded'] ) ) {
			foreach ( $info['offloaded'] as $id => $connectionData ) {
				if ( isset( $connectionData['user'] ) ) $info['offloaded'][$id]['user'] = '[hidden]';
				if ( isset( $connectionData['pass'] ) ) $info['offloaded'][$id]['pass'] = '[hidden]';
			}
		}

		return $info;
	}

	protected function createUserLogTable() {
		if ( !mysqli_query( $this->db, "CREATE TABLE IF NOT EXISTS " . DB::quoteIdentifier( SECONDARYDB ) . ".`externallinks_userlog` (
								  `log_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
								  `wiki` VARCHAR(45) NOT NULL,
								  `locale` VARCHAR(45) NOT NULL,
								  `log_type` VARCHAR(45) NOT NULL,
								  `log_action` VARCHAR(45) NOT NULL,
								  `log_object` BIGINT(12) NOT NULL,
								  `log_object_text` BLOB,
								  `log_from` BLOB DEFAULT NULL,
								  `log_to` BLOB DEFAULT NULL,
								  `log_user` INT UNSIGNED NOT NULL,
								  `log_timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
								  `log_reason` VARCHAR(255) NOT NULL DEFAULT '',
								  PRIMARY KEY (`log_id`),
								  INDEX `WIKI` (`wiki` ASC),
								  INDEX `LOCALE` (`locale` ASC),
								  INDEX `LOGTYPE` (`log_type` ASC),
								  INDEX `LOGACTION` (`log_action` ASC),
								  INDEX `LOGOBJECT` (`log_object` ASC),
								  CONSTRAINT LOGUSER_userlog FOREIGN KEY (log_user) REFERENCES externallinks_user (user_link_id) ON UPDATE CASCADE ON DELETE RESTRICT,
								  INDEX `LOGTIMESTAMP` (`log_timestamp` ASC),
								  INDEX `LOGSPECIFIC` (`log_type` ASC, `log_action` ASC, `log_object` ASC, `log_user` ASC ))
								AUTO_INCREMENT = 0;
							  "
		)
		) {
			echo "Failed to create a user log table to use.\nThis table is vital for the operation of this interface. Exiting...";
			exit( 10000 );
		}
	}

	protected function createUserTable() {
		if ( !mysqli_query( $this->db, "CREATE TABLE IF NOT EXISTS " . DB::quoteIdentifier( SECONDARYDB ) . ".`externallinks_user` (
								  `user_id` INT UNSIGNED NOT NULL,
								  `wiki` VARCHAR(45) NOT NULL,
								  `user_name` VARBINARY(255) NOT NULL,
								  `last_login` TIMESTAMP NULL,
								  `last_action` TIMESTAMP NULL,
								  `blocked` INT NOT NULL DEFAULT 0,
								  `language` VARCHAR(45) NOT NULL,
								  `data_cache` BLOB NOT NULL,
								  `user_link_id` INT UNSIGNED NOT NULL,
								  PRIMARY KEY (`wiki`, `user_id`),
								  INDEX `USERNAME` (`user_name` ASC),
								  INDEX `LASTLOGIN` (`last_login` ASC),
								  INDEX `LASTACTION` (`last_action` ASC),
								  INDEX `BLOCKED` (`blocked` ASC),
								  INDEX `LINKID` (`user_link_id` ASC),
								  CONSTRAINT LINKID_user FOREIGN KEY (user_link_id) REFERENCES externallinks_userpreferences (user_link_id) ON UPDATE CASCADE ON DELETE CASCADE);
							  "
		)
		) {
			echo "Failed to create a user table to use.\nThis table is vital for the operation of this interface. Exiting...";
			exit( 10000 );
		}
	}

	protected function createUserFlagsTable() {
		if ( !mysqli_query( $this->db, "CREATE TABLE IF NOT EXISTS " . DB::quoteIdentifier( SECONDARYDB ) . ".`externallinks_userflags` (
								  `user_id` INT UNSIGNED NOT NULL,
								  `wiki` VARCHAR(45) NOT NULL,
								  `user_flag` VARCHAR(255) NOT NULL,
								  CONSTRAINT USERID_userflags FOREIGN KEY (user_id) REFERENCES externallinks_user (user_link_id) ON UPDATE CASCADE ON DELETE CASCADE,
								  INDEX `FLAGS` (`user_flag` ASC))
							  "
		)
		) {
			echo "Failed to create a user flags table to use.\nThis table is vital for the operation of this interface. Exiting...";
			exit( 10000 );
		}
	}

	protected function createBotQueueTable() {
		if ( !mysqli_query( $this->db, "CREATE TABLE IF NOT EXISTS " . DB::quoteIdentifier( SECONDARYDB ) . ".`externallinks_botqueue` (
								  `queue_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
								  `wiki` VARCHAR(45) NOT NULL,
								  `queue_user` INT UNSIGNED NOT NULL,
								  `queue_timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ,
								  `status_timestamp` TIMESTAMP NULL,
								  `queue_status` INT NOT NULL DEFAULT 0,
								  `run_stats` BLOB NOT NULL,
								  `assigned_worker` VARCHAR(100),
								  `worker_finished` INT NOT NULL DEFAULT 0,
								  `worker_target` INT NOT NULL,
								  PRIMARY KEY (`queue_id`),
								  INDEX `WIKI` (`wiki` ASC),
								  CONSTRAINT QUEUEUSER_botqueue FOREIGN KEY (queue_user) REFERENCES externallinks_user (user_link_id) ON UPDATE CASCADE ON DELETE RESTRICT,
								  INDEX `QUEUED` (`queue_timestamp` ASC),
								  INDEX `STATUSCHANGE` (`status_timestamp` ASC),
								  INDEX `STATUS` (`queue_status` ASC),
								  INDEX `RUNSIZE` (`worker_target` ASC),
								  INDEX `WORKER` (`assigned_worker` ASC))
							  "
		)
		) {
			echo "Failed to create a bot queue table to use.\nThis table is vital for the operation of this interface. Exiting...";
			exit( 10000 );
		}
	}

	protected function createBotQueuePagesTable() {
		if ( !mysqli_query( $this->db, "CREATE TABLE IF NOT EXISTS " . DB::quoteIdentifier( SECONDARYDB ) . ".`externallinks_botqueuepages` (
								  `entry_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
								  `queue_id` INT UNSIGNED NOT NULL,
								  `page_title` NVARCHAR(255) NOT NULL,
								  `status` varchar(15) NOT NULL DEFAULT 'wait',
								  `rev_id` INT NOT NULL DEFAULT 0,
								  `status_timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
								  PRIMARY KEY (`entry_id`),
								  CONSTRAINT QUEUEID FOREIGN KEY (queue_id) REFERENCES externallinks_botqueue (queue_id) ON UPDATE CASCADE ON DELETE CASCADE,
								  INDEX `TITLE` (`page_title` ASC),
								  INDEX `STATUSCHANGE` (`status_timestamp` ASC),
								  INDEX `STATUS` (`status` ASC))
							  "
		)
		) {
			echo "Failed to create a bot queue pages table to use.\nThis table is vital for the operation of this interface. Exiting...";
			exit( 10000 );
		}
	}

	protected function createFPReportTable() {
		if ( !mysqli_query( $this->db, "CREATE TABLE IF NOT EXISTS " . DB::quoteIdentifier( SECONDARYDB ) . ".`externallinks_fpreports` (
								  `report_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
								  `wiki` VARCHAR(45) NOT NULL,
								  `report_user_id` INT UNSIGNED NOT NULL,
								  `report_url_id` INT UNSIGNED NOT NULL,
								  `report_error` BLOB NOT NULL DEFAULT '',
								  `report_timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ,
								  `status_timestamp` TIMESTAMP NULL,
								  `report_status` INT NOT NULL DEFAULT 0,
								  `report_version` VARCHAR(15) NOT NULL,
								  PRIMARY KEY (`report_id`),
								  INDEX `WIKI` (`wiki` ASC),
								  CONSTRAINT REPORTUSERID FOREIGN KEY (report_user_id) REFERENCES externallinks_user (user_link_id) ON UPDATE CASCADE ON DELETE CASCADE,
								  INDEX `REPORTED` (`report_timestamp` ASC),
								  INDEX `STATUSCHANGE` (`status_timestamp` ASC),
								  INDEX `STATUS` (`report_status` ASC),
								  INDEX `VERSION` (`report_version` ASC))
							  "
		)
		) {
			echo "Failed to create a fp report table to use.\nThis table is vital for the operation of this interface. Exiting...";
			exit( 10000 );
		}
	}

	protected function createUserPreferencesTable() {
		if ( !mysqli_query( $this->db, "CREATE TABLE IF NOT EXISTS " . DB::quoteIdentifier( SECONDARYDB ) . ".`externallinks_userpreferences` (
								  `user_link_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
								  `user_email` BLOB NULL,
								  `user_email_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
								  `user_email_confirm_hash` VARCHAR(32) NULL,
								  `user_email_fpreport` TINYINT(1) NOT NULL DEFAULT 0,
								  `user_email_runpage_status_global` TINYINT(1) NOT NULL DEFAULT 0,
								  `user_email_blockstatus` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_email_permissions` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_email_fpreportstatusfixed` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_email_fpreportstatusdeclined` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_email_fpreportstatusopened` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_email_bqstatuscomplete` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_email_bqstatuskilled` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_email_bqstatussuspended` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_email_bqstatusresume` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_new_tab_one_tab` TINYINT(1) NOT NULL DEFAULT 1,
								  `user_allow_analytics` TINYINT(1) NOT NULL DEFAULT 0,
								  `user_default_wiki` VARCHAR(45) NULL,
								  `user_default_language` VARCHAR(45) NULL,
								  `user_default_theme` VARCHAR(45) NULL,
								  PRIMARY KEY (`user_link_id`),
								  INDEX `HASEMAIL` (`user_email_confirmed` ASC),
								  INDEX `RUNPAGENOTIFICATIONS` (`user_email_runpage_status_global` ASC));
							  "
		)
		) {
			echo "Failed to create a user table to use.\nThis table is vital for the operation of this interface. Exiting...";
			exit( 10000 );
		}
	}

	public function hasOffloadConnectError() {
		return $this->offloadDBConnectError;
	}

	private function connectOffloadDB() {
		if ( !empty( $this->offloadedDBs ) ) foreach ( $this->offloadedDBs as $db ) {
			if ( $db instanceof mysqli ) {
				mysqli_close( $db );
			}
			$this->offloadedDBs = [];
			$this->offloadedTables = [];
		}
		if ( !empty( $this->offloaded ) ) {
			foreach ( $this->offloaded as $connectionData ) {
				$tmp = mysqli_init();
				try {
					$connected = mysqli_real_connect( $tmp, $connectionData['host'], $connectionData['user'],
						$connectionData['pass'], $connectionData['db'], $connectionData['port'], '',
						( @!empty( $connectionData['ssl'] ) ?
							MYSQLI_CLIENT_SSL : 0 )
					);
					if ( $connected ) {
						mysqli_autocommit( $tmp, true );
						mysqli_set_charset( $tmp, "utf8" );
						foreach ( $connectionData['offload'] as $table => $junk ) {
							$this->offloadedTables[$table][] = $tmp;
							$this->offloadedTables[$table]['__CRITERIA__'] = $junk;
						}
						$this->offloadedDBs[] = $tmp;
					} else {
						$this->offloadDBConnectError = [ mysqli_connect_errno(), mysqli_connect_error() ];
					}
				} catch ( mysqli_sql_exception $e ) {
					$this->offloadDBConnectError = [ $e->getCode(), $e->getMessage() ];
				}
			}
		}
	}

	public function getOffloadedTables() {
		$return = [];
		foreach ( $this->offloadedTables as $table => $data ) {
			$return[$table] = $data['__CRITERIA__'];
		}

		return $return;
	}

	public function getUser( $userID, $wiki ) {
		$returnArray = [];
		$res = mysqli_query( $this->db,
			"SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userpreferences ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.user_link_id=" . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userpreferences.user_link_id WHERE `user_id` = '" .
			mysqli_escape_string( $this->db, $userID ?? '' ) . "' AND `wiki` = '" .
			mysqli_escape_string( $this->db, $wiki ) . "';"
		);
		if ( $res && ( $result = mysqli_fetch_assoc( $res ) ) ) {
			$returnArray = $result;
			mysqli_free_result( $res );
		} else return $returnArray;
		$res = mysqli_query( $this->db,
			"SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userflags WHERE `user_id` = " . $returnArray['user_link_id'] .
			" AND (`wiki` = '" .
			mysqli_escape_string( $this->db, $wiki ) . "' OR `wiki` = 'global');"
		);
		$returnArray['rights'] = [ 'local' => [], 'global' => [] ];
		if ( $res ) {
			while ( $result = mysqli_fetch_assoc( $res ) ) {
				if ( $result['wiki'] == "global" ) $returnArray['rights']['global'][] = $result['user_flag'];
				else $returnArray['rights']['local'][] = $result['user_flag'];
			}
			mysqli_free_result( $res );
		}

		return $returnArray;
	}

	public function createUser( $userID, $wiki, $username, $logon, &$language, $cache, $linkID = false ) {
		if ( $linkID === false ) {
			$sql = "INSERT INTO " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userpreferences (`user_link_id`) VALUES (DEFAULT);";
			if ( !mysqli_query( $this->db, $sql ) ) return false;
			$linkID = mysqli_insert_id( $this->db );
		} elseif ( !is_numeric( $linkID ) ) return false;

		return mysqli_query( $this->db, "INSERT INTO " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user ( `user_id`, `wiki`, `user_name`,
		`last_login`, `language`, `data_cache`, `user_link_id` ) VALUES ( $userID, '" .
			mysqli_escape_string( $this->db, $wiki ) .
			"', '"
			. mysqli_escape_string(
				$this->db, $username
			) . "', '" . date( 'Y-m-d H:i:s', $logon ) . "', '" .
			mysqli_escape_string( $this->db,
				$language
			) . "', '"
			. mysqli_escape_string( $this->db, $cache ) . "', '$linkID' );"
		);
	}

	public function sanitize( $text ) {
		return mysqli_escape_string( $this->db, $text ?? '' );
	}

	public function changeUser( $userID, $wiki, $values ) {
		$query = "UPDATE " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user SET ";
		foreach ( $values as $column => $value ) {
			$query .= "`" . mysqli_escape_string( $this->db, $column ) . "`='" .
				mysqli_escape_string( $this->db, $value ) . "', ";
		}
		$query = substr( $query, 0, strlen( $query ) - 2 );
		$query .= " WHERE `user_id` = $userID AND `wiki` = '" . mysqli_escape_string( $this->db, $wiki ) . "';";

		return mysqli_query( $this->db, $query );
	}

	public function removeFlags( $userID, $wiki, $flags ) {
		foreach ( $flags as $flag ) {
			$res = mysqli_query( $this->db,
				"DELETE FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userflags WHERE `user_id` = $userID AND `wiki` = '" .
				mysqli_escape_string( $this->db, $wiki ) . "' AND `user_flag` = '" .
				mysqli_escape_string( $this->db, $flag ) . "';"
			);
			if ( !$res ) return false;
		}

		return true;
	}

	public function addFlags( $userID, $wiki, $flags ) {
		foreach ( $flags as $flag ) {
			$res = mysqli_query( $this->db,
				"INSERT INTO " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userflags ( `user_id`, `wiki`, `user_flag` ) VALUES ( $userID, '" .
				mysqli_escape_string( $this->db, $wiki ) . "', '" .
				mysqli_escape_string( $this->db, $flag ) . "' );"
			);
			if ( !$res ) return false;
		}

		return true;
	}

	public function insertLogEntry( $wiki, $locale, $type, $action, $object, $objectText, $user, $from = null,
		$to = null, $reason = ""
	) {
		return mysqli_query( $this->db,
			"INSERT INTO " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog ( `wiki`, `locale`, `log_type`, `log_action`, `log_object`, `log_object_text`, `log_user`, `log_from`, `log_to`, `log_reason` ) VALUES ( '" .
			mysqli_escape_string( $this->db, $wiki ?? '' ) . "', '" .
			mysqli_escape_string( $this->db, $locale ) . "', '" .
			mysqli_escape_string( $this->db, $type ) . "', '" .
			mysqli_escape_string( $this->db, $action ) . "', '" .
			mysqli_escape_string( $this->db, $object ?? '' ) . "', '" .
			mysqli_escape_string( $this->db, $objectText ?? '' ) . "', '" .
			mysqli_escape_string( $this->db, $user ?? '' ) . "', " .
			( !is_null( $from ) ? "'" . mysqli_escape_string( $this->db, $from ) . "'" : "DEFAULT" ) .
			", " .
			( !is_null( $to ) ? "'" . mysqli_escape_string( $this->db, $to ) . "'" : "DEFAULT" ) .
			", '" .
			mysqli_escape_string( $this->db, $reason ?? '' ) . "' );"
		);
	}

	public function insertFPReport( $wiki, $user, $urlID, $version, $error = "" ) {
		return mysqli_query( $this->db,
			"INSERT INTO " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_fpreports ( `wiki`, `report_url_id`, `report_user_id`, `report_version`, `report_error` ) VALUES ( '" .
			mysqli_escape_string( $this->db, $wiki ) . "', '" .
			mysqli_escape_string( $this->db, $urlID ?? '' ) . "', '" .
			mysqli_escape_string( $this->db, $user ?? '' ) . "', '" .
			mysqli_escape_string( $this->db, $version ) . "', '" .
			mysqli_escape_string( $this->db, $error ) . "' );"
		);
	}

	public function queueBot( $wiki, $user, $articles ) {
		return mysqli_query( $this->db,
			"INSERT INTO " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue ( `wiki`, `queue_user`, `queue_pages` ) VALUES ( '" .
			mysqli_escape_string( $this->db, $wiki ) . "', '" .
			mysqli_escape_string( $this->db, $user ) . "', '" .
			mysqli_escape_string( $this->db, serialize( $articles ) ) . "' );"
		);
	}

	public function queryDB( $query, $noOffload = false ) {
		$return = new DBResHandler();
		$isSelect = stripos( trim( $query ), 'select' ) === 0;
		if ( !$noOffload && !empty( $this->offloadedTables ) ) {
			$fromString = trim( substr( $query, $start = ( stripos( $query, 'from' ) + 5 ), stripos( $query, ' ', $start + 1 ) - $start ) );
			$parts = explode( '.', $fromString );
			$whichTable = trim( array_pop( $parts ) );
			if ( $isSelect && isset( $this->offloadedTables[$whichTable] ) ) {
				if ( empty( $this->offloadedTables[$whichTable] ) ) $this->connectOffloadDB();
				if ( isset( $this->offloadedTables[$whichTable][0] ) &&
				     $this->offloadedTables[$whichTable][0] instanceof mysqli ) {
					$response = mysqli_query( $this->offloadedTables[$whichTable][0], str_replace( $fromString, $whichTable, $query ) );
					if ( $response !== false ) $return->addResultObject( $response );
				}
			}
		}
		try {
			$response = mysqli_query( $this->db, $query );
			$connectionLost = $response === false && $this->isConnectionLost( $this->getError() );
		} catch ( mysqli_sql_exception $e ) {
			// All other errors end the page, or make the worker start again.
			if ( !$this->isConnectionLost( $e->getCode() ) ) throw $e;
			$connectionLost = true;
		}
		if ( $connectionLost ) {
			$this->reconnect();
			$response = mysqli_query( $this->db, $query );
		}
		if ( $response === false ) {
			error_log( "ERROR " . $this->getError() . ": " . $this->getError( true ) . "\n" );
			error_log( "SQL: $query\n" );

			return false;
		}
		if ( $isSelect ) $return->addResultObject( $response );
		if ( $isSelect ) return $return;
		else return $response;
	}

	public function executePrepared( $query, $types, $parameters ) {
		try {
			return $this->tryPrepared( $query, $types, $parameters );
		} catch ( mysqli_sql_exception $e ) {
			if ( !$this->isConnectionLost( $e->getCode() ) ) throw $e;
			$this->reconnect();

			return $this->tryPrepared( $query, $types, $parameters );
		}
	}

	private function tryPrepared( $query, $types, $parameters ) {
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$statement = mysqli_prepare( $this->db, $query );
			if ( $statement === false ) {
				if ( $attempt == 0 && $this->isConnectionLost( $this->getError() ) ) {
					$this->reconnect();

					continue;
				}
				error_log( "ERROR " . $this->getError() . ": " . $this->getError( true ) . "\n" );
				error_log( "SQL: $query\n" );

				return false;
			}

			$bindParameters = [ $statement, $types ];
			foreach ( array_keys( $parameters ) as $key ) {
				$bindParameters[] =& $parameters[$key];
			}
			if ( !call_user_func_array( 'mysqli_stmt_bind_param', $bindParameters ) ) {
				error_log( "ERROR " . mysqli_stmt_errno( $statement ) . ": " .
				           mysqli_stmt_error( $statement ) . "\n" );
				mysqli_stmt_close( $statement );

				return false;
			}
			if ( mysqli_stmt_execute( $statement ) ) {
				mysqli_stmt_close( $statement );

				return true;
			}

			$error = mysqli_stmt_errno( $statement );
			$errorText = mysqli_stmt_error( $statement );
			mysqli_stmt_close( $statement );
			if ( $attempt == 0 && $this->isConnectionLost( $error ) ) {
				$this->reconnect();

				continue;
			}
			error_log( "ERROR $error: $errorText\n" );
			error_log( "SQL: $query\n" );

			return false;
		}

		return false;
	}

	public function getError( $text = false ) {
		if ( $text === false ) return mysqli_errno( $this->db );
		else return mysqli_error( $this->db );
	}

	// 2006 means that the server has gone away.  Since PHP 8.4 it's 4031 if a newer MySQL server closed an idle connection.
	private function isConnectionLost( $error ) {
		return $error == 2006 || $error == 4031;
	}

	// The web interface and its worker get an exception for a failed connection, statGen.php doesn't.
	private function connect() {
		$this->db = mysqli_init();
		try {
			$connected = mysqli_real_connect( $this->db, HOST, USER, PASS, DB, PORT, '', ( IABOTDBSSL ?
				MYSQLI_CLIENT_SSL : 0 )
			);
		} catch ( mysqli_sql_exception $e ) {
			$connected = false;
		}
		if ( !$connected ) {
			error_log( "ERROR " . mysqli_connect_errno() . ": " . mysqli_connect_error() . "\n" );
			// Don't keep the failed connection.  PHP 8 throws an error for every use of it.
			$this->db = null;

			return false;
		}
		mysqli_autocommit( $this->db, true );
		mysqli_set_charset( $this->db, "utf8" );

		return true;
	}

	public function reconnect() {
		if ( $this->db ) mysqli_close( $this->db );
		// Nothing works without the database.  The exception ends the page, or makes the worker start again.
		if ( !$this->connect() ) throw new Exception( "Unable to connect to the database", 20000 );
	}

	public function getInsertID() {
		return mysqli_insert_id( $this->db );
	}

	public function getAffectedRows() {
		return mysqli_affected_rows( $this->db );
	}

	public function __destruct() {
		if ( $this->db ) mysqli_close( $this->db );
		foreach ( $this->offloadedDBs as $db ) mysqli_close( $db );
	}
}
