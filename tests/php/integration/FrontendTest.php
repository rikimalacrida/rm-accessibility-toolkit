<?php
namespace RM\A11yToolkit\Tests\Integration;

use RM\A11yToolkit\Frontend;
use RM\A11yToolkit\Settings;

class FrontendTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		set_current_screen( 'front' );
	}

	private function save( array $patch ): void {
		update_option( Settings::OPTION, Settings::merge( Settings::defaults(), $patch ) );
	}

	private function footer(): string {
		ob_start();
		Frontend::print_markup();
		return (string) ob_get_clean();
	}

	private function head(): string {
		ob_start();
		Frontend::print_head();
		return (string) ob_get_clean();
	}

	public function test_panel_markup_lists_only_enabled_tools_in_order(): void {
		$this->save( array( 'tools' => array( 'text_size', 'contrast', 'big_cursor', 'readable_font' ) ) );
		$html = $this->footer();
		$this->assertStringContainsString( '<div id="rm-a11y" class="rm-a11y rm-a11y--bottom-left" data-rm-ignore', $html );
		$this->assertMatchesRegularExpression( '~<section id="rm-a11y-panel"[^>]*role="dialog"[^>]*aria-modal="true"[^>]*aria-labelledby="rm-a11y-title"[^>]*hidden~', $html );
		preg_match_all( '/data-rm-tool="([a-z_]+)"/', $html, $m );
		$this->assertSame( array( 'readable_font', 'contrast', 'big_cursor' ), $m[1], 'grid in canonical order; text size is the stepper' );
		$this->assertSame( 3, substr_count( $html, 'aria-pressed="false"' ) );
		$this->assertStringContainsString( 'data-rm-size="down"', $html );
		$this->assertStringContainsString( 'data-rm-size="up"', $html );
		$this->assertMatchesRegularExpression( '~<output[^>]*aria-live="polite"[^>]*>100%</output>~', $html );
		$this->assertStringContainsString( 'class="rm-a11y-sr" aria-live="polite"', $html );
		$this->assertStringContainsString( 'data-rm-action="reset"', $html );
		$this->save( array( 'tools' => array( 'contrast' ) ) );
		$this->assertStringNotContainsString( 'data-rm-size', $this->footer(), 'no stepper when text size is off' );
	}

	public function test_launcher_absent_when_disabled(): void {
		$html = $this->footer();
		$this->assertMatchesRegularExpression( '~<button[^>]*class="rm-a11y-launcher"[^>]*aria-expanded="false"[^>]*aria-controls="rm-a11y-panel"~', $html );
		$this->assertStringContainsString( 'aria-label="Accessibility tools"', $html );
		$this->save( array( 'launcher' => array( 'enabled' => false ) ) );
		$this->assertStringNotContainsString( 'rm-a11y-launcher', $this->footer() );
	}

	public function test_statement_link_only_when_set(): void {
		$this->assertStringNotContainsString( 'rm-a11y-statement', $this->footer() );
		$this->save( array( 'statement_url' => 'https://example.org/dichiarazione/' ) );
		$this->assertMatchesRegularExpression( '~<a class="rm-a11y-statement" href="https://example.org/dichiarazione/">Accessibility statement</a>~', $this->footer() );
	}

	public function test_nothing_in_elementor_preview(): void {
		$_GET['elementor-preview'] = '1';
		try {
			$this->assertSame( '', $this->footer() );
			$this->assertSame( '', $this->head() );
		} finally {
			unset( $_GET['elementor-preview'] );
		}
		set_current_screen( 'dashboard' );
		$this->assertSame( '', $this->footer() );
	}

	public function test_config_contains_lang_and_labels(): void {
		$head = $this->head();
		$this->assertStringContainsString( '<script id="rm-a11y-config" data-no-optimize="1" data-no-defer="1" data-cfasync="false" nowprocket>window.rmA11yConfig = ', $head );
		preg_match( '~window\.rmA11yConfig = (\{.*?\});</script>~s', $head, $m );
		$cfg = json_decode( $m[1], true );
		$this->assertSame( Settings::TOOLS, $cfg['tools'] );
		$this->assertTrue( $cfg['remember'] );
		$this->assertSame( get_bloginfo( 'language' ), $cfg['lang'] );
		$this->assertSame( 'Text size', $cfg['texts']['labels']['text_size'] );
		$this->assertSame( 'Hide images', $cfg['texts']['labels']['hide_images'] );
		$this->assertSame( ' (opens in a new window)', $cfg['texts']['new_window'] );
		$this->assertSame( 'Embedded content from %s', $cfg['texts']['iframe_title'] );
		$this->assertStringEndsWith( 'rm-accessibility-toolkit/assets/fonts/', $cfg['fontsUrl'] );
		$this->assertSame( 'main, #main, #content, [role="main"]', $cfg['fixes']['skip_target'] );
		$this->assertStringContainsString( '<style id="rm-a11y-tokens">', $head );
		$this->assertStringContainsString( '--rm-a11y-primary:#1F4E79', $head );
	}

	public function test_early_restore_snippet_printed(): void {
		$head = $this->head();
		$this->assertStringContainsString( '<script id="rm-a11y-restore" data-no-optimize="1" data-no-defer="1" data-cfasync="false" nowprocket>', $head );
		$this->assertLessThan( strpos( $head, 'rm-a11y-restore' ), strpos( $head, 'rm-a11y-config' ), 'after the config' );
		$this->assertStringContainsString( "localStorage.getItem('rm_a11y')", $head );
	}

	public function test_tokens_use_elementor_globals_when_enabled(): void {
		$this->assertStringNotContainsString( 'e-global-color', Frontend::tokens_css() );
		$this->save( array( 'design' => array( 'use_elementor_globals' => true ) ) );
		$css = Frontend::tokens_css();
		$this->assertStringContainsString( '--rm-a11y-primary:var(--e-global-color-primary, #1F4E79)', $css );
		$this->assertStringContainsString( '--rm-a11y-text:var(--e-global-color-text, #1B2430)', $css );
	}

	public function test_assets_enqueued_deferred_on_public_pages(): void {
		Frontend::enqueue();
		foreach ( array( 'rm-a11y', 'rm-a11y-fixes' ) as $handle ) {
			$this->assertTrue( wp_script_is( $handle, 'enqueued' ), $handle );
			$this->assertSame( 'defer', wp_scripts()->get_data( $handle, 'strategy' ) );
		}
		$this->assertTrue( wp_style_is( 'rm-a11y', 'enqueued' ) );
	}

	public function test_config_carries_plugin_colours_for_the_elementor_fallback(): void {
		update_option( Settings::OPTION, Settings::sanitize( array( 'design' => array( 'use_elementor_globals' => true ) ), Settings::all() ) );
		$design = Frontend::config()['design'];
		$this->assertTrue( $design['globals'] );
		$this->assertSame( '#1F4E79', $design['primary'] );
		$this->assertSame( '#FFFFFF', $design['on_primary'] );
	}

	public function test_own_scripts_excluded_from_optimizers(): void {
		$head = get_echo( 'wp_head' );
		$this->assertMatchesRegularExpression( '~<script(?=[^>]*id="rm-a11y-config")(?=[^>]*data-no-optimize="1")(?=[^>]*data-cfasync="false")~', $head );
		$this->assertMatchesRegularExpression( '~<script(?=[^>]*id="rm-a11y-restore")(?=[^>]*data-no-optimize="1")(?=[^>]*nowprocket)~', $head );
		$this->assertContains( 'rm-accessibility-toolkit', apply_filters( 'rocket_delay_js_exclusions', array() ) );
		$this->assertContains( 'rmA11yConfig', apply_filters( 'rocket_delay_js_exclusions', array() ) );
		$this->assertContains( 'rm-accessibility-toolkit', apply_filters( 'litespeed_optm_js_defer_exc', array() ) );
	}

	public function test_audit_view_ignores_the_choices_stored_in_the_browser(): void {
		$_GET['rm_a11y_audit'] = '1';
		$head                  = $this->head();
		unset( $_GET['rm_a11y_audit'] );
		$this->assertStringContainsString( '"remember":false', $head );
		$this->assertStringContainsString( '"remember":true', $this->head() );
	}
}
