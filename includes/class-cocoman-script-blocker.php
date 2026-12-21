<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Blocks scripts registered via wp_enqueue_script() whose handle is
 * mapped to a category in Settings → Script Blocking.
 *
 * WordPress hands this filter the script tag *together with* its
 * translations and any wp_add_inline_script() "before"/"after" code. Only
 * the handle's own tags are touched: the main script plus its before /
 * after inline code (so they still run in the right order on consent).
 * Translations are plain data and are left to run.
 */
class Cocoman_Script_Blocker {

	public function __construct() {
		add_filter( 'script_loader_tag', array( $this, 'block_tagged_scripts' ), 10, 3 );
	}

	public function block_tagged_scripts( $tag, $handle, $src ) {
		$settings = Cocoman_Settings::get();
		$map      = (array) $settings['script_map'];

		if ( empty( $map[ $handle ] ) || 'necessary' === $map[ $handle ] || ! Cocoman_Frontend::should_run() ) {
			return $tag;
		}

		$category = $map[ $handle ];
		$ids      = array( $handle . '-js', $handle . '-js-before', $handle . '-js-after' );

		return Cocoman_HTML::walk(
			$tag,
			function ( $tag_name, $attrs, $body, $full ) use ( $ids, $category ) {
				$id = (string) Cocoman_HTML::get_attr( $attrs, 'id' );
				if ( ! in_array( $id, $ids, true ) || ! Cocoman_HTML::is_executable_script( $attrs ) || Cocoman_HTML::has_attr( $attrs, 'data-cocoman-category' ) ) {
					return null;
				}
				return Cocoman_HTML::make_script_inert( $attrs, (string) $body, $category );
			},
			array( 'script' )
		);
	}

	/**
	 * Helper for theme/plugin code that prints a third-party snippet
	 * directly. Accepts either:
	 *  - a full HTML snippet (e.g. the Meta Pixel code with its <script>
	 *    and <noscript> tags) — every executable script in it is made
	 *    inert, everything else is left as is; or
	 *  - bare JavaScript, which is wrapped in an inert <script>.
	 *
	 * Example:
	 *   echo Cocoman_Script_Blocker::wrap_inline( $meta_pixel_html, 'marketing' );
	 */
	public static function wrap_inline( $content, $category ) {
		$content = (string) $content;
		if ( false !== stripos( $content, '<script' ) ) {
			return Cocoman_HTML::walk(
				$content,
				function ( $tag, $attrs, $body ) use ( $category ) {
					if ( ! Cocoman_HTML::is_executable_script( $attrs ) || Cocoman_HTML::has_attr( $attrs, 'data-cocoman-category' ) ) {
						return null;
					}
					return Cocoman_HTML::make_script_inert( $attrs, (string) $body, $category );
				},
				array( 'script' )
			);
		}
		return '<script type="text/plain" data-cocoman-category="' . esc_attr( $category ) . '">' . $content . '</script>';
	}
}
