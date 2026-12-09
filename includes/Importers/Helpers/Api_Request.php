<?php
/**
 * Requests to the starter sites API.
 *
 * @package templates-patterns-collection
 */

namespace TIOB\Importers\Helpers;

use TIOB\Admin;
use WP_Error;

/**
 * Class Api_Request
 */
class Api_Request {

	/**
	 * Whether the `TPC_REPLACE_API_SRC` constant points requests at another API source.
	 *
	 * @return bool
	 */
	public static function is_source_replaced() {
		return defined( 'TPC_REPLACE_API_SRC' ) && TPC_REPLACE_API_SRC === true;
	}

	/**
	 * The API source: a host, optionally with a scheme, port and path.
	 *
	 * @return string
	 */
	public static function get_source() {
		if ( self::is_source_replaced() && defined( 'TPC_API_SRC' ) && ! empty( TPC_API_SRC ) ) {
			return (string) TPC_API_SRC;
		}

		return Admin::API;
	}

	/**
	 * Point an API URL at the replaced API source, when there is one.
	 *
	 * @param mixed $url The URL.
	 *
	 * @return mixed The URL on the replaced source, or `$url` unchanged.
	 */
	public static function localize_url( $url ) {
		if ( ! self::is_source_replaced() || ! is_string( $url ) ) {
			return $url;
		}

		return str_replace( Admin::API, self::get_source(), $url );
	}

	/**
	 * Whether a URL is served over HTTP(S) by the API source.
	 *
	 * @param mixed $url The URL.
	 *
	 * @return bool
	 */
	public static function is_api_url( $url ) {
		$api_src   = self::get_source();
		$url_parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		$api_parts = wp_parse_url( strpos( $api_src, '://' ) === false ? 'https://' . $api_src : $api_src );
		if ( empty( $url_parts['host'] ) || empty( $api_parts['host'] ) ) {
			return false;
		}

		$scheme = isset( $url_parts['scheme'] ) ? strtolower( $url_parts['scheme'] ) : '';

		return in_array( $scheme, array( 'http', 'https' ), true )
			&& strtolower( $url_parts['host'] ) === strtolower( $api_parts['host'] )
			&& self::is_same_port( $url_parts, $api_parts );
	}

	/**
	 * Whether two parsed URLs name the same port, an omitted port being its scheme's default.
	 *
	 * Two URLs that both omit it match, as the API source may name no scheme.
	 *
	 * @param array<string, int|string> $url_parts The URL parts, as wp_parse_url() returns them.
	 * @param array<string, int|string> $api_parts The API source parts, as wp_parse_url() returns them.
	 *
	 * @return bool
	 */
	private static function is_same_port( $url_parts, $api_parts ) {
		if ( ! isset( $url_parts['port'] ) && ! isset( $api_parts['port'] ) ) {
			return true;
		}

		return self::get_port( $url_parts ) === self::get_port( $api_parts );
	}

	/**
	 * The port a parsed URL connects to.
	 *
	 * @param array<string, int|string> $url_parts The URL parts, as wp_parse_url() returns them.
	 *
	 * @return int
	 */
	private static function get_port( $url_parts ) {
		if ( isset( $url_parts['port'] ) ) {
			return (int) $url_parts['port'];
		}

		return isset( $url_parts['scheme'] ) && strtolower( $url_parts['scheme'] ) === 'https' ? 443 : 80;
	}

	/**
	 * GET a URL of the API source, without following redirects.
	 *
	 * @param mixed                $url  The URL.
	 * @param array<string, mixed> $args The request arguments.
	 *
	 * @return array<string, mixed>|WP_Error The response, or an error when the URL is not on the API source.
	 */
	public static function get( $url, $args = array() ) {
		if ( ! self::is_api_url( $url ) ) {
			return new WP_Error( 'tpc_untrusted_url', 'The URL is not hosted on the starter sites API.' );
		}

		$args['redirection'] = 0;

		// A replaced API source is a developer's local server, which the safe request refuses.
		return self::is_source_replaced() ? wp_remote_get( $url, $args ) : wp_safe_remote_get( $url, $args );
	}
}
