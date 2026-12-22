<?php
namespace RM\A11yToolkit\Tests\Integration;

use RM\A11yToolkit\Admin\Admin;
use RM\A11yToolkit\Admin\SettingsPage;
use RM\A11yToolkit\Settings;

class AdminTest extends \WP_UnitTestCase {

	private $admin_id;

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
		set_current_screen( 'dashboard' );
	}

	public function tear_down(): void {
		unset( $_GET['tab'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_menu_requires_manage_options(): void {
		remove_all_actions( 'toplevel_page_rm-a11y' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Admin::menu();
		$this->assertFalse( has_action( 'toplevel_page_rm-a11y' ), 'no page callback for editors' );
		wp_set_current_user( $this->admin_id );
		Admin::menu();
		$this->assertNotFalse( has_action( 'toplevel_page_rm-a11y' ) );
		global $menu;
		$entry = array_values( array_filter( (array) $menu, static fn( $m ) => 'rm-a11y' === ( $m[2] ?? '' ) ) );
		$this->assertSame( 'dashicons-universal-access-alt', $entry[0][6] );
		$this->assertSame( 'manage_options', $entry[0][1] );
	}

	public function test_settings_registered_with_sanitizer(): void {
		Admin::register_settings();
		$registered = get_registered_settings();
		$this->assertSame( 'rm_a11y', $registered[ Settings::OPTION ]['group'] );
		$clean = sanitize_option( Settings::OPTION, array( 'launcher' => array( 'size' => 500 ) ) );
		$this->assertSame( 64, $clean['launcher']['size'] );
	}

	public function test_warning_present_on_every_tab(): void {
		$warning = 'da solo non rende il sito conforme alle norme di accessibilità (WCAG, European Accessibility Act, Legge Stanca)';
		foreach ( array( 'panel', 'fixes', 'design', 'texts', 'tools' ) as $tab ) {
			$_GET['tab'] = $tab;
			$html        = get_echo( array( SettingsPage::class, 'render' ) );
			$this->assertStringContainsString( $warning, $html, $tab );
			$this->assertStringContainsString( 'nav-tab-active', $html, $tab );
			if ( 'tools' !== $tab ) {
				$this->assertMatchesRegularExpression( '~name=["\']option_page["\'] value=["\']rm_a11y["\']~', $html, $tab );
			}
		}
	}

	public function test_panel_tab_lists_tools_in_fixed_order_with_sentinel(): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'tools' => array( 'contrast', 'spacing' ) ) ) );
		$_GET['tab'] = 'panel';
		$html        = get_echo( array( SettingsPage::class, 'render' ) );
		preg_match_all( '~name="rm_a11y_settings\[tools\]\[\]" value="([a-z_]*)"~', $html, $m );
		$this->assertSame( array_merge( array( '' ), Settings::TOOLS ), $m[1], 'sentinel first, then every tool in the fixed order' );
		$this->assertMatchesRegularExpression( '~value="contrast"\s+checked~', $html );
		$this->assertDoesNotMatchRegularExpression( '~value="invert"\s+checked~', $html );
		$this->assertStringContainsString( 'name="rm_a11y_settings[launcher][position]"', $html );
		$this->assertStringContainsString( 'name="rm_a11y_settings[statement_url]"', $html );
	}

	public function test_unchecking_every_tool_saves_an_empty_list(): void {
		$clean = Admin::sanitize_option( array( 'tools' => array( '' ) ) );
		$this->assertSame( array(), $clean['tools'] );
	}

	public function test_import_invalid_json_keeps_settings(): void {
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'remember' => false ) ) );
		$this->assertWPError( Admin::import_json( '{not json' ) );
		$this->assertWPError( Admin::import_json( '{"plugin":"rm-cookie-consent","settings":{"remember":true}}' ) );
		$this->assertWPError( Admin::import_json( '{"plugin":"rm-accessibility-toolkit","settings":"x"}' ) );
		$this->assertFalse( Settings::get( 'remember' ) );
	}

	public function test_export_roundtrip(): void {
		update_option(
			Settings::OPTION,
			Settings::merge(
				Settings::all(),
				array(
					'tools'    => array( 'text_size', 'contrast' ),
					'launcher' => array( 'position' => 'bottom-right' ),
				)
			)
		);
		$payload = Admin::export_payload();
		$this->assertSame( array( 'plugin', 'version', 'exported_at', 'settings' ), array_keys( $payload ) );
		$this->assertSame( 'rm-accessibility-toolkit', $payload['plugin'] );
		$json = wp_json_encode( $payload );
		delete_option( Settings::OPTION );
		$this->assertSame( 'bottom-left', Settings::get( 'launcher.position' ) );
		$this->assertTrue( Admin::import_json( $json ) );
		$this->assertSame( array( 'text_size', 'contrast' ), Settings::get( 'tools' ) );
		$this->assertSame( 'bottom-right', Settings::get( 'launcher.position' ) );
		$this->assertTrue( Admin::import_json( '{"plugin":"rm-accessibility-toolkit","settings":{"launcher":{"size":999},"statement_url":"javascript:alert(1)"}}' ), 'imported values are sanitized' );
		$this->assertSame( 64, Settings::get( 'launcher.size' ) );
		$this->assertSame( '', Settings::get( 'statement_url' ) );
	}

	public function test_handlers_require_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( \WPDieException::class );
		Admin::handle_export();
	}

	public function test_low_contrast_colours_warned_on_save(): void {
		global $wp_settings_errors;
		$wp_settings_errors = array();
		Admin::sanitize_option( array( 'design' => array( 'primary' => '#6EC1E4', 'on_primary' => '#FFFFFF', 'background' => '#FFFFFF', 'text' => '#1B2430' ) ) );
		$codes = wp_list_pluck( get_settings_errors( 'rm_a11y' ), 'code' );
		$this->assertContains( 'rm_a11y_contrast', $codes );
		$wp_settings_errors = array();
		Admin::sanitize_option( array( 'design' => array( 'primary' => '#1F4E79', 'on_primary' => '#FFFFFF', 'background' => '#FFFFFF', 'text' => '#1B2430' ) ) );
		$this->assertNotContains( 'rm_a11y_contrast', wp_list_pluck( get_settings_errors( 'rm_a11y' ), 'code' ) );
	}
}
