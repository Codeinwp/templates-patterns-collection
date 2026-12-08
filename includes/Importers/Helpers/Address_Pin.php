<?php
/**
 * Pin a request to an address checked before it was sent.
 *
 * @package templates-patterns-collection
 */

namespace TIOB\Importers\Helpers;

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
	 * The checked IPv4 address, or the host itself when it is an IP address.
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
	 * Pin the requests sent until remove() is called. A host that is an IP address needs no pin.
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
