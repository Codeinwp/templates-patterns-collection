<?php
/**
 * Unserialize imported data without creating objects of arbitrary classes.
 *
 * @package templates-patterns-collection
 */

namespace TIOB\Importers\Helpers;

/**
 * Class Safe_Unserializer
 */
class Safe_Unserializer {

	/**
	 * Unserialize a value only if it was serialized, turning every object into a `stdClass`.
	 *
	 * Data holding a custom-serialized (`C:`) object is refused, since that format cannot be
	 * turned into a `stdClass` and storing it would create the original class on the next read.
	 *
	 * @param mixed $data Data that might be serialized.
	 *
	 * @return mixed The unserialized value, `$data` unchanged when it was not serialized, or `false` when it is refused or malformed.
	 */
	public static function unserialize( $data ) {
		if ( ! is_serialized( $data ) ) {
			return $data;
		}

		$data = preg_replace( '/O:\+?\d+:"[^"]+":/', 'O:8:"stdClass":', trim( $data ) );
		if ( ! is_string( $data ) || preg_match( '/C:\+?\d+:"/', $data ) ) {
			return false;
		}

		if ( PHP_VERSION_ID >= 70000 ) {
			return @unserialize( $data, array( 'allowed_classes' => array( 'stdClass' ) ) );
		}

		return @unserialize( $data );
	}
}
