<?php
/**
 * Dependency-free test runner: php tests/run.php  (or `npm test`)
 * Exits 1 if any test fails.
 */

require __DIR__ . '/bootstrap.php';
require_once COCOMAN_PLUGIN_DIR . 'includes/class-cocoman-auto-blocker.php';

$cocoman_tests = array();
function test( $name, callable $fn ) { $GLOBALS['cocoman_tests'][ $name ] = $fn; }

class Cocoman_Test_Failure extends Exception {}
function ok( $cond, $msg = 'expected true' ) { if ( ! $cond ) { throw new Cocoman_Test_Failure( $msg ); } }
function same( $expected, $actual, $msg = '' ) {
	if ( $expected !== $actual ) {
		throw new Cocoman_Test_Failure( ( $msg ? $msg . ': ' : '' ) . 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
	}
}
function contains( $needle, $haystack, $msg = '' ) { ok( false !== strpos( $haystack, $needle ), ( $msg ? $msg . ': ' : '' ) . "missing '$needle' in: $haystack" ); }
function lacks( $needle, $haystack, $msg = '' ) { ok( false === strpos( $haystack, $needle ), ( $msg ? $msg . ': ' : '' ) . "unexpected '$needle' in: $haystack" ); }

foreach ( glob( __DIR__ . '/test-*.php' ) as $file ) {
	require $file;
}

$failed = 0;
foreach ( $cocoman_tests as $name => $fn ) {
	$_SERVER = array();
	$GLOBALS['cocoman_test_options'] = array();
	try {
		$fn();
		echo "  ok    $name\n";
	} catch ( Throwable $e ) {
		$failed++;
		echo "  FAIL  $name\n        " . $e->getMessage() . "\n";
	}
}

$total = count( $cocoman_tests );
echo "\n" . ( $total - $failed ) . "/$total passed\n";
exit( $failed ? 1 : 0 );
