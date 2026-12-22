<?php
/**
 * Accessibility statement screen.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit\Admin;

use RM\A11yToolkit\Statement;

defined( 'ABSPATH' ) || exit;

/**
 * Three steps: automatic audit (assets/admin/audit.js runs axe-core in the administrator's
 * browser), statement data with the manual checks, draft page.
 */
final class StatementPage {

	const SLUG      = 'rm-a11y-statement';
	const MAX_PAGES = 20;

	/**
	 * Pages proposed for the audit: home and the first published pages.
	 *
	 * @return array<int, array{url:string, label:string, checked:bool}>
	 */
	public static function proposed_pages(): array {
		$list = array( home_url( '/' ) => __( 'Home page', 'rm-accessibility-toolkit' ) );
		$ids  = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 15,
				'orderby'        => 'menu_order date',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$url = (string) get_permalink( $id );
			if ( '' !== $url && ! isset( $list[ $url ] ) ) {
				$list[ $url ] = get_the_title( $id );
			}
		}
		$out = array();
		foreach ( array_slice( $list, 0, self::MAX_PAGES, true ) as $url => $label ) {
			$out[] = array(
				'url'     => $url,
				'label'   => '' !== $label ? $label : $url,
				'checked' => count( $out ) < 5,
			);
		}
		return $out;
	}

	/**
	 * Script settings for assets/admin/audit.js.
	 */
	public static function script_data(): array {
		$dir    = RM_A11Y_DIR . 'assets/axe-core/locales/';
		$locale = substr( determine_locale(), 0, 2 );
		$file   = $dir . $locale . '.json';
		return array(
			'axe'    => RM_A11Y_URL . 'assets/axe-core/axe.min.js',
			'locale' => is_readable( $file ) ? RM_A11Y_URL . 'assets/axe-core/locales/' . $locale . '.json' : '',
			'rest'   => rest_url( 'rm-a11y/v1/audit' ),
			'nonce'  => wp_create_nonce( 'wp_rest' ),
			'home'   => home_url( '/' ),
			'max'    => self::MAX_PAGES,
			'texts'  => array(
				/* translators: 1: page number, 2: number of pages, 3: page address. */
				'progress' => __( 'Checking page %1$d of %2$d: %3$s', 'rm-accessibility-toolkit' ),
				'saving'   => __( 'Saving the results…', 'rm-accessibility-toolkit' ),
				'none'     => __( 'Choose at least one page.', 'rm-accessibility-toolkit' ),
				'failed'   => __( 'The results could not be saved. Reload the page and try again.', 'rm-accessibility-toolkit' ),
				'foreign'  => __( 'Only addresses of this site can be checked.', 'rm-accessibility-toolkit' ),
			),
		);
	}

	/**
	 * Save the form (admin-post), optionally generating the page.
	 */
	public static function handle_save(): void {
		if ( ! current_user_can( Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rm-accessibility-toolkit' ), 403 );
		}
		check_admin_referer( 'rm_a11y_save_statement' );
		$input   = isset( $_POST['rm_a11y_statement'] ) && is_array( $_POST['rm_a11y_statement'] ) ? wp_unslash( $_POST['rm_a11y_statement'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by Statement::sanitize_data().
		$data    = Statement::sanitize_data( $input );
		$refused = 'full' === $data['status'] && ! Statement::full_allowed( $data );
		if ( $refused ) {
			$data['status'] = 'partial';
		}
		update_option( Statement::DATA_OPTION, $data, false );
		$args = array( 'rm-a11y-msg' => $refused ? 'full-refused' : 'saved' );
		if ( ! empty( $_POST['rm_a11y_generate'] ) ) {
			$result              = Statement::generate( ! empty( $_POST['rm_a11y_replace'] ) );
			$codes               = array(
				'rm_a11y_published' => 'published',
				'rm_a11y_edited'    => 'edited',
				'rm_a11y_elementor' => 'elementor',
			);
			$args['rm-a11y-msg'] = is_wp_error( $result ) ? ( $codes[ $result->get_error_code() ] ?? 'error' ) : 'generated';
			if ( $refused ) {
				$args['rm-a11y-full'] = 'refused';
			}
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * Screen output.
	 */
	public static function render(): void {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		$data  = Statement::data();
		$audit = Statement::audit();
		echo '<div class="wrap rm-a11y-admin rm-a11y-statement-screen"><h1>' . esc_html__( 'Accessibility statement', 'rm-accessibility-toolkit' ) . '</h1>';
		self::messages();
		echo '<div class="notice notice-info inline rm-a11y-compliance-note"><p>' . esc_html__( 'The automatic check finds only part of the problems (roughly a third). A reliable statement also needs the manual checks below, and it remains the responsibility of whoever runs the site: have it reviewed before you publish it.', 'rm-accessibility-toolkit' ) . '</p></div>';

		echo '<h2>' . esc_html__( '1. Automatic check', 'rm-accessibility-toolkit' ) . '</h2>';
		echo '<p>' . esc_html__( 'The chosen pages open in this browser and axe-core checks them against WCAG 2.1 level AA, with the automatic fixes of this plugin. They are checked as you see them while logged in: the admin bar is left out and the choices saved in this browser\'s accessibility panel are ignored.', 'rm-accessibility-toolkit' ) . '</p>';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Pages to check', 'rm-accessibility-toolkit' ) . '</legend>';
		foreach ( self::proposed_pages() as $page ) {
			printf(
				'<label><input type="checkbox" name="rm_a11y_audit_page" value="%1$s"%2$s> %3$s <span class="description">%4$s</span></label><br>',
				esc_attr( $page['url'] ),
				checked( $page['checked'], true, false ),
				esc_html( $page['label'] ),
				esc_html( (string) wp_parse_url( $page['url'], PHP_URL_PATH ) )
			);
		}
		echo '</fieldset>';
		echo '<p><label for="rm-a11y-audit-extra">' . esc_html__( 'Other addresses of this site (one per line)', 'rm-accessibility-toolkit' ) . '</label><br><textarea id="rm-a11y-audit-extra" class="large-text code" rows="2"></textarea></p>';
		echo '<p><button type="button" class="button button-primary" id="rm-a11y-audit-start">' . esc_html__( 'Check the pages', 'rm-accessibility-toolkit' ) . '</button></p>';
		echo '<p id="rm-a11y-audit-status" role="status" aria-live="polite"></p>';
		echo '<div id="rm-a11y-audit-preview" class="rm-a11y-audit-preview" hidden></div>';
		if ( $audit ) {
			self::report( $audit );
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="rm_a11y_save_statement">';
		wp_nonce_field( 'rm_a11y_save_statement' );
		echo '<h2>' . esc_html__( '2. Manual checks', 'rm-accessibility-toolkit' ) . '</h2>';
		echo '<p>' . esc_html__( 'Tick what has been checked by hand: the statement lists it.', 'rm-accessibility-toolkit' ) . '</p><fieldset><legend class="screen-reader-text">' . esc_html__( 'Manual checks', 'rm-accessibility-toolkit' ) . '</legend>';
		foreach ( Statement::check_labels() as $key => $label ) {
			printf(
				'<label><input type="checkbox" name="rm_a11y_statement[checks][]" value="%1$s"%2$s> %3$s</label><br>',
				esc_attr( $key ),
				checked( in_array( $key, $data['checks'], true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';

		echo '<h2>' . esc_html__( '3. Statement data', 'rm-accessibility-toolkit' ) . '</h2><table class="form-table" role="presentation">';
		self::text( 'owner', __( 'Organisation or owner of the site', 'rm-accessibility-toolkit' ), $data );
		self::text( 'site_name', __( 'Site name', 'rm-accessibility-toolkit' ), $data );
		self::text( 'email', __( 'E-mail for reports', 'rm-accessibility-toolkit' ), $data, 'email' );
		self::text( 'phone', __( 'Phone (optional)', 'rm-accessibility-toolkit' ), $data );
		echo '<tr><th scope="row"><label for="rm-a11y-st-status">' . esc_html__( 'Compliance status', 'rm-accessibility-toolkit' ) . '</label></th><td><select id="rm-a11y-st-status" name="rm_a11y_statement[status]" aria-describedby="rm-a11y-st-status-help">';
		foreach (
			array(
				'full'    => __( 'Fully compliant', 'rm-accessibility-toolkit' ),
				'partial' => __( 'Partially compliant', 'rm-accessibility-toolkit' ),
				'none'    => __( 'Not compliant', 'rm-accessibility-toolkit' ),
			) as $value => $label
		) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $data['status'], $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		echo '<p class="description" id="rm-a11y-st-status-help">' . esc_html__( 'Fully compliant can be declared only when the automatic check finds no problem, nothing is listed as not accessible and every manual check is ticked; otherwise the statement says partially compliant.', 'rm-accessibility-toolkit' ) . '</p>';
		echo '</td></tr>';
		self::text( 'date', __( 'Date of the assessment', 'rm-accessibility-toolkit' ), $data, 'date' );
		echo '<tr><th scope="row"><label for="rm-a11y-st-method">' . esc_html__( 'Assessment carried out by', 'rm-accessibility-toolkit' ) . '</label></th><td><select id="rm-a11y-st-method" name="rm_a11y_statement[method]">';
		printf( '<option value="self"%1$s>%2$s</option>', selected( $data['method'], 'self', false ), esc_html__( 'The organisation itself (self-assessment)', 'rm-accessibility-toolkit' ) );
		printf( '<option value="third"%1$s>%2$s</option>', selected( $data['method'], 'third', false ), esc_html__( 'Someone else (name below)', 'rm-accessibility-toolkit' ) );
		echo '</select></td></tr>';
		self::text( 'third_party', __( 'Who carried out the assessment', 'rm-accessibility-toolkit' ), $data );
		$non = '' !== $data['non_compliant'] ? $data['non_compliant'] : Statement::suggested_non_compliant();
		self::textarea( 'non_compliant', __( 'Content that is not accessible (one per line)', 'rm-accessibility-toolkit' ), $non, __( 'Filled in from the automatic check when empty: rewrite each line in plain words and add what the manual checks found.', 'rm-accessibility-toolkit' ) );
		self::textarea( 'disproportionate', __( 'Disproportionate burden (optional)', 'rm-accessibility-toolkit' ), $data['disproportionate'], __( 'Content not made accessible because the cost would be excessive, with the reason.', 'rm-accessibility-toolkit' ) );
		self::textarea( 'out_of_scope', __( 'Content outside the scope (optional)', 'rm-accessibility-toolkit' ), $data['out_of_scope'], __( 'For example third-party content not under your control, or archived documents.', 'rm-accessibility-toolkit' ) );
		self::textarea( 'enforcement', __( 'Enforcement procedure', 'rm-accessibility-toolkit' ), $data['enforcement'], '' );
		echo '</table>';

		$id = Statement::page_id();
		echo '<h2>' . esc_html__( '4. Page', 'rm-accessibility-toolkit' ) . '</h2>';
		$button = '';
		if ( $id > 0 ) {
			$published = 'publish' === get_post_status( $id );
			$status    = $published ? __( 'published', 'rm-accessibility-toolkit' ) : __( 'draft', 'rm-accessibility-toolkit' );
			printf(
				'<p>%1$s <a href="%2$s">%3$s</a></p>',
				/* translators: %s: page status (draft or published). */
				esc_html( sprintf( __( 'The statement page exists (%s).', 'rm-accessibility-toolkit' ), $status ) ),
				esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ),
				esc_html__( 'Edit the page', 'rm-accessibility-toolkit' )
			);
			if ( Statement::page_uses_elementor( $id ) ) {
				echo '<p class="description">' . esc_html__( 'The page is built with Elementor, so it cannot be updated from here: change it in Elementor.', 'rm-accessibility-toolkit' ) . '</p>';
			} else {
				echo '<p class="description">' . esc_html__( 'Updating it replaces its content with the data above. The panel links it once it is published, unless a statement address is set in the Panel tab.', 'rm-accessibility-toolkit' ) . '</p>';
				$edited = Statement::page_edited( $id );
				if ( $published || $edited ) {
					$warning = $published && $edited
						? __( 'Replace the published page, including the changes made to it by hand: visitors see the new text at once.', 'rm-accessibility-toolkit' )
						: ( $published ? __( 'Replace the published page: visitors see the new text at once.', 'rm-accessibility-toolkit' ) : __( 'Replace the page, including the changes made to it by hand.', 'rm-accessibility-toolkit' ) );
					printf( '<p><label><input type="checkbox" name="rm_a11y_replace" value="1"> %s</label></p>', esc_html( $warning ) );
				}
				$button = __( 'Save and update the page', 'rm-accessibility-toolkit' );
			}
		} else {
			echo '<p class="description">' . esc_html__( 'The page is created as a draft: check it, complete it and publish it. The panel links it once it is published.', 'rm-accessibility-toolkit' ) . '</p>';
			$button = __( 'Save and create the draft page', 'rm-accessibility-toolkit' );
		}
		echo '<p class="submit"><button type="submit" class="button">' . esc_html__( 'Save', 'rm-accessibility-toolkit' ) . '</button>';
		if ( '' !== $button ) {
			echo ' <button type="submit" class="button button-primary" name="rm_a11y_generate" value="1">' . esc_html( $button ) . '</button>';
		}
		echo '</p>';
		echo '</form></div>';
	}

	/**
	 * Result notices.
	 */
	private static function messages(): void {
		$msg      = isset( $_GET['rm-a11y-msg'] ) ? sanitize_key( wp_unslash( $_GET['rm-a11y-msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$id       = Statement::page_id();
		$live     = $id > 0 && 'publish' === get_post_status( $id );
		$messages = array(
			'saved'        => array( 'success', __( 'Statement data saved.', 'rm-accessibility-toolkit' ) ),
			'full-refused' => array( 'warning', __( 'Statement data saved as partially compliant: fully compliant needs no known problem and every manual check ticked.', 'rm-accessibility-toolkit' ) ),
			'generated'    => $live
				? array( 'success', __( 'Statement page updated: visitors already see the new text.', 'rm-accessibility-toolkit' ) )
				: array( 'success', __( 'Statement page saved as a draft: open it, check it and publish it.', 'rm-accessibility-toolkit' ) ),
			'published'    => array( 'warning', __( 'The page is already published and was not changed. To replace it, tick the box above the buttons.', 'rm-accessibility-toolkit' ) ),
			'edited'       => array( 'warning', __( 'The page was changed by hand and was not replaced. To replace it anyway, tick the box above the buttons.', 'rm-accessibility-toolkit' ) ),
			'elementor'    => array( 'warning', __( 'The page is built with Elementor and was not changed: update it in Elementor.', 'rm-accessibility-toolkit' ) ),
			'error'        => array( 'error', __( 'The page could not be saved.', 'rm-accessibility-toolkit' ) ),
		);
		if ( isset( $messages[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $msg ][0] ), esc_html( $messages[ $msg ][1] ) );
		}
		if ( isset( $_GET['rm-a11y-full'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html( $messages['full-refused'][1] ) );
		}
	}

	/**
	 * Summary of the last audit.
	 *
	 * @param array $audit Audit.
	 */
	private static function report( array $audit ): void {
		$impacts = array(
			'critical' => __( 'Critical', 'rm-accessibility-toolkit' ),
			'serious'  => __( 'Serious', 'rm-accessibility-toolkit' ),
			'moderate' => __( 'Moderate', 'rm-accessibility-toolkit' ),
			'minor'    => __( 'Minor', 'rm-accessibility-toolkit' ),
		);
		echo '<div class="rm-a11y-audit-report"><h3>' . esc_html__( 'Last check', 'rm-accessibility-toolkit' ) . '</h3>';
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: number of pages. */
					_n( '%1$s, %2$d page.', '%1$s, %2$d pages.', count( $audit['pages'] ), 'rm-accessibility-toolkit' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $audit['time'] ),
					count( $audit['pages'] )
				)
			)
		);
		if ( ! empty( $audit['skipped'] ) ) {
			$reasons = array(
				'blocked' => __( 'it cannot be opened inside the check (a security setting forbids frames, or it is on another address)', 'rm-accessibility-toolkit' ),
				'timeout' => __( 'it took too long to load', 'rm-accessibility-toolkit' ),
				'error'   => __( 'the check could not run on it', 'rm-accessibility-toolkit' ),
			);
			$class   = $audit['pages'] ? 'notice notice-warning inline' : 'notice notice-error inline rm-a11y-audit-nothing';
			echo '<div class="' . esc_attr( $class ) . '"><p>' . ( $audit['pages'] ? esc_html__( 'These pages were not checked:', 'rm-accessibility-toolkit' ) : esc_html__( 'No page could be checked, so there is no result:', 'rm-accessibility-toolkit' ) ) . '</p><ul>';
			foreach ( $audit['skipped'] as $item ) {
				$item = is_array( $item ) ? $item : array(
					'url'    => (string) $item,
					'reason' => 'error',
				);
				printf( '<li>%1$s — %2$s</li>', esc_html( $item['url'] ), esc_html( $reasons[ $item['reason'] ] ?? $reasons['error'] ) );
			}
			echo '</ul></div>';
		}
		if ( ! $audit['pages'] ) {
			echo '</div>';
			return;
		}
		if ( ! $audit['violations'] ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'The automatic check found no problems on these pages. The manual checks are still needed.', 'rm-accessibility-toolkit' ) . '</p></div></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Problem', 'rm-accessibility-toolkit' ) . '</th><th scope="col">' . esc_html__( 'Severity', 'rm-accessibility-toolkit' ) . '</th><th scope="col">' . esc_html__( 'WCAG criterion', 'rm-accessibility-toolkit' ) . '</th><th scope="col">' . esc_html__( 'Elements', 'rm-accessibility-toolkit' ) . '</th><th scope="col">' . esc_html__( 'Pages', 'rm-accessibility-toolkit' ) . '</th></tr></thead><tbody>';
		foreach ( $audit['violations'] as $rule ) {
			$help = esc_html( $rule['help'] );
			if ( '' !== $rule['help_url'] ) {
				$help .= ' <a href="' . esc_url( $rule['help_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'How to fix it', 'rm-accessibility-toolkit' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new window)', 'rm-accessibility-toolkit' ) . '</span></a>';
			}
			$paths = array_map(
				static function ( $url ) {
					$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
					$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
					return ( '' !== $path ? $path : '/' ) . ( '' !== $query ? '?' . $query : '' );
				},
				$rule['pages']
			);
			printf(
				'<tr data-rule="%1$s"><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$d</td><td>%6$s</td></tr>',
				esc_attr( $rule['id'] ),
				$help, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				esc_html( $impacts[ $rule['impact'] ] ?? $rule['impact'] ),
				esc_html( $rule['criteria'] ? implode( ', ', $rule['criteria'] ) : '—' ),
				(int) $rule['nodes'],
				esc_html( implode( ', ', $paths ) )
			);
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Text field row.
	 *
	 * @param string $key   Field.
	 * @param string $label Label.
	 * @param array  $data  Data.
	 * @param string $type  Input type.
	 */
	private static function text( string $key, string $label, array $data, string $type = 'text' ): void {
		printf(
			'<tr><th scope="row"><label for="rm-a11y-st-%1$s">%2$s</label></th><td><input type="%3$s" class="regular-text" id="rm-a11y-st-%1$s" name="rm_a11y_statement[%1$s]" value="%4$s"></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( (string) $data[ $key ] )
		);
	}

	/**
	 * Textarea row.
	 *
	 * @param string $key   Field.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $help  Description.
	 */
	private static function textarea( string $key, string $label, string $value, string $help ): void {
		printf(
			'<tr><th scope="row"><label for="rm-a11y-st-%1$s">%2$s</label></th><td><textarea class="large-text" rows="5" id="rm-a11y-st-%1$s" name="rm_a11y_statement[%1$s]"%4$s>%3$s</textarea>%5$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_textarea( $value ),
			'' !== $help ? ' aria-describedby="rm-a11y-st-' . esc_attr( $key ) . '-help"' : '',
			'' !== $help ? '<p class="description" id="rm-a11y-st-' . esc_attr( $key ) . '-help">' . esc_html( $help ) . '</p>' : ''
		);
	}
}
