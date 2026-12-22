<?php
/**
 * Settings page with tabs.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit\Admin;

use RM\A11yToolkit\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the tabs of the settings page.
 */
final class SettingsPage {

	/**
	 * Fixed compliance notice shown on every tab (Italian by design decision).
	 */
	const WARNING = 'Questo plugin aiuta i visitatori a personalizzare la lettura, ma da solo non rende il sito conforme alle norme di accessibilità (WCAG, European Accessibility Act, Legge Stanca). La conformità dipende anche da tema e contenuti.';

	/**
	 * Tab slug => label.
	 */
	public static function tabs(): array {
		return array(
			'panel'  => __( 'Panel', 'rm-accessibility-toolkit' ),
			'fixes'  => __( 'Automatic fixes', 'rm-accessibility-toolkit' ),
			'design' => __( 'Design', 'rm-accessibility-toolkit' ),
			'texts'  => __( 'Texts', 'rm-accessibility-toolkit' ),
			'tools'  => __( 'Tools', 'rm-accessibility-toolkit' ),
		);
	}

	/**
	 * Current tab.
	 */
	private static function current_tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'panel'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'panel';
	}

	/**
	 * Page output.
	 */
	public static function render(): void {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		$tab = self::current_tab();
		echo '<div class="wrap rm-a11y-admin"><h1>' . esc_html__( 'Accessibility Toolkit', 'rm-accessibility-toolkit' ) . '</h1>';
		settings_errors();
		self::messages();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( self::tabs() as $slug => $label ) {
			printf( '<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url( Admin::url( $slug ) ), $slug === $tab ? ' nav-tab-active' : '', $slug === $tab ? ' aria-current="page"' : '', esc_html( $label ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant attribute.
		}
		echo '</nav>';
		echo '<div class="notice notice-warning inline rm-a11y-warning"><p>' . esc_html( self::WARNING ) . '</p></div>';
		if ( 'tools' === $tab ) {
			self::tab_tools();
		} else {
			echo '<form method="post" action="options.php" class="rm-a11y-form">';
			settings_fields( 'rm_a11y' );
			self::{'tab_' . $tab}();
			submit_button();
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * Result messages after actions.
	 */
	private static function messages(): void {
		$msg  = isset( $_GET['rm-a11y-msg'] ) ? sanitize_key( wp_unslash( $_GET['rm-a11y-msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$list = array(
			'imported'     => array( 'success', __( 'Settings imported.', 'rm-accessibility-toolkit' ) ),
			'import-error' => array( 'error', __( 'Import failed: the file is not a valid Accessibility Toolkit export.', 'rm-accessibility-toolkit' ) ),
		);
		if ( isset( $list[ $msg ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $list[ $msg ][0] ), esc_html( $list[ $msg ][1] ) );
		}
	}

	/**
	 * Table row helper.
	 *
	 * @param string   $label     Label.
	 * @param callable $render    Renderer.
	 * @param string   $label_for Field id for the label.
	 */
	private static function row( string $label, callable $render, string $label_for = '' ): void {
		echo '<tr><th scope="row">';
		if ( '' !== $label_for ) {
			echo '<label for="' . esc_attr( $label_for ) . '">' . esc_html( $label ) . '</label>';
		} else {
			echo esc_html( $label );
		}
		echo '</th><td>';
		$render();
		echo '</td></tr>';
	}

	/**
	 * Panel tab: launcher, tools, memory, statement.
	 */
	private static function tab_panel(): void {
		echo '<table class="form-table" role="presentation">';
		self::row(
			__( 'Floating button', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::checkbox( 'launcher.enabled', __( 'Show the floating button', 'rm-accessibility-toolkit' ), __( 'Without it, open the panel from a link to #accessibilita, the shortcode [rm_accessibility] or the Elementor widget.', 'rm-accessibility-toolkit' ) );
			}
		);
		self::row(
			__( 'Position', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::select(
					'launcher.position',
					array(
						'bottom-left'  => __( 'Bottom left', 'rm-accessibility-toolkit' ),
						'bottom-right' => __( 'Bottom right', 'rm-accessibility-toolkit' ),
						'middle-left'  => __( 'Middle left', 'rm-accessibility-toolkit' ),
						'middle-right' => __( 'Middle right', 'rm-accessibility-toolkit' ),
					)
				);
			},
			Fields::id( 'launcher.position' )
		);
		self::row(
			__( 'Button size (px)', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::number( 'launcher.size', 40, 64 );
			},
			Fields::id( 'launcher.size' )
		);
		self::row(
			__( 'Distance from the edge (px)', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::number( 'launcher.offset', 0, 64 );
			},
			Fields::id( 'launcher.offset' )
		);
		self::row(
			__( 'Tools', 'rm-accessibility-toolkit' ),
			static function () {
				$on = (array) Settings::get( 'tools' );
				echo '<fieldset class="rm-a11y-tools"><legend class="screen-reader-text">' . esc_html__( 'Tools shown in the panel', 'rm-accessibility-toolkit' ) . '</legend>';
				printf( '<input type="hidden" name="%s[tools][]" value="">', esc_attr( Settings::OPTION ) );
				foreach ( Settings::tool_labels() as $tool => $label ) {
					printf(
						'<label><input type="checkbox" name="%s[tools][]" value="%s"%s> %s</label><br>',
						esc_attr( Settings::OPTION ),
						esc_attr( $tool ),
						checked( in_array( $tool, $on, true ), true, false ),
						esc_html( $label )
					);
				}
				echo '</fieldset><p class="description">' . esc_html__( 'The order is fixed, so the panel looks the same on every site.', 'rm-accessibility-toolkit' ) . '</p>';
			}
		);
		self::row(
			__( 'Remember choices', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::checkbox( 'remember', __( 'Keep the visitor\'s choices on the next pages and visits', 'rm-accessibility-toolkit' ), __( 'Stored in the visitor\'s browser (localStorage), not in a cookie: no consent is needed.', 'rm-accessibility-toolkit' ) );
			}
		);
		self::row(
			__( 'Accessibility statement', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::text( 'statement_url', __( 'Full address of the page (https://…), if the statement is elsewhere. Leave empty to link the page created in Statement once it is published.', 'rm-accessibility-toolkit' ) );
				printf(
					'<p><a href="%1$s">%2$s</a></p>',
					esc_url( admin_url( 'admin.php?page=' . StatementPage::SLUG ) ),
					esc_html__( 'Check the site and create the statement page', 'rm-accessibility-toolkit' )
				);
			},
			Fields::id( 'statement_url' )
		);
		self::row(
			__( 'Uninstall', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::checkbox( 'delete_data_on_uninstall', __( 'Delete the settings when the plugin is deleted', 'rm-accessibility-toolkit' ) );
			}
		);
		echo '</table>';
	}

	/**
	 * Automatic fixes tab.
	 */
	private static function tab_fixes(): void {
		$labels = array(
			'skip_link'         => array( __( '"Skip to content" link', 'rm-accessibility-toolkit' ), __( 'Added only when the theme has none.', 'rm-accessibility-toolkit' ) ),
			'lang'              => array( __( 'Page language', 'rm-accessibility-toolkit' ), __( 'Declared only when the page has none.', 'rm-accessibility-toolkit' ) ),
			'icon_labels'       => array( __( 'Labels on icon links and buttons', 'rm-accessibility-toolkit' ), __( 'From the title, the icon title or the social network name.', 'rm-accessibility-toolkit' ) ),
			'iframe_titles'     => array( __( 'Titles on embedded content (iframe)', 'rm-accessibility-toolkit' ), '' ),
			'form_labels'       => array( __( 'Labels on form fields', 'rm-accessibility-toolkit' ), __( 'From the placeholder or the field name, only when the field has no label.', 'rm-accessibility-toolkit' ) ),
			'new_window'        => array( __( 'Notice on links that open a new window', 'rm-accessibility-toolkit' ), '' ),
			'viewport_zoom'     => array( __( 'Always allow zoom on phones', 'rm-accessibility-toolkit' ), '' ),
			'positive_tabindex' => array( __( 'Natural keyboard order (removes positive tabindex)', 'rm-accessibility-toolkit' ), '' ),
			'focus_outline'     => array( __( 'Visible focus outline', 'rm-accessibility-toolkit' ), __( 'A clear outline when navigating with the keyboard. Turn it on if the theme removes it.', 'rm-accessibility-toolkit' ) ),
		);
		echo '<p>' . esc_html__( 'Fixes run in the visitor\'s browser and never overwrite what the page already provides.', 'rm-accessibility-toolkit' ) . '</p>';
		echo '<table class="form-table" role="presentation">';
		foreach ( $labels as $flag => $l ) {
			self::row(
				$l[0],
				static function () use ( $flag, $l ) {
					Fields::checkbox( 'fixes.' . $flag, __( 'Active', 'rm-accessibility-toolkit' ), $l[1] );
				}
			);
		}
		self::row(
			__( 'Main content (skip link target)', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::text( 'fixes.skip_target', __( 'CSS selectors, the first match is used.', 'rm-accessibility-toolkit' ) );
			},
			Fields::id( 'fixes.skip_target' )
		);
		echo '</table>';
	}

	/**
	 * Design tab.
	 */
	private static function tab_design(): void {
		echo '<table class="form-table" role="presentation">';
		$colors = array(
			'primary'    => __( 'Main color', 'rm-accessibility-toolkit' ),
			'on_primary' => __( 'Text on the main color', 'rm-accessibility-toolkit' ),
			'background' => __( 'Panel background', 'rm-accessibility-toolkit' ),
			'text'       => __( 'Panel text', 'rm-accessibility-toolkit' ),
		);
		foreach ( $colors as $key => $label ) {
			self::row(
				$label,
				static function () use ( $key ) {
					Fields::color( 'design.' . $key );
				},
				Fields::id( 'design.' . $key )
			);
		}
		self::row(
			__( 'Corner radius (px)', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::number( 'design.radius', 0, 24 );
			},
			Fields::id( 'design.radius' )
		);
		self::row(
			__( 'Stacking order (z-index)', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::number( 'design.z_index', 1, 2147483646, __( 'The cookie banner uses 99990: keep this value higher so the panel stays on top.', 'rm-accessibility-toolkit' ) );
			},
			Fields::id( 'design.z_index' )
		);
		self::row(
			__( 'Font', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::text( 'design.font_family', __( '"inherit" uses the site font.', 'rm-accessibility-toolkit' ) );
			},
			Fields::id( 'design.font_family' )
		);
		self::row(
			__( 'Elementor colors', 'rm-accessibility-toolkit' ),
			static function () {
				Fields::checkbox( 'design.use_elementor_globals', __( 'Use the Elementor global colors (primary, text) when available', 'rm-accessibility-toolkit' ) );
			}
		);
		echo '</table>';
	}

	/**
	 * Texts tab.
	 */
	private static function tab_texts(): void {
		$labels = array(
			'title'          => __( 'Panel title', 'rm-accessibility-toolkit' ),
			'launcher_label' => __( 'Floating button label (read by screen readers)', 'rm-accessibility-toolkit' ),
			'reset'          => __( 'Reset button', 'rm-accessibility-toolkit' ),
			'statement'      => __( 'Statement link', 'rm-accessibility-toolkit' ),
			'skip_link'      => __( '"Skip to content" link', 'rm-accessibility-toolkit' ),
			'new_window'     => __( 'New window notice (read by screen readers)', 'rm-accessibility-toolkit' ),
		);
		echo '<p>' . esc_html__( 'Leave a text unchanged to keep the default, translated in the site language.', 'rm-accessibility-toolkit' ) . '</p>';
		echo '<table class="form-table" role="presentation">';
		foreach ( $labels as $key => $label ) {
			self::row(
				$label,
				static function () use ( $key ) {
					Fields::text( 'texts.' . $key );
				},
				Fields::id( 'texts.' . $key )
			);
		}
		echo '</table>';
	}

	/**
	 * Tools tab: export / import.
	 */
	private static function tab_tools(): void {
		$export = wp_nonce_url( admin_url( 'admin-post.php?action=rm_a11y_export_settings' ), 'rm_a11y_export_settings' );
		echo '<h2>' . esc_html__( 'Export settings', 'rm-accessibility-toolkit' ) . '</h2>';
		echo '<p>' . esc_html__( 'Download a JSON file with every setting, to reuse it on another site.', 'rm-accessibility-toolkit' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Download settings', 'rm-accessibility-toolkit' ) . '</a></p>';
		echo '<h2>' . esc_html__( 'Import settings', 'rm-accessibility-toolkit' ) . '</h2>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'rm_a11y_import_settings' );
		echo '<input type="hidden" name="action" value="rm_a11y_import_settings">';
		echo '<p><label for="rm-a11y-import">' . esc_html__( 'Settings file (.json)', 'rm-accessibility-toolkit' ) . '</label><br><input type="file" id="rm-a11y-import" name="rm_a11y_import" accept="application/json,.json" required></p>';
		submit_button( __( 'Import', 'rm-accessibility-toolkit' ), 'secondary' );
		echo '</form>';
	}
}
