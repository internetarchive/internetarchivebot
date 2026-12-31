<?php

use Wikimedia\DeadlinkChecker\CheckIfDead;

function getLogText( $logEntry ) {
	global $userObject, $userCache;
	$dateFormats = DB::getConfiguration( WIKIPEDIA, "wikiconfig", "dateformat" );
	$logTemplate = DataGenerator::strftime( '%H:%M, ' . $dateFormats['syntax']['@default']['format'],
			strtotime( $logEntry['log_timestamp'] )
		) . " " .
		( !isset( $userCache[$logEntry['log_user']]['user_name'] ) ||
		isset( $userCache[$logEntry['log_user']]['missing_local'] ) ? "" :
			"<a href=\"index.php?page=user&id=" . $userCache[$logEntry['log_user']]['user_id'] . "\">" ) .
		( isset( $userCache[$logEntry['log_user']]['user_name'] ) ?
			$userCache[$logEntry['log_user']]['user_name'] : "{{{unknownuser}}}" ) .
		( !isset( $userCache[$logEntry['log_user']]['user_name'] ) ||
		isset( $userCache[$logEntry['log_user']]['missing_local'] ) ? "" : "</a>" );
	if ( $logEntry['locale'] != WIKIPEDIA ) $logTemplate .= "<small>({$logEntry['locale']})</small>";
	$logTemplate .= " {{{" . $logEntry['log_type'] . $logEntry['log_action'] . "}}}";
	if ( !empty( $logEntry['log_reason'] ) ) {
		$logTemplate .= " <i>(" . HTMLLoader::escapeHTML( $logEntry['log_reason'] ) . ")</i>";
	}
	$logText = new HTMLLoader( $logTemplate, $userObject->getLanguage() );
	$logText->assignAfterElement( "urlmetaobject",
		"<a href=\"{{metalogobject}}\">{{htmllogobjecttext}}</a><sup>(<a href=\"{{htmllogobjecthref}}\"><span class=\"glyphicon glyphicon-link\" aria-hidden=\"true\"></span></a>)</sup>"
	);
	$logText->assignAfterElement( "metalogobject",
		"index.php?page=manageurlsingle&url=" . urlencode( (string)$logEntry['log_object_text'] )
	);
	if ( $logEntry['log_type'] == "permissionchange" || $logEntry['log_type'] == "block" ) {
		$logText->assignAfterElement( "targetusername", $userCache[$logEntry['log_object']]['user_name'] );
		$logText->assignAfterElement( "targetuserid", $userCache[$logEntry['log_object']]['user_id'] );
	}
	if ( $logEntry['log_type'] == "permissionchange" ) {
		$logTo = unserialize( $logEntry['log_to'], [ 'allowed_classes' => false ] );
		$logFrom = unserialize( $logEntry['log_from'], [ 'allowed_classes' => false ] );
		$added = array_diff( $logTo, $logFrom );
		$removed = array_diff( $logFrom, $logTo );
		$logText->assignAfterElement( "logfrom", implode( ", ", $added ) );
		$logText->assignAfterElement( "logto", implode( ", ", $removed ) );
	} elseif ( $logEntry['log_action'] == "changestate" ) {
		switch ( $logEntry['log_from'] ) {
			case 0:
				$logText->assignAfterElement( "logfrom", "{{{dead}}}" );
				break;
			case 1:
			case 2:
				$logText->assignAfterElement( "logfrom", "{{{dying}}}" );
				break;
			case 3:
				$logText->assignAfterElement( "logfrom", "{{{alive}}}" );
				break;
			case 4:
				$logText->assignAfterElement( "logfrom", "{{{unknown}}}" );
				break;
			case 5:
				$logText->assignAfterElement( "logfrom", "{{{paywall}}}" );
				break;
			case 6:
				$logText->assignAfterElement( "logfrom", "{{{blacklisted}}}" );
				break;
			case 7:
				$logText->assignAfterElement( "logfrom", "{{{whitelisted}}}" );
				break;
			default:
				$logText->assignAfterElement( "logfrom", "{{{unknown}}}" );
				break;
		}
		switch ( $logEntry['log_to'] ) {
			case 0:
				$logText->assignAfterElement( "logto", "{{{dead}}}" );
				break;
			case 1:
			case 2:
				$logText->assignAfterElement( "logto", "{{{dying}}}" );
				break;
			case 3:
				$logText->assignAfterElement( "logto", "{{{alive}}}" );
				break;
			case 4:
				$logText->assignAfterElement( "logto", "{{{unknown}}}" );
				break;
			case 5:
				$logText->assignAfterElement( "logto", "{{{paywall}}}" );
				break;
			case 6:
				$logText->assignAfterElement( "logto", "{{{blacklisted}}}" );
				break;
			case 7:
				$logText->assignAfterElement( "logto", "{{{whitelisted}}}" );
				break;
			default:
				$logText->assignAfterElement( "logto", "{{{unknown}}}" );
				break;
		}
	} elseif ( $logEntry['log_action'] == "changeglobalstate" ) {
		switch ( $logEntry['log_from'] ) {
			case 0:
				$logText->assignAfterElement( "logfrom", "{{{none}}}" );
				break;
			case 1:
				$logText->assignAfterElement( "logfrom", "{{{paywall}}}" );
				break;
			case 2:
				$logText->assignAfterElement( "logfrom", "{{{blacklisted}}}" );
				break;
			case 3:
				$logText->assignAfterElement( "logfrom", "{{{whitelisted}}}" );
				break;
			default:
				$logText->assignAfterElement( "logfrom", "{{{unknown}}}" );
				break;
		}
		switch ( $logEntry['log_to'] ) {
			case 0:
				$logText->assignAfterElement( "logto", "{{{none}}}" );
				break;
			case 1:
				$logText->assignAfterElement( "logto", "{{{paywall}}}" );
				break;
			case 2:
				$logText->assignAfterElement( "logto", "{{{blacklisted}}}" );
				break;
			case 3:
				$logText->assignAfterElement( "logto", "{{{whitelisted}}}" );
				break;
			default:
				$logText->assignAfterElement( "logto", "{{{unknown}}}" );
				break;
		}
	} elseif ( $logEntry['log_action'] == "changeaccess" ) {
		$logText->assignAfterElement( "logfrom", DataGenerator::strftime( $dateFormats['syntax']['@default']['format'],
			$logEntry['log_from']
		)
		);
		$logText->assignAfterElement( "logto", DataGenerator::strftime( $dateFormats['syntax']['@default']['format'],
			$logEntry['log_to']
		)
		);
	} else {
		$logText->assignAfterElement( "logfrom",
			( is_null( $logEntry['log_from'] ) ? "{{{none}}}" : $logEntry['log_from'] )
		);
		$logText->assignAfterElement( "logto", ( is_null( $logEntry['log_to'] ) ? "{{{none}}}" : $logEntry['log_to'] )
		);
		// Archive URL changes link to both URLs, so make sure neither can be a javascript: link.
		$escapeLogValue = $logEntry['log_action'] == "changearchive" ? 'HTMLLoader::escapeURLAttribute' :
			'HTMLLoader::escapeHTML';
		$logText->assignAfterElement( "htmllogfrom",
			( is_null( $logEntry['log_from'] ) ? "{{{none}}}" : $escapeLogValue( $logEntry['log_from'] ) )
		);
		$logText->assignAfterElement( "htmllogto",
			( is_null( $logEntry['log_to'] ) ? "{{{none}}}" : $escapeLogValue( $logEntry['log_to'] ) )
		);
	}
	$logText->assignAfterElement( "logobject", $logEntry['log_object'] );
	$logText->assignAfterElement( "logobjecttext", $logEntry['log_object_text'] );
	// False positive reports link to the URL itself, so make sure it can't be a javascript: link.
	if ( $logEntry['log_type'] == "fpreport" ) {
		$logText->assignAfterElement( "htmllogobjecttext",
			HTMLLoader::escapeURLAttribute( $logEntry['log_object_text'] )
		);
	} else {
		$logText->assignAfterElement( "htmllogobjecttext", HTMLLoader::escapeHTML( $logEntry['log_object_text'] ) );
	}
	$logText->assignAfterElement( "htmllogobjecthref", HTMLLoader::escapeURLAttribute( $logEntry['log_object_text'] ) );
	$logText->finalize();

	return $logText->getLoadedTemplate();
}

function loadLogUsers( $logEntries ) {
	global $userCache, $dbObject;
	$toFetch = [];
	foreach ( $logEntries as $logEntry ) {
		if ( !isset( $userCache[$logEntry['log_user']] ) && !in_array( $logEntry['log_user'], $toFetch ) ) {
			$toFetch[] = $logEntry['log_user'];
		}
		if ( $logEntry['log_type'] == "permissionchange" || $logEntry['log_type'] == "block" ) {
			if ( !isset( $userCache[$logEntry['log_object']] ) ) {
				$toFetch[] = $logEntry['log_object'];
			}
		}
	}
	if ( !empty( $toFetch ) ) {
		$res =
			$dbObject->queryDB( "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user WHERE `user_link_id` IN (" .
				implode( ", ", $toFetch ) . ") AND `wiki` = '" . WIKIPEDIA . "';"
			);
		if ( $res ) while ( $result = $res->fetch_assoc() ) {
			$userCache[$result['user_link_id']] = $result;
		}
	}
	$toFetch = [];
	foreach ( $logEntries as $logEntry ) {
		if ( !isset( $userCache[$logEntry['log_user']] ) ) {
			$toFetch[] = $logEntry['log_user'];
		}
		if ( $logEntry['log_type'] == "permissionchange" || $logEntry['log_type'] == "block" ) {
			if ( !isset( $userCache[$logEntry['log_object']] ) ) {
				$toFetch[] = $logEntry['log_object'];
			}
		}
	}
	if ( !empty( $toFetch ) ) {
		$res = $dbObject->queryDB( "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user WHERE `user_link_id` IN (" .
			implode( ", ", $toFetch ) . ")"
		);
		while ( $result = $res->fetch_assoc() ) {
			$userCache[$result['user_link_id']] = $result;
			$userCache[$result['user_link_id']]['missing_local'] = true;
		}
	}
}

function loadConstructionPage() {
	global $mainHTML, $userObject;
	$bodyHTML = new HTMLLoader( "construction", $userObject->getLanguage() );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{underconstruction}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function load404Page() {
	global $mainHTML, $userObject;
	$bodyHTML = new HTMLLoader( "404", $userObject->getLanguage() );
	header( "HTTP/2 404 Not Found", true, 404 );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{404}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function load404UserPage() {
	global $mainHTML, $userObject;
	$bodyHTML = new HTMLLoader( "404User", $userObject->getLanguage() );
	header( "HTTP/2 404 Not Found", true, 404 );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{404User}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadHomePage() {
	global $mainHTML, $userObject;
	$bodyHTML = new HTMLLoader( "home", $userObject->getLanguage() );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{startpagelabel}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadDisabledInterface() {
	global $mainHTML, $userObject;
	$bodyHTML = new HTMLLoader( "homedisabled", $userObject->getLanguage() );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{interacedisabled}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadMaintenanceProgress() {
	global $mainHTML, $userObject;
	$bodyHTML = new HTMLLoader( "MaintenanceProgress", $userObject->getLanguage() );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{maintenanceheader}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadLoginNeededPage() {
	global $mainHTML, $userObject;
	$bodyHTML = new HTMLLoader( "loginneeded", $userObject->getLanguage() );
	header( "HTTP/2 401 Unauthorized", true, 401 );
	$url = urlencode( "https://" . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'] );
	if ( defined( 'GUIFULLAUTH' ) ) $url .= "&fullauth=1";
	$bodyHTML->assignAfterElement( "returnto", $url );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{loginrequired}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadUserPreferences() {
	global $mainHTML, $userObject, $accessibleWikis, $languages;
	$bodyHTML = new HTMLLoader( "userpreferences", $userObject->getLanguage() );
	$bodyHTML->loadWikisi18n();
	if ( $userObject->hasEmail() ) {
		$mainHTML->assignAfterElement( "useremailconfirmed", $userObject->getEmail() );
	} else {
		$mainHTML->assignAfterElement( "useremailconfirmed", "" );
	}
	$mainHTML->assignAfterElement( "useremail", $userObject->getEmail() );
	if ( $userObject->getEmailNewFPReport() ) $bodyHTML->assignElement( "user_email_fpreport", "checked=\"checked\"" );
	if ( !$userObject->validatePermission( "viewfpreviewpage" ) ) {
		$bodyHTML->assignElement( "fpreporterdisabled",
			"disabled=\"disabled\""
		);
	}
	if ( $userObject->getEmailBlockStatus() ) {
		$bodyHTML->assignElement( "user_email_blockstatus", "checked=\"checked\""
		);
	}
	if ( $userObject->getEmailPermissionsStatus() ) {
		$bodyHTML->assignElement( "user_email_permissions",
			"checked=\"checked\""
		);
	}
	if ( $userObject->getEmailFPFixed() ) {
		$bodyHTML->assignElement( "user_email_fpreportstatusfixed",
			"checked=\"checked\""
		);
	}
	if ( $userObject->getEmailFPDeclined() ) {
		$bodyHTML->assignElement( "user_email_fpreportstatusdeclined",
			"checked=\"checked\""
		);
	}
	if ( $userObject->getEmailFPOpened() ) {
		$bodyHTML->assignElement( "user_email_fpreportstatusopened",
			"checked=\"checked\""
		);
	}
	if ( $userObject->getEmailBQComplete() ) {
		$bodyHTML->assignElement( "user_email_bqstatuscomplete",
			"checked=\"checked\""
		);
	}
	if ( $userObject->getEmailBQKilled() ) {
		$bodyHTML->assignElement( "user_email_bqstatuskilled", "checked=\"checked\""
		);
	}
	if ( $userObject->getEmailBQSuspended() ) {
		$bodyHTML->assignElement( "user_email_bqstatussuspended",
			"checked=\"checked\""
		);
	}
	if ( $userObject->getEmailBQUnsuspended() ) {
		$bodyHTML->assignElement( "user_email_bqstatusresume",
			"checked=\"checked\""
		);
	}
	if ( !$userObject->useMultipleTabs() ) {
		$bodyHTML->assignElement( "user_new_tab_one_tab",
			"checked=\"checked\""
		);
	}
	if ( $userObject->getAnalyticsPermission() ) {
		$bodyHTML->assignElement( "user_allow_analytics",
			"checked=\"checked\""
		);
	}
	if ( $userObject->getEmailRunPageToggleGlobal() ) {
		$bodyHTML->assignElement( "user_email_runpage_status_global", "checked=\"checked\"" );
	}
	$options = "<option value=\"null\"";
	if ( $userObject->getDefaultLanguage() == null ) $options .= " selected";
	$options .= ">{{{none}}}</option>\n";
	foreach ( $languages as $langCode => $language ) {
		$options .= "<option value=\"$langCode\"";
		if ( $userObject->getDefaultLanguage() == $langCode ) $options .= " selected";
		$options .= ">$language</option>\n";
	}
	$bodyHTML->assignElement( "selectlanguagebody", $options );
	$options = "<option value=\"null\">{{{none}}}</option>\n";
	foreach ( $accessibleWikis as $wiki => $data ) {
		if ( isset( $data['disabled'] ) ) continue;
		$options .= "<option value=\"$wiki\"";
		if ( $userObject->getDefaultWiki() == $wiki ) $options .= " selected";
		$options .= ">{{{" . $data['i18nsourcename'] . $wiki . "name}}}</option>\n";
	}
	$bodyHTML->assignElement( "selectwikibody", $options );
	if ( !is_null( $userObject->getTheme() ) ) {
		$bodyHTML->assignElement( $userObject->getTheme() . "selected", "selected" );
	} else {
		$bodyHTML->assignElement( "noneselected", "selected" );
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{userpreferencesheader}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
	$mainHTML->assignElement( "onloadfunction",
		"validateEmail( '{{useremailconfirmed}}', '{{{confirmedemail}}}','{{{confirmemailwarning" .
		( empty( $userObject->getEmail() ) ? "1" : "2" ) . "}}}','{{{invalidemail}}}')"
	);
}

function loadToSPage() {
	global $mainHTML, $userObject, $oauthObject, $loadedArguments, $dbObject;
	if ( isset( $loadedArguments['tosaccept'] ) ) {
		if ( isset( $loadedArguments['token'] ) ) {
			if ( is_string( $loadedArguments['token'] ) && is_string( $oauthObject->getCSRFToken() ) &&
			     hash_equals( $oauthObject->getCSRFToken(), $loadedArguments['token'] ) ) {
				if ( $loadedArguments['tosaccept'] == "yes" ) {
					$dbObject->insertLogEntry( WIKIPEDIA, WIKIPEDIA, "tos", "accept", 0, "",
						$userObject->getUserLinkID()
					);
					$userObject->setLastAction( time() );
					$mainHTML->setMessageBox( "info", "{{{welcome}}}", "{{{welcomemessage}}}" );
					loadUserPreferences();

					return true;
				} else {
					$dbObject->insertLogEntry( WIKIPEDIA, WIKIPEDIA, "tos", "decline", 0, "",
						$userObject->getUserLinkID()
					);
					$oauthObject->logout();

					return true;
				}
			} else {
				$mainHTML->setMessageBox( "danger", "{{{tokenerrorheader}}}:", "{{{tokenerrormessage}}}" );
			}
		} else {
			$mainHTML->setMessageBox( "danger", "{{{tokenneededheader}}}:", "{{{tokenneededmessage}}}" );
		}
	}
	$bodyHTML = new HTMLLoader( "tos", $userObject->getLanguage() );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{tosheader}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );

	return false;
}

function loadUserPage( $returnLoader = false ) {
	global $mainHTML, $oauthObject, $loadedArguments, $dbObject, $userGroups, $userObject;
	if ( $oauthObject->getUserID() == $loadedArguments['id'] ) {
		$userObject2 = $userObject;
	} else $userObject2 = new User( $dbObject, $oauthObject, $loadedArguments['id'] );
	if ( is_null( $userObject2->getUsername() ) ) {
		load404UserPage();

		return;
	}
	$bodyHTML = new HTMLLoader( "user", $userObject->getLanguage() );
	$bodyHTML->assignElement( "userid", $userObject2->getUserID() );
	$bodyHTML->assignElement( "username", $userObject2->getUsername() );
	$mainHTML->assignAfterElement( "username", $userObject2->getUsername() );
	if ( $userObject2->getLastAction() > 0 ) {
		$bodyHTML->assignElement( "lastactivitytimestamp",
			DataGenerator::strftime( '%k:%M %-e %B %Y (UTC)',
				$userObject2->getLastAction()
			)
		);
	}
	if ( $userObject2->getAuthTimeEpoch() > 0 ) {
		$bodyHTML->assignElement( "lastlogontimestamp",
			DataGenerator::strftime( '%k:%M %-e %B %Y (UTC)',
				$userObject2->getAuthTimeEpoch()
			)
		);
	}
	$text = "";
	foreach ( $userObject2->getGroups() as $group ) {
		$text .= "<span class=\"label label-{$userGroups[$group]['labelclass']}\">$group</span>";
	}
	$bodyHTML->assignElement( "groupmembers", $text );
	if ( $userObject2->isBlocked() === true ) {
		$bodyHTML->assignElement( "blockstatus", "{{{yes}}}</li>\n<li>{{{blocksource}}}: {{{{blocksource}}}}" );
		switch ( $userObject2->getBlockSource() ) {
			case "internal":
				$bodyHTML->assignElement( "blocksource", "{{{blockedinternally}}}" );
				break;
			case "wiki":
				$bodyHTML->assignElement( "blocksource", "{{{blockedonwiki}}}" );
				break;
			default:
				$bodyHTML->assignElement( "blocksource", "{{{blockedunknown}}}" );
		}
	} else {
		$bodyHTML->assignElement( "blockstatus", "{{{no}}}" );
	}
	$bodyHTML->assignElement( "userflags", implode( ", ", $userObject2->getFlags() ) );
	$result =
		$dbObject->queryDB( "SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE `log_type` = 'analyzepage' AND `log_user` = " .
			$userObject2->getUserLinkID() . ";"
		);
	while ( $res = $result->fetch_assoc() ) {
		$bodyHTML->assignElement( "pagesrescued", $res['count'] );
	}
	$result->free();
	$result =
		$dbObject->queryDB( "SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE `log_type` = 'bqchangestatus' AND `log_action` ='submit' AND `log_user` = " .
			$userObject2->getUserLinkID() . ";"
		);
	while ( $res = $result->fetch_assoc() ) {
		$bodyHTML->assignElement( "botsstarted", $res['count'] );
	}
	$result->free();
	$result =
		$dbObject->queryDB( "SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE `log_type` = 'urldata' AND `log_user` = " .
			$userObject2->getUserLinkID() . ";"
		);
	while ( $res = $result->fetch_assoc() ) {
		$bodyHTML->assignElement( "urlschanged", $res['count'] );
	}
	$result->free();
	$result =
		$dbObject->queryDB( "SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE `log_type` = 'domaindata' AND `log_user` = " .
			$userObject2->getUserLinkID() . ";"
		);
	while ( $res = $result->fetch_assoc() ) {
		$bodyHTML->assignElement( "domainschanged", $res['count'] );
	}
	$result->free();
	$result =
		$dbObject->queryDB( "SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE `log_type` = 'fpreport' AND `log_action` = 'report' AND `log_user` = " .
			$userObject2->getUserLinkID() . ";"
		);
	while ( $res = $result->fetch_assoc() ) {
		$bodyHTML->assignElement( "fpreported", $res['count'] );
	}
	$result->free();
	$form = "<hr>\n";
	if ( $userObject->validatePermission( "blockuser" ) === true || $userObject->validatePermission( "unblockuser" ) ) {
		$form .= "<form class=\"form-inline\" id=\"blockform\" name=\"blockform\" method=\"post\" action=\"index.php?page=user&action=toggleblock&id=" .
			HTMLLoader::escapeHTML( $loadedArguments['id'] ) . "\">
  <div class=\"form-group\">
    <input type=\"text\" class=\"form-control\" name=\"reason\" id=\"reason\" placeholder=\"{{{blockreasonplaceholder}}}\"";
		if ( $userObject2->isBlocked() === true &&
			$userObject2->getBlockSource() == "wiki"
		) {
			$form .= "\" disabled=\"disabled";
		} elseif ( $userObject2->isBlocked() === true && $userObject2->getUserID() == $userObject->getUserID() &&
			$userObject->validatePermission( "unblockme" ) === false
		) {
			$form .= "\" disabled=\"disabled\"";
		}
		$form .= ">
  </div>
  <button type=\"submit\" class=\"btn btn-";
		if ( $userObject2->isBlocked() === true ) {
			$form .= "success";
		} else $form .= "danger";
		if ( $userObject2->isBlocked() === true &&
			$userObject2->getBlockSource() == "wiki"
		) {
			$form .= "\" disabled=\"disabled";
		} elseif ( $userObject2->isBlocked() === true && $userObject2->getUserID() == $userObject->getUserID() &&
			$userObject->validatePermission( "unblockme" ) === false
		) {
			$form .= "\" disabled=\"disabled\"";
		}
		$form .= "\">";
		if ( $userObject2->isBlocked() === true ) {
			$form .= "{{{unblock}}}";
		} else $form .= "{{{block}}}";
		$form .= "</button>";
		$form .= "<input type=\"hidden\" value=\"{{csrftoken}}\" name=\"token\">\n";
		$form .= "<input type=\"hidden\" value=\"{{checksum}}\" name=\"checksum\">\n";
		$form .= "</form>";
		$bodyHTML->assignElement( "blockusercontrol", $form );
	}
	if ( $userObject->validatePermission( "changepermissions" ) !== true ) {
		$bodyHTML->assignElement( "permissionscontrol", "{{{permissionscontrolnopermission}}}" );
	} else {
		$form =
			"<form id=\"userrightsform\" name=\"userrightsform\" method=\"post\" action=\"index.php?page=user&action=changepermissions&id=" .
			HTMLLoader::escapeHTML( $loadedArguments['id'] ) . "\">\n";
		$form .= "<label class=\"form-inline\"><h4>{{{groups}}}: </h4></label>";
		$columnCounter = 0;
		foreach ( $userGroups as $group => $junk ) {
			$disabledChange = ( $userObject2->validateGroup( $group ) &&
					( !$userObject2->validateGroup( $group, true ) ||
						!in_array( $group, $userObject->getRemovableGroups() ) ) ) ||
				!in_array( $group, $userObject->getAddableGroups() );
			$checked = $userObject2->validateGroup( $group );
			$global = $userObject2->validateGroup( $group, true, true );
			if ( $columnCounter === 0 ) $form .= "<div class=\"row\">\n";
			$form .= "<div class=\"col-md-2\">\n";
			$form .= " <label class=\"checkbox-inline\">\n";
			if ( $checked === true ) {
				$form .= "   <input type=\"hidden\" id=\"$group\" name=\"$group\" value=\"";
				if ( $checked === true && $disabledChange === true ) {
					$form .= "on";
				} else $form .= "off";
				$form .= "\"/>";
			}
			$form .= "   ";
			if ( $global === true ) $form .= "<span class=\"label label-success\">";
			$form .= "<input aria-label='$group";
			if ( $global === true ) $form .= ", {{{ariaglobal}}}";
			$form .= "' type=\"checkbox\" id=\"$group\" name=\"$group\"";
			if ( $checked === true ) $form .= " checked=\"checked\"";
			if ( $disabledChange === true ) $form .= " disabled=\"disabled\"";
			$form .= ">\n";
			$form .= "   <span aria-hidden=\"true\">$group</span>";
			if ( $global === true ) $form .= "</span>";
			$form .= "\n";
			$form .= " </label>\n";
			$form .= "</div>\n";
			if ( $columnCounter === 5 ) {
				$columnCounter = 0;
				$form .= "</div>\n";
			} else {
				$columnCounter++;
			}
		}
		if ( $columnCounter !== 0 ) {
			$form .= "</div>\n";
		}
		$form .= "<hr>";
		$form .= "<label class=\"checkbox-inline\"><h4>{{{flags}}}: </h4></label>";
		$columnCounter = 0;
		foreach ( $userObject->getAllFlags() as $flag ) {
			$disabledChange = ( $userObject2->validatePermission( $flag ) &&
					( !$userObject2->validatePermission( $flag, true ) ||
						!in_array( $flag, $userObject->getRemovableFlags() ) ) ) ||
				!in_array( $flag, $userObject->getAddableFlags() );
			$checked = $userObject2->validatePermission( $flag );
			$global = $userObject2->validatePermission( $flag, true, true );
			if ( $columnCounter === 0 ) $form .= "<div class=\"row\">\n";
			$form .= "<div class=\"col-md-2\">\n";
			$form .= " <label class=\"checkbox-inline\">\n";
			if ( $checked === true ) {
				$form .= "   <input type=\"hidden\" id=\"$flag\" name=\"$flag\" value=\"";
				if ( $checked === true && $disabledChange === true ) {
					$form .= "on";
				} else $form .= "off";
				$form .= "\"/>";
			}
			$form .= "   ";
			if ( $global === true ) $form .= "<span class=\"label label-success\">";
			$form .= "<input aria-label='$flag";
			if ( $global === true ) $form .= ", {{{ariaglobal}}}";
			$form .= "' type=\"checkbox\" id=\"$flag\" name=\"$flag\"";
			if ( $checked === true ) $form .= " checked=\"checked\"";
			if ( $disabledChange === true ) $form .= " disabled=\"disabled\"";
			$form .= ">\n";
			$form .= "   <span aria-hidden=\"true\">$flag</span>";
			if ( $global === true ) $form .= "</span>";
			$form .= "\n";
			$form .= " </label>\n";
			$form .= "</div>\n";
			if ( $columnCounter === 5 ) {
				$columnCounter = 0;
				$form .= "</div>\n";
			} else {
				$columnCounter++;
			}
		}
		if ( $columnCounter !== 0 ) {
			$form .= "</div>\n";
		}
		$form .= "  <div class=\"form-group\">\n";
		$form .= "    <input type=\"text\" class=\"form-control\" name=\"reason\" id=\"reason\" placeholder=\"{{{reasonplaceholder}}}\">\n";
		$form .= "  </div>\n";
		$form .= "<button type=\"submit\" class=\"btn btn-primary\">Submit</button> <label class=\"checkbox-inline\"><input type=\"checkbox\" id=\"assignglobally\" name=\"assignglobally\"\n";
		$disabledChange = !$userObject->validatePermission( "changeglobalpermissions" );
		if ( $disabledChange === true ) $form .= " disabled=\"disabled\"";
		$form .= ">{{{applyglobally}}}</input></label>\n";
		$form .= "<input type=\"hidden\" value=\"{{csrftoken}}\" name=\"token\">\n";
		$form .= "<input type=\"hidden\" value=\"{{checksum}}\" name=\"checksum\">\n";
		$form .= "</form>";
		$bodyHTML->assignElement( "permissionscontrol", $form );
	}
	$result = $dbObject->queryDB( "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE (`wiki` = '" . WIKIPEDIA .
		"' OR `wiki` = 'global') AND `log_user` = '" . $userObject2->getUserLinkID() .
		"' ORDER BY `log_timestamp` DESC LIMIT 0,100;"
	);
	$text = "<ol>";
	if ( $res = $result->fetch_all( MYSQLI_ASSOC ) ) {
		loadLogUsers( $res );
		foreach ( $res as $entry ) {
			$text .= "<li>" . getLogText( $entry ) . "</li>\n";
		}
	}
	$result->free();
	$text .= "</ol>";
	$bodyHTML->assignElement( "last100userlogs", $text );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{userheader}}}" );
	if ( $returnLoader === false ) {
		$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
	} else return $bodyHTML;
}

function loadBotQueue( &$jsonOutAPI = false ) {
	global $mainHTML, $userObject, $dbObject, $loadedArguments, $oauthObject;
	if ( !validatePermission( "viewbotqueue", false ) ) {
		loadPermissionError( "viewbotqueue", $jsonOutAPI );

		return;
	}
	if ( $jsonOutAPI === false ) $bodyHTML = new HTMLLoader( "botqueue", $userObject->getLanguage() );
	$summaryHTML = new HTMLLoader( "<h4>{{{reportedbqrunning}}}: {{{{reportedbqrunning}}}}</h4>
		<h4>{{{reportedbqqueued}}}: {{{{reportedbqqueued}}}}</h4>", $userObject->getLanguage()
	);
	$res =
		$dbObject->queryDB( "SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue WHERE `queue_status` = 0;" );
	$result = $res->fetch_assoc();
	if ( $jsonOutAPI === false ) {
		$bodyHTML->assignElement( "reportedbqqueued", $result['count'] );
		$summaryHTML->assignElement( "reportedbqqueued", $result['count'] );
	} else $jsonOutAPI['queued'] = $result['count'];
	$res = $dbObject->queryDB( "SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue WHERE `queue_status` = 1;" );
	$result = $res->fetch_assoc();
	if ( $jsonOutAPI === false ) {
		$bodyHTML->assignElement( "reportedbqrunning", $result['count'] );
		$summaryHTML->assignElement( "reportedbqrunning", $result['count'] );
	} else $jsonOutAPI['running'] = $result['count'];
	$summaryHTML->finalize();
	$jsonOut = [];
	$jsonOut['summary'] = $summaryHTML->getLoadedTemplate();
	$sql =
		"SELECT queue_id, " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue.wiki as wiki, user_id, user_name, queue_timestamp, status_timestamp, queue_status, run_stats, worker_finished, worker_target FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue.queue_user = " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.user_link_id AND " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue.wiki = " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.wiki WHERE `queue_status` IN (";
	$inArray = [];
	if ( !isset( $loadedArguments['displayqueued'] ) && !isset( $loadedArguments['displayrunning'] ) &&
		!isset( $loadedArguments['displayfinished'] ) && !isset( $loadedArguments['displaykilled'] ) &&
		!isset( $loadedArguments['displaysuspended'] )
	) {
		$loadedArguments['displayrunning'] = "on";
	}
	if ( isset( $loadedArguments['displayqueued'] ) ) {
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "bqdisplayqueuedchecked", "checked=\"checked\"" );
		$inArray[] = 0;
	}
	if ( isset( $loadedArguments['displayrunning'] ) ) {
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "bqdisplayrunningchecked", "checked=\"checked\"" );
		$inArray[] = 1;
	}
	if ( isset( $loadedArguments['displayfinished'] ) ) {
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "bqdisplayfinishedchecked", "checked=\"checked\"" );
		$inArray[] = 2;
	}
	if ( isset( $loadedArguments['displaykilled'] ) ) {
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "bqdisplaykilledchecked", "checked=\"checked\"" );
		$inArray[] = 3;
	}
	if ( isset( $loadedArguments['displaysuspended'] ) ) {
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "bqdisplaysuspendedchecked", "checked=\"checked\"" );
		$inArray[] = 4;
	}
	$sql .= implode( ", ", $inArray );
	$sql .= ")";
	if ( !isset( $loadedArguments['offset'] ) || !is_scalar( $loadedArguments['offset'] ) ||
		!ctype_digit( (string)$loadedArguments['offset'] )
	) $loadedArguments['offset'] = 0;
	$offset = (int)$loadedArguments['offset'];
	$sql .= " ORDER BY `queue_id` DESC LIMIT $offset, 1001;";
	$res = $dbObject->queryDB( $sql );
	$table = "";
	$urlbuilder = $loadedArguments;
	unset( $urlbuilder['action'], $urlbuilder['token'], $urlbuilder['checksum'], $urlbuilder['id'] );
	$counter = 0;
	if ( $jsonOutAPI !== false ) $jsonOutAPI['botqueue'] = [];
	while ( $result = $res->fetch_assoc() ) {
		$counter++;
		if ( $counter > 1000 ) continue;
		if ( $jsonOutAPI === false ) {
			$table .= "<tr id=\"row" . $result['queue_id'] . "\"";
			if ( $result['queue_status'] == 2 ) {
				$table .= " class=\"success\"";
			} elseif ( $result['queue_status'] == 3 ) {
				$table .= " class=\"danger\"";
			} elseif ( $result['queue_status'] == 4 ) {
				$table .= " class=\"warning\"";
			} elseif ( $result['queue_status'] == 1 ) {
				$table .= " class=\"info\"";
			}
			$table .= ">\n";
			$table .= "<td><a href=\"index.php?page=viewjob&id=" . $result['queue_id'] . "\">" .
				$result['queue_id'] .
				"</a></td>\n";
			$table .= "<td>" . $result['wiki'] . "</td>\n";
			$table .= "<td><a href=\"index.php?page=user&id=" . $result['user_id'] . "\">" . $result['user_name'] .
				"</a></td>\n";
			$table .= "<td>" . $result['queue_timestamp'] . "</td>\n";
			$table .= "<td id=\"status" . $result['queue_id'] . "\">";
			$statusHTML = "";
			if ( $result['queue_status'] == 0 ) {
				$statusHTML .= "{{{queued}}}";
			} elseif ( $result['queue_status'] == 1 ||
				( $result['queue_status'] == 4 && !empty( $result['assigned_worker'] ) )
			) {
				$statusHTML .= "<div class=\"progress\">
        <div id=\"progressbar" . $result['queue_id'] . "\" ";
				$statusHTML .= "class=\"progress-bar progress-bar-";
				if ( $result['queue_status'] == 4 ) {
					$statusHTML .= "warning";
				} elseif ( time() - (int)strtotime( (string)$result['status_timestamp'] ) > 300 ) {
					$statusHTML .= "danger";
				} else {
					$statusHTML .= "info";
				}
				$statusHTML .= "\" role=\"progressbar\" aria-valuenow=\"";
				$statusHTML .= $result['worker_finished'] / $result['worker_target'] * 100;
				$statusHTML .= "\" aria-valuemin=\"0\" aria-valuemax=\"100\" style=\"width: ";
				$statusHTML .= $result['worker_finished'] / $result['worker_target'] * 100;
				// Multiply first, so that round() gets the exact value: 23 / 160 * 100 is slightly less than 14.375.
				$statusHTML .= "%\"><span id=\"progressbartext" . $result['queue_id'] .
					"\">{$result['worker_finished']}/{$result['worker_target']} (" .
					round( $result['worker_finished'] * 100 / $result['worker_target'], 2 ) . "%)</span></div>
      </div>";
			} elseif ( $result['queue_status'] == 4 ) {
				$statusHTML .= "{{{suspended}}}";
			} elseif ( $result['queue_status'] == 2 ) {
				$statusHTML .= "{{{finished}}}: " . $result['status_timestamp'];
			} else {
				$statusHTML .= "{{{killed}}}: " . $result['status_timestamp'];
			}
			$statusHTML = new HTMLLoader( $statusHTML, $userObject->getLanguage() );
			$statusHTML->finalize();
			$table .= $statusHTML->getLoadedTemplate() . "</td>\n";
			$table .= "<td class=\"buttons" . $result['queue_id'] . "\">";
			$buttonHTML = "<";
			if ( $result['queue_status'] == 2 || $result['queue_status'] == 3 ) {
				$buttonHTML .= "button";
			} else $buttonHTML .= "a";
			$buttonHTML .= " href=\"index.php?";
			if ( !empty( $urlbuilder ) ) $buttonHTML .= http_build_query( $urlbuilder ) . "&";
			$buttonHTML .= "page=metabotqueue&action=togglebqstatus&token=" . $oauthObject->getCSRFToken() .
				"&checksum=" .
				$oauthObject->getChecksumToken() . "&id=" . $result['queue_id'] . "\" class=\"btn btn-";
			if ( $result['queue_status'] == 0 ||
				$result['queue_status'] == 1
			) {
				$buttonHTML .= "warning\">{{{bqsuspend}}}";
			} elseif ( $result['queue_status'] == 4 ) $buttonHTML .= "success\">{{{bqunsuspend}}}";
			else $buttonHTML .= "success\" disabled=\"disabled\">{{{bqunsuspend}}}";
			$buttonHTML .= "</";
			if ( $result['queue_status'] == 2 || $result['queue_status'] == 3 ) {
				$buttonHTML .= "button";
			} else $buttonHTML .= "a";
			$buttonHTML .= ">";
			if ( $result['queue_status'] != 2 && $result['queue_status'] != 3 ) {
				$buttonHTML .= "<a href=\"index.php?";
				if ( !empty( $urlbuilder ) ) $buttonHTML .= http_build_query( $urlbuilder ) . "&";
				$buttonHTML .= "page=metabotqueue&action=killjob&token=" . $oauthObject->getCSRFToken() . "&checksum=" .
					$oauthObject->getChecksumToken() . "&id=" . $result['queue_id'] .
					"\" class=\"btn btn-danger\">{{{bqkill}}}</a>";
			}
			$buttonHTML = new HTMLLoader( $buttonHTML, $userObject->getLanguage() );
			$buttonHTML->finalize();
			$table .= $buttonHTML->getLoadedTemplate() . "</td>\n";
		} else {
			switch ( $result['queue_status'] ) {
				case 0:
					$status = "queued";
					break;
				case 1:
					$status = "running";
					break;
				case 2:
					$status = "complete";
					break;
				case 3:
					$status = "killed";
					break;
				case 4:
					$status = "suspended";
					break;
				default:
					$status = "unknown";
					break;
			}
			$jsonOutAPI['botqueue'][$result['queue_id']] = [
				'id' => $result['queue_id'], 'status' => $status, 'requestedby' => $result['user_name'],
				'targetwiki' => $result['wiki'], 'queued' => $result['queue_timestamp'],
				'lastupdate' => $result['status_timestamp'], 'totalpages' => $result['worker_target'],
				'completedpages' => $result['worker_finished'], 'runstats' => unserialize( $result['run_stats'], [ 'allowed_classes' => false ] )
			];
		}
	}
	$res->free();
	if ( $offset === 0 ) {
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "prevbuttonora", "button" );
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "prevpagedisabled", "disabled=\"disable\"" );
	} else {
		if ( $jsonOutAPI === false ) {
			$bodyHTML->assignElement( "prevbuttonora", "a" );
			$url = "index.php?";
			unset( $urlbuilder['offset'] );
			if ( !empty( $urlbuilder ) ) $url .= http_build_query( $urlbuilder ) . "&";
			$url .= "offset=" . max( 0, $offset - 1000 );
			$bodyHTML->assignElement( "prevpageurl", $url );
		}
	}
	if ( $counter <= 1000 ) {
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "nextbuttonora", "button" );
		if ( $jsonOutAPI === false ) $bodyHTML->assignElement( "nextpagedisabled", "disabled=\"disable\"" );
	} else {
		if ( $jsonOutAPI === false ) {
			$bodyHTML->assignElement( "nextbuttonora", "a" );
			$url = "index.php?";
			unset( $urlbuilder['offset'] );
			if ( !empty( $urlbuilder ) ) $url .= http_build_query( $urlbuilder ) . "&";
			$url .= "offset=" . ( $offset + 1000 );
			$bodyHTML->assignElement( "nextpageurl", $url );
		} else {
			$jsonOutAPI['continue'] = $offset + 1000;
		}
	}
	if ( $jsonOutAPI === false ) {
		$bodyHTML->assignElement( "bqtable", $table );
		$jsonOut['table'] = $table;
		$bodyHTML->finalize();
		$mainHTML->assignElement( "tooltitle", "{{{bqreviewpage}}}" );
		$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
		unset( $loadedArguments['action'], $loadedArguments['token'], $loadedArguments['checksum'] );
		$mainHTML->assignElement( "onloadfunction", "loadBotQueue( '" . http_build_query( $loadedArguments ) . "' )" );
		if ( isset( $loadedArguments['format'] ) && $loadedArguments['format'] == "json" ) {
			die( json_encode( $jsonOut ) );
		}
	}
}

function loadPermissionError( $permission, &$jsonOut = false ) {
	global $mainHTML, $userObject, $userGroups;
	header( "HTTP/2 403 Forbidden", true, 403 );
	$getInherit = [];
	$groupList = [];
	foreach ( $userGroups as $group => $details ) {
		if ( in_array( $permission, $details['inheritsflags'] ) ) {
			$groupList[] = $group;
			$getInherit[] = $group;
		}
	}
	$repeat = true;
	while ( $repeat === true ) {
		$repeat = false;
		foreach ( $userGroups as $group => $details ) {
			foreach ( $getInherit as $tgroup ) {
				if ( !in_array( $group, $groupList ) && in_array( $tgroup, $details['inheritsgroups'] ) ) {
					$groupList[] = $group;
					$getInherit[] = $group;
					$repeat = true;
				}
			}
		}
	}
	if ( $jsonOut === false ) {
		$bodyHTML = new HTMLLoader( "permissionerror", $userObject->getLanguage() );
		$bodyHTML->assignAfterElement( "userflag", $permission );
		$bodyHTML->assignAfterElement( "grouplist", implode( ", ", $groupList ) );
		$bodyHTML->finalize();
		$mainHTML->assignElement( "tooltitle", "{{{permissionerror}}}" );
		$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
	} else {
		$jsonOut['missingpermission'] = $permission;
		$jsonOut['accessibletogroups'] = $groupList;
	}
}

function loadFPReportMeta( &$jsonOut = false ) {
	global $mainHTML, $userObject, $dbObject, $loadedArguments, $oauthObject;
	if ( !validatePermission( "viewfpreviewpage", false ) ) {
		loadPermissionError( "viewfpreviewpage", $jsonOut );

		return;
	}
	if ( $jsonOut === false ) $bodyHTML = new HTMLLoader( "fpinterface", $userObject->getLanguage() );
	$res = $dbObject->queryDB( "SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_fpreports WHERE `report_status` = 0;" );
	$result = $res->fetch_assoc();
	if ( $jsonOut === false ) {
		$bodyHTML->assignElement( "activefptotal", $result['count'] );
	} else $jsonOut['openreports'] = $result['count'];
	$sql =
		"SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_fpreports LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_global ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_fpreports.report_url_id = " . DB::quoteIdentifier( DB ) . ".externallinks_global.url_id LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_fpreports.report_user_id = " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.user_link_id AND " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_fpreports.wiki = " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.wiki WHERE `report_status` IN (";
	$inArray = [];
	if ( !isset( $loadedArguments['displayopen'] ) && !isset( $loadedArguments['displayfixed'] ) &&
		!isset( $loadedArguments['displaydeclined'] )
	) {
		$loadedArguments['displayopen'] = "on";
	}
	if ( isset( $loadedArguments['displayopen'] ) ) {
		if ( $jsonOut === false ) $bodyHTML->assignElement( "fpdisplayopenchecked", "checked=\"checked\"" );
		$inArray[] = 0;
	}
	if ( isset( $loadedArguments['displayfixed'] ) ) {
		if ( $jsonOut === false ) $bodyHTML->assignElement( "fpdisplayfixedchecked", "checked=\"checked\"" );
		$inArray[] = 1;
	}
	if ( isset( $loadedArguments['displaydeclined'] ) ) {
		if ( $jsonOut === false ) $bodyHTML->assignElement( "fpdisplaydeclinedchecked", "checked=\"checked\"" );
		$inArray[] = 2;
	}
	$sql .= implode( ", ", $inArray );
	$sql .= ")";
	if ( isset( $loadedArguments['offset'] ) &&
		is_numeric( $loadedArguments['offset'] )
	) {
		$sql .= " AND `report_id` > {$loadedArguments['offset']}";
	} elseif ( isset( $loadedArguments['offset'] ) &&
		!is_numeric( $loadedArguments['offset'] )
	) {
		unset( $loadedArguments['offset'] );
	}
	$sql .= " ORDER BY `report_id` ASC LIMIT 1001;";
	$res = $dbObject->queryDB( $sql );
	$table = "";
	$urlbuilder = $loadedArguments;
	unset( $urlbuilder['action'], $urlbuilder['token'], $urlbuilder['checksum'], $urlbuilder['id'] );
	$counter = 0;
	if ( $jsonOut !== false ) $jsonOut['fpreports'] = [];
	while ( $result = $res->fetch_assoc() ) {
		$counter++;
		if ( $counter > 1000 ) {
			$nextPage = $result['report_id'];
			continue;
		}
		if ( $jsonOut === false ) {
			$table .= "<tr";
			if ( $result['report_status'] == 1 ) {
				$table .= " class=\"success\"";
			} elseif ( $result['report_status'] == 2 ) $table .= " class=\"danger\"";
			else $table .= " class=\"warning\"";
			$table .= ">\n";
			$table .= "<td><a href=\"" . HTMLLoader::escapeURLAttribute( $result['url'] ) . "\">" .
				HTMLLoader::escapeHTML( $result['url'] ) .
				"</a></td>\n";
			$table .= "<td>" .
				HTMLLoader::escapeHTML( (string)$result['report_error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) .
				"</td>\n";
			$table .= "<td><a href=\"index.php?page=user&id=" . $result['user_id'] . "&wiki=" . $result['wiki'] .
				"\">" . $result['user_name'] .
				"</a></td>\n";
			$table .= "<td>" . $result['report_timestamp'] . "</td>\n";
			$table .= "<td>" . $result['report_version'] . "</td>\n";
			$table .= "<td><a href=\"index.php?";
			if ( !empty( $urlbuilder ) ) $table .= http_build_query( $urlbuilder ) . "&";
			$table .= "page=metafpreview&action=togglefpstatus&token=" . $oauthObject->getCSRFToken() . "&checksum=" .
				$oauthObject->getChecksumToken() . "&id=" . $result['report_id'] . "\" class=\"btn btn-";
			if ( $result['report_status'] != 0 ) {
				$table .= "default\">{{{fpreopen}}}";
			} else $table .= "danger\">{{{fpdecline}}}";
			$table .= "</a></td>\n";
		} else {
			switch ( $result['report_status'] ) {
				case 0:
					$status = "open";
					break;
				case 1:
					$status = "fixed";
					break;
				case 2:
					$status = "declined";
					break;
				default:
					$status = "unknown";
					break;
			}
			$jsonOut['fpreports'][] = [
				'status' => $status, 'id' => $result['report_id'], 'url' => $result['url'],
				'reporterror' => $result['report_error'], 'reportedon' => $result['report_timestamp'],
				'affectedversion' => $result['report_version'], 'reportedby' => $result['user_name'],
				'report_location' => $result['wiki']
			];
		}
	}
	if ( !isset( $loadedArguments['offset'] ) || $loadedArguments['offset'] <= 1 ) {
		if ( $jsonOut === false ) $bodyHTML->assignElement( "prevbuttonora", "button" );
		if ( $jsonOut === false ) $bodyHTML->assignElement( "prevpagedisabled", "disabled=\"disable\"" );
	} else {
		if ( $jsonOut === false ) {
			$bodyHTML->assignElement( "prevbuttonora", "a" );
			$url = "index.php?";
			unset( $urlbuilder['offset'] );
			if ( !empty( $urlbuilder ) ) $url .= http_build_query( $urlbuilder ) . "&";
			$url .= "offset=" . ( $loadedArguments['offset'] - 1000 );
			$bodyHTML->assignElement( "prevpageurl", $url );
		}
	}
	if ( $counter <= 1000 ) {
		if ( $jsonOut === false ) $bodyHTML->assignElement( "nextbuttonora", "button" );
		if ( $jsonOut === false ) $bodyHTML->assignElement( "nextpagedisabled", "disabled=\"disable\"" );
	} else {
		if ( $jsonOut === false ) {
			$bodyHTML->assignElement( "nextbuttonora", "a" );
			$url = "index.php?";
			unset( $urlbuilder['offset'] );
			if ( !empty( $urlbuilder ) ) $url .= http_build_query( $urlbuilder ) . "&";
			$url .= "offset=$nextPage";
			$bodyHTML->assignElement( "nextpageurl", $url );
		} else {
			if ( !isset( $loadedArguments['offset'] ) ) $jsonOut['continue'] = $nextPage;
		}
	}
	if ( $jsonOut === false ) {
		$bodyHTML->assignElement( "fptable", $table );
		$bodyHTML->finalize();
		$mainHTML->assignElement( "tooltitle", "{{{fpreviewpage}}}" );
		$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
	}
}

function loadUserSearch() {
	global $mainHTML, $userObject, $dbObject, $loadedArguments;
	$bodyHTML = new HTMLLoader( "usersearch", $userObject->getLanguage() );
	if ( isset( $loadedArguments['username'] ) ) {
		$bodyHTML->assignElement( "usernamevalueelement",
			" value=\"" . HTMLLoader::escapeHTML( $loadedArguments['username'] ) . "\""
		);
		$sql = "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user WHERE `wiki` = '" . WIKIPEDIA . "' AND `user_name` = '" .
			$dbObject->sanitize( $loadedArguments['username'] ) . "';";
		$res = $dbObject->queryDB( $sql );
		$result = $res->fetch_assoc();
		if ( $result ) {
			$loadedArguments['id'] = $result['user_id'];
			$accountHTML = loadUserPage( true );
			$bodyHTML->assignElement( "body", $accountHTML->getLoadedTemplate() );
		} else {
			$mainHTML->setMessageBox( "danger", "{{{404User}}}", "{{{404Usermessage}}}" );
		}
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{usersearch}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadInterfaceInfo() {
	global $mainHTML, $userObject, $userGroups;
	$tableRows = "";
	foreach ( $userGroups as $group => $data ) {
		$groupData = User::getGroupFlags( $group );
		$tableRows .= "<tr class=\"{$data['labelclass']}\">\n";
		$tableRows .= "<td><span class=\"label label-{$data['labelclass']}\">$group</span></td>";
		$tableRows .= "<td>" . implode( ", ", $groupData['hasflags'] ) . "</td>";
		$autoacquireText = "";
		if ( $data['autoacquire']['registered'] != 0 && ( time() - $data['autoacquire']['registered'] ) > 60 ) {
			$autoacquireText .= "<b>{{{registeredlatest}}}:</b>&nbsp;" .
				DataGenerator::strftime( '%k:%M&nbsp;%-e&nbsp;%B&nbsp;%Y&nbsp;(UTC)',
					$data['autoacquire']['registered']
				) . "<br>\n";
		}
		if ( $data['autoacquire']['registered'] != 0 && $data['autoacquire']['editcount'] != 0 ) {
			$autoacquireText .= "and<br>\n";
		}
		if ( $data['autoacquire']['editcount'] != 0 ) {
			$autoacquireText .= "<b>{{{lowesteditcount}}}:</b>&nbsp;" . $data['autoacquire']['editcount'] . "<br>\n";
		}
		if ( ( $data['autoacquire']['registered'] != 0 && ( time() - $data['autoacquire']['registered'] ) > 60 ) ||
			$data['autoacquire']['editcount'] != 0 || count( $data['autoacquire']['withwikigroup'] ) > 0 ||
			count( $data['autoacquire']['withwikiright'] ) > 0
		) {
			if ( ( ( $data['autoacquire']['registered'] != 0 && ( time() - $data['autoacquire']['registered'] ) > 60 ) ||
					$data['autoacquire']['editcount'] != 0 ) && ( count( $data['autoacquire']['withwikigroup'] ) > 0 ||
					count( $data['autoacquire']['withwikiright'] ) > 0 )
			) {
				$autoacquireText .= "and<br>\n";
			}
		} else {
			$autoacquireText = "&mdash;";
		}
		if ( count( $data['autoacquire']['withwikigroup'] ) > 0 ) {
			$autoacquireText .= "<b>{{{withgroups}}}:</b> ";
			$autoacquireText .= implode( ", ", $data['autoacquire']['withwikigroup'] );
			$autoacquireText .= "<br>\n";
		}
		if ( count( $data['autoacquire']['withwikigroup'] ) > 0 && count( $data['autoacquire']['withwikiright'] ) > 0 ) {
			$autoacquireText . "or<br>\n";
		}
		if ( count( $data['autoacquire']['withwikiright'] ) > 0 ) {
			$autoacquireText .= "<b>{{{withrights}}}:</b> ";
			$autoacquireText .= implode( ", ", $data['autoacquire']['withwikiright'] );
			$autoacquireText .= "\n";
		}
		$tableRows .= "<td>$autoacquireText</td>";
		$tableRows .= "<td>";
		foreach ( $userGroups as $tgroup => $junk ) {
			if ( in_array( $tgroup, $groupData['addgroups'] ) ) {
				$tableRows .= "<span class=\"label label-{$junk['labelclass']}\">$tgroup</span> ";
			}
		}
		$tableRows .= "<hr>" . implode( ", ", $groupData['addflags'] ) . "</td>";
		$tableRows .= "<td>";
		foreach ( $userGroups as $tgroup => $junk ) {
			if ( in_array( $tgroup, $groupData['removegroups'] ) ) {
				$tableRows .= "<span class=\"label label-{$junk['labelclass']}\">$tgroup</span> ";
			}
		}
		$tableRows .= "<hr>" . implode( ", ", $groupData['removeflags'] ) . "</td>";
		$tableRows .= "</tr>\n";
	}
	$listBody = "";
	foreach ( $userObject->getAllFlags() as $flag ) {
		$listBody .= "<li><b>$flag:</b> - {{{{$flag}}}}</li>\n";
	}
	$bodyHTML = new HTMLLoader( "metainfo", $userObject->getLanguage() );
	$bodyHTML->assignElement( "groupinforows", $tableRows );
	$bodyHTML->assignElement( "permissionsexplanationbody", $listBody );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{metainfo}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadFPReporter() {
	global $mainHTML, $userObject, $dbObject, $loadedArguments, $oauthObject, $checkIfDead;
	if ( !validatePermission( "reportfp", false ) ) {
		loadPermissionError( "reportfp" );

		return;
	}
	$bodyHTML = new HTMLLoader( "fpreporter", $userObject->getLanguage() );
	if ( ( isset( $loadedArguments['pagenumber'] ) && $loadedArguments['pagenumber'] == 1 ) ||
		!isset( $loadedArguments['fplist'] )
	) {
		$bodyHTML->assignElement( "page1displaytoggle", "all" );
		$bodyHTML->assignElement( "page2displaytoggle", "none" );
	} else {
		$bodyHTML->assignElement( "page1displaytoggle", "none" );
		$bodyHTML->assignElement( "page2displaytoggle", "all" );
	}
	$schemelessURLRegex =
		'(?:[a-z0-9\+\-\.]*:)?\/\/(?:(?:[^\s\/\?\#\[\]@]*@)?(?:\[[0-9a-f]*?(?:\:[0-9a-f]*)*\]|\d+\.\d+\.\d+\.\d+|[^\:\s\/\?\#\[\]@]+)(?:\:\d+)?)(?:\/[^\s\?\#\[\]]+)*\/?(?:[\?\;][^\s\#\[\]]*)?(?:\#([^\s\#\[\]]*))?';
	if ( isset( $loadedArguments['fplist'] ) ) {
		$urls = explode( "\n", $loadedArguments['fplist'] );
		$checkIfDead = new CheckIfDead();
		foreach ( $urls as $id => $url ) {
			if ( !preg_match( '/' . $schemelessURLRegex . '/i', $url, $garbage ) ) {
				unset( $urls[$id] );
			} else {
				$urls[$id] = $checkIfDead->sanitizeURL( $garbage[0], true );
			}
		}
		$loadedArguments['fplist'] = implode( "\n", $urls );
		$bodyHTML->assignElement( "fplistvalue", HTMLLoader::escapeHTML( $loadedArguments['fplist'] ) );
	}
	if ( isset( $loadedArguments['fplist'] ) &&
		( !isset( $loadedArguments['pagenumber'] ) || $loadedArguments['pagenumber'] != 1 )
	) {
		$toReport = [];
		$toReset = [];
		$toWhitelist = [];
		$alreadyReported = [];
		$escapedURLs = [];
		$notDead = [];
		foreach ( $urls as $url ) {
			$escapedURLs[] = $dbObject->sanitize( $url );
		}
		$sql =
			"SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_paywall ON " . DB::quoteIdentifier( DB ) . ".externallinks_paywall.paywall_id=" . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id WHERE `url` IN ( '" .
			implode(
				"', '",
				$escapedURLs
			) . "' );";
		$res = $dbObject->queryDB( $sql );
		$notfound = array_flip( $urls );
		while ( $result = $res->fetch_assoc() ) {
			if ( $result['paywall_status'] == 3 ) {
				$notDead[] = $result['url'];
			} elseif ( $result['live_state'] != 0 && $result['live_state'] != 6 ) {
				$notDead[] = $result['url'];
			}
			unset( $notfound[$result['url']] );
		}
		$notfound = array_flip( $notfound );
		$urlList = "";
		foreach ( $notfound as $url ) {
			$urlList .= "<li><a href=\"" . HTMLLoader::escapeURLAttribute( $url ) . "\">" . HTMLLoader::escapeHTML( $url ) . "</a></li>\n";
		}
		$bodyHTML->assignElement( "fplistbullet4", ( empty( $urlList ) ? "&mdash;" : $urlList ) );
		if ( empty( $urlList ) ) $bodyHTML->assignElement( "notfounddisplay", "none" );
		$urlList = "";
		foreach ( $notDead as $url ) {
			$urlList .= "<li><a href=\"" . HTMLLoader::escapeURLAttribute( $url ) . "\">" . HTMLLoader::escapeHTML( $url ) . "</a></li>\n";
		}
		$bodyHTML->assignElement( "fplistbullet5", ( empty( $urlList ) ? "&mdash;" : $urlList ) );
		if ( empty( $urlList ) ) $bodyHTML->assignElement( "notdeaddisplay", "none" );
		$sql =
			"SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_fpreports LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_global ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_fpreports.report_url_id = " . DB::quoteIdentifier( DB ) . ".externallinks_global.url_id WHERE `url` IN ( '" .
			implode( "', '", $escapedURLs ) . "' ) AND `report_status` = 0;";
		$res = $dbObject->queryDB( $sql );
		while ( $result = $res->fetch_assoc() ) {
			$alreadyReported[$result['url']] = $result['report_error'];
		}
		$urlList = "";
		$index = 0;
		foreach ( $alreadyReported as $url => $error ) {
			$urlList .= "<li><a href=\"" . HTMLLoader::escapeURLAttribute( $url ) . "\">" . HTMLLoader::escapeHTML( $url ) .
				"</a> (" .
				HTMLLoader::escapeHTML( $error ) . ")</li>\n";
			$alreadyReported[$url] = $index;
			$index++;
		}
		$alreadyReported = array_flip( $alreadyReported );
		$bodyHTML->assignElement( "fplistbullet3", ( empty( $urlList ) ? "&mdash;" : $urlList ) );
		if ( empty( $urlList ) ) $bodyHTML->assignElement( "reporteddisplay", "none" );
		$urls = array_diff( $urls, $alreadyReported, $notfound, $notDead );
		$checkIfDead = new PublicCheckIfDead();
		$results = $checkIfDead->areLinksDead( $urls );
		$errors = $checkIfDead->getErrors();
		$whitelisted = [];
		if ( USEADDITIONALSERVERS === true ) {
			$toValidate = [];
			foreach ( $urls as $tid => $url ) {
				if ( $results[$url] === true ) {
					$toValidate[] = $url;
				}
			}
			if ( !empty( $toValidate ) ) {
				foreach ( explode( "\n", CIDSERVERS ) as $server ) {
					if ( empty( $toValidate ) ) break;
					$serverResults = API::runCIDServer( $server, $toValidate );
					$toValidate = array_flip( $toValidate );
					foreach ( $serverResults['results'] as $surl => $sResult ) {
						if ( $surl == "errors" ) continue;
						if ( $sResult === false ) {
							$whitelisted[] = $surl;
							unset( $toValidate[$surl] );
						} else {
							$errors[$surl] = $serverResults['results']['errors'][$surl];
						}
					}
					$toValidate = array_flip( $toValidate );
				}
			}
		}
		foreach ( $urls as $id => $url ) {
			// Only a link that was seen working resets its domain.  One that could not be judged (null), for example because
			// the site turns our checker away, goes to the reviewers like a dead one.
			if ( ( $results[$url] ?? null ) === false ) {
				$toReset[] = $url;
			} else {
				if ( !in_array( $url, $whitelisted ) ) {
					$toReport[] = $url;
				} else $toWhitelist[] = $url;
			}
		}
		$urlList = "";
		foreach ( array_merge( $toReset, $toWhitelist ) as $url ) {
			$urlList .= "<li><a href=\"" . HTMLLoader::escapeURLAttribute( $url ) . "\">" . HTMLLoader::escapeHTML( $url ) . "</a></li>\n";
		}
		$bodyHTML->assignElement( "fplistbullet2", ( empty( $urlList ) ? "&mdash;" : $urlList ) );
		if ( empty( $urlList ) ) $bodyHTML->assignElement( "toresetdisplay", "none" );
		$urlList = "";
		foreach ( $toReport as $url ) {
			$urlList .= "<li><a href=\"" . HTMLLoader::escapeURLAttribute( $url ) . "\">" . HTMLLoader::escapeHTML( $url ) . "</a> (" .
				( isset( $errors[$url] ) ? $errors[$url] : "{{{unknownerror}}}" ) . ")</li>\n";
		}
		$bodyHTML->assignElement( "fplistbullet1", ( empty( $urlList ) ? "&mdash;" : $urlList ) );
		if ( empty( $urlList ) ) $bodyHTML->assignElement( "toreportdisplay", "none" );
		if ( empty( $toReport ) && empty( $toReset ) && empty( $toWhitelist ) ) {
			$bodyHTML->assignElement( "submitdisable", " disabled=\"disabled\"" );
		}
		$_SESSION['precheckedfplistsrorted']['toreport'] = $toReport;
		$_SESSION['precheckedfplistsrorted']['toreporterrors'] = $errors;
		$_SESSION['precheckedfplistsrorted']['toreset'] = $toReset;
		$_SESSION['precheckedfplistsrorted']['towhitelist'] = $toWhitelist;
		$_SESSION['precheckedfplistsrorted']['alreadyreported'] = $alreadyReported;
		$_SESSION['precheckedfplistsrorted']['notfound'] = $notfound;
		$_SESSION['precheckedfplistsrorted']['notdead'] = $notDead;
		$_SESSION['precheckedfplistsrorted']['toreporthash'] =
			md5( CONSUMERSECRET . ACCESSSECRET . implode( ":", $toReport ) );
		$_SESSION['precheckedfplistsrorted']['toreporterrorshash'] =
			md5( CONSUMERSECRET . ACCESSSECRET . implode( ":", $errors ) );
		$_SESSION['precheckedfplistsrorted']['toresethash'] =
			md5( CONSUMERSECRET . ACCESSSECRET . implode( ":", $toReset ) );
		$_SESSION['precheckedfplistsrorted']['towhitelisthash'] =
			md5( CONSUMERSECRET . ACCESSSECRET . implode( ":", $toWhitelist ) );
		$_SESSION['precheckedfplistsrorted']['alreadyreportedhash'] =
			md5( CONSUMERSECRET . ACCESSSECRET . implode( ":", $alreadyReported ) );
		$_SESSION['precheckedfplistsrorted']['notfoundhash'] =
			md5( CONSUMERSECRET . ACCESSSECRET . implode( ":", $notfound ) );
		$_SESSION['precheckedfplistsrorted']['notdeadhash'] =
			md5( CONSUMERSECRET . ACCESSSECRET . implode( ":", $notDead ) );
		$_SESSION['precheckedfplistsrorted']['finalhash'] =
			md5( $_SESSION['precheckedfplistsrorted']['toreporthash'] .
				$_SESSION['precheckedfplistsrorted']['toreporterrorshash'] .
				$_SESSION['precheckedfplistsrorted']['toresethash'] .
				$_SESSION['precheckedfplistsrorted']['towhitelisthash'] .
				$_SESSION['precheckedfplistsrorted']['alreadyreportedhash'] .
				$_SESSION['precheckedfplistsrorted']['notfoundhash'] .
				$_SESSION['precheckedfplistsrorted']['notdeadhash'] .
				$oauthObject->getChecksumToken()
			);
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{fpreporter}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

/**
 * Describe a URL's live state for the API
 *
 * A domain's setting decides the outcome, except that a URL marked as permanently dead stays dead on a whitelisted domain.
 * This matches how the bot treats the URL.
 *
 * @param int|string $liveState The URL's stored live state
 * @param int|string|null $paywallStatus The stored status of the URL's domain
 *
 * @return array The state the bot acts on, the level that decided it ("url" or "domain"), the URL's own state, and the
 * domain's state
 */
function describeURLLiveState( $liveState, $paywallStatus ) {
	switch ( (int)$liveState ) {
		case 0:
			$urlState = "dead";
			break;
		case 1:
		case 2:
			$urlState = "dying";
			break;
		case 3:
			$urlState = "alive";
			break;
		case 5:
			$urlState = "paywalled";
			break;
		case 6:
			$urlState = "blacklisted";
			break;
		case 7:
			$urlState = "whitelisted";
			break;
		default:
			$urlState = "unknown";
	}
	switch ( (int)$paywallStatus ) {
		case 1:
			$domainState = "paywalled";
			break;
		case 2:
			$domainState = "blacklisted";
			break;
		case 3:
			$domainState = "whitelisted";
			break;
		default:
			$domainState = "none";
	}
	$state = $urlState;
	$level = "url";
	if ( $domainState == "paywalled" && $urlState == "paywalled" ) {
		$level = "domain";
	} elseif ( $domainState == "blacklisted" ) {
		$state = "blacklisted";
		$level = "domain";
	} elseif ( $domainState == "whitelisted" && $urlState != "blacklisted" ) {
		$state = "whitelisted";
		$level = "domain";
	}

	return [ $state, $level, $urlState, $domainState ];
}

function loadURLData( &$jsonOut ) {
	global $dbObject, $loadedArguments;
	$checkIfDead = new CheckIfDead();
	$jsonOut['arguments'] = $loadedArguments;
	if ( empty( $loadedArguments['offset'] ) || !is_numeric( substr( $loadedArguments['offset'], 1 ) ) ) {
		$loadedArguments['offset'] = "A0";
	}
	if ( empty( $loadedArguments['urls'] ) && empty( $loadedArguments['urlids'] ) &&
		!isset( $loadedArguments['hasarchive'] ) &&
		empty( $loadedArguments['livestate'] ) && empty( $loadedArguments['isarchived'] ) &&
		!isset( $loadedArguments['reviewed'] )
	) {
		$jsonOut['missingvalue'] = "urls|urlids";
		$jsonOut['errormessage'] =
			"The parameter \"urls\" or \"urlids\" is a newline separated list of URLs or URL IDs to lookup that is required for this request, or the search is narrowed with the filtering parameters.";

		return false;
	} elseif ( empty( $loadedArguments['urls'] ) && empty( $loadedArguments['urlids'] ) ) {
		$pfetchSQL = $fetchSQL =
			"SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_paywall ON " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id=" . DB::quoteIdentifier( DB ) . ".externallinks_paywall.paywall_id WHERE";
	} else {
		if ( !empty( $loadedArguments['urlids'] ) ) {
			$urls = explode( "\n", $loadedArguments['urlids'] );
			$urls = array_map( 'intval', $urls );
			if ( !is_array( $urls ) ) {
				$jsonOut['missingvalue'] = "urlids";
				$jsonOut['errormessage'] = "The parameter \"urlids\" has bad data that can't be processed.";

				return false;
			}
			$pfetchSQL = $fetchSQL =
				"SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_paywall ON " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id=" . DB::quoteIdentifier( DB ) . ".externallinks_paywall.paywall_id WHERE `url_id` IN ( '";
			$pfetchSQL = $fetchSQL .= implode( "', '", $urls ) . "' )";
		} else {
			$urls = explode( "\n", $loadedArguments['urls'] );
			if ( !is_array( $urls ) ) {
				$jsonOut['missingvalue'] = "urls";
				$jsonOut['errormessage'] = "The parameter \"urls\" has bad data that can't be processed.";

				return false;
			}
			$pfetchSQL = $fetchSQL =
				"SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_paywall ON " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id=" . DB::quoteIdentifier( DB ) . ".externallinks_paywall.paywall_id WHERE `url` IN ( '";
			$normalizedurls = [];
			foreach ( $urls as $i => $url ) {
				if ( !empty( $url ) ) {
					$normalizedurls[$i] =
						$dbObject->sanitize( $checkIfDead->sanitizeURL( $url, true ) );
				}
			}
			$fetchSQL .= implode( "', '", $normalizedurls ) . "' )";
		}
	}
	if ( isset( $loadedArguments['hasarchive'] ) ) {
		if ( strlen( substr( $fetchSQL, strpos( $fetchSQL, "WHERE" ) ) ) > 5 ) {
			$pfetchSQL = $fetchSQL .= " AND";
		}
		$pfetchSQL = $fetchSQL .= ' `has_archive` = ' . (int)(bool)(int)$loadedArguments['hasarchive'];
	}
	if ( !empty( $loadedArguments['livestate'] ) ) {
		$liveStates = explode( "|", $loadedArguments['livestate'] );
		$global = [];
		$paywall = [];
		foreach ( $liveStates as $state ) {
			switch ( $state ) {
				case "dead":
					$global[] = 0;
					break;
				case "dying":
					$global[] = 1;
					$global[] = 2;
					break;
				case "alive":
					$global[] = 3;
					break;
				case "paywall":
					$global[] = 5;
					break;
				case "whitelisted":
					$global[] = 7;
					$paywall[] = 3;
					break;
				case "blacklisted":
					$global[] = 6;
					$paywall[] = 2;
					break;
				case "unknown":
					$global[] = 4;
					break;
				default:
					break;
			}
		}
		if ( !empty( $paywall ) ) {
			$paywallSQL =
				"SELECT paywall_id FROM " . DB::quoteIdentifier( DB ) . ".externallinks_paywall WHERE `paywall_status` IN (" . implode( ", ", $paywall ) .
				")";
		}
		$filter = "(";
		if ( isset( $global ) ) $filter .= " `live_state` IN (" . implode( ", ", $global ) . ")";
		if ( isset( $paywallSQL ) ) {
			if ( isset( $global ) ) $filter .= " AND";
			$filter .= " " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id NOT IN ($paywallSQL)";
		}
		$filter .= " )";
		if ( strlen( substr( $fetchSQL, strpos( $fetchSQL, "WHERE" ) ) ) > 5 ) {
			$pfetchSQL = $fetchSQL .= " AND";
		}
		$fetchSQL .= " $filter";
		if ( isset( $paywallSQL ) ) {
			$pfetchSQL .= " " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id IN ($paywallSQL)";
		}
	}
	if ( !empty( $loadedArguments['isarchived'] ) ) {
		switch ( $loadedArguments['isarchived'] ) {
			case "yes":
				$states = [ 1 ];
				break;
			case "no":
				$states = [ 0 ];
				break;
			case "unknown":
				$states = [ 2 ];
				break;
			case "missing":
				$states = [ 2, 0 ];
				break;
			default:
				// An unknown value finds nothing
				$states = [];
				break;
		}
		if ( strlen( substr( $fetchSQL, strpos( $fetchSQL, "WHERE" ) ) ) > 5 ) {
			$fetchSQL .= " AND";
			$pfetchSQL .= " AND";
		}
		$fetchSQL .= " `archived` IN ( " . implode( ", ", $states ) . " )";
		$pfetchSQL .= " `archived` IN ( " . implode( ", ", $states ) . " )";
	}
	if ( isset( $loadedArguments['reviewed'] ) ) {
		if ( strlen( substr( $fetchSQL, strpos( $fetchSQL, "WHERE" ) ) ) > 5 ) {
			$fetchSQL .= " AND";
			$pfetchSQL .= " AND";
		}
		$fetchSQL .= ' `reviewed` = ' . (int)(bool)(int)$loadedArguments['reviewed'];
		$pfetchSQL .= ' `reviewed` = ' . (int)(bool)(int)$loadedArguments['reviewed'];
	}
	if ( !empty( $loadedArguments['offset'] ) && is_numeric( substr( $loadedArguments['offset'], 1 ) ) ) {
		if ( strlen( substr( $fetchSQL, strpos( $fetchSQL, "WHERE" ) ) ) > 5 ) {
			$fetchSQL .= " AND";
			$pfetchSQL .= " AND";
		}
		if ( isset( $paywallSQL ) && substr( $loadedArguments['offset'], 0, 1 ) != "B" ) {
			$pfetchSQL .= ' `url_id` >= ' .
				substr( $loadedArguments['offset'],
					1
				);
		} else $fetchSQL .= ' `url_id` >= ' . substr( $loadedArguments['offset'], 1 );
	}
	if ( !isset( $paywallSQL ) ||
		substr( $loadedArguments['offset'], 0, 1 ) == "B"
	) {
		$fetchSQL .= " ORDER BY `url_id` ASC LIMIT 1001;";
	} else $pfetchSQL .= " ORDER BY `url_id` ASC LIMIT 1001;";
	if ( isset( $paywallSQL ) && !empty( $loadedArguments['offset'] ) &&
		substr( $loadedArguments['offset'], 0, 1 ) != "B"
	) {
		$res = $dbObject->queryDB( $pfetchSQL );
		$usedPaywall = true;
	} else {
		$res = $dbObject->queryDB( $fetchSQL );
		$usedPaywall = false;
	}
	if ( $res ) {
		$jsonOut['urls'] = [];
		$counter = 0;
		$reviewedList = [];
		resultcycler:
		while ( $result = $res->fetch_assoc() ) {
			$counter++;
			if ( isset( $normalizedurls ) ) $i = array_search( $result['url'], $normalizedurls );
			if ( $counter > 1000 ) {
				$nextPage = $result['url_id'];
				continue;
			}
			if ( $result['has_archive'] == 1 ) {
				$tArray['archive'] = $result['archive_url'];
				$tArray['snapshottime'] = $result['archive_time'];
			} else {
				$tArray = [];
			}
			[ $state, $level, $urlState, $domainState ] =
				describeURLLiveState( $result['live_state'], $result['paywall_status'] );
			switch ( $result['archived'] ) {
				case 0:
					$archived = false;
					break;
				case 1:
					$archived = true;
					break;
				case 2:
				default:
					$archived = null;
					break;
			}
			$jsonOut['urls'][$result['url_id']] = [
				'id' => $result['url_id'], 'url' => isset( $normalizedurls ) ? $urls[$i] : $result['url'],
				'normalizedurl' => $result['url'], 'accesstime' => $result['access_time'],
				'hasarchive' => (bool)$result['has_archive'], 'live_state' => $state, 'state_level' => $level,
				'url_live_state' => $urlState, 'domain_live_state' => $domainState,
				'lastheartbeat' => $result['last_deadCheck'], 'assumedarchivable' => (bool)$result['archivable'],
				'archived' => $archived, 'attemptedarchivingerror' => $result['archive_failure'],
				'reviewed' => (bool)$result['reviewed']
			];
			$jsonOut['urls'][$result['url_id']] = array_merge( $jsonOut['urls'][$result['url_id']], $tArray );
			if ( (bool)$result['reviewed'] === true ) $reviewedList[] = $result['url_id'];
		}
		if ( $counter < 1000 && isset( $paywallSQL ) && $usedPaywall !== false ) {
			$fetchSQL .= ' `url_id` >= 0';
			$fetchSQL .= " ORDER BY `url_id` ASC LIMIT 1001;";
			$res = $dbObject->queryDB( $fetchSQL );
			$usedPaywall = false;
			goto resultcycler;
		}
		if ( !empty( $reviewedList ) ) {
			$logSQL =
				"SELECT `user_name`, `log_timestamp`, `log_object` FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog.log_user=" . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.user_link_id WHERE `log_object` IN (" .
				implode( ", ", $reviewedList ) . ") AND `log_action` = 'changearchive' ORDER BY `log_timestamp` DESC;";
			$done = [];
			if ( $res2 = $dbObject->queryDB( $logSQL ) ) {
				while ( $result2 = $res2->fetch_assoc() ) {
					if ( !in_array( $result2['log_object'], $done ) ) {
						$done[] = $result2['log_object'];
						$jsonOut['urls'][$result2['log_object']]['reviewedby'] = $result2['user_name'];
						$jsonOut['urls'][$result2['log_object']]['reviewedon'] = $result2['log_timestamp'];
					}
				}
			}
		}
		if ( $counter == 0 ) {
			$jsonOut['requesterror'] = "404";
			$jsonOut['errormessage'] =
				"The requested query didn't yield any results.  They're may be an issue with the DB or the requested parameters don't yield any values.";
			unset( $jsonOut['urls'] );
		}
		if ( $counter > 1000 ) {
			if ( isset( $paywallSQL ) && $usedPaywall === false ) {
				$jsonOut['continue'] = "B$nextPage";
			} else $jsonOut['continue'] = "A$nextPage";
		}
	} else {
		$jsonOut['requesterror'] = "404";
		$jsonOut['errormessage'] =
			"The requested query didn't yield any results.  They're may be an issue with the DB or the requested parameters don't yield any values.";
	}

	return;
}

function loadURLsfromPages( &$jsonOut ) {
	global $dbObject, $loadedArguments;
	$checkIfDead = new CheckIfDead();
	$jsonOut['arguments'] = $loadedArguments;
	if ( empty( $loadedArguments['offset'] ) || !is_numeric( $loadedArguments['offset'] ) ) {
		$loadedArguments['offset'] = "0";
	}
	if ( !empty( $loadedArguments['pageids'] ) ) {
		if ( !empty( $loadedArguments['pageids'] ) ) {
			$pageIDs = explode( "|", $loadedArguments['pageids'] );
			$pageIDs = array_map( 'intval', $pageIDs );
		} else {
			$pageIDs = [];
			if ( USEWIKIDB !== false && !empty( PAGETABLE ) &&
				( $db = mysqli_init() ) &&
				mysqli_real_connect( $db, WIKIHOST, WIKIUSER, WIKIPASS, WIKIDB, WIKIPORT, '', ( WIKIDBSSL ?
					MYSQLI_CLIENT_SSL : 0 )
				)
			) {
				$pagetitles = explode( "|", $loadedArguments['pagetitles'] );
				$pagetitles = array_map( [ $dbObject, 'sanitize' ], $pagetitles );
				$wikiSQL =
					"SELECT * FROM page WHERE `page_title` IN ('" . implode( "', '", $pagetitles ) .
					"');";
				$res = mysqli_query( $db, $wikiSQL );
				while ( $result = $res->fetch_assoc() ) {
					$pageIDs[] = $result['page_id'];
				}
				mysqli_close( $db );
			} else {
				if ( USEWIKIDB !== false && !empty( PAGETABLE ) ) {
					$jsonOut['requesterror'] = "dberror";
					$jsonOut['errormessage'] =
						"The DB to the Wikipedia tables is not accessible.  Page titles and automatic bot submissions are not available for this request.";
				}
			}
		}
		$fetchSQL = "SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_" . WIKIPEDIA . " LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_global ON " . DB::quoteIdentifier( DB ) . ".externallinks_" .
			WIKIPEDIA .
			".url_id = " . DB::quoteIdentifier( DB ) . ".externallinks_global.url_id LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_paywall ON " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id = " . DB::quoteIdentifier( DB ) . ".externallinks_paywall.paywall_id WHERE `pageid` IN (" .
			implode( ", ", $pageIDs ) . ") AND ";
		$fetchSQL .= ' ' . DB::quoteIdentifier( DB ) . '.externallinks_global.`url_id` >= ' . $dbObject->sanitize( $loadedArguments['offset'] );
		$fetchSQL .= " ORDER BY " . DB::quoteIdentifier( DB ) . ".externallinks_global.`url_id` ASC LIMIT 1001;";
		$res = $dbObject->queryDB( $fetchSQL );
		if ( $res ) {
			$jsonOut['urls'] = [];
			$counter = 0;
			$reviewedList = [];
			while ( $result = $res->fetch_assoc() ) {
				$counter++;
				if ( $counter > 1000 ) {
					$nextPage = $result['url_id'];
					continue;
				}
				if ( $result['has_archive'] == 1 ) {
					$tArray['archive'] = $result['archive_url'];
					$tArray['snapshottime'] = $result['archive_time'];
				} else {
					$tArray = [];
				}
				[ $state, $level, $urlState, $domainState ] =
					describeURLLiveState( $result['live_state'], $result['paywall_status'] );
				switch ( $result['archived'] ) {
					case 0:
						$archived = false;
						break;
					case 1:
						$archived = true;
						break;
					case 2:
					default:
						$archived = null;
						break;
				}
				if ( !isset( $jsonOut['urls'][$result['url_id']] ) ) {
					$jsonOut['urls'][$result['url_id']] = [
						'id' => $result['url_id'], 'url' => $result['url'],
						'normalizedurl' => $result['url'], 'accesstime' => $result['access_time'],
						'hasarchive' => (bool)$result['has_archive'], 'live_state' => $state,
						'state_level' => $level,
						'url_live_state' => $urlState, 'domain_live_state' => $domainState,
						'lastheartbeat' => $result['last_deadCheck'],
						'assumedarchivable' => (bool)$result['archivable'],
						'archived' => $archived, 'attemptedarchivingerror' => $result['archive_failure'],
						'reviewed' => (bool)$result['reviewed'], 'pageids' => [ $result['pageid'] ]
					];
					$jsonOut['urls'][$result['url_id']] = array_merge( $jsonOut['urls'][$result['url_id']], $tArray );
					if ( (bool)$result['reviewed'] === true ) $reviewedList[] = $result['url_id'];
				} else {
					$jsonOut['urls'][$result['url_id']]['pageids'][] = $result['pageid'];
				}
			}
			if ( !empty( $reviewedList ) ) {
				$logSQL =
					"SELECT `user_name`, `log_timestamp`, `log_object` FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog.log_user=" . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.user_link_id WHERE `log_object` IN (" .
					implode( ", ", $reviewedList ) .
					") AND `log_action` = 'changearchive' ORDER BY `log_timestamp` DESC;";
				$done = [];
				if ( $res2 = $dbObject->queryDB( $logSQL ) ) {
					while ( $result2 = $res2->fetch_assoc() ) {
						if ( !in_array( $result2['log_object'], $done ) ) {
							$done[] = $result2['log_object'];
							$jsonOut['urls'][$result2['log_object']]['reviewedby'] = $result2['user_name'];
							$jsonOut['urls'][$result2['log_object']]['reviewedon'] = $result2['log_timestamp'];
						}
					}
				}
			}
			if ( $counter == 0 ) {
				$jsonOut['requesterror'] = "404";
				$jsonOut['errormessage'] =
					"The requested query didn't yield any results.  There may be an issue with the DB or the requested parameters don't yield any values.";
				unset( $jsonOut['urls'] );
			}
			if ( $counter > 1000 ) {
				$jsonOut['continue'] = $nextPage;
			}
		} else {
			$jsonOut['requesterror'] = "404";
			$jsonOut['errormessage'] =
				"The requested query didn't yield any results.  There may be an issue with the DB or the requested parameters don't yield any values.";
		}
	} else {
		$jsonOut['missingvalue'] = "pageids";
		$jsonOut['errormessage'] =
			"The \"pageids\" is a pipe separated list of page IDs that must be supplied to complete this request.";
	}
}

function loadPagesFromURL( &$jsonOut ) {
	global $dbObject, $loadedArguments;
	$checkIfDead = new CheckIfDead();
	$jsonOut['arguments'] = $loadedArguments;
	if ( empty( $loadedArguments['offset'] ) || !is_numeric( $loadedArguments['offset'] ) ) {
		$loadedArguments['offset'] = "0";
	}
	if ( !empty( $loadedArguments['url'] ) || !empty( $loadedArguments['urlid'] ) ) {
		if ( !empty( $loadedArguments['urlid'] ) ) {
			$sqlPages = "SELECT pageid FROM " . DB::quoteIdentifier( DB ) . ".externallinks_" . WIKIPEDIA . " WHERE `url_id` = " . intval( $loadedArguments['urlid'] );
		} else {
			$loadedArguments['url'] = $checkIfDead->sanitizeURL( $loadedArguments['url'], true );
			$sqlPages =
				"SELECT pageid FROM " . DB::quoteIdentifier( DB ) . ".externallinks_" . WIKIPEDIA . " LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_global ON " . DB::quoteIdentifier( DB ) . ".externallinks_" .
				WIKIPEDIA . ".url_id = " . DB::quoteIdentifier( DB ) . ".externallinks_global.url_id WHERE `url` = '" .
				$dbObject->sanitize( $loadedArguments['url'] ) . "'";
		}
		$sqlPages .= ' AND `pageid` >= ' . $dbObject->sanitize( $loadedArguments['offset'] );
		$sqlPages .= " ORDER BY `pageid` ASC LIMIT 1001;";
		if ( $res = $dbObject->queryDB( $sqlPages ) ) {
			$toFetch = [];
			$pages = [];
			$counter = 0;
			while ( $result = $res->fetch_assoc() ) {
				$counter++;
				if ( $counter > 1000 ) {
					$nextPage = $result['pageid'];
					continue;
				}
				$toFetch[] = $result['pageid'];
			}
			$_SESSION['urlpagelist'] = [];
			if ( USEWIKIDB !== false && !empty( PAGETABLE ) &&
				( $db = mysqli_init() ) &&
				mysqli_real_connect( $db, WIKIHOST, WIKIUSER, WIKIPASS, WIKIDB, WIKIPORT, '', ( WIKIDBSSL ?
					MYSQLI_CLIENT_SSL : 0 )
				)
			) {
				$wikiSQL = "SELECT * FROM page WHERE `page_id` IN (" . implode( ",", $toFetch ) . ");";
				$res = mysqli_query( $db, $wikiSQL );
				$jsonOut['pages'] = [];
				while ( $result = $res->fetch_assoc() ) {
					$jsonOut['pages'][$result['page_id']] = $result;
					$_SESSION['urlpagelist'][] = str_replace( "_", " ", $result['page_title'] );
				}
				mysqli_close( $db );
			} else {
				if ( USEWIKIDB !== false && !empty( PAGETABLE ) ) {
					$jsonOut['requesterror'] = "dberror";
					$jsonOut['errormessage'] =
						"The DB to the Wikipedia tables is not accessible.  Page titles and automatic bot submissions are not available for this request.";
				}
			}
			if ( $counter > 1000 ) {
				$jsonOut['continue'] = $nextPage;
			}
		}
	} else {
		$jsonOut['missingvalue'] = "url OR urlid";
		$jsonOut['errormessage'] =
			"Either the \"url\" or the \"urlid\" must be supplied to complete this request.  URL ID is recommended.";
	}

	return;
}

function loadURLInterface() {
	global $mainHTML, $userObject, $dbObject, $loadedArguments, $accessibleWikis;
	$checkIfDead = new CheckIfDead();
	if ( !validatePermission( "changeurldata", false ) ) {
		loadPermissionError( "changeurldata" );

		return;
	}
	$bodyHTML = new HTMLLoader( "urlinterface", $userObject->getLanguage() );
	$dateFormats = DB::getConfiguration( WIKIPEDIA, "wikiconfig", "dateformat" );
	if ( !empty( $loadedArguments['url'] ) ) {
		if ( is_numeric( $loadedArguments['url'] ) ) {
			$sqlURL =
				"SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_paywall ON " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id=" . DB::quoteIdentifier( DB ) . ".externallinks_paywall.paywall_id WHERE `url_id` = '" .
				$dbObject->sanitize( $loadedArguments['url'] ) . "';";
		} else {
			$loadedArguments['url'] = $checkIfDead->sanitizeURL( $loadedArguments['url'], true );
			if ( API::isArchive( $loadedArguments['url'], $tmp ) ) {
				$loadedArguments['url'] = $tmp['url'];
			}
			$sqlURL =
				"SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global LEFT JOIN " . DB::quoteIdentifier( DB ) . ".externallinks_paywall ON " . DB::quoteIdentifier( DB ) . ".externallinks_global.paywall_id=" . DB::quoteIdentifier( DB ) . ".externallinks_paywall.paywall_id WHERE `url` = '" .
				$dbObject->sanitize( $loadedArguments['url'] ) . "';";
		}
		if ( ( $res = $dbObject->queryDB( $sqlURL ) ) && ( $result = $res->fetch_assoc() ) ) {
			$res->free();
			if ( is_numeric( $loadedArguments['url'] ) ) $loadedArguments['url'] = $result['url'];
			$bodyHTML->assignElement( "urlid", $result['url_id'] );
			$bodyHTML->assignElement( "urlformdisplaycontrol", "block" );
			$bodyHTML->assignAfterElement( "accesstime",
				( (int)strtotime( (string)$result['access_time'] ) > 0 ?
					DataGenerator::strftime( $dateFormats['syntax']['@default']['format'],
						(int)strtotime( $result['access_time'] )
					) :
					"" )
			);
			if ( !validatePermission( "alteraccesstime", false ) ) {
				$bodyHTML->assignElement( "accesstimedisabled", " disabled=\"disabled\"" );
			}
			$bodyHTML->assignElement( "deadchecktime", ( (int)strtotime( (string)$result['last_deadCheck'] ) > 0 ?
				DataGenerator::strftime( $dateFormats['syntax']['@default']['format'],
					(int)strtotime( $result['last_deadCheck'] )
				) : "{{{none}}}" )
			);
			if ( $result['archived'] == 2 ) {
				$bodyHTML->assignElement( "archived", "{{{unknown}}}" );
				$bodyHTML->assignElement( "archivedhasstatus", "default" );
				$bodyHTML->assignElement( "archivedglyphicon", "question" );
			} elseif ( $result['archived'] == 1 ) {
				$bodyHTML->assignElement( "archived", "{{{yes}}}" );
				$bodyHTML->assignElement( "archivedhasstatus", "success" );
				$bodyHTML->assignElement( "archivedglyphicon", "ok" );
			} elseif ( $result['archived'] == 0 ) {
				$bodyHTML->assignElement( "archived", "{{{no}}}" );
				$bodyHTML->assignElement( "archivedhasstatus", "error" );
				$bodyHTML->assignElement( "archivedglyphicon", "remove" );
			}
			$selectorRestricted =
			$selector = "<select id=\"livestateselect\" name=\"livestateselect\" class=\"form-control\">\n";
			$selector .= "<option value=\"0\" {{{{0selected}}}} {{{{0disabled}}}}>{{{dead}}}</option>\n";
			$selector .= "{{{{dyingselector}}}}\n";
			$selector .= "<option value=\"3\" {{{{3selected}}}} {{{{3disabled}}}}>{{{alive}}}</option>\n";
			$selector .= "{{{{unknownselector}}}}\n";
			$selector .= "<option value=\"5\" {{{{5selected}}}} {{{{5disabled}}}}>{{{paywall}}}</option>\n";
			$selectorRestricted .= "<option value=\"6\" {{{{6selected}}}} {{{{6disabled}}}}>{{{blacklisted}}}</option>\n";
			$selector .= "<option value=\"6\" {{{{6selected}}}} {{{{6disabled}}}}>{{{blacklisted}}}</option>\n";
			$selectorRestricted .= "<option value=\"7\" {{{{7selected}}}} {{{{7disabled}}}}>{{{whitelisted}}}</option>\n";
			$selector .= "<option value=\"7\" {{{{7selected}}}} {{{{7disabled}}}}>{{{whitelisted}}}</option>\n";
			$selectorRestricted .= "</select>";
			$selector .= "</select>";
			if ( $result['paywall_status'] < 2 ) {
				$selectorHTML = new HTMLLoader( $selector, $userObject->getLanguage() );
			} else $selectorHTML = new HTMLLoader( $selectorRestricted, $userObject->getLanguage() );
			$lockSelector = false;
			switch ( $result['paywall_status'] ) {
				case 1:
					if ( $result['live_state'] == 5 ) {
						$bodyHTML->assignElement( "livestatehasstatus", "warning" );
						$bodyHTML->assignElement( "livestateglyphicon", "lock" );
						$bodyHTML->assignElement( "livestate", "{{{paywall}}}" );
						// $lockSelector = true;
					}
					break;
				case 2:
					if ( !validatePermission( 'deblacklisturls', false ) ) $lockSelector = true;
					if ( $result['live_state'] < 6 ) {
						$bodyHTML->assignElement( "livestatehasstatus", "error" );
						$bodyHTML->assignElement( "livestateglyphicon", "thumbs-down" );
						$bodyHTML->assignElement( "livestate", "{{{blacklisted}}}" );
						$selectorHTML->assignElement( "6selected", "selected" );
						break;
					}
				case 3:
					if ( !validatePermission( 'dewhitelisturls', false ) ) $lockSelector = true;
					if ( $result['live_state'] < 6 ) {
						$bodyHTML->assignElement( "livestatehasstatus", "success" );
						$bodyHTML->assignElement( "livestateglyphicon", "thumbs-up" );
						$bodyHTML->assignElement( "livestate", "{{{whitelisted}}}" );
						$selectorHTML->assignElement( "7selected", "selected" );
						break;
					}
			}
			switch ( $result['live_state'] ) {
				case 0:
					$bodyHTML->assignElement( "livestatehasstatus", "error" );
					$bodyHTML->assignElement( "livestateglyphicon", "remove-sign" );
					$bodyHTML->assignElement( "livestate", "{{{dead}}}" );
					$selectorHTML->assignElement( "0selected", "selected" );
					break;
				case 1:
				case 2:
					$bodyHTML->assignElement( "livestatehasstatus", "warning" );
					$bodyHTML->assignElement( "livestateglyphicon", "warning-sign" );
					$bodyHTML->assignElement( "livestate", "{{{dying}}}" );
					$selectorHTML->assignElement( "dyingselector",
						"<option value=\"{$result['live_state']}\" disabled=\"disabled\" selected>{{{dying}}}</option>"
					);
					break;
				case 3:
					$bodyHTML->assignElement( "livestatehasstatus", "success" );
					$bodyHTML->assignElement( "livestateglyphicon", "ok-sign" );
					$bodyHTML->assignElement( "livestate", "{{{alive}}}" );
					$selectorHTML->assignElement( "3selected", "selected" );
					break;
				case 4:
					$bodyHTML->assignElement( "livestatehasstatus", "default" );
					$bodyHTML->assignElement( "livestateglyphicon", "question-sign" );
					$selectorHTML->assignElement( "unknownselector",
						"<option value=\"{$result['live_state']}\" disabled=\"disabled\" selected>{{{unknown}}}</option>"
					);
					$bodyHTML->assignElement( "livestate", "{{{unknown}}}" );
					break;
				case 5:
					$bodyHTML->assignElement( "livestatehasstatus", "warning" );
					$bodyHTML->assignElement( "livestateglyphicon", "lock" );
					$bodyHTML->assignElement( "livestate", "{{{paywall}}}" );
					$selectorHTML->assignElement( "5selected", "selected" );
					// if( $result['paywall_status'] == 1 ) $lockSelector = true;
					break;
				case 6:
					$bodyHTML->assignElement( "livestatehasstatus", "error" );
					$bodyHTML->assignElement( "livestateglyphicon", "thumbs-down" );
					$bodyHTML->assignElement( "livestate", "{{{blacklisted}}}" );
					$selectorHTML->assignElement( "6selected", "selected" );
					if ( !validatePermission( "deblacklisturls", false ) ) {
						$selectorHTML->assignElement( "0disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "3disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "5disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "7disabled", "disabled=\"disabled\"" );
					}
					break;
				case 7:
					$bodyHTML->assignElement( "livestatehasstatus", "success" );
					$bodyHTML->assignElement( "livestateglyphicon", "thumbs-up" );
					$bodyHTML->assignElement( "livestate", "{{{whitelisted}}}" );
					$selectorHTML->assignElement( "7selected", "selected" );
					if ( !validatePermission( "dewhitelisturls", false ) ) {
						$selectorHTML->assignElement( "0disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "3disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "5disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "6disabled", "disabled=\"disabled\"" );
					}
					break;
				default:
					$bodyHTML->assignElement( "livestatehasstatus", "default" );
					$bodyHTML->assignElement( "livestateglyphicon", "question-sign" );
					$bodyHTML->assignElement( "livestate", "{{{unknown}}}" );
					$selectorHTML->assignElement( "unknownselector",
						"<option value=\"{$result['live_state']}\" disabled=\"disabled\" selected>{{{unknown}}}</option>"
					);
					break;
			}
			if ( !validatePermission( "blacklisturls", false ) ) {
				$selectorHTML->assignElement( "6disabled", "disabled=\"disabled\"" );
			}
			if ( !validatePermission( "whitelisturls", false ) ) {
				$selectorHTML->assignElement( "7disabled", "disabled=\"disabled\"" );
			}
			$selectorHTML->finalize();
			if ( $lockSelector === false ) {
				$bodyHTML->assignElement( "livestateselect",
					$selectorHTML->getLoadedTemplate()
				);
			}
			if ( !is_null( $result['archive_url'] ) ) {
				$bodyHTML->assignElement( "archiveurlvalue",
				" value=\"" . HTMLLoader::escapeHTML( $result['archive_url'], ENT_QUOTES ) . "\""
				);
				$bodyHTML->assignElement( "snapshottime",
					DataGenerator::strftime( $dateFormats['syntax']['@default']['format'],
						strtotime( (string)$result['archive_time'] )
					)
				);
			} else {
				$bodyHTML->assignElement( "snapshottime", "&mdash;" );
			}
			if ( !validatePermission( "alterarchiveurl", false ) ) {
				$bodyHTML->assignElement( "archiveurldisabled", " disabled=\"disabled\"" );
			}
			if ( !validatePermission( "overridearchivevalidation", false ) ) {
				$bodyHTML->assignElement( "overridearchivevalidationsuppression",
					"style=\"display:none\" disabled=\"disabled\""
				);
			}
			$sqlPages = "SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_" . WIKIPEDIA . " WHERE `url_id` = " . $result['url_id'];
			$logURL = "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE (`log_type` = 'urldata' AND `log_object` = '" .
				$result['url_id'] . "') OR (`log_type` = 'domaindata' AND `log_object` = '" .
				$result['paywall_id'] . "') ORDER BY `log_timestamp` ASC;";
			$auditURL =
				"SELECT scan_time, scanned_dead, reported_code, reported_error FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_scan_log WHERE `url_id` = {$result['url_id']} ORDER BY scan_id ASC;";
			if ( $res = $dbObject->queryDB( $sqlPages ) ) {
				$toFetch = [];
				$pages = [];
				while ( $result = $res->fetch_assoc() ) {
					$toFetch[] = $result['pageid'];
				}
				$_SESSION['urlpagelist'] = [];
				$unresolvedIDs = array_fill_keys( $toFetch, true );
				$wikiConnected = false;
				if ( USEWIKIDB !== false && !empty( PAGETABLE ) && !empty( $toFetch ) ) {
					try {
						$db = mysqli_init();
						$wikiConnected = $db && mysqli_real_connect( $db, WIKIHOST, WIKIUSER, WIKIPASS,
							WIKIDB, WIKIPORT, '', WIKIDBSSL ? MYSQLI_CLIENT_SSL : 0 );
					} catch ( mysqli_sql_exception $e ) {
						$wikiConnected = false;
					}
				}
				if ( $wikiConnected ) {
					if ( !empty( $toFetch ) ) {
						try {
							$wikiSQL = "SELECT * FROM page WHERE `page_id` IN (" . implode( ",", $toFetch ) . ");";
							$res = mysqli_query( $db, $wikiSQL );
						} catch ( mysqli_sql_exception $e ) {
							$res = false;
						}
						if ( $res === false ) {
							$mainHTML->setMessageBox( "warning", "{{{dberror}}}",
								"{{{dbqueryerror}}}"
							);
							$mainHTML->assignAfterElement( "sqlquery", $wikiSQL );
							$mainHTML->assignAfterElement( "errno", mysqli_errno( $db ) );
							$mainHTML->assignAfterElement( "errormessage", mysqli_error( $db ) );
						}
					} else $res = false;
					if ( $res ) {
						while ( $result = $res->fetch_assoc() ) {
							$pages[$result['page_id']] = ( $result['page_namespace'] != 0 ?
								API::getNamespaceName( $result['page_namespace'] ) . ":" : "" ) .
								str_replace( "_", " ", $result['page_title'] );
							unset( $unresolvedIDs[$result['page_id']] );
						}
					}
					mysqli_close( $db );
				}
				$toFetch = array_keys( $unresolvedIDs );
				if ( !empty( $toFetch ) ) {
					if ( !$wikiConnected && USEWIKIDB !== false && !empty( PAGETABLE ) ) {
						$mainHTML->setMessageBox( "warning", "{{{dberror}}}",
							"{{{wikidbconnectfailed}}}<br>Error " . mysqli_connect_errno() .
							": " . mysqli_connect_error()
						);
					}
					do {
						$url = API;
						$post = [];
						$post['format'] = "json";
						$post['action'] = "query";
						$batch = array_splice( $toFetch, 0, 50 );
						$post['pageids'] = implode( "|", $batch );
						$ch = curl_init();
						// curl_setopt( $ch, CURLOPT_COOKIEFILE, COOKIE );
						// curl_setopt( $ch, CURLOPT_COOKIEJAR, COOKIE );
						curl_setopt( $ch, CURLOPT_USERAGENT, USERAGENT );
						curl_setopt( $ch, CURLOPT_MAXCONNECTS, 100 );
						curl_setopt( $ch, CURLOPT_MAXREDIRS, 10 );
						curl_setopt( $ch, CURLOPT_ENCODING, 'gzip' );
						curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
						curl_setopt( $ch, CURLOPT_TIMEOUT, 100 );
						curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 10 );
						curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 0 );
						curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
						curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 2 );
						curl_setopt( $ch, CURLOPT_URL, $url );
						curl_setopt( $ch, CURLOPT_HTTPHEADER, [ API::generateOAuthHeader( 'POST', $url ) ] );
						curl_setopt( $ch, CURLOPT_HTTPGET, 0 );
						curl_setopt( $ch, CURLOPT_POST, 1 );
						curl_setopt( $ch, CURLOPT_POSTFIELDS, $post );
						$data = curl_exec( $ch );
						$data = json_decode( $data, true );
						if ( empty( $data['error'] ) && isset( $data['query']['pages'] ) &&
						     is_array( $data['query']['pages'] ) ) {
							foreach ( $data['query']['pages'] as $pageID => $page ) {
								if ( !is_array( $page ) ) continue;
								$pageID = filter_var( $page['pageid'] ?? $pageID, FILTER_VALIDATE_INT,
									[ 'options' => [ 'min_range' => 1 ] ] );
								if ( $pageID === false || !in_array( $pageID, $batch ) ||
								     !isset( $unresolvedIDs[$pageID] ) ) continue;
								if ( isset( $page['invalid'] ) ) continue;
								if ( !isset( $page['missing'] ) && ( !isset( $page['title'] ) ||
								     !is_string( $page['title'] ) || trim( $page['title'] ) === "" ) ) continue;
								unset( $unresolvedIDs[$pageID] );
								if ( !isset( $page['missing'] ) ) $pages[$pageID] = $page['title'];
							}
						}
					} while ( !empty( $toFetch ) );
				}
				$pagesElement = "";
				foreach ( $pages as $page ) {
					$pagesElement .= "<li><a href=\"" . $accessibleWikis[WIKIPEDIA]['rooturl'] . "wiki/" .
						HTMLLoader::escapeHTML( rawurlencode( $page ) ) . "\">" .
						HTMLLoader::escapeHTML( $page ) .
						"</a></li>\n";
					$_SESSION['urlpagelist'][] = $page;
				}
				if ( !empty( $unresolvedIDs ) ) {
					$_SESSION['urlpagelist'] = [];
					$mainHTML->setMessageBox( "warning", "{{{apierror}}}", "{{{urlpagesloadfailed}}}" );
				} else $_SESSION['urlpagelist'] = array_values( array_unique( $_SESSION['urlpagelist'] ) );
				$bodyHTML->assignElement( "foundonarticles", $pagesElement );
			}
			$logElement = "";
			if ( $res = $dbObject->queryDB( $logURL ) ) {
				$result = $res->fetch_all( MYSQLI_ASSOC );
				loadLogUsers( $result );
				foreach ( $result as $entry ) {
					$logElement .= "<li>" . getLogText( $entry ) . "</li>\n";
				}
				if ( empty( $result ) ) {
					$bodyHTML->assignElement( "logurldata", "{{{none}}}" );
				} else {
					$bodyHTML->assignElement( "logurldata", $logElement );
				}
			}
			$auditLogElement = "";
			if ( $res = $dbObject->queryDB( $auditURL ) ) {
				$result = $res->fetch_all( MYSQLI_ASSOC );
				foreach ( $result as $entry ) {
					$logObject = new HTMLLoader( "<li>" .
						DataGenerator::strftime( '%H:%M, ' .
							$dateFormats['syntax']['@default']['format'],
							strtotime( $entry['scan_time']
							)
						) .
						" - {{{auditentryshort}}}</li>\n",
						$userObject->getLanguage()
					);
					$logObject->assignAfterElement( 'httpcode', $entry['reported_code'] );
					$logObject->assignAfterElement( 'reportederror',
						HTMLLoader::escapeHTML( (string)$entry['reported_error'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
					);
					$junk = [
						0 => '{{{alive}}}',
						1 => '{{{dead}}}',
						2 => '{{{unknown}}}'
					];
					$omgThisisTooTedious = new HTMLLoader( $junk[$entry['scanned_dead']], $userObject->getLanguage() );
					$omgThisisTooTedious->finalize();
					$logObject->assignAfterElement( 'status', $omgThisisTooTedious->getLoadedTemplate() );
					$logObject->finalize();
					$auditLogElement .= $logObject->getLoadedTemplate();
				}
				if ( empty( $result ) ) {
					$bodyHTML->assignElement( "auditlogurldata", "{{{none}}}" );
				} else {
					$bodyHTML->assignElement( "auditlogurldata", $auditLogElement );
				}
			}
		} else {
			$mainHTML->setMessageBox( "danger", "{{{404url}}}", "{{{404urlmessage}}}" );
			$bodyHTML->assignElement( "urlformdisplaycontrol", "none" );
		}
		$bodyHTML->assignElement( "urlencodedurl", urlencode( $loadedArguments['url'] ) );
		$bodyHTML->assignAfterElement( "url", HTMLLoader::escapeHTML( $loadedArguments['url'], ENT_QUOTES ) );
		$bodyHTML->assignAfterElement( "urlhref", HTMLLoader::escapeURLAttribute( $loadedArguments['url'] ) );
		$bodyHTML->assignElement( "urlvalueelement", " value=\"{{url}}\"" );
	} else {
		$bodyHTML->assignElement( "urlformdisplaycontrol", "none" );
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{urlinterface}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

/**
 * Read a domain search that uses ^, $ or *.
 * ^ and $ tie the search to the start and end of the domain.  * stands for whole parts of a domain only: a leading
 * "*." means the domain itself or any of its subdomains, and * anywhere else means one or more parts.
 * Example: "*.example.com$" finds example.com and www.example.com, but not myexample.com or example.com.au.
 *
 * @param string $search The search term, in lower case
 *
 * @return array|false|null 'regex', a PCRE pattern without delimiters, 'literal', the longest stretch of plain text,
 *                          and 'length', how many plain characters the search has.  Null if the term has no
 *                          pattern characters, and false if the pattern is malformed.
 */
function parseDomainSearchPattern( $search ) {
	if ( strpbrk( $search, '^$*' ) === false ) return null;
	$anchorStart = substr( $search, 0, 1 ) === '^';
	if ( $anchorStart ) $search = substr( $search, 1 );
	$anchorEnd = substr( $search, -1 ) === '$';
	if ( $anchorEnd ) $search = substr( $search, 0, -1 );
	if ( $search === '' || strpbrk( $search, '^$' ) !== false ) return false;

	$labels = explode( '.', $search );
	$leadingWildcard = count( $labels ) > 1 && $labels[0] === '*';
	$regex = $leadingWildcard ? '(?:^|\.)' : '';
	$literal = $run = '';
	$length = 0;
	foreach ( $labels as $index => $label ) {
		if ( $leadingWildcard && $index === 0 ) continue;
		if ( $label === '*' ) {
			$part = '[^.]+(?:\.[^.]+)*';
			$run = '';
		} elseif ( strpos( $label, '*' ) !== false ) {
			// A * inside a part, such as ex*ample, isn't allowed.
			return false;
		} else {
			$part = preg_quote( $label, '/' );
			$run = $run === '' ? $label : "$run.$label";
			if ( strlen( $run ) > strlen( $literal ) ) $literal = $run;
			$length += strlen( $label );
		}
		if ( $index > ( $leadingWildcard ? 1 : 0 ) ) $regex .= '\.';
		$regex .= $part;
	}
	if ( $anchorStart && !$leadingWildcard ) $regex = '^' . $regex;
	if ( $anchorEnd ) $regex .= '$';

	return [ 'regex' => $regex, 'literal' => $literal, 'length' => $length ];
}

function loadDomainInterface() {
	global $mainHTML, $userObject, $dbObject, $loadedArguments, $accessibleWikis;
	$bodyHTML = new HTMLLoader( "domaininterface", $userObject->getLanguage() );
	if ( !validatePermission( "changedomaindata", false ) ) {
		loadPermissionError( "changedomaindata" );

		return;
	}
	if ( isset( $loadedArguments['domainsearch'] ) && !empty( $loadedArguments['domainsearch'] ) ) {
		$loadedArguments['domainsearch'] = strtolower( $loadedArguments['domainsearch'] );
		$loadedArguments['domainsearch'] =
			preg_replace( '/(?:[a-z0-9\+\-\.]*:)?\/\//i', "", $loadedArguments['domainsearch'], 1 );
		$pattern = parseDomainSearchPattern( $loadedArguments['domainsearch'] );
		if ( isset( $loadedArguments['exactmatch'] ) && $loadedArguments['exactmatch'] == "on" ) {
			$searchSQL = "SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_paywall WHERE `domain` = '" .
				$dbObject->sanitize( $loadedArguments['domainsearch'] ) . "';";
		} elseif ( $pattern === false ) {
			$mainHTML->setMessageBox( "danger", "{{{domaindataerror}}}", "{{{domainsearchpatterninvalid}}}" );
			$bodyHTML->assignElement( "domainselectordisplaycontrol", "none" );
			$bodyHTML->assignElement( "urlformdisplaycontrol", "none" );
			goto domainfinish;
		} elseif ( is_array( $pattern ) && $pattern['length'] > 4 ) {
			// The plain text narrows the rows cheaply, and the pattern then picks the exact matches.
			$searchSQL = "SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_paywall WHERE `domain` LIKE '%" .
				$dbObject->sanitize( addcslashes( $pattern['literal'], '\\%_' ) ) . "%' AND `domain` REGEXP '" .
				$dbObject->sanitize( $pattern['regex'] ) . "';";
		} elseif ( $pattern === null && strlen( $loadedArguments['domainsearch'] ) > 4 ) {
			$searchSQL = "SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_paywall WHERE `domain` LIKE '%" .
				$dbObject->sanitize( $loadedArguments['domainsearch'] ) . "%';";
		} else {
			$mainHTML->setMessageBox( "danger", "{{{domaindataerror}}}", "{{{domainsearchruleviolation}}}" );
			$bodyHTML->assignElement( "domainselectordisplaycontrol", "none" );
			$bodyHTML->assignElement( "urlformdisplaycontrol", "none" );
			goto domainfinish;
		}
		$bodyHTML->assignElement( "domainsearchvalue", HTMLLoader::escapeHTML( $loadedArguments['domainsearch'] ) );
		$bodyHTML->assignElement( "domainvalueelement",
			"value=\"" . HTMLLoader::escapeHTML( $loadedArguments['domainsearch'] ) . "\""
		);
		$domainCheckboxes = "";
		if ( ( !isset( $loadedArguments['pageaction'] ) || $loadedArguments['pageaction'] != "submitpaywalls" ) &&
			( !isset( $loadedArguments['action'] ) || $loadedArguments['action'] != "submitdomaindata" )
		) {
			$res = $dbObject->queryDB( $searchSQL );
			$column = 1;
			if ( $res->num_rows() >= 1 ) {
				while ( $result = $res->fetch_assoc() ) {
					if ( $column === 1 ) $domainCheckboxes .= "<div class=\"row\">\n";
					$domainCheckboxes .= "<div class=\"col-md-4\">\n";
					$domainCheckboxes .= "<label class=\"checkbox-inline\">\n";
					$domainCheckboxes .= "<input aria-label=\"" . HTMLLoader::escapeHTML( $result['domain'] ) .
						"\" type=\"checkbox\" id=\"{$result['paywall_id']}\" name=\"{$result['paywall_id']}\">\n";
					$domainCheckboxes .= "<span aria-hidden=\"true\">" . HTMLLoader::escapeHTML( $result['domain'] ) .
						"</span>\n";
					$domainCheckboxes .= "</label>\n";
					$domainCheckboxes .= "</div>";
					if ( $column === 3 ) {
						$domainCheckboxes .= "</div>\n";
						$column = 1;
					} else {
						$column++;
					}
					$bodyHTML->assignElement( "domainsearcherdisplaycontrol", "none" );
				}
			} else {
				$res->free();
				$mainHTML->setMessageBox( "danger", "{{{domaindataerror}}}", "{{{domainsearchempty}}}" );
				$bodyHTML->assignElement( "domainselectordisplaycontrol", "none" );
				$bodyHTML->assignElement( "urlformdisplaycontrol", "none" );
			}
			if ( $column > 1 ) {
				$domainCheckboxes .= "</div>\n";
			}
			$bodyHTML->assignElement( "domainselectionoption", $domainCheckboxes );
			$bodyHTML->assignElement( "urlformdisplaycontrol", "none" );
		} else {
			$bodyHTML->assignElement( "domainselectordisplaycontrol", "none" );
			if ( isset( $loadedArguments['paywallids'] ) && !empty( $loadedArguments['paywallids'] ) ) {
				$paywallIDs = explode( "|", $loadedArguments['paywallids'] );
				$paywallIDs = array_map( 'intval', $paywallIDs );
			} else {
				$paywallIDs = [];
				foreach ( $loadedArguments as $id => $value ) {
					if ( is_numeric( $id ) ) {
						if ( $value == "on" ) {
							$paywallIDs[] = $id;
						}
					}
				}
			}
			// These stay empty if "load" is neither "urls" nor "pages"
			$domainList = "";
			$paywallStatus = null;
			if ( empty( $loadedArguments['load'] ) ) {
				$bodyHTML->assignElement( "pipeseparatepaywallids", implode( "|", $paywallIDs ) );
				$paywallSQL =
					"SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_paywall WHERE `paywall_id` IN (" . implode( ",", $paywallIDs ) . ");";
				$res = $dbObject->queryDB( $paywallSQL );
				$paywallStatus = -2;
				while ( $result = $res->fetch_assoc() ) {
					$domainList .= "<li>" . HTMLLoader::escapeHTML( $result['domain'] ) . "</li>\n";
					if ( $paywallStatus == -2 ) {
						$paywallStatus = $result['paywall_status'];
					} elseif ( $paywallStatus != $result['paywall_status'] ) $paywallStatus = -1;
				}
			}
			if ( !empty( $loadedArguments['load'] ) ) {
				if ( $loadedArguments['load'] == 'urls' ) {
					if ( !isset( $_SESSION['loadedPaywallIDs'] ) ) $_SESSION['loadedPaywallIDs'] = false;
					if ( $_SESSION['loadedPaywallIDs'] == $loadedArguments['paywallids'] &&
					     !( isset( $loadedArguments['offset'] ) && (int)$loadedArguments['offset'] === 0 ) ) {
						$offset = $_SESSION['domainurlidoffset'];
						$progress = $_SESSION['domainurlidloadprogress'];
						$total = $_SESSION['domainurlidloadfinal'];
						$urlIDs = $_SESSION['domainurllistarray'];
					} else {
						$_SESSION['domainurllistarray'] = $urlIDs = [];
						$urlCountSQL =
							"SELECT COUNT(*) AS count FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global WHERE `paywall_id` IN (" .
							implode( ",", $paywallIDs ) . ");";
						$res = $dbObject->queryDB( $urlCountSQL );
						if ( $res ) {
							$result = $res->fetch_assoc();
							$total = $result['count'];
							$_SESSION['domainurlidloadfinal'] = $total;
						} else {
							$total = 0;
						}
						$_SESSION['domainurlidloadprogress'] = $progress = 0;
						$_SESSION['domainurlidoffset'] = $offset = 0;
						$_SESSION['loadedPaywallIDs'] = $loadedArguments['paywallids'];
					}
					$jsonOut['urls'] = [];
					$_SESSION['domainpagescomplete'] = false;
					if ( isset( $loadedArguments['offset'] ) && is_numeric( $loadedArguments['offset'] ) ) {
						$offset = (int)$loadedArguments['offset'];
						if ( $offset == 0 ) $progress = 0;
					}
					$urlsSQL =
						"SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_global WHERE `url_id` > $offset AND `paywall_id` IN (" .
						implode( ",", $paywallIDs ) . ") ORDER BY `url_id` ASC LIMIT 1000;";
					$res = $dbObject->queryDB( $urlsSQL );
					$jsonOut['continue'] = $res->num_rows() >= 1000;
					while ( $result = $res->fetch_assoc() ) {
						$urlIDs[] = $result['url_id'];
						$jsonOut['urls'][] = $result['url'];
						$progress++;
						$offset = $result['url_id'];
					}
					$jsonOut['progress'] = (int)$progress;
					$jsonOut['total'] = (int)$total;
					$jsonOut['offset'] = $offset;
					$_SESSION['domainurlidoffset'] = $offset;
					$_SESSION['domainurllistarray'] = $urlIDs;
					$_SESSION['domainurlidloadprogress'] = $progress;
					$_SESSION['domainurlloadcomplete'] = !$jsonOut['continue'];
					$_SESSION['domainpagesloading'] = false;
					header( 'Content-Type: application/json', true );
					die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
				} elseif ( $loadedArguments['load'] == 'pages' ) {
					header( 'Content-Type: application/json', true );
					$jsonOut = [];
					$_SESSION['domainpagescomplete'] = false;
					if ( !isset( $_SESSION['loadedPaywallIDs'] ) ) {
						$jsonOut['error'] = 'URLs not load.  Load them first.';
						die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
					}
					if ( $_SESSION['loadedPaywallIDs'] != $loadedArguments['paywallids'] ) {
						$jsonOut['error'] = 'Query mismatch.  Load URLs first.';
						die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
					}
					if ( !$_SESSION['domainurlloadcomplete'] ) {
						$jsonOut['error'] = 'URL loading incomplete.  Finish loading URLs.';
						die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
					}
					$urlIDs = $_SESSION['domainurllistarray'];
					if ( $_SESSION['domainpagesloading'] &&
					     !( isset( $loadedArguments['offset'] ) && (int)$loadedArguments['offset'] === 0 ) ) {
						$offset = $_SESSION['domainpagesoffset'];
						$progress = $_SESSION['domainpagesloadprogress'];
						$total = $_SESSION['domainpagesloadfinal'];
					} else {
						$_SESSION['domainpagesloading'] = true;
						$_SESSION['domainpagelist'] = [];
						if ( empty( $urlIDs ) ) {
							$_SESSION['domainpagesloadfinal'] = $total = 0;
						} else {
							$pageCountSQL =
								"SELECT COUNT(DISTINCT(`pageid`)) AS count FROM " . DB::quoteIdentifier( DB ) . ".externallinks_" . WIKIPEDIA .
								" WHERE `url_id` IN (" . implode( ",", $urlIDs ) . ");";
							$res = $dbObject->queryDB( $pageCountSQL );
							if ( $res ) {
								$result = $res->fetch_assoc();
								$total = $result['count'];
								$_SESSION['domainpagesloadfinal'] = $total;
							} else {
								$jsonOut['error'] = 'Unable to count affected pages. Please retry.';
								die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
							}
						}
						$_SESSION['domainpagesloadprogress'] = $progress = 0;
						$_SESSION['domainpagesoffset'] = $offset = 0;
					}
					if ( isset( $loadedArguments['offset'] ) && is_numeric( $loadedArguments['offset'] ) ) {
						$offset = (int)$loadedArguments['offset'];
						if ( $offset == 0 ) $progress = 0;
					}
					$pageList = [];
					$pageIDs = [];
					$jsonOut['continue'] = false;
					if ( !empty( $urlIDs ) ) {
						$pageSQL =
							"SELECT DISTINCT(`pageid`) FROM " . DB::quoteIdentifier( DB ) . ".externallinks_" . WIKIPEDIA .
							" WHERE `pageid` > $offset AND `url_id` IN (" . implode( ",", $urlIDs ) .
							") ORDER BY `pageid` ASC LIMIT 1000;";
						$res = $dbObject->queryDB( $pageSQL );
						if ( !$res ) {
							$jsonOut['error'] = 'Unable to load affected page IDs. Please retry.';
							die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
						}
						$jsonOut['continue'] = $res->num_rows() >= 1000;
						while ( $result = $res->fetch_assoc() ) {
							$pageIDs[] = $result['pageid'];
							$offset = $result['pageid'];
						}
					}
					$total -= count( $pageIDs );
					if ( !empty( $pageIDs ) ) {
						$unresolvedIDs = array_fill_keys( $pageIDs, true );
						$wikiConnected = false;
						if ( USEWIKIDB !== false && !empty( PAGETABLE ) ) {
							try {
								$db = mysqli_init();
								$wikiConnected = $db && mysqli_real_connect( $db, WIKIHOST, WIKIUSER, WIKIPASS,
									WIKIDB, WIKIPORT, '', WIKIDBSSL ? MYSQLI_CLIENT_SSL : 0 );
							} catch ( mysqli_sql_exception $e ) {
								$wikiConnected = false;
							}
						}
						if ( $wikiConnected ) {
							$wikiSQL = "SELECT * FROM page WHERE `page_id` IN (" . implode( ",", $pageIDs ) . ");";
							try {
								$res = mysqli_query( $db, $wikiSQL );
							} catch ( mysqli_sql_exception $e ) {
								$res = false;
							}
							while ( $res && ( $result = $res->fetch_assoc() ) ) {
								unset( $unresolvedIDs[$result['page_id']] );
								$pageList[] = [
									'url' => $accessibleWikis[WIKIPEDIA]['rooturl'] . "wiki/" .
										rawurlencode( ( $result['page_namespace'] != 0 ?
												API::getNamespaceName( $result['page_namespace']
												) . ":" : "" ) . $result['page_title']
										), 'title' => ( $result['page_namespace'] != 0 ?
											API::getNamespaceName( $result['page_namespace'] ) . ":" : "" ) .
										str_replace( "_", " ", $result['page_title'] )
								];
							}
							mysqli_close( $db );
						}
						$pageIDs = array_keys( $unresolvedIDs );
						if ( !empty( $pageIDs ) ) {
							if ( USEWIKIDB !== false && !empty( PAGETABLE ) ) {
								$mainHTML->setMessageBox( "warning", "{{{dberror}}}", "{{{wikidbconnectfailed}}}" );
								$jsonOut['usingfailover'] = true;
							}
							do {
								$url = API;
								$post = [];
								$post['format'] = "json";
								$post['action'] = "query";
								$batch = array_splice( $pageIDs, 0, 50 );
								$post['pageids'] = implode( "|", $batch );
								$ch = curl_init();
								// curl_setopt( $ch, CURLOPT_COOKIEFILE, COOKIE );
								// curl_setopt( $ch, CURLOPT_COOKIEJAR, COOKIE );
								curl_setopt( $ch, CURLOPT_USERAGENT, USERAGENT );
								curl_setopt( $ch, CURLOPT_MAXCONNECTS, 100 );
								curl_setopt( $ch, CURLOPT_MAXREDIRS, 10 );
								curl_setopt( $ch, CURLOPT_ENCODING, 'gzip' );
								curl_setopt( $ch, CURLOPT_RETURNTRANSFER, 1 );
								curl_setopt( $ch, CURLOPT_TIMEOUT, 100 );
								curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 10 );
								curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, 0 );
								curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
								curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 2 );
								curl_setopt( $ch, CURLOPT_URL, $url );
								curl_setopt( $ch, CURLOPT_HTTPHEADER, [ API::generateOAuthHeader( 'POST', $url ) ] );
								curl_setopt( $ch, CURLOPT_HTTPGET, 0 );
								curl_setopt( $ch, CURLOPT_POST, 1 );
								curl_setopt( $ch, CURLOPT_POSTFIELDS, $post );
								$data = curl_exec( $ch );
								$data = json_decode( $data, true );
								if ( empty( $data['error'] ) && isset( $data['query']['pages'] ) &&
								     is_array( $data['query']['pages'] ) ) {
									foreach (
										$data['query']['pages'] as $pageID => $page
									) {
										if ( !is_array( $page ) ) continue;
										$pageID = filter_var( $page['pageid'] ?? $pageID, FILTER_VALIDATE_INT,
											[ 'options' => [ 'min_range' => 1 ] ] );
										if ( $pageID === false ) continue;
										if ( !in_array( $pageID, $batch ) || !isset( $unresolvedIDs[$pageID] ) ) continue;
										if ( !isset( $page['missing'] ) && ( !isset( $page['title'] ) ||
										     !is_string( $page['title'] ) ) ) continue;
										unset( $unresolvedIDs[$pageID] );
										if ( !isset( $page['missing'] ) ) {
											$pageList[] = [
												'url' => $accessibleWikis[WIKIPEDIA]['rooturl'] . "wiki/" .
													rawurlencode( $page['title'] ), 'title' => $page['title']
											];
										}
									}
								}
								if ( !empty( array_intersect( $batch, array_keys( $unresolvedIDs ) ) ) ) {
									$jsonOut['error'] = 'Unable to load all affected pages. Please retry before submitting a job.';
									die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
								}
							} while ( !empty( $pageIDs ) );
						}
					}
					$total += count( $pageList );
					$progress += count( $pageList );
					foreach ( $pageList as $page ) $_SESSION['domainpagelist'][] = $page['title'];
					$_SESSION['domainpagelist'] = array_values( array_unique( $_SESSION['domainpagelist'] ) );
					$_SESSION['domainpagesloadfinal'] = $total;
					$jsonOut['progress'] = (int)$progress;
					$jsonOut['total'] = (int)$total;
					$jsonOut['offset'] = $offset;
					$jsonOut['pages'] = $pageList;
					$_SESSION['domainpagesoffset'] = $offset;
					$_SESSION['domainpagesloadprogress'] = $progress;
					$_SESSION['domainpagescomplete'] = !$jsonOut['continue'];
					header( 'Content-Type: application/json', true );
					die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
				}
			}
			$bodyHTML->assignElement( "targetdomains", $domainList );
			// $bodyHTML->assignElement( "affectedurls", $urlList );
			// $bodyHTML->assignElement( "foundonarticles", $pageList );
			$selector = "<select id=\"livestateselect\" name=\"livestateselect\" class=\"form-control\">\n";
			$selector .= "{{{{unknownselector}}}}\n";
			$selector .= "{{{{mixedselector}}}}\n";
			$selector .= "<optgroup label=\"{{{domainlivestate}}}\">\n";
			$selector .= "<option value=\"0\" {{{{0selected}}}} {{{{0disabled}}}}>{{{none}}}</option>\n";
			$selector .= "<option value=\"1\" {{{{1selected}}}} {{{{1disabled}}}}>{{{paywall}}}</option>\n";
			$selector .= "<option value=\"2\" {{{{2selected}}}} {{{{2disabled}}}}>{{{blacklisted}}}</option>\n";
			$selector .= "<option value=\"3\" {{{{3selected}}}} {{{{3disabled}}}}>{{{whitelisted}}}</option>\n";
			$selector .= "</optgroup>\n";
			$selector .= "<optgroup label=\"{{{affectedurls}}}\">\n";
			$selector .= "<option value=\"4\" {{{{4selected}}}} {{{{4disabled}}}}>{{{alive}}}</option>\n";
			$selector .= "<option value=\"5\" {{{{5selected}}}} {{{{5disabled}}}}>{{{dead}}}</option>\n";
			$selector .= "</optgroup>\n";
			$selector .= "</select>";
			$selectorHTML = new HTMLLoader( $selector, $userObject->getLanguage() );
			switch ( $paywallStatus ) {
				case -2:
					$bodyHTML->assignElement( "livestatehasstatus", "default" );
					$bodyHTML->assignElement( "livestateglyphicon", "question-sign" );
					$bodyHTML->assignElement( "livestate", "{{{unknown}}}" );
					$selectorHTML->assignElement( "unknownselector",
						"<option value=\"{$paywallStatus}\" disabled=\"disabled\" selected>{{{unknown}}}</option>"
					);
					break;
				case -1:
					$bodyHTML->assignElement( "livestatehasstatus", "warning" );
					$bodyHTML->assignElement( "livestateglyphicon", "random" );
					$bodyHTML->assignElement( "livestate", "{{{mixed}}}" );
					$selectorHTML->assignElement( "mixedselector",
						"<option value=\"{$paywallStatus}\" disabled=\"disabled\" selected>{{{mixed}}}</option>"
					);
					break;
				case 0:
					$bodyHTML->assignElement( "livestatehasstatus", "default" );
					$bodyHTML->assignElement( "livestateglyphicon", "minus" );
					$bodyHTML->assignElement( "livestate", "{{{none}}}" );
					break;
				case 1:
					$bodyHTML->assignElement( "livestatehasstatus", "warning" );
					$bodyHTML->assignElement( "livestateglyphicon", "lock" );
					$bodyHTML->assignElement( "livestate", "{{{paywall}}}" );
					break;
				case 2:
					$bodyHTML->assignElement( "livestatehasstatus", "error" );
					$bodyHTML->assignElement( "livestateglyphicon", "thumbs-down" );
					$bodyHTML->assignElement( "livestate", "{{{blacklisted}}}" );
					if ( !validatePermission( "deblacklistdomains", false ) ) {
						$selectorHTML->assignElement( "0disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "1disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "3disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "4disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "5disabled", "disabled=\"disabled\"" );
					}
					break;
				case 3:
					$bodyHTML->assignElement( "livestatehasstatus", "success" );
					$bodyHTML->assignElement( "livestateglyphicon", "thumbs-up" );
					$bodyHTML->assignElement( "livestate", "{{{whitelisted}}}" );
					if ( !validatePermission( "dewhitelistdomains", false ) ) {
						$selectorHTML->assignElement( "0disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "1disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "2disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "4disabled", "disabled=\"disabled\"" );
						$selectorHTML->assignElement( "5disabled", "disabled=\"disabled\"" );
					}
					break;
			}
			$selectorHTML->assignElement( "{$paywallStatus}selected", "selected" );
			if ( !validatePermission( "blacklistdomains", false ) ) {
				$selectorHTML->assignElement( "2disabled", "disabled=\"disabled\"" );
			}
			if ( !validatePermission( "whitelistdomains", false ) ) {
				$selectorHTML->assignElement( "3disabled", "disabled=\"disabled\"" );
			}
			$selectorHTML->finalize();
			$bodyHTML->assignElement( "livestateselect", $selectorHTML->getLoadedTemplate() );
		}
	} else {
		$bodyHTML->assignElement( "domainselectordisplaycontrol", "none" );
		$bodyHTML->assignElement( "urlformdisplaycontrol", "none" );
	}
	domainfinish:
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{domaininterface}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadPageAnalyser() {
	global $mainHTML, $userObject, $runStats, $modifiedLinks, $loadedArguments, $dbObject, $editCaptcha;
	$bodyHTML = new HTMLLoader( "pageanalysis", $userObject->getLanguage() );
	$pageURL = "";
	if ( !validatePermission( "analyzepage", false ) ) {
		loadPermissionError( "analyzepage" );

		return;
	}
	// Calculate estimated request lag
	$lag = 0;
	$query = "SELECT request_timestamp FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_availability_requests WHERE request_status = 0 ORDER BY request_id ASC LIMIT 1;";
	$res = $dbObject->queryDB( $query );
	if ( $res && $res->num_rows() > 0 ) {
		$result = $res->fetch_assoc();
		$lag = time() - strtotime( $result['request_timestamp'] );
	}

	if ( $lag > 60 ) {
		$elementText = "<div class=\"alert alert-warning\" role=\"alert\" aria-live=\"assertive\">
        <strong>{{{pipelinelagwarningheader}}}:</strong> {{{pipelinelagwarning}}}<br>{{{timeoutnotice}}}
      </div>";
		$lagElement = new HTMLLoader( $elementText, $userObject->getLanguage() );
		$lagElement->assignAfterElement( "lagminutes", floor( $lag / 60 ) );
		$lagElement->assignAfterElement( "lagseconds", $lag % 60 );
		$lagElement->finalize();
		$bodyHTML->assignElement( "lagwarning", $lagElement->getLoadedTemplate() );
	}

	if ( isset( $loadedArguments['pagesearch'] ) ) {
		$bodyHTML->assignElement( "pagevalueelement",
			"value=\"" . HTMLLoader::escapeHTML( $loadedArguments['pagesearch'] ) . "\""
		);
		$bodyHTML->assignAfterElement( "pagetitle", HTMLLoader::escapeHTML( $loadedArguments['pagesearch'] ) );
		$pageURL = "{{wikiroot}}wiki/{{pagetitle}}";
	}
	if ( isset( $loadedArguments['archiveall'] ) && $loadedArguments['archiveall'] == "on" ) {
		$bodyHTML->assignElement( "archiveall", "checked" );
	}
	if ( isset( $loadedArguments['restrictref'] ) && $loadedArguments['restrictref'] == "on" ) {
		$bodyHTML->assignElement( "restrictref", "checked" );
	}
	if ( isset( $loadedArguments['reason'] ) && is_string( $loadedArguments['reason'] ) ) {
		$bodyHTML->assignElement( "reasonvalueelement",
			"value=\"" . HTMLLoader::escapeHTML( $loadedArguments['reason'] ) . "\""
		);
	}
	// The wiki asked for a CAPTCHA on the last try.  Show it, so the answer goes with the next run.
	if ( !empty( $editCaptcha ) ) {
		$captchaText = "<div class=\"form-group\" id=\"captchaprompt\">\n";
		if ( isset( $editCaptcha['url'] ) ) {
			$captchaText .= "<img src=\"" . HTMLLoader::escapeURLAttribute( $editCaptcha['url'] ) .
			                "\" alt=\"{{{captchaimagealt}}}\"><br>\n";
		} else {
			$captchaText .= "<p>" . HTMLLoader::escapeHTML( $editCaptcha['question'] ) . "</p>\n";
		}
		$captchaText .= "<label for=\"captchaword\">{{{captchaprompt}}}</label>\n";
		$captchaText .= "<input type=\"hidden\" name=\"captchaid\" value=\"" . HTMLLoader::escapeHTML( $editCaptcha['id'] ) .
		                "\">\n";
		$captchaText .= "<input type=\"text\" class=\"form-control\" name=\"captchaword\" id=\"captchaword\" " .
		                "autocomplete=\"off\" required>\n</div>\n";
		$captchaElement = new HTMLLoader( $captchaText, $userObject->getLanguage() );
		$captchaElement->finalize();
		$bodyHTML->assignElement( "captchaelement", $captchaElement->getLoadedTemplate() );
	}
	if ( !is_null( $runStats ) ) {
		$bodyHTML->assignElement( "timerequired", $runStats['runtime'] . " {{{seconds}}}" );
		$bodyHTML->assignElement( "pagemodified", ( $runStats['pagemodified'] === true ? "{{{yes}}}" : "{{{no}}}" ) );
		$bodyHTML->assignElement( "linksanalyzed", $runStats['linksanalyzed'] );
		$bodyHTML->assignElement( "linksarchived", $runStats['linksarchived'] );
		$bodyHTML->assignElement( "linksrescued", $runStats['linksrescued'] );
		$bodyHTML->assignElement( "linkstagged", $runStats['linkstagged'] );
		if ( $runStats['revid'] !== false ) {
			$pageURL = str_replace( "api.php", "index.php", API ) . "?diff=prev&oldid={$runStats['revid']}";
		}
		$bodyHTML->assignElement( "pageurl", $pageURL );
		$modifiedLinkString = "";
		foreach ( $modifiedLinks as $link ) {
			$tout = new HTMLLoader( "{{{ml{$link['type']}}}}", $userObject->getLanguage() );
			if ( isset( $link['link'] ) ) {
				$tout->assignAfterElement( "link",
					"<a href=\"" . HTMLLoader::escapeURLAttribute( $link['link'] ) .
					"\">" . HTMLLoader::escapeHTML( $link['link'] ) . "</a>"
				);
			}
			if ( isset( $link['oldarchive'] ) ) {
				$tout->assignAfterElement( "oldarchive", "<a href=\"" .
					HTMLLoader::escapeURLAttribute( $link['oldarchive']
					) . "\">" .
					HTMLLoader::escapeHTML( $link['oldarchive']
					) . "</a>"
				);
			}
			if ( isset( $link['newarchive'] ) ) {
				$tout->assignAfterElement( "newarchive", "<a href=\"" .
					HTMLLoader::escapeURLAttribute( $link['newarchive']
					) . "\">" .
					HTMLLoader::escapeHTML( $link['newarchive']
					) . "</a>"
				);
			}
			$tout->finalize();
			$modifiedLinkString .= "<li>" . $tout->getLoadedTemplate() . "</li>\n";
		}
		$bodyHTML->assignElement( "modificationsmade", $modifiedLinkString );
	} else {
		$bodyHTML->assignElement( "rundisplaycontrol", "none" );
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{pageanalysis}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadBotQueuer() {
	global $mainHTML, $userObject, $loadedArguments, $dbObject, $wikiConfig;
	$meSQL =
		"SELECT `user_id` FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user WHERE `user_name` = '" . TASKNAME . "' AND `wiki` = '" . WIKIPEDIA .
		"';";
	$res = $dbObject->queryDB( $meSQL );
	if ( !QUEUEENABLED || !$res || $res->num_rows() < 1 || $wikiConfig['rate_limit'] ) {
		$bodyHTML = new HTMLLoader( "botqueuesubmitterdisabled", $userObject->getLanguage() );
		$bodyHTML->finalize();
		$mainHTML->assignElement( "tooltitle", "{{{botsubmitdisabled}}}" );
		$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );

		return;
	}
	$bodyHTML = new HTMLLoader( "botqueuesubmitter", $userObject->getLanguage() );
	if ( !validatePermission( "submitbotjobs", false ) ) {
		loadPermissionError( "submitbotjobs" );

		return;
	}
	if ( $userObject->validatePermission( "botsubmitlimitnolimit" ) ) {
		$bodyHTML->assignAfterElement( "submitlimit", "∞" );
	} elseif ( $userObject->validatePermission( "botsubmitlimit50000" ) ) {
		$bodyHTML->assignAfterElement( "submitlimit", "50000" );
	} elseif ( $userObject->validatePermission( "botsubmitlimit5000" ) ) {
		$bodyHTML->assignAfterElement( "submitlimit", "5000" );
	} else {
		$bodyHTML->assignAfterElement( "submitlimit", "500" );
	}
	if ( isset( $loadedArguments['loadfrom'] ) ) {
		if ( isset( $_SESSION[$loadedArguments['loadfrom'] . 'pagelist'] ) &&
		     ( $loadedArguments['loadfrom'] !== 'domain' || !empty( $_SESSION['domainpagescomplete'] ) ) ) {
			$bodyHTML->assignElement( "pagelistvalue",
				HTMLLoader::escapeHTML( implode( "\n",
						$_SESSION[$loadedArguments['loadfrom'] . 'pagelist']
					)
				)
			);
		} else {
			$mainHTML->setMessageBox( "danger", "{{{pagelisterror}}}", "{{{missingpagelistsource}}}" );
		}
	}
	if ( isset( $loadedArguments['pagelist'] ) && !empty( $loadedArguments['pagelist'] ) ) {
		$bodyHTML->assignElement( "pagelistvalue", HTMLLoader::escapeHTML( $loadedArguments['pagelist'] ) );
	}
	if ( !API::isEnabled() ) {
		$mainHTML->setMessageBox( "warning", "{{{botisdisabledheader}}}",
			"{{{botisdisabledmessage}}}"
		);
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{botsubmit}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadJobViewer( &$jsonOutAPI = false ) {
	global $mainHTML, $userObject, $loadedArguments, $dbObject, $accessibleWikis;
	if ( $jsonOutAPI === false ) {
		$bodyHTML = new HTMLLoader( "jobview", $userObject->getLanguage() );
		$bodyHTML->loadWikisi18n();
		$jsonOut = [];
	}
	if ( $jsonOutAPI === false && $loadedArguments['page'] != "viewjob" ) $loadedArguments['page'] = "viewjob";
	if ( $jsonOutAPI === false && empty( $loadedArguments['id'] ) ) {
		// Without a job ID, show the latest finished job: the user's own on this wiki if there is one, otherwise anyone's.
		$latestJobQueries = [];
		if ( !empty( $userObject->getUserLinkID() ) ) {
			$latestJobQueries[] = "SELECT `queue_id` FROM " . DB::quoteIdentifier( SECONDARYDB ) .
				".externallinks_botqueue WHERE `queue_status` = 2 AND `queue_user` = " .
				(int)$userObject->getUserLinkID() . " AND `wiki` = '" . $dbObject->sanitize( WIKIPEDIA ) .
				"' ORDER BY `queue_id` DESC LIMIT 1;";
		}
		$latestJobQueries[] = "SELECT `queue_id` FROM " . DB::quoteIdentifier( SECONDARYDB ) .
			".externallinks_botqueue WHERE `queue_status` = 2 ORDER BY `queue_id` DESC LIMIT 1;";
		foreach ( $latestJobQueries as $latestJobQuery ) {
			if ( ( $res = $dbObject->queryDB( $latestJobQuery ) ) && $res->num_rows() > 0 ) {
				$loadedArguments['id'] = $res->fetch_assoc()['queue_id'];
				$res->free();
				break;
			}
		}
	}
	if ( !empty( $loadedArguments['id'] ) ) {
		if ( $jsonOutAPI === false ) {
			$bodyHTML->assignElement( "jobvalueelement", " value=\"{{id}}\"" );
			$bodyHTML->assignAfterElement( "id",
				HTMLLoader::escapeHTML( (string)$loadedArguments['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' )
			);
		}
		$sql =
			"SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue.queue_user = " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.user_link_id AND " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueue.wiki = " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.wiki WHERE `queue_id` = '" .
			$dbObject->sanitize( $loadedArguments['id'] ) . "';";
		if ( $res = $dbObject->queryDB( $sql ) ) {
			if ( $res->num_rows() > 0 ) {
				$result = $res->fetch_assoc();
				$res->free();
				if ( $jsonOutAPI === false ) {
					$bodyHTML->assignElement( "bqjobid", $result['queue_id'] );
					$bodyHTML->assignElement( "bqwiki", "{{{" . $accessibleWikis[$result['wiki']]['i18nsourcename'] .
						$result['wiki'] . "name}}}"
					);
					$bodyHTML->assignElement( "bquser", HTMLLoader::escapeHTML( $result['user_name'] ) );
					$bodyHTML->assignElement( "bqqueuetimestamp", $result['queue_timestamp'] );
					switch ( $result['queue_status'] ) {
						case 0:
							$tempLoader = new HTMLLoader( "{{{queued}}}", $userObject->getLanguage() );
							break;
						case 1:
							$tempLoader = new HTMLLoader( "{{{running}}}", $userObject->getLanguage() );
							break;
						case 2:
							$tempLoader = new HTMLLoader( "{{{finished}}}", $userObject->getLanguage() );
							break;
						case 3:
							$tempLoader = new HTMLLoader( "{{{killed}}}", $userObject->getLanguage() );
							break;
						case 4:
							$tempLoader = new HTMLLoader( "{{{suspended}}}", $userObject->getLanguage() );
							break;
					}
					$tempLoader->finalize();
					$jsonOut['bqstatus'] = $tempLoader->getLoadedTemplate();
					$bodyHTML->assignElement( "bqstatus", $tempLoader->getLoadedTemplate() );
					$result['run_stats'] = unserialize( $result['run_stats'], [ 'allowed_classes' => false ] );
					$bodyHTML->assignElement( "pagesmodified",
						$jsonOut['pagesmodified'] = $result['run_stats']['pagesModified']
					);
					$bodyHTML->assignElement( "linksanalyzed",
						$jsonOut['linksanalyzed'] = $result['run_stats']['linksanalyzed']
					);
					$bodyHTML->assignElement( "linksrescued",
						$jsonOut['linksrescued'] = $result['run_stats']['linksrescued']
					);
					$bodyHTML->assignElement( "linkstagged",
						$jsonOut['linkstagged'] = $result['run_stats']['linkstagged']
					);
					$bodyHTML->assignElement( "linksarchived",
						$jsonOut['linksarchived'] = $result['run_stats']['linksarchived']
					);
					$statusHTML = "<div class=\"progress\">
        <div id=\"progressbar\" ";
					$statusHTML .= "class=\"progress-bar progress-bar-";
					if ( $result['queue_status'] == 4 ) {
						$jsonOut['classProg'] = "progress-bar-warning";
						$statusHTML .= "warning";
					} elseif ( $result['queue_status'] == 2 ) {
						$jsonOut['classProg'] = "progress-bar-success";
						$statusHTML .= "success";
					} elseif ( $result['queue_status'] == 3 ||
						time() - (int)strtotime( (string)$result['status_timestamp'] ) > 300
					) {
						$jsonOut['classProg'] = "progress-bar-danger";
						$statusHTML .= "danger";
					} else {
						$jsonOut['classProg'] = "progress-bar-info";
						$statusHTML .= "info progress-bar-striped active";
					}
					$statusHTML .= "\" role=\"progressbar\" aria-valuenow=\"";
					$statusHTML .= $percentage = $result['worker_finished'] / $result['worker_target'] * 100;
					$statusHTML .= "\" aria-valuemin=\"0\" aria-valuemax=\"100\" style=\"width: ";
					$statusHTML .= $percentage;
					// Multiply first, so that round() gets the exact value: 23 / 160 * 100 is slightly less than 14.375.
					$roundedPercentage = round( $result['worker_finished'] * 100 / $result['worker_target'], 2 );
					$statusHTML .= "%\"><span id=\"progressbartext\">{$result['worker_finished']}/{$result['worker_target']} (" .
						$roundedPercentage . "%)</span></div>
      </div>";
					$jsonOut['style'] = "width: $percentage%";
					$jsonOut['aria-valuenow'] = $percentage;
					$jsonOut['progresstext'] =
						"{$result['worker_finished']}/{$result['worker_target']} (" . $roundedPercentage . "%)";
					$bodyHTML->assignElement( "bqprogress", $statusHTML );
					$pagesSQL = "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_botqueuepages WHERE `queue_id` = '{$result['queue_id']}';";
					$pagesRes = $dbObject->queryDB( $pagesSQL );
					if ( $pagesRes->num_rows() < 50000 ) {
						$listHTML = "";
						$tCount = 0;
						$tOffsetPoint = 0;
						$jsonOut['pages'] = [];
						while ( $page = $pagesRes->fetch_assoc() ) {
							$url = $GLOBALS['accessibleWikis'][$result['wiki']]['rooturl'] . "wiki/";
							if ( $page['rev_id'] == 0 ) {
								$url .= rawurlencode( $page['page_title'] );
							} else $url .= "Special:Diff/{$page['rev_id']}";
							$tCount++;
							$listHTML .= "<li id='li$tCount'>";
							$style = "";
							if ( $page['status'] ==
								"complete"
							) {
								$style = "style='color:#62C462'";
								$listHTML .= "<span class='has-success'><label class='control-label'><span class=\"glyphicon glyphicon-ok-sign\"></span> ";
							} elseif ( $page['status'] ==
								"skipped"
							) {
								$style = "style='color:#EE5F5B'";
								$listHTML .= "<span class='has-error'><label class='control-label'><span class=\"glyphicon glyphicon-remove-sign\"></span> ";
							} elseif ( $tOffsetPoint == 0 ) {
								$tOffsetPoint = $tCount;
							}
							$listHTML .= "<a $style href=\"$url\">" . HTMLLoader::escapeHTML( $page['page_title'] ) . "</a>";
							if ( $page['status'] == "complete" ||
								$page['status'] == "skipped"
							) {
								$listHTML .= "</label></span>";
							}
							$listHTML .= "</li>";
							if ( !empty( $loadedArguments['offset'] ) && $tCount >= $loadedArguments['offset'] &&
								$page['status'] != 'wait' ) {
								$jsonOut['pages'][$tCount] = array_merge( $page, [ 'url' => $url ] );
							}
						}
						$jsonOut['pages_count'] = (int)$tCount ?? 0;
						$jsonOut['pages_offset'] =
							empty( $loadedArguments['offset'] ) ? 0 : (int)$loadedArguments['offset'];
						$jsonOut['pages_processed'] = (int)$tOffsetPoint ?? 0;
						// $jsonOut['pagelist'] = $listHTML;
						$bodyHTML->assignElement( "pagelist", $listHTML );
						$bodyHTML->assignElement( "pages_count", $jsonOut['pages_count'] );
						$bodyHTML->assignElement( "pages_offset", $jsonOut['pages_offset'] );
						$bodyHTML->assignElement( "pages_processed", $jsonOut['pages_processed'] );
					} else {
						$listHTML = new HTMLLoader( "{{{listtoolarge}}}", $userObject->getLanguage() );
						$listHTML->finalize();
						$bodyHTML->assignElement( "pagelist", $listHTML->getLoadedTemplate() );
						$jsonOut['pagelist'] = $listHTML->getLoadedTemplate();
					}
					$viewForm = false;
					$buttonHTML = "";
					if ( $userObject->validatePermission( "changebqjob" ) ) {
						$buttonHTML .= "<button type=\"submit\" class=\"btn btn-";
						if ( $result['queue_status'] == 0 ||
							$result['queue_status'] == 1
						) {
							$buttonHTML .= "warning\"name=\"action\" value=\"togglebqstatus\">{{{bqsuspend}}}";
							$viewForm = true;
						} elseif ( $result['queue_status'] ==
							4
						) {
							$buttonHTML .= "success\"name=\"action\" value=\"togglebqstatus\">{{{bqunsuspend}}}";
							$viewForm = true;
						} else $buttonHTML .= "success\" disabled=\"disabled\" name=\"action\" value=\"togglebqstatus\">{{{bqunsuspend}}}";
						$buttonHTML .= "</button>";
					}
					if ( $result['queue_user'] == $userObject->getUserLinkID() ||
						$userObject->validatePermission( "changebqjob" )
					) {
						if ( $result['queue_status'] != 2 && $result['queue_status'] != 3 ) {
							$buttonHTML .= "<button type=\"submit\" name=\"action\" value=\"killjob\" class=\"btn btn-danger\">{{{bqkill}}}</button>";
							$viewForm = true;
						}
					}
					if ( $viewForm === false ) {
						$bodyHTML->assignElement( "jobcontrolvisibility", "none" );
					}
					$buttonHTML = new HTMLLoader( $buttonHTML, $userObject->getLanguage() );
					$buttonHTML->finalize();
					$bodyHTML->assignElement( "togglebuttonshtml", $buttonHTML->getLoadedTemplate() );
					$jsonOut['buttonhtml'] = $buttonHTML->getLoadedTemplate();
					if ( isset( $loadedArguments['format'] ) &&
						$loadedArguments['format'] == "json"
					) {
						header( 'Content-Type: application/json', true );
						die( json_encode( $jsonOut, JSON_PRETTY_PRINT ) );
					}
					unset( $loadedArguments['action'], $loadedArguments['token'], $loadedArguments['checksum'] );
					$mainHTML->assignElement( "onloadfunction",
						"loadBotJob( '" . http_build_query( $loadedArguments ) . "' )"
					);
					$logURL =
						"SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE (`log_type` = 'bqchangestatus' AND `log_object` = '" .
						$result['queue_id'] .
						"') OR (`log_type` = 'bqmasschange' AND `log_timestamp` >= '{$result['queue_timestamp']}' AND `log_timestamp` <= '{$result['status_timestamp']}') ORDER BY `log_timestamp` ASC;";
					$logElement = "";
					if ( $res = $dbObject->queryDB( $logURL ) ) {
						$result = $res->fetch_all( MYSQLI_ASSOC );
						loadLogUsers( $result );
						foreach ( $result as $entry ) {
							$logElement .= "<li>" . getLogText( $entry ) . "</li>\n";
						}
						if ( empty( $result ) ) {
							$bodyHTML->assignElement( "logjobdata", "{{{none}}}" );
						} else {
							$bodyHTML->assignElement( "logjobdata", $logElement );
						}
					}
				} else {
					switch ( $result['queue_status'] ) {
						case 0:
							$status = "queued";
							break;
						case 1:
							$status = "running";
							break;
						case 2:
							$status = "complete";
							break;
						case 3:
							$status = "killed";
							break;
						case 4:
							$status = "suspended";
							break;
						default:
							$status = "unknown";
							break;
					}
					$jsonOutAPI = array_merge( $jsonOutAPI, [
							'id' => $result['queue_id'],
							'status' => $status,
							'requestedby' => $result['user_name'],
							'targetwiki' => $result['wiki'],
							'queued' => $result['queue_timestamp'],
							'lastupdate' => $result['status_timestamp'],
							'totalpages' => $result['worker_target'],
							'completedpages' => $result['worker_finished'],
							'runstats' => unserialize( $result['run_stats'], [ 'allowed_classes' => false ] )
						]
					);
				}
			} else {
				if ( $jsonOutAPI === false ) {
					$mainHTML->setMessageBox( "danger", "{{{joberror}}}", "{{{job404}}}" );
					$bodyHTML->assignElement( "jobdisplaycontrol", "none" );
				} else {
					$jsonOutAPI['requesterror'] = "404";
					$jsonOutAPI['errormessage'] = "The job being looked up doesn't exist.";
				}
			}
		} else {
			if ( $jsonOutAPI === false ) {
				$mainHTML->setMessageBox( "danger", "{{{dberror}}}", "{{{unknownerror}}}" );
				$bodyHTML->assignElement( "jobdisplaycontrol", "none" );
			} else {
				$jsonOutAPI['requesterror'] = "dberror";
				$jsonOutAPI['errormessage'] = "An unknown DB error occurred.";
			}
		}
	} elseif ( $jsonOutAPI === false ) {
		$bodyHTML->assignElement( "jobdisplaycontrol", "none" );
	} else {
		$jsonOutAPI['missingvalue'] = "id";
		$jsonOutAPI['errormessage'] = "This value is required to identify the job being looked up.";
	}
	if ( $jsonOutAPI === false ) {
		$bodyHTML->finalize();
		$mainHTML->assignElement( "tooltitle", "{{{jobview}}}" );
		$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
	}
}

function loadStats( &$jsonOut = [] ) {
	global $loadedArguments, $dbObject, $accessibleWikis;
	$statSQL = "SELECT * FROM " . DB::quoteIdentifier( DB ) . ".externallinks_statistics";
	$toCheck = [
		'time-start', 'time-end', 'only-day', 'only-month', 'only-year', 'only-wiki', 'only-key', 'min-value',
		'max-value'
	];
	foreach ( $toCheck as $var ) {
		if ( !empty( $loadedArguments[$var] ) ) {
			$statSQL .= ' WHERE';
			break;
		}
	}
	$needsAnd = false;
	if ( !empty( $loadedArguments['time-start'] ) ) {
		if ( strtotime( $loadedArguments['time-start'] ) === false ) {
			$jsonOut['result'] = 'fail';
			$jsonOut['errormessage'] = 'An invalid timestamp was provided for \'time-start\'';

			return false;
		}
		$statSQL .= " `stat_timestamp` >= '" . date( 'Y-m-d', strtotime( $loadedArguments['time-start'] ) ) . "'";
		$needsAnd = true;
	}
	if ( !empty( $loadedArguments['time-end'] ) ) {
		if ( strtotime( $loadedArguments['time-end'] ) === false ) {
			$jsonOut['result'] = 'fail';
			$jsonOut['errormessage'] = 'An invalid timestamp was provided for \'time-end\'';

			return false;
		}
		if ( $needsAnd ) $statSQL .= " AND";
		$statSQL .= " `stat_timestamp` <= '" . date( 'Y-m-d', strtotime( $loadedArguments['time-end'] ) ) . "'";
		$needsAnd = true;
	}
	if ( !empty( $loadedArguments['only-day'] ) ) {
		$days = explode( '|', trim( $loadedArguments['only-day'] ) );
		foreach ( $days as $tid => $day ) {
			if ( ( $days[$tid] = (int)$day ) < 1 || $days[$tid] > 31 ) {
				$jsonOut['result'] = 'fail';
				$jsonOut['errormessage'] = 'An invalid value was given for the \'only-day\' option.';

				return false;
			}
		}
		if ( $needsAnd ) $statSQL .= " AND";
		$statSQL .= " `stat_day` IN (" . implode( ',', $days ) . ")";
		$needsAnd = true;
	}
	if ( !empty( $loadedArguments['only-month'] ) ) {
		$months = explode( '|', trim( $loadedArguments['only-month'] ) );
		foreach ( $months as $tid => $month ) {
			if ( ( $months[$tid] = (int)$month ) < 1 || $months[$tid] > 12 ) {
				$jsonOut['result'] = 'fail';
				$jsonOut['errormessage'] = 'An invalid value was given for the \'only-month\' option.';

				return false;
			}
		}
		if ( $needsAnd ) $statSQL .= " AND";
		$statSQL .= " `stat_month` IN (" . implode( ',', $months ) . ")";
		$needsAnd = true;
	}
	if ( !empty( $loadedArguments['only-year'] ) ) {
		$years = explode( '|', trim( $loadedArguments['only-year'] ) );
		foreach ( $years as $tid => $year ) {
			if ( ( $years[$tid] = (int)$year ) < 2015 || $years[$tid] > (int)date( 'Y' ) ) {
				$jsonOut['result'] = 'fail';
				$jsonOut['errormessage'] = 'An invalid value was given for the \'only-year\' option.';

				return false;
			}
		}
		if ( $needsAnd ) $statSQL .= " AND";
		$statSQL .= " `stat_year` IN (" . implode( ',', $years ) . ")";
		$needsAnd = true;
	}
	if ( !empty( $loadedArguments['only-wiki'] ) ) {
		$wikis = explode( '|', trim( $loadedArguments['only-wiki'] ) );
		foreach ( $wikis as $tid => $wiki ) {
			if ( !isset( $accessibleWikis[$wiki] ) ) {
				$jsonOut['result'] = 'fail';
				$jsonOut['errormessage'] = 'An invalid value was given for the \'only-wiki\' option.';

				return false;
			}
			$wikis[$tid] = $dbObject->sanitize( $wiki );
		}
		if ( $needsAnd ) $statSQL .= " AND";
		$statSQL .= " `stat_wiki` IN ('" . implode( "','", $wikis ) . "')";
		$needsAnd = true;
	}
	if ( !empty( $loadedArguments['only-key'] ) ) {
		$keys = explode( '|', trim( $loadedArguments['only-key'] ) );
		foreach ( $keys as $tid => $key ) {
			$keys[$tid] = $dbObject->sanitize( $key );
		}
		if ( $needsAnd ) $statSQL .= " AND";
		$statSQL .= " `stat_key` IN ('" . implode( "','", $keys ) . "')";
		$needsAnd = true;
	}
	if ( !empty( $loadedArguments['min-value'] ) ) {
		$minimum = (int)$loadedArguments['min-value'];
		if ( $minimum < 0 ) {
			$jsonOut['result'] = 'fail';
			$jsonOut['errormessage'] = 'An invalid value was given for the \'min-value\' option.';

			return false;
		}
		if ( $needsAnd ) $statSQL .= " AND";
		$statSQL .= " `stat_value` >= $minimum";
		$needsAnd = true;
	}
	if ( !empty( $loadedArguments['max-value'] ) ) {
		$maximum = (int)$loadedArguments['max-value'];
		if ( $maximum < 0 ) {
			$jsonOut['result'] = 'fail';
			$jsonOut['errormessage'] = 'An invalid value was given for the \'max-value\' option.';

			return false;
		}
		if ( isset( $minimum ) && $maximum < $minimum ) {
			$jsonOut['result'] = 'fail';
			$jsonOut['errormessage'] = 'An invalid value was given for the \'max-value\' option.';

			return false;
		}
		if ( $needsAnd ) $statSQL .= " AND";
		$statSQL .= " `stat_value` <= $maximum";
	}
	$statSQL .= ";";
	$res = $dbObject->queryDB( $statSQL );
	if ( !empty( $loadedArguments['format'] ) ) {
		switch ( $loadedArguments['format'] ) {
			case 'tsv':
				$keys = [];
				while ( $result = $res->fetch_assoc() ) {
					if ( !isset( $jsonOut['result'] ) ) $jsonOut['result'] = 'success';
					$jsonOut['statistics'][$result['stat_wiki']][$result['stat_timestamp']][$result['stat_key']] =
						(int)$result['stat_value'];
					if ( !in_array( $result['stat_key'], $keys ) ) $keys[] = $result['stat_key'];
				}
				$tsv = "Wiki\tTimestamp";
				foreach ( $keys as $key ) $tsv .= "\t$key";
				$tsv .= "\n";
				foreach ( $jsonOut['statistics'] as $wiki => $stats ) foreach ( $stats as $timestamp => $keys ) {
					$tsv .= "$wiki\t$timestamp";
					foreach ( $keys as $value ) $tsv .= "\t$value";
					$tsv .= "\n";
				}
				$jsonOut['statistics'] = $tsv;
				break;
			case 'flat':
				$keys = [];
				while ( $result = $res->fetch_assoc() ) {
					if ( !isset( $jsonOut['result'] ) ) $jsonOut['result'] = 'success';
					$jsonOut['statistics'][$result['stat_wiki']][$result['stat_timestamp']][$result['stat_key']] =
						(int)$result['stat_value'];
					if ( !in_array( $result['stat_key'], $keys ) ) $keys[] = $result['stat_key'];
				}
				$jsonObjects = [];
				foreach ( $jsonOut['statistics'] as $wiki => $stats ) foreach ( $stats as $timestamp => $keys ) {
					$json = [
						'Wiki' => $wiki,
						'Timestamp' => $timestamp
					];
					foreach ( $keys as $key => $value ) $json[$key] = $value;
					$jsonObjects[] = $json;
				}
				$jsonOut['statistics'] = $jsonObjects;
				break;
			case 'group-time-flat':
				while ( $result = $res->fetch_assoc() ) {
					if ( !isset( $jsonOut['result'] ) ) $jsonOut['result'] = 'success';
					$jsonOut['statistics'][$result['stat_timestamp']][$result['stat_wiki']][$result['stat_key']] =
						(int)$result['stat_value'];
				}
				break;
			case 'group-wiki-flat':
				while ( $result = $res->fetch_assoc() ) {
					if ( !isset( $jsonOut['result'] ) ) $jsonOut['result'] = 'success';
					$jsonOut['statistics'][$result['stat_wiki']][$result['stat_timestamp']][$result['stat_key']] =
						(int)$result['stat_value'];
				}
				break;
			case 'group-time':
				while ( $result = $res->fetch_assoc() ) {
					if ( !isset( $jsonOut['result'] ) ) $jsonOut['result'] = 'success';
					$jsonOut['statistics'][(int)$result['stat_year']][(int)$result['stat_month']][(int)$result['stat_day']][$result['stat_wiki']][$result['stat_key']] =
						(int)$result['stat_value'];
				}
				break;
			case 'group-wiki':
			default:
				while ( $result = $res->fetch_assoc() ) {
					if ( !isset( $jsonOut['result'] ) ) $jsonOut['result'] = 'success';
					$jsonOut['statistics'][$result['stat_wiki']][(int)$result['stat_year']][(int)$result['stat_month']][(int)$result['stat_day']][$result['stat_key']] =
						(int)$result['stat_value'];
				}
				break;
		}
	} else {
		while ( $result = $res->fetch_assoc() ) {
			if ( !isset( $jsonOut['result'] ) ) $jsonOut['result'] = 'success';
			$jsonOut['statistics'][$result['stat_wiki']][(int)$result['stat_year']][(int)$result['stat_month']][(int)$result['stat_day']][$result['stat_key']] =
				(int)$result['stat_value'];
		}
	}
	if ( !isset( $jsonOut['result'] ) ) {
		$jsonOut['result'] = 'fail';

		return false;
	}

	return true;
}

function loadLogViewer() {
	global $mainHTML, $userObject, $loadedArguments, $dbObject, $oauthObject;
	$bodyHTML = new HTMLLoader( "logview", $userObject->getLanguage() );
	if ( empty( $loadedArguments['offset'] ) || !is_numeric( $loadedArguments['offset'] ) ) {
		$offset = false;
	} else {
		$offset = $loadedArguments['offset'];
	}
	$maxEntryCount = 500;
	$logsqljoin = "";
	if ( !isset( $loadedArguments['tos'] ) && !isset( $loadedArguments['admin'] ) &&
		!isset( $loadedArguments['fpreport'] ) && !isset( $loadedArguments['data'] ) &&
		!isset( $loadedArguments['bot'] )
	) {
		$logsql = " WHERE";
		if ( isset( $loadedArguments['username'] ) && !empty( $loadedArguments['username'] ) ) {
			$logsqljoin =
				" LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.user_link_id=" . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog.log_user ";
			$logsql .= " `user_name` = '" . $dbObject->sanitize( $loadedArguments['username'] ) .
				"' AND " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.wiki = '" . $dbObject->sanitize( WIKIPEDIA ) . "' AND";
			$bodyHTML->assignElement( "usernamevalueelement",
				"value=\"" . HTMLLoader::escapeHTML( $loadedArguments['username'] ) . "\""
			);
		}
		$logsql .= " (" . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog.wiki = '" . $dbObject->sanitize( WIKIPEDIA ) .
			"' OR " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog.wiki = 'global')";
		$previoussql = $logsql;
		if ( $offset ) {
			$logsql .= ' AND `log_id` <= ' . $offset;
			$previoussql .= ' AND `log_id` > ' . $offset;
		}
		$logsql .= " ORDER BY `log_id` DESC LIMIT " . ( $maxEntryCount + 1 ) . ";";
		$previoussql .= " ORDER BY `log_id` ASC LIMIT " . ( $maxEntryCount - 1 ) . ",1;";
	} else {
		$logsql = " WHERE (";
		$needOr = false;
		if ( isset( $loadedArguments['tos'] ) ) {
			$logsqlt = "( `log_type` = 'tos' AND `log_action` IN (";
			foreach ( $loadedArguments['tos'] as $value ) {
				if ( $value == "accept" || $value == "decline" ) {
					$bodyHTML->assignElement( "{$value}1-selected", " selected" );
					$inList[] = $value;
				}
			}
			if ( !empty( $inList ) ) {
				$inList = array_map( [ $dbObject, 'sanitize' ], $inList );
				$logsqlt .= "'" . implode( "','", $inList ) . "'";
				$logsql .= $logsqlt . ") )";
				$needOr = true;
			}
		}
		if ( isset( $loadedArguments['admin'] ) ) {
			foreach ( $loadedArguments['admin'] as $value ) {
				if ( $value == "permissionchange" || $value == "permissionchangeglobal" ) {
					if ( !isset( $logsqlp ) ) $logsqlp = "( `log_type` = 'permissionchange' AND `log_action` IN (";
					$inListP[] = $value;
					$bodyHTML->assignElement( "$value-selected", " selected" );
				}
				if ( $value == "block" || $value == "unblock" || $value == "selfunblock" ) {
					if ( !isset( $logsqlb ) ) $logsqlb = "( `log_type` = 'block' AND `log_action` IN (";
					$inListB[] = $value;
					$bodyHTML->assignElement( "$value-selected", " selected" );
				}
			}
			if ( !empty( $inListP ) ) {
				$inListP = array_map( [ $dbObject, 'sanitize' ], $inListP );
				$logsqlp .= "'" . implode( "','", $inListP ) . "'";
				if ( $needOr === true ) $logsql .= " OR ";
				$logsql .= $logsqlp . ") )";
				$needOr = true;
			}
			if ( !empty( $inListB ) ) {
				$inListB = array_map( [ $dbObject, 'sanitize' ], $inListB );
				$logsqlb .= "'" . implode( "','", $inListB ) . "'";
				if ( $needOr === true ) $logsql .= " OR ";
				$logsql .= $logsqlb . ") )";
				$needOr = true;
			}
		}
		if ( isset( $loadedArguments['fpreport'] ) ) {
			$logsqlt = "( `log_type` = 'fpreport' AND `log_action` IN (";
			foreach ( $loadedArguments['fpreport'] as $value ) {
				if ( $value == "report" || $value == "decline" || $value == "open" || $value == "fix" ) {
					$bodyHTML->assignElement( "$value-selected", " selected" );
					$inList[] = $value;
				}
			}
			if ( !empty( $inList ) ) {
				$inList = array_map( [ $dbObject, 'sanitize' ], $inList );
				$logsqlt .= "'" . implode( "','", $inList ) . "'";
				if ( $needOr === true ) $logsql .= " OR ";
				$logsql .= $logsqlt . ") )";
				$needOr = true;
			}
		}
		if ( isset( $loadedArguments['data'] ) ) {
			foreach ( $loadedArguments['data'] as $value ) {
				$logsqlt = "( ( `log_type` = 'urldata' OR `log_type` = 'domaindata' ) AND `log_action` IN (";
				if ( $value == "changestate" || $value == "changeglobalstate" || $value == "changeaccess" ||
					$value == "changearchive"
				) {
					$inList[] = $value;
					$bodyHTML->assignElement( "$value-selected", " selected" );
				}
			}
			if ( !empty( $inList ) ) {
				$inList = array_map( [ $dbObject, 'sanitize' ], $inList );
				$logsqlt .= "'" . implode( "','", $inList ) . "'";
				if ( $needOr === true ) $logsql .= " OR ";
				$logsql .= $logsqlt . ") )";
				$needOr = true;
			}
		}
		if ( isset( $loadedArguments['bot'] ) ) {
			foreach ( $loadedArguments['bot'] as $value ) {
				if ( $value == "analyzepage" ) {
					if ( !isset( $logsqla ) ) $logsqla = "( `log_type` = 'analyzepage' AND `log_action` IN (";
					$inListA[] = $value;
					$bodyHTML->assignElement( "$value-selected", " selected" );
				}
				if ( $value == "submit" || $value == "suspend" || $value == "unsuspend" || $value == "kill" ||
					$value == "finish"
				) {
					if ( !isset( $logsqlq ) ) $logsqlq = "( `log_type` = 'bqchangestatus' AND `log_action` IN (";
					$inListQ[] = $value;
					$bodyHTML->assignElement( "$value-selected", " selected" );
				}
			}
			if ( !empty( $inListA ) ) {
				$inListA = array_map( [ $dbObject, 'sanitize' ], $inListA );
				$logsqla .= "'" . implode( "','", $inListA ) . "'";
				if ( $needOr === true ) $logsql .= " OR ";
				$logsql .= $logsqla . ") )";
				$needOr = true;
			}
			if ( !empty( $inListQ ) ) {
				$inListQ = array_map( [ $dbObject, 'sanitize' ], $inListQ );
				$logsqlq .= "'" . implode( "','", $inListQ ) . "'";
				if ( $needOr === true ) $logsql .= " OR ";
				$logsql .= $logsqlq . ") )";
				$needOr = true;
			}
		}
		$logsql .= ")";
		if ( isset( $loadedArguments['username'] ) && !empty( $loadedArguments['username'] ) ) {
			$logsqljoin =
				" LEFT JOIN " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user ON " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.user_link_id=" . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog.log_user ";
			$logsql .= " AND `user_name` = '" . $dbObject->sanitize( $loadedArguments['username'] ) .
				"' AND " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_user.wiki = '" . $dbObject->sanitize( WIKIPEDIA ) . "'";
			$bodyHTML->assignElement( "usernamevalueelement",
				"value=\"" . HTMLLoader::escapeHTML( $loadedArguments['username'] ) . "\""
			);
		}
		$logsql .= " AND (" . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog.wiki = '" . $dbObject->sanitize( WIKIPEDIA ) .
			"' OR " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog.wiki = 'global')";
		$previoussql = $logsql;
		if ( $offset ) {
			$logsql .= ' AND `log_id` <= ' . $loadedArguments['offset'];
			$previoussql .= ' AND `log_id` > ' . $offset;
		}
		$logsql .= " ORDER BY `log_id` DESC LIMIT " . ( $maxEntryCount + 1 ) . ";";
		$previoussql .= " ORDER BY `log_id` ASC LIMIT " . ( $maxEntryCount - 1 ) . ",1;";
	}
	$sql = "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog" . $logsqljoin . "$logsql";
	$previoussql = "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog" . "$logsqljoin" . "$previoussql";
	$logElement = "";
	$counter = 0;
	if ( $res = $dbObject->queryDB( $sql ) ) {
		$result = $res->fetch_all( MYSQLI_ASSOC );
		loadLogUsers( $result );
		foreach ( $result as $entry ) {
			$counter++;
			if ( $counter > $maxEntryCount ) {
				$nextPage = $entry['log_id'];
				continue;
			}
			$logElement .= "<li>" . getLogText( $entry ) . "</li>\n";
		}
		if ( empty( $result ) ) {
			$bodyHTML->assignElement( "log", "{{{none}}}" );
		} else {
			$bodyHTML->assignElement( "log", $logElement );
		}
	}
	if ( $offset && $res = $dbObject->queryDB( $previoussql ) ) {
		$previousPage = $res->fetch_assoc();
		if ( !is_null( $previousPage ) ) $previousPage = $previousPage['log_id'];
	}
	$urlbuilder = $loadedArguments;
	unset( $urlbuilder['action'], $urlbuilder['token'], $urlbuilder['checksum'], $urlbuilder['id'] );
	if ( !isset( $loadedArguments['offset'] ) || $loadedArguments['offset'] <= 1 || !isset( $previousPage ) ) {
		$bodyHTML->assignElement( "prevbuttonora", "button" );
		$bodyHTML->assignElement( "prevpagedisabled", "disabled=\"disable\"" );
	} else {
		$bodyHTML->assignElement( "prevbuttonora", "a" );
		$url = "index.php?";
		unset( $urlbuilder['offset'] );
		if ( !empty( $urlbuilder ) ) $url .= http_build_query( $urlbuilder ) . "&";
		$url .= "offset=" . $previousPage;
		$bodyHTML->assignElement( "prevpageurl", $url );
	}
	if ( $counter <= $maxEntryCount ) {
		$bodyHTML->assignElement( "nextbuttonora", "button" );
		$bodyHTML->assignElement( "nextpagedisabled", "disabled=\"disable\"" );
	} else {
		$bodyHTML->assignElement( "nextbuttonora", "a" );
		$url = "index.php?";
		unset( $urlbuilder['offset'] );
		if ( !empty( $urlbuilder ) ) $url .= http_build_query( $urlbuilder ) . "&";
		$url .= "offset=$nextPage";
		$bodyHTML->assignElement( "nextpageurl", $url );
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{logview}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadArchiveTemplateDefiner() {
	global $mainHTML, $userObject, $loadedArguments;
	$bodyHTML = new HTMLLoader( "archivetemplaterules", $userObject->getLanguage() );
	if ( !validatePermission( "definearchivetemplates", false ) ) {
		loadPermissionError( "definearchivetemplates" );

		return;
	}
	$archiveTemplates = CiteMap::getMaps( WIKIPEDIA, false, 'archive' );
	$tableHTML = "<table class=\"table table-hover\">\n";
	foreach ( $archiveTemplates as $template => $data ) {
		$templateRenders = $data['archivetemplatedefinitions']->renderMap();
		if ( isset( $loadedArguments['archiveedit'] ) && $loadedArguments['archiveedit'] == $template ) {
			$tableHTML .= "<tr class=\"active\">\n";
		} else $tableHTML .= "<tr>\n";
		$tableHTML .= "	<th scope=\"row\">
		<h3>$template</h3><br>
		<span class='text-center'>";
		foreach ( $templateRenders as $service => $render ) {
			$tableHTML .= "$service: $render<br>";
		}
		$tableHTML .= "</span>
	</th>
	<td>
		<a href=\"index.php?page=systemconfig&systempage=definearchives&archiveedit=$template#editor\" class=\"btn btn-primary pull-right\"><span class=\"glyphicon glyphicon-pencil\"></span></a>
	</td>
</tr>\n";
	}
	$tableHTML .= "</table>\n";
	$bodyHTML->assignElement( "templatestable", $tableHTML );
	if ( isset( $loadedArguments['archiveedit'] ) ||
		( isset( $loadedArguments['action'] ) && $loadedArguments['action'] = "definearchivetemplate" ) ) {
		$bodyHTML->assignElement( "editorvisibility", "block" );
		if ( !empty( $loadedArguments['archiveedit'] ) ) {
			if ( $loadedArguments['archiveedit'] != 1 ) {
				$bodyHTML->assignElement( "templatename", HTMLLoader::escapeHTML( $loadedArguments['archiveedit'] ) );
				$bodyHTML->assignAfterElement( "template", HTMLLoader::escapeHTML( $loadedArguments['archiveedit'] ) );
				$bodyHTML->assignElement( 'archivenamedisabled', 'readonly="readonly"' );
				if ( isset( $archiveTemplates[$loadedArguments['archiveedit']] ) ) {
					$bodyHTML->assignElement( "archivetemplateeditorheader", "{{{editarchivetemplate}}}" );
					$bodyHTML->assignElement( "archivetemplatedefinitions",
						$archiveTemplates[$loadedArguments['archiveedit']]['archivetemplatedefinitions']->getString()
					);
					$bodyHTML->assignElement( "template" .
						$archiveTemplates[$loadedArguments['archiveedit']]['templatebehavior'],
						"checked"
					);
				} else {
					$bodyHTML->assignElement( "archivetemplateeditorheader", "{{{createarchivetemplate}}}" );
				}
			} else {
				$bodyHTML->assignElement( "archivetemplateeditorheader", "{{{createarchivetemplate}}}" );
			}
		}
		if ( isset( $loadedArguments['templatename'] ) ) {
			$bodyHTML->assignElement( "templatename",
				HTMLLoader::escapeHTML( $loadedArguments['templatename']
				)
			);
		}
		if ( isset( $loadedArguments['archivetemplatedefinitions'] ) ) {
			$bodyHTML->assignElement( "archivetemplatedefinitions",
				HTMLLoader::escapeHTML( $loadedArguments['archivetemplatedefinitions']
				)
			);
		}
		if ( isset( $loadedArguments['templatebehavior'] ) ) switch ( $loadedArguments['templatebehavior'] ) {
			case "append":
			case "swallow":
				$bodyHTML->assignElement( "template" . $loadedArguments['templatebehavior'], "checked" );
				break;
			default:
				$bodyHTML->assignElement( "templateappend", "checked" );
				break;
		}
	} else {
		$bodyHTML->assignElement( "editorvisibility", "none" );
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{definearchivetemplateshead}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadUserGroupsDefiner() {
	global $mainHTML, $userObject, $loadedArguments;
	$bodyHTML = new HTMLLoader( "definegroups", $userObject->getLanguage() );
	if ( !validatePermission( "defineusergroups", false ) ) {
		loadPermissionError( "defineusergroups" );

		return;
	}
	$flagsElement = "";
	$columnCounter = 0;
	foreach ( $userObject->getAllFlags() as $flag ) {
		if ( $columnCounter === 0 ) $flagsElement .= "<div class=\"row\">\n";
		$flagsElement .= "<div class=\"col-md-4\">\n";
		$flagsElement .= " <label class=\"checkbox-inline\">\n";
		$flagsElement .= "   ";
		$flagsElement .= "<input aria-label='{{{{flaglistgroup}}}}$flag";
		$flagsElement .= "' type=\"checkbox\" id=\"{{{{flaglistgroup}}}}$flag\" name=\"{{{{flaglistgroup}}}}$flag\"";
		$flagsElement .= " {{{{{$flag}checked}}}}";
		$flagsElement .= ">\n";
		$flagsElement .= "   <span aria-hidden=\"true\">$flag</span>";
		$flagsElement .= "\n";
		$flagsElement .= " </label>\n";
		$flagsElement .= "</div>\n";
		if ( $columnCounter === 2 ) {
			$columnCounter = 0;
			$flagsElement .= "</div>\n";
		} else {
			$columnCounter++;
		}
	}
	if ( $columnCounter !== 0 ) {
		$flagsElement .= "</div>\n";
	}
	$inheritsHTML = new HTMLLoader( $flagsElement, $userObject->getLanguage() );
	$inheritsHTML->assignElement( "flaglistgroup", "inherit" );
	$grantHTML = new HTMLLoader( $flagsElement, $userObject->getLanguage() );
	$grantHTML->assignElement( "flaglistgroup", "grant" );
	$removeHTML = new HTMLLoader( $flagsElement, $userObject->getLanguage() );
	$removeHTML->assignElement( "flaglistgroup", "remove" );
	$userGroups = DB::getConfiguration( "global", "interface-usergroups" );
	$tableHTML = "<table class=\"table table-hover\">\n";
	foreach ( $userGroups as $group => $data ) {
		if ( isset( $loadedArguments['groupname'] ) && $loadedArguments['groupname'] == $group ) {
			$tableHTML .= "<tr class=\"active\">\n";
		} else $tableHTML .= "<tr>\n";
		$tableHTML .= "	<th scope=\"row\">
		<h3><span class=\"label label-{$data['labelclass']}\" ]>$group</span></h3>
	</th>
	<td>
		<a href=\"index.php?page=systemconfig&systempage=configuregroups&groupedit=$group#usergroupeditor\" class=\"btn btn-primary pull-right\"><span class=\"glyphicon glyphicon-pencil\"></span></a>
	</td>
</tr>\n";
	}
	$tableHTML .= "</table>\n";
	$bodyHTML->assignElement( "usergroupstable", $tableHTML );
	if ( !isset( $loadedArguments['action'] ) || $loadedArguments['action'] != "defineusergroup" ) {
		if ( $userObject->defineGroups() === false ) {
			$mainHTML->setMessageBox( "info", "{{{missinggroupsheader}}}",
				"{{{missinggroupsmessage}}}"
			);
		}
	}
	if ( isset( $loadedArguments['groupedit'] ) ||
		( isset( $loadedArguments['action'] ) && $loadedArguments['action'] = "defineusergroup" ) ) {
		$bodyHTML->assignElement( "usergroupeditorvisibility", "block" );
		if ( !empty( $loadedArguments['groupedit'] ) ) {
			if ( $loadedArguments['groupedit'] != 1 ) {
				$bodyHTML->assignElement( "usergroupname", HTMLLoader::escapeHTML( $loadedArguments['groupedit'] ) );
				if ( isset( $userGroups[$loadedArguments['groupedit']] ) ) {
					$bodyHTML->assignElement( "usergroupeditorheader", "{{{editusergroupheader}}}" );
					$bodyHTML->assignAfterElement( "group", HTMLLoader::escapeHTML( $loadedArguments['groupedit'] ) );
					$bodyHTML->assignElement( "inheritsgroups",
						implode( ", ",
							$userGroups[$loadedArguments['groupedit']]['inheritsgroups']
						)
					);
					foreach ( $userGroups[$loadedArguments['groupedit']]['inheritsflags'] as $flag ) {
						$inheritsHTML->assignElement( "{$flag}checked", "checked" );
					}
					$bodyHTML->assignElement( "assigngroups",
						implode( ", ", $userGroups[$loadedArguments['groupedit']]['assigngroups']
						)
					);
					$bodyHTML->assignElement( "removegroups",
						implode( ", ", $userGroups[$loadedArguments['groupedit']]['removegroups']
						)
					);
					foreach ( $userGroups[$loadedArguments['groupedit']]['assignflags'] as $flag ) {
						$grantHTML->assignElement( "{$flag}checked", "checked" );
					}
					foreach ( $userGroups[$loadedArguments['groupedit']]['removeflags'] as $flag ) {
						$removeHTML->assignElement( "{$flag}checked", "checked" );
					}
					$bodyHTML->assignElement( $userGroups[$loadedArguments['groupedit']]['labelclass'] . "checked",
						"checked"
					);
					$bodyHTML->assignElement( "registeredlatest",
						$userGroups[$loadedArguments['groupedit']]['autoacquire']['registered']
					);
					$bodyHTML->assignElement( "lowesteditcount",
						$userGroups[$loadedArguments['groupedit']]['autoacquire']['editcount']
					);
					$bodyHTML->assignElement( "withwikigroup", implode( ", ",
							$userGroups[$loadedArguments['groupedit']]['autoacquire']['withwikigroup']
						)
					);
					$bodyHTML->assignElement( "withwikiright", implode( ", ",
							$userGroups[$loadedArguments['groupedit']]['autoacquire']['withwikiright']
						)
					);
					if ( isset( $userGroups[$loadedArguments['groupedit']]['autoacquire']['anonymous'] ) ) {
						$bodyHTML->assignElement( "anonymouschecked",
							"checked"
						);
					}
				} else {
					$bodyHTML->assignElement( "usergroupeditorheader", "{{{createusergroupheader}}}" );
				}
			} else {
				$bodyHTML->assignElement( "usergroupeditorheader", "{{{createusergroupheader}}}" );
			}
		}
		if ( isset( $loadedArguments['usergroupname'] ) ) {
			$bodyHTML->assignElement( "usergroupname",
				HTMLLoader::escapeHTML( $loadedArguments['usergroupname']
				)
			);
		}
		if ( isset( $loadedArguments['inheritsgroups'] ) ) {
			$bodyHTML->assignElement( "inheritsgroups",
				HTMLLoader::escapeHTML( $loadedArguments['inheritsgroups']
				)
			);
		}
		foreach ( $userObject->getAllFlags() as $flag ) {
			if ( isset( $loadedArguments['inherit' . $flag] ) &&
				$loadedArguments['inherit' . $flag] == "on" ) {
				$inheritsHTML->assignElement( "{$flag}checked", "checked"
				);
			}
		}
		if ( isset( $loadedArguments['assigngroups'] ) ) {
			$bodyHTML->assignElement( "assigngroups",
				HTMLLoader::escapeHTML( $loadedArguments['assigngroups']
				)
			);
		}
		if ( isset( $loadedArguments['removegroups'] ) ) {
			$bodyHTML->assignElement( "removegroups",
				HTMLLoader::escapeHTML( $loadedArguments['removegroups']
				)
			);
		}
		foreach ( $userObject->getAllFlags() as $flag ) {
			if ( isset( $loadedArguments['grant' . $flag] ) &&
				$loadedArguments['grant' . $flag] == "on" ) {
				$grantHTML->assignElement( "{$flag}checked", "checked" );
			}
		}
		foreach ( $userObject->getAllFlags() as $flag ) {
			if ( isset( $loadedArguments['remove' . $flag] ) &&
				$loadedArguments['remove' . $flag] == "on" ) {
				$removeHTML->assignElement( "{$flag}checked", "checked" );
			}
		}
		if ( isset( $loadedArguments['groupclass'] ) ) {
			$bodyHTML->assignElement( $loadedArguments['groupclass'] .
				"checked", "checked"
			);
		}
		if ( isset( $loadedArguments['registeredlatest'] ) ) {
			$bodyHTML->assignElement( "registeredlatest",
				HTMLLoader::escapeHTML( $loadedArguments['registeredlatest']
				)
			);
		}
		if ( isset( $loadedArguments['lowesteditcount'] ) ) {
			$bodyHTML->assignElement( "lowesteditcount",
				HTMLLoader::escapeHTML( $loadedArguments['lowesteditcount']
				)
			);
		}
		if ( isset( $loadedArguments['withwikigroup'] ) ) {
			$bodyHTML->assignElement( "withwikigroup",
				HTMLLoader::escapeHTML( $loadedArguments['withwikigroup']
				)
			);
		}
		if ( isset( $loadedArguments['withwikiright'] ) ) {
			$bodyHTML->assignElement( "withwikiright",
				HTMLLoader::escapeHTML( $loadedArguments['withwikiright']
				)
			);
		}
		if ( isset( $loadedArguments['anonymous'] ) &&
			$loadedArguments['anonymous'] == "on" ) {
			$bodyHTML->assignElement( "anonymous", "checked" );
		}
		$inheritsHTML->finalize();
		$bodyHTML->assignElement( "inheritsflags", $inheritsHTML->getLoadedTemplate() );
		$grantHTML->finalize();
		$bodyHTML->assignElement( "assignflags", $grantHTML->getLoadedTemplate() );
		$removeHTML->finalize();
		$bodyHTML->assignElement( "removeflags", $removeHTML->getLoadedTemplate() );
	} else {
		$bodyHTML->assignElement( "usergroupeditorvisibility", "none" );
	}
	$listBody = "";
	foreach ( $userObject->getAllFlags() as $flag ) {
		$listBody .= "<li><b>$flag:</b> - {{{{$flag}}}}</li>\n";
	}
	$bodyHTML->assignElement( "permissionsexplanationbody", $listBody );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{definegroupsheader}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadSetup1() {
	global $mainHTML, $userObject, $loadedArguments, $oauthKeys;
	if ( !validatePermission( "configuresystemsetup", false ) ) {
		loadPermissionError( "configuresystemsetup" );

		return;
	}
	$bodyHTML = new HTMLLoader( "setup1", $userObject->getLanguage() );
	$bodyHTML->assignElement( "actiontarget", "index.php?page=systemconfig&systempage=setup1" );
	if ( isset( $loadedArguments['disableEdits'] ) ) {
		if ( $loadedArguments['disableEdits'] == 1 ) {
			$bodyHTML->assignElement( "disableEdits1", "checked" );
		} else $bodyHTML->assignElement( "disableEdits0", "checked" );
	}
	if ( isset( $loadedArguments['userAgent'] ) ) {
		$bodyHTML->assignElement( "userAgent",
			HTMLLoader::escapeHTML( $loadedArguments['userAgent']
			)
		);
	}
	if ( isset( $loadedArguments['cidUserAgent'] ) ) {
		$bodyHTML->assignElement( "cidUserAgent",
			HTMLLoader::escapeHTML( $loadedArguments['cidUserAgent']
			)
		);
	}
	if ( isset( $loadedArguments['taskname'] ) ) {
		$bodyHTML->assignElement( "taskname",
			HTMLLoader::escapeHTML( $loadedArguments['taskname']
			)
		);
	}
	if ( isset( $loadedArguments['enableAPILogging'] ) ) {
		if ( $loadedArguments['enableAPILogging'] == 1 ) {
			$bodyHTML->assignElement( "enableAPILogging1", "checked" );
		} else $bodyHTML->assignElement( "enableAPILogging0", "checked" );
	}
	if ( isset( $loadedArguments['expectedValue'] ) ) {
		$bodyHTML->assignElement( "expectedValue",
			HTMLLoader::escapeHTML( $loadedArguments['expectedValue']
			)
		);
	}
	if ( isset( $loadedArguments['decodeFunction'] ) ) {
		$bodyHTML->assignElement( "decodeFunction",
			HTMLLoader::escapeHTML( $loadedArguments['decodeFunction']
			)
		);
	}
	if ( isset( $loadedArguments['enableMail'] ) ) {
		if ( $loadedArguments['enableMail'] == 1 ) {
			$bodyHTML->assignElement( "enableMail1", "checked" );
		} else $bodyHTML->assignElement( "enableMail0", "checked" );
	}
	if ( isset( $loadedArguments['to'] ) ) $bodyHTML->assignElement( "to", HTMLLoader::escapeHTML( $loadedArguments['to'] ) );
	if ( isset( $loadedArguments['from'] ) ) {
		$bodyHTML->assignElement( "from",
			HTMLLoader::escapeHTML( $loadedArguments['from'] )
		);
	}
	if ( isset( $loadedArguments['guifrom'] ) ) {
		$bodyHTML->assignElement( "guifrom",
			HTMLLoader::escapeHTML( $loadedArguments['guifrom'] )
		);
	}
	if ( isset( $loadedArguments['guidomainroot'] ) ) {
		$bodyHTML->assignElement( "guidomainroot",
			HTMLLoader::escapeHTML( $loadedArguments['guidomainroot']
			)
		);
	}
	if ( isset( $loadedArguments['useCIDservers'] ) ) {
		if ( $loadedArguments['useCIDservers'] == 1 ) {
			$bodyHTML->assignElement( "useCIDservers1", "checked" );
		} else $bodyHTML->assignElement( "useCIDservers0", "checked" );
	}
	if ( isset( $loadedArguments['cidServers'] ) ) {
		$bodyHTML->assignElement( "cidServers",
			HTMLLoader::escapeHTML( $loadedArguments['cidServers']
			)
		);
	}
	if ( isset( $loadedArguments['cidAuthCode'] ) ) {
		$bodyHTML->assignElement( "cidAuthCode",
			HTMLLoader::escapeHTML( $loadedArguments['cidAuthCode']
			)
		);
	}
	if ( isset( $loadedArguments['enableProfiling'] ) ) {
		if ( $loadedArguments['enableProfiling'] == 1 ) {
			$bodyHTML->assignElement( "enableProfiling1", "checked" );
		} else $bodyHTML->assignElement( "enableProfiling0", "checked" );
	}
	if ( isset( $loadedArguments['defaultWiki'] ) ) {
		$bodyHTML->assignElement( "defaultWiki",
			HTMLLoader::escapeHTML( $loadedArguments['defaultWiki']
			)
		);
	}
	if ( isset( $loadedArguments['autoFPReport'] ) ) {
		if ( $loadedArguments['autoFPReport'] == 1 ) {
			$bodyHTML->assignElement( "autoFPReport1", "checked" );
		} else $bodyHTML->assignElement( "autoFPReport0", "checked" );
	}
	if ( isset( $loadedArguments['disableInterface'] ) ) {
		if ( $loadedArguments['disableInterface'] == 1 ) {
			$bodyHTML->assignElement( "disableInterface1", "checked" );
		} else $bodyHTML->assignElement( "disableInterface0", "checked" );
	}
	$configuration = DB::getConfiguration( "global", "systemglobals" );
	if ( !isset( $loadedArguments['disableEdits'] ) ) {
		if ( $configuration['disableEdits'] === true ) {
			$bodyHTML->assignElement( "disableEdits1", "checked" );
		} else $bodyHTML->assignElement( "disableEdits0", "checked" );
	}
	$bodyHTML->assignElement( "userAgent", HTMLLoader::escapeHTML( $configuration['userAgent'] ) );
	$bodyHTML->assignElement( "cidUserAgent", HTMLLoader::escapeHTML( $configuration['cidUserAgent'] ) );
	$bodyHTML->assignElement( "taskname", HTMLLoader::escapeHTML( $configuration['taskname'] ) );
	if ( !isset( $loadedArguments['enableAPILogging'] ) ) {
		if ( $configuration['enableAPILogging'] === true ) {
			$bodyHTML->assignElement( "enableAPILogging1", "checked" );
		} else $bodyHTML->assignElement( "enableAPILogging0", "checked" );
	}
	$bodyHTML->assignElement( "expectedValue", HTMLLoader::escapeHTML( $configuration['expectedValue'] ) );
	$bodyHTML->assignElement( "decodeFunction", HTMLLoader::escapeHTML( $configuration['decodeFunction'] ) );
	if ( !isset( $loadedArguments['enableMail'] ) ) {
		if ( $configuration['enableMail'] === true ) {
			$bodyHTML->assignElement( "enableMail1", "checked" );
		} else $bodyHTML->assignElement( "enableMail0", "checked" );
	}
	$bodyHTML->assignElement( "to", HTMLLoader::escapeHTML( $configuration['to'] ) );
	$bodyHTML->assignElement( "from", HTMLLoader::escapeHTML( $configuration['from'] ) );
	$bodyHTML->assignElement( "guifrom", HTMLLoader::escapeHTML( $configuration['guifrom'] ) );
	$bodyHTML->assignElement( "guidomainroot", HTMLLoader::escapeHTML( $configuration['guidomainroot'] ) );
	if ( !isset( $loadedArguments['useCIDservers'] ) ) {
		if ( $configuration['useCIDservers'] === true ) {
			$bodyHTML->assignElement( "useCIDservers1", "checked" );
		} else $bodyHTML->assignElement( "useCIDservers0", "checked" );
	}
	$bodyHTML->assignElement( "cidServers", HTMLLoader::escapeHTML( implode( " ", $configuration['cidServers'] ) ) );
	$bodyHTML->assignElement( "cidAuthCode", HTMLLoader::escapeHTML( $configuration['cidAuthCode'] ) );
	if ( !isset( $loadedArguments['enableProfiling'] ) ) {
		if ( $configuration['enableProfiling'] === true ) {
			$bodyHTML->assignElement( "enableProfiling1", "checked" );
		} else $bodyHTML->assignElement( "enableProfiling0", "checked" );
	}
	$bodyHTML->assignElement( "defaultWiki", HTMLLoader::escapeHTML( $configuration['defaultWiki'] ) );
	$bodyHTML->assignElement( "availabilityThrottle", HTMLLoader::escapeHTML( $configuration['availabilityThrottle'] ) );
	// One checkbox per wiki farm, named after the OAuth key set its wikis use.
	$autoArchivedFarms = $loadedArguments['autoArchivedFarms'] ?? ( $configuration['autoArchivedFarms'] ?? [] );
	if ( !is_array( $autoArchivedFarms ) ) $autoArchivedFarms = [];
	$htmlText = "";
	foreach ( $oauthKeys as $name => $set ) {
		$htmlText .= "<label class=\"checkbox-inline\">
						<input type=\"checkbox\" name=\"autoArchivedFarms[]\" value=\"" . HTMLLoader::escapeHTML( $name ) . "\"" .
		             ( in_array( $name, $autoArchivedFarms, true ) ? " checked" : "" ) . ">" . HTMLLoader::escapeHTML( $name ) . "
					</label>\n";
	}
	$bodyHTML->assignElement( "autoArchivedFarmsoptions", $htmlText );
	if ( !isset( $loadedArguments['autoFPReport'] ) ) {
		if ( $configuration['autoFPReport'] === true ) {
			$bodyHTML->assignElement( "autoFPReport1", "checked" );
		} else $bodyHTML->assignElement( "autoFPReport0", "checked" );
	}
	if ( !isset( $loadedArguments['disableInterface'] ) ) {
		if ( $configuration['disableInterface'] === true ) {
			$bodyHTML->assignElement( "disableInterface1", "checked" );
		} else $bodyHTML->assignElement( "disableInterface0", "checked" );
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{setup1}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadSetup2() {
	global $mainHTML, $userObject, $loadedArguments, $oauthKeys, $enableAPILogging, $accessibleWikis, $wikiDBs;
	if ( !validatePermission( "definewiki", false ) ) {
		loadPermissionError( "definewiki" );

		return;
	}
	$bodyHTML = new HTMLLoader( "setup2", $userObject->getLanguage() );
	if ( isset( $accessibleWikis[$loadedArguments['setupwiki']] ) ) {
		$configuration =
			$accessibleWikis[$loadedArguments['setupwiki']];
	} else $configuration = [];
	$bodyHTML->assignElement( "actiontarget",
		"index.php?page=systemconfig&systempage=setup2&setupwiki={$loadedArguments['setupwiki']}"
	);
	if ( $loadedArguments['setupwiki'] != 1 ) {
		$bodyHTML->assignElement( "wikiName",
			HTMLLoader::escapeHTML( $loadedArguments['setupwiki'] )
		);
	}
	if ( !empty( $configuration ) ) {
		$bodyHTML->assignElement( "wikiNameDisabled", "disabled" );
	}
	$htmlText = "";
	foreach ( $oauthKeys as $name => $set ) {
		$htmlText .= "<label class=\"radio\">
						<input type=\"radio\" name=\"usekeys\" id=\"usekeys$name\" value=\"$name\" {{{{usekeys$name}}}}>$name
					</label>\n";
	}
	$bodyHTML->assignElement( "usekeysoptions", $htmlText );
	$htmlText = "";
	foreach ( $wikiDBs as $name => $set ) {
		$htmlText .= "<label class=\"radio\">
						<input type=\"radio\" name=\"usewikidb\" id=\"usewikidb$name\" value=\"$name\" {{{{usewikidb$name}}}}>$name
					</label>\n";
	}
	$bodyHTML->assignElement( "usewikidboptions", $htmlText );
	if ( $enableAPILogging === false ) {
		$bodyHTML->assignElement( "apiCalldisplay", "none" );
	} else $bodyHTML->assignElement( "apiCalldisplay", "block" );
	if ( isset( $loadedArguments['wikiName'] ) ) {
		$bodyHTML->assignElement( "wikiName",
			HTMLLoader::escapeHTML( $loadedArguments['wikiName']
			)
		);
	}
	if ( isset( $loadedArguments['i18nsource'] ) ) {
		$bodyHTML->assignElement( "i18nsource",
			HTMLLoader::escapeHTML( $loadedArguments['i18nsource']
			)
		);
	}
	if ( isset( $loadedArguments['i18nsourcename'] ) ) {
		$bodyHTML->assignElement( "i18nsourcename",
			HTMLLoader::escapeHTML( $loadedArguments['i18nsourcename']
			)
		);
	}
	if ( isset( $loadedArguments['language'] ) ) {
		$bodyHTML->assignElement( "language",
			HTMLLoader::escapeHTML( $loadedArguments['language']
			)
		);
	}
	if ( isset( $loadedArguments['rooturl'] ) ) {
		$bodyHTML->assignElement( "rooturl",
			HTMLLoader::escapeHTML( $loadedArguments['rooturl'] )
		);
	}
	if ( isset( $loadedArguments['apiurl'] ) ) {
		$bodyHTML->assignElement( "apiurl",
			HTMLLoader::escapeHTML( $loadedArguments['apiurl'] )
		);
	}
	if ( isset( $loadedArguments['oauthurl'] ) ) {
		$bodyHTML->assignElement( "oauthurl",
			HTMLLoader::escapeHTML( $loadedArguments['oauthurl']
			)
		);
	}
	if ( isset( $loadedArguments['runpage'] ) ) {
		if ( $loadedArguments['runpage'] == 1 ) {
			$bodyHTML->assignElement( "runpage1", "checked" );
		} else $bodyHTML->assignElement( "runpage0", "checked" );
	}
	if ( isset( $loadedArguments['nobots'] ) ) {
		if ( $loadedArguments['nobots'] == 1 ) {
			$bodyHTML->assignElement( "nobots1", "checked" );
		} else $bodyHTML->assignElement( "nobots0", "checked" );
	}
	if ( isset( $loadedArguments['apiCall'] ) ) {
		$bodyHTML->assignElement( "apiCall",
			HTMLLoader::escapeHTML( $loadedArguments['apiCall'] )
		);
	}
	if ( isset( $loadedArguments['usekeys'] ) ) {
		$bodyHTML->assignElement( "usekeys{$loadedArguments['usekeys']}", "checked" );
	}
	if ( isset( $loadedArguments['usewikidb'] ) ) {
		$bodyHTML->assignElement( "usewikidb{$loadedArguments['usewikidb']}", "checked" );
	}
	if ( !empty( $configuration ) ) {
		$bodyHTML->assignElement( "i18nsource", HTMLLoader::escapeHTML( $configuration['i18nsource'] ) );
		$bodyHTML->assignElement( "i18nsourcename", HTMLLoader::escapeHTML( $configuration['i18nsourcename'] ) );
		$bodyHTML->assignElement( "language", HTMLLoader::escapeHTML( $configuration['language'] ) );
		$bodyHTML->assignElement( "rooturl", HTMLLoader::escapeHTML( $configuration['rooturl'] ) );
		$bodyHTML->assignElement( "apiurl", HTMLLoader::escapeHTML( $configuration['apiurl'] ) );
		$bodyHTML->assignElement( "oauthurl", HTMLLoader::escapeHTML( $configuration['oauthurl'] ) );
		if ( !isset( $loadedArguments['runpage'] ) ) {
			if ( $configuration['runpage'] === true ) {
				$bodyHTML->assignElement( "runpage1", "checked" );
			} else $bodyHTML->assignElement( "runpage0", "checked" );
		}
		if ( !isset( $loadedArguments['nobots'] ) ) {
			if ( $configuration['nobots'] === true ) {
				$bodyHTML->assignElement( "nobots1", "checked" );
			} else $bodyHTML->assignElement( "nobots0", "checked" );
		}
		if ( !isset( $loadedArguments['botqueue'] ) ) {
			if ( $configuration['botqueue'] === true ) {
				$bodyHTML->assignElement( "botqueue1", "checked" );
			} else $bodyHTML->assignElement( "botqueue0", "checked" );
		}
		$bodyHTML->assignElement( "apiCall", HTMLLoader::escapeHTML( $configuration['apiCall'] ) );
		if ( !isset( $loadedArguments['usekeys'] ) ) {
			$bodyHTML->assignElement( "usekeys{$configuration['usekeys']}", "checked" );
		}
		if ( !isset( $loadedArguments['usewikidb'] ) ) {
			if ( $configuration['usewikidb'] === false ) {
				$bodyHTML->assignElement( "usewikidb0", "checked" );
			} else $bodyHTML->assignElement( "usewikidb{$configuration['usewikidb']}", "checked" );
		}
	}
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{setup2}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadConfigWiki( $fromSystem = false ) {
	global $mainHTML, $userObject, $loadedArguments, $defaultWiki, $oauthKeys, $enableAPILogging, $accessibleWikis;
	if ( !validatePermission( "configurewiki", false ) ) {
		loadPermissionError( "configurewiki" );

		return;
	}
	$bodyHTML = new HTMLLoader( "wikiconfig", $userObject->getLanguage() );
	// On farms that already save new links to the Wayback Machine, submitting live links stays off.
	// Assigned first, since the first assignment of an element is the one that sticks.
	if ( defined( 'FARMAUTOARCHIVES' ) && FARMAUTOARCHIVES ) {
		$bodyHTML->assignElement( "archive_alive0", "checked disabled" );
		$bodyHTML->assignElement( "archive_alive1", "disabled" );
		$bodyHTML->assignElement( "archive_alivelocknote",
			"<input type=\"hidden\" name=\"archive_alive\" value=\"0\">\n<p class=\"help-block\">{{{archivealivelocked}}}</p>"
		);
	}
	$archiveTemplates = CiteMap::getMaps( WIKIPEDIA, false, 'archive' );
	$configuration = DB::getConfiguration( WIKIPEDIA, "wikiconfig" );
	if ( empty( $configuration ) || count( $configuration ) < 10 ) {
		$configuration = DB::getConfiguration( $defaultWiki,
			'wikiconfig'
		);
	}
	if ( !( $configuration['deadlink_tags_data'] instanceof CiteMap ) ) {
		$configuration['deadlink_tags_data'] =
			CiteMap::getMaps( WIKIPEDIA, false, 'dead' );
	}
	$archiveHTML = "";
	foreach ( $archiveTemplates as $name => $templateData ) {
		$internalName = str_replace( ' ', '_', $name );
		$archiveHTML .= "<li>
					<label class=\"control-label\" for=\"$name\"><b>$name: </b></label><br>";
		foreach ( $templateData['archivetemplatedefinitions']->renderMap() as $service => $templateString ) {
			$archiveHTML .= "<b>$service:</b> $templateString<br>";
		}
		$archiveHTML = substr( $archiveHTML, 0, strlen( $archiveHTML ) - 4 );
		$archiveHTML .= "
					<input class=\"form-control\" id=\"$name\" name=\"$name\" placeholder=\"{{{archive_tagsplaceholder}}}\"
					       value=\"";
		if ( isset( $loadedArguments[$name] ) ) {
			$archiveHTML .= HTMLLoader::escapeHTML( $loadedArguments[$name] );
		} elseif ( isset( $configuration["darchive_$internalName"] ) ) {
			$archiveHTML .= HTMLLoader::escapeHTML( implode( ", ",
					$configuration["darchive_$internalName"]
				)
			);
		}
		$archiveHTML .= "\"><label class=\"checkbox-inline\">
								<input aria-label=\"{{{deprecated}}}\" type=\"checkbox\" id=\"deprecated$name\" name=\"deprecated$name\" ";
		if ( isset( $loadedArguments["deprecated$name"] ) &&
			$loadedArguments["deprecated$name"] == "on" ) {
			$archiveHTML .= "checked";
		} elseif ( isset( $configuration['deprecated_archives'] ) &&
			in_array( $internalName, $configuration['deprecated_archives'] ) ) {
			$archiveHTML .= "checked";
		}
		$archiveHTML .= "><span
									aria-hidden=\"true\">{{{deprecated}}}</span>
							</label>
				</li>";
	}
	if ( $fromSystem === true ) {
		$bodyHTML->assignElement( "actiontarget", "index.php?page=systemconfig" );
	} else $bodyHTML->assignElement( "actiontarget", "index.php?page=wikiconfig" );
	if ( isset( $loadedArguments['link_scan'] ) ) {
		if ( $loadedArguments['link_scan'] == 1 ) {
			$bodyHTML->assignElement( "link_scan1", "checked" );
		} else $bodyHTML->assignElement( "link_scan0", "checked" );
	}
	if ( isset( $loadedArguments['dead_only'] ) ) {
		if ( $loadedArguments['dead_only'] == 2 ) {
			$bodyHTML->assignElement( "dead_only2", "checked" );
		} elseif ( $loadedArguments['dead_only'] == 1 ) $bodyHTML->assignElement( "dead_only1", "checked" );
		else $bodyHTML->assignElement( "dead_only0", "checked" );
	}
	if ( isset( $loadedArguments['tag_override'] ) ) {
		if ( $loadedArguments['tag_override'] == 1 ) {
			$bodyHTML->assignElement( "tag_override1", "checked" );
		} else $bodyHTML->assignElement( "tag_override0", "checked" );
	}
	if ( isset( $loadedArguments['tag_cites'] ) ) {
		if ( $loadedArguments['tag_cites'] == 1 ) {
			$bodyHTML->assignElement( "tag_cites1", "checked" );
		} else $bodyHTML->assignElement( "tag_cites0", "checked" );
	}
	if ( isset( $loadedArguments['page_scan'] ) ) {
		if ( $loadedArguments['page_scan'] == 1 ) {
			$bodyHTML->assignElement( "page_scan1", "checked" );
		} else $bodyHTML->assignElement( "page_scan0", "checked" );
	}
	if ( isset( $loadedArguments['archive_by_accessdate'] ) ) {
		if ( $loadedArguments['archive_by_accessdate'] == 1 ) {
			$bodyHTML->assignElement( "archive_by_accessdate1",
				"checked"
			);
		} else $bodyHTML->assignElement( "archive_by_accessdate0", "checked" );
	}
	if ( isset( $loadedArguments['tag_only'] ) ) {
		if ( $loadedArguments['tag_only'] == 1 ) {
			$bodyHTML->assignElement( "tag_only1", "checked" );
		} else $bodyHTML->assignElement( "tag_only0", "checked" );
	}
	if ( isset( $loadedArguments['touch_archive'] ) ) {
		if ( $loadedArguments['touch_archive'] == 1 ) {
			$bodyHTML->assignElement( "touch_archive1", "checked" );
		} else $bodyHTML->assignElement( "touch_archive0", "checked" );
	}
	if ( isset( $loadedArguments['notify_on_talk'] ) ) {
		if ( $loadedArguments['notify_on_talk'] == 1 ) {
			$bodyHTML->assignElement( "notify_on_talk1", "checked" );
		} else $bodyHTML->assignElement( "notify_on_talk0", "checked" );
	}
	if ( isset( $loadedArguments['notify_on_talk_only'] ) ) {
		if ( $loadedArguments['notify_on_talk_only'] == 2 ) {
			$bodyHTML->assignElement( "notify_on_talk_only2", "checked"
			);
		} elseif ( $loadedArguments['notify_on_talk_only'] == 1 ) {
			$bodyHTML->assignElement( "notify_on_talk_only1",
				"checked"
			);
		} else $bodyHTML->assignElement( "notify_on_talk_only0", "checked" );
	}
	if ( isset( $loadedArguments['notify_error_on_talk'] ) ) {
		if ( $loadedArguments['notify_error_on_talk'] == 1 ) {
			$bodyHTML->assignElement( "notify_error_on_talk1", "checked"
			);
		} else $bodyHTML->assignElement( "notify_error_on_talk0", "checked" );
	}
	if ( isset( $loadedArguments['talk_message_verbose'] ) ) {
		if ( $loadedArguments['talk_message_verbose'] == 1 ) {
			$bodyHTML->assignElement( "talk_message_verbose1", "checked"
			);
		} else $bodyHTML->assignElement( "talk_message_verbose0", "checked" );
	}
	if ( isset( $loadedArguments['rate_limit'] ) ) {
		$bodyHTML->assignElement( "rate_limit",
			HTMLLoader::escapeHTML(
				$loadedArguments['rate_limit']
			)
		);
	}
	if ( isset( $loadedArguments['talk_message_header'] ) ) {
		$bodyHTML->assignElement( "talk_message_header",
			HTMLLoader::escapeHTML( $loadedArguments['talk_message_header']
			)
		);
	}
	if ( isset( $loadedArguments['talk_message'] ) ) {
		$bodyHTML->assignElement( "talk_message",
			HTMLLoader::escapeHTML( $loadedArguments['talk_message']
			)
		);
	}
	if ( isset( $loadedArguments['talk_message_header_talk_only'] ) ) {
		$bodyHTML->assignElement( "talk_message_header_talk_only",
			HTMLLoader::escapeHTML( $loadedArguments['talk_message_header_talk_only']
			)
		);
	}
	if ( isset( $loadedArguments['talk_message_talk_only'] ) ) {
		$bodyHTML->assignElement( "talk_message_talk_only",
			HTMLLoader::escapeHTML( $loadedArguments['talk_message_talk_only']
			)
		);
	}
	if ( isset( $loadedArguments['talk_error_message_header'] ) ) {
		$bodyHTML->assignElement( "talk_error_message_header",
			HTMLLoader::escapeHTML( $loadedArguments['talk_error_message_header']
			)
		);
	}
	if ( isset( $loadedArguments['talk_error_message'] ) ) {
		$bodyHTML->assignElement( "talk_error_message",
			HTMLLoader::escapeHTML( $loadedArguments['talk_error_message']
			)
		);
	}
	if ( isset( $loadedArguments['ignore_tags'] ) ) {
		$bodyHTML->assignElement( "ignore_tags",
			HTMLLoader::escapeHTML( $loadedArguments['ignore_tags']
			)
		);
	}
	if ( isset( $loadedArguments['talk_only_tags'] ) ) {
		$bodyHTML->assignElement( "talk_only_tags",
			HTMLLoader::escapeHTML( $loadedArguments['talk_only_tags']
			)
		);
	}
	if ( isset( $loadedArguments['no_talk_tags'] ) ) {
		$bodyHTML->assignElement( "no_talk_tags",
			HTMLLoader::escapeHTML( $loadedArguments['no_talk_tags']
			)
		);
	}
	if ( isset( $loadedArguments['paywall_tags'] ) ) {
		$bodyHTML->assignElement( "paywall_tags",
			HTMLLoader::escapeHTML( $loadedArguments['paywall_tags']
			)
		);
	}
	if ( isset( $loadedArguments['deadlink_tags'] ) ) {
		$bodyHTML->assignElement( "deadlink_tags",
			HTMLLoader::escapeHTML( $loadedArguments['deadlink_tags']
			)
		);
	}
	if ( isset( $loadedArguments['inlang_tags'] ) ) {
		$bodyHTML->assignElement( "inlang_tags",
			HTMLLoader::escapeHTML( $loadedArguments['inlang_tags']
			)
		);
	}
	if ( isset( $loadedArguments['ref_tags'] ) ) {
		$bodyHTML->assignElement( "ref_tags",
			HTMLLoader::escapeHTML( $loadedArguments['ref_tags']
			)
		);
	}
	if ( isset( $loadedArguments['verify_dead'] ) ) {
		if ( $loadedArguments['verify_dead'] == 1 ) {
			$bodyHTML->assignElement( "verify_dead1", "checked" );
		} else $bodyHTML->assignElement( "verify_dead0", "checked" );
	}
	if ( isset( $loadedArguments['archive_alive'] ) ) {
		if ( $loadedArguments['archive_alive'] == 1 ) {
			$bodyHTML->assignElement( "archive_alive1", "checked" );
		} else $bodyHTML->assignElement( "archive_alive0", "checked" );
	}
	if ( isset( $loadedArguments['convert_archives'] ) ) {
		if ( $loadedArguments['convert_archives'] == 1 ) {
			$bodyHTML->assignElement( "convert_archives1", "checked" );
		} else $bodyHTML->assignElement( "convert_archives0", "checked" );
	}
	if ( isset( $loadedArguments['convert_archives_encoding'] ) ) {
		if ( $loadedArguments['convert_archives_encoding'] == 1 ) {
			$bodyHTML->assignElement( "convert_archives_encoding1",
				"checked"
			);
		} else $bodyHTML->assignElement( "convert_archives_encoding0", "checked" );
	}
	if ( isset( $loadedArguments['leave_archive_urls'] ) ) {
		if ( $loadedArguments['leave_archive_urls'] == 1 ) {
			$bodyHTML->assignElement( "leave_archive_urls1", "checked" );
		} else $bodyHTML->assignElement( "leave_archive_urls0", "checked" );
	}
	if ( isset( $loadedArguments['convert_to_cites'] ) ) {
		if ( $loadedArguments['convert_to_cites'] == 1 ) {
			$bodyHTML->assignElement( "convert_to_cites1", "checked" );
		} else $bodyHTML->assignElement( "convert_to_cites0", "checked" );
	}
	if ( isset( $loadedArguments['mladdarchivetalkonly'] ) ) {
		$bodyHTML->assignElement( "mladdarchivetalkonly",
			HTMLLoader::escapeHTML( $loadedArguments['mladdarchivetalkonly']
			)
		);
	}
	if ( isset( $loadedArguments['mltaggedtalkonly'] ) ) {
		$bodyHTML->assignElement( "mltaggedtalkonly",
			HTMLLoader::escapeHTML( $loadedArguments['mltaggedtalkonly']
			)
		);
	}
	if ( isset( $loadedArguments['mltagremovedtalkonly'] ) ) {
		$bodyHTML->assignElement( "mltagremovedtalkonly",
			HTMLLoader::escapeHTML( $loadedArguments['mltagremovedtalkonly']
			)
		);
	}
	if ( isset( $loadedArguments['mladdarchive'] ) ) {
		$bodyHTML->assignElement( "mladdarchive",
			HTMLLoader::escapeHTML( $loadedArguments['mladdarchive']
			)
		);
	}
	if ( isset( $loadedArguments['mlmodifyarchive'] ) ) {
		$bodyHTML->assignElement( "mlmodifyarchive",
			HTMLLoader::escapeHTML( $loadedArguments['mlmodifyarchive']
			)
		);
	}
	if ( isset( $loadedArguments['mlfix'] ) ) {
		$bodyHTML->assignElement( "mlfix",
			HTMLLoader::escapeHTML( $loadedArguments['mlfix'] )
		);
	}
	if ( isset( $loadedArguments['mltagged'] ) ) {
		$bodyHTML->assignElement( "mltagged",
			HTMLLoader::escapeHTML( $loadedArguments['mltagged']
			)
		);
	}
	if ( isset( $loadedArguments['mltagremoved'] ) ) {
		$bodyHTML->assignElement( "mltagremoved",
			HTMLLoader::escapeHTML( $loadedArguments['mltagremoved']
			)
		);
	}
	if ( isset( $loadedArguments['mldefault'] ) ) {
		$bodyHTML->assignElement( "mldefault",
			HTMLLoader::escapeHTML( $loadedArguments['mldefault']
			)
		);
	}
	if ( isset( $loadedArguments['plerror'] ) ) {
		$bodyHTML->assignElement( "plerror",
			HTMLLoader::escapeHTML( $loadedArguments['plerror'] )
		);
	}
	if ( isset( $loadedArguments['maineditsummary'] ) ) {
		$bodyHTML->assignElement( "maineditsummary",
			HTMLLoader::escapeHTML( $loadedArguments['maineditsummary']
			)
		);
	}
	if ( isset( $loadedArguments['errortalkeditsummary'] ) ) {
		$bodyHTML->assignElement( "errortalkeditsummary",
			HTMLLoader::escapeHTML( $loadedArguments['errortalkeditsummary']
			)
		);
	}
	if ( isset( $loadedArguments['talkeditsummary'] ) ) {
		$bodyHTML->assignElement( "talkeditsummary",
			HTMLLoader::escapeHTML( $loadedArguments['talkeditsummary']
			)
		);
	}
	if ( isset( $loadedArguments['templatebehavior'] ) ) {
		$bodyHTML->assignElement( "template{$loadedArguments['templatebehavior']}",
			"checked"
		);
	}
	if ( isset( $loadedArguments['dateformat'] ) ) {
		$bodyHTML->assignElement( "dateformat",
			HTMLLoader::escapeHTML( $loadedArguments['dateformat']
			)
		);
	}
	if ( !empty( $configuration ) ) {
		if ( isset( $configuration['link_scan'] ) ) {
			$bodyHTML->assignElement( 'link_scan' . $configuration['link_scan'], "checked" );
		}
		if ( isset( $configuration['dead_only'] ) ) {
			$bodyHTML->assignElement( 'dead_only' . $configuration['dead_only'], "checked" );
		}
		if ( isset( $configuration['tag_override'] ) ) {
			$bodyHTML->assignElement( 'tag_override' . $configuration['tag_override'], "checked" );
		}
		if ( isset( $configuration['tag_cites'] ) ) {
			$bodyHTML->assignElement( 'tag_cites' . $configuration['tag_cites'], "checked" );
		}
		if ( isset( $configuration['page_scan'] ) ) {
			$bodyHTML->assignElement( 'page_scan' . $configuration['page_scan'], "checked" );
		}
		if ( isset( $configuration['archive_by_accessdate'] ) ) {
			$bodyHTML->assignElement( 'archive_by_accessdate' . $configuration['archive_by_accessdate'], "checked" );
		}
		if ( isset( $configuration['tag_only'] ) ) {
			$bodyHTML->assignElement( 'tag_only' . $configuration['tag_only'], "checked" );
		}
		if ( isset( $configuration['touch_archive'] ) ) {
			$bodyHTML->assignElement( 'touch_archive' . $configuration['touch_archive'], "checked" );
		}
		if ( isset( $configuration['notify_on_talk'] ) ) {
			$bodyHTML->assignElement( 'notify_on_talk' . $configuration['notify_on_talk'], "checked" );
		}
		if ( isset( $configuration['notify_on_talk_only'] ) ) {
			$bodyHTML->assignElement( 'notify_on_talk_only' . $configuration['notify_on_talk_only'], "checked" );
		}
		if ( isset( $configuration['notify_error_on_talk'] ) ) {
			$bodyHTML->assignElement( 'notify_error_on_talk' . $configuration['notify_error_on_talk'], "checked" );
		}
		if ( isset( $configuration['talk_message_verbose'] ) ) {
			$bodyHTML->assignElement( 'talk_message_verbose' . $configuration['talk_message_verbose'], "checked" );
		}
		if ( isset( $configuration['rate_limit'] ) ) {
			$bodyHTML->assignElement( 'rate_limit',
				HTMLLoader::escapeHTML(
					$configuration['rate_limit']
				)
			);
		}
		if ( isset( $configuration['talk_message_header'] ) ) {
			$bodyHTML->assignElement( 'talk_message_header',
				HTMLLoader::escapeHTML( $configuration['talk_message_header']
				)
			);
		}
		if ( isset( $configuration['talk_message'] ) ) {
			$bodyHTML->assignElement( 'talk_message',
				HTMLLoader::escapeHTML( $configuration['talk_message']
				)
			);
		}
		if ( isset( $configuration['talk_message_header_talk_only'] ) ) {
			$bodyHTML->assignElement( 'talk_message_header_talk_only',
				HTMLLoader::escapeHTML( $configuration['talk_message_header_talk_only']
				)
			);
		}
		if ( isset( $configuration['talk_message_talk_only'] ) ) {
			$bodyHTML->assignElement( 'talk_message_talk_only',
				HTMLLoader::escapeHTML( $configuration['talk_message_talk_only']
				)
			);
		}
		if ( isset( $configuration['talk_error_message_header'] ) ) {
			$bodyHTML->assignElement( 'talk_error_message_header',
				HTMLLoader::escapeHTML( $configuration['talk_error_message_header']
				)
			);
		}
		if ( isset( $configuration['talk_error_message'] ) ) {
			$bodyHTML->assignElement( 'talk_error_message',
				HTMLLoader::escapeHTML( $configuration['talk_error_message']
				)
			);
		}
		if ( isset( $configuration['ignore_tags'] ) ) {
			$bodyHTML->assignElement( 'ignore_tags',
				HTMLLoader::escapeHTML( implode( ", ",
						$configuration['ignore_tags']
					)
				)
			);
		}
		if ( isset( $configuration['talk_only_tags'] ) ) {
			$bodyHTML->assignElement( 'talk_only_tags',
				HTMLLoader::escapeHTML( implode( ", ",
						$configuration['talk_only_tags']
					)
				)
			);
		}
		if ( isset( $configuration['no_talk_tags'] ) ) {
			$bodyHTML->assignElement( 'no_talk_tags',
				HTMLLoader::escapeHTML( implode( ", ",
						$configuration['no_talk_tags']
					)
				)
			);
		}
		if ( isset( $configuration['paywall_tags'] ) ) {
			$bodyHTML->assignElement( 'paywall_tags',
				HTMLLoader::escapeHTML( implode( ", ",
						$configuration['paywall_tags']
					)
				)
			);
		}
		if ( isset( $configuration['deadlink_tags'] ) ) {
			$bodyHTML->assignElement( 'deadlink_tags',
				HTMLLoader::escapeHTML( implode( ", ",
						$configuration['deadlink_tags']
					)
				)
			);
		}
		if ( isset( $configuration['inlang_tags'] ) ) {
			$bodyHTML->assignElement( 'inlang_tags',
				HTMLLoader::escapeHTML( implode( ", ",
						$configuration['inlang_tags']
					)
				)
			);
		}
		if ( isset( $configuration['ref_tags'] ) ) {
			$bodyHTML->assignElement( 'ref_tags',
				HTMLLoader::escapeHTML( implode( ", ",
						$configuration['ref_tags']
					)
				)
			);
		}
		if ( isset( $configuration['templatebehavior'] ) ) {
			$bodyHTML->assignElement( "template{$configuration['templatebehavior']}",
				"checked"
			);
		}
		if ( isset( $configuration['dateformat'] ) ) {
			$bodyHTML->assignElement( "dateformat",
				HTMLLoader::escapeHTML( $configuration['dateformat']['raw_syntax']
				)
			);
		}
		if ( isset( $configuration['deadlink_tags_data'] ) ) {
			$bodyHTML->assignElement( "deadlink_tags_data",
				HTMLLoader::escapeHTML( str_replace( 'NONAME',
						trim( $configuration['deadlink_tags'][0] ?? "", "{}" ),
						$configuration['deadlink_tags_data']->renderMap()['@default'] ?? ""
					)
				)
			);
			if ( empty( $configuration['deadlink_tags_data']->getString()
			) ) {
				$bodyHTML->assignElement( "deadlink_tags_data_clear", "{{{deadlink_tags_dataclear}}}" );
			} else {
				$bodyHTML->assignElement( "deadlink_tags_data_clear",
					HTMLLoader::escapeHTML( $configuration['deadlink_tags_data']->getString() )
				);
			}
		}
		if ( isset( $configuration['notify_domains'] ) ) {
			$bodyHTML->assignElement( 'notify_domains',
				HTMLLoader::escapeHTML( implode( ", ",
						$configuration['notify_domains']
					)
				)
			);
		}
		if ( isset( $configuration['verify_dead'] ) ) {
			$bodyHTML->assignElement( 'verify_dead' . $configuration['verify_dead'], "checked" );
		}
		if ( isset( $configuration['archive_alive'] ) ) {
			$bodyHTML->assignElement( 'archive_alive' . $configuration['archive_alive'], "checked" );
		}
		if ( isset( $configuration['convert_archives'] ) ) {
			$bodyHTML->assignElement( 'convert_archives' . $configuration['convert_archives'], "checked" );
		}
		if ( isset( $configuration['convert_archives_encoding'] ) ) {
			$bodyHTML->assignElement( 'convert_archives_encoding' . $configuration['convert_archives_encoding'],
				"checked"
			);
		}
		// Wikis that saved their configuration before this setting existed get the default, No.
		if ( isset( $configuration['leave_archive_urls'] ) ) {
			$bodyHTML->assignElement( 'leave_archive_urls' . $configuration['leave_archive_urls'], "checked" );
		} elseif ( !isset( $loadedArguments['leave_archive_urls'] ) ) {
			$bodyHTML->assignElement( 'leave_archive_urls0', "checked" );
		}
		if ( isset( $configuration['convert_to_cites'] ) ) {
			$bodyHTML->assignElement( 'convert_to_cites' . $configuration['convert_to_cites'], "checked" );
		}
		if ( isset( $configuration['mladdarchivetalkonly'] ) ) {
			$bodyHTML->assignElement( 'mladdarchivetalkonly',
				HTMLLoader::escapeHTML( $configuration['mladdarchivetalkonly']
				)
			);
		}
		if ( isset( $configuration['mltaggedtalkonly'] ) ) {
			$bodyHTML->assignElement( 'mltaggedtalkonly',
				HTMLLoader::escapeHTML( $configuration['mltaggedtalkonly']
				)
			);
		}
		if ( isset( $configuration['mltagremovedtalkonly'] ) ) {
			$bodyHTML->assignElement( 'mltagremovedtalkonly',
				HTMLLoader::escapeHTML( $configuration['mltagremovedtalkonly']
				)
			);
		}
		if ( isset( $configuration['mladdarchive'] ) ) {
			$bodyHTML->assignElement( 'mladdarchive',
				HTMLLoader::escapeHTML( $configuration['mladdarchive']
				)
			);
		}
		if ( isset( $configuration['mlmodifyarchive'] ) ) {
			$bodyHTML->assignElement( 'mlmodifyarchive',
				HTMLLoader::escapeHTML( $configuration['mlmodifyarchive']
				)
			);
		}
		if ( isset( $configuration['mlfix'] ) ) {
			$bodyHTML->assignElement( 'mlfix',
				HTMLLoader::escapeHTML( $configuration['mlfix'] )
			);
		}
		if ( isset( $configuration['mltagged'] ) ) {
			$bodyHTML->assignElement( 'mltagged',
				HTMLLoader::escapeHTML( $configuration['mltagged']
				)
			);
		}
		if ( isset( $configuration['mltagremoved'] ) ) {
			$bodyHTML->assignElement( 'mltagremoved',
				HTMLLoader::escapeHTML( $configuration['mltagremoved']
				)
			);
		}
		if ( isset( $configuration['mldefault'] ) ) {
			$bodyHTML->assignElement( 'mldefault',
				HTMLLoader::escapeHTML( $configuration['mldefault']
				)
			);
		}
		if ( isset( $configuration['plerror'] ) ) {
			$bodyHTML->assignElement( 'plerror',
				HTMLLoader::escapeHTML( $configuration['plerror'] )
			);
		}
		if ( isset( $configuration['maineditsummary'] ) ) {
			$bodyHTML->assignElement( 'maineditsummary',
				HTMLLoader::escapeHTML( $configuration['maineditsummary']
				)
			);
		}
		if ( isset( $configuration['errortalkeditsummary'] ) ) {
			$bodyHTML->assignElement( 'errortalkeditsummary',
				HTMLLoader::escapeHTML( $configuration['errortalkeditsummary']
				)
			);
		}
		if ( isset( $configuration['talkeditsummary'] ) ) {
			$bodyHTML->assignElement( 'talkeditsummary',
				HTMLLoader::escapeHTML( $configuration['talkeditsummary']
				)
			);
		}
	}
	$bodyHTML->assignElement( "archiveoptions", $archiveHTML );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{configurewikihead}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

/**
 * Return a wiki's bot behavior settings, citation defaults and citation template rules, read-only, for the API.
 * These are what the wiki configuration page shows.  Tools that edit pages before the bot visits
 * them need to know how the bot will treat those pages, for example whether a dead link tag is
 * trusted (tag_override) or which citation parameter values count as dead.
 * Only the wiki's own settings are returned, never the default wiki's: the configuration page offers
 * those as a starting point, but the bot does not use them.  The bot does not run on a wiki until every
 * required setting is stored, so configured is false and missingsettings names the gaps until then.
 * Nothing is written: the maps are read straight from the database, without CiteMap::getMaps(),
 * which fills in missing rules and saves them.
 */
function loadWikiConfigData( &$jsonOut ) {
	global $accessibleWikis;
	if ( !validatePermission( "viewwikiconfig", false, $jsonOut ) ) return false;
	if ( !defined( 'WIKIPEDIA' ) || !isset( $accessibleWikis[WIKIPEDIA] ) ) {
		$jsonOut['requesterror'] = "404";
		$jsonOut['errormessage'] = "Unknown wiki.  Use the wiki parameter to name one the bot runs on.";

		return false;
	}
	$jsonOut['wiki'] = WIKIPEDIA;

	$configuration = DB::getConfiguration( WIKIPEDIA, "wikiconfig" );
	$jsonOut['missingsettings'] = API::getMissingConfiguration( $configuration );
	$jsonOut['configured'] = empty( $jsonOut['missingsettings'] );
	$jsonOut['wikiconfig'] = [];
	foreach ( $configuration as $key => $value ) {
		$jsonOut['wikiconfig'][$key] = exportConfigValue( $value );
	}
	// As in API::fetchConfiguration(): on farms that already save new links to the Wayback Machine,
	// the bot never submits live links, whatever the wiki has stored.
	if ( defined( 'FARMAUTOARCHIVES' ) && FARMAUTOARCHIVES ) $jsonOut['wikiconfig']['archive_alive'] = 0;

	// CiteMap keeps the wiki's citation defaults beside the per-template rules, under reserved names:
	// the default map for every cite template, the template used when converting links to citations,
	// and the default archive title, as the citation rules page shows them.  __UPDATED__ only times
	// CiteMap's own refreshes.
	$jsonOut['citationdefaults'] = [ 'template' => null, 'title' => null, 'map' => null ];
	$jsonOut['citationrules'] = [];
	$rules = DB::getConfiguration( WIKIPEDIA, "citation-rules" );
	$reserved = [ '__TEMPLATE__' => 'template', '__TITLE__' => 'title', '__GLOBAL__' => 'map' ];
	if ( !empty( $rules ) ) foreach ( $rules as $name => $value ) {
		if ( $name == '__UPDATED__' ) continue;
		if ( isset( $reserved[$name] ) ) {
			$jsonOut['citationdefaults'][$reserved[$name]] = exportConfigValue( $value );
		} else {
			$jsonOut['citationrules'][$name] = exportConfigValue( $value );
		}
	}

	return true;
}

// A CiteMap becomes its map string, as the configuration pages show it, and its parsed map.
function exportConfigValue( $value ) {
	if ( $value instanceof CiteMap ) {
		return [ 'mapstring' => $value->getString(), 'map' => $value->getMap() ];
	}
	if ( is_object( $value ) ) return null;

	return $value;
}

function loadRunPages( &$jsonOut = false ) {
	global $mainHTML, $userObject, $userCache, $accessibleWikis, $dbObject, $oauthObject;
	if ( $jsonOut === false ) {
		$bodyHTML = new HTMLLoader( "runpages", $userObject->getLanguage() );
		$bodyHTML->loadWikisi18n();
	}
	$query = "SELECT * FROM " . DB::quoteIdentifier( SECONDARYDB ) . ".externallinks_userlog WHERE log_type='runpage' ORDER BY log_timestamp DESC;";
	$tableHTML = "";
	if ( count( $accessibleWikis ) > 1 ) {
		$tableHTML .= "<script src=\"static/sort-table.min.js\"></script>\n";
		$tableHTML .= "<table id=\"runstatus\" class=\"table table-striped table-hover js-sort-table\">\n";
		$tableHTML .= "<thead style=\"font-weight:bold;\"><tr><td>{{{wikiName}}}</td><td>{{{bqstatus}}}</td><td>{{{emailreason}}}</td><td>{{{timestamp}}}</td><td>{{{gotorunpage}}}</td></tr></thead>\n";
		$res = $dbObject->queryDB( $query );
		while ( $logData[] = $res->fetch_assoc() );
		unset( $logData[count( $logData ) - 1] );
		loadLogUsers( $logData );
		foreach ( $accessibleWikis as $wiki => $data ) {
			if ( isset( $data['disabled'] ) ) continue;
			if ( $data['runpage'] === true ) {
				unset( $lastEntry );
				foreach ( $logData as $logEntry ) {
					if ( is_null( $logEntry ) ) continue;
					if ( $logEntry['wiki'] == $wiki ) {
						$lastEntry = $logEntry;
						break;
					}
				}
				$runpage = DB::getConfiguration( $wiki, "wikiconfig", "runpage" );
				if ( $jsonOut !== false ) {
					$jsonOut['runpages'][$data['i18nsourcename']][$wiki]['state'] = $runpage;
				}
				if ( $runpage == "enable" || $runpage === false ) {
					if ( isset( $lastEntry ) ) {
						if ( $lastEntry['log_action'] == 'enable' ) {
							$enablingUser = $userCache[$lastEntry['log_user']]['user_name'];
							$reason = $lastEntry['log_reason'];
							$dateFormats = DB::getConfiguration( WIKIPEDIA, "wikiconfig", "dateformat" );
							$timestamp =
								DataGenerator::strftime( '%Y-%m-%d, %H:%M',
									strtotime( $lastEntry['log_timestamp'] )
								);
						} else unset( $lastEntry );
					}
					$tableHTML .= "<tr class='success'>";
					$tableHTML .= "<td><b>{{{" . $data['i18nsourcename'] . $wiki . "name}}}</b></td>";
					if ( isset( $lastEntry ) ) {
						$tableHTML .= "<td>{{{enabledby}}}: " . HTMLLoader::escapeHTML( $enablingUser ) . "</td>";
						$tableHTML .= "<td>" . HTMLLoader::escapeHTML( $reason ) . "</td>";
						$tableHTML .= "<td>$timestamp</td>";
						if ( $jsonOut !== false ) {
							$jsonOut['runpages'][$data['i18nsourcename']][$wiki]['lastEntry']['user'] = $enablingUser;
							$jsonOut['runpages'][$data['i18nsourcename']][$wiki]['lastEntry']['reason'] = $reason;
							$jsonOut['runpages'][$data['i18nsourcename']][$wiki]['lastEntry']['timestamp'] =
								$lastEntry['log_timestamp'];
						}
					} else {
						if ( $jsonOut !== false ) $jsonOut['runpages'][$data['i18nsourcename']][$wiki]['lastEntry'] =
							null;
						$tableHTML .= "<td>{{{enabled}}}</td><td></td><td></td>";
					}
					$tableHTML .= "<td><a class=\"btn btn-danger\" href=\"index.php?page=runpages&wiki=" . $wiki .
						"\">{{{gotorunpage}}}</a></td>";
					$tableHTML .= "</tr>\n";
				} else {
					if ( isset( $lastEntry ) ) {
						if ( $lastEntry['log_action'] == 'disable' ) {
							$disablingUser = $userCache[$lastEntry['log_user']]['user_name'];
							$reason = $lastEntry['log_reason'];
							$dateFormats = DB::getConfiguration( WIKIPEDIA, "wikiconfig", "dateformat" );
							$timestamp =
								DataGenerator::strftime( '%Y-%m-%d, %H:%M',
									strtotime( $lastEntry['log_timestamp'] )
								);
						} else unset( $lastEntry );
					}
					$tableHTML .= "<tr class='danger'>";
					$tableHTML .= "<td><b>{{{" . $data['i18nsourcename'] . $wiki . "name}}}</b></td>";
					if ( isset( $lastEntry ) ) {
						$tableHTML .= "<td>{{{disabledby}}}: " . HTMLLoader::escapeHTML( $disablingUser ) . "</td>";
						$tableHTML .= "<td>" . HTMLLoader::escapeHTML( $reason ) . "</td>";
						$tableHTML .= "<td>$timestamp</td>";
						if ( $jsonOut !== false ) {
							$jsonOut['runpages'][$data['i18nsourcename']][$wiki]['lastEntry']['user'] = $disablingUser;
							$jsonOut['runpages'][$data['i18nsourcename']][$wiki]['lastEntry']['reason'] = $reason;
							$jsonOut['runpages'][$data['i18nsourcename']][$wiki]['lastEntry']['timestamp'] =
								$lastEntry['log_timestamp'];
						}
					} else {
						if ( $jsonOut !== false ) $jsonOut['runpages'][$data['i18nsourcename']][$wiki]['lastEntry'] =
							null;
						$tableHTML .= "<td>{{{disabled}}}</td><td></td><td></td>";
					}
					$tableHTML .= "<td><a class=\"btn btn-success\" href=\"index.php?page=runpages&wiki=" . $wiki .
						"\">{{{gotorunpage}}}</a></td>";
					$tableHTML .= "</tr>\n";
				}
			} else {
				$tableHTML .= "<tr class='warning'>";
				$tableHTML .= "<td><b>{{{" . $data['i18nsourcename'] . $wiki . "name}}}</b></td>";
				$tableHTML .= "<td>{{{enabled}}}</td><td></td><td></td>";
				$tableHTML .= "<td><button class=\"btn btn-danger\" disabled>{{{gotorunpage}}}</button></td>";
				$tableHTML .= "</tr>\n";
			}
		}
		$tableHTML .= "</table>\n";
	} else {
		$tableHTML = "<span style='align:center'>&mdash;</span>\n";
	}
	if ( $jsonOut === false ) {
		$bodyHTML->assignElement( "wikitable", $tableHTML );
		$bodyHTML->assignElement( "currentwiki",
			"{{{" . $accessibleWikis[WIKIPEDIA]['i18nsourcename'] . WIKIPEDIA . "name}}}"
		);
		if ( $accessibleWikis[WIKIPEDIA]['runpage'] === true ) {
			$runpage = DB::getConfiguration( WIKIPEDIA, "wikiconfig", "runpage" );
			if ( $runpage == "enable" || $runpage === false ) {
				$buttonHTML = "<button class=\"btn btn-danger\" type='submit'>{{{disable}}}</button>";
				$bodyHTML->assignElement( "status", "{{{enabled}}}" );
			} else {
				$buttonHTML = "<button class=\"btn btn-success\" type='submit'>{{{enable}}}</button>";
				$bodyHTML->assignElement( "status", "{{{disabled}}}" );
			}
		} else {
			$buttonHTML = "<button class=\"btn btn-danger\" disabled>{{{runpagedisabled}}}</button>";
			$bodyHTML->assignElement( "status", "{{{enabled}}}" );
		}
		if ( $oauthObject->isLoggedOn() ) {
			$formHTML = "<form method=\"post\" action=\"index.php?page=runpages&action=togglerunpage\">\n";
			$formHTML .= "<span class=\"form-inline\"><input type=\"text\" id=\"reason\" name=\"reason\" class=\"form-control\" placeholder=\"{{{reasonplaceholder}}}\">$buttonHTML</span>\n";
			$formHTML .= "<input type=\"hidden\" value=\"{{csrftoken}}\" name=\"token\">\n";
			$formHTML .= "<input type=\"hidden\" value=\"{{checksum}}\" name=\"checksum\">\n";
			$formHTML .= "</form>\n";
		} else {
			$formHTML = "";
		}
		$bodyHTML->assignElement( "toggleform", $formHTML );
		$bodyHTML->finalize();
		$mainHTML->assignElement( "tooltitle", "{{{runpages}}}" );
		$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
	}
}

function loadCiteRulesPage() {
	global $mainHTML, $userObject, $loadedArguments, $accessibleWikis;
	if ( !validatePermission( "configurecitationrules", false ) ) {
		loadPermissionError( "configurecitationrules" );

		return;
	}
	$bodyHTML = new HTMLLoader( "citerules", $userObject->getLanguage() );
	$templateDefinitions = CiteMap::getMaps( WIKIPEDIA );
	$templates = CiteMap::getKnownTemplates();
	$table = "";
	$textFields = "";
	foreach ( $templates as $template ) {
		$template = trim( $template, "{}" );
		$htmlTemplate = str_replace( " ", "_", $template );
		if ( !isset( $templateDefinitions[$template] ) ) continue;
		if ( !$templateDefinitions[$template]->isDisabled() || $templateDefinitions[$template]->isDisabledByUser() ) {
			$textFields .= "<li>
					<label class=\"control-label\" for=\"" . HTMLLoader::escapeHTML( $htmlTemplate ) . "\"><b>" .
				HTMLLoader::escapeHTML( $template ) . ": </b></label>
					<input class=\"form-control\" id=\"" . HTMLLoader::escapeHTML( $htmlTemplate ) . "\" name=\"" .
				HTMLLoader::escapeHTML( $htmlTemplate ) . "\" placeholder=\"{{{citetemplatedefinitionsplaceholder}}}\"
					       value=\"" . $templateDefinitions[$template]->getString() . "\">
				</li>\n";
		}
		if ( $templateDefinitions[$template]->isDisabled() ) continue;
		if ( empty( $templateDefinitions[$template]->getMap()['services'] ) ) {
			$class = 'danger';
		} else $class = 'success';
		$stringData = $templateDefinitions[$template]->renderMap();
		$outString = "<h4>$template:</h4>";
		foreach ( $stringData as $service => $string ) {
			if ( !empty( $outString ) ) $outString .= "<br>";
			$outString .= "<b>$service:</b> $string";
		}
		$table .= "<tr class='$class'><td>$outString</td></tr>\n";
	}
	if ( !empty( $loadedArguments['citepage'] ) ) {
		switch ( $loadedArguments['citepage'] ) {
			case "allcites":
				$bodyHTML->assignElement( "form1display", "block" );
				$bodyHTML->assignElement( "form2display", "none" );
				$bodyHTML->assignElement( "form3display", "none" );
				$bodyHTML->assignElement( "formvalue", "1" );
				$bodyHTML->assignElement( "citeeditorvisibility", "block" );
				$bodyHTML->assignElement( "citeallclass", "active" );
				$bodyHTML->assignElement( "citeedittitle", "{{{citetemplates}}}" );
				if ( !empty( $templates ) ) {
					$bodyHTML->assignElement( "cite_list",
						HTMLLoader::escapeHTML( implode( "\n", $templates ) )
					);
				}
				break;
			case "citemap":
				$bodyHTML->assignElement( "form1display", "none" );
				$bodyHTML->assignElement( "form2display", "block" );
				$bodyHTML->assignElement( "form3display", "none" );
				$bodyHTML->assignElement( "formvalue", "2" );
				$bodyHTML->assignElement( "form2contents", $textFields );
				$bodyHTML->assignElement( "citeeditorvisibility", "block" );
				$bodyHTML->assignElement( "citemapclass", "active" );
				$bodyHTML->assignElement( "citeedittitle", "{{{citemap}}}" );
				break;
			case "citedefaults":
				$bodyHTML->assignElement( "form1display", "none" );
				$bodyHTML->assignElement( "form2display", "none" );
				$bodyHTML->assignElement( "form3display", "block" );
				$bodyHTML->assignElement( "formvalue", "3" );
				$bodyHTML->assignElement( "citeeditorvisibility", "block" );
				$bodyHTML->assignElement( "defaultCite", HTMLLoader::escapeHTML( CiteMap::getDefaultTemplate() ) );
				$bodyHTML->assignElement( "defaultMap", HTMLLoader::escapeHTML( CiteMap::getGlobalString() ) );
				$bodyHTML->assignElement( "defaultArchiveTitle", HTMLLoader::escapeHTML( CiteMap::getDefaultTitle() ) );
				break;
			default:
				$bodyHTML->assignElement( "form1display", "none" );
				$bodyHTML->assignElement( "form2display", "none" );
				$bodyHTML->assignElement( "form3display", "none" );
				$bodyHTML->assignElement( "citeeditorvisibility", "none" );
				break;
		}
	} else {
		$bodyHTML->assignElement( "citeeditorvisibility", "none" );
	}
	$bodyHTML->assignElement( "allcitesbody", $table );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{citerules}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadSystemPages() {
	global $mainHTML, $userObject, $loadedArguments, $accessibleWikis;
	// if( $userObject->defineGroups() === false ) return loadUserGroupsDefiner();
	$bodyHTML = new HTMLLoader( "systempages", $userObject->getLanguage() );
	$bodyHTML->loadWikisi18n();
	if ( !empty( $loadedArguments['systempage'] ) ) switch ( $loadedArguments['systempage'] ) {
		case "setup1":
			return loadSetup1();
		case "setup2":
			if ( !empty( $loadedArguments['setupwiki'] ) ) {
				return loadSetup2();
			} else {
				$bodyHTML->assignElement( "setup2class", "active" );
				$bodyHTML->assignElement( "setuplistvisibility", "block" );
				$bodyHTML->assignElement( "setuplistheader", "{{{selectwiki}}}" );
				$bodyHTML->assignElement( "setuplistaddvisible", "block" );
				$bodyHTML->assignElement( "setuplistaddtarget",
					"index.php?page=systemconfig&systempage=setup2&setupwiki=1"
				);
				$table = "";
				foreach ( $accessibleWikis as $wiki => $data ) {
					$table .= "<tr>
						<th scope=\"row\">
							<h3>{{{" . $accessibleWikis[$wiki]['i18nsourcename'] . $wiki . "name}}}</h3>
						</th>
						<td>
							<a href=\"index.php?page=systemconfig&systempage=setup2&setupwiki={$wiki}\" class=\"btn btn-primary pull-right\"><span class=\"glyphicon glyphicon-pencil\"></span></a>
						</td>
					</tr>\n";
				}
				$bodyHTML->assignElement( "setuplist", $table );
			}
			break;
		case "configuregroups":
			return loadUserGroupsDefiner();
		case "wikiconfig":
			if ( !empty( $loadedArguments['wiki'] ) ) {
				return loadConfigWiki( true );
			} else {
				$bodyHTML->assignElement( "wikiconfigclass", "active" );
				$bodyHTML->assignElement( "setuplistvisibility", "block" );
				$bodyHTML->assignElement( "setuplistheader", "{{{selectwiki}}}" );
				$bodyHTML->assignElement( "setuplistaddvisible", "none" );
				$table = "";
				foreach ( $accessibleWikis as $wiki => $data ) {
					$table .= "<tr>
						<th scope=\"row\">
							<h3>{{{" . $accessibleWikis[$wiki]['i18nsourcename'] . $wiki . "name}}}</h3>
						</th>
						<td>
							<a href=\"index.php?page=systemconfig&systempage=wikiconfig&wiki={$wiki}\" class=\"btn btn-primary pull-right\"><span class=\"glyphicon glyphicon-pencil\"></span></a>
						</td>
					</tr>\n";
				}
				$bodyHTML->assignElement( "setuplist", $table );
			}
			break;
		case "configureglobals":
			if ( !empty( $loadedArguments['globalconfig'] ) ) {

			} else {
				$bodyHTML->assignElement( "configureglobalsclass", "active" );
				$bodyHTML->assignElement( "setuplistvisibility", "block" );
				$bodyHTML->assignElement( "setuplistheader", "{{{chooseconfigurepage}}}" );
				$bodyHTML->assignElement( "setuplistaddvisible", "none" );
				$table = "";
				$configurationPages[] = [
					'name' => "{{{definearchivetemplateshead}}}",
					'location' => "index.php?page=systemconfig&systempage=definearchives"
				];
				$configurationPages[] = [
					'name' => "{{{citerules}}}", 'location' => "index.php?page=systemconfig&systempage=citetemplates"
				];
				foreach ( $configurationPages as $page ) {
					$table .= "<tr>
						<th scope=\"row\">
							<h3>{$page['name']}</h3>
						</th>
						<td>
							<a href=\"{$page['location']}\" class=\"btn btn-primary pull-right\"><span class=\"glyphicon glyphicon-pencil\"></span></a>
						</td>
					</tr>\n";
				}
				$bodyHTML->assignElement( "setuplist", $table );
			}
			break;
		case "definearchives":
			return loadArchiveTemplateDefiner();
			break;
		case "citetemplates":
			return loadCiteRulesPage();
			break;
	}
	$bodyHTML->assignElement( "setuplistaddvisible", "none" );
	$bodyHTML->assignElement( "setuplistvisibility", "none" );
	$bodyHTML->finalize();
	$mainHTML->assignElement( "tooltitle", "{{{metamenusystemconfig}}}" );
	$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
}

function loadXHProfData() {
	global $mainHTML, $userObject, $loadedArguments;
	$bodyHTML = new HTMLLoader( "xhprof", $userObject->getLanguage() );
	if ( !validatePermission( "viewmetricspage", false ) ) {
		loadPermissionError( "viewmetricspage" );

		return;
	}
	if ( isset( $loadedArguments['createcallgraph'] ) ) {
		$params = [ // run id param
			'run' => [ XHPROF_STRING_PARAM, '' ],
			// source/namespace/type of run
			'source' => [ XHPROF_STRING_PARAM, 'xhprof' ],
			// the focus function, if it is set, only directly
			// parents/children functions of it will be shown.
			'func' => [ XHPROF_STRING_PARAM, '' ],
			// image type, can be 'jpg', 'gif', 'ps', 'png'
			'type' => [ XHPROF_STRING_PARAM, 'png' ],
			// only functions whose exclusive time over the total time
			// is larger than this threshold will be shown.
			// default is 0.01.
			'threshold' => [ XHPROF_FLOAT_PARAM, 0.01 ],
			// whether to show critical_path
			'critical' => [ XHPROF_BOOL_PARAM, true ],
			// first run in diff mode.
			'run1' => [ XHPROF_STRING_PARAM, '' ],
			// second run in diff mode.
			'run2' => [ XHPROF_STRING_PARAM, '' ],
			'page' => [ XHPROF_STRING_PARAM, '' ]
		];
		global $source, $run, $func, $threshold, $critical, $run1, $run2, $type, $page, $xhprof_legal_image_types;
		// pull values of these params, and create named globals for each param
		xhprof_param_init( $params );
		// if invalid value specified for threshold, then use the default
		if ( $threshold < 0 || $threshold > 1 ) {
			$threshold = $params['threshold'][1];
		}
		// if invalid value specified for type, use the default
		if ( !array_key_exists( $type, $xhprof_legal_image_types ) ) {
			$type = $params['type'][1]; // default image type.
		}
		$xhprof_runs_impl = new XHProfRuns_Default();
		if ( !empty( $run ) ) {
			// single run call graph image generation
			xhprof_render_image( $xhprof_runs_impl, $run, $type,
				$threshold, $func, $source, $critical
			);
		} else {
			// diff report call graph image generation
			xhprof_render_diff_image( $xhprof_runs_impl, $run1, $run2,
				$type, $threshold, $source
			);
		}
		exit( 0 );
	} else {
		// param name, its type, and default value
		$params = [
			'run' => [ XHPROF_STRING_PARAM, '' ],
			'wts' => [ XHPROF_STRING_PARAM, '' ],
			'symbol' => [ XHPROF_STRING_PARAM, '' ],
			'sort' => [ XHPROF_STRING_PARAM, 'wt' ], // wall time
			'run1' => [ XHPROF_STRING_PARAM, '' ],
			'run2' => [ XHPROF_STRING_PARAM, '' ],
			'source' => [ XHPROF_STRING_PARAM, 'xhprof' ],
			'all' => [ XHPROF_UINT_PARAM, 0 ],
			'page' => [ XHPROF_STRING_PARAM, '' ]
		];
		// pull values of these params, and create named globals for each param
		xhprof_param_init( $params );
		global $source, $run, $wts, $symbol, $sort, $run1, $run2, $all, $page;
		/* reset params to be a array of variable names to values
		   by the end of this page, param should only contain values that need
		   to be preserved for the next page. unset all unwanted keys in $params.
		 */
		foreach ( $params as $k => $v ) {
			$params[$k] = $$k;
			// unset key from params that are using default values. So URLs aren't
			// ridiculously long.
			if ( $params[$k] == $v[1] ) {
				unset( $params[$k] );
			}
		}
		global $vbar, $vwbar, $vwlbar, $vbbar, $vrbar, $vgbar;
		$vbar = ' class="vbar"';
		$vwbar = ' class="vwbar"';
		$vwlbar = ' class="vwlbar"';
		$vbbar = ' class="vbbar"';
		$vrbar = ' class="vrbar"';
		$vgbar = ' class="vgbar"';
		$xhprof_runs_impl = new XHProfRuns_Default();
		$bodyText = displayXHProfReport( $xhprof_runs_impl, $params, $source, $run, $wts,
			$symbol, $sort, $run1, $run2
		);
		$bodyHTML->assignElement( "body", $bodyText );
		$bodyHTML->finalize();
		$mainHTML->assignElement( "tooltitle", "{{{performancemetricsheader}}}" );
		$mainHTML->assignElement( "body", $bodyHTML->getLoadedTemplate() );
	}
}
