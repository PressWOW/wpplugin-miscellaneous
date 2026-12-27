<?php
/**
 * Popup feature.
 *
 * Registers the pwmisc_popup custom post type and renders
 * matching popups on the frontend with configurable triggers,
 * positioning, overlay, and frequency control.
 *
 * @package PressWOW\Miscellaneous\Features\Popup
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Popup;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Features\Popup\PostTypes\Popup_Post_Type;

/**
 * Popup feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	/**
	 * Custom post type slug.
	 */
	public const POST_TYPE = 'pwmisc_popup';

	/**
	 * Object cache group for published popup IDs.
	 */
	public const CACHE_GROUP = 'pwmisc_popup';

	/**
	 * Object cache version key invalidated when popups change.
	 */
	private const CACHE_VERSION_KEY = 'published_version';

	/**
	 * Maximum published popups fetched per paginated query.
	 */
	private const QUERY_BATCH_SIZE = 100;

	/** Allowed editor presentation overrides. */
	private const STYLE_OVERRIDES = array(
		'position_desktop',
		'position_mobile',
		'width_desktop',
		'rounded_corners',
		'overlay_color',
		'close_button_color',
	);

	/**
	 * Page-eligible candidates cached for this feature instance.
	 *
	 * @var array<\WP_Post>|null
	 */
	private ?array $matching_popups = null;

	/**
	 * Meta field defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = array(
		'_pwmisc_popup_position_desktop'          => 'center',
		'_pwmisc_popup_position_mobile'           => 'bottom',
		'_pwmisc_popup_width_desktop'             => 600,
		'_pwmisc_popup_show_overlay'              => true,
		'_pwmisc_popup_overlay_color'             => 'rgba(0,0,0,0.5)',
		'_pwmisc_popup_close_on_outside'          => true,
		'_pwmisc_popup_show_close_button'         => true,
		'_pwmisc_popup_close_button_color'        => '',
		'_pwmisc_popup_rounded_corners'           => true,
		'_pwmisc_popup_triggers'                  => array( 'time_delay' ),
		'_pwmisc_popup_time_delay'                => 5,
		'_pwmisc_popup_activity_delay'            => 0,
		'_pwmisc_popup_scroll_percent'            => 50,
		'_pwmisc_popup_url_param_name'            => '',
		'_pwmisc_popup_url_param_value'           => '',
		'_pwmisc_popup_show_on'                   => 'all_pages',
		'_pwmisc_popup_specific_pages'            => array(),
		'_pwmisc_popup_specific_post_types'       => array(),
		'_pwmisc_popup_frequency'                 => 'once_per_session',
		'_pwmisc_popup_require_close'             => true,
		'_pwmisc_popup_require_close_reopen_mode' => 'next_eligible_page_load',
		'_pwmisc_popup_priority'                  => 10,
		'_pwmisc_popup_anchor'                    => '',
		'_pwmisc_popup_style_overrides'           => array(),
	);

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		( new Popup_Post_Type() )->register_hooks();
		add_action( 'init', array( $this, 'register_meta' ) );
		add_filter( 'pll_get_post_types', array( $this, 'register_polylang_post_type' ) );
		add_filter( 'pwforms_embed_source_is_public', array( $this, 'is_public_form_source' ), 10, 2 );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'invalidate_published_popups_cache' ) );
		add_action( 'deleted_post', array( $this, 'maybe_invalidate_cache_for_post' ), 10, 2 );
		add_action( 'trashed_post', array( $this, 'maybe_invalidate_cache_for_post' ) );
		add_action( 'untrashed_post', array( $this, 'maybe_invalidate_cache_for_post' ) );
		add_action( 'transition_post_status', array( $this, 'maybe_invalidate_cache_on_status_transition' ), 10, 3 );

		if ( ! is_admin() ) {
			add_action( 'wp', array( $this, 'reset_matching_popups' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_frontend' ) );
			add_action( 'wp_footer', array( $this, 'render_popup_containers' ) );
		}
	}

	/**
	 * Reset per-request matched popups when WordPress initializes the main query.
	 *
	 * @return void
	 */
	public function reset_matching_popups(): void {
		$this->matching_popups = null;
	}

	/**
	 * Invalidate cached published popup IDs after popup mutations.
	 *
	 * @return void
	 */
	public function invalidate_published_popups_cache(): void {
		$this->matching_popups = null;
		$current               = wp_cache_get( self::CACHE_VERSION_KEY, self::CACHE_GROUP );
		$next                  = is_numeric( $current ) ? (int) $current + 1 : 1;

		wp_cache_set( self::CACHE_VERSION_KEY, $next, self::CACHE_GROUP );
	}

	/**
	 * Invalidate the popup cache when a popup post is trashed, untrashed, or deleted.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $post    Optional post object passed by deleted_post.
	 * @return void
	 */
	public function maybe_invalidate_cache_for_post( mixed $post_id, mixed $post = null ): void {
		if ( ! $post instanceof \WP_Post ) {
			$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;
			$post    = $post_id > 0 ? get_post( $post_id ) : null;
		}

		if ( $post instanceof \WP_Post && self::POST_TYPE === $post->post_type ) {
			$this->invalidate_published_popups_cache();
		}
	}

	/**
	 * Invalidate the popup cache when a popup changes status.
	 *
	 * @param mixed $new_status New post status.
	 * @param mixed $old_status Previous post status.
	 * @param mixed $post       Post object.
	 * @return void
	 */
	public function maybe_invalidate_cache_on_status_transition( mixed $new_status, mixed $old_status, mixed $post ): void {
		unset( $new_status, $old_status );

		if ( $post instanceof \WP_Post && self::POST_TYPE === $post->post_type ) {
			$this->invalidate_published_popups_cache();
		}
	}

	/**
	 * Register admin-only hooks.
	 *
	 * @return void
	 */
	public function register_admin_hooks(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'add_meta_boxes', array( $this, 'remove_custom_fields_metabox' ) );
	}

	/**
	 * Remove the classic "Custom Fields" meta box — all settings live in the Gutenberg sidebar.
	 *
	 * @return void
	 */
	public function remove_custom_fields_metabox(): void {
		remove_meta_box( 'postcustom', self::POST_TYPE, 'normal' );
	}

	/**
	 * Register the popup CPT as translatable with Polylang.
	 *
	 * @param mixed $post_types Translatable post types.
	 * @return array<string, string>
	 */
	public function register_polylang_post_type( mixed $post_types ): array {
		$post_types                    = is_array( $post_types ) ? $post_types : array();
		$post_types[ self::POST_TYPE ] = self::POST_TYPE;
		return $post_types;
	}

	/**
	 * Allow Forms to validate published popup embeds on render and submission.
	 *
	 * @param mixed $is_public Existing source eligibility.
	 * @param mixed $source    Candidate source document.
	 * @return bool
	 */
	public function is_public_form_source( mixed $is_public, mixed $source ): bool {
		if ( ! $source instanceof \WP_Post || self::POST_TYPE !== $source->post_type ) {
			return (bool) $is_public;
		}

		return 'publish' === $source->post_status && '' === $source->post_password;
	}

	/**
	 * Register post meta fields for the popup CPT.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		register_post_meta(
			self::POST_TYPE,
			'_pwmisc_popup_anchor',
			array(
				'show_in_rest'      => true,
				'single'            => true,
				'type'              => 'string',
				'default'           => '',
				'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				'sanitize_callback' => static fn( mixed $value ): string => is_scalar( $value )
					? ltrim( trim( sanitize_text_field( (string) $value ) ), '#' )
					: '',
			)
		);
		register_post_meta(
			self::POST_TYPE,
			'_pwmisc_popup_style_overrides',
			array(
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'string',
							'enum' => self::STYLE_OVERRIDES,
						),
					),
				),
				'single'            => true,
				'type'              => 'array',
				'default'           => array(),
				'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
				'sanitize_callback' => static fn( mixed $value ): array => is_array( $value )
					? array_values( array_intersect( self::STYLE_OVERRIDES, array_filter( $value, 'is_string' ) ) )
					: array(),
			)
		);
		$string_fields = array(
			'_pwmisc_popup_position_desktop',
			'_pwmisc_popup_position_mobile',
			'_pwmisc_popup_overlay_color',
			'_pwmisc_popup_close_button_color',
			'_pwmisc_popup_url_param_name',
			'_pwmisc_popup_url_param_value',
			'_pwmisc_popup_show_on',
			'_pwmisc_popup_frequency',
			'_pwmisc_popup_require_close_reopen_mode',
		);

		foreach ( $string_fields as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'show_in_rest'  => true,
					'single'        => true,
					'type'          => 'string',
					'default'       => self::DEFAULTS[ $key ],
					'auth_callback' => fn() => current_user_can( 'edit_posts' ),
				)
			);
		}

		$integer_fields = array(
			'_pwmisc_popup_width_desktop',
			'_pwmisc_popup_time_delay',
			'_pwmisc_popup_activity_delay',
			'_pwmisc_popup_scroll_percent',
			'_pwmisc_popup_priority',
		);

		foreach ( $integer_fields as $key ) {
			$default = self::DEFAULTS[ $key ];
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'integer',
					'default'           => $default,
					'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
					'sanitize_callback' => function ( $value ) use ( $default ) {
						return is_numeric( $value ) ? (int) $value : $default;
					},
				)
			);
		}

		$boolean_fields = array(
			'_pwmisc_popup_show_overlay',
			'_pwmisc_popup_close_on_outside',
			'_pwmisc_popup_show_close_button',
			'_pwmisc_popup_rounded_corners',
			'_pwmisc_popup_require_close',
		);

		foreach ( $boolean_fields as $key ) {
			$default = self::DEFAULTS[ $key ];
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'boolean',
					'default'           => $default,
					'auth_callback'     => fn() => current_user_can( 'edit_posts' ),
					'sanitize_callback' => function ( $value ) use ( $default ) {
						if ( is_string( $value ) && ! is_numeric( $value ) && '' !== $value ) {
							return $default;
						}
						return (bool) $value;
					},
				)
			);
		}

		// Array fields (triggers, specific pages, specific post types).
		$array_fields = array(
			'_pwmisc_popup_triggers'            => 'string',
			'_pwmisc_popup_specific_pages'      => 'integer',
			'_pwmisc_popup_specific_post_types' => 'string',
		);

		foreach ( $array_fields as $key => $item_type ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'show_in_rest'  => array(
						'schema' => array(
							'type'  => 'array',
							'items' => array( 'type' => $item_type ),
						),
					),
					'single'        => true,
					'type'          => 'array',
					'default'       => self::DEFAULTS[ $key ],
					'auth_callback' => fn() => current_user_can( 'edit_posts' ),
				)
			);
		}
	}

	/**
	 * Enqueue Gutenberg editor sidebar script.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$screen = get_current_screen();
		if ( null === $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$asset_path = PWMISC_PATH . 'features/popup/build/editor/index.asset.php';
		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset = require $asset_path;

		wp_enqueue_script(
			'pwmisc-popup-editor',
			PWMISC_URL . 'features/popup/build/editor/index.js',
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_set_script_translations(
			'pwmisc-popup-editor',
			'presswow-miscellaneous',
			PWMISC_PATH . 'languages'
		);
	}

	/**
	 * Enqueue frontend CSS if there are matching popups.
	 *
	 * @return void
	 */
	public function maybe_enqueue_frontend(): void {
		$popups = $this->get_matching_popups();

		if ( empty( $popups ) ) {
			return;
		}

		wp_enqueue_style(
			'pwmisc-popup',
			PWMISC_URL . 'features/popup/assets/css/popup-frontend.css',
			array(),
			PWMISC_VERSION
		);
	}

	/**
	 * Render popup HTML containers and inline script in the footer.
	 *
	 * @return void
	 */
	public function render_popup_containers(): void {
		$popups = $this->get_matching_popups();

		if ( empty( $popups ) ) {
			return;
		}

		foreach ( $popups as $popup ) {
			$post_id    = $popup->ID;
			$content    = $this->render_popup_content( $popup );
			$content    = preg_replace( '/\s*<p[^>]*>(\s|&nbsp;|&#160;|\xC2\xA0|<br\s*\/?>)*<\/p>(\s*<\/div>)*\s*$/', '$2', $content );
			$show_close = (bool) $this->get_meta( '_pwmisc_popup_show_close_button', $post_id );

			printf(
				'<template id="pwmisc-popup-tpl-%d" data-popup-id="%d">',
				absint( $post_id ),
				absint( $post_id )
			);

			echo '<div class="pwmisc-popup__inner">';

			if ( $show_close ) {
				$close_button_color = (string) $this->get_meta( '_pwmisc_popup_close_button_color', $post_id );
				$style_overrides    = $this->get_meta( '_pwmisc_popup_style_overrides', $post_id );
				$close_button_style = is_array( $style_overrides ) && in_array( 'close_button_color', $style_overrides, true ) && '' !== $close_button_color
				? ' style="' . esc_attr( safecss_filter_attr( 'color:' . $close_button_color . ';' ) ) . '"'
				: '';

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Optional style attribute is built from esc_attr() above.
				echo '<button class="pwmisc-popup__close" type="button"' . $close_button_style . ' aria-label="' . esc_attr__( 'Close popup', 'presswow-miscellaneous' ) . '">';
				echo '<svg aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M15 5L5 15M5 5l10 10" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
				echo '</button>';
			}

			echo '<div class="pwmisc-popup__content">';
			echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block editor content, already filtered.
			echo '</div>';
			echo '</div>';
			echo '</template>';
		}

		$this->render_inline_script( $popups );
	}

	/**
	 * Render blocks and shortcodes in their source document's post context.
	 *
	 * @param \WP_Post $popup Popup source document.
	 * @return string
	 */
	private function render_popup_content( \WP_Post $popup ): string {
		$global_names = array( 'post', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );
		$saved        = array_intersect_key( $GLOBALS, array_flip( $global_names ) );

		try {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Scope template tags and block context to their source; restore in finally.
			$GLOBALS['post'] = $popup;
			setup_postdata( $popup );

			return (string) apply_filters( 'the_content', $popup->post_content );
		} finally {
			// Restore the exact caller context, which may differ from the main query.
			foreach ( $global_names as $name ) {
				if ( array_key_exists( $name, $saved ) ) {
					$GLOBALS[ $name ] = $saved[ $name ];
				} else {
					unset( $GLOBALS[ $name ] );
				}
			}
		}
	}

	/**
	 * Render the inline popup script with popup data embedded.
	 *
	 * @param array<\WP_Post> $popups Matching popup posts.
	 * @return void
	 */
	private function render_inline_script( array $popups ): void {
		$encoded_data = wp_json_encode( $this->prepare_popup_data( $popups ), JSON_HEX_TAG );
		$popup_data   = false !== $encoded_data ? $encoded_data : '[]';
		$js_path      = PWMISC_PATH . 'features/popup/assets/js/popup-frontend.js';

		if ( ! file_exists( $js_path ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file read.
		$js = file_get_contents( $js_path );
		if ( false === $js ) {
			return;
		}

		echo '<script id="pwmisc-popup-inline">';
		echo 'window.pwmiscPopupData={popups:' . $popup_data . '};'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded data with JSON_HEX_TAG.
		echo $js; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plugin's own JS file.
		echo '</script>';
	}

	/**
	 * Get popups matching the current page context.
	 *
	 * Return anchor candidates and the highest-priority automatic candidate.
	 *
	 * @return array<\WP_Post>
	 */
	private function get_matching_popups(): array {
		if ( null !== $this->matching_popups ) {
			return $this->matching_popups;
		}

		$all_popups = $this->get_all_published_popups();

		if ( empty( $all_popups ) ) {
			$this->matching_popups = array();
			return $this->matching_popups;
		}

		usort(
			$all_popups,
			function ( \WP_Post $first, \WP_Post $second ): int {
				$priority = (int) $this->get_meta( '_pwmisc_popup_priority', $first->ID )
					<=> (int) $this->get_meta( '_pwmisc_popup_priority', $second->ID );
				return 0 !== $priority ? $priority : $first->ID <=> $second->ID;
			}
		);

		$this->matching_popups = array();
		$automatic_selected    = false;
		foreach ( $all_popups as $popup ) {
			if ( ! $this->popup_matches_page( $popup->ID ) ) {
				continue;
			}
			$triggers  = $this->get_triggers( $popup->ID );
			$automatic = ! $automatic_selected && $this->has_automatic_trigger( $triggers );
			if ( $automatic || in_array( 'anchor', $triggers, true ) ) {
				$this->matching_popups[] = $popup;
				$automatic_selected      = $automatic_selected || $automatic;
			}
		}

		return $this->matching_popups;
	}

	/**
	 * Read triggers using the existing empty-value fallback.
	 *
	 * @param int $post_id Popup post ID.
	 * @return array<string>
	 */
	private function get_triggers( int $post_id ): array {
		$triggers = $this->get_meta( '_pwmisc_popup_triggers', $post_id );
		return is_array( $triggers ) && ! empty( $triggers ) ? $triggers : array( 'time_delay' );
	}

	/**
	 * Determine whether a popup participates in automatic priority selection.
	 *
	 * @param array<string> $triggers Popup triggers.
	 * @return bool
	 */
	private function has_automatic_trigger( array $triggers ): bool {
		return (bool) array_intersect( $triggers, array( 'time_delay', 'user_activity', 'exit_intent', 'scroll_percent' ) );
	}

	/**
	 * Fetch all published popups in bounded batches, backed by a versioned object cache.
	 *
	 * @param int $batch_size Maximum posts fetched per query batch.
	 * @return array<int, \WP_Post>
	 */
	private function get_all_published_popups( int $batch_size = self::QUERY_BATCH_SIZE ): array {
		$version    = $this->get_published_cache_version();
		$base_args  = $this->get_popup_query_args( 1, $batch_size );
		$scope_key  = md5(
			(string) wp_json_encode(
				array(
					$base_args['language'] ?? '',
					$base_args['lang'] ?? '',
					$batch_size,
				)
			)
		);
		$cache_key  = 'published_ids_' . $version . '_' . $scope_key;
		$cached_ids = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( is_array( $cached_ids ) ) {
			return $this->hydrate_published_popups( $cached_ids );
		}

		$all_popups = array();
		$popup_ids  = array();
		$paged      = 1;

		do {
			$batch       = get_posts( $this->get_popup_query_args( $paged, $batch_size ) );
			$batch_count = count( $batch );
			if ( 0 === $batch_count ) {
				break;
			}

			foreach ( $batch as $popup ) {
				if ( ! $popup instanceof \WP_Post ) {
					continue;
				}
				$all_popups[] = $popup;
				$popup_ids[]  = $popup->ID;
			}

			++$paged;
		} while ( $batch_count === $batch_size );

		wp_cache_set( $cache_key, $popup_ids, self::CACHE_GROUP );

		return $all_popups;
	}

	/**
	 * Read the current published popup cache version.
	 *
	 * @return int
	 */
	private function get_published_cache_version(): int {
		$version = wp_cache_get( self::CACHE_VERSION_KEY, self::CACHE_GROUP );

		return is_numeric( $version ) ? (int) $version : 1;
	}

	/**
	 * Hydrate cached popup IDs into verified published popup post objects.
	 *
	 * @param array<int, mixed> $popup_ids Cached popup post IDs.
	 * @return array<int, \WP_Post>
	 */
	private function hydrate_published_popups( array $popup_ids ): array {
		$normalized_ids = array_values(
			array_filter(
				array_map(
					static fn( mixed $id ): int => is_scalar( $id ) ? absint( $id ) : 0,
					$popup_ids
				),
				static fn( int $id ): bool => $id > 0
			)
		);

		if ( array() !== $normalized_ids ) {
			_prime_post_caches( $normalized_ids, false, true );
		}

		$popups = array();
		foreach ( $normalized_ids as $popup_id ) {
			$popup = get_post( $popup_id );
			if ( ! $popup instanceof \WP_Post || self::POST_TYPE !== $popup->post_type || 'publish' !== $popup->post_status ) {
				continue;
			}

			$popups[] = $popup;
		}

		return $popups;
	}

	/**
	 * Build the provider-aware popup query.
	 *
	 * @param int $paged      Page offset for bounded pagination.
	 * @param int $batch_size Maximum posts per query batch.
	 * @return array<string, mixed>
	 */
	private function get_popup_query_args( int $paged = 1, int $batch_size = self::QUERY_BATCH_SIZE ): array {
		$args = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => 'publish',
			'posts_per_page'   => $batch_size,
			'paged'            => $paged,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'no_found_rows'    => true,
			'suppress_filters' => false,
		);

		if ( function_exists( 'pwmlang_get_current_language' ) ) {
			$args['lang'] = '';
			$language     = pwmlang_get_current_language();
			if ( '' !== $language ) {
				$args['language'] = $language;
			}

			return $args;
		}

		if ( function_exists( 'pll_current_language' ) ) {
			$language = pll_current_language( 'slug' );
			if ( is_string( $language ) && '' !== $language ) {
				$args['lang'] = $language;
			}
		}

		return $args;
	}

	/**
	 * Check if a popup matches the current page targeting rules.
	 *
	 * @param int $post_id Popup post ID.
	 * @return bool
	 */
	private function popup_matches_page( int $post_id ): bool {
		$show_on = (string) $this->get_meta( '_pwmisc_popup_show_on', $post_id );

		if ( '' === $show_on ) {
			$show_on = 'all_pages';
		}

		return match ( $show_on ) {
			'all_pages'            => true,
			'homepage_only'        => is_front_page() || is_home(),
			'specific_pages'       => $this->matches_specific_pages( $post_id ),
			'specific_post_types'  => $this->matches_specific_post_types( $post_id ),
			'url_parameter'        => $this->matches_url_parameter( $post_id ),
			default                => true,
		};
	}

	/**
	 * Check if current page is in the specific pages list.
	 *
	 * @param int $post_id Popup post ID.
	 * @return bool
	 */
	private function matches_specific_pages( int $post_id ): bool {
		$pages = $this->get_meta( '_pwmisc_popup_specific_pages', $post_id );

		if ( empty( $pages ) || ! is_array( $pages ) ) {
			return false;
		}

		$current_id = get_queried_object_id();
		if ( 0 === $current_id ) {
			return false;
		}

		$page_ids = array_map(
			fn( mixed $page_id ): int => $this->resolve_current_language_post_id( (int) $page_id ),
			$pages
		);

		return in_array( $current_id, $page_ids, true );
	}

	/**
	 * Resolve a linked target page for the current language.
	 *
	 * @param int $post_id Stored target post ID.
	 * @return int Current-language post ID, or the stored ID as fallback.
	 */
	private function resolve_current_language_post_id( int $post_id ): int {
		if ( function_exists( 'pwmlang_get_current_language' ) && function_exists( 'pwmlang_get_post_translation' ) ) {
			$language = pwmlang_get_current_language();
			if ( '' === $language ) {
				return $post_id;
			}

			$translated_id = pwmlang_get_post_translation( $post_id, $language );

			return 0 < $translated_id ? $translated_id : $post_id;
		}

		if ( ! function_exists( 'pll_current_language' ) || ! function_exists( 'pll_get_post' ) ) {
			return $post_id;
		}

		$language = pll_current_language( 'slug' );
		if ( ! is_string( $language ) || '' === $language ) {
			return $post_id;
		}

		$translated_id = pll_get_post( $post_id, $language );

		return is_int( $translated_id ) && 0 < $translated_id ? $translated_id : $post_id;
	}

	/**
	 * Check if current page belongs to one of the specified post types.
	 *
	 * @param int $post_id Popup post ID.
	 * @return bool
	 */
	private function matches_specific_post_types( int $post_id ): bool {
		$post_types = $this->get_meta( '_pwmisc_popup_specific_post_types', $post_id );

		if ( empty( $post_types ) || ! is_array( $post_types ) ) {
			return false;
		}

		return is_singular( $post_types );
	}

	/**
	 * Check if the current request has the required URL parameter.
	 *
	 * @param int $post_id Popup post ID.
	 * @return bool
	 */
	private function matches_url_parameter( int $post_id ): bool {
		$param_name = (string) $this->get_meta( '_pwmisc_popup_url_param_name', $post_id );

		if ( '' === $param_name ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_param = $_GET[ $param_name ] ?? null;
		if ( ! is_scalar( $raw_param ) ) {
			return false;
		}

		$param_value = (string) $this->get_meta( '_pwmisc_popup_url_param_value', $post_id );

		if ( '' === $param_value ) {
			return true;
		}

		return sanitize_text_field( wp_unslash( (string) $raw_param ) ) === $param_value;
	}

	/**
	 * Prepare popup data for the frontend script.
	 *
	 * @param array<\WP_Post> $popups Matching popup posts.
	 * @return array<int, array<string, mixed>>
	 */
	private function prepare_popup_data( array $popups ): array {
		$data               = array();
		$automatic_selected = false;

		foreach ( $popups as $popup ) {
			$pid = $popup->ID;

			$triggers           = $this->get_triggers( $pid );
			$automatic          = ! $automatic_selected && $this->has_automatic_trigger( $triggers );
			$automatic_selected = $automatic_selected || $automatic;

			$position_desktop = (string) $this->get_meta( '_pwmisc_popup_position_desktop', $pid );
			$position_mobile  = (string) $this->get_meta( '_pwmisc_popup_position_mobile', $pid );
			$width_desktop    = (int) $this->get_meta( '_pwmisc_popup_width_desktop', $pid );
			$overlay_color    = (string) $this->get_meta( '_pwmisc_popup_overlay_color', $pid );
			$time_delay       = (int) $this->get_meta( '_pwmisc_popup_time_delay', $pid );
			$frequency        = (string) $this->get_meta( '_pwmisc_popup_frequency', $pid );
			$title            = trim( wp_strip_all_tags( get_the_title( $popup ) ) );

			$data[] = array(
				'id'                     => $pid,
				'title'                  => '' !== $title ? $title : __( 'Popup', 'presswow-miscellaneous' ),
				'anchor'                 => (string) $this->get_meta( '_pwmisc_popup_anchor', $pid ),
				'automaticEligible'      => $automatic,
				'styleOverrides'         => $this->get_meta( '_pwmisc_popup_style_overrides', $pid ),
				'positionDesktop'        => '' !== $position_desktop ? $position_desktop : 'center',
				'positionMobile'         => '' !== $position_mobile ? $position_mobile : 'bottom',
				'widthDesktop'           => 0 !== $width_desktop ? $width_desktop : 600,
				'showOverlay'            => (bool) $this->get_meta( '_pwmisc_popup_show_overlay', $pid ),
				'overlayColor'           => '' !== $overlay_color ? $overlay_color : 'rgba(0,0,0,0.5)',
				'closeOnOutsideClick'    => (bool) $this->get_meta( '_pwmisc_popup_close_on_outside', $pid ),
				'showCloseButton'        => (bool) $this->get_meta( '_pwmisc_popup_show_close_button', $pid ),
				'closeButtonColor'       => (string) $this->get_meta( '_pwmisc_popup_close_button_color', $pid ),
				'roundedCorners'         => (bool) $this->get_meta( '_pwmisc_popup_rounded_corners', $pid ),
				'triggers'               => $triggers,
				'timeDelay'              => $time_delay,
				'activityDelay'          => (int) $this->get_meta( '_pwmisc_popup_activity_delay', $pid ),
				'scrollPercent'          => (int) ( $this->get_meta( '_pwmisc_popup_scroll_percent', $pid ) ?? 50 ),
				'frequency'              => '' !== $frequency ? $frequency : 'once_per_session',
				'requireClose'           => (bool) $this->get_meta( '_pwmisc_popup_require_close', $pid ),
				'requireCloseReopenMode' => (string) $this->get_meta( '_pwmisc_popup_require_close_reopen_mode', $pid ),
			);
		}

		return $data;
	}

	/**
	 * Get a post meta value with default fallback.
	 *
	 * @param string $key     Meta key.
	 * @param int    $post_id Post ID.
	 * @return mixed
	 */
	private function get_meta( string $key, int $post_id ): mixed {
		if ( ! metadata_exists( 'post', $post_id, $key ) ) {
			return self::DEFAULTS[ $key ] ?? '';
		}

		$value = get_post_meta( $post_id, $key, true );

		// Boolean false is stored as '' — return actual false.
		if ( '' === $value && isset( self::DEFAULTS[ $key ] ) && is_bool( self::DEFAULTS[ $key ] ) ) {
			return false;
		}

		return $value;
	}
}
