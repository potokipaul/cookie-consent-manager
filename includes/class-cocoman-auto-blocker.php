<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Scans the final rendered HTML for known third-party tracker scripts and
 * embeds — however they were added (enqueue, theme header, widget, page
 * builder) — and makes them inert until the matching category is allowed.
 *
 * Scripts: an external script is matched on its src; an inline script on
 * its code. Only executable scripts are touched — JSON-LD, JSON config,
 * templates etc. are always left alone.
 *
 * Embeds: <iframe> tags are matched on their src (or lazy-load src) and
 * shown as a placeholder with an "Allow and load" button until allowed.
 *
 * Limitation (see readme.txt): only tags present in the server-rendered
 * HTML are caught. Tags a script injects later (e.g. inside a GTM
 * container, or video widgets built entirely in JS) are not.
 */
class Cocoman_Auto_Blocker {

	public function __construct() {
		// Output buffers run innermost-first: the buffer started LAST sees
		// the page FIRST. Starting ours as late as possible means trackers
		// are already inert when optimisers that buffer earlier (Autoptimize,
		// cache and minify plugins) process the page; otherwise they could
		// merge live tracker code into a combined file before it's blocked.
		$priority = (int) apply_filters( 'cocoman_buffer_priority', PHP_INT_MAX );
		add_action( 'template_redirect', array( $this, 'maybe_start_buffer' ), $priority );
	}

	/** Kept for backwards compatibility with 0.1.x code that called it. */
	public static function default_patterns() {
		return Cocoman_Settings::default_script_patterns();
	}

	public function maybe_start_buffer() {
		if ( ! Cocoman_Frontend::should_run() ) {
			return;
		}
		$settings = Cocoman_Settings::get();
		if ( empty( $settings['auto_block'] ) && empty( $settings['iframe_block'] ) ) {
			return;
		}
		ob_start( array( $this, 'filter_html' ) );
	}

	protected function is_html_response() {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) ) {
				return false !== stripos( $header, 'text/html' );
			}
		}
		return true; // PHP's default content type is text/html.
	}

	public function filter_html( $html ) {
		if ( ! is_string( $html ) || '' === $html || ! $this->is_html_response() ) {
			return $html;
		}
		if ( false === stripos( $html, '<script' ) && false === stripos( $html, '<iframe' ) ) {
			return $html;
		}

		try {
			$result = $this->process( $html );
		} catch ( \Throwable $e ) {
			$result = null;
		}

		// Never risk a blank page: anything unexpected → original HTML.
		return is_string( $result ) && '' !== $result ? $result : $html;
	}

	public function process( $html ) {
		$settings        = Cocoman_Settings::get();
		$script_patterns = ! empty( $settings['auto_block'] ) ? (array) $settings['auto_patterns'] : array();
		$iframe_patterns = ! empty( $settings['iframe_block'] ) ? (array) $settings['iframe_patterns'] : array();

		if ( ! $script_patterns && ! $iframe_patterns ) {
			return $html;
		}

		return Cocoman_HTML::walk(
			$html,
			function ( $tag, $attrs, $body, $full ) use ( $script_patterns, $iframe_patterns ) {
				if ( Cocoman_HTML::is_exempt( $attrs ) ) {
					return null;
				}

				if ( 'script' === $tag ) {
					if ( ! $script_patterns || ! Cocoman_HTML::is_executable_script( $attrs ) ) {
						return null;
					}
					$src      = Cocoman_HTML::get_attr( $attrs, 'src' );
					$haystack = null !== $src ? $src : (string) $body;
					$match    = Cocoman_HTML::match_pattern( $haystack, $script_patterns );
					return $match ? Cocoman_HTML::make_script_inert( $attrs, (string) $body, $match['category'] ) : null;
				}

				if ( 'iframe' === $tag && $iframe_patterns ) {
					$match = Cocoman_HTML::match_pattern( Cocoman_HTML::iframe_src( $attrs ), $iframe_patterns );
					return $match ? Cocoman_HTML::make_iframe_inert( $attrs, $match['category'] ) : null;
				}

				return null;
			}
		);
	}
}
