<?php
/**
 * Minimal WP-CLI stubs for running the plugin's commands without WP-CLI.
 *
 * Declares the global WP_CLI class, so it must only ever be loaded from an
 * isolated process.
 *
 * @package templates-patterns-collection
 */

/**
 * Thrown where WP_CLI::error() would end the command.
 */
class WP_CLI_Stub_Error extends Exception {
}

/**
 * Class WP_CLI, reduced to the methods the plugin's commands call.
 */
class WP_CLI {
	/**
	 * @param string   $name     Command name.
	 * @param callable $callable Command callback.
	 *
	 * @return void
	 */
	public static function add_command( string $name, $callable ): void {
	}

	/**
	 * @param string $message Message.
	 *
	 * @return void
	 */
	public static function line( string $message = '' ): void {
	}

	/**
	 * @param string $message Message.
	 *
	 * @return void
	 */
	public static function warning( string $message ): void {
	}

	/**
	 * @param string $message Message.
	 *
	 * @return void
	 */
	public static function success( string $message ): void {
	}

	/**
	 * @param mixed $value Value.
	 *
	 * @return void
	 */
	public static function print_value( $value ): void {
	}

	/**
	 * @param string $message Message.
	 *
	 * @throws WP_CLI_Stub_Error Always, as WP-CLI exits.
	 *
	 * @return void
	 */
	public static function error( string $message ): void {
		throw new WP_CLI_Stub_Error( $message );
	}
}
