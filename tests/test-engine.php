<?php
/** Loading the head engine (Cocoman_Frontend::engine_source) and the CSV export guard. */

function cocoman_fixture_dir( array $files ) {
	$dir = sys_get_temp_dir() . '/cocoman-test-' . bin2hex( random_bytes( 4 ) );
	mkdir( $dir );
	foreach ( $files as $name => $content ) {
		file_put_contents( $dir . '/' . $name, $content );
	}
	return $dir;
}

function cocoman_rm_dir( $dir ) {
	array_map( 'unlink', glob( $dir . '/*' ) );
	rmdir( $dir );
}

test( 'empty minified engine falls back to the source', function () {
	$dir = cocoman_fixture_dir( array( 'cocoman-early.min.js' => '', 'cocoman-early.js' => 'var source=1;' ) );
	same( 'var source=1;', Cocoman_Frontend::engine_source( false, $dir ) );
	cocoman_rm_dir( $dir );
} );

test( 'whitespace-only minified engine falls back to the source', function () {
	$dir = cocoman_fixture_dir( array( 'cocoman-early.min.js' => "\n \n", 'cocoman-early.js' => 'var source=1;' ) );
	same( 'var source=1;', Cocoman_Frontend::engine_source( false, $dir ) );
	cocoman_rm_dir( $dir );
} );

test( 'missing minified engine falls back to the source', function () {
	$dir = cocoman_fixture_dir( array( 'cocoman-early.js' => 'var source=1;' ) );
	same( 'var source=1;', Cocoman_Frontend::engine_source( false, $dir ) );
	cocoman_rm_dir( $dir );
} );

test( 'minified engine preferred; source used with SCRIPT_DEBUG', function () {
	$dir = cocoman_fixture_dir( array( 'cocoman-early.min.js' => 'var min=1;', 'cocoman-early.js' => 'var source=1;' ) );
	same( 'var min=1;', Cocoman_Frontend::engine_source( false, $dir ) );
	same( 'var source=1;', Cocoman_Frontend::engine_source( true, $dir ) );
	cocoman_rm_dir( $dir );
} );

test( 'no engine files gives an empty string', function () {
	$dir = cocoman_fixture_dir( array() );
	same( '', Cocoman_Frontend::engine_source( false, $dir ) );
	rmdir( $dir );
} );

test( 'engine never contains script-tag text or comment openers', function () {
	$dir = cocoman_fixture_dir( array( 'cocoman-early.min.js' => 'var a="</SCRIPT>",b="<!--",c="<script>",d="<Script defer>";' ) );
	$out = Cocoman_Frontend::engine_source( false, $dir );
	ok( ! preg_match( '#</?script|<!--#i', $out ), $out );
	cocoman_rm_dir( $dir );
} );

test( 'shipped engine files load and are non-empty', function () {
	$min = Cocoman_Frontend::engine_source( false );
	$src = Cocoman_Frontend::engine_source( true );
	ok( strlen( $min ) > 1000, 'minified engine is present' );
	ok( strlen( $min ) < strlen( $src ), 'production uses the smaller minified copy' );
	contains( 'cocomanConsent', $min );
	ok( ! preg_match( '#<\s*/?\s*(?:script|style|head|body|html|title|meta|link|noscript|base)\b|<!--|<!doctype#i', file_get_contents( COCOMAN_PLUGIN_DIR . 'assets/js/cocoman-early.min.js' ) ), 'shipped minified file has no script-tag text' );
	ok( ! preg_match( '#<\s*/?\s*(?:script|style|head|body|html|title|meta|link|noscript|base)\b|<!--|<!doctype#i', file_get_contents( COCOMAN_PLUGIN_DIR . 'assets/js/cocoman-early.js' ) ), 'shipped source has no script-tag text' );
} );

test( 'CSV cells that would run as formulas are neutralised', function () {
	$admin = ( new ReflectionClass( 'Cocoman_Admin' ) )->newInstanceWithoutConstructor();
	$m     = new ReflectionMethod( 'Cocoman_Admin', 'csv_safe' );
	$m->setAccessible( true );
	foreach ( array( '=1+1', '+1', '-1', '@SUM(A1)', "\tx", "\rx" ) as $bad ) {
		same( "'" . $bad, $m->invoke( $admin, $bad ) );
	}
	same( 'Mozilla/5.0', $m->invoke( $admin, 'Mozilla/5.0' ) );
	same( '', $m->invoke( $admin, '' ) );
} );
