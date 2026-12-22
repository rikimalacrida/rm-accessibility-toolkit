<?php
namespace RM\A11yToolkit\Tests\Unit;

use PHPUnit\Framework\TestCase;

class SmokeTest extends TestCase {
	public function test_version_constant_matches_header(): void {
		$header = file_get_contents( dirname( __DIR__, 3 ) . '/rm-accessibility-toolkit.php' );
		$this->assertMatchesRegularExpression( '/^\s*\*\s*Version:\s*0\.1\.0\s*$/m', $header );
		$this->assertMatchesRegularExpression( '~^\s*\*\s*Update URI:\s*https://github\.com/[^/]+/rm-accessibility-toolkit\s*$~m', $header );
		$this->assertSame( '0.1.0', RM_A11Y_VERSION );
		$this->assertStringEndsWith( 'rm-accessibility-toolkit.php', RM_A11Y_FILE );
		$this->assertStringContainsString( '/rm-accessibility-toolkit', RM_A11Y_REPO_URL );
	}
}
