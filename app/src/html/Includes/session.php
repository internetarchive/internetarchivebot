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

class Session implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface {

	protected static $cookieSent = false;
	protected $sessionDBObject = false;
	protected $sessionRawKey;
	protected $read_stmt;
	protected $key_stmt;
	protected $w_stmt;
	protected $delete_stmt;
	protected $gc_stmt;

	public function __construct() {
		global $sessionHttpOnly, $sessionLifeTime, $sessionSecure, $sessionUseDB;

		@ini_set( "session.gc_maxlifetime", strtotime( $sessionLifeTime ) - time() );
		@ini_set( "session.cookie_lifetime", strtotime( $sessionLifeTime ) - time() );
		@ini_set( "session.cookie_httponly", $sessionHttpOnly );

		if ( $sessionUseDB !== false ) {
			// Save the session with the functions of this class, at the latest when the script ends.
			@session_set_save_handler( $this, true );
		}

		@session_name( "IABotManagementConsole" );

		// Do some pathway magic to make cookies work in sub-paths
		if ( !empty( $_SERVER["SCRIPT_NAME"] ) ) {
			$startPath = dirname( $_SERVER['SCRIPT_NAME'] );
		} elseif ( !empty( $_SERVER["DOCUMENT_URI"] ) ) $startPath = dirname( $_SERVER['DOCUMENT_URI'] );
		else $startPath = '/';

		if ( isset( $_SERVER['SCRIPT_FILENAME'] ) && isset( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$filterString = dirname( $_SERVER['SCRIPT_FILENAME'] );
			$filterString = str_replace( $_SERVER['DOCUMENT_ROOT'], '', $filterString );
		} else $filterString = '';

		$filterString = str_replace( '\\', '/', $filterString );

		$path = str_replace( $filterString, '', $startPath );

		if ( empty( $path ) ) $path = '/';

		// The Cache-Control header affects whether form data is saved, and whether changes to the HTML are re-fetched.
		@session_cache_limiter( '' );
		@header( 'Cache-Control: private, no-store, must-revalidate' );

		// Get session cookie parameters
		$cookieParams = session_get_cookie_params();
		// session_regenerate_id( true );
		@session_set_cookie_params( [
			                            'lifetime' => strtotime( $sessionLifeTime ) - time(),
			                            'path'     => $path,
			                            'domain'   => $cookieParams["domain"],
			                            'secure'   => $sessionSecure,
			                            'httponly' => $sessionHttpOnly,
			                            'samesite' => 'Lax'
		                            ]
		);
	}

	public function start() {
		global $sessionHttpOnly, $sessionLifeTime, $sessionSecure;

		@session_start();
		// Go on without a session if it couldn't be started.  The user counts as logged out then.
		if ( !isset( $_SESSION ) ) $_SESSION = [];

		/*
		header( 'Cache-Control: no-store, must-revalidate', true );

		//Do some pathway magic to make cookies work in sub-paths
		if( !empty( $_SERVER["SCRIPT_NAME"] ) ) {
			$startPath = dirname( $_SERVER['SCRIPT_NAME'] );
		} elseif( !empty( $_SERVER["DOCUMENT_URI"] ) ) $startPath = dirname( $_SERVER['DOCUMENT_URI'] );
		else $startPath = '/';

		if( isset( $_SERVER['SCRIPT_FILENAME'] ) && isset( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$filterString = dirname( $_SERVER['SCRIPT_FILENAME'] );
			$filterString = str_replace( $_SERVER['DOCUMENT_ROOT'], '', $filterString );
		} else $filterString = '';

		$filterString = str_replace( '\\', '/', $filterString );

		$path = str_replace( $filterString, '', $startPath );

		$cookieParams = session_get_cookie_params();
		if( self::$cookieSent === false ) {
			setcookie( session_name(), session_id(), strtotime( $sessionLifeTime ), $path, $cookieParams["domain"],
			           $sessionSecure, $sessionHttpOnly
			);
			self::$cookieSent = true;
		}
		*/
	}

	public function open( $path, $name ): bool {
		global $sessionDB, $sessionHost, $sessionPort, $sessionPass, $sessionUser, $sessionSSL;

		// The session starts before Core/init.php is loaded.  Errors are handled here, so don't let mysqli throw them.
		mysqli_report( MYSQLI_REPORT_OFF );

		$this->sessionDBObject = mysqli_init();
		if ( !mysqli_real_connect( $this->sessionDBObject, $sessionHost, $sessionUser, $sessionPass, $sessionDB,
		                           $sessionPort, '', ( $sessionSSL ?
				MYSQLI_CLIENT_SSL : 0 )
		) ) {
			error_log( "Session database: ERROR " . mysqli_connect_errno() . ": " . mysqli_connect_error() );
			$this->sessionDBObject = false;

			return false;
		}
		mysqli_autocommit( $this->sessionDBObject, true );
		mysqli_set_charset( $this->sessionDBObject, "utf8" );

		return $this->createSessionsTable();
	}

	protected function createSessionsTable() {
		if ( !mysqli_query( $this->sessionDBObject, "CREATE TABLE IF NOT EXISTS externallinks_sessions (
								  `id` CHAR(128) NOT NULL,
								  `set_time` CHAR(10) NOT NULL,
								  `data` LONGBLOB NOT NULL,
								  `session_key` CHAR(128) NOT NULL,
								  PRIMARY KEY (`id`),
								  INDEX `TIME` (`set_time` ASC) )
							"
		)
		) {
			return $this->logFailure();
		}

		return true;
	}

	// PHP doesn't log what goes wrong in here, because the session is started with @.
	private function logFailure() {
		error_log( "Session database: ERROR " . mysqli_errno( $this->sessionDBObject ) . ": " .
		           mysqli_error( $this->sessionDBObject )
		);

		return false;
	}

	public function close(): bool {
		// PHP also calls this when the database couldn't be opened.
		if ( $this->sessionDBObject ) mysqli_close( $this->sessionDBObject );
		$this->sessionDBObject = false;
		unset( $this->read_stmt, $this->key_stmt, $this->w_stmt, $this->delete_stmt, $this->gc_stmt );

		return true;
	}

	public function create_sid(): string {
		return session_create_id();
	}

	// With session.use_strict_mode, which is on by default since PHP 8.6, PHP only continues sessions that we know, and
	// gives everybody else a new ID.
	public function validateId( $id ): bool {
		$statement =
			mysqli_prepare( $this->sessionDBObject, "SELECT id FROM externallinks_sessions WHERE id = ? LIMIT 1" );
		if ( !$statement ) return $this->logFailure();
		mysqli_stmt_bind_param( $statement, 's', $id );
		if ( !mysqli_stmt_execute( $statement ) || !mysqli_stmt_store_result( $statement ) ) return $this->logFailure();

		return mysqli_stmt_num_rows( $statement ) == 1;
	}

	// PHP calls this instead of write() when the data hasn't changed.  The time has to be updated all the same.
	public function updateTimestamp( $id, $data ): bool {
		return $this->write( $id, $data );
	}

	// Returns an empty string for a new session, and false if the session couldn't be read.  In that case PHP doesn't
	// start the session, so what's stored isn't overwritten with an empty one.
	public function read( $id ): string|false {
		if ( !isset( $this->read_stmt ) ) {
			$this->read_stmt =
				mysqli_prepare( $this->sessionDBObject, "SELECT data FROM externallinks_sessions WHERE id = ? LIMIT 1"
				);
		}
		if ( !$this->read_stmt ) return $this->logFailure();
		mysqli_stmt_bind_param( $this->read_stmt, 's', $id );
		if ( !mysqli_stmt_execute( $this->read_stmt ) || !mysqli_stmt_store_result( $this->read_stmt ) ) {
			return $this->logFailure();
		}
		mysqli_stmt_bind_result( $this->read_stmt, $data );
		mysqli_stmt_fetch( $this->read_stmt );

		$key = $this->getkey( $id );
		if ( $key === false ) return false;
		$data = $this->decrypt( $data ?? '', $key );

		return $data;
	}

	private function getkey( $id ) {
		if ( !isset( $this->key_stmt ) ) {
			$this->key_stmt =
				mysqli_prepare( $this->sessionDBObject,
				                "SELECT session_key FROM externallinks_sessions WHERE id = ? LIMIT 1"
				);
		}
		if ( !$this->key_stmt ) return $this->logFailure();
		mysqli_stmt_bind_param( $this->key_stmt, 's', $id );
		if ( !mysqli_stmt_execute( $this->key_stmt ) || !mysqli_stmt_store_result( $this->key_stmt ) ) {
			return $this->logFailure();
		}
		if ( $this->key_stmt->num_rows == 1 ) {
			mysqli_stmt_bind_result( $this->key_stmt, $key );
			mysqli_stmt_fetch( $this->key_stmt );
			$this->sessionRawKey = $key;
			$key = hash( 'sha512', $this->sessionRawKey . SESSIONSECRET );

			return $key;
		} else {
			if ( !isset( $this->sessionRawKey ) ) $this->sessionRawKey = uniqid( mt_rand( 1, mt_getrandmax() ), true );
			$random_key = hash( 'sha512', $this->sessionRawKey . SESSIONSECRET );

			return $random_key;
		}
	}

	private function decrypt( $data, $key ) {
		$salt = 'cH!swe!retReGu7W6bEDRup7usuDUh9THeD2CHeGE*ewr4n39=E@rAsp7c-Ph@pH';
		$iv_size = openssl_cipher_iv_length( "AES-256-CBC" );
		$hash = hash( 'sha256', $salt . $key . $salt );
		$iv = substr( $hash, strlen( $hash ) - $iv_size );
		$key = substr( $hash, 0, 32 );
		$decrypted = openssl_decrypt( base64_decode( $data ), "AES-256-CBC", $key, OPENSSL_RAW_DATA, $iv );
		$decrypted = rtrim( $decrypted, "\0" );

		return $decrypted;
	}

	public function write( $id, $data ): bool {
		// Get unique key
		$key = $this->getkey( $id );
		if ( $key === false ) return false;
		// Encrypt the data
		$data = $this->encrypt( $data, $key );

		$time = time();

		if ( !isset( $this->w_stmt ) ) {
			$this->w_stmt = mysqli_prepare( $this->sessionDBObject,
			                                "REPLACE INTO externallinks_sessions (id, set_time, data, session_key) VALUES (?, ?, ?, ?)"
			);
		}

		if ( !$this->w_stmt ) return $this->logFailure();
		mysqli_stmt_bind_param( $this->w_stmt, 'siss', $id, $time, $data, $this->sessionRawKey );
		if ( !mysqli_stmt_execute( $this->w_stmt ) ) return $this->logFailure();

		return true;
	}

	private function encrypt( $data, $key ) {
		$salt = 'cH!swe!retReGu7W6bEDRup7usuDUh9THeD2CHeGE*ewr4n39=E@rAsp7c-Ph@pH';
		$iv_size = openssl_cipher_iv_length( "AES-256-CBC" );
		$hash = hash( 'sha256', $salt . $key . $salt );
		$iv = substr( $hash, strlen( $hash ) - $iv_size );
		$key = substr( $hash, 0, 32 );
		$encrypted = base64_encode( openssl_encrypt( $data, "AES-256-CBC", $key, OPENSSL_RAW_DATA, $iv ) );

		return $encrypted;
	}

	public function destroy( $id ): bool {
		if ( !isset( $this->delete_stmt ) ) {
			$this->delete_stmt =
				mysqli_prepare( $this->sessionDBObject, "DELETE FROM externallinks_sessions WHERE id = ?" );
		}
		if ( !$this->delete_stmt ) return $this->logFailure();
		mysqli_stmt_bind_param( $this->delete_stmt, 's', $id );
		if ( !mysqli_stmt_execute( $this->delete_stmt ) ) return $this->logFailure();

		return true;
	}

	public function gc( $max ): int|false {
		if ( !isset( $this->gc_stmt ) ) {
			$this->gc_stmt =
				mysqli_prepare( $this->sessionDBObject, "DELETE FROM externallinks_sessions WHERE set_time < ?" );
		}
		$old = time() - $max;
		if ( !$this->gc_stmt ) return $this->logFailure();
		mysqli_stmt_bind_param( $this->gc_stmt, 's', $old );
		if ( !mysqli_stmt_execute( $this->gc_stmt ) ) return $this->logFailure();

		return mysqli_stmt_affected_rows( $this->gc_stmt );
	}
}
