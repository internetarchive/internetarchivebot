<?php

require_once __DIR__ . '/../app/src/Core/localization.php';

// Check a month-name translation and its reverse without network access.
$localized = "12 يناير 2026";
$english = '12 January 2026';

if ( IABotLocalization::localize_ary( $english ) !== $localized ) {
	throw new RuntimeException( 'Month localization failed' );
}
if ( IABotLocalization::localize_ary( $localized, true ) !== $english ) {
	throw new RuntimeException( 'Reverse month localization failed' );
}
