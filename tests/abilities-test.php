<?php
/**
 * Starter sites abilities tests.
 *
 * @package templates-patterns-collection
 */

use TIOB\Abilities\Starter_Sites;
use TIOB\Admin;

/**
 * Test the starter sites abilities.
 */
class Abilities_Test extends WP_UnitTestCase {
	/**
	 * @var Starter_Sites
	 */
	private $abilities;

	public function set_up(): void {
		parent::set_up();
		$this->abilities = new Starter_Sites();
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * The abilities grant what the starter sites screen grants, no more.
	 *
	 * @covers \TIOB\Abilities\Starter_Sites::check_permission
	 */
	public function test_permission_matches_the_starter_sites_screen() {
		$capability = Admin::get_starter_sites_capability();
		$this->assertContains( $capability, array( 'install_plugins', 'activate_plugins' ) );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$this->assertTrue( current_user_can( $capability ) );
		$this->assertTrue( $this->abilities->check_permission() );

		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );
		$this->assertFalse( $this->abilities->check_permission() );
	}

	/**
	 * A user who can manage options but cannot open the starter sites
	 * screen (a multisite site administrator, for instance) is denied.
	 *
	 * @covers \TIOB\Abilities\Starter_Sites::check_permission
	 */
	public function test_manage_options_alone_is_denied() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user    = get_user_by( 'id', $user_id );
		$user->add_cap( 'install_plugins', false );
		$user->add_cap( 'activate_plugins', false );
		wp_set_current_user( $user_id );

		$this->assertTrue( current_user_can( 'manage_options' ) );
		$this->assertFalse( current_user_can( 'install_plugins' ) );
		$this->assertFalse( current_user_can( 'activate_plugins' ) );

		$this->assertFalse( $this->abilities->check_permission() );
	}

	/**
	 * The screen capability alone is not enough either: the product's own
	 * import and cleanup routes require `manage_options`.
	 *
	 * @covers \TIOB\Abilities\Starter_Sites::check_permission
	 */
	public function test_the_screen_capability_without_manage_options_is_denied() {
		add_role(
			'tiob_installer',
			'Installer',
			array(
				'read'             => true,
				'install_plugins'  => true,
				'activate_plugins' => true,
			)
		);
		$user_id = self::factory()->user->create( array( 'role' => 'tiob_installer' ) );
		wp_set_current_user( $user_id );

		$this->assertTrue( current_user_can( Admin::get_starter_sites_capability() ) );
		$this->assertFalse( current_user_can( 'manage_options' ) );
		$this->assertFalse( $this->abilities->check_permission() );

		remove_role( 'tiob_installer' );
	}

	/**
	 * Run the import ability for a catalogue holding one site, recording every outgoing request.
	 *
	 * @param array<string, string> $site The catalogue entry.
	 *
	 * @return array{result: mixed, requests: list<array{url: string, args: array<string, mixed>}>}
	 */
	private function import_catalogue_site( array $site ): array {
		$previous = get_theme_support( 'themeisle-demo-import' );
		add_theme_support( 'themeisle-demo-import', array( 'remote' => array( 'gutenberg' => array( 'tpc-test-site' => $site ) ) ) );

		$requests = array();
		$recorder = function ( $preempt, array $args, string $url ) use ( &$requests ): WP_Error {
			$requests[] = array(
				'url'  => $url,
				'args' => $args,
			);

			return new WP_Error( 'http_request_failed', 'Blocked in tests.' );
		};
		add_filter( 'pre_http_request', $recorder, 5, 3 );

		$result = $this->abilities->import_site( array( 'slug' => 'tpc-test-site' ) );

		remove_filter( 'pre_http_request', $recorder, 5 );
		remove_theme_support( 'themeisle-demo-import' );
		if ( is_array( $previous ) ) {
			add_theme_support( 'themeisle-demo-import', ...$previous );
		}

		return array(
			'result'   => $result,
			'requests' => $requests,
		);
	}

	/**
	 * Catalogue sources off the starter sites API host.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function foreign_site_sources(): array {
		return array(
			'metadata address' => array( 'http://169.254.169.254/latest/' ),
			'loopback address' => array( 'http://127.0.0.1/' ),
			'other host'       => array( 'https://example.org/' ),
		);
	}

	/**
	 * A catalogue site whose source is off the API host is not requested.
	 *
	 * @dataProvider foreign_site_sources
	 * @covers \TIOB\Abilities\Starter_Sites::import_site
	 *
	 * @param string $source The site source URL.
	 *
	 * @return void
	 */
	public function test_site_source_outside_the_api_host_is_not_requested( string $source ): void {
		$import = $this->import_catalogue_site(
			array(
				'title'      => 'Test site',
				'remote_url' => $source,
			)
		);

		$this->assertSame( array(), $import['requests'] );
		$this->assertWPError( $import['result'] );
	}

	/**
	 * The site data is requested from the API host without following redirects or reaching private addresses.
	 *
	 * @covers \TIOB\Abilities\Starter_Sites::import_site
	 *
	 * @return void
	 */
	public function test_site_data_request_refuses_redirects_and_unsafe_addresses(): void {
		$import = $this->import_catalogue_site(
			array(
				'title'      => 'Test site',
				'remote_url' => 'https://api.themeisle.com/sites/tpc-test-site/',
			)
		);

		$this->assertCount( 1, $import['requests'] );
		$this->assertStringStartsWith( 'https://api.themeisle.com/sites/tpc-test-site/wp-json/ti-demo-data/data', $import['requests'][0]['url'] );
		$this->assertSame( 0, $import['requests'][0]['args']['redirection'] );
		$this->assertTrue( $import['requests'][0]['args']['reject_unsafe_urls'] );
	}
}
