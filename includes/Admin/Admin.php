<?php
/**
 * Admin wiring: menu, settings registration, assets, import/export.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit\Admin;

use RM\A11yToolkit\Contrast;
use RM\A11yToolkit\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin controller.
 */
final class Admin {

	const CAP = 'manage_options';

	/**
	 * Register hooks.
	 */
	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_rm_a11y_export_settings', array( self::class, 'handle_export' ) );
		add_action( 'admin_post_rm_a11y_import_settings', array( self::class, 'handle_import' ) );
		add_action( 'admin_post_rm_a11y_save_statement', array( StatementPage::class, 'handle_save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RM_A11Y_FILE ), array( self::class, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu(): void {
		add_menu_page( __( 'Accessibility Toolkit', 'rm-accessibility-toolkit' ), __( 'Accessibility Toolkit', 'rm-accessibility-toolkit' ), self::CAP, 'rm-a11y', array( SettingsPage::class, 'render' ), 'dashicons-universal-access-alt', 82 );
		add_submenu_page( 'rm-a11y', __( 'Accessibility Toolkit', 'rm-accessibility-toolkit' ), __( 'Settings', 'rm-accessibility-toolkit' ), self::CAP, 'rm-a11y', array( SettingsPage::class, 'render' ) );
		add_submenu_page( 'rm-a11y', __( 'Accessibility statement', 'rm-accessibility-toolkit' ), __( 'Statement', 'rm-accessibility-toolkit' ), self::CAP, StatementPage::SLUG, array( StatementPage::class, 'render' ) );
	}

	/**
	 * One option, one sanitizer.
	 */
	public static function register_settings(): void {
		register_setting(
			'rm_a11y',
			Settings::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( self::class, 'sanitize_option' ),
				'show_in_rest'      => false,
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitizer for the option (a tab submits only its own fields; they merge into the current settings).
	 *
	 * @param mixed $input Raw input.
	 */
	public static function sanitize_option( $input ): array {
		$clean = Settings::sanitize( is_array( $input ) ? wp_unslash( $input ) : array(), Settings::all() );
		self::warn_low_contrast( $clean['design'] );
		return $clean;
	}

	/**
	 * Warn when the panel colours fall below WCAG AA (4.5:1): the panel itself must stay accessible.
	 *
	 * @param array $design Design settings.
	 */
	private static function warn_low_contrast( array $design ): void {
		$pairs = array(
			array( $design['on_primary'], $design['primary'] ),
			array( $design['text'], $design['background'] ),
		);
		foreach ( $pairs as $pair ) {
			if ( Contrast::ratio( (string) $pair[0], (string) $pair[1] ) < 4.5 ) {
				add_settings_error(
					'rm_a11y',
					'rm_a11y_contrast',
					__( 'Some panel colours have a contrast below 4.5:1 (WCAG AA): the panel may be hard to read. Choose darker or lighter colours.', 'rm-accessibility-toolkit' ),
					'warning'
				);
				return;
			}
		}
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'panel' ) ) . '">' . esc_html__( 'Settings', 'rm-accessibility-toolkit' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings page URL for a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 */
	public static function url( string $tab, array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'rm-a11y',
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Assets on our page only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( string $hook ): void {
		if ( str_ends_with( $hook, '_page_' . StatementPage::SLUG ) ) {
			wp_enqueue_style( 'rm-a11y-admin', RM_A11Y_URL . 'assets/admin/admin.css', array(), RM_A11Y_VERSION );
			wp_enqueue_script( 'rm-a11y-audit', RM_A11Y_URL . 'assets/admin/audit.js', array(), RM_A11Y_VERSION, true );
			wp_add_inline_script( 'rm-a11y-audit', 'window.rmA11yAudit = ' . wp_json_encode( StatementPage::script_data() ) . ';', 'before' );
			return;
		}
		if ( 'toplevel_page_rm-a11y' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'rm-a11y-admin', RM_A11Y_URL . 'assets/admin/admin.css', array(), RM_A11Y_VERSION );
		wp_enqueue_script( 'rm-a11y-admin', RM_A11Y_URL . 'assets/admin/admin.js', array( 'wp-color-picker' ), RM_A11Y_VERSION, true );
	}

	/**
	 * Capability + nonce gate for admin-post actions.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rm-accessibility-toolkit' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Export payload.
	 */
	public static function export_payload(): array {
		return array(
			'plugin'      => 'rm-accessibility-toolkit',
			'version'     => RM_A11Y_VERSION,
			'exported_at' => gmdate( 'c' ),
			'settings'    => Settings::all(),
		);
	}

	/**
	 * Download the export.
	 */
	public static function handle_export(): void {
		self::guard( 'rm_a11y_export_settings' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rm-accessibility-toolkit-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( self::export_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Import settings from an export (sanitized like a form save).
	 *
	 * @param string $json File contents.
	 * @return true|\WP_Error
	 */
	public static function import_json( string $json ) {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || ( $data['plugin'] ?? '' ) !== 'rm-accessibility-toolkit' || ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return new \WP_Error( 'rm_a11y_import', __( 'This file is not an Accessibility Toolkit settings export.', 'rm-accessibility-toolkit' ) );
		}
		update_option( Settings::OPTION, Settings::sanitize( $data['settings'], Settings::all() ) );
		return true;
	}

	/**
	 * Handle the import form.
	 */
	public static function handle_import(): void {
		self::guard( 'rm_a11y_import_settings' );
		$file = $_FILES['rm_a11y_import'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing -- nonce checked in guard(); file validated below and read as text only.
		$msg  = 'import-error';
		if ( is_array( $file ) && UPLOAD_ERR_OK === (int) $file['error'] && is_uploaded_file( $file['tmp_name'] ) && (int) $file['size'] <= 1048576 ) {
			$result = self::import_json( (string) file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded temp file.
			$msg    = true === $result ? 'imported' : 'import-error';
		}
		wp_safe_redirect( self::url( 'tools', array( 'rm-a11y-msg' => $msg ) ) );
		exit;
	}
}
