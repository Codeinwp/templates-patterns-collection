<?php
/**
 * Plugin package source tests.
 *
 * @package templates-patterns-collection
 */

use TIOB\Rest_Server;

/**
 * Class Plugin_Package_Test
 */
class Plugin_Package_Test extends WP_UnitTestCase {
	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	public static $admin_id;

	/**
	 * Every outgoing request URL.
	 *
	 * @var list<string>
	 */
	private $requests = array();

	/**
	 * @param WP_UnitTest_Factory $factory The factory.
	 */
	public static function wpSetUpBeforeClass( $factory ): void {
		self::$admin_id = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * setUp
	 */
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::$admin_id );
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );
	}

	/**
	 * tearDown
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'record_request' ), 10 );
		parent::tearDown();
	}

	/**
	 * Record a request, answering the wordpress.org plugin lookup and failing the rest.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt The preempted response.
	 * @param array<string, mixed>                $args    The request arguments.
	 * @param string                              $url     The request URL.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function record_request( $preempt, array $args, string $url ) {
		$this->requests[] = $url;
		if ( strpos( $url, '//api.wordpress.org/plugins/info/' ) !== false ) {
			return array(
				'headers'  => array(),
				'body'     => '{"slug":"tpc-test-plugin","name":"Test plugin","download_link":""}',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		}

		return new WP_Error( 'http_request_failed', 'Blocked in tests.' );
	}

	/**
	 * Ask the plugins route to install one plugin from a package location.
	 *
	 * @param string $package The package location.
	 *
	 * @return WP_REST_Response
	 */
	private function install_package( string $package ): WP_REST_Response {
		$request = new WP_REST_Request();
		$request->set_header( 'content-type', 'application/json' );
		$request->set_method( 'POST' );
		$request->set_body( (string) wp_json_encode( array( 'tpc-test-plugin' => $package ) ) );

		return ( new Rest_Server() )->run_plugin_importer( $request );
	}

	/**
	 * Package locations off the starter sites API.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function foreign_packages(): array {
		return array(
			'other host'       => array( 'https://example.org/tpc-test-plugin.zip' ),
			'metadata address' => array( 'http://169.254.169.254/tpc-test-plugin.zip' ),
			'local file'       => array( '/tmp/tpc-test-plugin.zip' ),
		);
	}

	/**
	 * A package off the starter sites API is neither downloaded nor installed.
	 *
	 * @dataProvider foreign_packages
	 * @covers \TIOB\Importers\Plugin_Importer::run_plugins_install
	 *
	 * @param string $package The package location.
	 *
	 * @return void
	 */
	public function test_package_off_the_api_is_refused( string $package ): void {
		$response = $this->install_package( $package );

		$this->assertSame( array(), $this->requests );
		$this->assertFalse( $response->get_data()['success'] );
		$this->assertSame( 'untrusted_plugin_package', $response->get_data()['data'] );
		$this->assertDirectoryDoesNotExist( WP_PLUGIN_DIR . '/tpc-test-plugin' );
	}

	/**
	 * A package on the starter sites API is downloaded.
	 *
	 * @covers \TIOB\Importers\Plugin_Importer::run_plugins_install
	 *
	 * @return void
	 */
	public function test_package_on_the_api_is_downloaded(): void {
		$this->install_package( 'https://api.themeisle.com/download/tpc-test-plugin/latest/free/token/' );

		$this->assertContains( 'https://api.themeisle.com/download/tpc-test-plugin/latest/free/token/', $this->requests );
	}
}
