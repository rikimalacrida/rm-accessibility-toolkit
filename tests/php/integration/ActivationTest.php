<?php
namespace RM\A11yToolkit\Tests\Integration;

class ActivationTest extends \WP_UnitTestCase {
	public function test_plugin_is_active_and_booted(): void {
		$this->assertTrue( is_plugin_active( 'rm-accessibility-toolkit/rm-accessibility-toolkit.php' ) );
		$this->assertSame( 1, did_action( 'rm_a11y_booted' ) );
	}

	public function test_context_semantics_match_cookie_plugin(): void {
		$this->assertTrue( \RM\A11yToolkit\Context::is_public_page() || ! is_admin() );
		set_current_screen( 'dashboard' );
		$this->assertFalse( \RM\A11yToolkit\Context::is_public_page() );
		set_current_screen( 'front' );
	}
}
