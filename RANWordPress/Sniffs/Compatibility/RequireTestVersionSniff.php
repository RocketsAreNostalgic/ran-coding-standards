<?php
/**
 * Guard against silently disabling PHPCompatibilityWP when testVersion is unset.
 *
 * @package RANWordPress
 */

namespace RANWordPress\Sniffs\Compatibility;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHPCSUtils\BackCompat\Helper;

/**
 * Require a non-empty PHPCS testVersion configuration in RANWordPress profiles.
 */
final class RequireTestVersionSniff implements Sniff {

	/**
	 * Register PHP open tags; checking once per file skips the remaining tokens.
	 *
	 * @return array<int>
	 */
	public function register() {
		return array(
			T_OPEN_TAG,
			T_OPEN_TAG_WITH_ECHO,
		);
	}

	/**
	 * Verify that PHPCompatibility receives a non-empty testVersion setting.
	 *
	 * Mirrors PHPCompatibility\Helpers\ScannedCode::getTestVersion() precedence:
	 * an unset, empty, whitespace-only, or "0" value causes PHPCompatibility to
	 * silently skip new-feature checks, and a whitespace-only "testVersion"
	 * shadows a lowercase "testversion" fallback.
	 *
	 * @param File $phpcs_file The file being checked.
	 * @param int  $stack_ptr  First PHP open tag token position.
	 * @return int
	 */
	public function process( File $phpcs_file, $stack_ptr ) {
		$raw_test_version = Helper::getConfigData( 'testVersion' );
		if ( empty( $raw_test_version ) ) {
			$raw_test_version = Helper::getConfigData( 'testversion' );
		}

		$test_version = is_string( $raw_test_version ) ? trim( $raw_test_version ) : '';
		if ( '' === $test_version || '0' === $test_version ) {
			$phpcs_file->addError(
				'RANWordPress requires PHPCS config "testVersion" to be set to your declared supported PHP range (for example, <config name="testVersion" value="8.2-"/>) so PHPCompatibilityWP cannot silently disable PHP version checks.',
				$stack_ptr,
				'Missing'
			);
		}

		return count( $phpcs_file->getTokens() );
	}
}
