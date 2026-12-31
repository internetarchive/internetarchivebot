<?php

namespace PHPMailer\PHPMailer {

	// Stands in for the library, which isn't installed when the tests run.
	class PHPMailer {
		public $calls = [];
		public $Subject, $Body, $ContentType, $CharSet;
		public static $last;

		public function __construct( $exceptions ) {
			self::$last = $this;
		}

		public function __call( $method, $arguments ) {
			$this->calls[$method][] = $arguments;

			return true;
		}
	}
}

namespace {

	require_once __DIR__ . '/../app/src/Core/Email/EmailDriver.php';
	require_once __DIR__ . '/../app/src/Core/Email/BuiltInMailer.php';
	require_once __DIR__ . '/../app/src/Core/Email/PHPMailer.php';

	$headers = [ 'Reply-To: <>', 'X-Priority: 2 (High)', 'MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8' ];
	$send = function ( EmailDriver $mailer, $body = 'Body' ) use ( $headers ) {
		return $mailer->setSender( 'Sender', 'from@example.org' )->setRecipient( [ 'to@example.org' ] )
			->setSubject( 'Subject' )->setBody( $body )->setHeaders( $headers )->send();
	};

	// PHP's own mail() hands the message to this program.  It can only be set when PHP starts.
	if ( isset( $argv[1] ) ) {
		// The null byte has to go, mail() doesn't accept it.
		exit( $send( new BuiltInMailer(), "Bo\0dy" ) ? 0 : 1 );
	}
	$file = tempnam( sys_get_temp_dir(), 'iab-mail-' );
	try {
		$command = escapeshellarg( PHP_BINARY ) . ' -d error_reporting=-1 -d display_errors=1 -d ' .
			escapeshellarg( "sendmail_path=cat > $file" ) . ' ' . escapeshellarg( __FILE__ ) . ' send';
		passthru( $command, $status );
		$message = str_replace( "\r\n", "\n", file_get_contents( $file ) );
	} finally {
		unlink( $file );
	}
	if ( $status !== 0 ) throw new RuntimeException( 'The built-in mailer could not send a message' );
	[ $top, $body ] = explode( "\n\n", $message, 2 );
	foreach ( array_merge( [ 'From: Sender <from@example.org>', 'Subject: Subject' ], $headers ) as $header ) {
		if ( !in_array( $header, explode( "\n", $top ), true ) ) throw new RuntimeException( "Header is missing: $header" );
	}
	if ( trim( $body ) !== 'Body' ) throw new RuntimeException( 'Body changed' );

	if ( !$send( new PHPMailer() ) ) throw new RuntimeException( 'PHPMailer could not send a message' );
	$mail = \PHPMailer\PHPMailer\PHPMailer::$last;
	$expected = [ 'addAddress' => [ [ 'to@example.org' ] ], 'setFrom' => [ [ 'from@example.org', 'Sender' ] ],
		'addCustomHeader' => [ [ 'Reply-To', '<>' ], [ 'X-Priority', '2 (High)' ] ], 'send' => [ [] ] ];
	if ( $mail->calls !== $expected || $mail->ContentType !== 'text/html' || $mail->CharSet !== 'UTF-8' ||
	     $mail->Subject !== 'Subject' || $mail->Body !== 'Body' ) {
		throw new RuntimeException( 'PHPMailer got the wrong message' );
	}
}
