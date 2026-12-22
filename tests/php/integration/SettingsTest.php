<?php
namespace RM\A11yToolkit\Tests\Integration;

use RM\A11yToolkit\Settings;

class SettingsTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function test_defaults(): void {
		$d = Settings::defaults();
		$this->assertSame( array( 'text_size', 'spacing', 'line_height', 'readable_font', 'dyslexia_font', 'contrast', 'invert', 'grayscale', 'saturation', 'underline_links', 'big_cursor', 'reading_guide', 'stop_animations', 'hide_images' ), Settings::TOOLS );
		$this->assertSame( Settings::TOOLS, $d['tools'] );
		$this->assertSame( array( 'enabled' => true, 'position' => 'bottom-left', 'size' => 48, 'offset' => 16 ), $d['launcher'] );
		$this->assertTrue( $d['remember'] );
		$this->assertSame( '', $d['statement_url'] );
		$this->assertSame( 'main, #main, #content, [role="main"]', $d['fixes']['skip_target'] );
		$this->assertFalse( $d['fixes']['focus_outline'] );
		$this->assertTrue( $d['fixes']['positive_tabindex'] );
		$this->assertSame( '#1F4E79', $d['design']['primary'] );
		$this->assertSame( 99991, $d['design']['z_index'] );
		$this->assertSame( array( 'title', 'reset', 'statement', 'launcher_label', 'skip_link', 'new_window' ), array_keys( $d['texts'] ) );
		$this->assertFalse( $d['delete_data_on_uninstall'] );
		$this->assertSame( Settings::defaults(), Settings::all() );
	}

	public function test_unknown_tool_dropped(): void {
		$out = Settings::sanitize( array( 'tools' => array( 'contrast', 'nope', '<b>', 'text_size', 'contrast' ) ), Settings::defaults() );
		$this->assertSame( array( 'text_size', 'contrast' ), $out['tools'], 'known, unique, canonical order' );
		$out = Settings::sanitize( array( 'tools' => array( '' ) ), Settings::defaults() );
		$this->assertSame( array(), $out['tools'], 'sentinel clears the list' );
	}

	public function test_size_and_offset_clamped(): void {
		$out = Settings::sanitize( array( 'launcher' => array( 'size' => 200, 'offset' => -5, 'position' => 'top-center' ) ), Settings::defaults() );
		$this->assertSame( 64, $out['launcher']['size'] );
		$this->assertSame( 0, $out['launcher']['offset'] );
		$this->assertSame( 'bottom-left', $out['launcher']['position'] );
		$out = Settings::sanitize( array( 'launcher' => array( 'size' => 10, 'offset' => 99, 'position' => 'middle-right' ) ), Settings::defaults() );
		$this->assertSame( 40, $out['launcher']['size'] );
		$this->assertSame( 64, $out['launcher']['offset'] );
		$this->assertSame( 'middle-right', $out['launcher']['position'] );
	}

	public function test_statement_url_sanitized(): void {
		$out = Settings::sanitize( array( 'statement_url' => 'javascript:alert(1)' ), Settings::defaults() );
		$this->assertSame( '', $out['statement_url'] );
		$out = Settings::sanitize( array( 'statement_url' => 'https://example.org/dichiarazione accessibilita/' ), Settings::defaults() );
		$this->assertSame( 'https://example.org/dichiarazione%20accessibilita/', $out['statement_url'] );
	}

	public function test_skip_target_selector_sanitized(): void {
		$out = Settings::sanitize( array( 'fixes' => array( 'skip_target' => '<script>x</script>main, #content { color:red }' ) ), Settings::defaults() );
		$this->assertStringNotContainsString( '<', $out['fixes']['skip_target'] );
		$this->assertStringNotContainsString( '{', $out['fixes']['skip_target'] );
		$this->assertStringContainsString( 'main, #content', $out['fixes']['skip_target'] );
		$out = Settings::sanitize( array( 'fixes' => array( 'skip_target' => '   ' ) ), Settings::defaults() );
		$this->assertSame( 'main, #main, #content, [role="main"]', $out['fixes']['skip_target'] );
	}

	public function test_unchecked_checkboxes_save_false_and_colors_validated(): void {
		$out = Settings::sanitize( array( '_bools' => array( 'remember', 'launcher.enabled', 'fixes.lang' ), 'design' => array( 'primary' => 'red', 'text' => '#000000', 'radius' => 99 ) ), Settings::defaults() );
		$this->assertFalse( $out['remember'] );
		$this->assertFalse( $out['launcher']['enabled'] );
		$this->assertFalse( $out['fixes']['lang'] );
		$this->assertTrue( $out['fixes']['skip_link'] );
		$this->assertSame( '#1F4E79', $out['design']['primary'] );
		$this->assertSame( '#000000', $out['design']['text'] );
		$this->assertSame( 24, $out['design']['radius'] );
	}

	public function test_new_window_notice_keeps_its_leading_space(): void {
		$out = Settings::sanitize( array( 'texts' => array( 'new_window' => '(nuova finestra)<b>' ) ), Settings::defaults() );
		$this->assertSame( ' (nuova finestra)', $out['texts']['new_window'], 'appended to the link text, so it starts with a space' );
		$out = Settings::sanitize( array( 'texts' => array( 'new_window' => '  ' ) ), Settings::defaults() );
		$this->assertSame( '', $out['texts']['new_window'] );
	}
}
