<?php
/**
 * Main plugin orchestrator.
 *
 * @package PressWOW\Miscellaneous
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous;

use PressWOW\Miscellaneous\Admin\Feature_Manager;
use PressWOW\Miscellaneous\Abilities\Abilities_Registrar;
use PressWOW\Miscellaneous\Admin\Feature_List_Page;
use PressWOW\Miscellaneous\Features\Feature_Loader;
use PressWOW\Miscellaneous\Features\TabAwayMessage\Feature as Tab_Away_Feature;
use PressWOW\Miscellaneous\Blocks\Block_Registrar;

/**
 * Plugin singleton class.
 */
final class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Services container.
	 *
	 * @var array<string, object>
	 */
	private array $services = array();

	/**
	 * Whether services and hooks have been initialized.
	 */
	private bool $initialized = false;

	/**
	 * Get plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor for singleton.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Register active features' language-aware option paths with PressWOW Multi-Language.
	 *
	 * @param mixed $registrations Existing option-path registrations.
	 * @return array<int, mixed>
	 */
	public static function register_multilanguage_option_paths( mixed $registrations ): array {
		$registrations   = is_array( $registrations ) ? $registrations : array();
		$feature_manager = new Feature_Manager();
		if ( ! $feature_manager->is_active( 'tab-away-message' ) ) {
			return $registrations;
		}

		return Tab_Away_Feature::register_multilanguage_option_paths( $registrations );
	}

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}

		$this->initialized                 = true;
		$this->services                    = array();
		$this->services['feature_manager'] = new Feature_Manager();
		$this->services['feature_loader']  = new Feature_Loader( $this->services['feature_manager'] );
		$this->services['block_registrar'] = new Block_Registrar( $this->services['feature_manager'] );
		$this->services['abilities']       = new Abilities_Registrar( $this->services['feature_manager'] );

		$this->services['feature_loader']->register_hooks();
		$this->services['block_registrar']->register_hooks();
		$this->services['abilities']->register_hooks();

		if ( is_admin() ) {
			$this->services['feature_list_page'] = new Feature_List_Page( $this->services['feature_manager'] );
			$this->services['feature_list_page']->register_hooks();
		}
	}

	/**
	 * Get a service from the container.
	 *
	 * @param string $name Service name.
	 * @return object|null
	 */
	public function get_service( string $name ): ?object {
		return $this->services[ $name ] ?? null;
	}
}
