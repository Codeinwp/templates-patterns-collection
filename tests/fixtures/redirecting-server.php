<?php
/**
 * A local server, on the site's own host, that answers with redirects.
 *
 * @package templates-patterns-collection
 */

/**
 * Trait Redirecting_Server
 */
trait Redirecting_Server {
	/**
	 * The server process.
	 *
	 * @var resource|null
	 */
	private $server = null;

	/**
	 * Start the server and make its host the site's own.
	 *
	 * @return string The server's URL, without a trailing slash.
	 */
	private function start_server(): string {
		$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
		$this->assertNotFalse( $socket );
		$address = stream_socket_get_name( $socket, false );
		fclose( $socket );

		$this->server = proc_open( array( PHP_BINARY, '-S', $address, __DIR__ . '/redirect-router.php' ), array( 1 => array( 'file', '/dev/null', 'w' ), 2 => array( 'file', '/dev/null', 'w' ) ), $pipes );
		$this->assertIsResource( $this->server );
		for ( $attempt = 0; $attempt < 50 && ! @fsockopen( 'tcp://' . $address ); $attempt++ ) {
			usleep( 100000 );
		}

		update_option( 'home', 'http://' . $address );

		return 'http://' . $address;
	}

	/**
	 * Stop the server.
	 *
	 * @return void
	 */
	private function stop_server(): void {
		if ( $this->server !== null ) {
			proc_terminate( $this->server );
			proc_close( $this->server );
			$this->server = null;
		}
	}
}
