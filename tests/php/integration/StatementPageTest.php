<?php
namespace RM\A11yToolkit\Tests\Integration;

use RM\A11yToolkit\Admin\StatementPage;
use RM\A11yToolkit\Settings;
use RM\A11yToolkit\Statement;

class StatementPageTest extends \WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( Statement::DATA_OPTION );
		delete_option( Statement::AUDIT_OPTION );
		delete_option( Statement::PAGE_OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		add_filter( 'wp_redirect', array( $this, 'throw_redirect' ) );
	}

	public function tear_down(): void {
		remove_filter( 'wp_redirect', array( $this, 'throw_redirect' ) );
		$_POST    = array();
		$_REQUEST = array();
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function throw_redirect( $location ) {
		throw new \RuntimeException( 'redirect:' . $location );
	}

	private function render(): string {
		return get_echo(
			static function () {
				StatementPage::render();
			}
		);
	}

	private function audit(): void {
		Statement::save_audit(
			array(
				'pages' => array(
					array(
						'url'        => home_url( '/' ),
						'violations' => array(
							array(
								'id'     => 'image-alt',
								'impact' => 'critical',
								'help'   => 'Le immagini devono avere un testo alternativo',
								'tags'   => array( 'wcag111' ),
								'nodes'  => 2,
							),
						),
					),
				),
			)
		);
	}

	public function test_screen_offers_the_audit_the_manual_checks_and_the_form(): void {
		$html = $this->render();
		$this->assertStringContainsString( 'id="rm-a11y-audit-start"', $html );
		$this->assertStringContainsString( 'value="' . esc_attr( home_url( '/' ) ) . '"', $html );
		$this->assertSame( count( Statement::CHECKS ), substr_count( $html, 'name="rm_a11y_statement[checks][]"' ) );
		$this->assertStringContainsString( 'name="rm_a11y_statement[owner]"', $html );
		$this->assertStringContainsString( 'value="rm_a11y_save_statement"', $html );
		$this->assertStringNotContainsString( 'rm-a11y-audit-report', $html );
		$this->assertStringContainsString( 'rm-a11y-compliance-note', $html );
	}

	public function test_audit_results_are_shown_and_suggested_in_the_form(): void {
		$this->audit();
		$html = $this->render();
		$this->assertStringContainsString( 'rm-a11y-audit-report', $html );
		$this->assertStringContainsString( 'data-rule="image-alt"', $html );
		$this->assertMatchesRegularExpression( '~<textarea[^>]*name="rm_a11y_statement\[non_compliant\]"[^>]*>[^<]*Le immagini devono avere un testo alternativo~', $html );
	}

	public function test_panel_tab_points_to_the_statement_screen(): void {
		$_GET['tab'] = 'panel';
		$html        = get_echo(
			static function () {
				\RM\A11yToolkit\Admin\SettingsPage::render();
			}
		);
		unset( $_GET['tab'] );
		$this->assertStringContainsString( 'page=rm-a11y-statement', $html );
	}

	public function test_saving_the_form_stores_clean_data(): void {
		$_POST['rm_a11y_statement'] = array(
			'owner'  => 'Rossi Srl',
			'email'  => 'a@example.org',
			'checks' => array( 'keyboard' ),
		);
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'rm_a11y_save_statement' );
		try {
			StatementPage::handle_save();
			$this->fail( 'expected redirect' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'page=rm-a11y-statement', $e->getMessage() );
		}
		$this->assertSame( 'Rossi Srl', Statement::data()['owner'] );
		$this->assertSame( array( 'keyboard' ), Statement::data()['checks'] );
	}

	public function test_saving_with_generate_creates_the_draft_and_links_its_editor(): void {
		$_POST['rm_a11y_statement'] = array( 'owner' => 'Rossi Srl' );
		$_POST['rm_a11y_generate']  = '1';
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'rm_a11y_save_statement' );
		try {
			StatementPage::handle_save();
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'rm-a11y-msg=generated', $e->getMessage() );
		}
		$id = Statement::page_id();
		$this->assertGreaterThan( 0, $id );
		$html = $this->render();
		$this->assertStringContainsString( 'post.php?post=' . $id . '&amp;action=edit', str_replace( '&#038;', '&amp;', $html ) );
	}

	public function test_full_status_is_refused_when_not_allowed(): void {
		$_POST['rm_a11y_statement'] = array( 'status' => 'full' );
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'rm_a11y_save_statement' );
		try {
			StatementPage::handle_save();
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'rm-a11y-msg=full-refused', $e->getMessage() );
		}
		$this->assertSame( 'partial', Statement::data()['status'] );
	}

	public function test_report_with_every_page_skipped_is_an_error_listing_the_pages(): void {
		Statement::save_audit(
			array(
				'pages'   => array(),
				'skipped' => array( array( 'url' => home_url( '/chiusa/' ), 'reason' => 'blocked' ) ),
			)
		);
		$html = $this->render();
		$this->assertStringNotContainsString( 'found no problems', $html );
		$this->assertStringContainsString( 'rm-a11y-audit-nothing', $html );
		$this->assertStringContainsString( '/chiusa/', $html );
	}

	public function test_replacing_an_edited_page_needs_the_confirmation_box(): void {
		update_option( Statement::DATA_OPTION, Statement::sanitize_data( array( 'owner' => 'Rossi' ) ) );
		$id = Statement::generate();
		wp_update_post( array( 'ID' => $id, 'post_content' => 'Modificata' ) );
		$this->assertStringContainsString( 'name="rm_a11y_replace"', $this->render() );
		$_POST['rm_a11y_statement'] = array( 'owner' => 'Bianchi' );
		$_POST['rm_a11y_generate']  = '1';
		$_REQUEST['_wpnonce']       = wp_create_nonce( 'rm_a11y_save_statement' );
		try {
			StatementPage::handle_save();
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'rm-a11y-msg=edited', $e->getMessage() );
		}
		$this->assertSame( 'Modificata', get_post_field( 'post_content', $id ) );
	}
}
