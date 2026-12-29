<?php
/**
 * Popup feature.
 *
 * Registers the pwmisc_popup custom post type and renders matching popups
 * on the frontend with configurable triggers, positioning, overlay, and frequency control.
 *
 * @package PressWOW\Miscellaneous\Features\Popup
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Popup;

use PressWOW\Miscellaneous\Contracts\Admin_Feature_Interface;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Features\Popup\PostTypes\Popup_Post_Type;
use PressWOW\Miscellaneous\Services\Assets;
use PressWOW\Miscellaneous\Services\Multilingual;

/**
 * Popup feature implementation.
 */
class Feature implements Feature_Interface, Admin_Feature_Interface {

	public const POST_TYPE = 'pwmisc_popup';

	public const CACHE_GROUP = 'pwmisc_popup';

	private const CACHE_VERSION_KEY = 'published_version';

	private const QUERY_BATCH_SIZE = 100;

	/**
	 * Allowed editor presentation overrides.
	 *
	 * @var array<int, string>
	 */
	private const STYLE_OVERRIDES = array(
		'position_desktop',
		'position_mobile',
		'width_desktop',
		'rounded_corners',
		'overlay_color',
		'close_button_color',
	);

	/**
	 * Automatic trigger types participating in priority selection.
	 *
	 * @var array<int, string>
	 */
	private const AUTOMATIC_TRIGGERS = array( 'time_delay', 'user_activity', 'exit_intent', 'scroll_percent' );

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
	 * Array meta item schemas.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const ARRAY_META_ITEMS = array(
		'_pwmisc_popup_triggers'            => array( 'type' => 'string' ),
		'_pwmisc_popup_specific_pages'      => array( 'type' => 'integer' ),
		'_pwmisc_popup_specific_post_types' => array( 'type' => 'string' ),
		'_pwmisc_popup_style_overrides'     => array(
			'type' => 'string',
			'enum' => self::STYLE_OVERRIDES,
		),
	);

	/**
	 * Page-eligible candidates cached for this feature instance.
	 *
	 * @var array<\WP_Post>|null
	 */
	private ?array $matching_popups = null;

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		( new Popup_Post_Type() )->register_hooks();
		add_action( 'init', array( $this, 'register_meta' ) );
		add_filter( 'pwforms_embed_source_is_public', array( $this, 'is_public_form_source' ), 10, 2 );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'invalidate_published_popups_cache' ) );
		add_action( 'deleted_post', array( $this, 'maybe_invalidate_cache_for_post' ), 10, 2 );
		add_action( 'transition_post_status', array( $this, 'maybe_invalidate_cache_on_status_transition' ), 10, 3 );

		if ( ! is_admin() ) {
			add_action( 'wp', array( $this, 'reset_matching_popups' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_frontend' ) );
			add_action( 'wp_footer', array( $this, 'render_popup_containers' ) );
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

		wp_cache_set( self::CACHE_VERSION_KEY, is_numeric( $current ) ? (int) $current + 1 : 1, self::CACHE_GROUP );
	}

	/**
	 * Invalidate the popup cache when a popup post is deleted.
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
	 * Invalidate the popup cache when a popup changes status (including trash/untrash).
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
	 * Remove the classic "Custom Fields" meta box - all settings live in the Gutenberg sidebar.
	 *
	 * @return void
	 */
	public function remove_custom_fields_metabox(): void {
		remove_meta_box( 'postcustom', self::POST_TYPE, 'normal' );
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
		$auth = static fn(): bool => current_user_can( 'edit_posts' );

		foreach ( self::DEFAULTS as $key => $default ) {
			$args = array(
				'show_in_rest'  => true,
				'single'        => true,
				'default'       => $default,
				'auth_callback' => $auth,
			);

			if ( is_int( $default ) ) {
				$args['type']              = 'integer';
				$args['sanitize_callback'] = static fn( mixed $v ): int => is_numeric( $v ) ? (int) $v : $default;
			} elseif ( is_bool( $default ) ) {
				$args['type']              = 'boolean';
				$args['sanitize_callback'] = static fn( mixed $v ): bool => is_string( $v ) && ! is_numeric( $v ) && '' !== $v ? $default : (bool) $v;
			} elseif ( is_array( $default ) ) {
				$args['type']         = 'array';
				$args['show_in_rest'] = array(
					'schema' => array(
						'type'  => 'array',
						'items' => self::ARRAY_META_ITEMS[ $key ] ?? array( 'type' => 'string' ),
					),
				);
				if ( '_pwmisc_popup_style_overrides' === $key ) {
					$args['sanitize_callback'] = static fn( mixed $v ): array => is_array( $v )
						? array_values( array_intersect( self::STYLE_OVERRIDES, array_filter( $v, 'is_string' ) ) )
						: array();
				}
			} else {
				$args['type'] = 'string';
				if ( '_pwmisc_popup_anchor' === $key ) {
					$args['sanitize_callback'] = static fn( mixed $v ): string => is_scalar( $v )
						? ltrim( trim( sanitize_text_field( (string) $v ) ), '#' )
						: '';
				}
			}

			register_post_meta( self::POST_TYPE, $key, $args );
		}
	}

	/**
	 * Enqueue Gutenberg editor sidebar script.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$screen = get_current_screen();
		if ( null !== $screen && self::POST_TYPE === $screen->post_type ) {
			Assets::enqueue_editor_script( 'pwmisc-popup-editor', 'popup', null, true );
		}
	}

	/**
	 * Enqueue frontend CSS and deferred JS with popup data if there are matching popups.
	 *
	 * @return void
	 */
	public function maybe_enqueue_frontend(): void {
		$popups = $this->get_matching_popups();
		if ( array() === $popups ) {
			return;
		}

		$base_url = PWMISC_URL . 'features/popup/assets/';
		wp_enqueue_style( 'pwmisc-popup', $base_url . 'css/popup-frontend.css', array(), PWMISC_VERSION );
		wp_enqueue_script(
			'pwmisc-popup',
			$base_url . 'js/popup-frontend.js',
			array(),
			PWMISC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$encoded = wp_json_encode( array( 'popups' => $this->prepare_popup_data( $popups ) ), JSON_HEX_TAG );
		wp_add_inline_script(
			'pwmisc-popup',
			'window.pwmiscPopupData = ' . ( false !== $encoded ? $encoded : '{"popups":[]}' ) . ';',
			'before'
		);
	}

	/**
	 * Render popup HTML templates in the footer.
	 *
	 * @return void
	 */
	public function render_popup_containers(): void {
		$popups = $this->get_matching_popups();
		if ( array() === $popups ) {
			return;
		}

		foreach ( $popups as $popup ) {
			$meta    = $this->read_popup_meta( $popup->ID );
			$content = preg_replace(
				'/\s*<p[^>]*>(\s|&nbsp;|&#160;|\xC2\xA0|<br\s*\/?>)*<\/p>(\s*<\/div>)*\s*$/',
				'$2',
				$this->render_popup_content( $popup )
			);

			printf( '<template id="pwmisc-popup-tpl-%d" data-popup-id="%d"><div class="pwmisc-popup__inner">', absint( $popup->ID ), absint( $popup->ID ) );

			if ( (bool) $meta['_pwmisc_popup_show_close_button'] ) {
				$close_color = (string) $meta['_pwmisc_popup_close_button_color'];
				$overrides   = $meta['_pwmisc_popup_style_overrides'];
				$close_style = is_array( $overrides ) && in_array( 'close_button_color', $overrides, true ) && '' !== $close_color
				? ' style="' . esc_attr( safecss_filter_attr( 'color:' . $close_color . ';' ) ) . '"'
				: '';

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Optional style attribute is built from esc_attr() above.
				echo '<button class="pwmisc-popup__close" type="button"' . $close_style . ' aria-label="' . esc_attr__( 'Close popup', 'presswow-miscellaneous' ) . '">';
				echo '<svg aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M15 5L5 15M5 5l10 10" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
				echo '</button>';
			}

			echo '<div class="pwmisc-popup__content">';
			echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block editor content, already filtered.
			echo '</div></div></template>';
		}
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
	 * Get popups matching the current page context (anchor candidates + highest-priority automatic).
	 *
	 * @return array<\WP_Post>
	 */
	private function get_matching_popups(): array {
		if ( null !== $this->matching_popups ) {
			return $this->matching_popups;
		}

		$all_popups = $this->get_all_published_popups();
		if ( array() === $all_popups ) {
			$this->matching_popups = array();
			return $this->matching_popups;
		}

		$meta_by_id = array();
		foreach ( $all_popups as $popup ) {
			$meta_by_id[ $popup->ID ] = $this->read_popup_meta( $popup->ID );
		}

		usort(
			$all_popups,
			static function ( \WP_Post $a, \WP_Post $b ) use ( $meta_by_id ): int {
				$priority = (int) $meta_by_id[ $a->ID ]['_pwmisc_popup_priority'] <=> (int) $meta_by_id[ $b->ID ]['_pwmisc_popup_priority'];
				return 0 !== $priority ? $priority : $a->ID <=> $b->ID;
			}
		);

		$this->matching_popups = array();
		$automatic_selected    = false;
		foreach ( $all_popups as $popup ) {
			$meta = $meta_by_id[ $popup->ID ];
			if ( ! $this->popup_matches_page( $meta ) ) {
				continue;
			}
			$triggers  = $this->normalize_triggers( $meta['_pwmisc_popup_triggers'] );
			$automatic = ! $automatic_selected && (bool) array_intersect( $triggers, self::AUTOMATIC_TRIGGERS );
			if ( $automatic || in_array( 'anchor', $triggers, true ) ) {
				$this->matching_popups[] = $popup;
				$automatic_selected      = $automatic_selected || $automatic;
			}
		}

		return $this->matching_popups;
	}

	/**
	 * Fetch all published popups in bounded batches, backed by a versioned object cache.
	 *
	 * @param int $batch_size Maximum posts fetched per query batch.
	 * @return array<int, \WP_Post>
	 */
	private function get_all_published_popups( int $batch_size = self::QUERY_BATCH_SIZE ): array {
		$version_raw = wp_cache_get( self::CACHE_VERSION_KEY, self::CACHE_GROUP );
		$version     = is_numeric( $version_raw ) ? (int) $version_raw : 1;
		$language    = Multilingual::current_language();
		$cache_key   = 'published_ids_' . $version . '_' . md5( $language . ':' . $batch_size );
		$cached_ids  = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( is_array( $cached_ids ) ) {
			$ids = array_values( array_filter( array_map( static fn( mixed $id ): int => is_scalar( $id ) ? absint( $id ) : 0, $cached_ids ) ) );
			if ( array() !== $ids ) {
				_prime_post_caches( $ids, false, true );
			}

			$popups = array();
			foreach ( $ids as $popup_id ) {
				$popup = get_post( $popup_id );
				if ( $popup instanceof \WP_Post && self::POST_TYPE === $popup->post_type && 'publish' === $popup->post_status ) {
					$popups[] = $popup;
				}
			}

			return $popups;
		}

		$all_popups = array();
		$popup_ids  = array();
		$paged      = 1;
		$base_args  = array_merge(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => $batch_size,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			),
			Multilingual::query_args( $language )
		);

		do {
			$batch       = get_posts( array_merge( $base_args, array( 'paged' => $paged ) ) );
			$batch_count = count( $batch );
			foreach ( $batch as $popup ) {
				if ( $popup instanceof \WP_Post ) {
					$all_popups[] = $popup;
					$popup_ids[]  = $popup->ID;
				}
			}
			++$paged;
		} while ( $batch_count === $batch_size );

		wp_cache_set( $cache_key, $popup_ids, self::CACHE_GROUP );

		return $all_popups;
	}

	/**
	 * Check if a popup matches the current page targeting rules.
	 *
	 * @param array<string, mixed> $meta Normalized popup meta map.
	 * @return bool
	 */
	private function popup_matches_page( array $meta ): bool {
		$show_on = (string) $meta['_pwmisc_popup_show_on'];

		return match ( '' !== $show_on ? $show_on : 'all_pages' ) {
			'homepage_only'       => is_front_page() || is_home(),
			'specific_pages'      => $this->matches_specific_pages( $meta['_pwmisc_popup_specific_pages'] ),
			'specific_post_types' => is_array( $meta['_pwmisc_popup_specific_post_types'] ) && array() !== $meta['_pwmisc_popup_specific_post_types'] && is_singular( $meta['_pwmisc_popup_specific_post_types'] ),
			'url_parameter'       => $this->matches_url_parameter( (string) $meta['_pwmisc_popup_url_param_name'], (string) $meta['_pwmisc_popup_url_param_value'] ),
			default               => true,
		};
	}

	/**
	 * Check if current page is in the specific pages list.
	 *
	 * @param mixed $pages Stored target page IDs.
	 * @return bool
	 */
	private function matches_specific_pages( mixed $pages ): bool {
		$current_id = get_queried_object_id();
		if ( ! is_array( $pages ) || array() === $pages || 0 === $current_id ) {
			return false;
		}

		return in_array(
			$current_id,
			array_map( static fn( mixed $page_id ): int => Multilingual::translate_post_id( (int) $page_id ), $pages ),
			true
		);
	}

	/**
	 * Check if the current request has the required URL parameter.
	 *
	 * @param string $param_name  Required query parameter name.
	 * @param string $param_value Optional required query parameter value.
	 * @return bool
	 */
	private function matches_url_parameter( string $param_name, string $param_value ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_param = '' !== $param_name ? ( $_GET[ $param_name ] ?? null ) : null;
		if ( ! is_scalar( $raw_param ) ) {
			return false;
		}

		return '' === $param_value || sanitize_text_field( wp_unslash( (string) $raw_param ) ) === $param_value;
	}

	/**
	 * Prepare popup data for the frontend script (single meta fetch per popup).
	 *
	 * @param array<\WP_Post> $popups Matching popup posts.
	 * @return array<int, array<string, mixed>>
	 */
	private function prepare_popup_data( array $popups ): array {
		$data               = array();
		$automatic_selected = false;

		foreach ( $popups as $popup ) {
			$meta               = $this->read_popup_meta( $popup->ID );
			$triggers           = $this->normalize_triggers( $meta['_pwmisc_popup_triggers'] );
			$automatic          = ! $automatic_selected && (bool) array_intersect( $triggers, self::AUTOMATIC_TRIGGERS );
			$automatic_selected = $automatic_selected || $automatic;
			$title              = trim( wp_strip_all_tags( get_the_title( $popup ) ) );

			$position_desktop = (string) $meta['_pwmisc_popup_position_desktop'];
			$position_mobile  = (string) $meta['_pwmisc_popup_position_mobile'];
			$width_desktop    = (int) $meta['_pwmisc_popup_width_desktop'];
			$overlay_color    = (string) $meta['_pwmisc_popup_overlay_color'];
			$frequency        = (string) $meta['_pwmisc_popup_frequency'];

			$data[] = array(
				'id'                     => $popup->ID,
				'title'                  => '' !== $title ? $title : __( 'Popup', 'presswow-miscellaneous' ),
				'anchor'                 => (string) $meta['_pwmisc_popup_anchor'],
				'automaticEligible'      => $automatic,
				'styleOverrides'         => $meta['_pwmisc_popup_style_overrides'],
				'positionDesktop'        => '' !== $position_desktop ? $position_desktop : 'center',
				'positionMobile'         => '' !== $position_mobile ? $position_mobile : 'bottom',
				'widthDesktop'           => 0 !== $width_desktop ? $width_desktop : 600,
				'showOverlay'            => (bool) $meta['_pwmisc_popup_show_overlay'],
				'overlayColor'           => '' !== $overlay_color ? $overlay_color : 'rgba(0,0,0,0.5)',
				'closeOnOutsideClick'    => (bool) $meta['_pwmisc_popup_close_on_outside'],
				'showCloseButton'        => (bool) $meta['_pwmisc_popup_show_close_button'],
				'closeButtonColor'       => (string) $meta['_pwmisc_popup_close_button_color'],
				'roundedCorners'         => (bool) $meta['_pwmisc_popup_rounded_corners'],
				'triggers'               => $triggers,
				'timeDelay'              => (int) $meta['_pwmisc_popup_time_delay'],
				'activityDelay'          => (int) $meta['_pwmisc_popup_activity_delay'],
				'scrollPercent'          => (int) ( $meta['_pwmisc_popup_scroll_percent'] ?? 50 ),
				'frequency'              => '' !== $frequency ? $frequency : 'once_per_session',
				'requireClose'           => (bool) $meta['_pwmisc_popup_require_close'],
				'requireCloseReopenMode' => (string) $meta['_pwmisc_popup_require_close_reopen_mode'],
			);
		}

		return $data;
	}

	/**
	 * Normalize popup triggers with the default fallback.
	 *
	 * @param mixed $triggers Stored trigger value.
	 * @return array<string>
	 */
	private function normalize_triggers( mixed $triggers ): array {
		return is_array( $triggers ) && array() !== $triggers ? $triggers : array( 'time_delay' );
	}

	/**
	 * Read all popup meta values in one call, applying defaults and boolean-empty normalization.
	 *
	 * @param int $post_id Popup post ID.
	 * @return array<string, mixed>
	 */
	private function read_popup_meta( int $post_id ): array {
		$raw    = get_post_meta( $post_id );
		$raw    = is_array( $raw ) ? $raw : array();
		$result = self::DEFAULTS;

		foreach ( self::DEFAULTS as $key => $default ) {
			if ( ! array_key_exists( $key, $raw ) || ! is_array( $raw[ $key ] ) || ! array_key_exists( 0, $raw[ $key ] ) ) {
				continue;
			}
			$value          = maybe_unserialize( $raw[ $key ][0] );
			$result[ $key ] = '' === $value && is_bool( $default ) ? false : $value;
		}

		return $result;
	}
}
