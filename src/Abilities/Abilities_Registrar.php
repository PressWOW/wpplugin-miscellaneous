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
		$this->register_read_only_ability(
			'presswow-miscellaneous/list-features',
			__( 'List Miscellaneous Features', 'presswow-miscellaneous' ),
			__( 'Return all registered PressWOW Miscellaneous features and their active status.', 'presswow-miscellaneous' ),
			'manage_options',
			array( $this, 'execute_list_features' ),
			array(),
			self::list_output_schema(
				'features',
				array(
					'slug'                => 'string',
					'name'                => 'string',
					'description'         => 'string',
					'active'              => 'boolean',
					'settings_configured' => 'boolean',
				)
			)
		);

		if ( $this->feature_manager->is_active( 'reusable-blocks' ) ) {
			$this->register_read_only_ability(
				'presswow-miscellaneous/list-reusable-blocks',
				__( 'List Reusable Blocks', 'presswow-miscellaneous' ),
				__( 'List published reusable block source posts without secret data.', 'presswow-miscellaneous' ),
				'edit_posts',
				array( $this, 'execute_list_reusable_blocks' ),
				array(
					'limit' => self::limit_schema( 50, __( 'Maximum number of reusable blocks to return.', 'presswow-miscellaneous' ) ),
				),
				self::list_output_schema(
					'items',
					array(
						'id'           => 'integer',
						'title'        => 'string',
						'modified_gmt' => 'string',
					)
				)
			);
		}

		if ( $this->feature_manager->is_active( 'microsoft-exchange-smtp-relay' ) ) {
			$this->register_read_only_ability(
				'presswow-miscellaneous/list-email-logs',
				__( 'List SMTP Relay Email Logs', 'presswow-miscellaneous' ),
				__( 'Return recent SMTP relay queue/delivery log summaries without credentials.', 'presswow-miscellaneous' ),
				'manage_options',
				array( $this, 'execute_list_email_logs' ),
				array(
					'limit'  => self::limit_schema( 20, __( 'Maximum number of email log entries to return.', 'presswow-miscellaneous' ) ),
					'status' => array(
						'type'        => 'string',
						'enum'        => array( 'queued', 'sent', 'failed' ),
						'description' => __( 'Optional delivery status filter.', 'presswow-miscellaneous' ),
					),
				),
				self::list_output_schema(
					'logs',
					array(
						'id'        => 'integer',
						'queued_at' => 'string',
						'status'    => 'string',
						'attempts'  => 'integer',
						'subject'   => 'string',
						'to'        => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'smtp_host' => 'string',
					)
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
		foreach ( array_keys( $features ) as $slug ) {
			$option_names[ (string) $slug ] = $feature_settings->get_option_name( (string) $slug );
		}

		$stored_options = array() !== $option_names ? get_options( array_values( $option_names ) ) : array();
		$items          = array();
		foreach ( $features as $slug => $feature ) {
			$slug_key = (string) $slug;
			$items[]  = array(
				'slug'                => $slug_key,
				'name'                => (string) ( $feature['name'] ?? $slug ),
				'description'         => (string) ( $feature['description'] ?? '' ),
				'active'              => $this->feature_manager->is_active( $slug_key ),
				'settings_configured' => is_array( $stored_options[ $option_names[ $slug_key ] ] ?? null ),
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
			return $this->inactive_error( __( 'The Reusable Blocks feature is not active.', 'presswow-miscellaneous' ) );
		}

		$posts = get_posts(
			array(
				'post_type'        => Reusable_Blocks_Feature::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => $this->parse_limit( $input, 50 ),
				'orderby'          => 'title',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		$items = array_map(
			static fn( \WP_Post $post ): array => array(
				'id'           => (int) $post->ID,
				'title'        => (string) get_the_title( $post ),
				'modified_gmt' => (string) $post->post_modified_gmt,
			),
			$posts
		);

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
			return $this->inactive_error( __( 'The SMTP Relay feature is not active.', 'presswow-miscellaneous' ) );
		}

		$status     = is_array( $input ) && is_string( $input['status'] ?? null ) ? $input['status'] : '';
		$query_args = array(
			'post_type'              => Email_Log_Post_Type::POST_TYPE,
			'post_status'            => 'private',
			'posts_per_page'         => $this->parse_limit( $input, 20 ),
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);

		if ( '' !== $status ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Optional status filter for bounded admin diagnostics query.
			$query_args['meta_query'] = array(
				array(
					'key'   => '_pwmisc_email_status',
					'value' => $status,
				),
			);
		}

		$query    = new \WP_Query( $query_args );
		$log_type = new Email_Log_Post_Type();
		$logs     = array();

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$raw_to = $log_type->get_meta( $post->ID, 'to', array() );
			$logs[] = array(
				'id'        => (int) $post->ID,
				'queued_at' => (string) get_date_from_gmt( $post->post_date_gmt, 'Y-m-d H:i:s' ),
				'status'    => (string) $log_type->get_meta( $post->ID, 'status', '' ),
				'attempts'  => absint( $log_type->get_meta( $post->ID, 'attempts', 0 ) ),
				'subject'   => (string) $post->post_title,
				'to'        => is_array( $raw_to ) ? array_values( array_map( 'strval', $raw_to ) ) : array(),
				'smtp_host' => (string) $log_type->get_meta( $post->ID, 'smtp_host', '' ),
			);
		}

		return array(
			'logs'  => $logs,
			'total' => count( $logs ),
		);
	}

	/**
	 * Register one read-only REST-exposed ability.
	 *
	 * @param string               $name              Ability identifier.
	 * @param string               $label             Human-readable label.
	 * @param string               $description       Ability description.
	 * @param string               $capability        Required capability.
	 * @param callable             $execute_callback  Execution callback.
	 * @param array<string, mixed> $input_properties  Optional input schema properties.
	 * @param array<string, mixed> $output_properties Output schema properties.
	 * @return void
	 */
	private function register_read_only_ability(
		string $name,
		string $label,
		string $description,
		string $capability,
		callable $execute_callback,
		array $input_properties,
		array $output_properties,
	): void {
		$input_schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		);
		if ( array() !== $input_properties ) {
			$input_schema['properties'] = $input_properties;
		}

		wp_register_ability(
			$name,
			array(
				'label'                 => $label,
				'description'           => $description,
				'category'              => self::CATEGORY_SLUG,
				'required_capabilities' => array( $capability ),
				'permission_callback'   => static fn(): bool => current_user_can( $capability ),
				'execute_callback'      => $execute_callback,
				'input_schema'          => $input_schema,
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => $output_properties,
				),
				'meta'                  => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Build a standard list-with-total JSON schema definition.
	 *
	 * @param string                                      $list_key   Array property key.
	 * @param array<string, string|array<string, mixed>>  $item_props Item property types or schemas.
	 * @return array<string, mixed>
	 */
	private static function list_output_schema( string $list_key, array $item_props ): array {
		$properties = array();
		foreach ( $item_props as $key => $spec ) {
			$properties[ $key ] = is_string( $spec ) ? array( 'type' => $spec ) : $spec;
		}

		return array(
			$list_key => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => $properties,
				),
			),
			'total'   => array( 'type' => 'integer' ),
		);
	}

	/**
	 * Build a bounded 1..100 integer limit input property schema.
	 *
	 * @param int    $default_limit Default limit.
	 * @param string $description   Property description.
	 * @return array<string, mixed>
	 */
	private static function limit_schema( int $default_limit, string $description ): array {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => 100,
			'default'     => $default_limit,
			'description' => $description,
		);
	}

	/**
	 * Parse a bounded 1..100 limit input value.
	 *
	 * @param mixed $input         Ability input.
	 * @param int   $default_limit Default limit.
	 * @return int
	 */
	private function parse_limit( mixed $input, int $default_limit ): int {
		if ( is_array( $input ) && isset( $input['limit'] ) && is_numeric( $input['limit'] ) ) {
			return max( 1, min( 100, (int) $input['limit'] ) );
		}

		return $default_limit;
	}

	/**
	 * Build a standard inactive-feature error response.
	 *
	 * @param string $message Error message.
	 * @return WP_Error
	 */
	private function inactive_error( string $message ): WP_Error {
		return new WP_Error( 'pwmisc_feature_inactive', $message, array( 'status' => 400 ) );
	}
}
