<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: scripts/templates/plugin-kernel/Feature_Settings.miscellaneous.php.tpl
 * Regenerate with: scripts/sync-plugin-kernel
 */
/**
 * Native feature settings helper.
 *
 * @package PressWOW\Miscellaneous\Admin
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Admin;

/**
 * Renders and stores feature-local settings from feature schema files.
 */
class Feature_Settings {

	/** @var array<string, mixed> Request-level option snapshots. */
	private array $memo = array();

	/** @var array<string, array<int, array<string, mixed>>> Request-level decoded settings schemas keyed by file path. */
	private array $schema_cache = array();

	private static ?self $shared = null;

	public function __construct() {
		$this->register_cache_hooks();
	}

	/**
	 * Check whether a feature has settings.
	 *
	 * @param array<string, mixed> $feature Feature data.
	 * @return bool
	 */
	public function has_settings( array $feature ): bool {
		$file = $this->get_settings_file( $feature );

		return '' !== $file && is_file( $file );
	}

	/**
	 * Get the option name for a feature.
	 *
	 * @param string $slug Feature slug.
	 * @return string
	 */
	public function get_option_name( string $slug ): string {
		return 'pwmisc_feature_' . str_replace( '-', '_', sanitize_key( $slug ) ) . '_settings';
	}

	/**
	 * Migrate all known feature settings from legacy option values.
	 *
	 * @param array<string, array<string, mixed>> $features Feature data.
	 * @return void
	 */
	public function maybe_migrate_all( array $features ): void {
		$this->prime_known_options( $features );
		foreach ( $features as $slug => $feature ) {
			if ( ! $this->has_settings( $feature ) ) {
				continue;
			}
			$this->get_settings( $slug, $feature );
		}
	}

	/**
	 * Get settings for a feature.
	 *
	 * @param string               $slug    Feature slug.
	 * @param array<string, mixed> $feature Feature data.
	 * @return array<string, mixed>
	 */
	public function get_settings( string $slug, array $feature ): array {
		$option_name = $this->get_option_name( $slug );
		$settings    = $this->read_option( $option_name, null );

		if ( is_array( $settings ) ) {
			return $settings;
		}

		$schema = $this->get_schema( $feature );
		if ( array() === $schema ) {
			return array();
		}

		$migrated = array();

		foreach ( $schema as $field ) {
			$name = (string) ( $field['name'] ?? '' );
			$type = (string) ( $field['type'] ?? '' );
			if ( '' === $name || in_array( $type, array( 'tab', 'message' ), true ) ) {
				continue;
			}
			$migrated[ $name ] = $this->get_legacy_value( $field );
		}

		$settings = $this->sanitize_settings( $schema, $migrated );
		add_option( $option_name, $settings, '', false );
		$this->memo[ $option_name ] = $settings;

		return $settings;
	}

	/**
	 * Save feature settings from submitted data.
	 *
	 * @param string               $slug    Feature slug.
	 * @param array<string, mixed> $feature Feature data.
	 * @param array<string, mixed> $raw     Raw submitted settings.
	 * @return void
	 */
	public function save( string $slug, array $feature, array $raw ): void {
		$schema      = $this->get_schema( $feature );
		$option_name = $this->get_option_name( $slug );
		$existing    = $this->read_option( $option_name, array() );
		$settings    = $this->sanitize_settings( $schema, $raw, is_array( $existing ) ? $existing : array() );

		$updated = update_option( $option_name, $settings, false );
		if ( ! $updated ) {
			wp_set_option_autoload( $option_name, false );
		}
		$this->memo[ $option_name ] = $settings;
	}

	/**
	 * Render a native settings form.
	 *
	 * @param string               $slug     Feature slug.
	 * @param array<string, mixed> $feature  Feature data.
	 * @param string               $form_url Form action URL.
	 * @return void
	 */
	public function render_form( string $slug, array $feature, string $form_url ): void {
		$schema   = $this->get_schema( $feature );
		$settings = $this->get_settings( $slug, $feature );
		?>
		<form method="post" action="<?php echo esc_url( $form_url ); ?>" class="pwmisc-feature-settings-form">
		<?php wp_nonce_field( 'pwmisc_save_settings_' . $slug ); ?>
			<input type="hidden" name="pwmisc_save_settings" value="1" />
			<input type="hidden" name="pwmisc_feature" value="<?php echo esc_attr( $slug ); ?>" />
			<table class="form-table" role="presentation">
				<tbody>
		<?php foreach ( $schema as $field ) : ?>
			<?php $this->render_field( $field, $settings ); ?>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php submit_button( __( 'Save Settings', 'presswow-miscellaneous' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Get a saved setting value from a native feature option.
	 *
	 * @param string $option_name Feature option name.
	 * @param string $key         Setting key.
	 * @param mixed  $default_value Default value.
	 * @return mixed
	 */
	public static function get_value( string $option_name, string $key, mixed $default_value = null ): mixed {
		$settings = self::shared()->read_option( $option_name, array() );
		if ( is_array( $settings ) && array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		$legacy = get_option( 'options_' . $key, null );
		return null === $legacy || false === $legacy ? $default_value : $legacy;
	}

	public static function has_value( string $option_name, string $key ): bool {
		$settings = self::shared()->read_option( $option_name, array() );

		return is_array( $settings ) && array_key_exists( $key, $settings );
	}

	public static function set_value( string $option_name, string $key, mixed $value ): bool {
		$repository       = self::shared();
		$settings         = $repository->read_option( $option_name, array() );
		$settings         = is_array( $settings ) ? $settings : array();
		$settings[ $key ] = $value;
		$updated          = update_option( $option_name, $settings, false );
		if ( ! $updated ) {
			wp_set_option_autoload( $option_name, false );
		}
		$repository->memo[ $option_name ] = $settings;

		return $updated;
	}

	public static function get_string( string $option_name, string $key, string $default_value = '' ): string {
		$value = self::get_value( $option_name, $key, $default_value );

		return is_scalar( $value ) ? (string) $value : $default_value;
	}

	public static function get_int( string $option_name, string $key, int $default_value = 0 ): int {
		$value = self::get_value( $option_name, $key, $default_value );

		return is_numeric( $value ) ? (int) $value : $default_value;
	}

	public static function get_bool( string $option_name, string $key, bool $default_value = false ): bool {
		$value = self::get_value( $option_name, $key, $default_value );

		return is_bool( $value ) ? $value : ( ( is_int( $value ) || is_string( $value ) ) ? rest_sanitize_boolean( $value ) : $default_value );
	}

	/**
	 * @param array<mixed> $default_value Default value.
	 * @return array<mixed>
	 */
	public static function get_array( string $option_name, string $key, array $default_value = array() ): array {
		$value = self::get_value( $option_name, $key, $default_value );

		return is_array( $value ) ? $value : $default_value;
	}

	public function handle_option_change( string $option ): void {
		unset( $this->memo[ $option ] );
	}

	/**
	 * Render a field row.
	 *
	 * @param array<string, mixed> $field    Field schema.
	 * @param array<string, mixed> $settings Saved settings.
	 * @return void
	 */
	private function render_field( array $field, array $settings ): void {
		$type  = (string) ( $field['type'] ?? '' );
		$name  = (string) ( $field['name'] ?? '' );
		$label = (string) ( $field['label'] ?? $name );

		if ( 'tab' === $type ) {
			echo '<tr><th colspan="2"><h3>' . esc_html( $label ) . '</h3></th></tr>';
			return;
		}

		if ( 'message' === $type ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
			$this->render_message_field( $field );
			echo '</td></tr>';
			return;
		}

		if ( '' === $name ) {
			return;
		}

		if ( ! $this->is_field_available( $field ) ) {
			return;
		}

		$value = $settings[ $name ] ?? $this->get_default( $field );
		echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		$this->render_input( $field, $value );
		$this->render_description( $field );
		echo '</td></tr>';
	}

	/**
	 * Render an input by field type.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param mixed                $value Saved value.
	 * @return void
	 */
	private function render_input( array $field, mixed $value ): void {
		$type         = (string) ( $field['type'] ?? 'text' );
		$name         = (string) ( $field['name'] ?? '' );
		$scalar_value = is_scalar( $value ) ? (string) $value : '';

		match ( $type ) {
			'boolean'     => $this->render_checkbox_toggle( $name, $value ),
			'textarea'    => printf( '<textarea id="%1$s" name="settings[%1$s]" class="large-text" rows="4">%2$s</textarea>', esc_attr( $name ), esc_textarea( $scalar_value ) ),
			'number'      => $this->render_number( $field, $scalar_value ),
			'email'       => printf( '<input type="email" id="%1$s" name="settings[%1$s]" value="%2$s" class="regular-text" />', esc_attr( $name ), esc_attr( $scalar_value ) ),
			'url'         => printf( '<input type="url" id="%1$s" name="settings[%1$s]" value="%2$s" class="regular-text" />', esc_attr( $name ), esc_attr( $scalar_value ) ),
			'time'        => printf( '<input type="time" id="%1$s" name="settings[%1$s]" value="%2$s" class="regular-text" />', esc_attr( $name ), esc_attr( $scalar_value ) ),
			'checkbox'    => $this->render_checkbox_group( $field, is_array( $value ) ? $value : array() ),
			'select'      => $this->render_select( $field, $scalar_value ),
			'taxonomy'    => $this->render_taxonomy_select( $field, absint( is_scalar( $value ) ? $value : 0 ) ),
			'page_search' => $this->render_page_search( $field, absint( is_scalar( $value ) ? $value : 0 ) ),
			'repeater'    => $this->render_repeater( $field, is_array( $value ) ? $value : array() ),
			default       => printf( '<input type="text" id="%1$s" name="settings[%1$s]" value="%2$s" class="regular-text" />', esc_attr( $name ), esc_attr( $scalar_value ) ),
		};
	}

	/**
	 * Render a number input with optional min, max, and step attributes.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string               $value Saved value.
	 * @return void
	 */
	private function render_number( array $field, string $value ): void {
		$name = (string) ( $field['name'] ?? '' );
		$min  = isset( $field['min'] ) && is_scalar( $field['min'] ) && '' !== (string) $field['min']
		? ' min="' . esc_attr( (string) $field['min'] ) . '"'
		: '';
		$max  = isset( $field['max'] ) && is_scalar( $field['max'] ) && '' !== (string) $field['max']
		? ' max="' . esc_attr( (string) $field['max'] ) . '"'
		: '';
		$step = isset( $field['step'] ) && is_scalar( $field['step'] ) && '' !== (string) $field['step']
		? ' step="' . esc_attr( (string) $field['step'] ) . '"'
		: '';

		printf(
			'<input type="number" id="%1$s" name="settings[%1$s]" value="%2$s" class="small-text"%3$s%4$s%5$s />',
			esc_attr( $name ),
			esc_attr( $value ),
			$min, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped attribute fragment.
			$max, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped attribute fragment.
			$step // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped attribute fragment.
		);
	}

	/**
	 * Render a true/false toggle.
	 *
	 * @param string $name  Field name.
	 * @param mixed  $value Saved value.
	 * @return void
	 */
	private function render_checkbox_toggle( string $name, mixed $value ): void {
		printf(
			'<label><input type="checkbox" id="%1$s" name="settings[%1$s]" value="1" %2$s /> %3$s</label>',
			esc_attr( $name ),
			checked( true, (bool) $value, false ),
			esc_html__( 'Enabled', 'presswow-miscellaneous' )
		);
	}

	/**
	 * Render checkbox choices.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param array<int, mixed>    $value Saved values.
	 * @return void
	 */
	private function render_checkbox_group( array $field, array $value ): void {
		$name    = (string) ( $field['name'] ?? '' );
		$choices = $this->get_choices( $field );

		foreach ( $choices as $choice_value => $choice_label ) {
			printf(
				'<label style="display:block;margin-bottom:4px;"><input type="checkbox" name="settings[%1$s][]" value="%2$s" %3$s /> %4$s</label>',
				esc_attr( $name ),
				esc_attr( (string) $choice_value ),
				checked( in_array( (string) $choice_value, array_map( 'strval', $value ), true ), true, false ),
				esc_html( (string) $choice_label )
			);
		}
	}

	/**
	 * Render a select.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string               $value Saved value.
	 * @return void
	 */
	private function render_select( array $field, string $value ): void {
		$name = (string) ( $field['name'] ?? '' );
		echo '<select id="' . esc_attr( $name ) . '" name="settings[' . esc_attr( $name ) . ']">';
		foreach ( $this->get_choices( $field ) as $choice_value => $choice_label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $choice_value ), selected( $value, (string) $choice_value, false ), esc_html( (string) $choice_label ) );
		}
		echo '</select>';
	}

	/**
	 * Render taxonomy field.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param int                  $value Saved term ID.
	 * @return void
	 */
	private function render_taxonomy_select( array $field, int $value ): void {
		$name     = (string) ( $field['name'] ?? '' );
		$taxonomy = (string) ( $field['taxonomy'] ?? '' );
		$terms    = '' !== $taxonomy ? get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		) : array();

		echo '<select id="' . esc_attr( $name ) . '" name="settings[' . esc_attr( $name ) . ']">';
		echo '<option value="0">' . esc_html__( 'None', 'presswow-miscellaneous' ) . '</option>';
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $term->term_id ), selected( $value, $term->term_id, false ), esc_html( $term->name ) );
			}
		}
		echo '</select>';
	}

	/**
	 * Render an AJAX-powered page search field.
	 *
	 * The saved value is an integer page ID. The visible text input is only for
	 * searching and display, which lets private pages be selected without
	 * exposing their content.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param int                  $value Saved page ID.
	 * @return void
	 */
	private function render_page_search( array $field, int $value ): void {
		$name          = (string) ( $field['name'] ?? '' );
		$selected_page = 0 < $value ? get_post( $value ) : null;
		$selected_text = $selected_page instanceof \WP_Post && 'page' === $selected_page->post_type
		? $this->format_page_search_label( $selected_page )
		: '';

		printf(
			'<div class="pwmisc-page-search-control" data-page-search><input type="hidden" id="%1$s" name="settings[%1$s]" value="%2$s" data-page-search-value /><div class="pwmisc-page-search-row"><input type="text" id="%1$s_search" class="regular-text pwmisc-page-search-input" value="%3$s" placeholder="%4$s" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" data-page-search-input /><button type="button" class="button pwmisc-page-search-clear" data-page-search-clear>%5$s</button></div><div class="pwmisc-page-search-results" role="listbox" hidden data-page-search-results></div></div>',
			esc_attr( $name ),
			esc_attr( (string) $value ),
			esc_attr( $selected_text ),
			esc_attr__( 'Search pages...', 'presswow-miscellaneous' ),
			esc_html__( 'Clear', 'presswow-miscellaneous' )
		);
	}

	/**
	 * Format a page label for search results and selected values.
	 *
	 * @param \WP_Post $page Page object.
	 * @return string
	 */
	public static function format_page_search_label( \WP_Post $page ): string {
		$title = get_the_title( $page );
		if ( '' === $title ) {
			$title = sprintf(
				/* translators: %d: page ID */
				__( 'Page #%d', 'presswow-miscellaneous' ),
				$page->ID
			);
		}

		$status = get_post_status_object( $page->post_status );
		if ( null === $status ) {
			return $title;
		}

		return sprintf(
			/* translators: 1: page title, 2: post status label */
			__( '%1$s (%2$s)', 'presswow-miscellaneous' ),
			$title,
			$status->label
		);
	}

	/**
	 * Render a simple native repeater table.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param array<int, mixed>    $value Saved rows.
	 * @return void
	 */
	private function render_repeater( array $field, array $value ): void {
		$name       = (string) ( $field['name'] ?? '' );
		$label      = (string) ( $field['label'] ?? $name );
		$sub_fields = $this->get_child_fields( $field );
		$rows       = array_values( $value );
		if ( empty( $rows ) ) {
			$rows[] = array();
		}

		echo '<div class="pwmisc-repeater" data-repeater data-next-index="' . esc_attr( (string) count( $rows ) ) . '">';
		echo '<table class="widefat striped pwmisc-repeater__table"><thead><tr>';
		foreach ( $sub_fields as $sub_field ) {
			echo '<th>' . esc_html( (string) ( $sub_field['label'] ?? $sub_field['name'] ?? '' ) ) . '</th>';
		}
		echo '<th class="pwmisc-repeater__remove-heading"><span class="screen-reader-text">' . esc_html__( 'Actions', 'presswow-miscellaneous' ) . '</span></th></tr></thead><tbody data-repeater-rows>';

		foreach ( $rows as $row_index => $row ) {
			$row = is_array( $row ) ? $row : array();
			$this->render_repeater_row( $name, $sub_fields, $row_index, $row );
		}

		echo '</tbody></table>';
		echo '<script type="text/html" data-repeater-template>';
		$this->render_repeater_row( $name, $sub_fields, '__index__', array() );
		echo '</script>';
		printf(
			'<p class="pwmisc-repeater__actions"><button type="button" class="button button-secondary" data-repeater-add>%s</button></p>',
			esc_html(
				sprintf(
					/* translators: %s: repeater field label. */
					__( 'Add %s row', 'presswow-miscellaneous' ),
					$label
				)
			)
		);
		echo '</div>';
	}

	/**
	 * Render a native repeater row.
	 *
	 * @param string               $name       Repeater field name.
	 * @param array<int, mixed>    $sub_fields Repeater child fields.
	 * @param int|string           $row_index  Row index or template token.
	 * @param array<string, mixed> $row        Row values.
	 * @return void
	 */
	private function render_repeater_row( string $name, array $sub_fields, int|string $row_index, array $row ): void {
		echo '<tr class="pwmisc-repeater__row">';
		foreach ( $sub_fields as $sub_field ) {
			$sub_name  = (string) ( $sub_field['name'] ?? '' );
			$sub_type  = (string) ( $sub_field['type'] ?? 'text' );
			$sub_value = $row[ $sub_name ] ?? '';
			echo '<td class="pwmisc-repeater__cell">';
			printf(
				'<input type="%s" name="settings[%s][%s][%s]" value="%s" class="regular-text pwmisc-repeater__input" />',
				'url' === $sub_type ? 'url' : 'text',
				esc_attr( $name ),
				esc_attr( (string) $row_index ),
				esc_attr( $sub_name ),
				esc_attr( (string) $sub_value )
			);
			echo '</td>';
		}
		echo '<td class="pwmisc-repeater__remove-cell"><button type="button" class="button-link-delete pwmisc-repeater__remove-link" data-repeater-remove>' . esc_html__( 'Remove', 'presswow-miscellaneous' ) . '</button></td>';
		echo '</tr>';
	}

	/**
	 * Render a message field.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return void
	 */
	private function render_message_field( array $field ): void {
		if ( 'pwmisc_auto_updates_run_now' === ( $field['name'] ?? '' ) ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'pwmisc_settings'    => 'auto-updates',
						'pwmisc_run_updates' => '1',
					),
					admin_url( 'tools.php' )
				),
				'pwmisc_run_updates'
			) . '#pwmisc-feature-auto-updates';
			echo '<p><a href="' . esc_url( $url ) . '" class="button button-secondary">' . esc_html__( 'Run Updates Now', 'presswow-miscellaneous' ) . '</a></p>';
		}

		$message = (string) ( $field['message'] ?? '' );
		if ( '' !== $message ) {
			echo wp_kses_post( wpautop( $message ) );
		}

		$this->render_description( $field );
	}

	/**
	 * Render field description.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return void
	 */
	private function render_description( array $field ): void {
		$description = $this->get_description( $field );
		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
	}

	/**
	 * Get field choices, including dynamic choices.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return array<string, string>
	 */
	private function get_choices( array $field ): array {
		$name    = (string) ( $field['name'] ?? '' );
		$choices = is_array( $field['choices'] ?? null ) ? $field['choices'] : array();

		if ( 'pwmisc_admin_overflow_menu_items' === $name ) {
			return $this->get_admin_menu_choices();
		}

		if ( 'pwmisc_auto_updates_excluded_plugins' === $name ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$plugins = array();
			foreach ( get_plugins() as $file => $plugin ) {
				$plugins[ $file ] = $plugin['Name'] ?? $file;
			}
			return $plugins;
		}

		if ( 'pwmisc_auto_updates_excluded_themes' === $name ) {
			$themes = array();
			foreach ( wp_get_themes() as $slug => $theme ) {
				$themes[ $slug ] = $theme->get( 'Name' );
			}
			return $themes;
		}

		return $choices;
	}

	/**
	 * Get admin menu choices.
	 *
	 * @return array<string, string>
	 */
	private function get_admin_menu_choices(): array {
		global $menu;
		$choices = array();

		if ( empty( $menu ) ) {
			return $choices;
		}

		foreach ( $menu as $item ) {
			if ( empty( $item[0] ) || str_contains( $item[4] ?? '', 'wp-menu-separator' ) ) {
				continue;
			}
			$choices[ $item[2] ] = wp_strip_all_tags( $item[0] );
		}

		return $choices;
	}

	/**
	 * Get schema fields.
	 *
	 * @param array<string, mixed> $feature Feature data.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_schema( array $feature ): array {
		$file = $this->get_settings_file( $feature );
		if ( '' === $file ) {
			return array();
		}

		if ( array_key_exists( $file, $this->schema_cache ) ) {
			return $this->schema_cache[ $file ];
		}

		if ( ! is_file( $file ) ) {
			$this->schema_cache[ $file ] = array();
			return array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads plugin-local feature settings schema.
		$json = file_get_contents( $file );
		$data = false !== $json ? json_decode( $json, true ) : null;

		$this->schema_cache[ $file ] = is_array( $data['fields'] ?? null ) ? $data['fields'] : array();
		return $this->schema_cache[ $file ];
	}

	/**
	 * Get the settings schema file path.
	 *
		 * @param array<string, mixed> $feature Feature data.
		 * @return string
		 */
	private function get_settings_file( array $feature ): string {
		$path = $feature['path'] ?? '';
		if ( ! is_string( $path ) ) {
			return '';
		}

		return '' === $path ? '' : trailingslashit( $path ) . 'settings.json';
	}

	/**
	 * Sanitize settings by schema.
	 *
	 * @param array<int, array<string, mixed>> $schema Schema fields.
	 * @param array<string, mixed>             $raw    Raw settings.
	 * @param array<string, mixed>             $existing Existing settings.
	 * @return array<string, mixed>
	 */
	private function sanitize_settings( array $schema, array $raw, array $existing = array() ): array {
		$settings = $existing;

		foreach ( $schema as $field ) {
			$name = (string) ( $field['name'] ?? '' );
			$type = (string) ( $field['type'] ?? '' );
			if ( '' === $name || in_array( $type, array( 'tab', 'message' ), true ) ) {
				continue;
			}

			if ( ! $this->is_field_available( $field ) ) {
				$settings[ $name ] = array_key_exists( $name, $existing ) ? $existing[ $name ] : $this->get_default( $field );
				continue;
			}

			$fallback = match ( $type ) {
				'boolean'  => false,
				'checkbox' => array(),
				default    => $this->get_default( $field ),
			};
			$settings[ $name ] = $this->sanitize_value( $field, $raw[ $name ] ?? $fallback );
		}

		return $settings;
	}

	/**
	 * Prime native settings and the known legacy option families in two bounded phases.
	 *
	 * @param array<string, array<string, mixed>> $features Feature data.
	 */
	private function prime_known_options( array $features ): void {
		$native = array();
		$legacy = array();
		foreach ( $features as $slug => $feature ) {
			if ( ! $this->has_settings( $feature ) ) {
				continue;
			}
			$native[] = $this->get_option_name( $slug );
			foreach ( $this->get_schema( $feature ) as $field ) {
				$name = (string) ( $field['name'] ?? '' );
				if ( '' !== $name ) {
					$legacy[] = 'options_' . $name;
				}
			}
		}
		if ( array() === $native ) {
			return;
		}
		wp_prime_option_caches( array_values( array_unique( $native ) ) );
		wp_prime_option_caches( array_values( array_unique( $legacy ) ) );

		$rows = array();
		foreach ( $features as $feature ) {
			if ( ! $this->has_settings( $feature ) ) {
				continue;
			}
			foreach ( $this->get_schema( $feature ) as $field ) {
				if ( 'repeater' !== (string) ( $field['type'] ?? '' ) ) {
					continue;
				}
				$name = (string) ( $field['name'] ?? '' );
				for ( $index = 0, $count = absint( get_option( 'options_' . $name, 0 ) ); $index < $count; ++$index ) {
					foreach ( $this->get_child_fields( $field ) as $sub_field ) {
						$rows[] = 'options_' . $name . '_' . $index . '_' . (string) ( $sub_field['name'] ?? '' );
					}
				}
			}
		}
		wp_prime_option_caches( array_values( array_unique( $rows ) ) );
	}

	private static function shared(): self {
		if ( null === self::$shared ) {
			self::$shared = new self();
		}
		self::$shared->register_cache_hooks();

		return self::$shared;
	}

	private function register_cache_hooks(): void {
		$callback = array( $this, 'handle_option_change' );
		if ( false !== has_action( 'updated_option', $callback ) ) {
			return;
		}
		$this->memo = array();
		add_action( 'added_option', $callback );
		add_action( 'updated_option', $callback );
		add_action( 'deleted_option', $callback );
	}

	private function read_option( string $option_name, mixed $default_value ): mixed {
		if ( ! array_key_exists( $option_name, $this->memo ) ) {
			$this->memo[ $option_name ] = get_option( $option_name, $default_value );
		}

		return $this->memo[ $option_name ];
	}

	/**
	 * Sanitize a single value.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param mixed                $value Raw value.
	 * @return mixed
	 */
	private function sanitize_value( array $field, mixed $value ): mixed {
		$type = (string) ( $field['type'] ?? 'text' );

		if ( 'boolean' === $type ) {
			if ( is_bool( $value ) ) {
				return $value;
			}

			if ( is_int( $value ) || is_string( $value ) ) {
				return rest_sanitize_boolean( $value );
			}

			return false;
		}

		if ( 'number' === $type ) {
			return $this->sanitize_number( $field, $value );
		}

		if ( in_array( $type, array( 'taxonomy', 'page_search' ), true ) ) {
			return absint( is_scalar( $value ) ? $value : 0 );
		}

		if ( 'checkbox' === $type ) {
			if ( ! is_array( $value ) ) {
				return array();
			}

			$sanitized = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) {
					$sanitized[] = sanitize_text_field( (string) $item );
				}
			}

			return $sanitized;
		}

		if ( 'repeater' === $type ) {
			return $this->sanitize_repeater( $field, $value );
		}

		$default   = $this->get_default( $field );
		$candidate = is_scalar( $value ) ? (string) $value : ( is_scalar( $default ) ? (string) $default : '' );

		if ( 'textarea' === $type ) {
			return sanitize_textarea_field( $candidate );
		}

		if ( 'email' === $type ) {
			return sanitize_email( $candidate );
		}

		if ( 'url' === $type ) {
			return esc_url_raw( $candidate );
		}

		if ( 'select' === $type ) {
			$choices = array_map( 'strval', array_keys( $this->get_choices( $field ) ) );
			$clean   = sanitize_text_field( $candidate );
			return array() === $choices || in_array( $clean, $choices, true )
			? $clean
			: ( is_scalar( $default ) ? (string) $default : '' );
		}

		return sanitize_text_field( $candidate );
	}

	/**
	 * Sanitize and clamp a numeric setting against schema bounds.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param mixed                $value Raw setting value.
	 * @return int
	 */
	private function sanitize_number( array $field, mixed $value ): int {
		$raw    = is_scalar( $value ) && is_numeric( $value ) ? $value : $this->get_default( $field );
		$number = is_scalar( $raw ) && is_numeric( $raw ) ? (int) $raw : 0;

		if ( isset( $field['min'] ) && is_numeric( $field['min'] ) ) {
			$number = max( (int) $field['min'], $number );
		} elseif ( $number < 0 ) {
			$number = 0;
		}

		if ( isset( $field['max'] ) && is_numeric( $field['max'] ) ) {
			$number = min( (int) $field['max'], $number );
		}

		return $number;
	}

	/**
	 * Sanitize a repeater value.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param mixed                $value Raw rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_repeater( array $field, mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$sub_fields = $this->get_child_fields( $field );
		$rows       = array();

		foreach ( $value as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['_delete'] ) ) {
				continue;
			}

			$sanitized = array();
			foreach ( $sub_fields as $sub_field ) {
				$sub_name = (string) ( $sub_field['name'] ?? '' );
				if ( '' !== $sub_name ) {
					$sanitized[ $sub_name ] = $this->sanitize_value( $sub_field, $row[ $sub_name ] ?? '' );
				}
			}

			if ( array_filter( $sanitized, fn( mixed $item ): bool => '' !== (string) $item ) ) {
				$rows[] = $sanitized;
			}
		}

		return $rows;
	}

	/**
	 * Read a legacy option value.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return mixed
	 */
	private function get_legacy_value( array $field ): mixed {
		$name = (string) ( $field['name'] ?? '' );
		$type = (string) ( $field['type'] ?? '' );

		if ( 'repeater' === $type ) {
			return $this->get_legacy_repeater( $field );
		}

		$value = get_option( 'options_' . $name, null );
		return null === $value || false === $value ? $this->get_default( $field ) : $value;
	}

	/**
	 * Read legacy repeater rows.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_legacy_repeater( array $field ): array {
		$name       = (string) ( $field['name'] ?? '' );
		$count      = absint( get_option( 'options_' . $name, 0 ) );
		$sub_fields = $this->get_child_fields( $field );
		$rows       = array();

		for ( $index = 0; $index < $count; $index++ ) {
			$row = array();
			foreach ( $sub_fields as $sub_field ) {
				$sub_name         = (string) ( $sub_field['name'] ?? '' );
				$row[ $sub_name ] = get_option( 'options_' . $name . '_' . $index . '_' . $sub_name, '' );
			}
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * Get a schema field default.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return mixed
	 */
	private function get_default( array $field ): mixed {
		return $field['default'] ?? null;
	}

	/**
	 * Get a schema field description.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return string
	 */
	private function get_description( array $field ): string {
		return (string) ( $field['description'] ?? '' );
	}

	/**
	 * Get child fields for nested schema definitions.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_child_fields( array $field ): array {
		$children = $field['fields'] ?? array();

		return is_array( $children ) ? $children : array();
	}

	/**
	 * Check whether a schema field can be used in the current runtime.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return bool
	 */
	private function is_field_available( array $field ): bool {
		$requires = (string) ( $field['requires'] ?? '' );

		return '' === $requires || $this->is_requirement_met( $requires );
	}

	/**
	 * Check whether a field requirement is available.
	 *
	 * @param string $requires Requirement key.
	 * @return bool
	 */
	private function is_requirement_met( string $requires ): bool {
		return match ( $requires ) {
			'multilingual' => '' !== self::get_multilingual_provider(),
			'polylang'     => self::is_polylang_active(),
			default        => true,
		};
	}

	/**
	 * Get the available multilingual provider in deterministic priority order.
	 *
	 * @return string Provider identifier, or an empty string when unavailable.
	 */
	public static function get_multilingual_provider(): string {
		if ( function_exists( 'pwmlang_get_current_language' ) ) {
			return 'presswow-multilanguage';
		}

		return self::is_polylang_active() ? 'polylang' : '';
	}

	/**
	 * Check whether Polylang is active.
	 *
	 * @return bool
	 */
	public static function is_polylang_active(): bool {
		if ( defined( 'POLYLANG_VERSION' ) || class_exists( 'Polylang' ) ) {
			return true;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'polylang/polylang.php' ) || is_plugin_active( 'polylang-pro/polylang.php' );
	}
}
