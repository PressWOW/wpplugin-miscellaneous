<?php
/**
 * Tab Away Message feature.
 *
 * Changes the browser tab title after a configurable delay when the user leaves the tab.
 *
 * @package PressWOW\Miscellaneous\Features\TabAwayMessage
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\TabAwayMessage;

use PressWOW\Miscellaneous\Admin\Feature_Settings;
use PressWOW\Miscellaneous\Contracts\Feature_Interface;

/**
 * Tab Away Message feature implementation.
 */
class Feature implements Feature_Interface {

	/**
	 * Feature settings option name.
	 */
	private const OPTION_NAME = 'pwmisc_feature_tab_away_message_settings';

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
	 * Register Tab Away Message option paths with PressWOW Multi-Language.
	 *
	 * @param array<int, mixed> $registrations Existing option-path registrations.
	 * @return array<int, mixed>
	 */
	public static function register_multilanguage_option_paths( array $registrations ): array {
		$registrations[] = array(
			'option'    => self::OPTION_NAME,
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
	}

	/**
	 * Enqueue frontend script with settings.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		wp_enqueue_script(
			'pwmisc-tab-away',
			PWMISC_URL . 'features/tab-away-message/assets/js/tab-away.js',
			array(),
			PWMISC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$text = (string) Feature_Settings::get_value( self::OPTION_NAME, 'pwmisc_tab_away_text', self::DEFAULTS['pwmisc_tab_away_text'] );

		wp_localize_script(
			'pwmisc-tab-away',
			'pwmiscTabAway',
			array(
				'text'  => str_replace( '{{site_title}}', get_bloginfo( 'name' ), $text ),
				'timer' => (int) Feature_Settings::get_value( self::OPTION_NAME, 'pwmisc_tab_away_timer', self::DEFAULTS['pwmisc_tab_away_timer'] ),
			)
		);
	}
}
