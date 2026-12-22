<?php
/**
 * Shortcode [rm_accessibility]: a link that opens the panel.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcodes.
 */
final class Shortcodes {

	/**
	 * Register.
	 */
	public static function boot(): void {
		add_shortcode( 'rm_accessibility', array( self::class, 'shortcode' ) );
	}

	/**
	 * Shortcode handler.
	 *
	 * @param array|string $atts Attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'text'  => __( 'Accessibility', 'rm-accessibility-toolkit' ),
				'class' => '',
			),
			(array) $atts,
			'rm_accessibility'
		);
		return self::link( (string) $atts['text'], (string) $atts['class'] );
	}

	/**
	 * Opener link markup (also used by the Elementor widget).
	 *
	 * @param string $text  Visible text.
	 * @param string $extra Extra classes.
	 * @param string $icon  Optional icon markup, already safe; marked aria-hidden by the caller.
	 */
	public static function link( string $text, string $extra = '', string $icon = '' ): string {
		$classes = trim( 'rm-open-a11y ' . implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', $extra, -1, PREG_SPLIT_NO_EMPTY ) ) ) );
		return '<a href="#accessibilita" class="' . esc_attr( $classes ) . '">' . $icon . esc_html( $text ) . '</a>';
	}
}
