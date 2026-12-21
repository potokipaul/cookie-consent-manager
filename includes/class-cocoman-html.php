<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Small, linear HTML tag scanner used by the blockers.
 *
 * It deliberately avoids one big `<script>(.*?)</script>` regex: on
 * pages with very large inline scripts that pattern can exhaust PCRE's
 * backtrack limit, preg_replace_callback() returns NULL and the output
 * buffer sends a blank page. Here the only regex runs on short slices,
 * and any failure returns the original HTML untouched.
 */
class Cocoman_HTML {

	/**
	 * Calls $callback for every <script> (with its body) and <iframe>
	 * (opening tag only) in document order. Script bodies are skipped
	 * as a whole, so markup inside JS strings is never rewritten.
	 *
	 * Callback: function( string $tag, string $attrs, ?string $body, string $full ) : ?string
	 * Return a replacement string, or null to keep the original.
	 */
	public static function walk( $html, callable $callback, $tags = array( 'script', 'iframe' ) ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}

		$pattern = '/<(' . implode( '|', array_map( 'preg_quote', $tags ) ) . ')(?=[\s>\/])/i';
		$out     = '';
		$pos     = 0;
		$len     = strlen( $html );

		while ( $pos < $len ) {
			if ( ! preg_match( $pattern, $html, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
				break;
			}
			$start     = $m[0][1];
			$tag       = strtolower( $m[1][0] );
			$attrs_beg = $start + strlen( $m[0][0] );
			$open_end  = self::find_tag_end( $html, $attrs_beg );
			if ( false === $open_end ) {
				break;
			}

			$attrs = substr( $html, $attrs_beg, $open_end - $attrs_beg );
			$end   = $open_end + 1;
			$body  = null;

			if ( 'script' === $tag ) {
				$close = stripos( $html, '</script', $end );
				if ( false === $close ) {
					break;
				}
				$close_end = strpos( $html, '>', $close );
				if ( false === $close_end ) {
					break;
				}
				$body = substr( $html, $end, $close - $end );
				$end  = $close_end + 1;
			}

			$full        = substr( $html, $start, $end - $start );
			$replacement = $callback( $tag, $attrs, $body, $full );

			$out .= substr( $html, $pos, $start - $pos ) . ( is_string( $replacement ) ? $replacement : $full );
			$pos  = $end;
		}

		return $out . substr( $html, $pos );
	}

	/** Index of the '>' closing an opening tag, ignoring '>' inside quoted attribute values. */
	protected static function find_tag_end( $html, $from ) {
		$len   = strlen( $html );
		$quote = null;
		for ( $i = $from; $i < $len; $i++ ) {
			$c = $html[ $i ];
			if ( null !== $quote ) {
				if ( $c === $quote ) {
					$quote = null;
				}
			} elseif ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '>' === $c ) {
				return $i;
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------
	 * Attribute helpers (operate on the raw attribute string)
	 * ------------------------------------------------------------- */

	protected static function attr_regex( $name ) {
		return '/(^|\s)' . preg_quote( $name, '/' ) . '(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?(?=\s|\/|$)/i';
	}

	/** Attribute value (HTML-decoded), '' for a bare attribute, null if absent. */
	public static function get_attr( $attrs, $name ) {
		if ( ! preg_match( self::attr_regex( $name ), $attrs, $m ) ) {
			return null;
		}
		$value = '';
		foreach ( array( 2, 3, 4 ) as $i ) {
			if ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) {
				$value = $m[ $i ];
				break;
			}
		}
		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	public static function has_attr( $attrs, $name ) {
		return null !== self::get_attr( $attrs, $name );
	}

	public static function remove_attr( $attrs, $name ) {
		return preg_replace( self::attr_regex( $name ), '', $attrs );
	}

	public static function rename_attr( $attrs, $from, $to ) {
		return preg_replace_callback(
			'/(^|\s)' . preg_quote( $from, '/' ) . '(?=\s*=|\s|\/|$)/i',
			function ( $m ) use ( $to ) {
				return $m[1] . $to;
			},
			$attrs
		);
	}

	/* ---------------------------------------------------------------
	 * Making tags inert
	 * ------------------------------------------------------------- */

	/** Script types the browser would actually execute. */
	public static function is_executable_script( $attrs ) {
		$type = self::get_attr( $attrs, 'type' );
		if ( null === $type ) {
			return true;
		}
		$type = strtolower( trim( $type ) );
		return in_array( $type, array( '', 'text/javascript', 'application/javascript', 'module', 'text/ecmascript', 'application/ecmascript', 'application/x-javascript', 'text/jscript' ), true );
	}

	/** True for tags this plugin owns or that a developer opted out. */
	public static function is_exempt( $attrs ) {
		// data-ccm-* are the 1.0.x attribute names, still honoured.
		foreach ( array( 'data-cocoman-category', 'data-cocoman-ignore', 'data-ccm-category', 'data-ccm-ignore' ) as $name ) {
			if ( self::has_attr( $attrs, $name ) ) {
				return true;
			}
		}
		$id = (string) self::get_attr( $attrs, 'id' );
		return 0 === strpos( $id, 'cocoman-' );
	}

	/**
	 * Turns an executable <script> into type="text/plain" (never run by
	 * browsers) and parks its src, keeping the original type (e.g.
	 * "module") so it's restored exactly as it was.
	 */
	public static function make_script_inert( $attrs, $body, $category ) {
		$type      = self::get_attr( $attrs, 'type' );
		$new_attrs = self::remove_attr( $attrs, 'type' );
		$new_attrs = self::rename_attr( $new_attrs, 'src', 'data-cocoman-src' );
		$extra     = '';
		if ( null !== $type && 'module' === strtolower( trim( $type ) ) ) {
			$extra = ' data-cocoman-type="module"';
		}
		return '<script type="text/plain" data-cocoman-category="' . esc_attr( $category ) . '"' . $extra . rtrim( $new_attrs ) . '>' . $body . '</script>';
	}

	/** The URL an iframe will load: src, or a lazy-loader's data attribute. */
	public static function iframe_src( $attrs ) {
		foreach ( array( 'src', 'data-lazy-src', 'data-src' ) as $name ) {
			$value = self::get_attr( $attrs, $name );
			if ( $value && ! preg_match( '#^(about:|data:|javascript:)#i', $value ) ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Parks every source attribute of an iframe so neither the browser
	 * nor a lazy-load script can load it before consent.
	 */
	public static function make_iframe_inert( $attrs, $category ) {
		$new_attrs = $attrs;
		foreach ( array( 'data-lazy-src', 'data-src', 'src' ) as $name ) {
			if ( self::has_attr( $new_attrs, $name ) ) {
				$new_attrs = self::rename_attr( $new_attrs, $name, 'data-cocoman-' . ( 'src' === $name ? 'src' : $name ) );
			}
		}
		$new_attrs = self::remove_attr( $new_attrs, 'srcdoc' );
		return '<iframe data-cocoman-category="' . esc_attr( $category ) . '"' . rtrim( $new_attrs ) . '>';
	}

	/** First pattern row whose pattern occurs in $haystack, or null. */
	public static function match_pattern( $haystack, $patterns ) {
		if ( '' === $haystack ) {
			return null;
		}
		foreach ( (array) $patterns as $p ) {
			if ( empty( $p['pattern'] ) || empty( $p['category'] ) ) {
				continue;
			}
			if ( false !== stripos( $haystack, $p['pattern'] ) ) {
				return $p;
			}
		}
		return null;
	}
}
