<?php
/**
 * Plugin Name: PressWOW Miscellaneous
 * Plugin URI: https://presswow.com/miscellaneous
 * Description: Modular container for small WordPress features with individual activation and native settings.
 * Version: 6.2.0
 * Update URI: https://console.presswow.com/plugins/presswow-miscellaneous
 * Requires at least: 7.2
 * Requires PHP: 8.5
 * Author: PressWOW
 * Author URI: https://presswow.com
 * License: MIT
 * Copyright: Copyright (c) 2026 Stefanie Hetjens
 * Text Domain: presswow-miscellaneous
 * Domain Path: /languages
 *
 * @package PressWOW\Miscellaneous
 */

declare( strict_types=1 );

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'PWMISC_VERSION', '6.2.0' );
define( 'PWMISC_FILE', __FILE__ );
define( 'PWMISC_PATH', plugin_dir_path( __FILE__ ) );
define( 'PWMISC_URL', plugin_dir_url( __FILE__ ) );
define( 'PWMISC_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Register active features' language-aware option paths with PressWOW Multi-Language.
 *
 * Attached at file load (before plugins_loaded) so providers collecting option
 * paths on plugins_loaded see active features regardless of plugin load order.
 *
 * @param mixed $registrations Existing option-path registrations.
 * @return array<int, mixed>
 */
function pwmisc_register_multilanguage_option_paths( mixed $registrations ): array {
	$registrations = is_array( $registrations ) ? $registrations : array();
	if ( ! class_exists( \PressWOW\Miscellaneous\Plugin::class ) ) {
		$autoload = PWMISC_PATH . 'vendor/autoload.php';
		if ( ! is_readable( $autoload ) ) {
			return $registrations;
		}
		require_once $autoload;
	}

	return \PressWOW\Miscellaneous\Plugin::register_multilanguage_option_paths( $registrations );
}
add_filter( 'pwmlang_option_paths', 'pwmisc_register_multilanguage_option_paths' );

require_once PWMISC_PATH . 'src/Generated/Plugin_Kernel.php';

/**
 * Check plugin requirements.
 *
 * @return bool True if requirements are met.
 */
function pwmisc_check_requirements(): bool {
	return \PressWOW\Miscellaneous\Generated\Plugin_Kernel::check_requirements();
}

/**
 * Load Composer autoloader.
 *
 * @return bool True if autoloader loaded successfully.
 */
function pwmisc_load_autoloader(): bool {
	return \PressWOW\Miscellaneous\Generated\Plugin_Kernel::load_autoloader();
}

/**
 * Initialize the plugin.
 *
 * @return void
 */
function pwmisc_init(): void {
	\PressWOW\Miscellaneous\Generated\Plugin_Kernel::boot();
}
add_action( 'plugins_loaded', 'pwmisc_init' );

/**
 * Initialize the generated PressWOW Console update client.
 *
 * @return void
 */
function pwmisc_init_update_checker(): void {
	\PressWOW\Miscellaneous\Generated\Plugin_Kernel::init_update_checker();
}
add_action( 'init', 'pwmisc_init_update_checker' );

/**
 * Unschedule every cron hook registered by PressWOW Miscellaneous.
 *
 * @return void
 */
function pwmisc_unschedule_all_cron_hooks(): void {
	$cron_hooks = array(
		'pwmisc_auto_update_run',
		'pwmisc_check_depublications',
		'pwmisc_exchange_smtp_send_email',
		'pwmisc_exchange_smtp_cleanup_logs',
	);

	foreach ( $cron_hooks as $cron_hook ) {
		wp_unschedule_hook( $cron_hook );
	}
}

/**
 * Plugin activation hook.
 *
 * @param mixed $network_wide Whether activated network-wide.
 * @return void
 */
function pwmisc_activate( mixed $network_wide = false ): void {
	unset( $network_wide );
	flush_rewrite_rules();
}

/**
 * Plugin deactivation hook.
 *
 * @param mixed $network_wide Whether deactivated network-wide.
 * @return void
 */
function pwmisc_deactivate( mixed $network_wide = false ): void {
	if ( (bool) $network_wide && function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		if ( is_array( $site_ids ) ) {
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				try {
					pwmisc_unschedule_all_cron_hooks();
					flush_rewrite_rules();
				} finally {
					restore_current_blog();
				}
			}

			return;
		}
	}

	pwmisc_unschedule_all_cron_hooks();
	flush_rewrite_rules();
}

\PressWOW\Miscellaneous\Generated\Plugin_Kernel::register_lifecycle_hooks( 'pwmisc_activate', 'pwmisc_deactivate', false, true );
