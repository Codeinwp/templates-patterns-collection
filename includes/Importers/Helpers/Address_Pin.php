<?php
/**
 * Pin a request to an address checked before it was sent.
 *
 * @package templates-patterns-collection
 */

namespace TIOB\Importers\Helpers;

use WP_Error;

/**
 * Class Address_Pin
 *
 * Makes the cURL and fsockopen transports connect to the checked address instead of resolving the host again.
 */
class Address_Pin {

	/**
	 * The host the URL names.
	 *
	 * @var string
	 */
	private $host;

	/**
	 * The port the request connects to.
	 *
	 * @var int
	 */
	private $port;

	/**
	 * The checked IPv4 address, or the host itself when it needs no pin.
	 *
	 * @var string
	 */
	private $address;

	/**
	 * Constructor.
	 *
	 * @param string $host    The host the URL names.
	 * @param int    $port    The port the request connects to.
	 * @param string $address The checked address.
	 */
	public function __construct( $host, $port, $address ) {
		$this->host    = $host;
		$this->port    = (int) $port;
		$this->address = $address;
	}

	/**
	 * A pin to the address a URL's host resolves to.
	 *
	 * The site's own host needs no pin and may be private, as for wp_safe_remote_get().
	 *
	 * @param string $url The URL.
	 *
	 * @return Address_Pin|WP_Error The pin, or an error when the host reaches a non-public address or a proxy would resolve it.
	 */
	public static function for_url( $url ) {
		$url_parts = wp_parse_url( $url );
		$host      = isset( $url_parts['host'] ) ? trim( $url_parts['host'], '[]' ) : '';
		$address   = self::is_own_host( $host ) ? $host : self::get_public_address( $host );
		if ( $address === false ) {
			return new WP_Error( 'import_file_error', 'Remote server address is not public' );
		}

		// A proxy resolves the host itself, so the checked address cannot be pinned.
		$proxy = new \WP_HTTP_Proxy();
		if ( $address !== $host && $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) {
			return new WP_Error( 'import_file_error', 'Remote server address cannot be pinned through a proxy' );
		}

		$is_https = isset( $url_parts['scheme'] ) && strtolower( $url_parts['scheme'] ) === 'https';

		return new self( $host, isset( $url_parts['port'] ) ? $url_parts['port'] : ( $is_https ? 443 : 80 ), $address );
	}

	/**
	 * Whether a host is the site's own.
	 *
	 * @param string $host The host.
	 *
	 * @return bool
	 */
	private static function is_own_host( $host ) {
		$home_host = wp_parse_url( get_option( 'home' ), PHP_URL_HOST );

		return $host !== '' && is_string( $home_host ) && strtolower( $home_host ) === strtolower( $host );
	}

	/**
	 * The address a host is reached at, when every address it resolves to is public.
	 *
	 * @param string $host The host: a name or an IP address.
	 *
	 * @return string|false The address, or `false` when the host does not resolve or reaches a private or reserved address.
	 */
	private static function get_public_address( $host ) {
		if ( $host === '' ) {
			return false;
		}

		$addresses = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : gethostbynamel( $host );
		if ( empty( $addresses ) ) {
			return false;
		}

		foreach ( $addresses as $address ) {
			// 100.64.0.0/10 is shared address space, used by some cloud metadata services.
			if ( ! filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) || preg_match( '/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $address ) ) {
				return false;
			}
		}

		return $addresses[0];
	}

	/**
	 * The `CURLOPT_RESOLVE` entry, as `<host>:<port>:<address>`.
	 *
	 * @return string
	 */
	public function get_resolve_entry() {
		return $this->host . ':' . $this->port . ':' . $this->address;
	}

	/**
	 * Pin a cURL request.
	 *
	 * An empty proxy also stops libcurl from using one named by the environment, which would resolve the host itself.
	 *
	 * @param resource|\CurlHandle $handle The cURL handle.
	 *
	 * @return void
	 */
	public function pin_curl( $handle ) {
		curl_setopt( $handle, CURLOPT_RESOLVE, array( $this->get_resolve_entry() ) );
		curl_setopt( $handle, CURLOPT_PROXY, '' );
	}

	/**
	 * Pin an fsockopen request, keeping the socket's transport.
	 *
	 * Over TLS the stream then checks the certificate against the address, so the request fails instead of going unpinned.
	 *
	 * @param string $remote_socket The socket, as `<transport>://<host>:<port>`.
	 *
	 * @return void
	 */
	public function pin_socket( &$remote_socket ) {
		$transport     = strstr( $remote_socket, '://', true );
		$remote_socket = ( $transport === false ? 'tcp' : $transport ) . '://' . $this->address . ':' . $this->port;
	}

	/**
	 * Pin the requests sent until remove() is called, unless the host needs no pin.
	 *
	 * @return void
	 */
	public function add() {
		if ( $this->host === $this->address ) {
			return;
		}

		add_action( 'http_api_curl', array( $this, 'pin_curl' ) );
		add_action( 'requests-fsockopen.remote_socket', array( $this, 'pin_socket' ) );
	}

	/**
	 * Stop pinning requests.
	 *
	 * @return void
	 */
	public function remove() {
		remove_action( 'http_api_curl', array( $this, 'pin_curl' ) );
		remove_action( 'requests-fsockopen.remote_socket', array( $this, 'pin_socket' ) );
	}
}
