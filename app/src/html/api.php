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

ini_set( 'memory_limit', '256M' );
$time = microtime( true );
require_once 'loader.php';
header( 'Content-Type: application/json', true );

$dbObject = new DB2();
$oauthObject = new OAuth( true, $dbObject );
$userObject = new User( $dbObject, $oauthObject );
$userCache = [];
new Wikimedia\DeadlinkChecker\CheckIfDead();
if ( $clearChecksum ) invalidateChecksum();

// workaround for broken PHPstorm
// Do some POST cleanup to convert everything to a newline.
$_POST = str_ireplace( "%0D%0A", "%0A", file_get_contents( 'php://input' ) );
$_POST = str_ireplace( "%0A", "\n", $_POST );
$_POST = trim( $_POST );
$_POST = str_replace( "\n", "%0A", $_POST );
// Only what's in front of a NUL byte counts.  PHP used to do that itself, and throws an error since PHP 8.6.
$_POST = explode( "\0", $_POST, 2 )[0];
parse_str( $_POST, $_POST );

if ( empty( $_GET ) && empty( $_POST ) ) {
	$oauthObject->storeArguments();
	$loadedArguments = [];
} elseif ( isset( $_GET['returnedfrom'] ) ) {
	$oauthObject->recallArguments();
	$loadedArguments = array_replace( $_GET, $_POST );
} else {
	$oauthObject->storeArguments();
	$loadedArguments = array_replace( $_GET, $_POST );
}

$jsonOut = [];

if ( $userObject->debugEnabled() ) $jsonOut['debug'] = "Warning: Debug mode is enabled.  Start a new session to exit.";

if ( isset( $locales[$userObject->getLanguage()] ) ) setlocale( LC_ALL, $locales[$userObject->getLanguage()] );

if ( file_exists( "gui.maintenance.json" ) || $disableInterface === true ) {
	$jsonOut['noaccess'] = "disabledinterface";
	if ( file_exists( "gui.maintenance.json" ) ) {
		$jsonOut['noaccess'] = "maintenance";
	}
	die( json_encode( $jsonOut ) );
}

if ( !empty( $loadedArguments['action'] ) ) {
	if ( isset( $_SESSION['apiratelimit'] ) ) foreach ( $_SESSION['apiratelimit'] as $time => $action ) {
		if ( time() - $time > 60 ) unset( $_SESSION['apiratelimit'][$time] );
	}
	if ( isset( $_SESSION['apiratelimit'] ) && count( $_SESSION['apiratelimit'] ) > 5 ) {
		if ( $oauthObject->isLoggedOn() ) {
			if ( count( $_SESSION['apiratelimit'] ) > 500 ) {
				if ( !validatePermission( "highapilimit", false ) ) {
					dieRateLimit( 500 );
				} elseif ( count( $_SESSION['apiratelimit'] ) > 5000 ) {
					dieRateLimit( 5000 );
				}
			}
		} else {
			dieRateLimit( 5 );
		}
	}

	$_SESSION['apiratelimit'][time()] = $loadedArguments['action'];

	if ( $oauthObject->isLoggedOn() && !$userObject->validateGroup( "bot" ) && $userObject->getLastAction() <= 0 ) {
		$jsonOut['requesterror'] = "accepttos";
		$jsonOut['errormessage'] =
			"As a non-bot user, you are required to accept the Terms of Service.  Please log in to the graphical interface first before using the API.";
		die( json_encode( $jsonOut, true ) );
	}

	switch ( $loadedArguments['action'] ) {
		case "getfalsepositives":
			if ( !$oauthObject->isLoggedOn() ) dieAuthError();
			loadFPReportMeta( $jsonOut );
			break;
		case "getbotqueue":
			if ( !$oauthObject->isLoggedOn() ) dieAuthError();
			loadBotQueue( $jsonOut );
			break;
		case "reportfp":
			if ( !$oauthObject->isLoggedOn() ) dieAuthError();
			reportFalsePositive( $jsonOut );
			break;
		case "searchurldata":
			loadURLData( $jsonOut );
			break;
		case "searchpagefromurl":
			loadPagesFromURL( $jsonOut );
			break;
		case "searchurlfrompage":
			loadURLsfromPages( $jsonOut );
			break;
		case "modifyurl":
			if ( !$oauthObject->isLoggedOn() ) dieAuthError();
			changeURLData( $jsonOut );
			break;
		case "modifydomain":
			if ( !$oauthObject->isLoggedOn() ) dieAuthError();
			changeDomainState( $jsonOut );
			break;
		case "analyzepage":
			if ( !$oauthObject->isLoggedOn() ) dieAuthError();
			if ( isset( $_SESSION['apiaccess'] ) ) {
				$jsonOut['notavailable'] = "functionnotavailable";
				$jsonOut['errormessage'] =
					"This function requires the full OAuth authorization to work.  API authorization is not sufficient.";
				die( json_encode( $jsonOut, true ) );
			}
			analyzePage( $jsonOut );
			break;
		case "submitbotjob":
			if ( !$oauthObject->isLoggedOn() ) dieAuthError();
			submitBotJob( $jsonOut );
			break;
		case "getbotjob":
			loadJobViewer( $jsonOut );
			break;
		case "logout":
			if ( validateToken( $jsonOut ) ) $oauthObject->logout();
			break;
		case "invokebot":
			invokeBot( $jsonOut );
			break;
		case "runpages":
			loadRunPages( $jsonOut );
			break;
		case "getwikiconfig":
			if ( !$oauthObject->isLoggedOn() ) dieAuthError();
			loadWikiConfigData( $jsonOut );
			break;
		case "statistics":
			loadStats( $jsonOut );
			break;
		default:
			$jsonOut['noaction'] = "Invalid action given.";
	}
} else {
	$jsonOut['noaction'] = "To use the API, use the action parameter to tell the tool what to do.";
}

$jsonOut['loggedon'] = $oauthObject->isLoggedOn();

if ( isset( $loadedArguments['returnpayload'] ) && $oauthObject->isLoggedOn() &&
    is_null( $oauthObject->getPayload() && isset( $_SESSION['apiaccess'] ) )
) {
	if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
		$oauthObject->identify( false, $_SERVER['HTTP_AUTHORIZATION'] );
	} else {
		$jsonOut['validationerror'] = "noheader";
		$jsonOut['usedheader'] = $oauthObject->getLastUsedHeader();
		$jsonOut['errormessage'] = "The header is missing for validation.";
	}
}

if ( $oauthObject->isLoggedOn() ) {
	if ( !is_null( $oauthObject->getPayload() ) && $oauthObject->getOAuthError() === false ) $jsonOut['payload'] =
		$oauthObject->getPayload();
	elseif ( $oauthObject->getOAuthError() !== false ) {
		$jsonOut['validationerror'] = "invalidheader";
		$jsonOut['usedheader'] = $oauthObject->getLastUsedHeader();
		$jsonOut['errormessage'] = $oauthObject->getOAuthError();
	}
	$jsonOut['username'] = $userObject->getUsername();
	$jsonOut['checksum'] = $oauthObject->getChecksumToken();
	$jsonOut['csrf'] = $oauthObject->getCSRFToken();
} else {
	if ( $oauthObject->getOAuthError() !== false ) {
		$jsonOut['autherror'] = "Invalid header received";
		$jsonOut['usedheader'] = $oauthObject->getLastUsedHeader();
		$jsonOut['errormessage'] = $oauthObject->getOAuthError();
	}
}

$jsonOut['servetime'] = round( microtime( true ) - $_SERVER["REQUEST_TIME_FLOAT"], 4 );

if ( ( $out = json_encode( $jsonOut, JSON_PRETTY_PRINT ) ) === false ) {
	$jsonOut = json_prepare_array( $jsonOut );
	$out = json_encode( $jsonOut, JSON_PRETTY_PRINT );
	if ( json_last_error() !== 0 ) die( json_encode( [
		                                                "apierror"     => "jsonerror",
		                                                "jsonerror"    => json_last_error(),
		                                                "errormessage" => json_last_error_msg()
	                                                ],
	                                                JSON_PRETTY_PRINT
	)
	);
}

die( $out );

function json_prepare_array( $dat ) {
	if ( is_string( $dat ) ) {
		// Leave everything alone that looks like a UTF-8 character.  Any other byte is taken for Windows-1252.
		return preg_replace_callback(
			'/[\xC0-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF7][\x80-\xBF]{3}|([\x80-\xFF])/',
			function ( $match ) {
				return isset( $match[1] ) ? mb_convert_encoding( $match[1], 'UTF-8', 'Windows-1252' ) : $match[0];
			},
			$dat
		);
	}
	if ( !is_array( $dat ) )
		return $dat;
	$ret = [];
	foreach ( $dat as $i => $d )
		$ret[$i] = json_prepare_array( $d );

	return $ret;
}

function dieAuthError() {
	global $jsonOut, $oauthObject;
	$jsonOut['noaccess'] = "Missing authorization";
	if ( $oauthObject->getOAuthError() !== false ) {
		$jsonOut['noaccess'] = $oauthObject->getOAuthError();
		$jsonOut['usedheader'] = $oauthObject->getLastUsedHeader();
	}
	header( "HTTP/2 401 Unauthorized", true, 401 );
	die( json_encode( $jsonOut ) );
}

function dieRateLimit( $limit ) {
	global $jsonOut;
	$jsonOut['ratelimit'] = "$limit/minute";
	$jsonOut['errormessage'] = "You have exceeded the max number of requests allowed per minute.";
	header( "HTTP/2 429 Too Many Requests", true, 429 );
	die( json_encode( $jsonOut ) );
}
