<?php
/**
 * Find the address pin registered on the HTTP transports.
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
