<?php
/**
 * Bootstrap behavior probes for the generated plugin kernel and Console update client.
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Structure_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_plugin_bootstrap_loads_console_client_when_requirements_pass_but_composer_is_missing(): void {
		$this->run_bootstrap_probe(
			'7.2',
			'PressWOW Miscellaneous: Please run "composer install" in the plugin directory.',
			'PressWOW Miscellaneous requires WordPress 7.2 or higher.'
		);
	}

	public function test_plugin_bootstrap_loads_console_client_when_wordpress_requirement_fails(): void {
		$this->run_bootstrap_probe(
			'7.1',
			'PressWOW Miscellaneous requires WordPress 7.2 or higher.',
			'PressWOW Miscellaneous: Please run "composer install" in the plugin directory.'
		);
	}

	public function test_plugin_bootstrap_fails_safe_when_console_update_client_is_missing(): void {
		$this->run_bootstrap_probe(
			'7.2',
			'PressWOW Miscellaneous: Please run "composer install" in the plugin directory.',
			'PressWOW Miscellaneous requires WordPress 7.2 or higher.',
			false
		);
	}

	public function test_uninstall_exits_cleanly_without_wp_uninstall_plugin_constant(): void {
		$probe = <<<'PHP'
<?php
declare( strict_types=1 );

function wp_unschedule_hook(): void {
	exit( 1 );
}

require __UNINSTALL_FILE__;
exit( 0 );
PHP;
		$probe_file = sys_get_temp_dir() . '/pwmisc-uninstall-probe-' . bin2hex( random_bytes( 6 ) ) . '.php';
		$probe      = str_replace( '__UNINSTALL_FILE__', var_export( $this->plugin_dir . '/uninstall.php', true ), $probe );

		try {
			self::assertIsInt( file_put_contents( $probe_file, $probe ) );
			$output = array();
			$code   = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $probe_file ) . ' 2>&1', $output, $code );

			self::assertSame( 0, $code, implode( "\n", $output ) );
		} finally {
			if ( file_exists( $probe_file ) ) {
				unlink( $probe_file );
			}
		}
	}

	private function run_bootstrap_probe(
		string $wordpress_version,
		string $expected_notice,
		string $unexpected_notice,
		bool $include_console_client = true,
	): void {
		$fixture   = sys_get_temp_dir() . '/pwmisc-bootstrap-' . bin2hex( random_bytes( 6 ) );
		$generated = $fixture . '/src/Generated';

		self::assertTrue( mkdir( $generated, 0775, true ) );
		self::assertTrue( copy( $this->plugin_dir . '/presswow-miscellaneous.php', $fixture . '/presswow-miscellaneous.php' ) );
		self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Plugin_Kernel.php', $generated . '/Plugin_Kernel.php' ) );

		if ( $include_console_client ) {
			self::assertTrue( copy( $this->plugin_dir . '/src/Generated/Console_Update_Client.php', $generated . '/Console_Update_Client.php' ) );
		}

		$probe = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
$wp_version             = __WORDPRESS_VERSION__;
$GLOBALS['actions']     = array();
$GLOBALS['filters']     = array();
$expected_notice        = __EXPECTED_NOTICE__;
$unexpected_notice      = __UNEXPECTED_NOTICE__;
$include_console_client = __INCLUDE_CONSOLE_CLIENT__;

function plugin_dir_path( string $file ): string { return dirname( $file ) . '/'; }
function plugin_dir_url( string $file ): string { return ''; }
function plugin_basename( string $file ): string { return 'presswow-miscellaneous/' . basename( $file ); }
function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['actions'][ $hook ][] = array( $callback, $priority, $accepted_args );
}
function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['filters'][ $hook ] = array( $callback, $priority, $accepted_args );
}
function register_activation_hook( string $file, callable $callback ): void {}
function register_deactivation_hook( string $file, callable $callback ): void {}
function __( string $message, string $domain = '' ): string { return $message; }
function esc_html( string $message ): string { return $message; }
function esc_html__( string $message, string $domain = '' ): string { return $message; }
function get_option( string $name, mixed $default = false ): mixed { return $default; }
function flush_rewrite_rules(): void {}

require __DIR__ . '/presswow-miscellaneous.php';
foreach ( array( 'plugins_loaded', 'init' ) as $hook ) {
	usort( $GLOBALS['actions'][ $hook ], static fn ( array $left, array $right ): int => $left[1] <=> $right[1] );
	foreach ( $GLOBALS['actions'][ $hook ] as $registration ) {
		$registration[0]();
	}
}

ob_start();
foreach ( $GLOBALS['actions']['admin_notices'] ?? array() as $registration ) {
	$registration[0]();
}
$notices = (string) ob_get_clean();

$option_paths = isset( $GLOBALS['filters']['pwmlang_option_paths'] )
	? $GLOBALS['filters']['pwmlang_option_paths'][0]( array() )
	: null;

$console_ok = $include_console_client
	? (
		class_exists( PressWOW\Miscellaneous\Generated\Console_Update_Client::class, false )
		&& 4 === count( $GLOBALS['filters'] )
		&& isset( $GLOBALS['filters']['update_plugins_console.presswow.com'] )
		&& isset( $GLOBALS['filters']['plugins_api'] )
		&& isset( $GLOBALS['filters']['upgrader_pre_download'] )
	)
	: (
		! class_exists( PressWOW\Miscellaneous\Generated\Console_Update_Client::class, false )
		&& 1 === count( $GLOBALS['filters'] )
	);

exit(
	! file_exists( __DIR__ . '/vendor/autoload.php' )
	&& array() === $option_paths
	&& isset( $GLOBALS['filters']['pwmlang_option_paths'] )
	&& $console_ok
	&& str_contains( $notices, $expected_notice )
	&& ! str_contains( $notices, $unexpected_notice )
		? 0
		: 1
);
PHP;
		$probe = str_replace(
			array( '__WORDPRESS_VERSION__', '__EXPECTED_NOTICE__', '__UNEXPECTED_NOTICE__', '__INCLUDE_CONSOLE_CLIENT__' ),
			array(
				var_export( $wordpress_version, true ),
				var_export( $expected_notice, true ),
				var_export( $unexpected_notice, true ),
				var_export( $include_console_client, true ),
			),
			$probe
		);

		try {
			self::assertIsInt( file_put_contents( $fixture . '/probe.php', $probe ) );
			$output = array();
			$code   = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $fixture . '/probe.php' ) . ' 2>&1', $output, $code );

			self::assertSame( 0, $code, implode( "\n", $output ) );
		} finally {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $fixture, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $iterator as $entry ) {
				$entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
			}
			rmdir( $fixture );
		}
	}
}
