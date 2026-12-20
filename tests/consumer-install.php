<?php

declare(strict_types=1);

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This standalone CLI test owns its process-local variables; declarations remain subject to prefix checks.

$root = dirname( __DIR__ );
$tmp  = sys_get_temp_dir() . '/ran-coding-standards-consumer-' . bin2hex( random_bytes( 6 ) );

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the private disposable directory used by this CLI fixture.
if ( ! mkdir( $tmp ) && ! is_dir( $tmp ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Could not create the consumer fixture directory.\n" );
	exit( 1 );
}

register_shutdown_function(
	static function () use ( $tmp ): void {
		if ( ! is_dir( $tmp ) ) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $tmp, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $item ) {
			if ( $item->isLink() || ! $item->isDir() ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Best-effort shutdown cleanup must not mask the original fixture result. Remove only a disposable file created by this fixture.
				@unlink( $item->getPathname() );
			} else {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Best-effort shutdown cleanup must not mask the original fixture result. Remove only the disposable directory created for this CLI fixture.
				@rmdir( $item->getPathname() );
			}
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Best-effort shutdown cleanup must not mask the original fixture result. Remove only the disposable directory created for this CLI fixture.
		@rmdir( $tmp );
	}
);

$composer = getenv( 'COMPOSER_BINARY' );
if ( false === $composer || '' === $composer ) {
	$composer = 'composer';
}
$composer_command = 'composer' === $composer ? $composer : escapeshellarg( $composer );

$php_compat_packages = array(
	'phpcompatibility/php-compatibility',
	'phpcompatibility/phpcompatibility-paragonie',
	'phpcompatibility/phpcompatibility-wp',
);

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read local repository or fixture bytes without requiring a WordPress runtime.
$root_manifest_raw = file_get_contents( $root . '/composer.json' );
$root_manifest     = false !== $root_manifest_raw ? json_decode( $root_manifest_raw, true ) : null;
if ( ! is_array( $root_manifest ) || ! isset( $root_manifest['require-dev'] ) || ! is_array( $root_manifest['require-dev'] ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Could not read package composer.json metadata.\n" );
	exit( 1 );
}

$wp_compat_require_dev = array();
foreach ( $php_compat_packages as $compat_package ) {
	if ( ! isset( $root_manifest['require-dev'][ $compat_package ] ) || ! is_string( $root_manifest['require-dev'][ $compat_package ] ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, sprintf( "Package composer.json is missing require-dev pin for %s.\n", $compat_package ) );
		exit( 1 );
	}
	$wp_compat_require_dev[ $compat_package ] = $root_manifest['require-dev'][ $compat_package ];
}

/**
 * Install an isolated consumer fixture directory using the local package path repository.
 *
 * @param string                $dir         Disposable consumer directory.
 * @param array<string, string> $require_dev Root require-dev map.
 * @return string Contents of the generated composer.lock file.
 */
$install_consumer = static function ( string $dir, array $require_dev ) use ( $root, $composer_command ): string {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the private disposable directory used by this CLI fixture.
	if ( ! mkdir( $dir ) && ! is_dir( $dir ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, sprintf( "Could not create consumer directory %s.\n", $dir ) );
		exit( 1 );
	}

	$composer_config = array(
		'name'         => 'ran/consumer-install-fixture',
		'type'         => 'project',
		'require-dev'  => $require_dev,
		'repositories' => array(
			array(
				'type'    => 'path',
				'url'     => str_replace( '\\', '/', $root ),
				'options' => array(
					'symlink'  => false,
					'versions' => array(
						'rocketsarenostalgic/coding-standards' => '2.0.0',
					),
				),
			),
		),
		'config'       => array(
			'allow-plugins' => array(
				'dealerdirect/phpcodesniffer-composer-installer' => true,
			),
		),
	);

	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Encode machine-readable fixture data or CLI diagnostics without WordPress helpers.
	$json = json_encode( $composer_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write exact disposable fixture or configuration bytes in this CLI-only test.
	if ( false === $json || false === file_put_contents( $dir . '/composer.json', $json . "\n" ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, "Could not write the consumer Composer fixture.\n" );
		exit( 1 );
	}

	$output  = array();
	$command = 'cd ' . escapeshellarg( $dir )
		. ' && ' . $composer_command
		. ' install --no-interaction --prefer-dist --no-progress 2>&1';
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Run the selected local checker or isolated Composer consumer proof as a CLI subprocess.
	exec( $command, $output, $command_status );

	if ( 0 !== $command_status ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, "Consumer root could not install rocketsarenostalgic/coding-standards:\n" . implode( "\n", $output ) . "\n" );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This integer is a process exit status, not rendered output.
		exit( $command_status );
	}

	if ( ! is_file( $dir . '/vendor/rocketsarenostalgic/coding-standards/composer.json' ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, "The consumer fixture did not install rocketsarenostalgic/coding-standards.\n" );
		exit( 1 );
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read local repository or fixture bytes without requiring a WordPress runtime.
	$lockfile = file_get_contents( $dir . '/composer.lock' );
	if ( false === $lockfile ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, "Could not read the consumer fixture lockfile.\n" );
		exit( 1 );
	}

	return $lockfile;
};

/**
 * Run an installed consumer's PHPCS binary and collect JSON diagnostics.
 *
 * @param string        $dir      Consumer root directory.
 * @param string        $standard PHPCS standard name.
 * @param string        $fixture  Target PHP file path.
 * @param list<string>  $args     Additional CLI arguments.
 * @return array{0:int,1:list<array<string, mixed>>,2:string}
 */
$run_consumer_phpcs = static function ( string $dir, string $standard, string $fixture, array $args = array() ): array {
	$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $dir . '/vendor/bin/phpcs' )
		. ' -n --standard=' . escapeshellarg( $standard ) . ' --report=json';
	foreach ( $args as $arg ) {
		$command .= ' ' . escapeshellarg( $arg );
	}
	$command .= ' ' . escapeshellarg( $fixture ) . ' 2>&1';

	$output = array();
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Run the selected local checker or isolated Composer consumer proof as a CLI subprocess.
	exec( $command, $output, $command_status );
	$raw_output = implode( "\n", $output );
	$report     = json_decode( $raw_output, true );
	$messages   = array();
	if ( is_array( $report ) && isset( $report['files'] ) && is_array( $report['files'] ) ) {
		foreach ( $report['files'] as $report_file ) {
			if ( isset( $report_file['messages'] ) && is_array( $report_file['messages'] ) ) {
				$messages = array_merge( $messages, $report_file['messages'] );
			}
		}
	}

	return array( $command_status, $messages, $raw_output );
};

// 1. Stable-only consumer root without the suggested PHPCompatibilityWP alpha stack.
$stable_dir = $tmp . '/stable-only';
$installed  = $install_consumer(
	$stable_dir,
	array(
		'rocketsarenostalgic/coding-standards' => '2.0.0',
	)
);

foreach ( array_merge( $php_compat_packages, array( 'phpstan/phpstan' ) ) as $development_package ) {
	if ( false !== strpos( $installed, '"name": "' . $development_package . '"' ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, sprintf( "Stable consumers unexpectedly install development package %s.\n", $development_package ) );
		exit( 1 );
	}
}

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read local repository or fixture bytes without requiring a WordPress runtime.
$installed_manifest_raw = file_get_contents( $stable_dir . '/vendor/rocketsarenostalgic/coding-standards/composer.json' );
$installed_manifest     = false !== $installed_manifest_raw ? json_decode( $installed_manifest_raw, true ) : null;
if ( ! is_array( $installed_manifest ) || ! isset( $installed_manifest['suggest'] ) || ! is_array( $installed_manifest['suggest'] ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Installed rocketsarenostalgic/coding-standards composer.json does not declare suggest metadata.\n" );
	exit( 1 );
}
foreach ( $php_compat_packages as $suggested_package ) {
	if ( ! isset( $installed_manifest['suggest'][ $suggested_package ] ) || '' === trim( (string) $installed_manifest['suggest'][ $suggested_package ] ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, sprintf( "Installed rocketsarenostalgic/coding-standards composer.json is missing suggest metadata for %s.\n", $suggested_package ) );
		exit( 1 );
	}
}

// Without the suggested PHPCompatibilityWP stack, RANWordPress must fail explicitly rather than silently.
$missing_stack_output = array();
// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Run the selected local checker or isolated Composer consumer proof as a CLI subprocess.
exec(
	escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $stable_dir . '/vendor/bin/phpcs' )
	. ' -e --standard=RANWordPress 2>&1',
	$missing_stack_output,
	$missing_stack_status
);
$missing_stack_text = implode( "\n", $missing_stack_output );
if ( 0 === $missing_stack_status || false === strpos( $missing_stack_text, 'PHPCompatibilityWP' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "RANWordPress did not explicitly report missing PHPCompatibilityWP in a stable-only consumer:\n" . $missing_stack_text . "\n" );
	exit( 1 );
}

// Prove opt-in sniffs remain runnable without dev-only alpha dependencies.
$owned_fixture = $stable_dir . '/owned-methods.php';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write exact disposable fixture or configuration bytes in this CLI-only test.
if ( false === file_put_contents( $owned_fixture, '<?php class OwnedExample extends \\RuntimeException { private function ownedCamelCase() {} }' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Could not write the installed owned-method fixture.\n" );
	exit( 1 );
}
list($owned_status, $owned_messages, $owned_raw) = $run_consumer_phpcs( $stable_dir, 'RANOwnedMethods', $owned_fixture );
if ( 1 !== $owned_status || 1 !== count( $owned_messages )
	|| 'RANOwnedMethods.NamingConventions.ValidMethodName.NotSnakeCase' !== ( $owned_messages[0]['source'] ?? null )
) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Installed owned-method enforcement failed:\n" . $owned_raw . "\n" );
	exit( 1 );
}

$pcre_fixture = $stable_dir . '/security-pcre.php';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write exact disposable fixture or configuration bytes in this CLI-only test.
if ( false === file_put_contents( $pcre_fixture, "<?php preg_match( '/^[0-9a-f]{40}$/i', \$sha );\n" ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Could not write the installed RANSecurity fixture.\n" );
	exit( 1 );
}
list($pcre_status, $pcre_messages, $pcre_raw) = $run_consumer_phpcs( $stable_dir, 'RANSecurity', $pcre_fixture );
if ( 1 !== $pcre_status || 1 !== count( $pcre_messages )
	|| 'RANSecurity.Pcre.StrictEndAnchor.UnanchoredEndDollar' !== ( $pcre_messages[0]['source'] ?? null )
) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Installed RANSecurity enforcement failed:\n" . $pcre_raw . "\n" );
	exit( 1 );
}

// 2. WordPress consumer root with the suggested PHPCompatibilityWP stack pinned at root.
$wp_dir       = $tmp . '/wordpress';
$wp_installed = $install_consumer(
	$wp_dir,
	array_merge(
		array(
			'rocketsarenostalgic/coding-standards' => '2.0.0',
		),
		$wp_compat_require_dev
	)
);

if ( false !== strpos( $wp_installed, '"name": "phpstan/phpstan"' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "WordPress consumers unexpectedly install phpstan/phpstan.\n" );
	exit( 1 );
}

foreach ( array( 'RANWordPress', 'RANWordPressPlugin', 'RANWordPressLibrary' ) as $wp_standard ) {
	$resolve_output = array();
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Run the selected local checker or isolated Composer consumer proof as a CLI subprocess.
	exec(
		escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $wp_dir . '/vendor/bin/phpcs' )
		. ' -e --standard=' . escapeshellarg( $wp_standard ) . ' 2>&1',
		$resolve_output,
		$resolve_status
	);
	if ( 0 !== $resolve_status ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
		fwrite( STDERR, sprintf( "Installed consumer could not resolve %s:\n%s\n", $wp_standard, implode( "\n", $resolve_output ) ) );
		exit( 1 );
	}
}

$wp_valid_fixture = $wp_dir . '/wordpress-valid.php';
$wp_valid_source  = <<<'PHP'
<?php
/**
 * Clean WordPress consumer fixture.
 *
 * @package RANConsumerFixture
 */

namespace RANConsumerFixture;

/**
 * Representative consumer class.
 */
final class Example {
	/**
	 * Return a stable boolean.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return true;
	}
}
PHP;
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write exact disposable fixture or configuration bytes in this CLI-only test.
if ( false === file_put_contents( $wp_valid_fixture, $wp_valid_source . "\n" ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Could not write the installed WordPress valid fixture.\n" );
	exit( 1 );
}

$wp_php83_fixture = $wp_dir . '/wordpress-php83.php';
$wp_php83_source  = <<<'PHP'
<?php
/**
 * PHP 8.3 compatibility fixture.
 *
 * @package RANConsumerFixture
 */

namespace RANConsumerFixture;

/**
 * Representative PHP 8.3 typed constant fixture.
 */
final class TypedConstantExample {
	public const string VALUE = 'ok';
}

json_validate( 'null' );
PHP;
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write exact disposable fixture or configuration bytes in this CLI-only test.
if ( false === file_put_contents( $wp_php83_fixture, $wp_php83_source . "\n" ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Could not write the installed WordPress PHP 8.3 fixture.\n" );
	exit( 1 );
}

$missing_test_version_code = 'RANWordPress.Compatibility.RequireTestVersion.Missing';

list($unset_status, $unset_messages, $unset_raw) = $run_consumer_phpcs( $wp_dir, 'RANWordPressPlugin', $wp_php83_fixture );
$unset_sources                                   = array_column( $unset_messages, 'source' );
if ( 0 === $unset_status || ! in_array( $missing_test_version_code, $unset_sources, true ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Installed RANWordPressPlugin failed to guard missing testVersion:\n" . $unset_raw . "\n" );
	exit( 1 );
}

list($compat_status, $compat_messages, $compat_raw) = $run_consumer_phpcs(
	$wp_dir,
	'RANWordPressPlugin',
	$wp_php83_fixture,
	array( '--runtime-set', 'testVersion', '8.2-' )
);
$compat_sources                                     = array_column( $compat_messages, 'source' );
if ( 0 === $compat_status
	|| in_array( $missing_test_version_code, $compat_sources, true )
	|| ! in_array( 'PHPCompatibility.Classes.NewTypedConstants.Found', $compat_sources, true )
	|| ! in_array( 'PHPCompatibility.FunctionUse.NewFunctions.json_validateFound', $compat_sources, true )
) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Installed RANWordPressPlugin with testVersion=8.2- did not report PHPCompatibilityWP diagnostics:\n" . $compat_raw . "\n" );
	exit( 1 );
}

list($valid_status, $valid_messages, $valid_raw) = $run_consumer_phpcs(
	$wp_dir,
	'RANWordPressPlugin',
	$wp_valid_fixture,
	array( '--runtime-set', 'testVersion', '7.4-' )
);
if ( 0 !== $valid_status || array() !== $valid_messages ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
	fwrite( STDERR, "Installed RANWordPressPlugin rejected a clean consumer fixture with testVersion=7.4-:\n" . $valid_raw . "\n" );
	exit( 1 );
}

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write process-local CLI diagnostics to STDOUT or STDERR without a WordPress runtime.
fwrite( STDOUT, "Stable-only and RANWordPress consumer roots honor suggest metadata, guard missing testVersion, and enforce PHPCompatibilityWP.\n" );
