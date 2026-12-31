<?php

/*
	Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive

	This file is part of IABot's Framework.

	IABot is free software: you can redistribute it and/or modify
	it under the terms of the GNU Affero General Public License as published by
	the Free Software Foundation, either version 3 of the License, or
	(at your option) any later version.

	IABot is distributed in the hope that it will be useful,
	but WITHOUT ANY WARRANTY; without even the implied warranty of
	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
	GNU Affero General Public License for more details.

	You should have received a copy of the GNU Affero General Public License
	along with IABot.  If not, see <https://www.gnu.org/licenses/agpl-3.0.html>.
*/

/**
 * @file
 * LocaleDate object
 * @author    Maximilian Doerr (Cyberpower678)
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
 */

/**
 * LocaleDate class
 *
 * Writes and reads dates in the language of the current locale.  PHP is dropping strftime() and strptime(), which left
 * this to the C library.  The methods here give the same results as those did on the bot's servers (glibc 2.41), also
 * where they look odd, because dates on wikis depend on them.  The names of months and days and the usual formats of a
 * language still come from the C library, through nl_langinfo().
 *
 * Not supported: eras other than the current one, and reading a date from the number of its week.
 *
 * @author    Maximilian Doerr (Cyberpower678)
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
 */
class LocaleDate {

	// What nl_langinfo() has for English.  Dates in English can be read in every language.
	private const ENGLISH = [
		'DAY_'       => [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ],
		'ABDAY_'     => [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ],
		'MON_'       => [
			'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November',
			'December'
		],
		'ABMON_'     => [ 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ],
		'AM_STR'     => 'AM',
		'PM_STR'     => 'PM',
		'D_T_FMT'    => '%a %b %e %H:%M:%S %Y',
		'D_FMT'      => '%m/%d/%y',
		'T_FMT'      => '%H:%M:%S',
		'T_FMT_AMPM' => '%I:%M:%S %p',
		'ERA'        => ''
	];

	// Some languages have other names for months without a day: "styczeń 2019", but "7 stycznia 2019".  nl_langinfo()
	// only has the second kind, so these are the first, in full and then those short ones that differ.  To see them:
	// LC_ALL=pl_PL.UTF-8 locale alt_mon ab_alt_mon
	private const MONTHS_WITHOUT_DAY = [
		'be_BY' => [
			[
				'студзень', 'люты', 'сакавік', 'красавік', 'май', 'чэрвень', 'ліпень', 'жнівень', 'верасень', 'кастрычнік',
				'лістапад', 'снежань'
			], [ 4 => 'май' ]
		],
		'ca_ES' => [
			[
				'gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre',
				'desembre'
			], [ 'gen.', 'febr.', 'març', 'abr.', 'maig', 'juny', 'jul.', 'ag.', 'set.', 'oct.', 'nov.', 'des.' ]
		],
		'cs_CZ' => [
			[
				'leden', 'únor', 'březen', 'duben', 'květen', 'červen', 'červenec', 'srpen', 'září', 'říjen', 'listopad',
				'prosinec'
			], []
		],
		'el_GR' => [
			[
				'Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος',
				'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος'
			], [ 2 => 'Μάρ', 4 => 'Μάι', 5 => 'Ιούν', 6 => 'Ιούλ', 7 => 'Αύγ', 10 => 'Νοέ' ]
		],
		'hr_HR' => [
			[
				'siječanj', 'veljača', 'ožujak', 'travanj', 'svibanj', 'lipanj', 'srpanj', 'kolovoz', 'rujan', 'listopad',
				'studeni', 'prosinac'
			], []
		],
		'lt_LT' => [
			[
				'sausis', 'vasaris', 'kovas', 'balandis', 'gegužė', 'birželis', 'liepa', 'rugpjūtis', 'rugsėjis', 'spalis',
				'lapkritis', 'gruodis'
			], []
		],
		'pl_PL' => [
			[
				'styczeń', 'luty', 'marzec', 'kwiecień', 'maj', 'czerwiec', 'lipiec', 'sierpień', 'wrzesień', 'październik',
				'listopad', 'grudzień'
			], []
		],
		'ru_RU' => [
			[
				'Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь',
				'Декабрь'
			], [ 4 => 'май' ]
		],
		'uk_UA' => [
			[
				'січень', 'лютий', 'березень', 'квітень', 'травень', 'червень', 'липень', 'серпень', 'вересень', 'жовтень',
				'листопад', 'грудень'
			], []
		]
	];

	// Digits for the modifier O.  Persian uses them in its usual formats.
	private const OWN_DIGITS = [ 'fa_IR' => [ '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ] ];

	// Conversions that stand for a format of the language
	private const LANGUAGE_FORMATS = [ 'c' => 'D_T_FMT', 'x' => 'D_FMT', 'X' => 'T_FMT', 'r' => 'T_FMT_AMPM' ];

	// Conversions that stand for the same format in every language
	private const FIXED_FORMATS = [ 'D' => '%m/%d/%y', 'F' => '%Y-%m-%d', 'R' => '%H:%M', 'T' => '%H:%M:%S' ];

	// Writing numbers: what date() has for them, and how many digits they have at least
	private const WRITTEN_NUMBERS = [
		'C' => [ 'Y', 1 ], 'd' => [ 'j', 2 ], 'e' => [ 'j', 2 ], 'g' => [ 'o', 2 ], 'G' => [ 'o', 1 ], 'H' => [ 'G', 2 ],
		'I' => [ 'g', 2 ], 'j' => [ 'z', 3 ], 'k' => [ 'G', 2 ], 'l' => [ 'g', 2 ], 'm' => [ 'n', 2 ], 'M' => [ 'i', 2 ],
		'S' => [ 's', 2 ], 'u' => [ 'N', 1 ], 'U' => [ 'z', 2 ], 'V' => [ 'W', 2 ], 'w' => [ 'w', 1 ], 'W' => [ 'z', 2 ],
		'y' => [ 'Y', 2 ], 'Y' => [ 'Y', 1 ]
	];

	// Reading numbers: the smallest and the largest one, and how many digits they have at most
	private const READ_NUMBERS = [
		'C' => [ 0, 99, 2 ], 'd' => [ 1, 31, 2 ], 'e' => [ 1, 31, 2 ], 'g' => [ 0, 99, 2 ], 'H' => [ 0, 23, 2 ],
		'I' => [ 1, 12, 2 ], 'j' => [ 1, 366, 3 ], 'k' => [ 0, 23, 2 ], 'l' => [ 1, 12, 2 ], 'm' => [ 1, 12, 2 ],
		'M' => [ 0, 59, 2 ], 'S' => [ 0, 61, 2 ], 'u' => [ 1, 7, 1 ], 'U' => [ 0, 53, 2 ], 'V' => [ 0, 53, 2 ],
		'w' => [ 0, 6, 1 ], 'W' => [ 0, 53, 2 ], 'y' => [ 0, 99, 2 ], 'Y' => [ 0, 9999, 4 ]
	];

	// Any number of spaces, tabs and line breaks
	private const SPACES = '[ \t-\r]*';

	// Reading other things that have to be there, but don't tell anything we need
	private const IGNORED = [
		'%' => '%', 'G' => '\d+', 'n' => self::SPACES, 't' => self::SPACES,
		'z' => self::SPACES . '(?:Z|[-+]\d\d(?::?[0-5]\d|(?!:?\d)))', 'Z' => self::SPACES . '[^ \t-\r]*'
	];

	// What the locales used so far have to say about dates, by their names
	protected static $locales = [];

	/**
	 * Write a date, like PHP's strftime()
	 *
	 * @param string $format A format like %Y-%m-%d
	 * @param int $time A unix epoch
	 *
	 * @return string|false The date, or false if nothing comes out
	 */
	public static function strftime( $format, $time ) {
		// Times that aren't known are "x"
		if ( is_string( $time ) && !preg_match( '/^\s*[-+]?\.?\d/', $time ) ) return false;
		$text = self::write( self::getLocale(), $format, (int)$time );

		return $text === "" ? false : $text;
	}

	private static function write( $locale, $format, $time ) {
		return preg_replace_callback( '/%([-_0^#]*)(\d*)([EO]?)(.?)/s', function ( $match ) use ( $locale, $time ) {
			[ $text, $flags, $width, $modifier, $letter ] = $match;
			// How to fill up: with zeros, with spaces (_) or not at all (-).  The last of these flags counts.
			$fill = substr( rtrim( $flags, '^#' ), -1 );
			// Nobody needs more, and a typo must not use up the memory
			$width = min( (int)$width, 1000 );
			if ( $modifier !== "" && strpos( $modifier === "E" ? 'cCxXyY' : 'bBCdegGhHIjklmMSuUVwWy', $letter ) === false ) {
				// Not a conversion, so it stays as it is
				$letter = "";
			}
			if ( isset( self::WRITTEN_NUMBERS[$letter] ) ) {
				[ $source, $digits ] = self::WRITTEN_NUMBERS[$letter];
				$number = (int)date( $source, $time );
				if ( $letter === "y" && $modifier === "E" && $number >= ( $locale['era']['start'] ?? INF ) ) {
					$number += $locale['era']['offset'];
				} elseif ( $letter === "y" || $letter === "g" ) $number = ( $number % 100 + 100 ) % 100;
				elseif ( $letter === "C" ) $number = (int)floor( $number / 100 );
				elseif ( $letter === "j" ) $number++;
				elseif ( $letter === "U" ) $number = intdiv( $number + 7 - date( 'w', $time ), 7 );
				elseif ( $letter === "W" ) $number = intdiv( $number + 8 - date( 'N', $time ), 7 );

				if ( $fill === "" && strpos( 'ekl', $letter ) !== false ) $fill = "_";
				$digits = max( $digits, $width );
				if ( $modifier === "O" && isset( $locale['digits'] ) && $number >= 0 && $number < 100 ) {
					$text = strtr( sprintf( '%02d', $number ), $locale['digits'] );
				} elseif ( $fill === "-" ) $text = (string)$number;
				else $text = sprintf( $fill === "_" ? "%{$digits}d" : "%0{$digits}d", $number );
			} elseif ( isset( self::LANGUAGE_FORMATS[$letter] ) ) {
				$item = self::LANGUAGE_FORMATS[$letter];
				$text = self::write( $locale, $locale[$item] === "" && $letter === "r" ? self::ENGLISH[$item] : $locale[$item], $time );
			} elseif ( isset( self::FIXED_FORMATS[$letter] ) ) {
				$text = self::write( $locale, self::FIXED_FORMATS[$letter], $time );
			} else {
				switch ( $letter ) {
					case "a":
						$text = $locale['ABDAY_'][date( 'w', $time )];
						break;
					case "A":
						$text = $locale['DAY_'][date( 'w', $time )];
						break;
					case "b":
					case "h":
						$text = $locale[$modifier === "O" ? 'ABMON_ without day' : 'ABMON_'][date( 'n', $time ) - 1];
						break;
					case "B":
						$text = $locale[$modifier === "O" ? 'MON_ without day' : 'MON_'][date( 'n', $time ) - 1];
						break;
					case "p":
					case "P":
						$text = $locale[date( 'G', $time ) < 12 ? 'AM_STR' : 'PM_STR'];
						break;
					case "s":
						$text = (string)$time;
						break;
					case "z":
						$text = date( 'O', $time );
						break;
					case "Z":
						$text = date( 'T', $time );
						break;
					case "n":
						$text = "\n";
						break;
					case "t":
						$text = "\t";
						break;
					case "%":
						$text = "%";
				}
			}

			$otherCase = strpos( $flags, "#" ) !== false;
			if ( $letter === "P" || $otherCase && ( $letter === "p" || $letter === "Z" ) ) $text = strtolower( $text );
			elseif ( strpos( $flags, "^" ) !== false || $otherCase && in_array( $letter, [ "a", "A", "b", "B", "h" ], true ) ) {
				$text = strtoupper( $text );
			}

			return str_pad( $text, $width, $fill === "0" ? "0" : " ", STR_PAD_LEFT );
		}, $format
		);
	}

	/**
	 * Read a date, like PHP's strptime()
	 *
	 * @param string $date The text
	 * @param string $format A format like %Y-%m-%d
	 *
	 * @return array|false What mktime() needs, or false if the text doesn't fit the format.  More text may follow.
	 */
	public static function strptime( $date, $format ) {
		// As long as the text doesn't tell whether it's in the locale's own language or in English, both are possible.
		$found = [ 'position' => 0, 'language' => "" ];
		if ( !self::read( self::getLocale(), (string)$date, $format, $found ) ) return false;

		if ( isset( $found['12 hours'], $found['afternoon'] ) && $found['afternoon'] ) $found['tm_hour'] += 12;
		if ( isset( $found['century'] ) ) $found['tm_year'] = $found['century'] * 100 - 1900 + ( $found['short year'] ?? 0 );
		if ( isset( $found['day of year'], $found['tm_year'] ) ) {
			$day = date_create( 'now' )->setDate( $found['tm_year'] + 1900, 1, $found['day of year'] );
			$found += [ 'tm_mon' => $day->format( 'n' ) - 1, 'tm_mday' => (int)$day->format( 'j' ) ];
		}
		$nothing = [ 'tm_sec' => 0, 'tm_min' => 0, 'tm_hour' => 0, 'tm_mday' => 0, 'tm_mon' => 0, 'tm_year' => 0 ];

		return array_replace( $nothing, array_intersect_key( $found, $nothing ) );
	}

	private static function read( $locale, $date, $format, &$found ) {
		preg_match_all( '/%[-_0^#]*\d*([EO]?)(.?)|[ \t-\r]+|[^% \t-\r]+/s', $format, $pieces, PREG_SET_ORDER );
		foreach ( $pieces as $piece ) {
			$modifier = $piece[1] ?? "";
			$letter = $piece[2] ?? null;
			if ( $letter === null ) $pattern = trim( $piece[0], " \t..\r" ) === "" ? self::SPACES : preg_quote( $piece[0], '/' );
			else $pattern = self::IGNORED[$letter] ?? null;
			if ( $modifier !== "" && strpos( $modifier === "E" ? 'cCxXyY' : 'bBdehHImMSUVwWy', $letter ) === false ) return false;

			if ( $pattern !== null ) {
				if ( !preg_match( "/\\G$pattern/", $date, $match, 0, $found['position'] ) ) return false;
				$found['position'] += strlen( $match[0] );
			} elseif ( isset( self::READ_NUMBERS[$letter] ) ) {
				if ( !self::readNumber( $locale, $date, $modifier, $letter, $found ) ) return false;
			} elseif ( isset( self::LANGUAGE_FORMATS[$letter] ) ) {
				if ( !self::readLanguageFormat( $locale, $date, self::LANGUAGE_FORMATS[$letter], $found ) ) return false;
			} elseif ( isset( self::FIXED_FORMATS[$letter] ) ) {
				if ( !self::read( $locale, $date, self::FIXED_FORMATS[$letter], $found ) ) return false;
			} elseif ( $letter === "a" || $letter === "A" ) {
				if ( self::readName( $locale, $date, 'DAY_', $found ) === false ) return false;
			} elseif ( $letter === "b" || $letter === "B" || $letter === "h" ) {
				$found['tm_mon'] = self::readName( $locale, $date, 'MON_', $found );
				if ( $found['tm_mon'] === false ) return false;
			} elseif ( $letter === "p" ) {
				if ( !self::readHalfOfDay( $locale, $date, $found ) ) return false;
			} elseif ( $letter === "s" ) {
				if ( !preg_match( '/\G\d+/', $date, $match, 0, $found['position'] ) ) return false;
				$found['position'] += strlen( $match[0] );
				$found = array_slice( localtime( (int)$match[0], true ), 0, 6 ) + $found;
			} else return false;
		}

		return true;
	}

	private static function readNumber( $locale, $date, $modifier, $letter, &$found ) {
		[ $smallest, $largest, $digits ] = self::READ_NUMBERS[$letter];
		$inEra = $modifier === "E" && $letter === "y" && $found['language'] !== "english" && isset( $locale['era'] );
		if ( $inEra ) [ $smallest, $largest, $digits ] = self::READ_NUMBERS['Y'];
		$number = null;
		if ( $modifier === "O" && $found['language'] !== "english" && isset( $locale['digits'] ) ) {
			if ( preg_match( '/\G(?:' . implode( '|', $locale['digits'] ) . '){2}/', $date, $match, 0, $found['position'] ) ) {
				$number = (int)strtr( $match[0], array_flip( $locale['digits'] ) );
				$found['position'] += strlen( $match[0] );
			} elseif ( $found['language'] === "own" ) return false;
			else $found['language'] = "own";
		}
		if ( $number === null ) {
			$found['position'] += strspn( $date, " \t\n\r\v\f", $found['position'] );
			// Another digit is only read if the number can't get too large by it: 45 is the day 4, and the 5 is left over.
			while ( $digits-- > 0 && $number * 10 <= $largest && ctype_digit( $date[$found['position']] ?? "" ) ) {
				$number = $number * 10 + (int)$date[$found['position']++];
			}
		}
		if ( $number === null || $number < $smallest || $number > $largest ) return false;

		switch ( $letter ) {
			case "C":
				$found['century'] = $number;
				break;
			case "d":
			case "e":
				$found['tm_mday'] = $number;
				break;
			case "H":
			case "k":
				$found['tm_hour'] = $number;
				unset( $found['12 hours'] );
				break;
			case "I":
			case "l":
				$found['tm_hour'] = $number % 12;
				$found['12 hours'] = true;
				break;
			case "j":
				$found['day of year'] = $number;
				break;
			case "m":
				$found['tm_mon'] = $number - 1;
				break;
			case "M":
				$found['tm_min'] = $number;
				break;
			case "S":
				$found['tm_sec'] = $number;
				break;
			case "y":
				if ( $inEra ) {
					$found['tm_year'] = $number - $locale['era']['offset'] - 1900;
					$found['language'] = "own";
				} else {
					$found['tm_year'] = $number < 69 ? $number + 100 : $number;
					$found['short year'] = $number;
				}
				break;
			case "Y":
				$found['tm_year'] = $number - 1900;
				unset( $found['short year'] );
		}

		return true;
	}

	private static function readLanguageFormat( $locale, $date, $item, &$found ) {
		if ( $found['language'] !== "english" ) {
			$attempt = $found;
			if ( $locale[$item] !== "" && self::read( $locale, $date, $locale[$item], $attempt ) ) {
				if ( $attempt['language'] === "" && $locale[$item] !== self::ENGLISH[$item] ) $attempt['language'] = "own";
				$found = $attempt;

				return true;
			}
			if ( $found['language'] === "own" ) return false;
			$found['language'] = "english";
		}

		return self::read( $locale, $date, self::ENGLISH[$item], $found );
	}

	private static function readName( $locale, $date, $list, &$found ) {
		$text = self::toSmallLetters( $locale, substr( $date, $found['position'], 100 ) );
		foreach ( $locale["$list names"][$found['language']] as [ $name, $number, $language, $length ] ) {
			if ( strncmp( $text, $name, strlen( $name ) ) !== 0 ) continue;
			$found['position'] += $length;
			$found['language'] = $language;

			return $number;
		}

		return false;
	}

	private static function readHalfOfDay( $locale, $date, &$found ) {
		foreach ( $found['language'] === "english" ? [ self::ENGLISH ] : [ $locale, self::ENGLISH ] as $source ) {
			foreach ( [ 'AM_STR', 'PM_STR' ] as $item ) {
				// Many languages have no name for it.  Then nothing is what has to be there.
				if ( substr_compare( $date, $source[$item], $found['position'], strlen( $source[$item] ), true ) !== 0 ) continue;
				if ( $source[$item] !== self::ENGLISH[$item] ) $found['language'] = "own";
				$found['position'] += strlen( $source[$item] );
				$found['afternoon'] = $item === 'PM_STR';

				return true;
			}
			$found['language'] = "english";
		}

		return false;
	}

	private static function getLocale() {
		$name = setlocale( LC_TIME, "0" );
		if ( isset( self::$locales[$name] ) ) return self::$locales[$name];

		$info = self::ENGLISH;
		// Windows doesn't have nl_langinfo()
		if ( function_exists( 'nl_langinfo' ) ) foreach ( self::ENGLISH as $item => $english ) {
			if ( !is_array( $english ) ) $info[$item] = nl_langinfo( constant( $item ) );
			else foreach ( $english as $i => $junk ) $info[$item][$i] = nl_langinfo( constant( $item . ( $i + 1 ) ) );
		}

		return self::$locales[$name] = self::prepareLocale( $name, $info );
	}

	protected static function prepareLocale( $name, $info ) {
		$language = substr( $name, 0, 5 );
		// Capital letters that count as equal to small ones.  In Turkish, I and i are two different letters.
		$info['capitals'] = substr( $name, 2, 3 ) === "_TR" ? 'ABCDEFGHJKLMNOPQRSTUVWXYZ' : 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
		[ $full, $short ] = self::MONTHS_WITHOUT_DAY[$language] ?? [ [], [] ];
		$info['MON_ without day'] = $full + $info['MON_'];
		$info['ABMON_ without day'] = $short + $info['ABMON_'];
		if ( isset( self::OWN_DIGITS[$language] ) ) $info['digits'] = self::OWN_DIGITS[$language];
		// For example "+:1:-543/01/01:+*:พ.ศ.:%EC %Ey": the year 1 was -543, which means 543 years before the year 1.
		if ( preg_match( '~^\+:(\d+):(-?\d+)/~', $info['ERA'], $match ) ) {
			$start = $match[2] < 0 ? $match[2] + 1 : (int)$match[2];
			$info['era'] = [ 'start' => $start, 'offset' => $match[1] - $start ];
		}

		foreach ( [ 'DAY_', 'MON_' ] as $list ) foreach ( [ "", "own", "english" ] as $chosen ) {
			// Everything that can be read as a name, its number, the language it tells, and how much of the text it takes up
			$names = [];
			foreach ( self::ENGLISH[$list] as $i => $english ) {
				$englishShort = self::ENGLISH["AB$list"][$i];
				if ( $chosen !== "english" ) {
					$own = [ [ $info[$list][$i], $english ], [ $info["AB$list"][$i], $englishShort ] ];
					if ( $list === 'MON_' ) {
						$own[] = [ $info['MON_ without day'][$i], $english ];
						$own[] = [ $info['ABMON_ without day'][$i], $english ];
					}
					foreach ( $own as [ $text, $sameInEnglish ] ) {
						$names[] = [ $text, $i, $text === $sameInEnglish ? $chosen : "own", strlen( $text ) ];
					}
				}
				if ( $chosen !== "own" ) {
					$names[] = [ $english, $i, "english", strlen( $english ) ];
					// The C library forgets to move on behind the short names of days
					$names[] = [ $englishShort, $i, "english", $list === 'DAY_' ? 0 : strlen( $englishShort ) ];
				}
			}
			// The longest name counts
			usort( $names, function ( $a, $b ) {
				return $b[3] - $a[3];
			} );
			foreach ( $names as $i => [ $text ] ) $names[$i][0] = self::toSmallLetters( $info, $text );
			$info["$list names"][$chosen] = $names;
		}

		return $info;
	}

	private static function toSmallLetters( $locale, $text ) {
		return strtr( $text, $locale['capitals'], strtolower( $locale['capitals'] ) );
	}
}
