<?php
/**
 * Plugin-specific boot smoke probes (early option-path registration and uninstall guard).
 *
 * Generic Plugin_Kernel and Console_Update_Client behavior is verified centrally
 * by root scripts/tests/plugin-kernel-test.php.
 *
 * @package PressWOW\Miscellaneous\Tests\Unit
 */

declare( strict_types=1 );

namespace PressWOW\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class Plugin_Boot_Smoke_Test extends TestCase {
	private string $plugin_dir;

	protected function setUp(): void {
		$this->plugin_dir = dirname( __DIR__, 3 );
	}

	public function test_entry_file_registers_early_pwmlang_option_paths_filter_before_plugins_loaded(): void {
		$probe = <<<'PHP'
<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['filters'] = array();
$GLOBALS['actions'] = array();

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

require __ENTRY_FILE__;

exit(
	isset( $GLOBALS['filters']['pwmlang_option_paths'] )
	&& isset( $GLOBALS['actions']['plugins_loaded'] )
	&& isset( $GLOBALS['actions']['init'] )
		? 0
		: 1
);
PHP;
		$this->assert_probe_exits_zero(
			str_replace( '__ENTRY_FILE__', var_export( $this->plugin_dir . '/presswow-miscellaneous.php', true ), $probe )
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
		$this->assert_probe_exits_zero(
			str_replace( '__UNINSTALL_FILE__', var_export( $this->plugin_dir . '/uninstall.php', true ), $probe )
		);
	}

	private function assert_probe_exits_zero( string $php_code ): void {
		$probe_file = sys_get_temp_dir() . '/pwmisc-boot-probe-' . bin2hex( random_bytes( 6 ) ) . '.php';

		try {
			self::assertIsInt( file_put_contents( $probe_file, $php_code ) );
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
}
