<?php
/**
 * Tab Away Message feature.
 *
 * Changes the browser tab title after a configurable delay
 * when the user navigates away from the tab.
 *
 * @package PressWOW\Miscellaneous\Features\TabAwayMessage
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\TabAwayMessage;

use PressWOW\Miscellaneous\Contracts\Feature_Interface;
use PressWOW\Miscellaneous\Admin\Feature_Settings;

/**
 * Tab Away Message feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Setting defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = array(
		'pwmisc_tab_away_text'  => 'We miss you 😢 {{site_title}}',
		'pwmisc_tab_away_timer' => 240,
	);

	/**
	 * Polylang string group name.
	 */
	private const PLL_GROUP = 'PressWOW Miscellaneous';

	/**
	 * Register Tab Away Message option paths with PressWOW Multi-Language.
	 *
	 * @param array<int, mixed> $registrations Existing option-path registrations.
	 * @return array<int, mixed>
	 */
	public static function register_multilanguage_option_paths( array $registrations ): array {
		$registrations[] = array(
			'option'    => 'pwmisc_feature_tab_away_message_settings',
			'path'      => 'pwmisc_tab_away_text',
			'type'      => 'string',
			'validator' => static fn( mixed $value ): bool => is_string( $value ),
		);

		return $registrations;
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'init', array( $this, 'register_polylang_strings' ) );
	}

	/**
	 * Register translatable strings with Polylang.
	 *
	 * @return void
	 */
	public function register_polylang_strings(): void {
		if ( function_exists( 'pwmlang_get_current_language' ) ) {
			return;
		}

		if ( ! function_exists( 'pll_register_string' ) ) {
			return;
		}

		pll_register_string(
			'pwmisc_tab_away_text',
			$this->get_setting( 'pwmisc_tab_away_text' ),
			self::PLL_GROUP
		);
	}

	/**
	 * Enqueue frontend script with settings.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$feature_url = PWMISC_URL . 'features/tab-away-message/';

		wp_enqueue_script(
			'pwmisc-tab-away',
			$feature_url . 'assets/js/tab-away.js',
			array(),
			PWMISC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$text = (string) $this->get_setting( 'pwmisc_tab_away_text' );
		$text = ! function_exists( 'pwmlang_get_current_language' ) && function_exists( 'pll__' ) ? pll__( $text ) : $text;
		$text = $this->resolve_placeholders( $text );

		wp_localize_script(
			'pwmisc-tab-away',
			'pwmiscTabAway',
			array(
				'text'  => $text,
				'timer' => (int) $this->get_setting( 'pwmisc_tab_away_timer' ),
			)
		);
	}

	/**
	 * Replace placeholders in text with dynamic values.
	 *
	 * Supported: {{site_title}}
	 *
	 * @param string $text Text with placeholders.
	 * @return string
	 */
	private function resolve_placeholders( string $text ): string {
		return str_replace( '{{site_title}}', get_bloginfo( 'name' ), $text );
	}

	/**
	 * Get a setting value with fallback to defaults.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	private function get_setting( string $key ): mixed {
		$default = self::DEFAULTS[ $key ] ?? null;

		return Feature_Settings::get_value( 'pwmisc_feature_tab_away_message_settings', $key, $default );
	}
}
