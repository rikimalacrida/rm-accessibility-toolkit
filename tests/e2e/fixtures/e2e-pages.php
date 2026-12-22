<?php
/**
 * Plugin Name: RM a11y e2e pages
 * Description: Test-only mu-plugin. ?rm-e2e-page=NAME prints tests/e2e/fixtures/NAME.html inside a themed page (wp_head/wp_footer run), ?rm-e2e-asset=FILE serves a fixture file.
 *
 * @package RM\A11yToolkit\Tests
 */

add_action(
	'template_redirect',
	static function () {
		$dir = WP_PLUGIN_DIR . '/rm-accessibility-toolkit/tests/e2e/fixtures/';
		if ( isset( $_GET['rm-e2e-asset'] ) ) { // phpcs:ignore
			$file = basename( sanitize_file_name( wp_unslash( $_GET['rm-e2e-asset'] ) ) ); // phpcs:ignore
			if ( is_readable( $dir . $file ) ) {
				$types = array( 'gif' => 'image/gif', 'png' => 'image/png' );
				header( 'Content-Type: ' . ( $types[ pathinfo( $file, PATHINFO_EXTENSION ) ] ?? 'application/octet-stream' ) );
				readfile( $dir . $file ); // phpcs:ignore
				exit;
			}
		}
		if ( isset( $_GET['rm-e2e-page'] ) ) { // phpcs:ignore
			$file = $dir . basename( sanitize_file_name( wp_unslash( $_GET['rm-e2e-page'] ) ) ) . '.html'; // phpcs:ignore
			if ( ! is_readable( $file ) ) {
				return;
			}
			status_header( 200 );
			?><!DOCTYPE html>
<html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>e2e</title><?php wp_head(); ?></head>
<body <?php body_class(); ?> style="margin:0">
			<?php
			echo file_get_contents( $file ); // phpcs:ignore
			wp_footer();
			?>
</body></html>
			<?php
			exit;
		}
	}
);
