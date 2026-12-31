<?php
// Dates in the languages of the bot, compared with what strftime() and strptime() gave on a bot server before PHP
// dropped them (PHP 7.4 on Debian 13).  fixtures/locale-dates.json has the names and formats of each language as well,
// so this works on every machine.  With IABOT_TEST_LOCALES=1 they come from the machine itself, and all locales have
// to be installed there (Debian: locales-all).
require_once __DIR__ . '/../app/src/Core/LocaleDate.php';

class RecordedLocaleDate extends LocaleDate {
	public static function pretend( $name, $info ) {
		self::$locales = [ setlocale( LC_TIME, "0" ) => self::prepareLocale( $name, $info ) ];
	}

	public static function forget() {
		self::$locales = [];
	}
}

function expectDate( $label, $expected, $actual ) {
	if ( $actual !== $expected ) {
		throw new RuntimeException( "$label: expected " . var_export( $expected, true ) . ", got " .
			var_export( $actual, true ) );
	}
}

date_default_timezone_set( 'UTC' );
$useOwnLocales = getenv( 'IABOT_TEST_LOCALES' ) === '1';
$recordings = json_decode( file_get_contents( __DIR__ . '/fixtures/locale-dates.json' ), true );
if ( count( $recordings ) < 60 ) throw new RuntimeException( 'The recorded dates are incomplete' );

// More oddities of the C library
$more = [
	'de_DE.UTF-8' => [
		// Once a text is known to be in one language, the rest has to be in the same one.
		[ '%A %x', 'Montag 07.05.2019', [ 0, 0, 0, 7, 4, 119 ] ], [ '%A %x', 'Montag 05/07/19', false ],
		[ '%A %x', 'Monday 05/07/19', [ 0, 0, 0, 7, 4, 119 ] ], [ '%A %x', 'Monday 07.05.2019', false ],
		// Short English names of days only count at the end.
		[ '%a %d %b %Y', 'Tue 07 May 2019', false ], [ '%d %b %Y %a', '07 May 2019 Tue', [ 0, 0, 0, 7, 4, 119 ] ]
	],
	// I and i are two letters.
	'tr_TR.UTF-8' => [ [ '%e %B', '7 NISAN', false ], [ '%e %B', '7 NiSAN', [ 0, 0, 0, 7, 3, 0 ] ] ]
];

foreach ( $recordings as $recording ) {
	$locale = $recording['locale'];
	if ( isset( $recording['charset'] ) ) {
		// A few locales don't use UTF-8.  The file does, so convert it back.
		array_walk_recursive( $recording, function ( &$value ) use ( $recording ) {
			if ( is_string( $value ) ) $value = mb_convert_encoding( $value, $recording['charset'], 'UTF-8' );
		} );
	}
	if ( !$useOwnLocales ) RecordedLocaleDate::pretend( $locale, $recording['info'] );
	elseif ( setlocale( LC_ALL, $locale ) === false ) throw new RuntimeException( "$locale is not installed" );

	foreach ( $recording['written'] as $format => $dates ) {
		foreach ( $dates as $i => $date ) {
			$time = $recording['times'][$i];
			expectDate( "$locale writes $format for $time", $date, LocaleDate::strftime( $format, $time ) );
		}
	}
	foreach ( array_merge( $recording['read'], $more[$locale] ?? [] ) as [ $format, $text, $date ] ) {
		$found = LocaleDate::strptime( $text, $format );
		expectDate( "$locale reads $format from '$text'", $date, $found === false ? false : array_values( $found ) );
	}
}

// The rest doesn't depend on the language.
RecordedLocaleDate::forget();
setlocale( LC_ALL, 'C' );
$time = gmmktime( 15, 4, 5, 3, 7, 2021 );
foreach ( [
	'%Y-%m-%d %H:%M:%S' => '2021-03-07 15:04:05', '%-d.%-m.%y' => '7.3.21', '%e|%_m|%3d|%-5d|%05e' => ' 7| 3|007|    7|00007',
	'%I %l %k %p %P' => '03  3 15 PM pm', '%j %U %W %V %G %g %u %w' => '066 10 09 09 2021 21 7 0', '%C%n%t%%' => "20\n\t%",
	'%D %F %R %T' => '03/07/21 2021-03-07 15:04 15:04:05', '%z %Z %s' => '+0000 UTC 1615129445',
	'%^B %#b %^10a %Oy %Ey' => 'MARCH MAR        SUN 21 21', '%q %Q%E %' => '%q %Q%E %', '年%Y' => '年2021', '' => false
] as $format => $expected ) expectDate( "writes $format", $expected, LocaleDate::strftime( $format, $time ) );
expectDate( 'unknown time', false, LocaleDate::strftime( '%Y', 'x' ) );
expectDate( 'time as text', '1970', LocaleDate::strftime( '%Y', '86400' ) );
expectDate( 'before the year 0', '-2 -1', LocaleDate::strftime( '%Y %C', gmmktime( 0, 0, 0, 7, 1, -2 ) ) );

$read = function ( $format, $text ) {
	$found = LocaleDate::strptime( $text, $format );
	return $found === false ? false : gmdate( 'Y-m-d H:i:s', gmmktime( $found['tm_hour'], $found['tm_min'],
		$found['tm_sec'], $found['tm_mon'] + 1, $found['tm_mday'], $found['tm_year'] + 1900 ) );
};
foreach ( [
	[ '%Y-%m-%d', '2021-03-07', '2021-03-07 00:00:00' ], [ '%Y-%m-%d', '2021-3-7 and more', '2021-03-07 00:00:00' ],
	[ '%Y-%m-%d', ' 2021-03-07', '2021-03-07 00:00:00' ], [ '%Y-%m-%d', 'x2021-03-07', false ],
	[ '%e.%m.%Y', '32.5.2021', false ], [ '%e.%m.%Y', '0.5.2021', false ], [ '%Y-%m-%d', '2021-13-07', false ], [ '%Y-%m-%d', '2021-03', false ], [ '%d %B %Y', '45 May 2021', false ],
	[ '%d%m/%Y', '45/2021', '2021-05-04 00:00:00' ], [ '%Y%m%d%H%M%S', '20210307150405', '2021-03-07 15:04:05' ],
	[ '%d %b %y', '7 SEPTEMBER 68', '2068-09-07 00:00:00' ], [ '%d %b %y', '7 sep 69', '1969-09-07 00:00:00' ],
	[ '%B  %d,%Y', "may\n 7,  2021", '2021-05-07 00:00:00' ], [ '%I %p %d.%m.%Y', '12 am 7.3.2021', '2021-03-07 00:00:00' ],
	[ '%I %p %d.%m.%Y', '12 PM 7.3.2021', '2021-03-07 12:00:00' ], [ '%j/%Y', '66/2021', '2021-03-07 00:00:00' ],
	[ '%C%y-%m-%d', '1821-03-07', '1821-03-07 00:00:00' ], [ '%s', '1615129445', '2021-03-07 15:04:05' ],
	[ '%D %z %Z%%', '03/07/21 +01:30 CET%', false ], [ '%D %z %Z', '03/07/21 +01:30 CET', '2021-03-07 00:00:00' ],
	[ '%D %z', '03/07/21 +0160', false ], [ '%A %D', 'Sunday 03/07/21', '2021-03-07 00:00:00' ], [ '%q', '5', false ],
	[ '%Y', '', false ], [ '%Y', '年', false ]
] as [ $format, $text, $expected ] ) expectDate( "reads $format from '$text'", $expected, $read( $format, $text ) );
expectDate( 'only a month', [ 'tm_sec' => 0, 'tm_min' => 0, 'tm_hour' => 0, 'tm_mday' => 0, 'tm_mon' => 4, 'tm_year' => 119 ],
	LocaleDate::strptime( 'May 2019', '%B %Y' ) );
