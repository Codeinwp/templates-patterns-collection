<?php
/**
 * Zelle front page migration tests.
 *
 * @package templates-patterns-collection
 */

use TIOB\Importers\Zelle_Importer;
use TIOB\Rest_Server;

require_once dirname( __FILE__ ) . '/../includes/Importers/Zelle_Importer.php';
require_once __DIR__ . '/fixtures/registered-address-pin.php';
require_once __DIR__ . '/fixtures/redirecting-server.php';

/**
 * Stands in for Elementor's local template source.
 *
 * Elementor is not loaded when this suite starts, and a test that runs later
 * activates the real one, so the importer's Elementor dependency is replaced
 * wholesale rather than stubbed into the \Elementor namespace.
 */
class Zelle_Fake_Elementor_Source {
	/**
	 * Value import_template() hands back.
	 *
	 * @var mixed
	 */
	public $result = array();

	/**
	 * Import local template.
	 *
	 * @param string $name File name.
	 * @param string $path File path.
	 *
	 * @return \WP_Error|array
	 */
	/**
	 * Template payload the importer handed to Elementor.
	 *
	 * @var array|null
	 */
	public $imported;

	/**
	 * Image URLs to download the way Elementor's image import does.
	 *
	 * @var list<string>
	 */
	public $image_urls = array();

	/**
	 * Responses to the image downloads, keyed by URL.
	 *
	 * @var array<string, array<string, mixed>|WP_Error>
	 */
	public $downloads = array();

	public function import_template( $name, $path ) {
		$this->imported = json_decode( file_get_contents( $path ), true );
		foreach ( $this->image_urls as $url ) {
			$this->downloads[ $url ] = wp_safe_remote_get( $url, array( 'timeout' => 1 ) );
		}

		return $this->result;
	}
}

/**
 * Zelle importer with a controllable Elementor source.
 */
class Testable_Zelle_Importer extends Zelle_Importer {
	/**
	 * @var Zelle_Fake_Elementor_Source
	 */
	public $source;

	protected function get_elementor_source() {
		return $this->source;
	}
}

/**
 * Test the Zelle front page migration.
 */
class Zelle_Import_Test extends WP_UnitTestCase {
	use Registered_Address_Pin;
	use Redirecting_Server;

	/**
	 * @var string
	 */
	private $template_path;

	/**
	 * @var Zelle_Fake_Elementor_Source
	 */
	private $source;

	public function set_up() {
		parent::set_up();

		// insert_page() queries this post type; it belongs to Elementor, which is not active here.
		register_post_type( 'elementor_library', array( 'public' => false ) );

		set_theme_mod( 'ti_prev_theme', 'zelle' );
		update_option( 'theme_mods_zelle', $this->get_theme_mods() );

		$this->template_path = get_temp_dir() . 'tiob-zelle-511.json';
		$this->write_template( $this->get_template_data() );
	}

	public function tear_down() {
		$this->stop_server();
		if ( file_exists( $this->template_path ) ) {
			unlink( $this->template_path );
		}
		if ( file_exists( self::sibling_template() ) ) {
			unlink( self::sibling_template() );
			rmdir( dirname( self::sibling_template() ) );
		}

		$uploads = wp_upload_dir();
		if ( file_exists( $uploads['basedir'] . '/zelle.json' ) ) {
			unlink( $uploads['basedir'] . '/zelle.json' );
		}

		delete_option( 'theme_mods_zelle' );
		remove_theme_mod( 'ti_prev_theme' );
		remove_theme_mod( 'zelle_frontpage_was_imported' );
		remove_theme_mod( 'ti_content_imported' );
		delete_option( 'page_on_front' );
		delete_option( 'show_on_front' );

		unregister_post_type( 'elementor_library' );

		parent::tear_down();
	}

	/**
	 * Run the migration with a controlled Elementor result.
	 *
	 * @param mixed        $import_result What Elementor hands back.
	 * @param list<string> $image_urls    Image URLs Elementor downloads.
	 *
	 * @return bool|int|WP_Error
	 */
	private function migrate( $import_result = array(), array $image_urls = array() ) {
		$importer                     = new Testable_Zelle_Importer();
		$importer->source             = new Zelle_Fake_Elementor_Source();
		$importer->source->result     = $import_result;
		$importer->source->image_urls = $image_urls;

		$this->source = $importer->source;

		return $importer->import_zelle_frontpage( $this->template_path, 'zelle' );
	}

	/**
	 * Sections the last migration actually handed to Elementor.
	 *
	 * @return int
	 */
	private function imported_section_count() {
		return count( $this->source->imported['content'] );
	}

	/**
	 * @param mixed $data Template payload.
	 */
	private function write_template( $data ) {
		file_put_contents( $this->template_path, wp_json_encode( $data ) );
	}

	/**
	 * Theme mods that send every mappable section down its early-return branch,
	 * so the fixture only has to satisfy the ribbon section.
	 *
	 * @return array
	 */
	private function get_theme_mods() {
		return array(
			'zerif_bigtitle_show'     => 1,
			'zerif_ourfocus_show'     => 1,
			'zerif_aboutus_show'      => 1,
			'zerif_ourteam_show'      => 1,
			'zerif_testimonials_show' => 1,
			'zerif_contactus_show'    => 1,
		);
	}

	/**
	 * A minimal Zelle template: ten sections, with the nesting map_ribbon_section() reads unguarded.
	 *
	 * @return array
	 */
	private function get_template_data() {
		$content = array_fill( 0, Zelle_Importer::SECTION_COUNT, self::section() );

		$content[6]['elements'][] = self::section()['elements'][0];

		return array(
			'title'   => 'Zelle Frontpage',
			'type'    => 'not-supported',
			'content' => $content,
		);
	}

	/**
	 * One section shaped the way migration/zelle/zelle.json shapes every section:
	 * deep enough for every nested read the mapping methods perform.
	 *
	 * @return array
	 */
	private static function section() {
		$leaf = array( 'settings' => array() );
		$mid  = array(
			'settings' => array(),
			'elements' => array( $leaf, $leaf, $leaf ),
		);
		$child = array(
			'settings' => array(),
			'elements' => array( $mid, $mid, $mid ),
		);

		return array(
			'settings' => array(),
			'elements' => array(
				array(
					'settings' => array(),
					'elements' => array( $child, $child, $child ),
				),
			),
		);
	}

	/**
	 * A WP_Error from Elementor must come back as a handled failure, not a fatal.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 */
	public function test_elementor_import_error_returns_handled_failure() {
		$result = $this->migrate( new WP_Error( 'invalid_template_type', 'Invalid template type.' ) );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertEquals( 'ti__ob_zelle_err_4', $result->get_error_code() );
		$this->assertEquals( 'Invalid template type.', $result->get_error_message() );
		$this->assertFalse( get_theme_mod( 'zelle_frontpage_was_imported', false ) );
	}

	/**
	 * An empty import result keeps its existing error code.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 */
	public function test_empty_import_result_returns_error_code() {
		$result = $this->migrate( array() );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertEquals( 'ti__ob_zelle_err_4', $result->get_error_code() );
	}

	/**
	 * An array of the wrong shape is a handled failure too, not a fatal.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 */
	public function test_import_result_without_template_id_returns_error_code() {
		$result = $this->migrate( array( array( 'source' => 'local' ) ) );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertEquals( 'ti__ob_zelle_err_4', $result->get_error_code() );
	}

	/**
	 * The temporary zelle.json is removed on the failure path, not just on success.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 */
	public function test_temporary_file_is_cleaned_up_on_failure() {
		$this->migrate( new WP_Error( 'file_error', 'Invalid File' ) );

		$uploads = wp_upload_dir();
		$this->assertFileDoesNotExist( $uploads['basedir'] . '/zelle.json' );
	}

	/**
	 * A well formed import still creates the front page.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 */
	public function test_successful_import_sets_front_page() {
		$template_id = self::factory()->post->create(
			array(
				'post_type'    => 'elementor_library',
				'post_status'  => 'publish',
				'post_title'   => 'Zelle Frontpage',
				'post_content' => '',
			)
		);

		$page_id = $this->migrate( array( array( 'template_id' => $template_id ) ) );

		$this->assertIsInt( $page_id );
		$this->assertGreaterThan( 0, $page_id );
		$this->assertEquals( 'page', get_post_type( $page_id ) );
		$this->assertEquals( $page_id, get_option( 'page_on_front' ) );
		$this->assertEquals( 'page', get_option( 'show_on_front' ) );
		$this->assertEquals( 'yes', get_theme_mod( 'zelle_frontpage_was_imported' ) );
		$this->assertEquals( 'yes', get_theme_mod( 'ti_content_imported' ) );
	}

	/**
	 * Templates with nothing usable left are still reported.
	 *
	 * @dataProvider unusable_template_provider
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @param mixed $data Template payload.
	 */
	public function test_unusable_template_returns_error_code( $data ) {
		$this->write_template( $data );

		$result = $this->migrate( array( array( 'template_id' => 1 ) ) );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertEquals( 'ti__ob_zelle_err_3', $result->get_error_code() );
	}

	/**
	 * @return array
	 */
	public function unusable_template_provider() {
		return array(
			'no content key'          => array( array( 'title' => 'Zelle Frontpage' ) ),
			'content is not an array' => array( array( 'content' => 'nope' ) ),
			'content is empty'        => array( array( 'content' => array() ) ),
			'sections are empty'      => array( array( 'content' => array_fill( 0, Zelle_Importer::SECTION_COUNT, array() ) ) ),
			'sections lack nesting'   => array(
				array(
					'content' => array_fill(
						0,
						Zelle_Importer::SECTION_COUNT,
						array(
							'settings' => array(),
							'elements' => array(),
						)
					),
				),
			),
			'section is not an array' => array( array( 'content' => array_fill( 0, Zelle_Importer::SECTION_COUNT, 'nope' ) ) ),
		);
	}

	/**
	 * A section the mapping methods cannot index is skipped on its own; the rest still imports.
	 *
	 * @dataProvider unmappable_section_provider
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @param int   $broken   Section to damage.
	 * @param mixed $value    What to replace it with.
	 * @param int   $expected Sections that should survive the import.
	 */
	public function test_unmappable_section_is_skipped( $broken, $value, $expected ) {
		$data                       = $this->get_template_data();
		$data['content'][ $broken ] = $value;
		$this->write_template( $data );

		$template_id = self::factory()->post->create(
			array(
				'post_type'   => 'elementor_library',
				'post_status' => 'publish',
			)
		);

		$page_id = $this->migrate( array( array( 'template_id' => $template_id ) ) );

		$this->assertIsInt( $page_id, 'the import should still succeed' );
		$this->assertEquals( $expected, $this->imported_section_count() );
	}

	/**
	 * Under get_theme_mods() the mappers for sections 0, 1, 3, 4, 5 and 7 unset their own section,
	 * so an undamaged import hands Elementor three sections: 2, 6 and 8. Damaging one of the six
	 * that are dropped anyway leaves the count alone — there the assertion that matters is that
	 * the import still succeeds instead of warning or fataling.
	 *
	 * @return array
	 */
	public function unmappable_section_provider() {
		$shallow = array(
			'settings' => array(),
			'elements' => array(),
		);

		return array(
			'bigtitle not an array'   => array( 0, 'nope', 3 ),
			'our focus lacks nesting' => array( 1, $shallow, 3 ),
			'about us lacks nesting'  => array( 3, $shallow, 3 ),
			'latest news is scalar'   => array( 7, 'nope', 3 ),
			'contact lacks nesting'   => array( 8, $shallow, 2 ),
			// map_ribbon_section() owns 2 and 6; only the damaged one is dropped, and its
			// partner survives unmapped because the method cannot run for either.
			'ribbon lacks nesting'    => array( 2, $shallow, 2 ),
			'right ribbon is scalar'  => array( 6, 'nope', 2 ),
		);
	}

	/**
	 * A scalar settings value anywhere in a section skips that section rather than fataling.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 */
	public function test_scalar_settings_skips_only_that_section() {
		// Section 2 is mapped unconditionally, so this is a settings value the mapper would assign into.
		$data = $this->get_template_data();
		$data['content'][2]['elements'][0]['elements'][0]['settings'] = 'scalar';
		$this->write_template( $data );

		$template_id = self::factory()->post->create(
			array(
				'post_type'   => 'elementor_library',
				'post_status' => 'publish',
			)
		);

		$page_id = $this->migrate( array( array( 'template_id' => $template_id ) ) );

		$this->assertIsInt( $page_id );
		$this->assertEquals( 2, $this->imported_section_count() );
	}

	/**
	 * An unreadable template file is reported before its content is dereferenced.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 */
	public function test_unreadable_template_returns_error_code() {
		$importer         = new Testable_Zelle_Importer();
		$importer->source = new Zelle_Fake_Elementor_Source();

		$result = $importer->import_zelle_frontpage( get_temp_dir() . 'tiob-zelle-511-missing.json', 'zelle' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertEquals( 'ti__ob_zelle_err_3', $result->get_error_code() );
	}

	/**
	 * Run the migration through the REST endpoint.
	 *
	 * @param string $template The template path the request sends.
	 *
	 * @return WP_REST_Response
	 */
	private function migrate_through_rest( string $template ): WP_REST_Response {
		$request = new WP_REST_Request();
		$request->set_header( 'content-type', 'application/json' );
		$request->set_method( 'POST' );
		$request->set_body(
			wp_json_encode(
				array(
					'template'      => $template,
					'template_name' => 'Zelle Frontpage',
				)
			)
		);

		$rest_api = new Rest_Server();

		return $rest_api->run_front_page_migration( $request );
	}

	/**
	 * The REST layer turns the importer's failure into a handled response.
	 *
	 * @covers \TIOB\Rest_Server::run_front_page_migration
	 */
	public function test_rest_endpoint_reports_failure_without_fatal() {
		unlink( $this->template_path );
		$this->template_path = TIOB_PATH . 'migration/zelle/tiob-zelle-rest-test.json';
		$this->write_template( array( 'title' => 'Zelle Frontpage' ) );

		$response = $this->migrate_through_rest( $this->template_path );

		$this->assertInstanceOf( 'WP_REST_Response', $response );
		$this->assertEquals( 200, $response->get_status() );
		$this->assertFalse( $response->get_data()['success'] );
		$this->assertEquals( 'ti__ob_zelle_err_3', $response->get_data()['data'] );
	}

	/**
	 * Template paths outside the plugin's migration folder.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function foreign_template_paths(): array {
		return array(
			'temporary file' => array( get_temp_dir() . 'tiob-zelle-511.json' ),
			'path traversal' => array( TIOB_PATH . 'migration/zelle/../../tests/fixtures/data.json' ),
			'missing file'   => array( TIOB_PATH . 'migration/zelle/missing.json' ),
			'not JSON'       => array( TIOB_PATH . 'migration/zelle/zelle.png' ),
			'sibling folder' => array( self::sibling_template() ),
		);
	}

	/**
	 * A template in a folder whose name starts like the migration folder's.
	 *
	 * @return string
	 */
	private static function sibling_template(): string {
		return TIOB_PATH . 'migration-x/a.json';
	}

	/**
	 * The REST endpoint reads no template outside the plugin's migration folder.
	 *
	 * @dataProvider foreign_template_paths
	 * @covers \TIOB\Rest_Server::run_front_page_migration
	 *
	 * @param string $template The template path the request sends.
	 *
	 * @return void
	 */
	public function test_rest_endpoint_refuses_templates_outside_the_migration_folder( string $template ): void {
		file_put_contents( $this->template_path, '{}' );
		wp_mkdir_p( dirname( self::sibling_template() ) );
		file_put_contents( self::sibling_template(), '{}' );

		$response = $this->migrate_through_rest( $template );

		$this->assertSame(
			array(
				'data'    => 'ti__ob_rest_err_5',
				'success' => false,
			),
			$response->get_data()
		);
	}

	/**
	 * Run the migration while recording the requests that reach a transport, which are stopped there unless sent to the given host.
	 *
	 * @param list<string> $image_urls Image URLs Elementor downloads.
	 * @param string       $sent_host  A host whose requests are sent on.
	 *
	 * @return list<array{url: string, follow_redirects: bool, pin: TIOB\Importers\Helpers\Address_Pin|null}>
	 */
	private function migrate_recording_requests( array $image_urls, string $sent_host = '' ): array {
		$requests = array();
		$recorder = $this->record_transport_requests( $requests, $sent_host );

		$this->migrate( array(), $image_urls );

		remove_action( 'requests-requests.before_request', $recorder, 10 );

		return $requests;
	}

	/**
	 * Image hosts that are not public addresses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function non_public_image_urls(): array {
		return array(
			'link-local metadata address' => array( 'http://169.254.169.254/latest/image.jpg' ),
			'shared address space'        => array( 'http://100.100.100.200/latest/image.jpg' ),
			'private address'             => array( 'http://10.0.0.1/image.jpg' ),
			'name of a loopback address'  => array( 'http://localhost/image.jpg' ),
		);
	}

	/**
	 * A migration image on a host that is not a public address is not requested.
	 *
	 * @dataProvider non_public_image_urls
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @param string $url The image URL.
	 *
	 * @return void
	 */
	public function test_migration_image_on_a_non_public_address_is_not_requested( string $url ): void {
		$requests = $this->migrate_recording_requests( array( $url ) );

		$this->assertSame( array(), $requests );
		$this->assertSame( 'import_file_error', $this->source->downloads[ $url ]->get_error_code() );
	}

	/**
	 * A migration image on a host name is pinned to the checked address.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @return void
	 */
	public function test_migration_image_is_pinned_to_the_checked_address(): void {
		$this->require_dns();

		// A host whose addresses are fixed, unlike a CDN host's.
		$requests = $this->migrate_recording_requests( array( 'http://dns.google/image.jpg' ) );

		$this->assertCount( 1, $requests );
		$this->assertTrue( $requests[0]['follow_redirects'] );
		$this->assertInstanceOf( TIOB\Importers\Helpers\Address_Pin::class, $requests[0]['pin'] );
		$this->assertContains( $requests[0]['pin']->get_resolve_entry(), array( 'dns.google:80:8.8.8.8', 'dns.google:80:8.8.4.4' ) );
	}

	/**
	 * A migration image that the site's own host redirects within itself is downloaded.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @return void
	 */
	public function test_migration_image_redirected_on_the_own_host_is_downloaded(): void {
		$url = $this->start_server() . '/to-own.jpg';

		$requests = $this->migrate_recording_requests( array( $url ), '127.0.0.1' );

		$this->assertCount( 2, $requests );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $this->source->downloads[ $url ] ) );
		$this->assertSame( 'GIF89a', substr( wp_remote_retrieve_body( $this->source->downloads[ $url ] ), 0, 6 ) );
	}

	/**
	 * Redirects of an image to hosts that are not public addresses.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function non_public_redirects(): array {
		return array(
			'link-local metadata address' => array( '/to-metadata.jpg' ),
			'shared address space'        => array( '/to-shared.jpg' ),
		);
	}

	/**
	 * A migration image redirected to a host that is not a public address is not requested there, even where WordPress allows the host.
	 *
	 * @dataProvider non_public_redirects
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @param string $path The path the server redirects.
	 *
	 * @return void
	 */
	public function test_migration_image_redirect_to_a_non_public_address_is_not_followed( string $path ): void {
		$url = $this->start_server() . $path;
		// Older WordPress releases allow these ranges, as a site may through this filter.
		add_filter( 'http_request_host_is_external', '__return_true' );

		$requests = $this->migrate_recording_requests( array( $url ), '127.0.0.1' );

		remove_filter( 'http_request_host_is_external', '__return_true' );
		$this->assertCount( 1, $requests );
		$this->assertSame( 'Remote server address is not public', $this->source->downloads[ $url ]->get_error_message() );
	}

	/**
	 * A migration image redirected to a host name is pinned to the address checked for that host.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @return void
	 */
	public function test_migration_image_redirect_is_pinned_to_the_checked_address(): void {
		$this->require_dns();
		$url = $this->start_server() . '/to-dns.jpg';

		$requests = $this->migrate_recording_requests( array( $url ), '127.0.0.1' );

		$this->assertCount( 2, $requests );
		$this->assertNull( $requests[0]['pin'] );
		$this->assertSame( 'http://dns.google/image.jpg', $requests[1]['url'] );
		$this->assertInstanceOf( TIOB\Importers\Helpers\Address_Pin::class, $requests[1]['pin'] );
		$this->assertContains( $requests[1]['pin']->get_resolve_entry(), array( 'dns.google:80:8.8.8.8', 'dns.google:80:8.8.4.4' ) );
	}

	/**
	 * A migration image on the site's own host is requested without a pin, as wp_safe_remote_get() trusts that host.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @return void
	 */
	public function test_migration_image_on_the_own_host_is_requested(): void {
		$url = home_url( '/wp-content/uploads/image.jpg' );

		$requests = $this->migrate_recording_requests( array( $url ) );

		$this->assertCount( 1, $requests );
		$this->assertSame( $url, $requests[0]['url'] );
		$this->assertNull( $requests[0]['pin'] );
	}

	/**
	 * Requests and redirects sent after the migration are not pinned.
	 *
	 * @covers \TIOB\Importers\Zelle_Importer::import_zelle_frontpage
	 *
	 * @return void
	 */
	public function test_requests_after_the_migration_are_not_pinned(): void {
		$this->migrate_recording_requests( array( 'http://10.0.0.1/image.jpg' ) );

		$this->assertFalse( apply_filters( 'pre_http_request', false, array(), 'http://10.0.0.1/image.jpg' ) );
		$this->assertFalse( has_action( 'requests-requests.before_redirect' ) );
	}
}
