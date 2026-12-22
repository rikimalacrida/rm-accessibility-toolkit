<?php
/**
 * Elementor integration: the accessibility button widget.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into Elementor when it is active (the hook never fires otherwise).
 */
final class Integration {

	/**
	 * Register hooks.
	 */
	public static function boot(): void {
		add_action( 'elementor/widgets/register', array( self::class, 'register_widgets' ) );
	}

	/**
	 * Register our widget.
	 *
	 * @param object $manager Elementor widgets manager.
	 */
	public static function register_widgets( $manager ): void {
		$manager->register( new A11yButtonWidget() );
	}
}
