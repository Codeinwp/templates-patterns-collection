<?php
/**
 * Pin the requests sent during an import.
 *
 * @package templates-patterns-collection
 */

namespace TIOB\Importers\Helpers;

use WP_Error;

/**
 * Class Pinned_Requests
 *
 * Between start() and stop(), every request and every redirect it follows connects only to the address checked for its host.
 */
class Pinned_Requests {

	/**
	 * The pin of the request being sent.
	 *
	 * @var Address_Pin|null
	 */
	private $pin = null;

	/**
	 * Start pinning requests.
	 *
	 * @return void
	 */
	public function start() {
		add_filter( 'pre_http_request', array( $this, 'pin' ), PHP_INT_MAX, 3 );
		add_action( 'requests-requests.before_redirect', array( $this, 'pin_redirect' ) );
		add_action( 'http_api_debug', array( $this, 'unpin' ) );
	}

	/**
	 * Stop pinning requests.
	 *
	 * @return void
	 */
	public function stop() {
		remove_filter( 'pre_http_request', array( $this, 'pin' ), PHP_INT_MAX );
		remove_action( 'requests-requests.before_redirect', array( $this, 'pin_redirect' ) );
		remove_action( 'http_api_debug', array( $this, 'unpin' ) );
		$this->unpin();
	}

	/**
	 * Pin a request that is about to be sent, or refuse it.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt A response another filter already gave, or `false`.
	 * @param array<string, mixed>                $args    The request arguments.
	 * @param string                              $url     The request URL.
	 *
	 * @return false|array<string, mixed>|WP_Error `false` to send the pinned request, or the response that replaces it.
	 */
	public function pin( $preempt, $args, $url ) {
		if ( $preempt !== false ) {
			return $preempt;
		}

		$pin = Address_Pin::for_url( $url );
		if ( is_wp_error( $pin ) ) {
			return $pin;
		}

		$this->replace_pin( $pin );

		return false;
	}

	/**
	 * Pin the redirect a request is about to follow, or stop the request.
	 *
	 * @param string $location The absolute URL the request is redirected to.
	 *
	 * @return void
	 *
	 * @throws \WpOrg\Requests\Exception|\Requests_Exception When the target's host reaches a non-public address or a proxy would resolve it.
	 */
	public function pin_redirect( $location ) {
		$pin = Address_Pin::for_url( $location );
		if ( is_wp_error( $pin ) ) {
			// WordPress before 6.2 bundles Requests 1, which names its exception class without a namespace.
			$exception = class_exists( '\WpOrg\Requests\Exception' ) ? '\WpOrg\Requests\Exception' : '\Requests_Exception';

			throw new $exception( $pin->get_error_message(), $pin->get_error_code() );
		}

		$this->replace_pin( $pin );
	}

	/**
	 * Pin the next request to a new address.
	 *
	 * @param Address_Pin $pin The pin.
	 *
	 * @return void
	 */
	private function replace_pin( $pin ) {
		$this->unpin();
		$this->pin = $pin;
		$pin->add();
	}

	/**
	 * Remove the pin once its request has been answered.
	 *
	 * @return void
	 */
	public function unpin() {
		if ( $this->pin !== null ) {
			$this->pin->remove();
			$this->pin = null;
		}
	}
}
