<?php
namespace RM\A11yToolkit\Tests\Integration;

use RM\A11yToolkit\Frontend;
use RM\A11yToolkit\Settings;
use RM\A11yToolkit\Statement;

class StatementTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( Statement::DATA_OPTION );
		delete_option( Statement::AUDIT_OPTION );
		delete_option( Statement::PAGE_OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'front' );
	}

	private function audit_input(): array {
		return array(
			'pages'   => array(
				array(
					'url'        => home_url( '/' ),
					'violations' => array(
						array(
							'id'       => 'image-alt',
							'impact'   => 'critical',
							'help'     => 'Le immagini devono avere un testo alternativo',
							'help_url' => 'https://dequeuniversity.com/rules/axe/4.14/image-alt',
							'tags'     => array( 'cat.text-alternatives', 'wcag2a', 'wcag111' ),
							'nodes'    => 2,
						),
					),
				),
				array(
					'url'        => home_url( '/contatti/' ),
					'violations' => array(
						array(
							'id'       => 'image-alt',
							'impact'   => 'critical',
							'help'     => 'Le immagini devono avere un testo alternativo',
							'help_url' => 'https://dequeuniversity.com/rules/axe/4.14/image-alt',
							'tags'     => array( 'wcag2a', 'wcag111' ),
							'nodes'    => 1,
						),
						array(
							'id'       => 'color-contrast',
							'impact'   => 'serious',
							'help'     => '<b>Contrasto</b> insufficiente',
							'help_url' => 'javascript:alert(1)',
							'tags'     => array( 'wcag2aa', 'wcag143' ),
							'nodes'    => 4,
						),
					),
				),
				array(
					'url'        => 'https://evil.example/',
					'violations' => array(
						array(
							'id'    => 'region',
							'nodes' => 1,
						),
					),
				),
			),
			'skipped' => array( home_url( '/chiuso/' ) ),
		);
	}

	public function test_audit_results_are_merged_per_rule_and_sanitized(): void {
		$audit = Statement::save_audit( $this->audit_input() );
		$this->assertSame( array( home_url( '/' ), home_url( '/contatti/' ) ), $audit['pages'] );
		$rules = array_column( $audit['violations'], null, 'id' );
		$this->assertSame( array( 'image-alt', 'color-contrast' ), array_keys( $rules ), 'most serious first' );
		$this->assertSame( 3, $rules['image-alt']['nodes'] );
		$this->assertCount( 2, $rules['image-alt']['pages'] );
		$this->assertSame( array( '1.1.1' ), $rules['image-alt']['criteria'] );
		$this->assertSame( array( '1.4.3' ), $rules['color-contrast']['criteria'] );
		$this->assertSame( 'Contrasto insufficiente', $rules['color-contrast']['help'] );
		$this->assertSame( '', $rules['color-contrast']['help_url'] );
		$this->assertArrayNotHasKey( 'region', $rules );
		$this->assertSame( array( array( 'url' => home_url( '/chiuso/' ), 'reason' => 'error' ) ), $audit['skipped'] );
		$this->assertSame( $audit, Statement::audit() );
	}

	public function test_rest_route_for_administrators_only(): void {
		$request = new \WP_REST_Request( 'POST', '/rm-a11y/v1/audit' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $this->audit_input() ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_statement_data_is_sanitized_with_defaults(): void {
		$data = Statement::sanitize_data(
			array(
				'owner'         => '<b>Rossi Srl</b>',
				'email'         => 'not an email',
				'status'        => 'bogus',
				'date'          => '2026-13-45',
				'method'        => 'third',
				'checks'        => array( 'keyboard', 'nope' ),
				'non_compliant' => "Riga uno\n<script>x</script>Riga due",
			)
		);
		$this->assertSame( 'Rossi Srl', $data['owner'] );
		$this->assertSame( '', $data['email'] );
		$this->assertSame( 'partial', $data['status'] );
		$this->assertSame( '', $data['date'] );
		$this->assertSame( 'third', $data['method'] );
		$this->assertSame( array( 'keyboard' ), $data['checks'] );
		$this->assertStringNotContainsString( '<script>', $data['non_compliant'] );
		$this->assertSame( get_bloginfo( 'name' ), Statement::data()['site_name'] );
	}

	public function test_suggested_non_compliant_text_comes_from_the_audit(): void {
		Statement::save_audit( $this->audit_input() );
		$text = Statement::suggested_non_compliant();
		$this->assertStringContainsString( 'Le immagini devono avere un testo alternativo', $text );
		$this->assertStringContainsString( '1.1.1', $text );
		$this->assertStringContainsString( '1.4.3', $text );
		$this->assertSame( 2, substr_count( $text, "\n" ) + 1, 'one line per problem' );
	}

	public function test_page_content_follows_the_model_and_escapes(): void {
		$content = Statement::content(
			Statement::sanitize_data(
				array(
					'owner'         => 'Rossi & Figli',
					'site_name'     => 'Rossi',
					'email'         => 'accessibilita@example.org',
					'status'        => 'partial',
					'date'          => '2026-12-20',
					'method'        => 'self',
					'non_compliant' => "Immagini senza testo alternativo\nContrasto dei pulsanti",
				)
			)
		);
		$this->assertStringContainsString( '<!-- wp:heading -->', $content );
		$this->assertStringContainsString( 'Rossi &amp; Figli', $content );
		$this->assertStringContainsString( '<li>Immagini senza testo alternativo</li>', $content );
		$this->assertStringContainsString( '<li>Contrasto dei pulsanti</li>', $content );
		$this->assertStringContainsString( 'mailto:accessibilita@example.org', $content );
		$this->assertStringContainsString( 'partially compliant', $content );
		$this->assertStringContainsString( '20/12/2026', wp_date( 'd/m/Y', strtotime( '2026-12-20' ) ) );
	}

	public function test_generate_creates_one_draft_page_and_updates_it_afterwards(): void {
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Rossi' ) ) );
		$id = Statement::generate();
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertSame( 'page', get_post_type( $id ) );
		$this->assertSame( $id, Statement::page_id() );
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Bianchi' ) ) );
		$this->assertSame( $id, Statement::generate(), 'same page' );
		$this->assertStringContainsString( 'Bianchi', get_post_field( 'post_content', $id ) );
	}

	public function italian(): string {
		return 'it_IT';
	}

	public function test_page_is_written_in_the_site_language_not_the_administrator_language(): void {
		// As on an Italian site, where the Italian WordPress language pack is installed.
		$languages = static function () {
			return array( 'it_IT' );
		};
		add_filter( 'get_available_languages', $languages );
		$previous                       = $GLOBALS['wp_locale_switcher'];
		$GLOBALS['wp_locale_switcher'] = new \WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();
		add_filter( 'locale', array( $this, 'italian' ) );
		update_user_meta( get_current_user_id(), 'locale', 'en_US' );
		set_current_screen( 'dashboard' );
		try {
			$id      = Statement::generate();
			$content = get_post_field( 'post_content', $id );
			$title   = get_the_title( $id );
		} finally {
			remove_filter( 'locale', array( $this, 'italian' ) );
			remove_filter( 'get_available_languages', $languages );
			$GLOBALS['wp_locale_switcher'] = $previous;
		}
		$this->assertStringContainsString( 'Stato di conformità', $content );
		$this->assertSame( 'Dichiarazione di accessibilità', $title );
		$this->assertSame( 'en_US', determine_locale(), 'administrator language restored' );
	}

	public function test_panel_links_the_generated_page_once_published(): void {
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Rossi' ) ) );
		$id = Statement::generate();
		ob_start();
		Frontend::print_markup();
		$this->assertStringNotContainsString( 'rm-a11y-statement', (string) ob_get_clean(), 'draft not linked' );
		wp_publish_post( $id );
		ob_start();
		Frontend::print_markup();
		$this->assertStringContainsString( 'href="' . get_permalink( $id ) . '"', (string) ob_get_clean() );
	}

	public function test_a_typed_statement_address_wins_over_the_generated_page(): void {
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array() ) );
		wp_publish_post( Statement::generate() );
		update_option( Settings::OPTION, Settings::merge( Settings::defaults(), array( 'statement_url' => 'https://example.org/dichiarazione/' ) ) );
		$this->assertSame( 'https://example.org/dichiarazione/', Statement::link_url() );
	}

	public function test_assessment_sentence_mentions_only_what_was_done(): void {
		$content = Statement::content( Statement::sanitize_data( array( 'owner' => 'Rossi' ) ) );
		$this->assertStringNotContainsString( 'axe-core', $content, 'no audit was run' );
		$this->assertStringNotContainsString( 'manual checks', $content, 'nothing ticked' );
		Statement::save_audit( $this->audit_input() );
		$content = Statement::content( Statement::sanitize_data( array( 'owner' => 'Rossi', 'checks' => array( 'keyboard' ) ) ) );
		$this->assertStringContainsString( 'axe-core', $content );
		$this->assertStringContainsString( '2 pages', $content );
		$this->assertStringContainsString( 'manual checks', $content );
	}

	public function test_full_compliance_is_allowed_only_without_known_problems_and_with_every_check(): void {
		$all = array( 'status' => 'full', 'checks' => Statement::CHECKS );
		$this->assertTrue( Statement::full_allowed( Statement::sanitize_data( $all ) ) );
		$this->assertFalse( Statement::full_allowed( Statement::sanitize_data( array( 'status' => 'full' ) ) ), 'manual checks missing' );
		$this->assertFalse( Statement::full_allowed( Statement::sanitize_data( $all + array( 'non_compliant' => 'Contrasto' ) ) ), 'content listed as not accessible' );
		Statement::save_audit( $this->audit_input() );
		$this->assertFalse( Statement::full_allowed( Statement::sanitize_data( $all ) ), 'audit found problems' );
		$content = Statement::content( Statement::sanitize_data( $all ) );
		$this->assertStringNotContainsString( 'is fully compliant', $content, 'never claimed when not allowed' );
		$this->assertStringContainsString( 'partially compliant', $content );
	}

	public function test_published_or_edited_page_is_not_replaced_without_confirmation(): void {
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Rossi' ) ) );
		$id = Statement::generate();
		wp_update_post( array( 'ID' => $id, 'post_content' => 'Testo scritto a mano' ) );
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Bianchi' ) ) );
		$result = Statement::generate();
		$this->assertWPError( $result );
		$this->assertSame( 'rm_a11y_edited', $result->get_error_code() );
		$this->assertSame( 'Testo scritto a mano', get_post_field( 'post_content', $id ) );
		$this->assertSame( $id, Statement::generate( true ), 'replaced when confirmed' );
		$this->assertStringContainsString( 'Bianchi', get_post_field( 'post_content', $id ) );

		wp_publish_post( $id );
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Verdi' ) ) );
		$result = Statement::generate();
		$this->assertWPError( $result );
		$this->assertSame( 'rm_a11y_published', $result->get_error_code() );
		$this->assertStringNotContainsString( 'Verdi', get_post_field( 'post_content', $id ) );
	}

	public function test_elementor_page_is_never_overwritten(): void {
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Rossi' ) ) );
		$id = Statement::generate();
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		$result = Statement::generate( true );
		$this->assertWPError( $result );
		$this->assertSame( 'rm_a11y_elementor', $result->get_error_code() );
	}

	public function test_page_id_is_not_part_of_the_settings_export(): void {
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Rossi' ) ) );
		Statement::generate();
		$this->assertArrayNotHasKey( 'statement_page_id', \RM\A11yToolkit\Admin\Admin::export_payload()['settings'] );
	}

	public function test_a_page_that_is_not_the_statement_is_never_linked_or_overwritten(): void {
		$other = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => 'Chi siamo' ) );
		update_option( Statement::PAGE_OPTION, $other );
		$this->assertSame( 0, Statement::page_id() );
		$this->assertSame( '', Statement::link_url() );
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Rossi' ) ) );
		$this->assertNotSame( $other, Statement::generate() );
		$this->assertSame( 'Chi siamo', get_post_field( 'post_content', $other ) );
	}

	public function test_all_pages_skipped_is_kept_with_reasons(): void {
		$audit = Statement::save_audit(
			array(
				'pages'   => array(),
				'skipped' => array(
					array( 'url' => home_url( '/a/' ), 'reason' => 'blocked' ),
					array( 'url' => home_url( '/b/' ), 'reason' => 'bogus' ),
				),
			)
		);
		$this->assertSame( array(), $audit['pages'] );
		$this->assertSame(
			array(
				array( 'url' => home_url( '/a/' ), 'reason' => 'blocked' ),
				array( 'url' => home_url( '/b/' ), 'reason' => 'error' ),
			),
			$audit['skipped']
		);
	}
}
