<?php
namespace RM\A11yToolkit\Tests\Unit;

use PHPUnit\Framework\TestCase;

class SmokeTest extends TestCase {
	public function test_version_constant_matches_header(): void {
		$header = file_get_contents( dirname( __DIR__, 3 ) . '/rm-accessibility-toolkit.php' );
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Version:\s*(\d+\.\d+\.\d+)\s*$/m', $header );
		preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $header, $version );
		preg_match( '/^Stable tag:\s*(\S+)/m', (string) file_get_contents( dirname( __DIR__, 3 ) . '/readme.txt' ), $stable );
		$this->assertMatchesRegularExpression( '~^\s*\*\s*Update URI:\s*https://github\.com/[^/]+/rm-accessibility-toolkit\s*$~m', $header );
		$this->assertSame( $version[1], RM_A11Y_VERSION, 'header and constant agree' );
		$this->assertSame( $version[1], $stable[1], 'readme Stable tag agrees' );
		$this->assertStringEndsWith( 'rm-accessibility-toolkit.php', RM_A11Y_FILE );
		$this->assertStringContainsString( '/rm-accessibility-toolkit', RM_A11Y_REPO_URL );
	}
}
