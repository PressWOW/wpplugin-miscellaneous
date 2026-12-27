<?php
/**
 * Auto Updates feature.
 *
 * Replaces Companion Auto Update with a built-in feature that provides
 * daily automatic updates for core, plugins, themes, and translations
 * with configurable delays and exclusion lists.
 *
 * @package PressWOW\Miscellaneous\Features\AutoUpdates
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\AutoUpdates;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Admin\Feature_Settings;

/**
 * Auto Updates feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Setting defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = array(
		'pwmisc_auto_updates_daily_time'        => '03:00',
		'pwmisc_auto_updates_core_major_delay'  => 1,
		'pwmisc_auto_updates_core_minor_delay'  => 0,
		'pwmisc_auto_updates_plugin_delay'      => 0,
		'pwmisc_auto_updates_theme_delay'       => 0,
		'pwmisc_auto_updates_translation_delay' => 0,
		'pwmisc_auto_updates_excluded_plugins'  => array(),
		'pwmisc_auto_updates_excluded_themes'   => array(),
	);

	/**
	 * Cron hook name.
	 */
	private const CRON_HOOK = 'pwmisc_auto_update_run';

	/**
	 * Option key for first-seen timestamps.
	 */
	private const FIRST_SEEN_OPTION = 'pwmisc_auto_updates_first_seen';

	/**
	 * Option key for the last scheduled time setting.
	 */
	private const SCHEDULED_TIME_OPTION = 'pwmisc_auto_updates_scheduled_time';

	/**
	 * Register WordPress hooks (frontend + admin).
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		// 1. Cron scheduling (settings changes + cron/CLI; admin_init handles admin sync).
		add_action( 'add_option_pwmisc_feature_auto_updates_settings', array( $this, 'ensure_cron_scheduled' ), 10, 0 );
		add_action( 'update_option_pwmisc_feature_auto_updates_settings', array( $this, 'ensure_cron_scheduled' ), 10, 0 );
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			add_action( 'init', array( $this, 'ensure_cron_scheduled' ) );
		}
		add_action( self::CRON_HOOK, array( $this, 'execute_updates' ) );

		// 2. Block WordPress default auto-updates unless we're running.
		add_filter( 'automatic_updater_disabled', array( $this, 'block_default_auto_updates' ) );

		// 3. Core update filters — we control timing via delay, not these.
		add_filter( 'allow_major_auto_core_updates', '__return_true' );
		add_filter( 'allow_minor_auto_core_updates', '__return_true' );
		add_filter( 'allow_dev_auto_core_updates', '__return_false' );

		// 4. Auto-update filters (exclusions + delays during our cron).
		add_filter( 'auto_update_plugin', array( $this, 'should_update_plugin' ), 10, 2 );
		add_filter( 'auto_update_theme', array( $this, 'should_update_theme' ), 10, 2 );
		add_filter( 'auto_update_translation', array( $this, 'should_update_translation' ), 10, 2 );
		add_filter( 'auto_update_core', array( $this, 'should_update_core' ), 10, 2 );

		// 5. Disable WP 5.5+ auto-update UI.
		add_filter( 'plugins_auto_update_enabled', '__return_false' );
		add_filter( 'themes_auto_update_enabled', '__return_false' );

		// 6. Suppress default WP update emails.
		add_filter( 'auto_core_update_send_email', '__return_false' );
		add_filter( 'auto_plugin_update_send_email', '__return_false' );
		add_filter( 'auto_theme_update_send_email', '__return_false' );
		add_filter( 'send_core_update_notification_email', '__return_false' );

		// 7. Cleanup on feature deactivation.
		add_action( 'update_option_pwmisc_active_features', array( $this, 'handle_deactivation' ), 10, 2 );

		// 8. First-seen tracking.
		add_action( 'set_site_transient_update_plugins', array( $this, 'track_plugin_first_seen' ) );
		add_action( 'set_site_transient_update_themes', array( $this, 'track_theme_first_seen' ) );
		add_action( 'set_site_transient_update_core', array( $this, 'track_core_first_seen' ) );
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'admin_init', array( $this, 'ensure_cron_scheduled' ) );
		add_action( 'admin_init', array( $this, 'handle_run_now' ) );
		add_action( 'admin_notices', array( $this, 'show_update_notice' ) );
	}

	// =========================================================================
	// Main Update Execution
	// =========================================================================

	/**
	 * Execute automatic updates.
	 *
	 * Defines the PWMISC_DOING_AUTO_UPDATE constant so our filters allow
	 * updates through, refreshes update transients, then runs WP_Automatic_Updater.
	 *
	 * @return void
	 */
	public function execute_updates(): void {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) ) {
			define( 'PWMISC_DOING_AUTO_UPDATE', true );
		}

		// Ensure required WordPress files are loaded.
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/update.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/theme.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';

		// Refresh update transients so we have the latest data.
		wp_update_plugins();
		wp_update_themes();
		wp_version_check();

		// Run the automatic updater.
		$updater = new \WP_Automatic_Updater();
		$updater->run();
	}

	// =========================================================================
	// Auto-update Filters
	// =========================================================================

	/**
	 * Block WordPress default auto-updates unless our cron is running.
	 *
	 * @return bool True to disable auto-updates, false to allow.
	 */
	public function block_default_auto_updates(): bool {
		return ! ( defined( 'PWMISC_DOING_AUTO_UPDATE' ) && PWMISC_DOING_AUTO_UPDATE );
	}

	/**
	 * Filter whether a plugin should be auto-updated.
	 *
	 * Checks the exclusion list and configured delay.
	 *
	 * @param mixed $update Whether to update.
	 * @param mixed $item   The plugin update object.
	 * @return mixed
	 */
	public function should_update_plugin( mixed $update, mixed $item ): mixed {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) ) {
			return $update;
		}

		if ( ! is_object( $item ) || ! isset( $item->plugin, $item->new_version ) || ! is_string( $item->plugin ) ) {
			return $update;
		}

		$excluded = $this->get_setting( 'pwmisc_auto_updates_excluded_plugins' );
		if ( is_array( $excluded ) && in_array( $item->plugin, $excluded, true ) ) {
			return false;
		}

		$delay = (int) $this->get_setting( 'pwmisc_auto_updates_plugin_delay' );
		if ( 0 < $delay ) {
			$key = 'plugin:' . $item->plugin . ':' . (string) $item->new_version;
			if ( ! $this->is_delay_satisfied( $key, $delay ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Filter whether a theme should be auto-updated.
	 *
	 * Checks the exclusion list and configured delay.
	 *
	 * @param mixed $update Whether to update.
	 * @param mixed $item   The theme update object.
	 * @return mixed
	 */
	public function should_update_theme( mixed $update, mixed $item ): mixed {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) ) {
			return $update;
		}

		if ( ! is_object( $item ) || ! isset( $item->theme, $item->new_version ) || ! is_string( $item->theme ) ) {
			return $update;
		}

		$excluded = $this->get_setting( 'pwmisc_auto_updates_excluded_themes' );
		if ( is_array( $excluded ) && in_array( $item->theme, $excluded, true ) ) {
			return false;
		}

		$delay = (int) $this->get_setting( 'pwmisc_auto_updates_theme_delay' );
		if ( 0 < $delay ) {
			$key = 'theme:' . $item->theme . ':' . (string) $item->new_version;
			if ( ! $this->is_delay_satisfied( $key, $delay ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Filter whether a core update should be auto-installed.
	 *
	 * Distinguishes between major (6.5 → 6.6) and minor (6.5 → 6.5.1) updates
	 * and applies the respective delay.
	 *
	 * @param mixed $update Whether to update.
	 * @param mixed $item   The core update object.
	 * @return mixed
	 */
	public function should_update_core( mixed $update, mixed $item ): mixed {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) ) {
			return $update;
		}

		if ( ! is_object( $item ) || ! isset( $item->current ) || ! is_string( $item->current ) ) {
			return $update;
		}

		$current  = get_bloginfo( 'version' );
		$new      = $item->current;
		$is_major = $this->is_major_core_update( $current, $new );

		if ( $is_major ) {
			$delay = (int) $this->get_setting( 'pwmisc_auto_updates_core_major_delay' );
			$key   = 'core:major:' . $new;
		} else {
			$delay = (int) $this->get_setting( 'pwmisc_auto_updates_core_minor_delay' );
			$key   = 'core:minor:' . $new;
		}

		if ( 0 === $delay ) {
			return true;
		}

		return $this->is_delay_satisfied( $key, $delay );
	}

	/**
	 * Filter whether a translation should be auto-updated.
	 *
	 * Applies the configured translation delay.
	 *
	 * @param mixed $update Whether to update.
	 * @param mixed $item   The translation update object.
	 * @return mixed
	 */
	public function should_update_translation( mixed $update, mixed $item ): mixed {
		if ( ! defined( 'PWMISC_DOING_AUTO_UPDATE' ) ) {
			return $update;
		}

		if ( ! is_object( $item ) || ! isset( $item->type, $item->slug, $item->language, $item->updated ) ) {
			return $update;
		}

		$delay = (int) $this->get_setting( 'pwmisc_auto_updates_translation_delay' );
		if ( 0 === $delay ) {
			return true;
		}

		$key = 'translation:' . (string) $item->type . ':' . (string) $item->slug . ':' . (string) $item->language . ':' . (string) $item->updated;

		return $this->is_delay_satisfied( $key, $delay );
	}

	// =========================================================================
	// Cron Scheduling
	// =========================================================================

	/**
	 * Schedule or reschedule the daily cron event at the configured time.
	 *
	 * Converts the configured time from site timezone to UTC for wp_schedule_event.
	 * Reschedules if the configured time has changed since last scheduling.
	 *
	 * @return void
	 */
	public function ensure_cron_scheduled(): void {
		$configured_time = (string) $this->get_setting( 'pwmisc_auto_updates_daily_time' );
		$saved_time      = $this->get_scheduled_time();

		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( $next && $configured_time === $saved_time ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );

		$timezone = wp_timezone();
		$now      = new \DateTimeImmutable( 'now', $timezone );
		$target   = \DateTimeImmutable::createFromFormat(
			'Y-m-d H:i',
			$now->format( 'Y-m-d' ) . ' ' . $configured_time,
			$timezone
		);

		if ( false === $target ) {
			return;
		}

		// If target time already passed today, schedule for tomorrow.
		if ( $target <= $now ) {
			$target = $target->modify( '+1 day' );
		}

		wp_schedule_event( $target->getTimestamp(), 'daily', self::CRON_HOOK );
		$this->save_scheduled_time( $configured_time );
	}

	// =========================================================================
	// First-seen Tracking
	// =========================================================================

	/**
	 * Track first-seen timestamps for plugin updates.
	 *
	 * Fires when WordPress stores new plugin update data.
	 * Also tracks translation updates included in the plugin transient.
	 *
	 * @param mixed $transient The update_plugins transient data.
	 * @return void
	 */
	public function track_plugin_first_seen( mixed $transient ): void {
		if ( ! is_object( $transient ) ) {
			return;
		}

		$current_keys = array();

		if ( ! empty( $transient->response ) && is_array( $transient->response ) ) {
			foreach ( $transient->response as $plugin_file => $data ) {
				$version = is_object( $data ) ? ( $data->new_version ?? '' ) : ( is_array( $data ) ? ( $data['new_version'] ?? '' ) : '' );
				if ( is_string( $version ) && '' !== $version ) {
					$current_keys[ 'plugin:' . (string) $plugin_file . ':' . $version ] = true;
				}
			}
		}

		$this->sync_first_seen( 'plugin:', $current_keys );
		$this->track_translations_from_transient( $transient );
	}

	/**
	 * Track first-seen timestamps for theme updates.
	 *
	 * Fires when WordPress stores new theme update data.
	 * Also tracks translation updates included in the theme transient.
	 *
	 * @param mixed $transient The update_themes transient data.
	 * @return void
	 */
	public function track_theme_first_seen( mixed $transient ): void {
		if ( ! is_object( $transient ) ) {
			return;
		}

		$current_keys = array();

		if ( ! empty( $transient->response ) && is_array( $transient->response ) ) {
			foreach ( $transient->response as $theme_slug => $data ) {
				$version = is_array( $data ) ? ( $data['new_version'] ?? '' ) : ( is_object( $data ) ? ( $data->new_version ?? '' ) : '' );
				if ( is_string( $version ) && '' !== $version ) {
					$current_keys[ 'theme:' . (string) $theme_slug . ':' . $version ] = true;
				}
			}
		}

		$this->sync_first_seen( 'theme:', $current_keys );
		$this->track_translations_from_transient( $transient );
	}

	/**
	 * Track first-seen timestamps for core updates.
	 *
	 * Fires when WordPress stores new core update data.
	 * Also tracks translation updates included in the core transient.
	 *
	 * @param mixed $transient The update_core transient data.
	 * @return void
	 */
	public function track_core_first_seen( mixed $transient ): void {
		if ( ! is_object( $transient ) ) {
			return;
		}

		$current_keys = array();

		if ( ! empty( $transient->updates ) && is_array( $transient->updates ) ) {
			$current = get_bloginfo( 'version' );

			foreach ( $transient->updates as $update ) {
				if ( ! is_object( $update ) || 'latest' === ( $update->response ?? '' ) ) {
					continue;
				}

				$version = $update->current ?? '';
				if ( ! is_string( $version ) || '' === $version ) {
					continue;
				}

				$type = $this->is_major_core_update( $current, $version ) ? 'major' : 'minor';
				$current_keys[ 'core:' . $type . ':' . $version ] = true;
			}
		}

		$this->sync_first_seen( 'core:', $current_keys );
		$this->track_translations_from_transient( $transient );
	}

	/**
	 * Track first-seen timestamps for translations in any update transient.
	 *
	 * Translation entries are added but not actively cleaned up, as they are
	 * small and naturally replaced when new translations become available.
	 *
	 * @param object $transient The update transient data.
	 * @return void
	 */
	private function track_translations_from_transient( object $transient ): void {
		if ( empty( $transient->translations ) || ! is_array( $transient->translations ) ) {
			return;
		}

		$first_seen = $this->get_first_seen();
		$now        = time();
		$changed    = false;

		foreach ( $transient->translations as $t ) {
			if ( ! is_array( $t ) ) {
				continue;
			}

			$key = sprintf(
				'translation:%s:%s:%s:%s',
				(string) ( $t['type'] ?? '' ),
				(string) ( $t['slug'] ?? '' ),
				(string) ( $t['language'] ?? '' ),
				(string) ( $t['updated'] ?? '' )
			);
			if ( ! isset( $first_seen[ $key ] ) ) {
				$first_seen[ $key ] = $now;
				$changed            = true;
			}
		}

		if ( $changed ) {
			$this->save_first_seen( $first_seen );
		}
	}

	// =========================================================================
	// Admin: Run Now Handler
	// =========================================================================

	/**
	 * Handle the "Run Updates Now" admin action.
	 *
	 * @return void
	 */
	public function handle_run_now(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check before capability and nonce verification.
		if ( ! isset( $_GET['pwmisc_run_updates'] ) || ! is_scalar( $_GET['pwmisc_run_updates'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to run updates.', 'presswow-miscellaneous' ) );
		}

		check_admin_referer( 'pwmisc_run_updates' );

		$this->execute_updates();

		$redirect_url = add_query_arg(
			array(
				'pwmisc_settings' => 'auto-updates',
				'pwmisc_updated'  => '1',
			),
			admin_url( 'tools.php' )
		) . '#pwmisc-feature-auto-updates';

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Show a success notice after running updates manually.
	 *
	 * @return void
	 */
	public function show_update_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'tools' !== $screen->id ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice query args.
		$raw_updated = $_GET['pwmisc_updated'] ?? '';
		if ( ! is_string( $raw_updated ) || '1' !== sanitize_key( wp_unslash( $raw_updated ) ) ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html__( 'Auto updates completed successfully.', 'presswow-miscellaneous' )
		);
	}

	// =========================================================================
	// Deactivation Cleanup
	// =========================================================================

	/**
	 * Clean up cron and options when the feature is deactivated.
	 *
	 * @param mixed $old_value Previous active features array.
	 * @param mixed $new_value New active features array.
	 * @return void
	 */
	public function handle_deactivation( mixed $old_value, mixed $new_value = array() ): void {
		if ( ! is_array( $old_value ) || ! is_array( $new_value ) ) {
			return;
		}

		$was_active = in_array( 'auto-updates', $old_value, true );
		$is_active  = in_array( 'auto-updates', $new_value, true );

		if ( $was_active && ! $is_active ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			$this->clear_state_options();
		}
	}

	// =========================================================================
	// Helpers
	// =========================================================================

	/**
	 * Synchronize first-seen entries for a given prefix.
	 *
	 * Adds new entries and removes stale entries for the specified prefix.
	 *
	 * @param string              $prefix      Entry prefix (e.g., 'plugin:', 'theme:', 'core:').
	 * @param array<string, true> $current_keys Currently available update keys.
	 * @return void
	 */
	private function sync_first_seen( string $prefix, array $current_keys ): void {
		$first_seen = $this->get_first_seen();

		$now     = time();
		$changed = false;

		// Add entries for new updates.
		foreach ( array_keys( $current_keys ) as $key ) {
			if ( ! isset( $first_seen[ $key ] ) ) {
				$first_seen[ $key ] = $now;
				$changed            = true;
			}
		}

		// Remove stale entries for this prefix.
		foreach ( array_keys( $first_seen ) as $key ) {
			if ( str_starts_with( $key, $prefix ) && ! isset( $current_keys[ $key ] ) ) {
				unset( $first_seen[ $key ] );
				$changed = true;
			}
		}

		if ( $changed ) {
			$this->save_first_seen( $first_seen );
		}
	}

	/**
	 * Check if the configured delay has been satisfied for an update.
	 *
	 * @param string $key        The first-seen key.
	 * @param int    $delay_days Number of days to wait.
	 * @return bool True if enough time has passed.
	 */
	private function is_delay_satisfied( string $key, int $delay_days ): bool {
		$first_seen = $this->get_first_seen();

		if ( ! isset( $first_seen[ $key ] ) ) {
			return false;
		}

		return ( time() - $first_seen[ $key ] ) >= ( $delay_days * DAY_IN_SECONDS );
	}

	/**
	 * Read first-seen update timestamps.
	 *
	 * @return array<string, int>
	 */
	private function get_first_seen(): array {
		$first_seen = get_option( self::FIRST_SEEN_OPTION, array() );

		return is_array( $first_seen ) ? $first_seen : array();
	}

	/**
	 * Persist first-seen update timestamps without autoloading.
	 *
	 * @param array<string, int> $first_seen First-seen timestamps keyed by update identifier.
	 * @return void
	 */
	private function save_first_seen( array $first_seen ): void {
		update_option( self::FIRST_SEEN_OPTION, $first_seen, false );
		wp_set_option_autoload( self::FIRST_SEEN_OPTION, false );
	}

	/**
	 * Read the last scheduled daily update time.
	 *
	 * @return string
	 */
	private function get_scheduled_time(): string {
		$saved_time = get_option( self::SCHEDULED_TIME_OPTION, '' );

		return is_string( $saved_time ) ? $saved_time : '';
	}

	/**
	 * Persist the scheduled daily update time without autoloading.
	 *
	 * @param string $configured_time Configured HH:MM update time.
	 * @return void
	 */
	private function save_scheduled_time( string $configured_time ): void {
		update_option( self::SCHEDULED_TIME_OPTION, $configured_time, false );
		wp_set_option_autoload( self::SCHEDULED_TIME_OPTION, false );
	}

	/**
	 * Delete internal scheduling and first-seen state options.
	 *
	 * @return void
	 */
	private function clear_state_options(): void {
		delete_option( self::FIRST_SEEN_OPTION );
		delete_option( self::SCHEDULED_TIME_OPTION );
	}

	/**
	 * Determine if a core update is a major version change.
	 *
	 * A major update changes the major.minor version (e.g., 6.5 → 6.6 or 6.x → 7.x).
	 * A minor update only changes the patch version (e.g., 6.5 → 6.5.1).
	 *
	 * @param string $current     Current WordPress version.
	 * @param string $new_version New version being offered.
	 * @return bool True if it's a major update.
	 */
	private function is_major_core_update( string $current, string $new_version ): bool {
		$current_parts = explode( '.', $current );
		$new_parts     = explode( '.', $new_version );

		return $current_parts[0] !== $new_parts[0]
		|| ( $current_parts[1] ?? '0' ) !== ( $new_parts[1] ?? '0' );
	}

	/**
	 * Get a setting value with fallback to defaults.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	private function get_setting( string $key ): mixed {
		$default = self::DEFAULTS[ $key ] ?? null;

		return Feature_Settings::get_value( 'pwmisc_feature_auto_updates_settings', $key, $default );
	}
}
