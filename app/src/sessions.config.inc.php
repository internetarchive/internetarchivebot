<?php

$sessionUseDB = false;

$sessionHttpOnly = true;

// Set this to false in sessions.config.local.inc.php only if the interface isn't served over HTTPS.
$sessionSecure = true;

$sessionLifeTime = "30 days";

// DB setup
$sessionHost = "";
$sessionUser = "";
$sessionPass = "";
$sessionPort = "";
$sessionDB = "";
$sessionSSL = false;

if ( file_exists( dirname( __FILE__ ) . DIRECTORY_SEPARATOR . 'sessions.config.local.inc.php'
) ) {
	require_once 'sessions.config.local.inc.php';
}

if ( !defined( "SESSIONSECRET" ) ) define( "SESSIONSECRET", "" );
