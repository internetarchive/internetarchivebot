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

/* This is a CID frontend wrapper meant to be installed on an external server. */

ini_set( 'memory_limit', '256M' );
header( 'Content-Type: application/json' );

require_once '../accessConfig.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Wikimedia\DeadlinkChecker\CheckIfDead;

$checkIfDead = new CheckIfDead();

if ( empty( $_POST ) ) {
	// workaround for broken PHPstorm
	// Do some POST cleanup to convert everything to a newline.
	$_POST = str_ireplace( "%0D%0A", "%0A", file_get_contents( 'php://input' ) );
	$_POST = str_ireplace( "%0A", "\n", $_POST );
	$_POST = trim( $_POST );
	$_POST = str_replace( "\n", "%0A", $_POST );
	// Only what's in front of a NUL byte counts.  PHP used to do that itself, and throws an error since PHP 8.6.
	$_POST = explode( "\0", $_POST, 2 )[0];
	parse_str( $_POST, $_POST );
}

if ( empty( $_POST ) ) {
	$jsonOut['error'] = "nocommand";
	$jsonOut['errormessage'] = "You must provide inputs.";
} else {
	if ( empty( $_POST['authcode'] ) || !is_string( $_POST['authcode'] ) || !in_array( $_POST['authcode'], array_map( 'strval', $accessCodes ), true ) ) {
		dieAuthError();
	}
	if ( empty( $_POST['urls'] ) ) {
		$jsonOut['missingvalue'] = "urls";
		$jsonOut['errormessage'] = "You need to provide URLs to check.";
	} else {
		if ( isset( $_POST['returncodes'] ) && $_POST['returncodes'] == '1' ) $returnCodes = true;
		else $returnCodes = false;
		$urls = explode( "\n", $_POST['urls'] );
		$results = $checkIfDead->areLinksDead( $urls );
		$errors = $checkIfDead->getErrors();
		$details = $checkIfDead->getRequestDetails();
		$out = [];
		foreach ( $results as $url => $result ) {
			if ( !$returnCodes ) $out[$url] = $result;
			else $out[$url] = $details[$url]['http_code'];
			if ( $result === true ) $out['errors'][$url] = $errors[$url];
		}
		$jsonOut['results'] = $out;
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
	if ( is_string( $dat ) )
		return convertToUTF8( $dat );
	if ( !is_array( $dat ) )
		return $dat;
	$ret = [];
	foreach ( $dat as $i => $d )
		$ret[$i] = json_prepare_array( $d );

	return $ret;
}

// Characters that are UTF-8 already stay as they are.  Every other byte is taken for Windows-1252.
function convertToUTF8( $text ) {
	return preg_replace_callback(
		'/[\xC0-\xDF][\x80-\xBF]|[\xE0-\xEF][\x80-\xBF]{2}|[\xF0-\xF7][\x80-\xBF]{3}|[\x80-\xFF]/',
		function ( $match ) {
			if ( strlen( $match[0] ) > 1 ) return $match[0];
			// Windows-1252 doesn't use these five.
			if ( strpos( "\x81\x8D\x8F\x90\x9D", $match[0] ) !== false ) {
				return mb_convert_encoding( $match[0], 'UTF-8', 'ISO-8859-1' );
			}

			return mb_convert_encoding( $match[0], 'UTF-8', 'Windows-1252' );
		}, $text
	);
}

function dieAuthError() {
	global $jsonOut, $oauthObject;
	$jsonOut['noaccess'] = "Missing/invalid authorization";
	header( "HTTP/2 401 Unauthorized", true, 401 );
	die( json_encode( $jsonOut ) );
}
