<?php
/**
 * Polylang Enhancements feature.
 *
 * Helpers for linking to the current page's translation in a chosen language.
 *
 * Authors write either the [translation-url XX] shortcode or the
 * //translation-url-XX token directly (the latter survives the Gutenberg link
 * field, where the shortcode's square brackets would be stripped). The
 * shortcode only emits the token; a single output-buffer pass then resolves
 * every token once the whole front-end page is built. Resolving at page level
 * keeps each token anchored to the main queried page, so secondary loops
 * (auto-loaded blocks from other posts) cannot resolve it against the wrong
 * post.
 *
 * @package PressWOW\Miscellaneous\Features\PolylangEnhancements
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\PolylangEnhancements;

use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Polylang Enhancements feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_shortcode( 'translation-url', array( $this, 'render_translation_url' ) );

		// The shortcode only emits a //translation-url-XX token; this buffer
		// resolves every token once the whole front-end page is built. Doing it
		// at page level (instead of on the_content) keeps each token anchored to
		// the main queried page, so secondary loops — auto-loaded blocks from
		// other posts — can never resolve a token against the wrong post.
		// Front end only: in wp-admin the literal token must survive so it stays
		// editable in the block editor's link field.
		if ( ! is_admin() ) {
			add_action( 'template_redirect', array( $this, 'start_token_buffer' ) );
		}
	}

	/**
	 * Render the [translation-url] shortcode.
	 *
	 * Emits the //translation-url-XX token rather than a resolved URL. The token
	 * is resolved later, against the finished page, by the output buffer (see
	 * replace_translation_url_tokens()). Both attribute forms are supported and
	 * behave identically:
	 *
	 *   [translation-url de]        -> //translation-url-de
	 *   [translation-url lang="de"] -> //translation-url-de
	 *
	 * The language slug is normalized with sanitize_key(); an empty slug yields
	 * an empty string.
	 *
	 * @param mixed $atts Shortcode attributes.
	 *                    WordPress passes an empty string when no
	 *                    attributes are present.
	 * @return string The //translation-url-XX token, or an empty string.
	 */
	public function render_translation_url( mixed $atts = array() ): string {
		$atts = is_array( $atts ) ? $atts : array();

		$lang = '';
		if ( isset( $atts['lang'] ) ) {
			$lang = (string) $atts['lang'];
		} elseif ( isset( $atts[0] ) ) {
			$lang = (string) $atts[0];
		}

		$lang = sanitize_key( $lang );

		return '' === $lang ? '' : '//translation-url-' . $lang;
	}

	/**
	 * Start buffering the front-end response so tokens resolve against the
	 * finished page.
	 *
	 * Skips responses where token replacement is meaningless or harmful (feeds,
	 * oEmbed, robots.txt, JSON), and only runs on the front end (registered
	 * behind ! is_admin()). The buffer is flushed at the end of the request,
	 * by which point the entire page — including the footer — has been built.
	 *
	 * @return void
	 */
	public function start_token_buffer(): void {
		if ( is_feed() || is_embed() || is_robots() ) {
			return;
		}

		if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
			return;
		}

		ob_start( array( $this, 'replace_translation_url_tokens' ) );
	}

	/**
	 * Replace every //translation-url-XX token in the finished HTML.
	 *
	 * Runs as the output-buffer callback over the complete page, so the current
	 * post context is the main query — not whatever post a secondary loop left
	 * in the global $post. XX is the target language slug. An optional http(s)
	 * scheme is tolerated in case the editor prepended one. Unknown or
	 * unresolvable tokens are left untouched so a typo stays visible instead of
	 * collapsing into a broken empty href.
	 *
	 * @param mixed $html The buffered page HTML.
	 * @return string HTML with resolvable tokens replaced by escaped URLs.
	 */
	public function replace_translation_url_tokens( mixed $html ): string {
		if ( ! is_string( $html ) ) {
			return '';
		}

		if ( false === stripos( $html, 'translation-url-' ) ) {
			return $html;
		}

		$post_id = $this->main_queried_post_id();

		return (string) preg_replace_callback(
			'#(?:https?:)?//translation-url-([a-z0-9_-]+)#i',
			function ( array $matches ) use ( $post_id ): string {
				$url = $this->resolve_translation_url( $matches[1], $post_id );

				return '' === $url ? $matches[0] : esc_url( $url );
			},
			$html
		);
	}

	/**
	 * The post the page is about: the main query's singular object.
	 *
	 * Read from the main query (is_singular() / get_queried_object_id()), never
	 * from the global $post, so a secondary loop that left another post in
	 * $post cannot redirect token resolution. Non-singular views (archives,
	 * search, home, 404) have no single post and return 0.
	 *
	 * @return int Main queried post ID, or 0 when there is none.
	 */
	private function main_queried_post_id(): int {
		return is_singular() ? (int) get_queried_object_id() : 0;
	}

	/**
	 * Resolve the target-language URL for a given post.
	 *
	 * Returns a raw (unescaped) URL; the caller escapes for its own context.
	 * An unknown or empty language yields an empty string; without Polylang the
	 * plain site home URL stands in for a language home; a publicly viewable
	 * translation of $post_id yields its permalink; otherwise the target
	 * language home is returned.
	 *
	 * @param string $lang    Requested language slug (not yet sanitized).
	 * @param int    $post_id Post to resolve the translation against (0 = none).
	 * @return string Raw URL, or an empty string when unresolvable.
	 */
	private function resolve_translation_url( string $lang, int $post_id ): string {
		$lang = sanitize_key( $lang );
		if ( '' === $lang ) {
			return '';
		}

		if ( function_exists( 'pwmlang_get_language' ) && function_exists( 'pwmlang_get_language_home_url' ) ) {
			$language = pwmlang_get_language( $lang );
			if ( ! is_array( $language ) || empty( $language['active'] ) ) {
				return '';
			}

			$translated_url = $this->get_presswow_translation_url( $post_id, $lang );
			if ( '' !== $translated_url ) {
				return $translated_url;
			}

			return pwmlang_get_language_home_url( $lang );
		}

		// Without a multilingual provider there is no language concept; fall
		// back to the plain site home URL as the closest language-home value.
		if ( ! function_exists( 'pll_home_url' ) || ! function_exists( 'pll_languages_list' ) ) {
			return home_url( '/' );
		}

		// Reject language codes that are not configured in Polylang so a
		// typo does not silently resolve to the default language home.
		$languages = pll_languages_list( array( 'fields' => 'slug' ) );
		if ( ! is_array( $languages ) || ! in_array( $lang, $languages, true ) ) {
			return '';
		}

		$translated_url = $this->get_translation_permalink( $post_id, $lang );
		if ( '' !== $translated_url ) {
			return $translated_url;
		}

		// No translation for this post: fall back to the language home.
		$home_url = pll_home_url( $lang );

		return is_string( $home_url ) ? $home_url : '';
	}

	/**
	 * Resolve an exact PressWOW Multi-Language translation URL.
	 *
	 * @param int    $post_id Source post ID.
	 * @param string $lang    Valid active language code.
	 * @return string Exact translation URL, or an empty string.
	 */
	private function get_presswow_translation_url( int $post_id, string $lang ): string {
		if (
			0 >= $post_id
			|| ! function_exists( 'pwmlang_get_post_translation' )
			|| ! function_exists( 'pwmlang_get_exact_post_url' )
		) {
			return '';
		}

		$translated_id = pwmlang_get_post_translation( $post_id, $lang );
		if ( 0 < $translated_id ) {
			if ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $translated_id ) ) {
				return '';
			}

			return pwmlang_get_exact_post_url( $translated_id );
		}

		if (
			! function_exists( 'pwmlang_get_post_type_mode' )
			|| ! function_exists( 'pwmlang_with_language' )
			|| 'integrated' !== pwmlang_get_post_type_mode( (string) get_post_type( $post_id ) )
			|| ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $post_id ) )
		) {
			return '';
		}

		$integrated_url = pwmlang_with_language(
			$lang,
			static fn(): string => pwmlang_get_exact_post_url( $post_id )
		);

		return is_string( $integrated_url ) ? $integrated_url : '';
	}

	/**
	 * Permalink of a post's translation, guarded for public visibility.
	 *
	 * Only a publicly viewable translation yields a usable link. A draft,
	 * pending, or scheduled translation has no pretty permalink:
	 * get_permalink() returns the plain "?page_id=N" form, and Polylang then
	 * prefixes that with the current request language instead of the target
	 * language (e.g. "/en/?page_id=16121" while viewing the English page).
	 * Such a translation is treated as unavailable so the caller falls back
	 * to the target language home.
	 *
	 * @param int    $post_id Source post ID.
	 * @param string $lang    Polylang language slug, already validated.
	 * @return string Permalink, or an empty string when unavailable.
	 */
	private function get_translation_permalink( int $post_id, string $lang ): string {
		if ( ! function_exists( 'pll_get_post' ) || 0 >= $post_id ) {
			return '';
		}

		$translated_id = pll_get_post( $post_id, $lang );
		if ( ! is_int( $translated_id ) || 0 >= $translated_id ) {
			return '';
		}

		// Reject translations that are not publicly viewable (draft, pending,
		// future, private). Their permalink is the plain "?page_id=N" form,
		// which Polylang resolves to the current language, not $lang.
		if ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $translated_id ) ) {
			return '';
		}

		$permalink = get_permalink( $translated_id );

		return is_string( $permalink ) ? $permalink : '';
	}
}
