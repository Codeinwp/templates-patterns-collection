<?php
/**
 * Imported attachment download tests.
 *
 * @package templates-patterns-collection
 */

use TIOB\Importers\Content_Importer;
use TIOB\Importers\Helpers\Address_Pin;

/**
 * Class Attachment_Download_Test
 */
class Attachment_Download_Test extends WP_UnitTestCase {
	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	public static $admin_id;

	/**
	 * Path of the WXR file the test imports.
	 *
	 * @var string
	 */
	private $wxr_path = '';

	/**
	 * Every outgoing request, as URL, arguments and the address pin registered while it was sent.
	 *
	 * @var list<array{url: string, args: array<string, mixed>, pin: Address_Pin|null}>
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
		if ( ! class_exists( 'WP_Importer' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-importer.php';
		}
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'record_request' ), 10, 3 );
	}

	/**
	 * tearDown
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'record_request' ), 10 );
		if ( $this->wxr_path !== '' && file_exists( $this->wxr_path ) ) {
			unlink( $this->wxr_path );
		}
		parent::tearDown();
	}

	/**
	 * Record a request and fail it.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt The preempted response.
	 * @param array<string, mixed>                $args    The request arguments.
	 * @param string                              $url     The request URL.
	 *
	 * @return WP_Error
	 */
	public function record_request( $preempt, array $args, string $url ): WP_Error {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
			'pin'  => $this->registered_pin(),
		);

		return new WP_Error( 'http_request_failed', 'Blocked in tests.' );
	}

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

	/**
	 * Import a WXR file holding one attachment.
	 *
	 * @param string $attachment_url The attachment URL.
	 * @param string $guid           The attachment GUID.
	 * @param string $base_url       The export's site URL.
	 *
	 * @return void
	 */
	private function import_attachment( string $attachment_url, string $guid = '', string $base_url = 'https://demosites.io/' ): void {
		$xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:wfw="http://wellformedweb.org/CommentAPI/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">
	<channel>
		<title>Fixture Demo</title>
		<link>https://demosites.io/fixture-demo</link>
		<wp:wxr_version>1.2</wp:wxr_version>
		<wp:base_site_url>%BASE%</wp:base_site_url>
		<wp:base_blog_url>https://demosites.io/fixture-demo</wp:base_blog_url>
		<item>
			<title>Image</title>
			<guid isPermaLink="false">%GUID%</guid>
			<dc:creator><![CDATA[admin]]></dc:creator>
			<content:encoded><![CDATA[]]></content:encoded>
			<excerpt:encoded><![CDATA[]]></excerpt:encoded>
			<wp:post_id>20</wp:post_id>
			<wp:post_date><![CDATA[2024-05-23 11:00:00]]></wp:post_date>
			<wp:post_name><![CDATA[image]]></wp:post_name>
			<wp:status><![CDATA[inherit]]></wp:status>
			<wp:post_parent>0</wp:post_parent>
			<wp:menu_order>0</wp:menu_order>
			<wp:post_type><![CDATA[attachment]]></wp:post_type>
			<wp:attachment_url><![CDATA[%URL%]]></wp:attachment_url>
		</item>
	</channel>
</rss>
XML;

		$this->wxr_path = wp_tempnam( 'tpc-attachment.xml' );
		file_put_contents( $this->wxr_path, str_replace( array( '%BASE%', '%GUID%', '%URL%' ), array( $base_url, $guid, $attachment_url ), $xml ) );

		$importer = new Content_Importer();
		$importer->import_file(
			$this->wxr_path,
			array(
				'demoSlug' => 'fixture-demo',
				'editor'   => 'gutenberg',
			),
			'gutenberg'
		);
	}

	/**
	 * Attachment URLs whose host is not a public address.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function non_public_attachment_urls(): array {
		return array(
			'link-local metadata address' => array( 'http://169.254.169.254/latest/image.jpg' ),
			'shared address space'        => array( 'http://100.100.100.200/latest/image.jpg' ),
			'loopback address'            => array( 'http://127.0.0.1/image.jpg' ),
			'private address'             => array( 'http://10.0.0.1/image.jpg' ),
			'IPv6 loopback address'       => array( 'http://[::1]/image.jpg' ),
			'name of a loopback address'  => array( 'http://localhost/image.jpg' ),
		);
	}

	/**
	 * An attachment on a host that is not a public address is not requested.
	 *
	 * @dataProvider non_public_attachment_urls
	 *
	 * @param string $url The attachment URL.
	 *
	 * @return void
	 */
	public function test_attachment_on_a_non_public_address_is_not_requested( string $url ): void {
		$this->import_attachment( $url );

		$this->assertSame( array(), $this->requests );
	}

	/**
	 * An attachment with no URL falls back to its GUID, which is checked the same way.
	 *
	 * @return void
	 */
	public function test_attachment_guid_on_a_non_public_address_is_not_requested(): void {
		$this->import_attachment( '', 'http://169.254.169.254/latest/image.jpg' );

		$this->assertSame( array(), $this->requests );
	}

	/**
	 * A relative attachment URL resolved against a non-public site URL is not requested.
	 *
	 * @return void
	 */
	public function test_relative_attachment_on_a_non_public_site_is_not_requested(): void {
		$this->import_attachment( '/latest/image.jpg', '', 'http://169.254.169.254/' );

		$this->assertSame( array(), $this->requests );
	}

	/**
	 * An attachment on a public address is requested without following redirects.
	 *
	 * @return void
	 */
	public function test_attachment_on_a_public_address_does_not_follow_redirects(): void {
		$this->import_attachment( 'http://93.184.215.14/image.jpg' );

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'http://93.184.215.14/image.jpg', $this->requests[0]['url'] );
		$this->assertSame( 0, $this->requests[0]['args']['redirection'] );
	}

	/**
	 * An attachment on a host name is pinned to the checked address on both transports, until the request ends.
	 *
	 * @return void
	 */
	public function test_attachment_host_name_is_pinned_to_the_checked_address(): void {
		$this->require_dns();

		// A host whose addresses are fixed, unlike a CDN host's.
		$this->import_attachment( 'https://dns.google/image.jpg' );

		$this->assertCount( 1, $this->requests );
		$pin = $this->requests[0]['pin'];
		$this->assertInstanceOf( Address_Pin::class, $pin );
		$this->assertStringStartsWith( 'dns.google:443:', $pin->get_resolve_entry() );
		$address = substr( $pin->get_resolve_entry(), strlen( 'dns.google:443:' ) );
		$this->assertContains( $address, array( '8.8.8.8', '8.8.4.4' ) );

		$socket = 'ssl://dns.google:443';
		$pin->pin_socket( $socket );
		$this->assertSame( 'ssl://' . $address . ':443', $socket );

		$this->assertFalse( has_action( 'http_api_curl', array( $pin, 'pin_curl' ) ) );
		$this->assertFalse( has_action( 'requests-fsockopen.remote_socket', array( $pin, 'pin_socket' ) ) );
	}

	/**
	 * An attachment on a host name is not requested through a proxy, which would resolve the host itself.
	 *
	 * Proxy constants cannot be undefined, so the test runs in a process of its own.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_attachment_host_name_is_not_requested_through_a_proxy(): void {
		$this->require_dns();
		define( 'WP_PROXY_HOST', '127.0.0.1' );
		define( 'WP_PROXY_PORT', '3128' );

		$this->import_attachment( 'https://dns.google/image.jpg' );

		$this->assertSame( array(), $this->requests );
	}

	/**
	 * A pinned cURL request does not go through a proxy named by the environment.
	 *
	 * @return void
	 */
	public function test_pinned_curl_request_ignores_the_environment_proxy(): void {
		$proxy = stream_socket_server( 'tcp://127.0.0.1:0' );
		$this->assertNotFalse( $proxy );
		$previous = getenv( 'http_proxy' );
		putenv( 'http_proxy=http://' . stream_socket_get_name( $proxy, false ) );

		// 192.0.2.1 is reserved for documentation, so the pinned connection times out without network; the listener never answers either.
		$handle = curl_init( 'http://pin.example/image.jpg' );
		curl_setopt( $handle, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $handle, CURLOPT_TIMEOUT_MS, 1000 );
		( new Address_Pin( 'pin.example', 80, '192.0.2.1' ) )->pin_curl( $handle );
		curl_exec( $handle );
		$proxied = @stream_socket_accept( $proxy, 0 );

		putenv( $previous === false ? 'http_proxy' : 'http_proxy=' . $previous );
		fclose( $proxy );
		$this->assertFalse( $proxied );
	}
}
