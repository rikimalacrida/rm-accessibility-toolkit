<?php
/**
 * Accessibility statement: automatic audit results, statement data, draft page.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit;

defined( 'ABSPATH' ) || exit;

/**
 * The audit runs in the administrator's browser (axe-core on each chosen page); this class
 * stores its summary, the data the administrator fills in, and builds the statement page
 * on the structure of the AgID model.
 */
final class Statement {

	const DATA_OPTION    = 'rm_a11y_statement';
	const AUDIT_OPTION   = 'rm_a11y_audit';
	const MAX_PAGES      = 30;
	const MAX_VIOLATIONS = 100;
	const IMPACTS        = array( 'critical', 'serious', 'moderate', 'minor' );
	const CHECKS         = array( 'keyboard', 'screen_reader', 'zoom', 'alt_text', 'media', 'forms', 'contrast_images', 'documents', 'structure' );

	/**
	 * REST route for the audit results (rest_api_init).
	 */
	public static function register_rest(): void {
		register_rest_route(
			'rm-a11y/v1',
			'/audit',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_audit' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * Save the audit sent by the browser.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_audit( \WP_REST_Request $request ) {
		$body = strlen( (string) $request->get_body() ) > 2 * MB_IN_BYTES ? null : json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $body ) ) {
			return new \WP_Error( 'rm_a11y_invalid', 'Invalid JSON.', array( 'status' => 400 ) );
		}
		return new \WP_REST_Response( self::save_audit( $body ), 200 );
	}

	/**
	 * Manual checks: key => label.
	 */
	public static function check_labels(): array {
		return array(
			'keyboard'        => __( 'The whole site can be used with the keyboard alone, the focus is always visible and never trapped.', 'rm-accessibility-toolkit' ),
			'screen_reader'   => __( 'The main pages were read with a screen reader (NVDA, VoiceOver or TalkBack).', 'rm-accessibility-toolkit' ),
			'zoom'            => __( 'At 200% zoom and with larger text nothing is cut off or overlaps.', 'rm-accessibility-toolkit' ),
			'alt_text'        => __( 'Informative images have a meaningful text alternative; decorative ones have an empty one.', 'rm-accessibility-toolkit' ),
			'media'           => __( 'Videos have captions and audio content has a transcript.', 'rm-accessibility-toolkit' ),
			'forms'           => __( 'Forms have labels, instructions and understandable error messages.', 'rm-accessibility-toolkit' ),
			'contrast_images' => __( 'Text on images and gradients has enough contrast.', 'rm-accessibility-toolkit' ),
			'documents'       => __( 'Downloadable documents (PDF) are accessible.', 'rm-accessibility-toolkit' ),
			'structure'       => __( 'Headings, reading order and page titles are consistent.', 'rm-accessibility-toolkit' ),
		);
	}

	/**
	 * Statement data with defaults.
	 */
	public static function defaults(): array {
		return array(
			'owner'            => '',
			'site_name'        => (string) get_bloginfo( 'name' ),
			'email'            => '',
			'phone'            => '',
			'status'           => 'partial',
			'date'             => '',
			'method'           => 'self',
			'third_party'      => '',
			'checks'           => array(),
			'non_compliant'    => '',
			'disproportionate' => '',
			'out_of_scope'     => '',
			'enforcement'      => __( 'If the reply is unsatisfactory, or there is no reply within 30 days, you can report it to AgID (Agenzia per l\'Italia Digitale) with the form on agid.gov.it.', 'rm-accessibility-toolkit' ),
		);
	}

	/**
	 * Stored statement data.
	 */
	public static function data(): array {
		$stored = get_option( self::DATA_OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Clean statement data from a form.
	 *
	 * @param array $input Raw input.
	 */
	public static function sanitize_data( array $input ): array {
		$out = self::defaults();
		foreach ( array( 'owner', 'site_name', 'phone', 'third_party' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}
		foreach ( array( 'non_compliant', 'disproportionate', 'out_of_scope', 'enforcement' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
				$out[ $key ] = sanitize_textarea_field( (string) $input[ $key ] );
			}
		}
		$out['email']  = isset( $input['email'] ) && is_scalar( $input['email'] ) ? (string) sanitize_email( (string) $input['email'] ) : '';
		$out['status'] = isset( $input['status'] ) && in_array( $input['status'], array( 'full', 'partial', 'none' ), true ) ? $input['status'] : 'partial';
		$out['method'] = isset( $input['method'] ) && 'third' === $input['method'] ? 'third' : 'self';
		$date          = isset( $input['date'] ) && is_scalar( $input['date'] ) ? (string) $input['date'] : '';
		$parts         = explode( '-', $date );
		$out['date']   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ? $date : '';
		$out['checks'] = isset( $input['checks'] ) && is_array( $input['checks'] ) ? array_values( array_intersect( self::CHECKS, array_map( 'strval', $input['checks'] ) ) ) : array();
		return $out;
	}

	/**
	 * Last audit, or null.
	 */
	public static function audit(): ?array {
		$audit = get_option( self::AUDIT_OPTION, null );
		return is_array( $audit ) ? $audit : null;
	}

	/**
	 * Merge the per-page results by rule, most serious first, and store them.
	 *
	 * Input: pages[] {url, violations[] {id, impact, help, help_url, tags[], nodes}}, skipped[].
	 *
	 * @param array $input Decoded JSON.
	 */
	public static function save_audit( array $input ): array {
		$home  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$pages = array();
		$rules = array();
		foreach ( array_slice( (array) ( $input['pages'] ?? array() ), 0, self::MAX_PAGES ) as $page ) {
			$url = is_array( $page ) ? self::site_url( $page['url'] ?? '', $home ) : '';
			if ( '' === $url ) {
				continue;
			}
			$pages[] = $url;
			foreach ( array_slice( (array) ( $page['violations'] ?? array() ), 0, self::MAX_VIOLATIONS ) as $v ) {
				$id = is_array( $v ) && isset( $v['id'] ) && is_string( $v['id'] ) ? sanitize_key( $v['id'] ) : '';
				if ( '' === $id ) {
					continue;
				}
				if ( ! isset( $rules[ $id ] ) ) {
					$help_url     = isset( $v['help_url'] ) && is_string( $v['help_url'] ) && preg_match( '~^https://~i', $v['help_url'] ) ? esc_url_raw( $v['help_url'], array( 'https' ) ) : '';
					$rules[ $id ] = array(
						'id'       => $id,
						'impact'   => isset( $v['impact'] ) && in_array( $v['impact'], self::IMPACTS, true ) ? $v['impact'] : 'minor',
						'help'     => sanitize_text_field( wp_strip_all_tags( (string) ( $v['help'] ?? $id ) ) ),
						'help_url' => $help_url,
						'criteria' => self::criteria( (array) ( $v['tags'] ?? array() ) ),
						'nodes'    => 0,
						'pages'    => array(),
					);
				}
				$rules[ $id ]['nodes']  += isset( $v['nodes'] ) ? absint( $v['nodes'] ) : 0;
				$rules[ $id ]['pages'][] = $url;
			}
		}
		$rules = array_values( $rules );
		usort(
			$rules,
			static function ( $a, $b ) {
				return array_search( $a['impact'], self::IMPACTS, true ) <=> array_search( $b['impact'], self::IMPACTS, true );
			}
		);
		foreach ( $rules as $i => $rule ) {
			$rules[ $i ]['pages'] = array_values( array_unique( $rule['pages'] ) );
		}
		$skipped = array();
		foreach ( array_slice( (array) ( $input['skipped'] ?? array() ), 0, self::MAX_PAGES ) as $url ) {
			$url = self::site_url( $url, $home );
			if ( '' !== $url ) {
				$skipped[] = $url;
			}
		}
		$audit = array(
			'time'       => time(),
			'pages'      => array_values( array_unique( $pages ) ),
			'violations' => $rules,
			'skipped'    => $skipped,
		);
		update_option( self::AUDIT_OPTION, $audit, false );
		return $audit;
	}

	/**
	 * WCAG success criteria from axe tags (wcag143 → 1.4.3, wcag1410 → 1.4.10).
	 *
	 * @param array $tags Tags.
	 * @return string[]
	 */
	private static function criteria( array $tags ): array {
		$out = array();
		foreach ( $tags as $tag ) {
			if ( is_string( $tag ) && preg_match( '/^wcag(\d)(\d)(\d{1,2})$/', $tag, $m ) ) {
				$out[] = $m[1] . '.' . $m[2] . '.' . $m[3];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * An http(s) address on this site, or ''.
	 *
	 * @param mixed  $url  Input.
	 * @param string $home Site host, lower case.
	 */
	private static function site_url( $url, string $home ): string {
		if ( ! is_string( $url ) || strlen( $url ) > 2000 || ! preg_match( '~^https?://~i', $url ) ) {
			return '';
		}
		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		return strtolower( (string) wp_parse_url( $clean, PHP_URL_HOST ) ) === $home ? $clean : '';
	}

	/**
	 * Text for "non-compliance" built from the audit: one line per problem.
	 */
	public static function suggested_non_compliant(): string {
		$audit = self::audit();
		if ( ! $audit ) {
			return '';
		}
		$lines = array();
		foreach ( $audit['violations'] as $rule ) {
			$line = $rule['help'];
			if ( $rule['criteria'] ) {
				$line .= ' (WCAG ' . implode( ', ', $rule['criteria'] ) . ')';
			}
			$paths   = array_map(
				static function ( $url ) {
					$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
					$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
					return ( '' !== $path ? $path : '/' ) . ( '' !== $query ? '?' . $query : '' );
				},
				$rule['pages']
			);
			$lines[] = $line . ' — ' . sprintf(
				/* translators: 1: number of elements, 2: list of page paths. */
				_n( '%1$d element, on %2$s', '%1$d elements, on %2$s', (int) $rule['nodes'], 'rm-accessibility-toolkit' ),
				(int) $rule['nodes'],
				implode( ', ', $paths )
			);
		}
		return implode( "\n", $lines );
	}

	/**
	 * Address the panel links: the typed address, else the generated page once published.
	 */
	public static function link_url(): string {
		$url = (string) Settings::get( 'statement_url', '' );
		if ( '' !== $url ) {
			return $url;
		}
		$id = (int) Settings::get( 'statement_page_id', 0 );
		return $id > 0 && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Create the statement page as a draft, or update the page created earlier.
	 *
	 * @return int Page id (0 on failure).
	 */
	public static function generate(): int {
		// The page is for visitors: write it in the site language, whatever the administrator uses.
		$switched = switch_to_locale( get_locale() );
		try {
			return self::save_page();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Create or update the page (current locale).
	 */
	private static function save_page(): int {
		$content = self::content( self::data() );
		$id      = (int) Settings::get( 'statement_page_id', 0 );
		if ( $id > 0 && get_post( $id ) && 'trash' !== get_post_status( $id ) && 'page' === get_post_type( $id ) ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => $content,
				)
			);
			return $id;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'Accessibility statement', 'rm-accessibility-toolkit' ),
				'post_content' => $content,
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_option( Settings::OPTION, Settings::merge( Settings::all(), array( 'statement_page_id' => (int) $id ) ) );
		return (int) $id;
	}

	/**
	 * Page content (block markup) on the structure of the AgID model statement.
	 *
	 * @param array $d Statement data.
	 */
	public static function content( array $d ): string {
		$owner = '' !== $d['owner'] ? $d['owner'] : (string) get_bloginfo( 'name' );
		$site  = '' !== $d['site_name'] ? $d['site_name'] : (string) get_bloginfo( 'name' );
		$date  = '' !== $d['date'] ? wp_date( 'd/m/Y', (int) strtotime( $d['date'] . ' 12:00:00' ) ) : wp_date( 'd/m/Y' );
		$out   = self::p(
			sprintf(
				/* translators: 1: organisation, 2: site name, 3: site address. */
				__( '%1$s is committed to making its website %2$s (%3$s) accessible, in line with the accessibility rules in force (Law no. 4 of 9 January 2004 as amended, and Legislative Decree no. 82 of 27 May 2022 implementing the European Accessibility Act) and with the technical standard UNI EN 301549, which refers to WCAG 2.1 level AA.', 'rm-accessibility-toolkit' ),
				$owner,
				$site,
				home_url( '/' )
			)
		);
		$out  .= self::h( __( 'Compliance status', 'rm-accessibility-toolkit' ), 2 );
		$state = array(
			'full'    => __( 'This website is fully compliant with the requirements of UNI EN 301549 (WCAG 2.1 level AA).', 'rm-accessibility-toolkit' ),
			'partial' => __( 'This website is partially compliant with the requirements of UNI EN 301549 (WCAG 2.1 level AA), because of the cases listed below.', 'rm-accessibility-toolkit' ),
			'none'    => __( 'This website is not compliant with the requirements of UNI EN 301549 (WCAG 2.1 level AA): the main cases are listed below.', 'rm-accessibility-toolkit' ),
		);
		$out  .= self::p( $state[ $d['status'] ] );

		$non = self::lines( $d['non_compliant'] );
		if ( 'full' !== $d['status'] || $non || '' !== $d['disproportionate'] || '' !== $d['out_of_scope'] ) {
			$out .= self::h( __( 'Content that is not accessible', 'rm-accessibility-toolkit' ), 2 );
			if ( $non ) {
				$out .= self::h( __( 'Non-compliance with the rules', 'rm-accessibility-toolkit' ), 3 );
				$out .= self::ul( $non );
			}
			if ( '' !== $d['disproportionate'] ) {
				$out .= self::h( __( 'Disproportionate burden', 'rm-accessibility-toolkit' ), 3 );
				$out .= self::p( $d['disproportionate'] );
			}
			if ( '' !== $d['out_of_scope'] ) {
				$out .= self::h( __( 'Content outside the scope of the rules', 'rm-accessibility-toolkit' ), 3 );
				$out .= self::p( $d['out_of_scope'] );
			}
		}

		$out .= self::h( __( 'Preparation of this statement', 'rm-accessibility-toolkit' ), 2 );
		/* translators: %s: date. */
		$out .= self::p( sprintf( __( 'This statement was prepared on %s.', 'rm-accessibility-toolkit' ), $date ) );
		if ( 'third' === $d['method'] && '' !== $d['third_party'] ) {
			/* translators: %s: name of who carried out the assessment. */
			$out .= self::p( sprintf( __( 'The assessment was carried out by %s, with an automatic check (axe-core) of the main pages and manual checks.', 'rm-accessibility-toolkit' ), $d['third_party'] ) );
		} else {
			/* translators: %s: organisation. */
			$out .= self::p( sprintf( __( 'The assessment was carried out by %s itself (self-assessment), with an automatic check (axe-core) of the main pages and manual checks.', 'rm-accessibility-toolkit' ), $owner ) );
		}
		if ( $d['checks'] ) {
			$labels = self::check_labels();
			$out   .= self::p( __( 'Manual checks carried out:', 'rm-accessibility-toolkit' ) );
			$out   .= self::ul(
				array_map(
					static function ( $key ) use ( $labels ) {
						return $labels[ $key ];
					},
					$d['checks']
				)
			);
		}

		$out .= self::h( __( 'Feedback and contact details', 'rm-accessibility-toolkit' ), 2 );
		if ( '' !== $d['email'] ) {
			$mail = '<a href="mailto:' . esc_attr( $d['email'] ) . '">' . esc_html( $d['email'] ) . '</a>';
			/* translators: %s: e-mail address (a link). */
			$text = sprintf( esc_html__( 'To report content that is not accessible, or to ask for information or content in an accessible format, write to %s.', 'rm-accessibility-toolkit' ), $mail );
			if ( '' !== $d['phone'] ) {
				/* translators: %s: phone number. */
				$text .= ' ' . esc_html( sprintf( __( 'Phone: %s.', 'rm-accessibility-toolkit' ), $d['phone'] ) );
			}
			$out .= self::p_html( $text . ' ' . esc_html__( 'We reply within 30 days.', 'rm-accessibility-toolkit' ) );
		} else {
			$out .= self::p( __( '[Add the e-mail address for reports in the statement data.]', 'rm-accessibility-toolkit' ) );
		}

		if ( '' !== $d['enforcement'] ) {
			$out .= self::h( __( 'Enforcement procedure', 'rm-accessibility-toolkit' ), 2 );
			$out .= self::p( $d['enforcement'] );
		}

		$out .= self::h( __( 'Accessibility tools', 'rm-accessibility-toolkit' ), 2 );
		$out .= self::p( __( 'The site offers an accessibility panel, opened from the button on the page, to adapt reading: text size and spacing, readable fonts, contrast, underlined links, cursor and animations. The choices stay in the visitor\'s browser.', 'rm-accessibility-toolkit' ) );
		return $out;
	}

	/**
	 * Non-empty lines of a text, without list markers.
	 *
	 * @param string $text Text.
	 */
	private static function lines( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$line = trim( preg_replace( '/^\s*[-*•]\s*/u', '', $line ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Heading block.
	 *
	 * @param string $text  Text.
	 * @param int    $level 2 or 3.
	 */
	private static function h( string $text, int $level ): string {
		$attr = 2 === $level ? '' : ' {"level":' . $level . '}';
		return '<!-- wp:heading' . $attr . " -->\n<h" . $level . ' class="wp-block-heading">' . esc_html( $text ) . '</h' . $level . ">\n<!-- /wp:heading -->\n\n";
	}

	/**
	 * Paragraph block from plain text.
	 *
	 * @param string $text Text.
	 */
	private static function p( string $text ): string {
		return self::p_html( esc_html( $text ) );
	}

	/**
	 * Paragraph block from escaped HTML.
	 *
	 * @param string $html Escaped HTML.
	 */
	private static function p_html( string $html ): string {
		return "<!-- wp:paragraph -->\n<p>" . $html . "</p>\n<!-- /wp:paragraph -->\n\n";
	}

	/**
	 * List block.
	 *
	 * @param string[] $items Plain texts.
	 */
	private static function ul( array $items ): string {
		$out = "<!-- wp:list -->\n<ul class=\"wp-block-list\">";
		foreach ( $items as $item ) {
			$out .= "<!-- wp:list-item -->\n<li>" . esc_html( $item ) . "</li>\n<!-- /wp:list-item -->";
		}
		return $out . "</ul>\n<!-- /wp:list -->\n\n";
	}
}
