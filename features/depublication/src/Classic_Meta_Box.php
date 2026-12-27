<?php
/**
 * Classic_Meta_Box class.
 *
 * @package PressWOW\Miscellaneous\Features\Depublication
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\Depublication;

/**
 * Classic Meta Box for depublication functionality.
 */
class Classic_Meta_Box {

	/**
	 * Nonce action.
	 *
	 * @var string
	 */
	public const NONCE_ACTION = 'pwmisc_depublication_save';

	/**
	 * Nonce field.
	 *
	 * @var string
	 */
	public const NONCE_FIELD = '_pwmisc_depublication_nonce';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta' ), 10, 1 );
	}

	/**
	 * Add meta box.
	 *
	 * @return void
	 */
	public function add_meta_box() {
		foreach ( Meta_Handler::get_supported_post_types() as $post_type ) {
			\add_meta_box(
				'pwmisc-depublication',
				__( 'Depublication', 'presswow-miscellaneous' ),
				array( $this, 'render' ),
				$post_type,
				'side',
				'default',
				array( '__back_compat_meta_box' => true )
			);
		}
	}

	/**
	 * Render meta box.
	 *
	 * @param \WP_Post $post The post object.
	 * @return void
	 */
	public function render( \WP_Post $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$date    = Meta_Handler::get_depublication_date( $post->ID );
		$enabled = '' !== $date;

		?>
		<fieldset>
			<label>
				<input type="radio" name="pwmisc_depublication_enabled" value="0" <?php checked( ! $enabled ); ?>>
		<?php echo esc_html( __( "Don't plan", 'presswow-miscellaneous' ) ); ?>
			</label><br>
			<label>
				<input type="radio" name="pwmisc_depublication_enabled" value="1" <?php checked( $enabled ); ?>>
		<?php echo esc_html( __( 'Plan depublication', 'presswow-miscellaneous' ) ); ?>
			</label>
		</fieldset>

		<div id="pwmisc-depublication-date-wrap" style="display:<?php echo $enabled ? 'block' : 'none'; ?>;margin-top:10px;">
			<label for="pwmisc_depublication_date">
		<?php echo esc_html( __( 'Depublish on:', 'presswow-miscellaneous' ) ); ?>
			</label><br>
			<input type="datetime-local" id="pwmisc_depublication_date" name="pwmisc_depublication_date" value="<?php echo esc_attr( $date ); ?>" style="width:100%;" />
		</div>

		<script>
			(function(){
				var radios = document.querySelectorAll('input[name="pwmisc_depublication_enabled"]');
				var wrap = document.getElementById('pwmisc-depublication-date-wrap');
				radios.forEach(function(r){
					r.addEventListener('change', function(){
						wrap.style.display = this.value === '1' ? 'block' : 'none';
					});
				});
			})();
		</script>
		<?php
	}

	/**
	 * Save meta.
	 *
	 * @param mixed $post_id The post ID.
	 * @return void
	 */
	public function save_meta( mixed $post_id ): void {
		$post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;

		if ( 0 === $post_id || ! Meta_Handler::is_supported_post( $post_id ) ) {
			return;
		}

		// WordPress loads classic metaboxes asynchronously in the block editor.
		// That transport is not a user save and must never mutate post metadata.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This guard runs before processing any request data.
		if ( isset( $_GET['meta-box-loader'] ) ) {
			return;
		}

		$raw_nonce = $_POST[ self::NONCE_FIELD ] ?? '';
		$nonce     = is_string( $raw_nonce ) ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '';

		// Verify nonce.
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		// Check autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check capability on the target post.
		if ( ! Meta_Handler::user_can_configure_post( $post_id ) ) {
			return;
		}

		// Ignore asynchronous metabox-loader requests that contain the nonce
		// but only empty placeholders for this metabox's fields.
		$raw_enabled = $_POST['pwmisc_depublication_enabled'] ?? '';
		$enabled     = is_string( $raw_enabled ) ? sanitize_text_field( wp_unslash( $raw_enabled ) ) : '';

		if ( ! in_array( $enabled, array( '0', '1' ), true ) ) {
			return;
		}

		// Check if enabled.
		if ( '1' === $enabled ) {
			$raw_date = $_POST['pwmisc_depublication_date'] ?? '';
			$date     = is_string( $raw_date ) ? sanitize_text_field( wp_unslash( $raw_date ) ) : '';
			Meta_Handler::update_depublication_date( $post_id, $date );
		} else {
			Meta_Handler::update_depublication_date( $post_id, '' );
		}
	}
}
