<?php
namespace RM\A11yToolkit\Tests\Integration;

use RM\A11yToolkit\Frontend;
use RM\A11yToolkit\Settings;

class I18nTest extends \WP_UnitTestCase {

	private function with_italian( callable $fn ) {
		unload_textdomain( 'rm-accessibility-toolkit' );
		load_textdomain( 'rm-accessibility-toolkit', RM_A11Y_DIR . 'languages/rm-accessibility-toolkit-it_IT.mo', 'it_IT' );
		try {
			return $fn();
		} finally {
			unload_textdomain( 'rm-accessibility-toolkit' );
			// Let WordPress load the plugin's translations again on demand, as on a real site.
			unset( $GLOBALS['l10n_unloaded']['rm-accessibility-toolkit'] );
		}
	}

	public function test_italian_defaults(): void {
		$t = $this->with_italian( array( Settings::class, 'default_texts' ) );
		$this->assertSame(
			array(
				'title'          => 'Accessibilità',
				'reset'          => 'Ripristina',
				'statement'      => 'Dichiarazione di accessibilità',
				'launcher_label' => 'Strumenti di accessibilità',
				'skip_link'      => 'Salta al contenuto',
				'new_window'     => ' (si apre in una nuova finestra)',
			),
			$t
		);
	}

	public function test_italian_tool_labels(): void {
		$labels = $this->with_italian( array( Settings::class, 'tool_labels' ) );
		$this->assertSame(
			array(
				'text_size'       => 'Dimensione del testo',
				'spacing'         => 'Spaziatura del testo',
				'line_height'     => 'Interlinea',
				'readable_font'   => 'Font leggibile',
				'dyslexia_font'   => 'Font per dislessia',
				'contrast'        => 'Contrasto elevato',
				'invert'          => 'Inverti i colori',
				'grayscale'       => 'Scala di grigi',
				'saturation'      => 'Riduci la saturazione',
				'underline_links' => 'Sottolinea i link',
				'big_cursor'      => 'Cursore grande',
				'reading_guide'   => 'Guida di lettura',
				'stop_animations' => 'Ferma le animazioni',
				'hide_images'     => 'Nascondi le immagini',
			),
			$labels
		);
	}

	public function test_italian_runtime_strings(): void {
		$cfg = $this->with_italian( array( Frontend::class, 'config' ) );
		$this->assertSame( 'Dimensione del testo: %s', $cfg['texts']['size'] );
		$this->assertSame( 'Contenuto incorporato da %s', $cfg['texts']['iframe_title'] );
		$this->assertSame( 'Impostazioni ripristinate', $cfg['texts']['resetDone'] );
	}

	public function test_untouched_texts_follow_site_language(): void {
		$saved = Settings::sanitize( array( 'texts' => array_merge( Settings::default_texts(), array( 'title' => 'Leggi meglio' ) ) ), Settings::defaults() );
		update_option( Settings::OPTION, $saved );
		$this->assertSame( array( 'title' => 'Leggi meglio' ), get_option( Settings::OPTION )['texts'] );
		$t = $this->with_italian( array( Settings::class, 'texts' ) );
		$this->assertSame( 'Ripristina', $t['reset'] );
		$this->assertSame( 'Leggi meglio', $t['title'] );
	}

	public function test_polylang_strings_registered_and_translated(): void {
		require_once __DIR__ . '/fixtures/polylang-stubs.php';
		$GLOBALS['rm_pll_registered'] = array();
		do_action( 'init' );
		$this->assertArrayHasKey( 'title', $GLOBALS['rm_pll_registered'] );
		$this->assertSame( 'Accessibility Toolkit', $GLOBALS['rm_pll_registered']['title'][1] );
		$this->assertSame( '[pll] Reset', Settings::texts()['reset'] );
	}

	public function test_wpml_config_declares_texts(): void {
		$xml   = simplexml_load_file( RM_A11Y_DIR . 'wpml-config.xml' );
		$key   = $xml->xpath( '//admin-texts/key[@name="rm_a11y_settings"]/key[@name="texts"]/key' );
		$names = array_map(
			static function ( $k ) {
				return (string) $k['name'];
			},
			$key
		);
		$this->assertEqualsCanonicalizing( array_keys( Settings::default_texts() ), $names );
	}

	public function test_pot_contains_all_strings(): void {
		$cli = getenv( 'RM_WP_CLI' ) ? getenv( 'RM_WP_CLI' ) : '/home/user/wp-env/wp-cli.phar';
		if ( ! is_readable( $cli ) ) {
			$this->markTestSkipped( 'WP-CLI not available' );
		}
		$tmp = tempnam( sys_get_temp_dir(), 'pot' );
		exec( 'php ' . escapeshellarg( $cli ) . ' i18n make-pot ' . escapeshellarg( RM_A11Y_DIR ) . ' ' . escapeshellarg( $tmp ) . ' --slug=rm-accessibility-toolkit --domain=rm-accessibility-toolkit --exclude=vendor,node_modules,tests,bin,assets/dist,build,docs --allow-root 2>&1', $out, $code );
		$this->assertSame( 0, $code, implode( "\n", $out ) );
		$count = static function ( $file ) {
			return preg_match_all( '/^msgid "/m', (string) file_get_contents( $file ) );
		};
		$this->assertSame( $count( $tmp ), $count( RM_A11Y_DIR . 'languages/rm-accessibility-toolkit.pot' ), 'run bin/i18n.sh' );
		$po = (string) file_get_contents( RM_A11Y_DIR . 'languages/rm-accessibility-toolkit-it_IT.po' );
		$this->assertSame( 0, preg_match_all( '/^msgstr ""\n\n/m', $po . "\n" ), 'every string translated' );
		unlink( $tmp );
	}
}
