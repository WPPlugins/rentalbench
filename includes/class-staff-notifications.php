<?php
/**
 * Notifications for the connected staff member.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Notifications {
	public static function show( array $location, int $number, Api $api, string $token ): void {
		$base = [ 'view' => 'notifications', 'location' => $location['id'] ];
		$result = $api->staff( 'GET', '/notifications', [ 'offset' => ( $number - 1 ) * 25 ], $token );
		?>
		<h2><?php esc_html_e( 'Notifications', 'rentalbench' ); ?></h2>
		<?php
		if ( is_wp_error( $result ) ) {
			( new Staff_Screen() )->notice( $result->get_error_message() );
			return;
		}
		$count = (int) ( $result['unread_count'] ?? 0 );
		if ( $count > 0 ) {
			?>
			<p>
				<?php
				/* translators: %s is the number of unread notifications. */
				echo esc_html( sprintf( _n( '%s unread notification', '%s unread notifications', $count, 'rentalbench' ), number_format_i18n( $count ) ) );
				?>
			</p>
			<?php self::button( $base, 'all', '', $number, __( 'Mark all as read', 'rentalbench' ) ); ?>
			<?php
		}
		if ( empty( $result['notifications'] ) ) {
			?>
			<p><?php esc_html_e( 'No notifications on this page.', 'rentalbench' ); ?></p>
			<?php
		} else {
			?>
			<ol class="rentalbench-staff-feed">
				<?php foreach ( $result['notifications'] as $notification ) : ?>
					<li><?php self::entry( $base, $notification, $number ); ?></li>
				<?php endforeach; ?>
			</ol>
			<?php
		}
		Staff_Screen::pagination( $base, $number, ! empty( $result['pagination']['has_more'] ) );
	}

	private static function entry( array $base, array $notification, int $number ): void {
		$mention = 'mention' === $notification['kind'];
		$actor = $notification['actor']['name'] ?? '';
		$target = self::record_page( $notification );
		$unread = empty( $notification['read_at'] );
		?>
		<p>
			<strong><?php echo esc_html( $notification['target']['label'] ?? '' ); ?></strong>
			<?php if ( $unread ) : ?>
				<span class="description"><?php esc_html_e( 'Unread', 'rentalbench' ); ?></span>
			<?php endif; ?>
		</p>
		<p>
			<?php
			/* translators: %s is the staff member who created the notification. */
			echo esc_html( sprintf( $mention ? __( '%s mentioned you', 'rentalbench' ) : __( '%s assigned you to an order', 'rentalbench' ), $actor ) );
			?>
			<?php echo esc_html( ' · ' . ( $notification['location']['name'] ?? '' ) ); ?> ·
			<?php self::date( $notification['created_at'] ?? '' ); ?>
		</p>
		<?php if ( $mention ) : ?>
			<p class="rentalbench-staff-message"><?php echo esc_html( $notification['preview'] ?? '' ); ?></p>
		<?php endif; ?>
		<div class="rentalbench-staff-actions">
			<?php if ( $target && $unread ) : ?>
				<?php self::button( $base, 'open', $notification['id'], $number, __( 'Open record', 'rentalbench' ) ); ?>
			<?php elseif ( $target ) : ?>
				<a class="button" href="<?php echo esc_url( Staff::url( $target ) ); ?>"><?php esc_html_e( 'Open record', 'rentalbench' ); ?></a>
			<?php endif; ?>
			<?php if ( $unread ) : ?>
				<?php self::button( $base, 'read', $notification['id'], $number, __( 'Mark as read', 'rentalbench' ) ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function button( array $base, string $action, string $id, int $number, string $label ): void {
		Staff::form_open( 'notification', $base + [ 'operation' => $action, 'entry' => $id, 'preview_page' => $number ] );
		?>
		<button class="button" type="submit"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$id       = Staff::uuid( $input['entry'] ?? null );
		$action   = Staff::field( $input, 'operation' );
		$number   = Staff::page_number( Staff::field( $input, 'preview_page' ) );
		$base     = [ 'view' => 'notifications', 'location' => $location, 'preview_page' => $number ];
		if ( '' === $token || ! in_array( $action, [ 'all', 'open', 'read' ], true ) || ( 'all' !== $action && '' === $id ) ) {
			return [ __( 'Open Notifications to update a notification.', 'rentalbench' ), $base ];
		}
		$result = $api->staff( 'POST', 'all' === $action ? '/notification_readings' : '/notifications/' . $id . '/reading', [], $token );
		if ( is_wp_error( $result ) ) {
			return [ $result, $base ];
		}
		if ( 'open' === $action ) {
			return [ '', self::record_page( $result ) ?: $base ];
		}
		return [ 'all' === $action ? __( 'Notifications marked as read.', 'rentalbench' ) : __( 'Notification marked as read.', 'rentalbench' ), $base ];
	}

	private static function record_page( array $notification ): array {
		$location = Staff::uuid( $notification['location']['id'] ?? null );
		$id       = Staff::uuid( $notification['target']['id'] ?? null );
		$types    = [ 'Customer' => 'customers', 'Order' => 'orders', 'Product' => 'products' ];
		$view     = $types[ $notification['target']['type'] ?? '' ] ?? '';
		if ( '' === $location || '' === $id || '' === $view ) {
			return [];
		}
		$key  = 'orders' === $view ? 'order' : 'record';
		$base = [ 'view' => $view, 'location' => $location, $key => $id ];
		return 'mention' === $notification['kind'] ? $base + [ 'step' => 'comments' ] : $base;
	}

	public static function date( string $value, ?\DateTimeZone $zone = null ): void {
		$timestamp = strtotime( $value );
		if ( false !== $timestamp ) {
			?>
			<time datetime="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp, $zone ) ); ?></time>
			<?php
		}
	}

}
