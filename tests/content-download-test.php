<?php
/**
 * Remote content file download test cases.
 *
 * @package templates-patterns-collection
 */

use TIOB\Main;
use TIOB\Rest_Server;

/**
 * Class Content_Download_Test
 */
class Content_Download_Test extends WP_UnitTestCase {
	/**
	 * Content file URL on the starter sites API.
	 */
	const CONTENT_FILE_URL = 'https://api.themeisle.com/sites/test-demo/wp-content/uploads/ti-demo-data/export.xml';

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	public static $admin_id;

	/**
	 * @var Rest_Server
	 */
	private $rest_api;

	/**
	 * Arguments of every request to the content file URL.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $requests = array();

	/**
	 * Responses for the content file requests, in order.
	 *
	 * @var array<int, array<string, mixed>|WP_Error>
	 */
	private $responses = array();

	/**
	 * @param WP_UnitTest_Factory $factory The factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * setUp
	 */
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::$admin_id );
		Main::instance();
		$this->rest_api = new Rest_Server();
		$this->rest_api->init();

		$this->requests  = array();
		$this->responses = array();
		add_filter( 'pre_http_request', array( $this, 'fake_content_file_request' ), 10, 3 );
	}

	/**
	 * tearDown
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake_content_file_request' ), 10 );
		parent::tearDown();
	}

	/**
	 * Answer requests to the demo content file with the queued responses.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt The preempted response.
	 * @param array<string, mixed>                $args    The request arguments.
	 * @param string                              $url     The request URL.
	 *
	 * @return false|array<string, mixed>|WP_Error
	 */
	public function fake_content_file_request( $preempt, $args, $url ) {
		if ( strpos( $url, self::CONTENT_FILE_URL ) !== 0 ) {
			return $preempt;
		}
		$this->requests[] = $args;

		return array_shift( $this->responses );
	}

	/**
	 * An HTTP response with the given status code.
	 *
	 * @param string $body The response body.
	 * @param int    $code The HTTP status code, 200 by default.
	 *
	 * @return array<string, mixed>
	 */
	private function http_response( $body, $code = 200 ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Run the remote content import.
	 *
	 * @param string $content_file The content file URL or path.
	 * @param string $source       The content source.
	 *
	 * @return WP_REST_Response
	 */
	private function import_remote_content( $content_file = self::CONTENT_FILE_URL, $source = 'remote' ) {
		$request = new WP_REST_Request();
		$request->set_header( 'content-type', 'application/json' );
		$request->set_method( 'POST' );
		$data = json_decode( file_get_contents( dirname( __FILE__ ) . '/fixtures/data.json' ), true );
		$request->set_body(
			wp_json_encode(
				array(
					'contentFile' => $content_file,
					'frontPage'   => $data['front_page'],
					'source'      => $source,
					'demoSlug'    => 'test-demo',
				)
			)
		);

		return $this->rest_api->run_xml_importer( $request );
	}

	/**
	 * The download is retried once, and the import stops with an error when both attempts fail.
	 */
	public function test_failed_download_stops_the_import() {
		$timeout         = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		$this->responses = array( $timeout, $timeout );

		$response = $this->import_remote_content();

		$this->assertCount( 2, $this->requests );
		$this->assertSame( 60, $this->requests[0]['timeout'] );
		$this->assertSame(
			array(
				'data'    => 'ti__ob_remote_err_3',
				'success' => false,
			),
			$response->get_data()
		);
		$this->assertEmpty(
			get_posts(
				array(
					'post_type'   => 'page',
					'post_status' => 'any',
				)
			)
		);
	}

	/**
	 * An empty file stops the import instead of being imported.
	 */
	public function test_empty_download_stops_the_import() {
		$this->responses = array( $this->http_response( '' ) );

		$response = $this->import_remote_content();

		$this->assertCount( 1, $this->requests );
		$this->assertFalse( $response->get_data()['success'] );
		$this->assertSame( 'ti__ob_remote_err_3', $response->get_data()['data'] );
	}

	/**
	 * A download that fails once and then succeeds is imported.
	 */
	public function test_download_is_retried_once() {
		$this->responses = array(
			new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ),
			$this->http_response( file_get_contents( dirname( __FILE__ ) . '/fixtures/export.xml' ) ),
		);

		$response = $this->import_remote_content();

		$this->assertCount( 2, $this->requests );
		$this->assertSame( 60, $this->requests[1]['timeout'] );
		$this->assertTrue( $response->get_data()['success'] );
		$this->assertNotEmpty(
			get_posts(
				array(
					'post_type'   => 'page',
					'post_status' => 'any',
				)
			)
		);
	}

	/**
	 * An HTTP error page is retried and then stops the import instead of being imported.
	 */
	public function test_http_error_response_stops_the_import() {
		// A valid file body, so a missing status check would import it instead of dying on a parse error.
		$error_page      = $this->http_response( file_get_contents( dirname( __FILE__ ) . '/fixtures/export.xml' ), 504 );
		$this->responses = array( $error_page, $error_page );

		$response = $this->import_remote_content();

		$this->assertCount( 2, $this->requests );
		$this->assertSame(
			array(
				'data'    => 'ti__ob_remote_err_3',
				'success' => false,
			),
			$response->get_data()
		);
		$this->assertEmpty(
			get_posts(
				array(
					'post_type'   => 'page',
					'post_status' => 'any',
				)
			)
		);
	}

	/**
	 * The download refuses redirects and addresses that are not public.
	 */
	public function test_download_refuses_redirects_and_unsafe_addresses(): void {
		$this->responses = array( $this->http_response( file_get_contents( dirname( __FILE__ ) . '/fixtures/export.xml' ) ) );

		$this->import_remote_content();

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 0, $this->requests[0]['redirection'] );
		$this->assertTrue( $this->requests[0]['reject_unsafe_urls'] );
	}

	/**
	 * Content file URLs outside the starter sites API host.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function foreign_content_file_urls(): array {
		return array(
			'loopback address'  => array( 'http://127.0.0.1:8199/demo.xml' ),
			'host suffix'       => array( 'https://api.themeisle.com.example.org/demo.xml' ),
			'host in the query' => array( 'https://example.org/demo.xml?u=https://api.themeisle.com/' ),
			'host as user info' => array( 'https://api.themeisle.com@example.org/demo.xml' ),
			'other port'        => array( 'https://api.themeisle.com:8443/demo.xml' ),
			'other scheme'      => array( 'ftp://api.themeisle.com/demo.xml' ),
			'local file'        => array( 'file:///etc/passwd' ),
		);
	}

	/**
	 * A content file outside the starter sites API host is neither requested nor imported.
	 *
	 * @dataProvider foreign_content_file_urls
	 *
	 * @param string $url The content file URL.
	 */
	public function test_content_file_outside_the_api_host_is_not_requested( string $url ): void {
		$requested = array();
		$recorder  = function ( $preempt, $args, $request_url ) use ( &$requested ) {
			$requested[] = $request_url;

			return new WP_Error( 'http_request_failed', 'Blocked in tests.' );
		};
		add_filter( 'pre_http_request', $recorder, 5, 3 );

		$response = $this->import_remote_content( $url );

		remove_filter( 'pre_http_request', $recorder, 5 );
		$this->assertSame( array(), $requested );
		$this->assertSame(
			array(
				'data'    => 'ti__ob_remote_err_4',
				'success' => false,
			),
			$response->get_data()
		);
	}

	/**
	 * A content file URL that writes out the default port of its scheme is on the API host.
	 *
	 * @return void
	 */
	public function test_content_file_with_the_default_port_is_requested(): void {
		$requested = array();
		$recorder  = $this->record_requests( $requested );

		$this->import_remote_content( 'https://api.themeisle.com:443/sites/test-demo/wp-content/uploads/ti-demo-data/export.xml' );

		remove_filter( 'pre_http_request', $recorder, 5 );
		$this->assertNotEmpty( $requested );
		$this->assertStringStartsWith( 'https://api.themeisle.com:443/sites/test-demo/wp-content/uploads/ti-demo-data/export.xml', $requested[0]['url'] );
	}

	/**
	 * A file path from the request is not imported.
	 */
	public function test_local_content_file_is_not_imported(): void {
		$response = $this->import_remote_content( dirname( __FILE__ ) . '/fixtures/export.xml', 'local' );

		$this->assertSame(
			array(
				'data'    => 'ti__ob_remote_err_2',
				'success' => false,
			),
			$response->get_data()
		);
		$this->assertEmpty(
			get_posts(
				array(
					'post_type'   => 'page',
					'post_status' => 'any',
				)
			)
		);
	}

	/**
	 * Point the API at a developer's local server, the way `TPC_REPLACE_API_SRC` does.
	 *
	 * Constants cannot be undefined, so every caller runs in a process of its own.
	 *
	 * @return void
	 */
	private function replace_api_source(): void {
		define( 'TPC_REPLACE_API_SRC', true );
		define( 'TPC_API_SRC', '127.0.0.1:8199' );
	}

	/**
	 * Record every outgoing request, answering it with a 404 so the import stops before parsing.
	 *
	 * @param array<int, array{url: string, args: array<string, mixed>}> $requested Recorded requests.
	 *
	 * @return Closure(false|array<string, mixed>|WP_Error, array<string, mixed>, string): array<string, mixed>
	 */
	private function record_requests( array &$requested ): Closure {
		$recorder = function ( $preempt, array $args, string $url ) use ( &$requested ): array {
			$requested[] = array(
				'url'  => $url,
				'args' => $args,
			);

			return $this->http_response( '', 404 );
		};
		add_filter( 'pre_http_request', $recorder, 5, 3 );

		return $recorder;
	}

	/**
	 * A replaced API source requests the content file from that source, which a local server can answer.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_replaced_api_source_requests_the_content_file(): void {
		$this->replace_api_source();
		$requested = array();
		$recorder  = $this->record_requests( $requested );

		$this->import_remote_content();

		remove_filter( 'pre_http_request', $recorder, 5 );
		$this->assertNotEmpty( $requested );
		$this->assertStringStartsWith( 'https://127.0.0.1:8199/sites/test-demo/wp-content/uploads/ti-demo-data/export.xml', $requested[0]['url'] );
		$this->assertNotTrue( $requested[0]['args']['reject_unsafe_urls'] );
	}

	/**
	 * Content file URLs off a replaced API source of `127.0.0.1:8199`.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function foreign_replaced_source_urls(): array {
		return array(
			'other port' => array( 'http://127.0.0.1:8200/demo.xml' ),
			'other host' => array( 'https://example.org/demo.xml' ),
		);
	}

	/**
	 * A replaced API source still refuses content files hosted elsewhere.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider foreign_replaced_source_urls
	 *
	 * @param string $url The content file URL.
	 *
	 * @return void
	 */
	public function test_replaced_api_source_refuses_other_hosts( string $url ): void {
		$this->replace_api_source();
		$requested = array();
		$recorder  = $this->record_requests( $requested );

		$response = $this->import_remote_content( $url );

		remove_filter( 'pre_http_request', $recorder, 5 );
		$this->assertSame( array(), $requested );
		$this->assertSame(
			array(
				'data'    => 'ti__ob_remote_err_4',
				'success' => false,
			),
			$response->get_data()
		);
	}
}
