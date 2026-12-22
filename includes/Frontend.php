<?php
/**
 * Visitor output: config, design tokens, assets and the panel markup.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend output.
 */
final class Frontend {

	/**
	 * Hooks.
	 */
	public static function boot(): void {
		add_action( 'wp_head', array( self::class, 'print_head' ), 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_footer', array( self::class, 'print_markup' ), 5 );
		add_filter( 'script_loader_tag', array( self::class, 'script_tag' ), 10, 2 );
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_exclude_defer_js', 'rocket_exclude_js', 'rocket_exclude_inline_js', 'litespeed_optm_js_defer_exc', 'litespeed_optimize_js_excludes' ) as $filter ) {
			add_filter( $filter, array( self::class, 'optimizer_exclusions' ) );
		}
	}

	/**
	 * Attributes that tell optimizers (WP Rocket, LiteSpeed, Autoptimize, Cloudflare Rocket
	 * Loader) to leave a script alone: saved choices (contrast, fonts) must apply at once.
	 */
	const NO_OPTIMIZE = ' data-no-optimize="1" data-no-defer="1" data-cfasync="false" nowprocket';

	/**
	 * Keep our scripts out of optimizers that delay, defer or combine scripts.
	 *
	 * @param mixed $patterns Patterns.
	 */
	public static function optimizer_exclusions( $patterns ): array {
		return array_merge( is_array( $patterns ) ? $patterns : array(), array( 'rm-accessibility-toolkit', 'rmA11yConfig', 'rm-a11y-' ) );
	}

	/**
	 * Mark our script tags for optimizers.
	 *
	 * @param string $tag    Tag.
	 * @param string $handle Handle.
	 */
	public static function script_tag( $tag, $handle ) {
		if ( ! in_array( $handle, array( 'rm-a11y', 'rm-a11y-fixes' ), true ) || ! is_string( $tag ) ) {
			return $tag;
		}
		return str_replace( '<script ', '<script' . self::NO_OPTIMIZE . ' ', $tag );
	}

	/**
	 * Configuration for a11y.js and fixes.js.
	 */
	public static function config(): array {
		$s      = Settings::all();
		$texts  = Settings::texts();
		$labels = array();
		foreach ( Settings::tool_labels() as $tool => $label ) {
			$labels[ $tool ] = $label;
		}
		$texts['labels'] = $labels;
		/* translators: %s: text size, e.g. 120%. */
		$texts['size'] = __( 'Text size: %s', 'rm-accessibility-toolkit' );
		/* translators: %s: tool name. */
		$texts['on'] = __( '%s: on', 'rm-accessibility-toolkit' );
		/* translators: %s: tool name. */
		$texts['off']       = __( '%s: off', 'rm-accessibility-toolkit' );
		$texts['resetDone'] = __( 'Settings reset', 'rm-accessibility-toolkit' );
		/* translators: %s: host name of the embedded page, e.g. www.youtube.com. */
		$texts['iframe_title'] = __( 'Embedded content from %s', 'rm-accessibility-toolkit' );
		return array(
			'tools'    => array_values( array_intersect( Settings::TOOLS, (array) $s['tools'] ) ),
			'remember' => (bool) $s['remember'] && empty( $_GET['rm_a11y_audit'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: the statement check ignores the choices stored in the browser.
			'lang'     => get_bloginfo( 'language' ),
			'fixes'    => $s['fixes'],
			'texts'    => $texts,
			'fontsUrl' => RM_A11Y_URL . 'assets/fonts/',
			// Plugin colours, for the fallback when Elementor global colours are too pale.
			'design'   => array(
				'globals'    => ! empty( $s['design']['use_elementor_globals'] ),
				'primary'    => sanitize_hex_color( $s['design']['primary'] ),
				'on_primary' => sanitize_hex_color( $s['design']['on_primary'] ),
				'text'       => sanitize_hex_color( $s['design']['text'] ),
				'background' => sanitize_hex_color( $s['design']['background'] ),
			),
		);
	}

	/**
	 * Inline config and design tokens in the head.
	 */
	public static function print_head(): void {
		if ( ! Context::is_public_page() ) {
			return;
		}
		echo '<script id="rm-a11y-config"' . self::NO_OPTIMIZE . '>window.rmA11yConfig = ' . wp_json_encode( self::config(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . ';</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attributes and JSON with JSON_HEX_TAG.
		$restore = (string) file_get_contents( RM_A11Y_DIR . 'assets/js/restore.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		echo '<script id="rm-a11y-restore"' . self::NO_OPTIMIZE . '>' . $restore . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static plugin file.
		echo '<style id="rm-a11y-tokens">' . self::tokens_css() . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values sanitized on save.
	}

	/**
	 * CSS custom properties from the design and launcher settings.
	 */
	public static function tokens_css(): string {
		$d    = Settings::get( 'design' );
		$l    = Settings::get( 'launcher' );
		$glob = ! empty( $d['use_elementor_globals'] );
		$wrap = static function ( string $token, string $value ) use ( $glob ): string {
			return $glob ? 'var(--e-global-color-' . $token . ', ' . $value . ')' : $value;
		};
		$vars = array(
			'--rm-a11y-primary'    => $wrap( 'primary', $d['primary'] ),
			'--rm-a11y-on-primary' => $d['on_primary'],
			'--rm-a11y-bg'         => $d['background'],
			'--rm-a11y-text'       => $wrap( 'text', $d['text'] ),
			'--rm-a11y-radius'     => (int) $d['radius'] . 'px',
			'--rm-a11y-z'          => (string) (int) $d['z_index'],
			'--rm-a11y-font'       => str_replace( array( '<', '>', '{', '}', ';' ), '', $d['font_family'] ),
			'--rm-a11y-launcher'   => (int) $l['size'] . 'px',
			'--rm-a11y-offset'     => (int) $l['offset'] . 'px',
		);
		$css  = '';
		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}
		return '#rm-a11y{' . $css . '}';
	}

	/**
	 * Stylesheet and scripts (minified build when present).
	 */
	public static function enqueue(): void {
		if ( ! Context::is_public_page() ) {
			return;
		}
		$dist = file_exists( RM_A11Y_DIR . 'assets/dist/a11y.js' ) && ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );
		$base = $dist ? 'assets/dist/' : 'assets/';
		wp_enqueue_style( 'rm-a11y', RM_A11Y_URL . $base . ( $dist ? '' : 'css/' ) . 'a11y.css', array(), RM_A11Y_VERSION );
		wp_enqueue_script( 'rm-a11y', RM_A11Y_URL . $base . ( $dist ? '' : 'js/' ) . 'a11y.js', array(), RM_A11Y_VERSION, array( 'strategy' => 'defer' ) );
		wp_enqueue_script( 'rm-a11y-fixes', RM_A11Y_URL . $base . ( $dist ? '' : 'js/' ) . 'fixes.js', array(), RM_A11Y_VERSION, array( 'strategy' => 'defer' ) );
	}

	/**
	 * Inline SVG icon.
	 *
	 * @param string $name Icon name.
	 */
	public static function icon( string $name ): string {
		$paths = array(
			'person'          => '<circle cx="12" cy="4" r="2"/><path d="M4 8h16M12 8v6M8 22l4-8 4 8"/>',
			'close'           => '<path d="M6 6l12 12M18 6L6 18"/>',
			'minus'           => '<path d="M5 12h14"/>',
			'plus'            => '<path d="M5 12h14M12 5v14"/>',
			'reset'           => '<path d="M4 4v6h6"/><path d="M4.5 15a8 8 0 1 0 1.9-8.3L4 10"/>',
			'spacing'         => '<path d="M4 7h16M4 12h16M4 17h16"/><path d="M2 4v16M22 4v16"/>',
			'line_height'     => '<path d="M10 6h11M10 12h11M10 18h11M4 4v16M2 6l2-2 2 2M2 18l2 2 2-2"/>',
			'readable_font'   => '<path d="M5 20l6-16h2l6 16M8 14h8"/>',
			'dyslexia_font'   => '<path d="M4 20V4h5a6 6 0 0 1 0 12H4M14 20l3-8 3 8"/>',
			'contrast'        => '<circle cx="12" cy="12" r="9"/><path d="M12 3v18a9 9 0 0 0 0-18z" fill="currentColor"/>',
			'invert'          => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 21L21 3v18z" fill="currentColor"/>',
			'grayscale'       => '<circle cx="12" cy="12" r="9"/><path d="M12 3v18M3 12h9"/>',
			'saturation'      => '<path d="M12 3s7 7.5 7 12a7 7 0 0 1-14 0c0-4.5 7-12 7-12z"/>',
			'underline_links' => '<path d="M7 4v7a5 5 0 0 0 10 0V4M5 20h14"/>',
			'big_cursor'      => '<path d="M5 3l14 8-6 2-2 6z"/>',
			'reading_guide'   => '<rect x="2" y="10" width="20" height="4" rx="1"/><path d="M4 5h16M4 19h16"/>',
			'stop_animations' => '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
			'hide_images'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 3l18 18M8 15l3-3 2 2"/>',
		);
		return '<svg class="rm-a11y-icon" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	/**
	 * Launcher and panel markup.
	 */
	public static function print_markup(): void {
		if ( ! Context::is_public_page() ) {
			return;
		}
		$s      = Settings::all();
		$t      = Settings::texts();
		$labels = Settings::tool_labels();
		$tools  = array_values( array_intersect( Settings::TOOLS, (array) $s['tools'] ) );
		$pos    = in_array( $s['launcher']['position'], Settings::POSITIONS, true ) ? $s['launcher']['position'] : 'bottom-left';
		$icons  = array();
		foreach ( array( 'person', 'close', 'minus', 'plus', 'reset' ) as $name ) {
			$icons[ $name ] = self::icon( $name );
		}

		$html = '<div id="rm-a11y" class="rm-a11y rm-a11y--' . esc_attr( $pos ) . '" data-rm-ignore>';
		if ( ! empty( $s['launcher']['enabled'] ) ) {
			$html .= '<button type="button" class="rm-a11y-launcher" aria-expanded="false" aria-controls="rm-a11y-panel" aria-label="' . esc_attr( $t['launcher_label'] ) . '">' . $icons['person'] . '</button>';
		}
		$html .= '<section id="rm-a11y-panel" class="rm-a11y-panel" role="dialog" aria-modal="true" aria-labelledby="rm-a11y-title" tabindex="-1" hidden>';
		$html .= '<header class="rm-a11y-head"><span class="rm-a11y-badge">' . $icons['person'] . '</span><h2 id="rm-a11y-title" class="rm-a11y-title">' . esc_html( $t['title'] ) . '</h2>';
		/* translators: %s: panel title. */
		$html .= '<button type="button" class="rm-a11y-close" data-rm-action="close" aria-label="' . esc_attr( sprintf( __( 'Close %s', 'rm-accessibility-toolkit' ), $t['title'] ) ) . '">' . $icons['close'] . '</button></header>';
		$html .= '<div class="rm-a11y-body">';
		if ( in_array( 'text_size', $tools, true ) ) {
			$html .= '<div class="rm-a11y-size" role="group" aria-labelledby="rm-a11y-size-label"><span id="rm-a11y-size-label" class="rm-a11y-size-label">' . esc_html( $labels['text_size'] ) . '</span>';
			$html .= '<div class="rm-a11y-stepper"><button type="button" class="rm-a11y-step" data-rm-size="down" aria-label="' . esc_attr__( 'Decrease text size', 'rm-accessibility-toolkit' ) . '">' . $icons['minus'] . '</button>';
			$html .= '<output class="rm-a11y-size-value" aria-live="polite">100%</output>';
			$html .= '<button type="button" class="rm-a11y-step" data-rm-size="up" aria-label="' . esc_attr__( 'Increase text size', 'rm-accessibility-toolkit' ) . '">' . $icons['plus'] . '</button></div></div>';
		}
		$grid = array_values( array_diff( $tools, array( 'text_size' ) ) );
		if ( $grid ) {
			$html .= '<div class="rm-a11y-grid">';
			foreach ( $grid as $tool ) {
				$html .= '<button type="button" class="rm-a11y-tool" data-rm-tool="' . esc_attr( $tool ) . '" aria-pressed="false">' . self::icon( $tool ) . '<span>' . esc_html( $labels[ $tool ] ) . '</span></button>';
			}
			$html .= '</div>';
		}
		$html     .= '</div><footer class="rm-a11y-foot"><button type="button" class="rm-a11y-reset" data-rm-action="reset">' . $icons['reset'] . '<span>' . esc_html( $t['reset'] ) . '</span></button>';
		$statement = Statement::link_url();
		if ( '' !== $statement ) {
			$html .= '<a class="rm-a11y-statement" href="' . esc_url( $statement ) . '">' . esc_html( $t['statement'] ) . '</a>';
		}
		$html .= '</footer><div class="rm-a11y-sr" aria-live="polite"></div></section>';
		$html .= '<div class="rm-a11y-guide" aria-hidden="true" hidden></div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	}
}
