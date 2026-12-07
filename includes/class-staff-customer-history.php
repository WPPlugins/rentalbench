<?php
/**
 * Order and document history for a location-scoped customer profile.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Customer_History {
	private const PER_PAGE = 10;

	public static function show( array $location, array $base, array $orders, array $documents ): void {
		$by_order = [];
		foreach ( $documents as $document ) {
			$by_order[ $document['order_id'] ][] = $document;
		}
		$groups = array_values( array_filter( $orders, static fn ( array $order ): bool => isset( $by_order[ $order['id'] ] ) ) );
		$orders_total    = self::page_count( $orders );
		$documents_total = self::page_count( $groups );
		$order_page      = self::page( 'orders_page', $orders_total );
		$document_page   = self::page( 'documents_page', $documents_total );
		?>
		<h3 id="rentalbench-customer-orders"><?php esc_html_e( 'Orders at this location', 'rentalbench' ); ?></h3>
		<?php
		( new Staff_Screen() )->order_table( $location, array_slice( $orders, ( $order_page - 1 ) * self::PER_PAGE, self::PER_PAGE ), customer_history: true );
		self::navigation( $base + [ 'documents_page' => $document_page ], 'orders_page', $order_page, $orders_total, 'rentalbench-customer-orders', __( 'Order history pages', 'rentalbench' ) );
		?>
		<h3 id="rentalbench-customer-documents"><?php esc_html_e( 'Documents by order', 'rentalbench' ); ?></h3>
		<?php if ( ! $groups ) : ?>
			<p><?php esc_html_e( 'No order documents for this customer at this location.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<ul class="rentalbench-staff-feed">
				<?php foreach ( array_slice( $groups, ( $document_page - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $order ) : ?>
					<?php $target = [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order['id'] ]; ?>
					<li>
						<h4><a href="<?php echo esc_url( Staff::url( $target ) ); ?>"><?php echo esc_html( Staff_Screen::order_period( $order, $location ) ?: __( 'Open order', 'rentalbench' ) ); ?></a></h4>
						<?php Staff_Order_Documents::links( $target, $by_order[ $order['id'] ] ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
		self::navigation( $base + [ 'orders_page' => $order_page ], 'documents_page', $document_page, $documents_total, 'rentalbench-customer-documents', __( 'Document history pages', 'rentalbench' ) );
	}

	private static function page_count( array $records ): int {
		return max( 1, (int) ceil( count( $records ) / self::PER_PAGE ) );
	}

	private static function page( string $name, int $total ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only customer history pagination.
		$value = is_string( $_GET[ $name ] ?? null ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
		return min( $total, Staff::page_number( $value ) );
	}

	private static function navigation( array $base, string $key, int $current, int $total, string $anchor, string $label ): void {
		if ( 1 === $total ) {
			return;
		}
		?>
		<nav class="rentalbench-staff-actions" aria-label="<?php echo esc_attr( $label ); ?>">
			<?php if ( $current > 1 ) : ?>
				<a class="button" href="<?php echo esc_url( Staff::url( $base + [ $key => $current - 1 ] ) . '#' . $anchor ); ?>"><?php esc_html_e( 'Previous page', 'rentalbench' ); ?></a>
			<?php endif; ?>
			<span><?php
				/* translators: 1: current page number, 2: total page count. */
				echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'rentalbench' ), number_format_i18n( $current ), number_format_i18n( $total ) ) );
			?></span>
			<?php if ( $current < $total ) : ?>
				<a class="button" href="<?php echo esc_url( Staff::url( $base + [ $key => $current + 1 ] ) . '#' . $anchor ); ?>"><?php esc_html_e( 'Next page', 'rentalbench' ); ?></a>
			<?php endif; ?>
		</nav>
		<?php
	}
}
