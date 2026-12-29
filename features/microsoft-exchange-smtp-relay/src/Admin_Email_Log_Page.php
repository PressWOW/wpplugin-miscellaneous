<?php
/**
 * Admin email log page.
 *
 * @package PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay
 */

declare( strict_types=1 );

namespace PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay;

use PressWOW\Miscellaneous\Features\MicrosoftExchangeSmtpRelay\PostTypes\Email_Log_Post_Type;

/**
 * Renders Tools > SMTP Relay Email Log.
 */
class Admin_Email_Log_Page {

	/**
	 * Admin page slug.
	 */
	private const MENU_SLUG = 'pwmisc-smtp-relay-email-log';

	/**
	 * Constructor.
	 *
	 * @param Email_Log_Post_Type $post_type Email log storage.
	 */
	public function __construct(
		private Email_Log_Post_Type $post_type,
	) {}

	/**
	 * Register Tools submenu.
	 *
	 * @return void
	 */
	public function register_menu_page(): void {
		$title = __( 'SMTP Relay Email Log', 'presswow-miscellaneous' );
		add_management_page( $title, $title, 'manage_options', self::MENU_SLUG, array( $this, 'render_page' ) );
	}

	/**
	 * Render admin page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view email logs.', 'presswow-miscellaneous' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only log detail selection.
		$raw_log_id = $_GET['email_log_id'] ?? 0;
		$log_id     = is_scalar( $raw_log_id ) ? absint( $raw_log_id ) : 0;

		echo '<div class="wrap"><h1>' . esc_html__( 'SMTP Relay Email Log', 'presswow-miscellaneous' ) . '</h1>';
		if ( $log_id > 0 ) {
			$this->render_detail_view( $log_id );
		} else {
			$this->render_list_view();
		}
		echo '</div>';
	}

	/**
	 * Render list view.
	 *
	 * @return void
	 */
	private function render_list_view(): void {
		$query = new \WP_Query(
			array(
				'post_type'              => Email_Log_Post_Type::POST_TYPE,
				'post_status'            => 'private',
				'posts_per_page'         => 100,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);

		if ( ! $query->have_posts() ) {
			echo '<p>' . esc_html__( 'No email logs found yet.', 'presswow-miscellaneous' ) . '</p>';
			return;
		}

		$columns = array(
			__( 'Queued', 'presswow-miscellaneous' ),
			__( 'Status', 'presswow-miscellaneous' ),
			__( 'Attempts', 'presswow-miscellaneous' ),
			__( 'Subject', 'presswow-miscellaneous' ),
			__( 'To', 'presswow-miscellaneous' ),
			__( 'From', 'presswow-miscellaneous' ),
			__( 'Reply-To', 'presswow-miscellaneous' ),
			__( 'SMTP Host', 'presswow-miscellaneous' ),
			__( 'Last Error', 'presswow-miscellaneous' ),
		);

		echo '<table class="wp-list-table widefat striped"><thead><tr>';
		foreach ( $columns as $column ) {
			echo '<th scope="col">' . esc_html( $column ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$detail_url = wp_nonce_url(
				add_query_arg(
					array(
						'page'         => self::MENU_SLUG,
						'email_log_id' => $post->ID,
					),
					admin_url( 'tools.php' )
				),
				'pwmisc_view_email_log_' . $post->ID
			);

			$from = trim(
				(string) $this->post_type->get_meta( $post->ID, 'from_name', '' ) .
				' <' . (string) $this->post_type->get_meta( $post->ID, 'from_email', '' ) . '>'
			);

			echo '<tr>';
			echo '<td>' . esc_html( get_date_from_gmt( $post->post_date_gmt, 'Y-m-d H:i:s' ) ) . '</td>';
			echo '<td>' . esc_html( (string) $this->post_type->get_meta( $post->ID, 'status', '' ) ) . '</td>';
			echo '<td>' . esc_html( (string) absint( $this->post_type->get_meta( $post->ID, 'attempts', 0 ) ) ) . '</td>';
			echo '<td><a href="' . esc_url( $detail_url ) . '">' . esc_html( $post->post_title ) . '</a></td>';
			echo '<td>' . esc_html( $this->format_list_meta( $post->ID, 'to' ) ) . '</td>';
			echo '<td>' . esc_html( $from ) . '</td>';
			echo '<td>' . esc_html( $this->format_list_meta( $post->ID, 'reply_to' ) ) . '</td>';
			echo '<td>' . esc_html( (string) $this->post_type->get_meta( $post->ID, 'smtp_host', '' ) ) . '</td>';
			echo '<td>' . esc_html( (string) $this->post_type->get_meta( $post->ID, 'last_error', '' ) ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Render detail view.
	 *
	 * @param int $post_id Email log post ID.
	 * @return void
	 */
	private function render_detail_view( int $post_id ): void {
		$raw_nonce = $_GET['_wpnonce'] ?? '';
		$nonce     = is_string( $raw_nonce ) ? sanitize_text_field( wp_unslash( $raw_nonce ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'pwmisc_view_email_log_' . $post_id ) ) {
			wp_nonce_ays( 'pwmisc_view_email_log_' . $post_id );
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || Email_Log_Post_Type::POST_TYPE !== $post->post_type ) {
			echo '<p>' . esc_html__( 'Email log entry not found.', 'presswow-miscellaneous' ) . '</p>';
			return;
		}

		echo '<p><a href="' . esc_url( admin_url( 'tools.php?page=' . self::MENU_SLUG ) ) . '">&larr; ' . esc_html__( 'Back to email log', 'presswow-miscellaneous' ) . '</a></p>';
		echo '<h2>' . esc_html( $post->post_title ) . '</h2>';

		$rows = array(
			__( 'Queued', 'presswow-miscellaneous' )       => get_date_from_gmt( $post->post_date_gmt, 'Y-m-d H:i:s' ),
			__( 'Status', 'presswow-miscellaneous' )       => (string) $this->post_type->get_meta( $post_id, 'status', '' ),
			__( 'Attempts', 'presswow-miscellaneous' )     => (string) absint( $this->post_type->get_meta( $post_id, 'attempts', 0 ) ),
			__( 'To', 'presswow-miscellaneous' )           => $this->format_list_meta( $post_id, 'to' ),
			__( 'CC', 'presswow-miscellaneous' )           => $this->format_list_meta( $post_id, 'cc' ),
			__( 'BCC', 'presswow-miscellaneous' )          => $this->format_list_meta( $post_id, 'bcc' ),
			__( 'From Name', 'presswow-miscellaneous' )    => (string) $this->post_type->get_meta( $post_id, 'from_name', '' ),
			__( 'From Email', 'presswow-miscellaneous' )   => (string) $this->post_type->get_meta( $post_id, 'from_email', '' ),
			__( 'Reply-To', 'presswow-miscellaneous' )     => $this->format_list_meta( $post_id, 'reply_to' ),
			__( 'Content Type', 'presswow-miscellaneous' ) => (string) $this->post_type->get_meta( $post_id, 'content_type', '' ),
			__( 'Charset', 'presswow-miscellaneous' )      => (string) $this->post_type->get_meta( $post_id, 'charset', '' ),
			__( 'SMTP Host', 'presswow-miscellaneous' )    => (string) $this->post_type->get_meta( $post_id, 'smtp_host', '' ),
			__( 'Last Error', 'presswow-miscellaneous' )   => (string) $this->post_type->get_meta( $post_id, 'last_error', '' ),
			__( 'Sent At', 'presswow-miscellaneous' )      => (string) $this->post_type->get_meta( $post_id, 'sent_at', '' ),
			__( 'Failed At', 'presswow-miscellaneous' )    => (string) $this->post_type->get_meta( $post_id, 'failed_at', '' ),
		);

		echo '<table class="widefat striped" style="max-width: 1100px;"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row" style="width: 180px;">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Email Body', 'presswow-miscellaneous' ) . '</h2>';
		echo '<textarea readonly rows="24" style="width: 100%; max-width: 1100px; font-family: monospace;">' . esc_textarea( $post->post_content ) . '</textarea>';
	}

	/**
	 * Format a JSON array meta value as a comma-separated list.
	 *
	 * @param int    $post_id Email log post ID.
	 * @param string $key     Meta key.
	 * @return string
	 */
	private function format_list_meta( int $post_id, string $key ): string {
		$value = $this->post_type->get_meta( $post_id, $key, array() );

		return is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : '';
	}
}
