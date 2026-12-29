<?php
/**
 * Test-only REST helpers for PressWOW Miscellaneous E2E tests.
 *
 * @package PressWOW\Miscellaneous\Tests
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PWMISC_E2E_DEFAULT_ACTIVE_FEATURES = array(
	'admin-overflow-menu',
	'auto-updates',
	'clean-admin',
	'clone-post',
	'custom-404-page',
	'depublication',
	'group-alignment',
	'hide-title-prefixes',
	'latest-youtube-video',
	'microsoft-exchange-smtp-relay',
	'page-ordering',
	'popup',
	'reusable-blocks',
	'svg-upload',
	'tab-away-message',
	'toc-exclude',
);

const PWMISC_E2E_DEFAULT_OPTIONS = array(
	'pwmisc_feature_admin_overflow_menu_settings'           => array(
		'pwmisc_admin_overflow_menu_items' => array(),
	),
	'pwmisc_feature_custom_404_page_settings'               => array(
		'pwmisc_custom_404_page_id' => 0,
	),
	'pwmisc_feature_auto_updates_settings'                  => array(
		'pwmisc_auto_updates_daily_time'        => '03:00',
		'pwmisc_auto_updates_core_major_delay'  => 1,
		'pwmisc_auto_updates_core_minor_delay'  => 0,
		'pwmisc_auto_updates_plugin_delay'      => 0,
		'pwmisc_auto_updates_theme_delay'       => 0,
		'pwmisc_auto_updates_translation_delay' => 0,
		'pwmisc_auto_updates_excluded_plugins'  => array(),
		'pwmisc_auto_updates_excluded_themes'   => array(),
	),
	'pwmisc_feature_microsoft_exchange_smtp_relay_settings' => array(
		'pwmisc_exchange_smtp_from_name'  => '',
		'pwmisc_exchange_smtp_from_email' => '',
		'pwmisc_exchange_smtp_reply_to'   => '',
		'pwmisc_exchange_smtp_host'       => '',
		'pwmisc_exchange_smtp_port'       => 25,
	),
	'pwmisc_feature_tab_away_message_settings'              => array(
		'pwmisc_tab_away_text'  => 'We miss you 😢 {{site_title}}',
		'pwmisc_tab_away_timer' => 240,
	),
);

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'pwmisc-test/v1',
			'/reset',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response {
					global $wpdb;

					$preserve_posts = (bool) $request->get_param( 'preserve_posts' );
					if ( ! $preserve_posts ) {
						$active_features = $request->get_param( 'active_features' );
						if ( is_array( $active_features ) ) {
							$active_features = array_values( array_map( 'sanitize_key', $active_features ) );
						} else {
							$active_features = PWMISC_E2E_DEFAULT_ACTIVE_FEATURES;
						}
						update_option( 'pwmisc_active_features', $active_features );

						foreach ( PWMISC_E2E_DEFAULT_OPTIONS as $option_name => $default_value ) {
							update_option( $option_name, $default_value, false );
						}
					}

					$custom_options = $request->get_param( 'options' );
					if ( is_array( $custom_options ) ) {
						foreach ( $custom_options as $option_name => $value ) {
							$option_name = sanitize_key( (string) $option_name );
							if ( array_key_exists( $option_name, PWMISC_E2E_DEFAULT_OPTIONS ) && is_array( $value ) ) {
								update_option( $option_name, $value, false );
							}
						}
					}

					$post_types = $preserve_posts ? array() : array( 'pwmisc_popup', 'pwmisc_email_log' );
					$extra      = $request->get_param( 'delete_post_types' );
					$allowed_pt = array( 'post', 'page', 'pwmisc_popup', 'pwmisc_email_log', 'pwmisc_reuse_block', 'attachment' );
					if ( is_array( $extra ) ) {
						foreach ( $extra as $pt ) {
							$pt = sanitize_key( (string) $pt );
							if ( in_array( $pt, $allowed_pt, true ) ) {
								$post_types[] = $pt;
							}
						}
					}
					$post_types = array_values( array_unique( $post_types ) );

					foreach ( $post_types as $post_type ) {
						$ids = get_posts(
							array(
								'post_type'      => $post_type,
								'post_status'    => 'any',
								'posts_per_page' => -1,
								'fields'         => 'ids',
								'no_found_rows'  => true,
							)
						);
						foreach ( $ids as $id ) {
							if ( 'attachment' === $post_type ) {
								wp_delete_attachment( (int) $id, true );
							} else {
								wp_delete_post( (int) $id, true );
							}
						}
					}

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk clears test transients.
					$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_pwmisc_yt_latest_%' OR option_name LIKE '_transient_timeout_pwmisc_yt_latest_%'" );

					$transients = $request->get_param( 'transients' );
					if ( is_array( $transients ) ) {
						foreach ( $transients as $key => $spec ) {
							$key = sanitize_key( (string) $key );
							if ( ! str_starts_with( $key, 'pwmisc_' ) ) {
								continue;
							}
							$value = is_array( $spec ) ? ( $spec['value'] ?? '' ) : $spec;
							$ttl   = is_array( $spec ) ? absint( $spec['ttl'] ?? 900 ) : 900;
							set_transient( $key, $value, $ttl );
						}
					}

					if ( (bool) $request->get_param( 'flush_rewrite_rules' ) ) {
						flush_rewrite_rules( false );
					}

					return new WP_REST_Response( array( 'reset' => true ) );
				},
			)
		);

		register_rest_route(
			'pwmisc-test/v1',
			'/smtp/send-test-mail',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response {
					$to      = sanitize_email( (string) $request->get_param( 'to' ) );
					$subject = sanitize_text_field( (string) $request->get_param( 'subject' ) );
					$message = (string) $request->get_param( 'message' );
					$error   = '';
					$capture = static function ( WP_Error $wp_error ) use ( &$error ): void {
						$error = $wp_error->get_error_message();
					};
					add_action( 'wp_mail_failed', $capture );
					try {
						$sent = wp_mail( $to, $subject, $message );
					} finally {
						remove_action( 'wp_mail_failed', $capture );
					}

					// Prevent background wp-cron from attempting outbound TCP delivery during E2E.
					wp_unschedule_hook( 'pwmisc_exchange_smtp_send_email' );

					return new WP_REST_Response(
						array(
							'sent'  => (bool) $sent,
							'error' => $error,
						)
					);
				},
				'args'                => array(
					'to'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'subject' => array(
						'type'     => 'string',
						'required' => true,
					),
					'message' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			'pwmisc-test/v1',
			'/plugins/(?P<action>activate|deactivate|status)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'activate_plugins' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response|WP_Error {
					$action = sanitize_key( (string) $request->get_param( 'action' ) );
					$plugin = sanitize_text_field( (string) $request->get_param( 'plugin' ) );

					if ( '' === $plugin ) {
						return new WP_Error(
							'pwmisc_test_missing_plugin',
							'Missing plugin file.',
							array( 'status' => 400 )
						);
					}

					require_once ABSPATH . 'wp-admin/includes/plugin.php';

					if ( ! file_exists( WP_PLUGIN_DIR . '/' . $plugin ) ) {
						return new WP_Error(
							'pwmisc_test_plugin_missing',
							'Plugin file does not exist.',
							array( 'status' => 404 )
						);
					}

					if ( 'activate' === $action && ! is_plugin_active( $plugin ) ) {
						$result = activate_plugin( $plugin );
						if ( is_wp_error( $result ) ) {
							return $result;
						}
					}

					if ( 'deactivate' === $action && is_plugin_active( $plugin ) ) {
						deactivate_plugins( $plugin );
					}

					return new WP_REST_Response(
						array(
							'plugin' => $plugin,
							'status' => is_plugin_active( $plugin ) ? 'active' : 'inactive',
						)
					);
				},
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'required' => true,
					),
					'plugin' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			'pwmisc-test/v1',
			'/multilingual/posts/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response|WP_Error {
					$post_id = absint( $request->get_param( 'id' ) );
					if ( ! get_post( $post_id ) ) {
						return new WP_Error(
							'pwmisc_test_post_missing',
							'Post does not exist.',
							array( 'status' => 404 )
						);
					}

					if ( function_exists( 'pwmlang_get_post_language' ) && function_exists( 'pwmlang_get_post_translations' ) ) {
						return new WP_REST_Response(
							array(
								'language'     => pwmlang_get_post_language( $post_id ),
								'translations' => pwmlang_get_post_translations( $post_id ),
							)
						);
					}

					return new WP_Error(
						'pwmisc_test_multilingual_unavailable',
						'PressWOW Multi-Language is unavailable.',
						array( 'status' => 500 )
					);
				},
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			'pwmisc-test/v1',
			'/multilingual/options',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response {
					$language = sanitize_key( (string) $request->get_param( 'language' ) );
					$option   = sanitize_key( (string) $request->get_param( 'option' ) );
					$value    = $request->get_param( 'value' );
					$allowed  = array( 'pwmisc_feature_tab_away_message_settings' );

					if ( ! in_array( $option, $allowed, true ) || ! is_array( $value ) ) {
						return new WP_REST_Response( array( 'updated' => false ), 400 );
					}

					$update = static fn(): bool => update_option( $option, $value, false );
					if ( '' !== $language && function_exists( 'pwmlang_with_language' ) ) {
						$updated = (bool) pwmlang_with_language( $language, $update );
					} else {
						$updated = $update();
					}

					return new WP_REST_Response( array( 'updated' => $updated ) );
				},
				'args'                => array(
					'language' => array( 'type' => 'string' ),
					'option'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'value'    => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			'pwmisc-test/v1',
			'/multilingual/exact-url/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response {
					$post_id  = absint( $request->get_param( 'id' ) );
					$language = sanitize_key( (string) $request->get_param( 'language' ) );

					if ( function_exists( 'pwmlang_get_exact_post_url' ) && function_exists( 'pwmlang_with_language' ) ) {
						$url = pwmlang_with_language(
							$language,
							static fn(): string => pwmlang_get_exact_post_url( $post_id )
						);
					} else {
						$url = get_permalink( $post_id );
					}

					return new WP_REST_Response(
						array( 'url' => is_string( $url ) ? $url : '' )
					);
				},
				'args'                => array(
					'id'       => array(
						'type'     => 'integer',
						'required' => true,
					),
					'language' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}
);
