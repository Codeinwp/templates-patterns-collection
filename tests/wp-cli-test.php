<?php
/**
 * WP-CLI starter site import tests.
 *
 * @package templates-patterns-collection
 */

use TIOB\WP_Cli;

/**
 * Test the WP-CLI starter site import.
 *
 * The WP_CLI stub is global, so every test gets a process of its own.
 */
class WP_Cli_Test extends WP_UnitTestCase {
	/**
	 * Run `wp themeisle-si import` for a catalogue holding one site, recording every outgoing request.
	 *
	 * @param array<string, string> $site      The catalogue entry.
	 * @param string                $site_json The site data the API answers with.
	 * @param int                   $site_code The status the site data request answers with.
	 *
	 * @return array{requests: list<string>, ended: bool} The requested URLs, and whether the command ended with an error.
	 */
	private function import_catalogue_site( array $site, string $site_json, int $site_code = 200 ): array {
		require_once __DIR__ . '/fixtures/wp-cli-stub.php';
		add_theme_support( 'themeisle-demo-import', array( 'remote' => array( 'gutenberg' => array( 'tpc-test-site' => $site ) ) ) );

		$requests = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, array $args, string $url ) use ( &$requests, $site_json, $site_code ) {
				$requests[] = $url;
				if ( strpos( $url, 'https://api.themeisle.com/sites/tpc-test-site/wp-json/ti-demo-data/data' ) === 0 ) {
					return array(
						'headers'  => array(),
						'body'     => $site_json,
						'response' => array(
							'code'    => $site_code,
							'message' => '',
						),
						'cookies'  => array(),
					);
				}

				return new WP_Error( 'http_request_failed', 'Blocked in tests.' );
			},
			5,
			3
		);

		$ended = false;
		try {
			( new WP_Cli() )->import( array( 'tpc-test-site' ), array() );
		} catch ( WP_CLI_Stub_Error $e ) {
			$ended = true;
		}

		return array(
			'requests' => $requests,
			'ended'    => $ended,
		);
	}

	/**
	 * A catalogue entry on the API host.
	 *
	 * @return array<string, string>
	 */
	private function api_site(): array {
		return array(
			'title'      => 'Test site',
			'url'        => 'https://api.themeisle.com/sites/tpc-test-site/',
			'remote_url' => 'https://api.themeisle.com/sites/tpc-test-site/',
		);
	}

	/**
	 * A catalogue site whose source is off the API host is not requested.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_site_source_outside_the_api_host_is_not_requested(): void {
		$import = $this->import_catalogue_site(
			array(
				'title'      => 'Test site',
				'url'        => 'http://169.254.169.254/latest/',
				'remote_url' => 'http://169.254.169.254/latest/',
			),
			'{}'
		);

		$this->assertSame( array(), $import['requests'] );
	}

	/**
	 * A content file off the API host is not requested.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_content_file_outside_the_api_host_is_not_requested(): void {
		$import = $this->import_catalogue_site(
			$this->api_site(),
			(string) wp_json_encode( array( 'content_file' => 'http://169.254.169.254/latest/export.xml' ) )
		);

		$this->assertSame( array( 'https://api.themeisle.com/sites/tpc-test-site/wp-json/ti-demo-data/data' ), $import['requests'] );
	}

	/**
	 * Site data answers that cannot be imported.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public function unusable_site_data(): array {
		return array(
			'not found'    => array( '{"content_file":"https://api.themeisle.com/sites/tpc-test-site/export.xml"}', 404 ),
			'not JSON'     => array( '<html>Maintenance</html>', 200 ),
			'not an array' => array( '"text"', 200 ),
		);
	}

	/**
	 * Site data that cannot be imported ends the command before the content file is requested.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @dataProvider unusable_site_data
	 *
	 * @param string $body The site data body.
	 * @param int    $code The site data status.
	 *
	 * @return void
	 */
	public function test_unusable_site_data_ends_the_command( string $body, int $code ): void {
		$import = $this->import_catalogue_site( $this->api_site(), $body, $code );

		$this->assertTrue( $import['ended'] );
		$this->assertSame( array( 'https://api.themeisle.com/sites/tpc-test-site/wp-json/ti-demo-data/data' ), $import['requests'] );
	}
}
