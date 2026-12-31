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

use Wikimedia\DeadlinkChecker\CheckIfDead;

/**
 * A CheckIfDead that only sends requests to public addresses
 *
 * Links on wiki pages can name any host, including the machine the bot runs on and the network around it.  Before a
 * batch is checked, every host is resolved here, and links whose host resolves to a loopback, private, link-local,
 * shared or otherwise non-public address are not requested at all.  The addresses that passed are pinned with
 * CURLOPT_RESOLVE, so curl can't look the name up again and get a different answer.  Redirects are checked as they
 * come in and stopped if they lead to a non-public host, and the address curl actually connected to is checked
 * once the request is done.
 *
 * A link that is stopped this way gets an inconclusive result (null), so nothing is learned or stored about it.
 *
 * @author    Maximilian Doerr (Cyberpower678)
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt
 * @copyright Copyright (c) 2015-2026, Maximilian Doerr, Internet Archive
 */
class PublicCheckIfDead extends CheckIfDead {

	/**
	 * The error reported for links that weren't checked because they lead to a non-public address
	 */
	private const BLOCKED_ERROR = "NOT CHECKED: NON-PUBLIC ADDRESS";

	/**
	 * Address ranges that are not publicly routable, or that must never be requested by the bot
	 */
	private const NON_PUBLIC_RANGES = [
		// IPv4
		'0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
		'192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
		'224.0.0.0/4', '240.0.0.0/4',
		// IPv6 (::/96 covers the unspecified and loopback addresses, and the old IPv4-compatible form)
		'::/96', '64:ff9b:1::/48', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8'
	];

	/**
	 * Resolved addresses by host name, or false if the host doesn't resolve
	 */
	protected $resolvedHosts = [];

	/**
	 * Requests stopped by the redirect check, indexed by the URL given to getCurlOptions()
	 */
	protected $blockedRequests = [];

	/**
	 * Results the checks in this class turned into an inconclusive result, indexed by the URL the parent class used
	 */
	protected $blockedResults = [];

	/**
	 * Check an array of links, without sending requests to non-public addresses
	 *
	 * @param array $urls Array of URLs we are checking
	 *
	 * @return array|null Same as CheckIfDead::areLinksDead().  Links to non-public addresses are null.
	 */
	public function areLinksDead( $urls ) {
		$this->resolvedHosts = [];
		$this->blockedRequests = [];
		$this->blockedResults = [];

		$toCheck = [];
		$blocked = [];
		$unresolvable = [];
		foreach ( $urls as $url ) {
			$host = $this->getRequestHost( $url );
			if ( $host === false ) {
				// Not a request the parent class makes over the network, so it can handle it as usual.
				$toCheck[] = $url;
				continue;
			}
			$status = $this->getHostStatus( $host );
			if ( $status === 'public' ) $toCheck[] = $url;
			elseif ( $status === 'unresolvable' ) $unresolvable[$url] = $host;
			else $blocked[] = $url;
		}

		if ( !empty( $toCheck ) ) {
			$results = parent::areLinksDead( $toCheck );
			if ( is_null( $results ) ) return null;
		} else {
			$results = [];
			$this->errors = [];
			$this->details = [];
		}

		foreach ( $toCheck as $url ) {
			if ( isset( $this->blockedResults[$url] ) ||
			     isset( $this->blockedResults[$this->sanitizeURL( $url )] ) ) {
				$blocked[] = $url;
			}
		}
		foreach ( $blocked as $url ) {
			$results[$url] = null;
			$this->errors[$url] = self::BLOCKED_ERROR;
			$this->details[$url] = null;
		}
		// curl would fail the same way, so these count as dead, just like they did before.
		foreach ( $unresolvable as $url => $host ) {
			$results[$url] = true;
			$this->errors[$url] = "Curl Error 6: Could not resolve host: $host";
			$this->details[$url] = null;
		}

		return $results;
	}

	/**
	 * Get CURL options, with the request pinned to the checked addresses and redirects checked as they arrive
	 *
	 * @param string $url URL we are testing against
	 * @param bool $full Is this a request for the full page?
	 * @param bool $tor Is this request being routed through TOR?
	 * @param int $httpVersion HTTP version to use
	 *
	 * @return array Options for curl
	 */
	protected function getCurlOptions( $url, $full = false, $tor = false, $httpVersion = CURL_HTTP_VERSION_NONE ) {
		$options = parent::getCurlOptions( $url, $full, $tor, $httpVersion );
		// Requests through TOR are resolved by the proxy, and can't reach the local network.
		if ( $tor && self::isTorEnabled() ) return $options;

		$options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS | CURLPROTO_FTP | CURLPROTO_FTPS;
		$options[CURLOPT_HEADERFUNCTION] = function ( $handle, $header ) use ( $url ) {
			if ( stripos( $header, 'location:' ) === 0 ) {
				$host = $this->getRedirectHost( substr( $header, 9 ) );
				if ( $host !== false && $this->getHostStatus( $host ) !== 'public' ) {
					// Returning anything other than the header length makes curl stop, before it follows the redirect.
					$this->blockedRequests[$url] = true;

					return 0;
				}
			}

			return strlen( $header );
		};

		$parts = parse_url( $options[CURLOPT_URL] );
		$host = isset( $parts['host'] ) ? $this->normalizeHost( $parts['host'] ) : false;
		$status = $host === false ? 'blocked' : $this->getHostStatus( $host );
		if ( $status !== 'public' ) {
			// areLinksDead() already left these out, so this is only a safety net.  No protocols means no request.
			$this->blockedRequests[$url] = true;
			$options[CURLOPT_PROTOCOLS] = 0;
		} elseif ( !filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
			$ports = [ 'http' => 80, 'https' => 443, 'ftp' => 21, 'rtsp' => 554 ];
			$scheme = strtolower( $parts['scheme'] ?? 'http' );
			$port = $parts['port'] ?? ( $ports[$scheme] ?? 80 );
			$addresses = array_map( function ( $address ) {
				return strpos( $address, ':' ) !== false ? "[$address]" : $address;
			}, $this->resolvedHosts[$host]
			);
			$options[CURLOPT_RESOLVE] = [ "$host:$port:" . implode( ',', $addresses ) ];
		}

		return $options;
	}

	/**
	 * Process the returned headers, treating requests that were stopped or ended on a non-public address as inconclusive
	 *
	 * @param array $curlInfo Array with values: returned headers, error number, URL checked for
	 * @param bool $full Was this a request for the full page?
	 * @param int $httpVersion HTTP version that was requested
	 *
	 * @return bool|null Returns true if dead, false if alive, null if uncertain
	 */
	protected function processCurlResults( $curlInfo, $full = false, $httpVersion = CURL_HTTP_VERSION_NONE ) {
		$rawURL = $curlInfo['rawurl'];
		// These are the two ways the parent class turns a URL into the one it requests.
		$blocked = isset( $this->blockedRequests[$this->sanitizeURL( $rawURL )] ) ||
		           isset( $this->blockedRequests[$this->sanitizeURL( $rawURL, false, true )] );
		if ( !$blocked && !( $this->isOnion( $curlInfo['url'] ) && self::isTorEnabled() ) ) {
			$connectedTo = $this->details[$rawURL]['primary_ip'] ?? '';
			if ( $connectedTo !== '' && !static::isPublicAddress( $connectedTo ) ) $blocked = true;
		}
		if ( $blocked ) {
			$this->blockedResults[$rawURL] = true;
			$this->errors[$rawURL] = self::BLOCKED_ERROR;

			// Not null, since the parent class would then request the full page.  areLinksDead() turns this into null.
			return true;
		}

		return parent::processCurlResults( $curlInfo, $full, $httpVersion );
	}

	/**
	 * Get the host a URL would be requested from
	 *
	 * @param string $url The URL
	 *
	 * @return string|false The host, or false if the parent class wouldn't send a request for it
	 */
	protected function getRequestHost( $url ) {
		$url = $this->sanitizeURL( $url );
		if ( $url === false ) return false;
		if ( in_array( $this->getRequestType( $url ), [ "UNSUPPORTED", "BAD URL" ] ) ) return false;
		if ( $this->isOnion( $url ) ) return false;
		$host = parse_url( $url, PHP_URL_HOST );
		if ( empty( $host ) ) return false;

		return $this->normalizeHost( $host );
	}

	/**
	 * Get the host a Location header points to
	 *
	 * @param string $location The value of the Location header
	 *
	 * @return string|false The host, or false if the redirect stays on the same host
	 */
	protected function getRedirectHost( $location ) {
		// Be generous about what counts as a new host.  Checking a host that turns out to be part of a path costs nothing.
		$location = str_replace( '\\', '/', trim( $location ) );
		if ( preg_match( '/^[a-z][a-z0-9+.\-]*:\/*(.*)$/is', $location, $match ) ) {
			$rest = $match[1];
		} elseif ( substr( $location, 0, 2 ) == '//' ) {
			$rest = ltrim( $location, '/' );
		} else {
			return false;
		}
		$authority = preg_split( '/[\/?#]/', $rest, 2 )[0];
		if ( ( $at = strrpos( $authority, '@' ) ) !== false ) $authority = substr( $authority, $at + 1 );
		if ( substr( $authority, 0, 1 ) == '[' ) {
			$host = substr( $authority, 0, strpos( $authority, ']' ) + 1 );
		} else {
			$host = explode( ':', $authority, 2 )[0];
		}
		if ( $host === '' ) return false;

		return $this->normalizeHost( rawurldecode( $host ) );
	}

	/**
	 * Lowercase a host and convert it to ASCII, the way curl will see it
	 *
	 * @param string $host The host
	 *
	 * @return string The normalized host
	 */
	protected function normalizeHost( $host ) {
		$host = strtolower( $host );
		if ( function_exists( 'idn_to_ascii' ) && preg_match( '/[^\x20-\x7e]/', $host ) ) {
			$ascii = idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
			if ( $ascii !== false ) $host = $ascii;
		}

		return $host;
	}

	/**
	 * Resolve a host and decide whether the bot may send requests to it
	 *
	 * @param string $host A normalized host
	 *
	 * @return string 'public', 'blocked' if any address is non-public, or 'unresolvable'
	 */
	protected function getHostStatus( $host ) {
		$bareHost = trim( $host, '[]' );
		// curl answers these itself, without asking DNS.
		if ( $bareHost == 'localhost' || substr( rtrim( $bareHost, '.' ), -10 ) == '.localhost' ) return 'blocked';
		if ( !array_key_exists( $host, $this->resolvedHosts ) ) {
			if ( filter_var( $bareHost, FILTER_VALIDATE_IP ) ) {
				$addresses = [ $bareHost ];
			} elseif ( strpos( $bareHost, "\0" ) !== false ) {
				// No host has a null byte in its name, and since PHP 8 it's an error to look for one.
				$addresses = false;
			} else {
				// The system resolver also handles hosts written as numbers, like 2130706433 or 0x7f.1.
				$addresses = gethostbynamel( $bareHost );
				if ( $addresses === false ) {
					$addresses = [];
					$records = @dns_get_record( $bareHost, DNS_AAAA );
					if ( is_array( $records ) ) foreach ( $records as $record ) {
						if ( !empty( $record['ipv6'] ) ) $addresses[] = $record['ipv6'];
					}
				}
				if ( empty( $addresses ) ) $addresses = false;
			}
			$this->resolvedHosts[$host] = $addresses;
		}
		if ( $this->resolvedHosts[$host] === false ) return 'unresolvable';
		foreach ( $this->resolvedHosts[$host] as $address ) {
			if ( !static::isPublicAddress( $address ) ) return 'blocked';
		}

		return 'public';
	}

	/**
	 * Check whether an IP address is public
	 *
	 * @param string $address An IPv4 or IPv6 address
	 *
	 * @return bool True if the address is public
	 */
	public static function isPublicAddress( $address ) {
		$packed = @inet_pton( trim( $address, '[]' ) );
		if ( $packed === false ) return false;
		if ( strlen( $packed ) == 16 ) {
			// IPv6 forms that carry an IPv4 address are judged by that address.
			$embedded = false;
			if ( substr( $packed, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ) {
				$embedded = substr( $packed, 12 );
			} elseif ( substr( $packed, 0, 12 ) === "\x00\x64\xff\x9b" . str_repeat( "\0", 8 ) ) {
				$embedded = substr( $packed, 12 );
			} elseif ( substr( $packed, 0, 2 ) === "\x20\x02" ) {
				$embedded = substr( $packed, 2, 4 );
			}
			if ( $embedded !== false ) return static::isPublicAddress( inet_ntop( $embedded ) );
		}
		foreach ( self::NON_PUBLIC_RANGES as $range ) {
			[ $network, $bits ] = explode( '/', $range );
			$network = inet_pton( $network );
			if ( strlen( $network ) != strlen( $packed ) ) continue;
			$bytes = intdiv( $bits, 8 );
			if ( substr( $packed, 0, $bytes ) !== substr( $network, 0, $bytes ) ) continue;
			$remainder = $bits % 8;
			if ( $remainder == 0 ) return false;
			$mask = ( 0xff << ( 8 - $remainder ) ) & 0xff;
			if ( ( ord( $packed[$bytes] ) & $mask ) == ( ord( $network[$bytes] ) & $mask ) ) return false;
		}

		return true;
	}
}
