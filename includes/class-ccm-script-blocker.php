<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Blocks scripts that were properly registered via wp_enqueue_script()
 * and mapped to a consent category in Settings > Cookie Consent.
 * This is the "advanced" path for developers; CCM_Auto_Blocker handles
 * the automatic pattern-matching path for everything else.
 */
class CCM_Script_Blocker {

	public function __construct() {
		add_filter( 'script_loader_tag', array( $this, 'block_tagged_scripts' ), 10, 3 );
	}

	protected function get_script_map() {
		$settings = get_option( 'ccm_settings', array() );
		return isset( $settings['script_map'] ) ? $settings['script_map'] : array();
	}

	public function block_tagged_scripts( $tag, $handle, $src ) {
		$map = $this->get_script_map();

		if ( empty( $map[ $handle ] ) || 'necessary' === $map[ $handle ] ) {
			return $tag;
		}

		$category = esc_attr( $map[ $handle ] );

		// Strip any existing type="" attribute, then make the tag inert
		// (browsers never execute type="text/plain") and stash the real
		// src so ccm-banner.js can restore it once consent is granted.
		$tag = preg_replace( '/\stype=([\'"])[^\'"]*\1/i', '', $tag );
		$tag = preg_replace( '/<script\s+/i', '<script type="text/plain" data-ccm-category="' . $category . '" ', $tag, 1 );
		$tag = str_replace( ' src=', ' data-ccm-src=', $tag );

		return $tag;
	}

	/**
	 * Helper for theme/plugin developers who print an inline third-party
	 * snippet directly (not via wp_enqueue_script). Wrap the raw <script>
	 * HTML with this before echoing it.
	 *
	 * Example:
	 *   echo CCM_Script_Blocker::wrap_inline( $facebook_pixel_html, 'marketing' );
	 */
	public static function wrap_inline( $script_content, $category ) {
		$category = esc_attr( $category );
		return '<script type="text/plain" data-ccm-category="' . $category . '">' . $script_content . '</script>';
	}
}
