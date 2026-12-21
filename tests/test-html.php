<?php
/** HTML scanning and blocking: Cocoman_HTML, Cocoman_Auto_Blocker, Cocoman_Script_Blocker. */

function cocoman_block( $html ) {
	$blocker = new Cocoman_Auto_Blocker();
	return $blocker->filter_html( $html );
}

test( 'external tracker script is made inert', function () {
	$out = cocoman_block( '<p>x</p><script async src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>' );
	contains( 'type="text/plain"', $out );
	contains( 'data-cocoman-category="analytics"', $out );
	contains( 'data-cocoman-src="https://www.googletagmanager.com/gtag/js?id=G-1"', $out );
	lacks( ' src=', $out );
	contains( '<p>x</p>', $out );
} );

test( 'inline tracker code is matched on its body', function () {
	$out = cocoman_block( "<script>!function(f){f.src='https://connect.facebook.net/en_US/fbevents.js'}(window)</script>" );
	contains( 'data-cocoman-category="marketing"', $out );
	contains( 'connect.facebook.net', $out, 'body kept intact' );
} );

test( 'unrelated scripts are left untouched', function () {
	$html = '<script src="/wp-includes/js/jquery.js"></script><script>var a = 1;</script>';
	same( $html, cocoman_block( $html ) );
} );

test( 'JSON-LD and templates are never touched', function () {
	$html = '<script type="application/ld+json">{"url":"https://google-analytics.com"}</script>'
		. '<script type="text/template">connect.facebook.net</script>';
	same( $html, cocoman_block( $html ) );
} );

test( 'module scripts keep their type for restoring', function () {
	$out = cocoman_block( '<script type="module" src="https://static.hotjar.com/x.js"></script>' );
	contains( 'data-cocoman-type="module"', $out );
	lacks( 'type="module"', str_replace( 'data-cocoman-type="module"', '', $out ) );
} );

test( 'opt-out attribute and own scripts are exempt', function () {
	$html = '<script data-cocoman-ignore src="https://google-analytics.com/a.js"></script>'
		. '<script data-ccm-ignore src="https://google-analytics.com/b.js"></script>'
		. '<script id="cocoman-engine">google-analytics.com</script>';
	same( $html, cocoman_block( $html ) );
} );

test( '">" inside a quoted attribute does not end the tag', function () {
	$out = cocoman_block( '<script data-x="a>b" src="https://clarity.ms/tag.js"></script><p>after</p>' );
	contains( 'data-x="a>b"', $out );
	contains( 'data-cocoman-src="https://clarity.ms/tag.js"', $out );
	contains( '<p>after</p>', $out );
} );

test( 'markup inside a script body is not rewritten', function () {
	$html = '<script>var s = "<iframe src=\'https://www.youtube.com/embed/x\'>";</script>';
	same( $html, cocoman_block( $html ) );
} );

test( 'embed iframe parks every source attribute', function () {
	$out = cocoman_block( '<iframe loading="lazy" data-lazy-src="https://www.youtube.com/embed/abc" src="about:blank" srcdoc="x" width="560"></iframe>' );
	contains( 'data-cocoman-category="marketing"', $out );
	contains( 'data-cocoman-data-lazy-src="https://www.youtube.com/embed/abc"', $out );
	contains( 'data-cocoman-src="about:blank"', $out );
	lacks( 'srcdoc', $out );
	lacks( ' src=', $out );
	contains( 'width="560"', $out );
} );

test( 'maps embeds go to preferences', function () {
	contains( 'data-cocoman-category="preferences"', cocoman_block( '<iframe src="https://www.google.com/maps/embed?pb=1"></iframe>' ) );
} );

test( 'very large inline script does not blank the page', function () {
	$big  = '<script>var d = "' . str_repeat( 'a', 5 * 1024 * 1024 ) . '";</script>';
	$html = '<html><body>' . $big . '<script src="https://bat.bing.com/bat.js"></script></body></html>';
	$out  = cocoman_block( $html );
	ok( strlen( $out ) >= strlen( $html ), 'output not truncated' );
	contains( 'data-cocoman-src="https://bat.bing.com/bat.js"', $out );
} );

test( 'unterminated script leaves the rest of the page as is', function () {
	$html = '<p>a</p><script>never closed google-analytics.com';
	same( $html, cocoman_block( $html ) );
} );

test( 'wrap_inline handles a full snippet and bare JS', function () {
	$snippet = "<script>fbq('init','1');</script><noscript><img src=\"https://www.facebook.com/tr?id=1\"></noscript>";
	$out     = Cocoman_Script_Blocker::wrap_inline( $snippet, 'marketing' );
	same( 1, substr_count( $out, '<script' ), 'no nested script tags' );
	contains( 'type="text/plain" data-cocoman-category="marketing"', $out );
	contains( '<noscript>', $out );

	same( '<script type="text/plain" data-cocoman-category="analytics">ga()</script>', Cocoman_Script_Blocker::wrap_inline( 'ga()', 'analytics' ) );
} );

test( 'enqueued handle mapping blocks only that handle', function () {
	$GLOBALS['cocoman_test_options']['cocoman_settings'] = array( 'script_map' => array( 'my-pixel' => 'marketing' ) );
	Cocoman_Settings::flush();
	$tag = '<script id="my-pixel-js-translations">wp.i18n.setLocaleData({});</script>'
		. '<script id="my-pixel-js-before">var cfg = 1;</script>'
		. '<script src="https://x.test/pixel.js" id="my-pixel-js"></script>';
	$blocker = new Cocoman_Script_Blocker();
	$out     = $blocker->block_tagged_scripts( $tag, 'my-pixel', 'https://x.test/pixel.js' );
	Cocoman_Settings::flush();

	contains( '<script id="my-pixel-js-translations">', $out, 'translations still run' );
	same( 2, substr_count( $out, 'data-cocoman-category="marketing"' ) );
} );
