<?php
namespace RM\A11yToolkit\Tests\Integration;

use RM\A11yToolkit\Updater;

class UpdaterTest extends \WP_UnitTestCase {

	public function test_update_checker_registered_for_slug(): void {
		add_filter(
			'rm_a11y_update_repo_url',
			static function () {
				return 'https://github.com/example/rm-accessibility-toolkit/';
			}
		);
		$checker = Updater::boot();
		$this->assertNotNull( $checker );
		$this->assertSame( 'rm-accessibility-toolkit', $checker->slug );
		$this->assertNotFalse( has_action( 'puc_cron_check_updates-rm-accessibility-toolkit' ) );
		$api  = $checker->getVcsApi();
		$prop = new \ReflectionProperty( $api, 'assetFilterRegex' );
		$prop->setAccessible( true );
		$this->assertSame( '/rm-accessibility-toolkit\.zip$/', $prop->getValue( $api ) );
	}

	public function test_placeholder_repository_is_not_queried(): void {
		$this->assertNull( Updater::boot( 'https://github.com/GITHUB_OWNER/rm-accessibility-toolkit/' ) );
	}
}
