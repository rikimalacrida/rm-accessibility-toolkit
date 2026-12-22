<?php
namespace RM\A11yToolkit\Tests\Integration;

class ShortcodesTest extends \WP_UnitTestCase {

	public function test_markup(): void {
		$this->assertSame( '<a href="#accessibilita" class="rm-open-a11y">Accessibility</a>', do_shortcode( '[rm_accessibility]' ) );
		$this->assertSame( '<a href="#accessibilita" class="rm-open-a11y footer-link">Accessibilità &amp; aiuto</a>', do_shortcode( '[rm_accessibility text="Accessibilità & aiuto" class="footer-link"]' ) );
		$this->assertStringNotContainsString( '"><', do_shortcode( '[rm_accessibility class="x&quot;&gt;&lt;b"]' ) );
	}
}
