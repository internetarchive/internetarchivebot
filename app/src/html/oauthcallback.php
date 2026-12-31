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

require_once 'loader.php';

$dbObject = new DB2();
$oauth = new OAuth( false, $dbObject );

if ( isset( $_GET['oauth_verifier'] ) && $_GET['oauth_verifier'] && $oauth->getOAuthError() === false ) {
	redirector:
	if ( isset( $_GET['returnto'] ) ) {
		$url = $_GET['returnto'];
	} elseif ( isset( $_POST['returnto'] ) ) {
		$url = $_GET['returnto'];
	} elseif ( isset( $_SESSION['get']['returnto'] ) ) {
		$url = $_SESSION['get']['returnto'];
		unset( $_SESSION['get']['returnto'] );
	} elseif ( isset( $_SESSION['post']['returnto'] ) ) {
		$url = $_SESSION['post']['returnto'];
		unset( $_SESSION['post']['returnto'] );
	} else $url = "oauthcallback.php";
	if ( strpos( $url ?? '', "?" ) !== false ) {
		$url .= "&returnedfrom=oauthcallback";
	} else {
		$url .= "?returnedfrom=oauthcallback";
	}
	// Only send users back to this site.  Browsers read backslashes as slashes and skip spaces and control characters,
	// so a URL with any of them can point to another host even when parse_url() finds none.
	$breakdown = parse_url( $url );
	$safeRedirect = $breakdown !== false && !preg_match( '/[\\\\\x00-\x20\x7F]/', $url );
	if ( $safeRedirect && isset( $breakdown['scheme'] ) &&
	    !in_array( strtolower( $breakdown['scheme'] ), [ 'http', 'https' ], true ) ) {
		$safeRedirect = false;
	}
	if ( $safeRedirect && ( isset( $breakdown['scheme'] ) || isset( $breakdown['host'] ) ) ) {
		$safeRedirect = isset( $breakdown['host'] ) && ( $_SERVER['HTTP_HOST'] == "{$breakdown['host']}" ||
		                                                 ( isset( $breakdown['port'] ) &&
		                                                   $_SERVER['HTTP_HOST'] == "{$breakdown['host']}:{$breakdown['port']}" ) );
	}
	if ( $safeRedirect ) {
		header( "Location: $url" );
	} else header( "Location: index.php" );
	exit( 0 );
}

if ( isset( $_GET['action'] ) || isset( $_POST['action'] ) ) {
	$action = null;
	if ( isset( $_GET['action'] ) ) {
		$action = $_GET['action'];
		unset( $_GET['action'] );
	}
	if ( isset( $_GET['action'] ) ) {
		$action = $_POST['action'];
		unset( $_POST['action'] );
	}

	if ( isset( $_GET['returnto'] ) || isset( $_POST['returnto'] ) ) {
		$oauth->mergeArguments();
	}

	switch ( $action ) {
		case "login":
			if ( $oauth->isLoggedOn() === false ) {
				$oauth->authenticate( false );
			} else goto redirector;
			break;
		case "logout":
			// Logging out needs the session's CSRF token, so other sites can't log users out.
			if ( isset( $_GET['token'] ) && $oauth->getCSRFToken() !== false &&
			    hash_equals( (string)$oauth->getCSRFToken(), (string)$_GET['token'] ) ) {
				$oauth->logout();
			}
			goto redirector;
			break;
	}
}

if ( $oauth->getOAuthError() === false ) {
	echo "Logged on: ";
	var_dump( $oauth->isLoggedOn() );
	if ( $oauth->isLoggedOn() === true ) {
		echo "<a href=\"oauthcallback.php?action=logout&token=" . urlencode( $oauth->getCSRFToken() ) .
		     "\">Logout</a><br><br>";
	} else echo "<a href=\"oauthcallback.php?action=login\">Login</a><br><br>";
	echo "Blocked: ";
	var_dump( $oauth->isBlocked() );
	echo "Is bot: ";
	var_dump( $oauth->isBot() );
	echo "User groups: ";
	var_dump( $oauth->getGroupRights() );
	echo "User name: ";
	var_dump( $oauth->getUsername() );
	echo "CSRF Session Token: ";
	var_dump( $oauth->getCSRFToken() );
	echo "OAuth Errors encountered: ";
	var_dump( $oauth->getOAuthError() );
	if ( isset( $action ) && $action == "displaysessiondata" && isset( $_GET['token'] ) && is_string( $_GET['token'] ) &&
	    is_string( $oauth->getCSRFToken() ) && hash_equals( $oauth->getCSRFToken(), $_GET['token'] )
	) {
		echo "Session Data: ";
		if ( isset( $_GET['format'] ) ) {
			switch ( $_GET['format'] ) {
				case "php":
					echo serialize( $_SESSION );
					break;
				case "json":
					echo json_encode( $_SESSION );
					break;
				default:
					var_dump( $_SESSION );
					break;
			}
		} else {
			var_dump( $_SESSION );
		}
	}
	// file_put_contents( 'testSession', serialize( $_SESSION ) );
} else {
	echo "An error occurred connecting to your account: <br>";
	echo $oauth->getOAuthError();
	echo "<br><br><a href=\"oauthcallback.php?action=login\">Click here to try to login again!!!</a>";
}
