<?php
/**
 * Period controls shared by staff reporting and booking screens.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Period {
	public static function views( array $keys ): array {
		return array_intersect_key(
			[ 'day' => __( 'Day', 'rentalbench' ), 'week' => __( 'Week', 'rentalbench' ), 'month' => __( 'Month', 'rentalbench' ), 'year' => __( 'Year', 'rentalbench' ) ],
			array_fill_keys( $keys, true )
		);
	}

	public static function request( array $views, string $default_date, string $prefix = 'period' ): array {
		$view_key = $prefix . '_view';
		$date_key = $prefix . '_date';
		// These parameters only filter the read-only period.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$view = is_string( $_GET[ $view_key ] ?? null ) ? sanitize_key( wp_unslash( $_GET[ $view_key ] ) ) : '';
		$date = is_string( $_GET[ $date_key ] ?? null ) ? sanitize_text_field( wp_unslash( $_GET[ $date_key ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$parsed = preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date ) ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $date ) : false;
		return [
			'view' => isset( $views[ $view ] ) ? $view : 'week',
			'date' => $parsed && $date === $parsed->format( 'Y-m-d' ) ? $date : $default_date,
		];
	}

	public static function timezone( array $location ): \DateTimeZone {
		try {
			return new \DateTimeZone( $location['time_zone_identifier'] ?? $location['time_zone'] ?? 'UTC' );
		} catch ( \Exception ) {
			return wp_timezone();
		}
	}

	public static function label( string $start, string $end ): string {
		$timezone = new \DateTimeZone( 'UTC' );
		$format   = get_option( 'date_format' );
		$first    = wp_date( $format, ( new \DateTimeImmutable( $start, $timezone ) )->getTimestamp(), $timezone );
		if ( $start === $end ) {
			return $first;
		}
		$last = wp_date( $format, ( new \DateTimeImmutable( $end, $timezone ) )->getTimestamp(), $timezone );
		/* translators: 1: first date, 2: last date. */
		return sprintf( __( '%1$s to %2$s', 'rentalbench' ), $first, $last );
	}

	public static function form( array $base, array $views, array $period, string $button, string $prefix = 'period', array $statuses = [], string $status = '' ): void {
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="rentalbench-staff-actions rentalbench-period-filters">
			<?php foreach ( [ 'page' => Staff::PAGE ] + $base as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<label>
				<?php esc_html_e( 'Period', 'rentalbench' ); ?>
				<select name="<?php echo esc_attr( $prefix . '_view' ); ?>">
					<?php foreach ( $views as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $period['view'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<?php esc_html_e( 'Date in period', 'rentalbench' ); ?>
				<input type="date" name="<?php echo esc_attr( $prefix . '_date' ); ?>" value="<?php echo esc_attr( $period['date'] ); ?>">
			</label>
			<?php if ( $statuses ) : ?>
				<label>
					<?php esc_html_e( 'Order status', 'rentalbench' ); ?>
					<select name="order_status">
						<option value=""><?php esc_html_e( 'All statuses', 'rentalbench' ); ?></option>
						<?php foreach ( $statuses as $value ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( Staff_Screen::status( $value ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<?php submit_button( $button, 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}
}
