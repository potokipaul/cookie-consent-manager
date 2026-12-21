<?php
/**
 * Builds languages/cookie-consent-manager.pot from the plugin's PHP files.
 *
 * Usage: php tools/make-pot.php   (or `npm run build:pot`)
 *
 * A dependency-free stand-in for `wp i18n make-pot`: it uses PHP's own
 * tokenizer, so quoting, escapes and comments are handled exactly as PHP
 * reads them. Picks up translator comments and marks strings containing
 * printf placeholders as php-format.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

const DOMAIN = 'cookie-consent-manager';

$root = dirname( __DIR__ );
$out  = $root . '/languages/' . DOMAIN . '.pot';

// function => [ msgid arg, plural arg or null, domain arg ].
$functions = array(
	'__'           => array( 0, null, 1 ),
	'_e'           => array( 0, null, 1 ),
	'esc_html__'   => array( 0, null, 1 ),
	'esc_html_e'   => array( 0, null, 1 ),
	'esc_attr__'   => array( 0, null, 1 ),
	'esc_attr_e'   => array( 0, null, 1 ),
	'_n'           => array( 0, 1, 3 ),
	'_n_noop'      => array( 0, 1, 2 ),
);

$skip_dirs = array( 'node_modules', 'tests', 'tools', 'vendor', '.git' );

/** PHP string literal token → its value. */
function cocoman_pot_unquote( $token ) {
	$quote = $token[0];
	$body  = substr( $token, 1, -1 );
	if ( "'" === $quote ) {
		return strtr( $body, array( "\\\\" => "\\", "\\'" => "'" ) );
	}
	return stripcslashes( $body );
}

function cocoman_pot_escape( $s ) {
	return strtr( $s, array( "\\" => "\\\\", '"' => '\\"', "\n" => '\\n', "\t" => '\\t', "\r" => '' ) );
}

/** Splits the call's arguments: each is a string value, or null if not a single literal. */
function cocoman_pot_args( array $tokens, $i ) {
	$args  = array();
	$depth = 0;
	$cur   = array();
	$count = count( $tokens );
	for ( ; $i < $count; $i++ ) {
		$t    = $tokens[ $i ];
		$text = is_array( $t ) ? $t[1] : $t;
		if ( is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
			continue;
		}
		if ( in_array( $text, array( '(', '[', '{' ), true ) ) {
			if ( 0 === $depth++ ) {
				continue;
			}
		} elseif ( in_array( $text, array( ')', ']', '}' ), true ) ) {
			if ( 0 === --$depth ) {
				$args[] = $cur;
				break;
			}
		} elseif ( ',' === $text && 1 === $depth ) {
			$args[] = $cur;
			$cur    = array();
			continue;
		}
		$cur[] = $t;
	}
	return array_map(
		function ( $arg ) {
			return 1 === count( $arg ) && is_array( $arg[0] ) && T_CONSTANT_ENCAPSED_STRING === $arg[0][0]
				? cocoman_pot_unquote( $arg[0][1] )
				: null;
		},
		$args
	);
}

$entries = array();
$add     = function ( $msgid, $plural, $ref, $comment ) use ( &$entries ) {
	$key = $msgid . "\0" . (string) $plural;
	if ( ! isset( $entries[ $key ] ) ) {
		$entries[ $key ] = array( 'msgid' => $msgid, 'plural' => $plural, 'refs' => array(), 'comments' => array() );
	}
	$entries[ $key ]['refs'][] = $ref;
	if ( $comment && ! in_array( $comment, $entries[ $key ]['comments'], true ) ) {
		$entries[ $key ]['comments'][] = $comment;
	}
};

// Plugin header strings, so the plugin's name and description translate in the Plugins list.
$main    = file_get_contents( $root . '/cookie-consent-manager.php' );
$headers = array( 'Plugin Name', 'Plugin URI', 'Description', 'Author', 'Author URI' );
foreach ( $headers as $header ) {
	if ( preg_match( '/^\s*\*\s*' . preg_quote( $header, '/' ) . ':\s*(.+)$/mi', $main, $m ) ) {
		$add( trim( $m[1] ), null, 'cookie-consent-manager.php', ( 'Plugin Name' === $header ? 'Plugin Name of the plugin' : $header . ' of the plugin' ) );
	}
}

$iterator = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
		function ( $file ) use ( $skip_dirs ) {
			return ! ( $file->isDir() && in_array( $file->getFilename(), $skip_dirs, true ) );
		}
	)
);
$files = array();
foreach ( $iterator as $file ) {
	if ( 'php' === $file->getExtension() ) {
		$files[] = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
	}
}
sort( $files );

foreach ( $files as $rel ) {
	$tokens       = token_get_all( file_get_contents( $root . '/' . $rel ) );
	$last_comment = null; // [ text, end line ].
	$count        = count( $tokens );

	for ( $i = 0; $i < $count; $i++ ) {
		$t = $tokens[ $i ];
		if ( ! is_array( $t ) ) {
			continue;
		}
		if ( T_COMMENT === $t[0] && false !== stripos( $t[1], 'translators:' ) ) {
			$text         = trim( preg_replace( '#^\s*(?://|/\*+|\#)|\*/\s*$#', '', $t[1] ) );
			$last_comment = array( preg_replace( '/\s+/', ' ', $text ), $t[2] + substr_count( $t[1], "\n" ) );
			continue;
		}
		if ( T_STRING !== $t[0] || ! isset( $functions[ $t[1] ] ) ) {
			continue;
		}
		// Must be a call ("(" next), and not a method or function definition.
		$prev = $i - 1;
		while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && T_WHITESPACE === $tokens[ $prev ][0] ) {
			$prev--;
		}
		if ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION ), true ) ) {
			continue;
		}
		$next = $i + 1;
		while ( $next < $count && is_array( $tokens[ $next ] ) && T_WHITESPACE === $tokens[ $next ][0] ) {
			$next++;
		}
		if ( $next >= $count || '(' !== $tokens[ $next ] ) {
			continue;
		}

		list( $id_arg, $plural_arg, $domain_arg ) = $functions[ $t[1] ];
		$args = cocoman_pot_args( $tokens, $next );
		if ( ! isset( $args[ $domain_arg ] ) || DOMAIN !== $args[ $domain_arg ] || ! isset( $args[ $id_arg ] ) || '' === $args[ $id_arg ] ) {
			continue;
		}
		$plural = null;
		if ( null !== $plural_arg ) {
			if ( ! isset( $args[ $plural_arg ] ) ) {
				continue;
			}
			$plural = $args[ $plural_arg ];
		}

		$comment = ( $last_comment && $t[2] - $last_comment[1] <= 2 ) ? $last_comment[0] : null;
		$last_comment = null;
		$add( $args[ $id_arg ], $plural, $rel . ':' . $t[2], $comment );
	}
}

$version = '';
if ( preg_match( '/^\s*\*\s*Version:\s*(\S+)/mi', $main, $m ) ) {
	$version = $m[1];
}

$pot  = "# Copyright (C) " . gmdate( 'Y' ) . " Paul Potoki\n";
$pot .= "# This file is distributed under the GPL v2 or later.\n";
$pot .= "msgid \"\"\nmsgstr \"\"\n";
$pot .= "\"Project-Id-Version: Cookie Consent Manager by Paul Potoki " . $version . "\\n\"\n";
$pot .= "\"Report-Msgid-Bugs-To: https://potokipaul.com\\n\"\n";
$pot .= "\"POT-Creation-Date: " . gmdate( 'Y-m-d H:i+0000' ) . "\\n\"\n";
$pot .= "\"MIME-Version: 1.0\\n\"\n";
$pot .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
$pot .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
$pot .= "\"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n\"\n";
$pot .= "\"Last-Translator: FULL NAME <EMAIL@ADDRESS>\\n\"\n";
$pot .= "\"Language-Team: LANGUAGE <LL@li.org>\\n\"\n";
$pot .= "\"X-Domain: " . DOMAIN . "\\n\"\n";

foreach ( $entries as $e ) {
	$pot .= "\n";
	foreach ( $e['comments'] as $c ) {
		$pot .= '#. ' . $c . "\n";
	}
	$pot .= '#: ' . implode( ' ', array_unique( $e['refs'] ) ) . "\n";
	if ( preg_match( '/%(\d+\$)?[sdf]/', $e['msgid'] . (string) $e['plural'] ) ) {
		$pot .= "#, php-format\n";
	}
	$pot .= 'msgid "' . cocoman_pot_escape( $e['msgid'] ) . "\"\n";
	if ( null !== $e['plural'] ) {
		$pot .= 'msgid_plural "' . cocoman_pot_escape( $e['plural'] ) . "\"\n";
		$pot .= "msgstr[0] \"\"\nmsgstr[1] \"\"\n";
	} else {
		$pot .= "msgstr \"\"\n";
	}
}

if ( false === file_put_contents( $out, $pot ) ) {
	fwrite( STDERR, "Could not write $out\n" );
	exit( 1 );
}
echo 'Wrote ' . count( $entries ) . ' strings to ' . str_replace( '\\', '/', substr( $out, strlen( $root ) + 1 ) ) . "\n";
