<?php
/**
 * Test-only helpers for Polylang E2E setup.
 *
 * @package PressWOW\Miscellaneous\Tests
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	static function (): void {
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
			'/polylang/languages',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response|WP_Error {
					if ( ! function_exists( 'PLL' ) || ! isset( PLL()->model ) ) {
						return new WP_Error(
							'pwmisc_test_polylang_unavailable',
							'Polylang language model is unavailable.',
							array( 'status' => 500 )
						);
					}

					$languages = $request->get_param( 'languages' );
					$languages = is_array( $languages ) ? $languages : array();
					$created   = array();

					foreach ( $languages as $language ) {
						$language = is_array( $language ) ? $language : array();
						$slug     = sanitize_key( (string) ( $language['slug'] ?? '' ) );

						if ( '' === $slug ) {
							continue;
						}

						if ( PLL()->model->get_language( $slug ) ) {
							$created[] = $slug;
							continue;
						}

						$result = PLL()->model->add_language(
							array(
								'locale'         => sanitize_text_field( (string) ( $language['locale'] ?? '' ) ),
								'name'           => sanitize_text_field( (string) ( $language['name'] ?? $slug ) ),
								'slug'           => $slug,
								'flag_code'      => sanitize_key( (string) ( $language['flag_code'] ?? $slug ) ),
								'no_default_cat' => true,
							)
						);

						if ( is_wp_error( $result ) ) {
							return $result;
						}

						$created[] = $slug;
					}

					if ( in_array( 'en', $created, true ) ) {
						PLL()->model->update_default_lang( 'en' );
					}

					return new WP_REST_Response( array( 'languages' => $created ) );
				},
				'args'                => array(
					'languages' => array(
						'type'     => 'array',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			'pwmisc-test/v1',
			'/polylang/translations',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'callback'            => static function ( WP_REST_Request $request ): WP_REST_Response|WP_Error {
					if ( ! function_exists( 'pll_set_post_language' ) || ! function_exists( 'pll_save_post_translations' ) ) {
						return new WP_Error(
							'pwmisc_test_polylang_unavailable',
							'Polylang post translation functions are unavailable.',
							array( 'status' => 500 )
						);
					}

					$translations = $request->get_param( 'translations' );
					$translations = is_array( $translations ) ? $translations : array();
					$clean         = array();

					foreach ( $translations as $language => $post_id ) {
						$language = sanitize_key( (string) $language );
						$post_id  = absint( $post_id );

						if ( '' === $language || $post_id <= 0 || ! get_post( $post_id ) ) {
							continue;
						}

						pll_set_post_language( $post_id, $language );
						$clean[ $language ] = $post_id;
					}

					if ( count( $clean ) > 1 ) {
						pll_save_post_translations( $clean );
					}

					return new WP_REST_Response( array( 'translations' => $clean ) );
				},
				'args'                => array(
					'translations' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			'pwmisc-test/v1',
			'/polylang/posts/(?P<id>\d+)',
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

					if ( ! function_exists( 'pll_get_post_language' ) || ! function_exists( 'pll_get_post_translations' ) ) {
						return new WP_Error(
							'pwmisc_test_polylang_unavailable',
							'Polylang post translation functions are unavailable.',
							array( 'status' => 500 )
						);
					}

					return new WP_REST_Response(
						array(
							'language'     => pll_get_post_language( $post_id, 'slug' ),
							'translations' => pll_get_post_translations( $post_id ),
						)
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

					if ( function_exists( 'pll_get_post_language' ) && function_exists( 'pll_get_post_translations' ) ) {
						return new WP_REST_Response(
							array(
								'language'     => pll_get_post_language( $post_id, 'slug' ),
								'translations' => pll_get_post_translations( $post_id ),
							)
						);
					}

					return new WP_Error(
						'pwmisc_test_multilingual_unavailable',
						'No multilingual provider is available.',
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
					$allowed  = array(
						'pwmisc_feature_tab_away_message_settings',
					);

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
