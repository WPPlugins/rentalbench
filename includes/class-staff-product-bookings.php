<?php
/**
 * Location-scoped booking schedule for physical rental units.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Product_Bookings {
	public static function show( array $base, string $product, Api $api, string $token ): void {
		$views  = Staff_Period::views( [ 'week', 'month', 'year' ] );
		$period = Staff_Period::request( $views, '', 'booking' );
		$path   = '/locations/' . $base['location'] . '/products/' . $base['record'] . '/bookings';
		$data   = $api->staff( 'GET', $path, $period, $token );
		if ( ! is_wp_error( $data ) ) {
			$period['date'] = $data['period']['anchor_date'];
		}
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to product', 'rentalbench' ); ?></a></p>
		<h2><?php echo esc_html( $product ); ?></h2>
		<h3 id="rentalbench-product-bookings"><?php esc_html_e( 'Bookings', 'rentalbench' ); ?></h3>
		<?php
		Staff_Period::form( $base + [ 'step' => 'bookings' ], $views, $period, __( 'Show bookings', 'rentalbench' ), 'booking' );
		if ( is_wp_error( $data ) ) {
			( new Staff_Screen() )->notice( $data->get_error_message() );
			return;
		}
		?>
		<p><?php echo esc_html( Staff_Period::label( $data['period']['starts_on'], $data['period']['ends_on'] ) ); ?></p>
		<?php if ( empty( $data['items'] ) ) : ?>
			<p><?php esc_html_e( 'This product has no active rental units at this location.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<?php self::schedule( $base['location'], $data ); ?>
		<?php endif; ?>
		<?php
	}

	private static function schedule( string $location, array $data ): void {
		$bookings = [];
		foreach ( $data['bookings'] as $booking ) {
			$bookings[ $booking['item_id'] ][] = $booking;
		}
		?>
		<table class="widefat striped rentalbench-booking-table" aria-labelledby="rentalbench-product-bookings">
			<thead><tr><th scope="col"><?php esc_html_e( 'Rental unit', 'rentalbench' ); ?></th><th scope="col"><?php esc_html_e( 'Orders in this period', 'rentalbench' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $data['items'] as $item ) : ?>
					<tr>
						<th scope="row">
							<strong><?php echo esc_html( $item['sku'] ); ?></strong>
							<?php if ( ! empty( $item['variant_label'] ) ) : ?>
								<br><?php echo esc_html( $item['variant_label'] ); ?>
							<?php endif; ?>
						</th>
						<td>
							<?php if ( empty( $bookings[ $item['id'] ] ) ) : ?>
								<?php esc_html_e( 'No bookings', 'rentalbench' ); ?>
							<?php else : ?>
								<ul>
									<?php foreach ( $bookings[ $item['id'] ] as $booking ) : ?>
										<li>
											<a href="<?php echo esc_url( Staff::url( [ 'view' => 'orders', 'location' => $location, 'order' => $booking['order_id'] ] ) ); ?>"><?php echo esc_html( $booking['customer_name'] ); ?></a><br>
											<?php echo esc_html( Staff_Period::label( $booking['starts_on'], $booking['ends_on'] ) ); ?>
											<?php $status = Staff_Screen::status( $booking['display_status'] ?? $booking['status'] ); ?>
											<?php if ( '' !== $status ) : ?>
												<br><?php echo esc_html( $status ); ?>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
