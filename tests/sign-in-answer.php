<?php
// The wiki's answer to a sign-in can lack fields.  The sign-in has to fail with a message then, and not with an error.

require_once __DIR__ . '/../app/src/html/Includes/OAuth.php';

define( 'CONSUMERSECRET', 'secret' );
define( 'USERAGENT', 'test' );

function encodePart( $part ) {
	return strtr( base64_encode( is_string( $part ) ? $part : json_encode( $part ) ), '+/', '-_' );
}

function signedAnswer( $header, $payload ) {
	$text = encodePart( $header ) . '.' . encodePart( $payload );

	return $text . '.' . encodePart( hash_hmac( 'sha256', $text, CONSUMERSECRET, true ) );
}

function checkSignIn( $name, $answer, $expectedResult, $expectedMessage ) {
	$_SESSION = [];
	$file = tempnam( sys_get_temp_dir(), 'sign-in' );
	file_put_contents( $file, $answer );
	$oauth = ( new ReflectionClass( OAuth::class ) )->newInstanceWithoutConstructor();
	$result = $oauth->identify( false, 'OAuth test', "file://$file" );
	unlink( $file );
	if ( $result !== $expectedResult || !str_starts_with( (string)$oauth->getOAuthError(), $expectedMessage ) ) {
		throw new RuntimeException( "$name: got " . var_export( [ $result, $oauth->getOAuthError() ], true ) );
	}
}

$header = [ 'typ' => 'JWT', 'alg' => 'HS256' ];
$payload = [ 'username' => 'Example', 'sub' => 1, 'registered' => '20010115000000', 'groups' => [ '*' ], 'rights' => [ 'read' ],
             'blocked'  => false, 'editcount' => 5 ];

checkSignIn( 'complete answer', signedAnswer( $header, $payload ), true, '' );
if ( $_SESSION['username'] !== 'Example' || $_SESSION['editcount'] !== 5 ) throw new RuntimeException( 'The user was not saved' );
$message = 'Invalid header in identify response: ';
checkSignIn( 'no type', signedAnswer( [ 'alg' => 'HS256' ], $payload ), false, $message );
checkSignIn( 'no algorithm', signedAnswer( [ 'typ' => 'JWT' ], $payload ), false, $message );
checkSignIn( 'no header', signedAnswer( 'x', $payload ), false, $message );
checkSignIn( 'other key', signedAnswer( $header, $payload ) . 'x', false, 'JWT signature validation failed: ' );
checkSignIn( 'error without a message', '{"error":"mwoauth-oauth-exception"}', false, '' );
checkSignIn( 'error with a message', '{"error":"mwoauth-oauth-exception","message":"Nonce already used"}', false, 'Nonce already used' );

echo "Sign-in answers passed\n";
