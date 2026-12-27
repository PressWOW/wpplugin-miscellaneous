<?php
/**
 * WordPress Abilities API registration for PressWOW Miscellaneous.
 *
 * @package PressWOW\Miscellaneous\Abilities
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Abilities;

use PressWOW\Miscellaneous\Admin\Feature_Manager;
use PressWOW\Miscellaneous\Admin\Feature_Settings;
use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;
use PressWOW\Miscellaneous\Features\ReusableBlocks\Feature as Reusable_Blocks_Feature;
use WP_Error;

/**
 * Registers read-only WordPress abilities for PressWOW Miscellaneous.
 */
final class Abilities_Registrar {

	/**
	 * Ability category slug for this plugin.
	 */
	private const CATEGORY_SLUG = 'presswow-miscellaneous';

	/**
	 * Constructor.
	 *
	 * @param Feature_Manager $feature_manager Feature manager service.
	 */
	public function __construct(
		private Feature_Manager $feature_manager,
	) {}

	/**
	 * Register WordPress hooks for abilities and category discovery.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Register the plugin ability category when absent.
	 *
	 * @return void
	 */
	public function register_category(): void {
		if ( wp_has_ability_category( self::CATEGORY_SLUG ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY_SLUG,
			array(
				'label'       => __( 'PressWOW Miscellaneous', 'presswow-miscellaneous' ),
				'description' => __( 'Diagnostics and read-only site state exposed by PressWOW Miscellaneous.', 'presswow-miscellaneous' ),
			)
		);
	}

	/**
	 * Register read-only abilities exposed by this plugin.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
		$read_only_meta = array(
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
			'public'       => true,
			'show_in_rest' => true,
		);

		wp_register_ability(
			'presswow-miscellaneous/list-features',
			array(
				'label'                 => __( 'List Miscellaneous Features', 'presswow-miscellaneous' ),
				'description'           => __( 'Return all registered PressWOW Miscellaneous features and their active status.', 'presswow-miscellaneous' ),
				'category'              => self::CATEGORY_SLUG,
				'required_capabilities' => array( 'manage_options' ),
				'permission_callback'   => static fn(): bool => current_user_can( 'manage_options' ),
				'execute_callback'      => array( $this, 'execute_list_features' ),
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => array(
						'features' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'slug'                => array( 'type' => 'string' ),
									'name'                => array( 'type' => 'string' ),
									'description'         => array( 'type' => 'string' ),
									'active'              => array( 'type' => 'boolean' ),
									'settings_configured' => array( 'type' => 'boolean' ),
								),
							),
						),
						'total'    => array( 'type' => 'integer' ),
					),
				),
				'meta'                  => $read_only_meta,
			)
		);

		if ( $this->feature_manager->is_active( 'reusable-blocks' ) ) {
			wp_register_ability(
				'presswow-miscellaneous/list-reusable-blocks',
				array(
					'label'                 => __( 'List Reusable Blocks', 'presswow-miscellaneous' ),
					'description'           => __( 'List published reusable block source posts without secret data.', 'presswow-miscellaneous' ),
					'category'              => self::CATEGORY_SLUG,
					'required_capabilities' => array( 'edit_posts' ),
					'permission_callback'   => static fn(): bool => current_user_can( 'edit_posts' ),
					'execute_callback'      => array( $this, 'execute_list_reusable_blocks' ),
					'input_schema'          => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'default'              => array(),
						'properties'           => array(
							'limit' => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'maximum'     => 100,
								'default'     => 50,
								'description' => __( 'Maximum number of reusable blocks to return.', 'presswow-miscellaneous' ),
							),
						),
					),
					'output_schema'         => array(
						'type'       => 'object',
						'properties' => array(
							'items' => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'id'           => array( 'type' => 'integer' ),
										'title'        => array( 'type' => 'string' ),
										'modified_gmt' => array( 'type' => 'string' ),
									),
								),
							),
							'total' => array( 'type' => 'integer' ),
						),
					),
					'meta'                  => $read_only_meta,
				)
			);
		}

		if ( $this->feature_manager->is_active( 'microsoft-exchange-smtp-relay' ) ) {
			wp_register_ability(
				'presswow-miscellaneous/list-email-logs',
				array(
					'label'                 => __( 'List SMTP Relay Email Logs', 'presswow-miscellaneous' ),
					'description'           => __( 'Return recent SMTP relay queue/delivery log summaries without credentials.', 'presswow-miscellaneous' ),
					'category'              => self::CATEGORY_SLUG,
					'required_capabilities' => array( 'manage_options' ),
					'permission_callback'   => static fn(): bool => current_user_can( 'manage_options' ),
					'execute_callback'      => array( $this, 'execute_list_email_logs' ),
					'input_schema'          => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'default'              => array(),
						'properties'           => array(
							'limit'  => array(
								'type'        => 'integer',
								'minimum'     => 1,
								'maximum'     => 100,
								'default'     => 20,
								'description' => __( 'Maximum number of email log entries to return.', 'presswow-miscellaneous' ),
							),
							'status' => array(
								'type'        => 'string',
								'enum'        => array( 'queued', 'sent', 'failed' ),
								'description' => __( 'Optional delivery status filter.', 'presswow-miscellaneous' ),
							),
						),
					),
					'output_schema'         => array(
						'type'       => 'object',
						'properties' => array(
							'logs'  => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'id'        => array( 'type' => 'integer' ),
										'queued_at' => array( 'type' => 'string' ),
										'status'    => array( 'type' => 'string' ),
										'attempts'  => array( 'type' => 'integer' ),
										'subject'   => array( 'type' => 'string' ),
										'to'        => array(
											'type'  => 'array',
											'items' => array( 'type' => 'string' ),
										),
										'smtp_host' => array( 'type' => 'string' ),
									),
								),
							),
							'total' => array( 'type' => 'integer' ),
						),
					),
					'meta'                  => $read_only_meta,
				)
			);
		}
	}

	/**
	 * Execute the list-features ability.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>
	 */
	public function execute_list_features( mixed $input = null ): array {
		unset( $input );

		$features         = $this->feature_manager->get_all_features();
		$feature_settings = new Feature_Settings();
		$option_names     = array();
		foreach ( $features as $slug => $feature ) {
			$option_names[ (string) $slug ] = $feature_settings->get_option_name( (string) $slug );
		}

		$stored_options = array() !== $option_names ? get_options( array_values( $option_names ) ) : array();
		$items          = array();
		foreach ( $features as $slug => $feature ) {
			$slug_key            = (string) $slug;
			$option_name         = $option_names[ $slug_key ];
			$settings_configured = is_array( $stored_options[ $option_name ] ?? null );

			$items[] = array(
				'slug'                => $slug_key,
				'name'                => (string) ( $feature['name'] ?? $slug ),
				'description'         => (string) ( $feature['description'] ?? '' ),
				'active'              => $this->feature_manager->is_active( $slug_key ),
				'settings_configured' => $settings_configured,
			);
		}

		return array(
			'features' => $items,
			'total'    => count( $items ),
		);
	}

	/**
	 * Execute the list-reusable-blocks ability.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_list_reusable_blocks( mixed $input = null ): array|WP_Error {
		if ( ! $this->feature_manager->is_active( 'reusable-blocks' ) ) {
			return new WP_Error(
				'pwmisc_feature_inactive',
				__( 'The Reusable Blocks feature is not active.', 'presswow-miscellaneous' ),
				array( 'status' => 400 )
			);
		}

		$limit = 50;
		if ( is_array( $input ) && isset( $input['limit'] ) && is_numeric( $input['limit'] ) ) {
			$limit = max( 1, min( 100, (int) $input['limit'] ) );
		}

		$posts = get_posts(
			array(
				'post_type'        => Reusable_Blocks_Feature::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => $limit,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		$items = array();
		foreach ( $posts as $post ) {
			$items[] = array(
				'id'           => (int) $post->ID,
				'title'        => (string) get_the_title( $post ),
				'modified_gmt' => (string) $post->post_modified_gmt,
			);
		}

		return array(
			'items' => $items,
			'total' => count( $items ),
		);
	}

	/**
	 * Execute the list-email-logs ability.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_list_email_logs( mixed $input = null ): array|WP_Error {
		if ( ! $this->feature_manager->is_active( 'microsoft-exchange-smtp-relay' ) ) {
			return new WP_Error(
				'pwmisc_feature_inactive',
				__( 'The SMTP Relay feature is not active.', 'presswow-miscellaneous' ),
				array( 'status' => 400 )
			);
		}

		$limit  = 20;
		$status = '';
		if ( is_array( $input ) ) {
			if ( isset( $input['limit'] ) && is_numeric( $input['limit'] ) ) {
				$limit = max( 1, min( 100, (int) $input['limit'] ) );
			}
			if ( isset( $input['status'] ) && is_string( $input['status'] ) ) {
				$status = $input['status'];
			}
		}

		$query_args = array(
			'post_type'              => Email_Log_Post_Type::POST_TYPE,
			'post_status'            => 'private',
			'posts_per_page'         => $limit,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);

		if ( '' !== $status ) {
			$query_args['meta_query'] = array(
				array(
					'key'   => '_pwmisc_email_status',
					'value' => $status,
				),
			);
		}

		$query     = new \WP_Query( $query_args );
		$retention = absint(
			Feature_Settings::get_value(
				'pwmisc_feature_microsoft_exchange_smtp_relay_settings',
				'pwmisc_exchange_smtp_log_retention_days',
				14
			)
		);
		$log_type  = new Email_Log_Post_Type( max( 1, $retention ) );
		$logs      = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$raw_to = $log_type->get_meta( $post->ID, 'to', array() );
			$to     = is_array( $raw_to ) ? array_values( array_map( 'strval', $raw_to ) ) : array();

			$logs[] = array(
				'id'        => (int) $post->ID,
				'queued_at' => (string) get_date_from_gmt( $post->post_date_gmt, 'Y-m-d H:i:s' ),
				'status'    => (string) $log_type->get_meta( $post->ID, 'status', '' ),
				'attempts'  => absint( $log_type->get_meta( $post->ID, 'attempts', 0 ) ),
				'subject'   => (string) $post->post_title,
				'to'        => $to,
				'smtp_host' => (string) $log_type->get_meta( $post->ID, 'smtp_host', '' ),
			);
		}

		return array(
			'logs'  => $logs,
			'total' => count( $logs ),
		);
	}
}
