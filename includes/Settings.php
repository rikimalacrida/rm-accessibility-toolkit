<?php
/**
 * Settings: one option, defaults, sanitizing.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit;

defined( 'ABSPATH' ) || exit;

/**
 * Settings access and sanitizing.
 */
final class Settings {

	const OPTION      = 'rm_a11y_settings';
	const TOOLS       = array( 'text_size', 'spacing', 'line_height', 'readable_font', 'dyslexia_font', 'contrast', 'invert', 'grayscale', 'saturation', 'underline_links', 'big_cursor', 'reading_guide', 'stop_animations', 'hide_images' );
	const POSITIONS   = array( 'bottom-left', 'bottom-right', 'middle-left', 'middle-right' );
	const FIX_FLAGS   = array( 'skip_link', 'lang', 'icon_labels', 'iframe_titles', 'form_labels', 'new_window', 'viewport_zoom', 'positive_tabindex', 'focus_outline' );
	const SKIP_TARGET = 'main, #main, #content, [role="main"]';

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		return array(
			'tools'                    => self::TOOLS,
			'launcher'                 => array(
				'enabled'  => true,
				'position' => 'bottom-left',
				'size'     => 48,
				'offset'   => 16,
			),
			'remember'                 => true,
			'statement_url'            => '',
			'statement_page_id'        => 0,
			'fixes'                    => array(
				'skip_link'         => true,
				'skip_target'       => self::SKIP_TARGET,
				'lang'              => true,
				'icon_labels'       => true,
				'iframe_titles'     => true,
				'form_labels'       => true,
				'new_window'        => true,
				'viewport_zoom'     => true,
				'positive_tabindex' => true,
				'focus_outline'     => false,
			),
			'design'                   => array(
				'primary'               => '#1F4E79',
				'on_primary'            => '#FFFFFF',
				'background'            => '#FFFFFF',
				'text'                  => '#1B2430',
				'radius'                => 8,
				'z_index'               => 99991,
				'font_family'           => 'inherit',
				'use_elementor_globals' => false,
			),
			'texts'                    => self::default_texts(),
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Default visitor texts (English source strings; Italian via translation).
	 */
	public static function default_texts(): array {
		return array(
			'title'          => __( 'Accessibility', 'rm-accessibility-toolkit' ),
			'reset'          => __( 'Reset', 'rm-accessibility-toolkit' ),
			'statement'      => __( 'Accessibility statement', 'rm-accessibility-toolkit' ),
			'launcher_label' => __( 'Accessibility tools', 'rm-accessibility-toolkit' ),
			'skip_link'      => __( 'Skip to content', 'rm-accessibility-toolkit' ),
			'new_window'     => __( ' (opens in a new window)', 'rm-accessibility-toolkit' ),
		);
	}

	/**
	 * Tool labels, in tool order.
	 */
	public static function tool_labels(): array {
		return array(
			'text_size'       => __( 'Text size', 'rm-accessibility-toolkit' ),
			'spacing'         => __( 'Text spacing', 'rm-accessibility-toolkit' ),
			'line_height'     => __( 'Line height', 'rm-accessibility-toolkit' ),
			'readable_font'   => __( 'Readable font', 'rm-accessibility-toolkit' ),
			'dyslexia_font'   => __( 'Dyslexia font', 'rm-accessibility-toolkit' ),
			'contrast'        => __( 'High contrast', 'rm-accessibility-toolkit' ),
			'invert'          => __( 'Invert colours', 'rm-accessibility-toolkit' ),
			'grayscale'       => __( 'Grayscale', 'rm-accessibility-toolkit' ),
			'saturation'      => __( 'Reduce saturation', 'rm-accessibility-toolkit' ),
			'underline_links' => __( 'Underline links', 'rm-accessibility-toolkit' ),
			'big_cursor'      => __( 'Big cursor', 'rm-accessibility-toolkit' ),
			'reading_guide'   => __( 'Reading guide', 'rm-accessibility-toolkit' ),
			'stop_animations' => __( 'Stop animations', 'rm-accessibility-toolkit' ),
			'hide_images'     => __( 'Hide images', 'rm-accessibility-toolkit' ),
		);
	}

	/**
	 * Saved settings merged over defaults.
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return self::merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Read one value with a dotted key.
	 *
	 * @param string $dotted_key Key such as launcher.position.
	 * @param mixed  $fallback   Fallback.
	 * @return mixed
	 */
	public static function get( string $dotted_key, $fallback = null ) {
		$value = self::all();
		foreach ( explode( '.', $dotted_key ) as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return $fallback;
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/**
	 * Visitor texts for output, translated by multilingual plugins.
	 */
	public static function texts(): array {
		return (array) apply_filters( 'rm_a11y_texts', (array) self::get( 'texts' ) );
	}

	/**
	 * Sanitize a (possibly partial) submission and merge it into the current settings.
	 *
	 * @param array $input   Raw input.
	 * @param array $current Current settings.
	 */
	public static function sanitize( array $input, array $current ): array {
		$out   = self::merge( self::defaults(), $current );
		$bools = isset( $input['_bools'] ) && is_array( $input['_bools'] ) ? array_map( 'strval', $input['_bools'] ) : array();
		unset( $input['_bools'] );
		foreach ( $bools as $path ) {
			$parts = explode( '.', $path );
			if ( 1 === count( $parts ) && ! isset( $input[ $parts[0] ] ) ) {
				$input[ $parts[0] ] = false;
			} elseif ( 2 === count( $parts ) && ! isset( $input[ $parts[0] ][ $parts[1] ] ) ) {
				$input[ $parts[0] ]              = isset( $input[ $parts[0] ] ) && is_array( $input[ $parts[0] ] ) ? $input[ $parts[0] ] : array();
				$input[ $parts[0] ][ $parts[1] ] = false;
			}
		}

		if ( isset( $input['tools'] ) && is_array( $input['tools'] ) ) {
			$wanted       = array_map( 'strval', $input['tools'] );
			$out['tools'] = array_values( array_intersect( self::TOOLS, $wanted ) );
		}
		foreach ( array( 'remember', 'delete_data_on_uninstall' ) as $flag ) {
			if ( array_key_exists( $flag, $input ) ) {
				$out[ $flag ] = self::bool( $input[ $flag ] );
			}
		}
		if ( isset( $input['statement_page_id'] ) ) {
			$out['statement_page_id'] = absint( $input['statement_page_id'] );
		}
		if ( isset( $input['statement_url'] ) ) {
			$out['statement_url'] = esc_url_raw( trim( (string) $input['statement_url'] ), array( 'http', 'https' ) );
		}
		if ( isset( $input['launcher'] ) && is_array( $input['launcher'] ) ) {
			$in = $input['launcher'];
			if ( array_key_exists( 'enabled', $in ) ) {
				$out['launcher']['enabled'] = self::bool( $in['enabled'] );
			}
			if ( isset( $in['position'] ) ) {
				$out['launcher']['position'] = in_array( $in['position'], self::POSITIONS, true ) ? $in['position'] : 'bottom-left';
			}
			if ( isset( $in['size'] ) ) {
				$out['launcher']['size'] = self::clamp( $in['size'], 40, 64 );
			}
			if ( isset( $in['offset'] ) ) {
				$out['launcher']['offset'] = self::clamp( $in['offset'], 0, 64 );
			}
		}
		if ( isset( $input['fixes'] ) && is_array( $input['fixes'] ) ) {
			foreach ( self::FIX_FLAGS as $flag ) {
				if ( array_key_exists( $flag, $input['fixes'] ) ) {
					$out['fixes'][ $flag ] = self::bool( $input['fixes'][ $flag ] );
				}
			}
			if ( isset( $input['fixes']['skip_target'] ) ) {
				$out['fixes']['skip_target'] = self::selector( (string) $input['fixes']['skip_target'] );
			}
		}
		if ( isset( $input['design'] ) && is_array( $input['design'] ) ) {
			$out['design'] = self::sanitize_design( $input['design'], $out['design'] );
		}
		if ( isset( $input['texts'] ) && is_array( $input['texts'] ) ) {
			foreach ( array_keys( self::default_texts() ) as $key ) {
				if ( isset( $input['texts'][ $key ] ) && is_scalar( $input['texts'][ $key ] ) ) {
					$value                = (string) $input['texts'][ $key ];
					$out['texts'][ $key ] = 'new_window' === $key ? self::notice( $value ) : sanitize_text_field( $value );
				}
			}
		}
		// Texts equal to the default are not stored, so they follow the site language.
		$out['texts'] = array_diff_assoc( $out['texts'], self::default_texts() );
		if ( array() === $out['texts'] ) {
			unset( $out['texts'] );
		}
		return $out;
	}

	/**
	 * New-window notice: plain text appended to link text, so it keeps one leading space.
	 *
	 * @param string $value Raw value.
	 */
	private static function notice( string $value ): string {
		$value = trim( wp_strip_all_tags( $value ) );
		return '' === $value ? '' : ' ' . $value;
	}

	/**
	 * Design group.
	 *
	 * @param array $in  Input.
	 * @param array $cur Current.
	 */
	private static function sanitize_design( array $in, array $cur ): array {
		foreach ( array( 'primary', 'on_primary', 'background', 'text' ) as $color ) {
			if ( isset( $in[ $color ] ) ) {
				$clean         = sanitize_hex_color( (string) $in[ $color ] );
				$cur[ $color ] = $clean ? $clean : $cur[ $color ];
			}
		}
		if ( isset( $in['radius'] ) ) {
			$cur['radius'] = self::clamp( $in['radius'], 0, 24 );
		}
		if ( isset( $in['z_index'] ) ) {
			$cur['z_index'] = self::clamp( $in['z_index'], 1, 2147483647 );
		}
		if ( isset( $in['font_family'] ) ) {
			$font               = trim( preg_replace( '/[^A-Za-z0-9 ,"\'\-]/', '', sanitize_text_field( (string) $in['font_family'] ) ) );
			$cur['font_family'] = '' === $font ? 'inherit' : $font;
		}
		if ( array_key_exists( 'use_elementor_globals', $in ) ) {
			$cur['use_elementor_globals'] = self::bool( $in['use_elementor_globals'] );
		}
		return $cur;
	}

	/**
	 * A CSS selector list without markup or declaration blocks.
	 *
	 * @param string $value Raw selector.
	 */
	private static function selector( string $value ): string {
		$value = wp_strip_all_tags( $value );
		$value = preg_replace( '/\{[^}]*\}?|[{}<>;\\\\]/', '', $value );
		$value = trim( preg_replace( '/\s+/', ' ', (string) $value ), ' ,' );
		return '' === $value ? self::SKIP_TARGET : $value;
	}

	/**
	 * Recursive merge: associative arrays merge, lists are replaced.
	 *
	 * @param array $base Base.
	 * @param array $over Overrides.
	 */
	public static function merge( array $base, array $over ): array {
		foreach ( $over as $key => $value ) {
			if ( isset( $base[ $key ] ) && is_array( $base[ $key ] ) && is_array( $value ) && self::is_assoc( $base[ $key ] ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Whether an array is associative (a non-empty list is not).
	 *
	 * @param array $value Array.
	 */
	private static function is_assoc( array $value ): bool {
		return array() !== $value && array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}

	/**
	 * Integer clamp.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Min.
	 * @param int   $max   Max.
	 */
	private static function clamp( $value, int $min, int $max ): int {
		return max( $min, min( $max, (int) $value ) );
	}

	/**
	 * Boolean helper.
	 *
	 * @param mixed $value Value.
	 */
	private static function bool( $value ): bool {
		return in_array( $value, array( true, 1, '1', 'on', 'yes', 'true' ), true );
	}
}
