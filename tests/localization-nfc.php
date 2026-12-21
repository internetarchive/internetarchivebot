<?php

require_once __DIR__ . '/../app/src/Core/localization.php';

// Both the NFC spelling and the decomposed spelling published by older bots
// must continue to be recognized by the month-name lookup.
$canonical = "\u{0C1C}\u{0C42}\u{0C32}\u{0C48}";
$legacy = "\u{0C1C}\u{0C42}\u{0C32}\u{0C46}\u{0C56}";

if ( IABotLocalization::localize_te( 'July 2026' ) !== "$canonical 2026" ) {
	throw new RuntimeException( 'Telugu July output changed' );
}
foreach ( [ $canonical, $legacy ] as $month ) {
	if ( IABotLocalization::localize_te( "1 $month 2026", true ) !== '1 July 2026' ) {
		throw new RuntimeException( 'Telugu July input is no longer recognized' );
	}
}
