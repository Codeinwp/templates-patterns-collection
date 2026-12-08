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
	 *
	 * @return list<string> The requested URLs.
	 */
	private function import_catalogue_site( array $site, string $site_json ): array {
		require_once __DIR__ . '/fixtures/wp-cli-stub.php';
		add_theme_support( 'themeisle-demo-import', array( 'remote' => array( 'gutenberg' => array( 'tpc-test-site' => $site ) ) ) );

		$requests = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, array $args, string $url ) use ( &$requests, $site_json ) {
				$requests[] = $url;
				if ( strpos( $url, 'https://api.themeisle.com/sites/tpc-test-site/wp-json/ti-demo-data/data' ) === 0 ) {
					return array(
						'headers'  => array(),
						'body'     => $site_json,
						'response' => array(
							'code'    => 200,
							'message' => 'OK',
						),
						'cookies'  => array(),
					);
				}

				return new WP_Error( 'http_request_failed', 'Blocked in tests.' );
			},
			5,
			3
		);

		try {
			( new WP_Cli() )->import( array( 'tpc-test-site' ), array() );
		} catch ( WP_CLI_Stub_Error $e ) {
			// The command ended with an error.
		}

		return $requests;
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
		$requests = $this->import_catalogue_site(
			array(
				'title'      => 'Test site',
				'url'        => 'http://169.254.169.254/latest/',
				'remote_url' => 'http://169.254.169.254/latest/',
			),
			'{}'
		);

		$this->assertSame( array(), $requests );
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
		$requests = $this->import_catalogue_site(
			array(
				'title'      => 'Test site',
				'url'        => 'https://api.themeisle.com/sites/tpc-test-site/',
				'remote_url' => 'https://api.themeisle.com/sites/tpc-test-site/',
			),
			(string) wp_json_encode( array( 'content_file' => 'http://169.254.169.254/latest/export.xml' ) )
		);

		$this->assertSame( array( 'https://api.themeisle.com/sites/tpc-test-site/wp-json/ti-demo-data/data' ), $requests );
	}
}
