<?php
/**
 * Find the address pin registered on the HTTP transports, and record the requests sent with it.
 *
 * @package templates-patterns-collection
 */

use TIOB\Importers\Helpers\Address_Pin;

/**
 * Trait Registered_Address_Pin
 */
trait Registered_Address_Pin {
	/**
	 * The address pin registered on both transports, if any.
	 *
	 * @return Address_Pin|null
	 */
	private function registered_pin() {
		global $wp_filter;
		if ( ! isset( $wp_filter['http_api_curl'] ) ) {
			return null;
		}
		foreach ( $wp_filter['http_api_curl']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if ( is_array( $function ) && $function[0] instanceof Address_Pin && has_action( 'requests-fsockopen.remote_socket', array( $function[0], 'pin_socket' ) ) !== false ) {
					return $function[0];
				}
			}
		}

		return null;
	}

	/**
	 * Record each request that reaches a transport, with the pin registered for it, and stop it there.
	 *
	 * @param list<array{url: string, follow_redirects: bool, pin: Address_Pin|null}> $requests  The recorded requests.
	 * @param string                                                                  $sent_host A host whose requests are sent on.
	 *
	 * @return Closure The recorder, hooked on `requests-requests.before_request`.
	 */
	private function record_transport_requests( array &$requests, string $sent_host = '' ): Closure {
		$recorder = function ( &$url, &$headers, &$data, &$type, &$options ) use ( &$requests, $sent_host ): void {
			$requests[] = array(
				'url'              => $url,
				'follow_redirects' => $options['follow_redirects'],
				'pin'              => $this->registered_pin(),
			);

			if ( wp_parse_url( $url, PHP_URL_HOST ) !== $sent_host ) {
				throw new WpOrg\Requests\Exception( 'Stopped in tests.', 'tpc_test' );
			}
		};
		add_action( 'requests-requests.before_request', $recorder, 10, 5 );

		return $recorder;
	}

	/**
	 * Skip the test where the fixed-address host does not resolve.
	 *
	 * @return void
	 */
	private function require_dns(): void {
		if ( empty( gethostbynamel( 'dns.google' ) ) ) {
			$this->markTestSkipped( 'dns.google does not resolve here.' );
		}
	}
}
