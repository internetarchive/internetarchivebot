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

class HTMLLoader {

	public static $incompleteLanguage = false;
	protected $template;
	protected $i18n;
	protected $defaulti18n;
	protected $afterLoadedElements = [];
	protected $langCode = "";

	// Seconds until missing or untranslated names are asked for again
	private const NAME_CHECK_PERIOD = 86400;

	// Lists that have such names, with the interface languages they were needed in.  See refreshNames().
	private static $namesToCheck = [];

	public function __construct( $template, $langCode, $templatePath = false, $i18nPath = false ) {
		global $accessibleWikis;

		if ( $templatePath === false ) {
			if ( file_exists( __DIR__ . "/../Templates/" . $template . ".html" ) ) {
				$this->template = file_get_contents( __DIR__ . "/../Templates/" . $template . ".html" );
			} else {
				$this->template = $template;
			}
		} else {
			if ( file_exists( $templatePath . $template . ".html" ) ) {
				$this->template = file_get_contents( $templatePath . $template . ".html" );
			} else {
				echo "Template file $template.html cannot be found.  Tried to load \"$templatePath$template.html\"";
				exit( 50 );
			}
		}
		// Language codes are used in a file path, so only allow plain codes like "en" or "pt-br".
		if ( !is_string( $langCode ) || !preg_match( '/\A[A-Za-z0-9_\-]+\z/', $langCode ) ) $langCode = 'en';
		if ( $i18nPath === false ) {
			if ( file_exists( __DIR__ . "/../i18n/" . $langCode . ".json" ) ) {
				$this->i18n = file_get_contents( __DIR__ . "/../i18n/" . $langCode . ".json" );
			} else {
				$this->i18n = file_get_contents( __DIR__ . "/../i18n/en.json" );
				$this->loadLangErrorBox( $langCode );
				$langCode = 'en';
			}
			$this->defaulti18n = file_get_contents( __DIR__ . "/../i18n/en.json" );
		} else {
			if ( file_exists( $i18nPath . $langCode . ".json" ) ) {
				$this->i18n = file_get_contents( $i18nPath . $langCode . ".json" );
			} else {
				echo "i18n file $langCode.json cannot be found.  Tried to load \"$i18nPath$langCode.json\"";
				exit( 50 );
			}
			$this->defaulti18n = file_get_contents( $i18nPath . "en.json" );
		}

		$this->langCode = $langCode;

		$this->i18n = json_decode( $this->i18n, true );

		$this->defaulti18n = json_decode( $this->defaulti18n, true );

		$this->assignElement( "languagecode", $langCode );

		$languageUtil = Wikimedia\LanguageData\LanguageUtil::get();
		$langDir = $languageUtil->getDir( $langCode );

		$this->assignElement( "languagedir", $langDir );

		if ( defined( 'VERSION' ) ) $this->assignAfterElement( "botversion", VERSION );
		if ( defined( 'CHECKIFDEADVERSION' ) ) $this->assignAfterElement( "cidversion", CHECKIFDEADVERSION );
		$this->assignAfterElement( "rooturl", ROOTURL );
		if ( defined( 'WIKIPEDIA' ) ) $this->assignAfterElement( "wikiroot", $accessibleWikis[WIKIPEDIA]['rooturl'] );
	}

	public function loadLangErrorBox( $langcode, $incomplete = false ) {
		if ( $incomplete === false ) $elementText = "<div class=\"alert alert-warning\" role=\"alert\" aria-live=\"assertive\">
        <strong>{{{languageunavailableheader}}}:</strong> {{{languageunavailablemessage}}}
      </div>";
		else $elementText = "<div class=\"alert alert-warning\" role=\"alert\" aria-live=\"assertive\">
        <strong>{{{incompletetranslationheader}}}:</strong> {{{incompletetranslationmessage}}}
      </div>";
		$this->template = str_replace( "{{languagemessage}}", $elementText, $this->template );
	}

	public function assignElement( $element, $value ) {
		$this->template = str_replace( "{{{{" . $element . "}}}}", $value, $this->template );
	}

	public function assignAfterElement( $element, $value ) {
		$this->afterLoadedElements[$element] = $value;
	}

	// Escape a value for HTML.  Unlike plain htmlspecialchars(), this also encodes { and }, because finalize() expands
	// {{{message}}} placeholders anywhere in the page, including inside values that were inserted earlier.
	public static function escapeHTML( $value, $flags = ENT_QUOTES | ENT_SUBSTITUTE, $encoding = 'UTF-8' ) {
		return str_replace( [ '{', '}' ], [ '&#123;', '&#125;' ],
		                    htmlspecialchars( (string)$value, $flags | ENT_QUOTES, $encoding )
		);
	}

	public static function escapeExternalLabel( $label ) {
		$label = html_entity_decode( (string)$label, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return self::escapeHTML( $label, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
	}

	// Escape a URL for an href attribute.  Anything with a scheme other than http, https or ftp, such as javascript:,
	// is replaced with '#', so clicking the link can't run code.
	public static function escapeURLAttribute( $url ) {
		$url = (string)$url;
		// Browsers ignore control characters and spaces in a scheme, so drop them before checking it.
		$test = preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $test, $match ) &&
		    !in_array( strtolower( $match[1] ), [ 'http', 'https', 'ftp' ], true ) ) {
			$url = '#';
		}

		return self::escapeHTML( $url );
	}

	public static function escapeExternalLabels( $labels ) {
		if ( !is_array( $labels ) ) return [];
		foreach ( $labels as $key => $label ) {
			$labels[$key] = self::escapeExternalLabel( $label );
		}

		return $labels;
	}

	public function loadLockoutWarning( $langcode ) {
		$elementText = "<div class=\"alert alert-warning\" role=\"alert\" aria-live=\"assertive\">
        <strong>{{{lockoutWarningHeader}}}:</strong> {{{lockoutWarning}}}
      </div>";
		$this->template = str_replace( "{{{{lockoutWarning}}}}", $elementText, $this->template );
	}

	public function loadMissingWikiError( $langcode ) {
		global $farmgroup;
		$wikis = DB::getConfiguration( "global", "wiki-languages", $this->langCode );
		$wikiName = self::escapeExternalLabel( $wikis[$farmgroup . WIKIPEDIA . 'name'] ?? WIKIPEDIA );
		$elementText = "<div class=\"alert alert-danger\" role=\"alert\" aria-live=\"assertive\">
        <strong>{{{wiki404errorheader}}}:</strong> {{{wiki404error}}}: $wikiName
      </div>";
		$this->template = str_replace( "{{{{wiki404}}}}", $elementText, $this->template );
	}

	public function loadDebugWarning( $langcode ) {
		$elementText = "<div class=\"alert alert-warning\" role=\"alert\" aria-live=\"assertive\">
        <strong>{{{debugwarningheader}}}:</strong> {{{debugwarningmessage}}}
      </div>";
		$this->template = str_replace( "{{{{debugmessage}}}}", $elementText, $this->template );
	}

	public function setUserMenuElement( $lang, $user = false, $id = false ) {
		global $accessibleWikis, $languages, $oauthObject;
		$elementText = "";
		$returnTo = htmlspecialchars( urlencode( "https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'] ), ENT_QUOTES );
		if ( $user === false ) {
			$elementText = "<li class=\"dropdown\" id=\"usermenudropdown\" onclick=\"openUserMenu()\" onmouseover=\"openUserMenu()\" onmouseout=\"closeUserMenu()\">
						<a href=\"#\" class=\"dropdown-toggle\" role=\"button\"
						   aria-haspopup=\"true\"
						   aria-expanded=\"false\"
						   id=\"usermenudropdowna\"><strong>{{{notloggedin}}}</strong> <span class=\"caret\"></span></a>
						<ul class=\"dropdown-menu\">
							<li><a href=\"oauthcallback.php?action=login&wiki=" . WIKIPEDIA . "&returnto=" . $returnTo;
			if ( defined( 'GUIFULLAUTH' ) ) $elementText .= "&fullauth=1";
			$elementText .= "\"><span class=\"glyphicon glyphicon-log-in\"></span> {{{loginbutton}}}</a></li>
						</ul>";
		} else {
			$elementText = "<li class=\"dropdown\" id=\"usermenudropdown\" onclick=\"openUserMenu()\" onmouseover=\"openUserMenu()\" onmouseout=\"closeUserMenu()\">
						<a href=\"#\" class=\"dropdown-toggle\" role=\"button\"
						   aria-haspopup=\"true\"
						   aria-expanded=\"false\"
						   id=\"usermenudropdowna\"><span class=\"glyphicon glyphicon-user\"></span> <strong>$user</strong> <span class=\"caret\"></span></a>
						<ul class=\"dropdown-menu\">
							<li><a href=\"index.php?page=user&id=" . $id . "&wiki=" . WIKIPEDIA . "\"><span class=\"glyphicon glyphicon-list-alt\"></span> {{{usermebutton}}}</a></li>
							<li><a href=\"index.php?page=userpreferences\"><span class=\"glyphicon glyphicon-wrench\"></span> {{{userpreferences}}}</a></li>
							<li><a href=\"oauthcallback.php?action=logout&token=" .
			               ( is_object( $oauthObject ) ? urlencode( (string)$oauthObject->getCSRFToken() ) : '' ) .
			               "&returnto=" . $returnTo . "\"><span class=\"glyphicon glyphicon-log-out\"></span> {{{logoutbutton}}}</a></li>
							<li role=\"separator\" class=\"divider\"></li>
	                            <li class=\"dropdown-header\"><span class=\"glyphicon glyphicon-globe\" aria-hidden=\"true\"></span> {{{selectwiki}}}</li>
								<li class=\"dropdown\" id=\"userwikidropdown\" onclick=\"toggleWikiMenu()\"><a href=\"#\" class=\"dropdown-toggle\" role=\"button\"
								   aria-haspopup=\"true\"
								   aria-expanded=\"false\"
								   id=\"userwikidropdowna\">{{{" . $accessibleWikis[WIKIPEDIA]['i18nsourcename'] .
			               WIKIPEDIA . "name}}} <span class=\"caret\"></a>
		                                <ul class=\"dropdown-menu scrollable-menu\">
		                                    <li class=\"wiki-menu-search\"><input class=\"form-control\" type=\"search\" placeholder=\"{{{search}}}\" aria-label=\"{{{search}}}\"></li>\n";
			unset( $accessibleWikis[WIKIPEDIA] );
			foreach ( $accessibleWikis as $wiki => $info ) {
				if ( isset( $info['disabled'] ) ) continue;
				$urlbuilder = $_GET;
				unset( $urlbuilder['action'], $urlbuilder['token'], $urlbuilder['checksum'] );
				$urlbuilder['wiki'] = $wiki;
				$elementText .= "<li data-wiki-id=\"" . htmlspecialchars( $wiki, ENT_QUOTES ) . "\"><a href=\"index.php?" . http_build_query( $urlbuilder ) . "\">{{{" .
				                $accessibleWikis[$wiki]['i18nsourcename'] . $wiki . "name}}}</a></li>\n";
			}
			$elementText .= "                                </ul>
							</li>
					<li role=\"separator\" class=\"divider\"></li>
	                            <li class=\"dropdown-header\"><span class=\"glyphicon glyphicon-globe\" aria-hidden=\"true\"></span> {{{selectlang}}}</li>
								<li class=\"dropdown\" id=\"userlangdropdown\" onclick=\"toggleLangMenu()\"><a href=\"#\" class=\"dropdown-toggle\" role=\"button\"
								   aria-haspopup=\"true\"
								   aria-expanded=\"false\"
								   id=\"userlangdropdowna\">" . $languages[$lang] . " <span class=\"caret\"></a>
	                                <ul class=\"dropdown-menu scrollable-menu\">\n";
			$tmp = $languages;
			unset( $tmp[$lang] );
			foreach ( $tmp as $langCode => $langName ) {
				$urlbuilder = $_GET;
				unset( $urlbuilder['action'], $urlbuilder['token'], $urlbuilder['checksum'] );
				$urlbuilder['lang'] = $langCode;
				$elementText .= "<li><a href=\"index.php?" . http_build_query( $urlbuilder ) . "\">" .
				                $langName . "</a></li>\n";
			}
			$elementText .= "                                </ul>
							</li>
				</ul>";
		}

		$this->template = str_replace( "{{{{usermenuitem}}}}", $elementText, $this->template );
	}

	public function setMaintenanceMessage( $maintenance = false ) {
		if ( $maintenance === true ) {
			$elementText = "		<div class=\"alert alert-info\" role=\"alert\" aria-live=\"assertive\">
			<p style=\"text-align: center;\">
				{{{maintenancesentence1}}}
				<br>
				<div class=\"progress\">
					<div id=\"progressbarmaintenance\" class=\"progress-bar progress-bar-striped progress-bar-success active\" role=\"progressbar\" aria-valuenow=\"0\" aria-valuemin=\"0\" aria-valuemax=\"100\" style=\"width: 0%\">
						<span id=\"progressbarmaintenancetext\">--/-- (--%)</span>
					</div>
				</div>
				{{{eta}}}:
				<span id=\"maintenanceeta\">
					---
				</span>
			</p>
		</div>";
		} else {
			$elementText = "		<div class=\"alert alert-warning\" role=\"alert\" aria-live=\"assertive\">
			 <strong>{{{interacedisabled}}}:</strong> {{{interacedisableddescription}}}
      </div>";
		}
		$this->template = str_replace( "{{{{maintenancefield}}}}", $elementText, $this->template );
		$this->template = str_replace( "{{{{onloadfunction}}}}", "loadInterface()", $this->template );
	}

	public function disableLockOutOverride() {
		$this->template = str_replace( "{{{{accessoverride}}}}", "none", $this->template );
	}

	public function setMessageBox( $boxType = "info", $headline = "", $text = "" ) {
		$elementText = "<div class=\"alert alert-$boxType\" role=\"alert\" aria-live=\"assertive\">
        <strong>$headline:</strong> $text
      </div>";
		$this->template = str_replace( "{{{{messages}}}}", $elementText, $this->template );
	}

	public function finalize() {
		$this->template = preg_replace( '/\{\{\{\{.*?\}\}\}\}/i', "", $this->template );

		if ( self::$incompleteLanguage === true ) $this->loadLangErrorBox( $this->langCode, true );
		else $this->template = str_replace( "{{languagemessage}}", "", $this->template );

		preg_match_all( '/\{\{\{(.*?)\}\}\}/i', $this->template, $i18nElements );

		foreach ( $i18nElements[1] as $element ) {
			if ( isset( $this->i18n[$element] ) ) {
				$this->template = str_replace( "{{{" . $element . "}}}",
				                               $this->i18n[$element],
				                               $this->template
				);
			} elseif ( isset( $this->defaulti18n[$element] ) ) {
				$this->template = str_replace( "{{{" . $element . "}}}",
				                               $this->defaulti18n[$element],
				                               $this->template
				);
				self::$incompleteLanguage = true;
			} else $this->template =
				str_replace( "{{{" . $element . "}}}", "MISSING i18n ELEMENT ($element)", $this->template );
		}

		foreach ( $this->afterLoadedElements as $element => $content ) {
			$this->template = str_replace( "{{" . $element . "}}", $content, $this->template );
		}

		$this->template = str_replace( "‡lang", $this->langCode, $this->template );
	}

	public function getLoadedTemplate() {
		return $this->template;
	}

	/**
	 * Load the names of all languages into $languages, in the interface's language
	 */
	public function loadLanguages() {
		global $languages;

		if ( !is_array( $languages ) ) $languages = [];
		$englishNames = $this->langCode == "en" ? [] : DB::getConfiguration( "global", "languages", "en" );

		foreach ( self::getLanguageCodes( $this->langCode ) as $code ) {
			$name = self::validLanguageName( $languages, $code );
			$englishName = self::validLanguageName( $englishNames, $code );
			if ( $name === null || $name === $englishName ) self::$namesToCheck['languages'][$this->langCode] = true;
			$languages[$code] = $name ?? $englishName ?? $code;
		}
		ksort( $languages );
		$languages = self::escapeExternalLabels( $languages );

		return true;
	}

	/**
	 * Load the names of all wikis, in the interface's language
	 */
	public function loadWikisi18n() {
		global $accessibleWikis;

		$names = DB::getConfiguration( "global", "wiki-languages", $this->langCode );
		if ( !is_array( $names ) ) $names = [];
		$englishNames = $this->langCode == "en" ? [] : DB::getConfiguration( "global", "wiki-languages", "en" );

		foreach ( $accessibleWikis as $wiki => $data ) {
			$key = $data['i18nsourcename'] . $wiki . 'name';
			$name = $names[$key] ?? null;
			$englishName = $englishNames[$key] ?? null;
			if ( !isset( $data['disabled'] ) && ( $name === null || $name === $englishName ) ) {
				self::$namesToCheck['wiki-languages'][$this->langCode] = true;
			}
			$names[$key] = $name ?? $englishName ?? $wiki;
		}

		if ( is_array( $this->i18n ) ) $this->i18n = self::escapeExternalLabels( $names ) + $this->i18n;

		return true;
	}

	/**
	 * Ask the wikis for names that are missing or not translated yet.  Call this at the very end of a page view.
	 *
	 * The visitor has the whole page by then, so nobody waits for the wikis, no matter how slow they are.  Each list is
	 * checked at most once a day per language.  Names without a usable answer stay as they are until the next check.
	 */
	public static function refreshNames() {
		if ( !self::$namesToCheck ) return;
		// Save the session before the page is complete, or the visitor's next click could still find the old one.
		session_write_close();
		if ( function_exists( 'fastcgi_finish_request' ) ) fastcgi_finish_request();

		foreach ( self::$namesToCheck as $list => $langCodes ) {
			foreach ( array_keys( $langCodes ) as $langCode ) {
				$lastCheck = DB::getConfiguration( "global", "$list-lastcheck", $langCode );
				if ( is_int( $lastCheck ) && time() - $lastCheck < self::NAME_CHECK_PERIOD ) continue;
				// Save the time before asking, so page views in the meantime don't ask as well.
				DB::setConfiguration( "global", "$list-lastcheck", $langCode, time() );

				$oldNames = DB::getConfiguration( "global", $list, $langCode );
				if ( !is_array( $oldNames ) ) $oldNames = [];
				if ( $list == 'languages' ) $names = self::fetchLanguageNames( $langCode );
				else $names = self::fetchWikiNames( $langCode );
				$names += $oldNames;
				ksort( $names );
				if ( $names != $oldNames ) DB::setConfiguration( "global", $list, $langCode, $names );
			}
		}
		self::$namesToCheck = [];
	}

	private static function getLanguageCodes( $langCode ) {
		global $accessibleWikis;

		$codes = [ $langCode => true ];
		foreach ( $accessibleWikis as $data ) $codes[$data['language']] = true;
		foreach ( glob( __DIR__ . '/../i18n/*.json' ) as $file ) {
			if ( basename( $file ) != "qqq.json" ) $codes[basename( $file, '.json' )] = true;
		}

		return array_keys( $codes );
	}

	// Wikis with language conversion can change the code in front of a name, so a name without it isn't usable.
	private static function validLanguageName( $names, $code ) {
		return isset( $names[$code] ) && strpos( $names[$code], "$code - " ) === 0 ? $names[$code] : null;
	}

	private static function fetchLanguageNames( $langCode ) {
		global $accessibleWikis;

		$wikitext = [];
		foreach ( self::getLanguageCodes( $langCode ) as $code ) {
			$wikitext[$code] = "$code - {{#language:$code|$langCode}}";
		}

		return self::fetchNames( $accessibleWikis[WIKIPEDIA]['i18nsource'], $wikitext, $langCode );
	}

	private static function fetchWikiNames( $langCode ) {
		global $accessibleWikis;

		$sources = $wikitext = $names = [];
		foreach ( $accessibleWikis as $wiki => $data ) {
			if ( isset( $data['disabled'] ) ) continue;
			$sources[$data['i18nsourcename']] = $data['i18nsource'];
			$wikitext[$data['i18nsourcename']][$wiki] = "$wiki - {{int:Project-localized-name-$wiki}}";
		}
		foreach ( $sources as $source => $url ) {
			foreach ( self::fetchNames( $url, $wikitext[$source], $langCode ) as $wiki => $name ) {
				// This is what a wiki shows for a message it doesn't have.
				if ( $name == "$wiki - ⧼Project-localized-name-{$wiki}⧽" ) $name = $wiki;
				$names[$source . $wiki . 'name'] = $name;
			}
		}

		return $names;
	}

	/**
	 * Let a wiki translate a list of names
	 *
	 * @param string $url The wiki's API
	 * @param string[] $wikitext One line for each name, by ID.  Every line has to start with the ID and " - ".
	 * @param string $langCode Language to translate the names to
	 *
	 * @return string[] The translated lines by ID, without the ones that didn't get a usable answer
	 */
	private static function fetchNames( $url, $wikitext, $langCode ) {
		$answer = json_decode( (string)static::postToWiki( $url, [
			"action"             => "parse",
			"format"             => "json",
			"text"               => implode( "\n", $wikitext ),
			"prop"               => "text",
			"disablelimitreport" => 1,
			"disableeditsection" => 1,
			"disabletoc"         => 1,
			"contentformat"      => "text/x-wiki",
			"contentmodel"       => "wikitext",
			"uselang"            => $langCode
		] ), true );
		$html = $answer['parse']['text']['*'] ?? null;
		if ( !is_string( $html ) || !preg_match( '/<p>(.*?)<\/p>/si', $html, $match ) ) return [];

		$names = [];
		foreach ( explode( "\n", $match[1] ) as $line ) {
			$parts = explode( " - ", trim( $line ), 2 );
			if ( isset( $parts[1] ) && isset( $wikitext[$parts[0]] ) ) $names[$parts[0]] = trim( $line );
		}

		return $names;
	}

	protected static function postToWiki( $url, $post ) {
		$ch = curl_init();
		curl_setopt( $ch, CURLOPT_USERAGENT, USERAGENT );
		curl_setopt( $ch, CURLOPT_ENCODING, 'gzip' );
		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
		curl_setopt( $ch, CURLOPT_TIMEOUT, 30 );
		curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 10 );
		curl_setopt( $ch, CURLOPT_URL, $url );
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $post );
		$data = curl_exec( $ch );
		curl_close( $ch );

		return $data;
	}
}
