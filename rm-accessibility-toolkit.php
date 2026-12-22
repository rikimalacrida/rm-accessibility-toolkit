<?php
/**
 * Plugin Name:       Accessibility Toolkit
 * Description:       Accessibility panel for visitors (text, colours, navigation, distractions) and automatic fixes for common problems, with Elementor support.
 * Version:           0.1.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Tested up to:      7.2
 * Author:            RM
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rm-accessibility-toolkit
 * Domain Path:       /languages
 * Update URI:        https://github.com/rikimalacrida/rm-accessibility-toolkit
 *
 * @package RM\A11yToolkit
 */

defined( 'ABSPATH' ) || exit;

define( 'RM_A11Y_VERSION', '0.1.1' );
define( 'RM_A11Y_FILE', __FILE__ );
define( 'RM_A11Y_DIR', __DIR__ . '/' );
define( 'RM_A11Y_URL', function_exists( 'plugin_dir_url' ) ? plugin_dir_url( __FILE__ ) : '' );
define( 'RM_A11Y_REPO_URL', 'https://github.com/rikimalacrida/rm-accessibility-toolkit/' );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'RM\\A11yToolkit\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = RM_A11Y_DIR . 'includes/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

if ( function_exists( 'add_action' ) ) {
	add_action( 'plugins_loaded', array( \RM\A11yToolkit\Plugin::instance(), 'boot' ) );
}
