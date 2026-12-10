<?php
/**
 * Staff screens: ticket meta box, list columns, status filter.
 *
 * @package FennimoreRepairs
 */

namespace FennimoreRepairs;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI. All writes go through Ticket::apply().
 */
final class Admin {

	const NONCE = 'frr_ticket_save';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes_' . Ticket::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . Ticket::POST_TYPE, array( __CLASS__, 'save' ), 20 );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_filter( 'manage_' . Ticket::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Ticket::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'status_filter' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Title field doubles as the public device description.
	 *
	 * @param string   $text Placeholder.
	 * @param \WP_Post $post Post.
	 */
	public static function title_placeholder( $text, $post ) {
		return Ticket::POST_TYPE === $post->post_type ? __( 'Device and fault, e.g. "Pixel 7: cracked screen" (customers see this)', 'fennimore-repairs' ) : $text;
	}

	/**
	 * Register the meta box.
	 */
	public static function add_meta_box(): void {
		add_meta_box( 'frr_ticket', __( 'Ticket', 'fennimore-repairs' ), array( __CLASS__, 'render' ), Ticket::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Render the meta box.
	 *
	 * @param \WP_Post $post Ticket.
	 */
	public static function render( \WP_Post $post ): void {
		$code    = Ticket::code( $post->ID );
		$current = Ticket::status( $post->ID );
		$labels  = Status::labels();
		$has_ph  = (bool) get_post_meta( $post->ID, Ticket::META_PHONE, true );
		wp_nonce_field( self::NONCE, '_frr_nonce' );
		?>
		<p style="font:600 1.6em/1.2 monospace;margin:.25em 0 1em">
			<?php echo $code ? esc_html( $code ) : esc_html__( 'Code is created when you first save.', 'fennimore-repairs' ); ?>
		</p>
		<p>
			<label for="frr_customer"><strong><?php esc_html_e( 'Customer name (staff only)', 'fennimore-repairs' ); ?></strong></label><br>
			<input type="text" id="frr_customer" name="frr_customer" class="regular-text" value="<?php echo esc_attr( get_post_meta( $post->ID, Ticket::META_CUSTOMER, true ) ); ?>">
		</p>
		<p>
			<label for="frr_last4"><strong><?php esc_html_e( 'Last 4 digits of customer phone', 'fennimore-repairs' ); ?></strong></label><br>
			<input type="text" id="frr_last4" name="frr_last4" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" aria-describedby="frr_last4_help" style="width:6em">
			<span id="frr_last4_help" class="description">
				<?php echo $has_ph ? esc_html__( 'Set. Stored scrambled, so it cannot be shown. Type new digits only to replace it.', 'fennimore-repairs' ) : esc_html__( 'Not set yet. The customer needs this to check their repair online.', 'fennimore-repairs' ); ?>
			</span>
		</p>
		<p>
			<label for="frr_status"><strong><?php esc_html_e( 'Move to status', 'fennimore-repairs' ); ?></strong></label><br>
			<select id="frr_status" name="frr_status">
				<option value=""><?php echo esc_html( $current ? sprintf( /* translators: %s: status label. */ __( 'No change (now: %s)', 'fennimore-repairs' ), $labels[ $current ] ) : __( 'Choose…', 'fennimore-repairs' ) ); ?></option>
				<?php foreach ( $labels as $key => $label ) : ?>
					<?php if ( Status::can_transition( $current, $key ) ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endif; ?>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="frr_note"><strong><?php esc_html_e( 'Note for the customer (optional)', 'fennimore-repairs' ); ?></strong></label><br>
			<input type="text" id="frr_note" name="frr_note" class="large-text" maxlength="140" placeholder="<?php esc_attr_e( 'e.g. Screen ordered, due Thursday', 'fennimore-repairs' ); ?>">
		</p>
		<?php
		$history = array_reverse( Ticket::history( $post->ID ) );
		if ( $history ) {
			echo '<h4>' . esc_html__( 'History', 'fennimore-repairs' ) . '</h4><ol>';
			foreach ( $history as $entry ) {
				printf(
					'<li><strong>%s</strong> · %s%s</li>',
					esc_html( $labels[ $entry['status'] ] ?? $entry['status'] ),
					esc_html( wp_date( 'j M Y, H:i', $entry['time'] ) ),
					$entry['note'] ? ' · ' . esc_html( $entry['note'] ) : ''
				);
			}
			echo '</ol>';
		}
	}

	/**
	 * Save the meta box.
	 *
	 * @param int $post_id Ticket ID.
	 */
	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['_frr_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_frr_nonce'] ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$result = Ticket::apply(
			$post_id,
			array(
				'customer' => isset( $_POST['frr_customer'] ) ? sanitize_text_field( wp_unslash( $_POST['frr_customer'] ) ) : '',
				'last4'    => isset( $_POST['frr_last4'] ) ? sanitize_text_field( wp_unslash( $_POST['frr_last4'] ) ) : '',
				'status'   => isset( $_POST['frr_status'] ) ? sanitize_key( $_POST['frr_status'] ) : '',
				'note'     => isset( $_POST['frr_note'] ) ? sanitize_text_field( wp_unslash( $_POST['frr_note'] ) ) : '',
			)
		);
		if ( is_wp_error( $result ) ) {
			set_transient( 'frr_notice_' . get_current_user_id(), $result->get_error_message(), 60 );
		}
	}

	/**
	 * Show a save error in plain language.
	 */
	public static function notice(): void {
		$key     = 'frr_notice_' . get_current_user_id();
		$message = get_transient( $key );
		if ( $message ) {
			delete_transient( $key );
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/**
	 * List columns.
	 *
	 * @param array $columns Columns.
	 */
	public static function columns( array $columns ): array {
		return array(
			'cb'         => $columns['cb'],
			'title'      => __( 'Device', 'fennimore-repairs' ),
			'frr_code'   => __( 'Ticket', 'fennimore-repairs' ),
			'frr_status' => __( 'Status', 'fennimore-repairs' ),
			'date'       => $columns['date'],
		);
	}

	/**
	 * Column content.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Ticket ID.
	 */
	public static function column( string $column, int $post_id ): void {
		if ( 'frr_code' === $column ) {
			echo '<code>' . esc_html( Ticket::code( $post_id ) ) . '</code>';
		} elseif ( 'frr_status' === $column ) {
			echo esc_html( Status::labels()[ Ticket::status( $post_id ) ] ?? '—' );
		}
	}

	/**
	 * Status dropdown above the list.
	 *
	 * @param string $post_type Current post type.
	 */
	public static function status_filter( $post_type ): void {
		if ( Ticket::POST_TYPE !== $post_type ) {
			return;
		}
		$selected = isset( $_GET['frr_status'] ) ? sanitize_key( $_GET['frr_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		echo '<label class="screen-reader-text" for="frr_status_filter">' . esc_html__( 'Filter by status', 'fennimore-repairs' ) . '</label>';
		echo '<select name="frr_status" id="frr_status_filter"><option value="">' . esc_html__( 'All statuses', 'fennimore-repairs' ) . '</option>';
		foreach ( Status::labels() as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $selected, $key, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Apply the status filter.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function filter_query( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || Ticket::POST_TYPE !== $query->get( 'post_type' ) || empty( $_GET['frr_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$query->set( 'meta_key', Ticket::META_STATUS ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$query->set( 'meta_value', sanitize_key( $_GET['frr_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	}
}
