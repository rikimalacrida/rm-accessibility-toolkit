<?php
namespace RM\A11yToolkit\Tests\Integration;

use RM\A11yToolkit\Settings;

class UninstallTest extends \WP_UnitTestCase {

	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'rm-accessibility-toolkit/rm-accessibility-toolkit.php' );
		}
		include RM_A11Y_DIR . 'uninstall.php';
	}

	public function test_keeps_data_by_default(): void {
		update_option( Settings::OPTION, array( 'remember' => false ) );
		$this->uninstall();
		$this->assertSame( array( 'remember' => false ), get_option( Settings::OPTION ) );
	}

	public function test_removes_all_when_enabled(): void {
		global $wpdb;
		update_option( Settings::OPTION, array( 'delete_data_on_uninstall' => true ) );
		update_option( 'rm_a11y_other', 1 );
		set_transient( 'rm_a11y_cache', 1, 60 );
		update_user_meta( 1, 'rm_a11y_seen', 1 );
		update_option( 'rm_cc_settings', array( 'keep' => 1 ) );
		$this->uninstall();
		$left = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'rm\\_a11y\\_%' OR option_name LIKE '\\_transient\\_rm\\_a11y\\_%' OR option_name LIKE '\\_transient\\_timeout\\_rm\\_a11y\\_%'" );
		$this->assertSame( array(), $left );
		$this->assertSame( '', get_user_meta( 1, 'rm_a11y_seen', true ) );
		$this->assertSame( array( 'keep' => 1 ), get_option( 'rm_cc_settings' ), 'the cookie plugin data is not touched' );
	}
}
