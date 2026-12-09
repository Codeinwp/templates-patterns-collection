<?php
/**
 * Serialized objects in imported data.
 *
 * @package templates-patterns-collection
 */

use TIOB\Importers\Content_Importer;
use TIOB\Main;
use TIOB\Rest_Server;

/**
 * Counts the objects of this class that unserialize() creates.
 */
class Unsafe_Import_Data_Test_Gadget {
	/**
	 * Number of objects created by unserialize().
	 *
	 * @var int
	 */
	public static $created = 0;

	/**
	 * Count the object.
	 */
	public function __wakeup(): void {
		self::$created++;
	}
}

/**
 * Counts the objects of this class that unserialize() creates from the custom (`C:`) format.
 */
class Unsafe_Import_Data_Test_Custom_Gadget implements Serializable {
	/**
	 * Number of objects created by unserialize().
	 *
	 * @var int
	 */
	public static $created = 0;

	/**
	 * @return string
	 */
	public function serialize(): string {
		return '';
	}

	/**
	 * @param string $data The serialized data.
	 */
	public function unserialize( $data ): void {
		self::$created++;
	}

	/**
	 * @return array{}
	 */
	public function __serialize(): array {
		return array();
	}

	/**
	 * @param array<mixed> $data The serialized data.
	 */
	public function __unserialize( array $data ): void {
		self::$created++;
	}
}

/**
 * Class Unsafe_Import_Data_Test
 */
class Unsafe_Import_Data_Test extends WP_UnitTestCase {
	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	public static $admin_id;

	/**
	 * Path of the generated WXR file.
	 *
	 * @var string
	 */
	private $wxr_path = '';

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
		if ( ! class_exists( 'WP_Importer' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-importer.php';
		}
		Unsafe_Import_Data_Test_Gadget::$created        = 0;
		Unsafe_Import_Data_Test_Custom_Gadget::$created = 0;
	}

	/**
	 * tearDown
	 */
	public function tearDown(): void {
		if ( $this->wxr_path !== '' && file_exists( $this->wxr_path ) ) {
			unlink( $this->wxr_path );
		}
		parent::tearDown();
	}

	/**
	 * Serialized array holding an object of the gadget class.
	 *
	 * @return string
	 */
	private function object_payload(): string {
		return serialize(
			array(
				'url'    => 'https://demosites.io/fixture-demo/about/',
				'gadget' => new Unsafe_Import_Data_Test_Gadget(),
			)
		);
	}

	/**
	 * Serialized array holding a custom-serialized object.
	 *
	 * @return string
	 */
	private function custom_payload(): string {
		$class = Unsafe_Import_Data_Test_Custom_Gadget::class;

		return 'a:1:{s:6:"gadget";C:' . strlen( $class ) . ':"' . $class . '":0:{}}';
	}

	/**
	 * Import a WXR file whose post meta and term meta hold the payload.
	 *
	 * @param string $payload Serialized meta value.
	 * @param string $classes Serialized menu item classes.
	 *
	 * @return WP_Error|null The import error, or null once imported.
	 */
	private function import_wxr( string $payload, string $classes = 'a:1:{i:0;s:4:"menu";}' ) {
		$xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wfw="http://wellformedweb.org/CommentAPI/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">
	<channel>
		<title>Fixture Demo</title>
		<link>https://demosites.io/fixture-demo</link>
		<wp:wxr_version>1.2</wp:wxr_version>
		<wp:base_site_url>https://demosites.io/</wp:base_site_url>
		<wp:base_blog_url>https://demosites.io/fixture-demo</wp:base_blog_url>
		<wp:term>
			<wp:term_id>3</wp:term_id>
			<wp:term_taxonomy>nav_menu</wp:term_taxonomy>
			<wp:term_slug><![CDATA[payload-menu]]></wp:term_slug>
			<wp:term_name><![CDATA[Payload Menu]]></wp:term_name>
		</wp:term>
		<wp:category>
			<wp:term_id>4</wp:term_id>
			<wp:category_nicename><![CDATA[payload-category]]></wp:category_nicename>
			<wp:category_parent><![CDATA[]]></wp:category_parent>
			<wp:cat_name><![CDATA[Payload Category]]></wp:cat_name>
			<wp:termmeta>
				<wp:meta_key><![CDATA[tpc_payload]]></wp:meta_key>
				<wp:meta_value><![CDATA[%PAYLOAD%]]></wp:meta_value>
			</wp:termmeta>
		</wp:category>
		<item>
			<title>Payload Page</title>
			<dc:creator><![CDATA[admin]]></dc:creator>
			<content:encoded><![CDATA[Page.]]></content:encoded>
			<excerpt:encoded><![CDATA[]]></excerpt:encoded>
			<wp:post_id>10</wp:post_id>
			<wp:post_date><![CDATA[2024-05-23 11:00:00]]></wp:post_date>
			<wp:post_name><![CDATA[payload-page]]></wp:post_name>
			<wp:status><![CDATA[publish]]></wp:status>
			<wp:post_parent>0</wp:post_parent>
			<wp:menu_order>0</wp:menu_order>
			<wp:post_type><![CDATA[page]]></wp:post_type>
			<wp:postmeta>
				<wp:meta_key><![CDATA[tpc_payload]]></wp:meta_key>
				<wp:meta_value><![CDATA[%PAYLOAD%]]></wp:meta_value>
			</wp:postmeta>
		</item>
		<item>
			<title>Payload Link</title>
			<dc:creator><![CDATA[admin]]></dc:creator>
			<content:encoded><![CDATA[ ]]></content:encoded>
			<excerpt:encoded><![CDATA[]]></excerpt:encoded>
			<wp:post_id>100</wp:post_id>
			<wp:post_date><![CDATA[2024-05-23 11:02:00]]></wp:post_date>
			<wp:post_name><![CDATA[100]]></wp:post_name>
			<wp:status><![CDATA[publish]]></wp:status>
			<wp:post_parent>0</wp:post_parent>
			<wp:menu_order>1</wp:menu_order>
			<wp:post_type><![CDATA[nav_menu_item]]></wp:post_type>
			<category domain="nav_menu" nicename="payload-menu"><![CDATA[Payload Menu]]></category>
			<wp:postmeta>
				<wp:meta_key><![CDATA[_menu_item_type]]></wp:meta_key>
				<wp:meta_value><![CDATA[custom]]></wp:meta_value>
			</wp:postmeta>
			<wp:postmeta>
				<wp:meta_key><![CDATA[_menu_item_menu_item_parent]]></wp:meta_key>
				<wp:meta_value><![CDATA[0]]></wp:meta_value>
			</wp:postmeta>
			<wp:postmeta>
				<wp:meta_key><![CDATA[_menu_item_object_id]]></wp:meta_key>
				<wp:meta_value><![CDATA[100]]></wp:meta_value>
			</wp:postmeta>
			<wp:postmeta>
				<wp:meta_key><![CDATA[_menu_item_object]]></wp:meta_key>
				<wp:meta_value><![CDATA[custom]]></wp:meta_value>
			</wp:postmeta>
			<wp:postmeta>
				<wp:meta_key><![CDATA[_menu_item_url]]></wp:meta_key>
				<wp:meta_value><![CDATA[https://example.org/]]></wp:meta_value>
			</wp:postmeta>
			<wp:postmeta>
				<wp:meta_key><![CDATA[_menu_item_target]]></wp:meta_key>
				<wp:meta_value><![CDATA[]]></wp:meta_value>
			</wp:postmeta>
			<wp:postmeta>
				<wp:meta_key><![CDATA[_menu_item_xfn]]></wp:meta_key>
				<wp:meta_value><![CDATA[]]></wp:meta_value>
			</wp:postmeta>
			<wp:postmeta>
				<wp:meta_key><![CDATA[_menu_item_classes]]></wp:meta_key>
				<wp:meta_value><![CDATA[%CLASSES%]]></wp:meta_value>
			</wp:postmeta>
		</item>
	</channel>
</rss>
XML;

		$this->wxr_path = wp_tempnam( 'tpc-payload.xml' );
		file_put_contents( $this->wxr_path, str_replace( array( '%PAYLOAD%', '%CLASSES%' ), array( $payload, $classes ), $xml ) );

		$importer = new Content_Importer();

		return $importer->import_file( $this->wxr_path, array( 'demoSlug' => 'fixture-demo' ), 'gutenberg' );
	}

	/**
	 * The ID of the imported page.
	 *
	 * @return int
	 */
	private function imported_page_id(): int {
		$pages = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => 'any',
				'title'       => 'Payload Page',
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 1, $pages );

		return (int) $pages[0];
	}

	/**
	 * Run a REST importer route with an administrator request.
	 *
	 * @param string               $method Rest_Server method.
	 * @param array<string, mixed> $body   Request body.
	 */
	private function run_route( string $method, array $body ): void {
		Main::instance();
		$rest_api = new Rest_Server();
		$request  = new WP_REST_Request();
		$request->set_header( 'content-type', 'application/json' );
		$request->set_method( 'POST' );
		$request->set_body( wp_json_encode( $body ) );
		$rest_api->$method( $request );
	}

	/**
	 * Objects in imported post and term meta are kept as plain data, and are not created when the meta is read back.
	 */
	public function test_imported_meta_objects_become_plain_data(): void {
		$this->assertNotWPError( $this->import_wxr( $this->object_payload() ) );

		$post_meta = get_post_meta( $this->imported_page_id(), 'tpc_payload', true );
		$term      = get_term_by( 'slug', 'payload-category', 'category' );
		$term_meta = get_term_meta( $term->term_id, 'tpc_payload', true );

		$this->assertSame( 0, Unsafe_Import_Data_Test_Gadget::$created );
		$this->assertInstanceOf( stdClass::class, $post_meta['gadget'] );
		$this->assertInstanceOf( stdClass::class, $term_meta['gadget'] );
		$this->assertStringEndsWith( '/about/', $post_meta['url'] );
	}

	/**
	 * Imported meta holding a custom-serialized object is not stored as that object.
	 */
	public function test_imported_custom_serialized_objects_are_refused(): void {
		$this->assertNotWPError( $this->import_wxr( $this->custom_payload() ) );

		$post_meta = get_post_meta( $this->imported_page_id(), 'tpc_payload', true );
		$term      = get_term_by( 'slug', 'payload-category', 'category' );
		get_term_meta( $term->term_id, 'tpc_payload', true );

		$this->assertSame( 0, Unsafe_Import_Data_Test_Custom_Gadget::$created );
		$this->assertFalse( is_array( $post_meta ) );
	}

	/**
	 * Objects in imported menu item classes are not created.
	 */
	public function test_imported_menu_item_class_objects_are_not_created(): void {
		try {
			$this->import_wxr( 'a:0:{}', $this->object_payload() );
		} catch ( Error $error ) {
			// Menu item classes are joined into a string, which no object survives.
			$this->assertStringContainsString( 'could not be converted to string', $error->getMessage() );
		}

		$this->assertSame( 0, Unsafe_Import_Data_Test_Gadget::$created );
	}

	/**
	 * Serialized objects in the theme mods and options of the customizer import are not created.
	 */
	public function test_theme_mods_import_does_not_create_objects(): void {
		$this->run_route(
			'run_theme_mods_importer',
			array(
				'source_url' => 'https://demosites.io/fixture-demo',
				'theme_mods' => array( 'tpc_payload_mod' => $this->object_payload() ),
				'wp_options' => array( 'tpc_payload_option' => $this->object_payload() ),
			)
		);

		get_theme_mod( 'tpc_payload_mod' );
		get_option( 'tpc_payload_option' );

		$this->assertSame( 0, Unsafe_Import_Data_Test_Gadget::$created );
	}

	/**
	 * Serialized objects in imported widget settings are not created.
	 */
	public function test_widgets_import_does_not_create_objects(): void {
		$this->run_route(
			'run_widgets_importer',
			array(
				'source_url' => 'https://demosites.io/fixture-demo',
				'widgets'    => array(
					'sidebar-1' => array(
						'search-2' => array( 'title' => $this->object_payload() ),
					),
				),
			)
		);

		$this->assertSame( 0, Unsafe_Import_Data_Test_Gadget::$created );
	}
}
