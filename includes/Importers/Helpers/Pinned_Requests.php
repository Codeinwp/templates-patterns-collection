<?php
/**
 * Pin the requests another library sends during an import.
 *
 * @package templates-patterns-collection
 */

namespace TIOB\Importers\Helpers;

use WP_Error;

/**
 * Class Pinned_Requests
 *
 * Between start() and stop(), every request connects only to the address checked for its host, and does not follow redirects.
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
		add_filter( 'http_request_args', array( $this, 'refuse_redirects' ), PHP_INT_MAX );
		add_filter( 'pre_http_request', array( $this, 'pin' ), PHP_INT_MAX, 3 );
		add_action( 'http_api_debug', array( $this, 'unpin' ) );
	}

	/**
	 * Stop pinning requests.
	 *
	 * @return void
	 */
	public function stop() {
		remove_filter( 'http_request_args', array( $this, 'refuse_redirects' ), PHP_INT_MAX );
		remove_filter( 'pre_http_request', array( $this, 'pin' ), PHP_INT_MAX );
		remove_action( 'http_api_debug', array( $this, 'unpin' ) );
		$this->unpin();
	}

	/**
	 * Stop a request from following redirects, whose targets are not checked.
	 *
	 * @param array<string, mixed> $args The request arguments.
	 *
	 * @return array<string, mixed>
	 */
	public function refuse_redirects( $args ) {
		$args['redirection'] = 0;

		return $args;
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

		$this->unpin();
		$this->pin = $pin;
		$pin->add();

		return false;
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
