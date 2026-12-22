<?php
/**
 * Plugin bootstrap: wires every component's hooks.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook everything. Runs on plugins_loaded.
	 */
	public function boot(): void {
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'rest_api_init', array( Statement::class, 'register_rest' ) );
		Frontend::boot();
		Shortcodes::boot();
		Multilingual::boot();
		Elementor\Integration::boot();
		Updater::boot();
		if ( is_admin() ) {
			Admin\Admin::boot();
		}
		do_action( 'rm_a11y_booted' );
	}

	/**
	 * Translations (on init, never earlier).
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'rm-accessibility-toolkit', false, dirname( plugin_basename( RM_A11Y_FILE ) ) . '/languages' );
	}
}
