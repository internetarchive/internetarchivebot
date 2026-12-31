<?php

// An API client that sends the session's cookie again, instead of only the Authorization header, is logged in without
// authenticating a second time.  The user name has to be known in that case too, or edits through the API fail.

require_once __DIR__ . '/../app/src/html/Includes/OAuth.php';

const WIKIPEDIA = 'testwiki';
const OAUTH = 'http://localhost/oauth';

$useKeys = 'farm';
$oauthKeys = [ 'farm' => [ 'webappfull' => [ 'consumerkey' => 'key', 'consumersecret' => 'secret' ] ] ];
$sessionObject = new class {
	public function start() {
	}
};

$_SESSION = [
	'farmauthmode' => 'webappfull', 'usingKeys' => 'farm', 'apiaccess' => true, 'username' => 'Example', 'auth_time' => 5,
	'usergroups'   => [ 'user' ], 'wiki' => WIKIPEDIA, 'csrf' => md5( md5( '5keysecret' ) . 'Example5' )
];

$oauthObject = new OAuth( true );

if ( !$oauthObject->isLoggedOn() ) throw new RuntimeException( 'The API session was not recognized' );
if ( !defined( 'USERNAME' ) || USERNAME !== 'Example' ) throw new RuntimeException( 'The user name is not known' );
if ( defined( 'ACCESSTOKEN' ) ) throw new RuntimeException( 'An API client has no access token of its own' );

echo "API login from cookie regression tests passed.\n";
