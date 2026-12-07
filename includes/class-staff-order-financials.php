<?php
/**
 * Hosted payment links and order financial history in WordPress admin.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Order_Financials {
	public static function show( array $order, array $base ): void {
		$methods = [
			'pay_on_pickup'   => __( 'Pay on pickup', 'rentalbench' ),
			'deposit_payment' => __( 'Deposit payment', 'rentalbench' ),
			'full_payment'    => __( 'Full payment', 'rentalbench' ),
		];
		$statuses = [
			'not_required'       => __( 'Not required', 'rentalbench' ),
			'pending'            => __( 'Pending', 'rentalbench' ),
			'processing'         => __( 'Processing', 'rentalbench' ),
			'paid'               => __( 'Paid', 'rentalbench' ),
			'failed'             => __( 'Failed', 'rentalbench' ),
			'expired'            => __( 'Expired', 'rentalbench' ),
			'refunded'           => __( 'Refunded', 'rentalbench' ),
			'partially_refunded' => __( 'Partially refunded', 'rentalbench' ),
			'succeeded'          => __( 'Succeeded', 'rentalbench' ),
		];
		?>
		<h3><?php esc_html_e( 'Payments', 'rentalbench' ); ?></h3>
		<p><?php echo esc_html( implode( ' · ', array_filter( [ $methods[ $order['payment_method'] ?? '' ] ?? '', $statuses[ $order['payment_status'] ?? '' ] ?? '' ] ) ) ); ?></p>
		<?php if ( 'active' === ( $order['recording_status'] ?? 'active' ) && in_array( $order['status'], [ 'requested', 'reserved', 'approved', 'checked_out' ], true ) && 'paid' !== ( $order['payment_status'] ?? '' ) ) : ?>
			<p><a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'payment' ] ) ); ?>"><?php esc_html_e( 'Collect online payment', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<?php if ( ! empty( $order['payments'] ) ) : ?>
			<ul class="ul-disc">
				<?php foreach ( $order['payments'] as $entry ) : ?>
					<?php $paid = strtotime( $entry['paid_at'] ?? '' ); ?>
					<li><?php echo esc_html( implode( ' · ', array_filter( [
						$methods[ $entry['payment_method'] ] ?? '',
						self::amount( $entry['amount_cents'], $entry['currency'] ),
						$statuses[ $entry['status'] ] ?? $entry['status'],
						false === $paid ? '' : wp_date( get_option( 'date_format' ), $paid ),
					] ) ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( ! empty( $order['refunds'] ) ) : ?>
			<h4><?php esc_html_e( 'Deposit refunds', 'rentalbench' ); ?></h4>
			<ul class="ul-disc">
				<?php foreach ( $order['refunds'] as $refund ) : ?>
					<li>
						<?php echo esc_html( self::amount( $refund['amount_cents'], $refund['currency'] ) . ' · ' . ( $statuses[ $refund['status'] ] ?? $refund['status'] ) ); ?>
						<?php if ( ! empty( $refund['retained_deposit_amount_cents'] ) ) : ?>
							<p>
								<?php
								/* translators: %s is the amount and currency of the retained deposit. */
								echo esc_html( sprintf( __( 'Retained deposit: %s', 'rentalbench' ), self::amount( $refund['retained_deposit_amount_cents'], $refund['currency'] ) ) );
								?>
							</p>
						<?php endif; ?>
						<?php if ( ! empty( $refund['reason'] ) ) : ?>
							<p><?php echo esc_html( $refund['reason'] ); ?></p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	public static function payment( array $location, array $order, Api $api, string $token, Credential_Store $credentials ): void {
		$base = [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order['id'] ];
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to order', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Collect online payment', 'rentalbench' ); ?></h2>
		<p><?php echo esc_html( $order['customer_name'] ); ?></p>
		<?php
		$options = $api->staff( 'GET', self::path( $location['id'], $order['id'] ), [], $token );
		$slot    = self::slot( $location['id'], $order['id'] );
		$url     = Payment_Settings::hosted_url( $credentials->read( $slot ) );
		$credentials->forget( $slot );
		if ( is_wp_error( $options ) ) {
			( new Staff_Screen() )->notice( $options->get_error_message() );
			return;
		}
		if ( empty( $options['offers'] ) ) {
			$reasons = [
				'order_unavailable'   => __( 'This order is no longer available for online payment.', 'rentalbench' ),
				'account_unavailable' => __( 'Set up online payments in RentalBench to collect payment for this order.', 'rentalbench' ),
				'payment_in_progress' => __( 'An online payment is already in progress. Check the order again after it completes or expires.', 'rentalbench' ),
			];
			?>
			<p><?php echo esc_html( $reasons[ $options['reason'] ?? '' ] ?? __( 'There is no amount to collect online for this order.', 'rentalbench' ) ); ?></p>
			<?php
			return;
		}
		if ( '' !== $url ) {
			?>
			<p>
				<label for="rb-staff-payment-link"><?php esc_html_e( 'Customer payment link', 'rentalbench' ); ?></label><br>
				<input id="rb-staff-payment-link" class="large-text" type="url" readonly value="<?php echo esc_attr( $url ); ?>">
			</p>
			<p class="description"><?php esc_html_e( 'Copy this link and share it with the customer. RentalBench updates the order after the payment provider confirms payment.', 'rentalbench' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( $url, [ 'https' ] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Stripe Checkout', 'rentalbench' ); ?></a></p>
			<?php
			return;
		}
		$labels = [
			'deposit_payment' => [ __( 'Refundable deposit', 'rentalbench' ), __( 'Get deposit link', 'rentalbench' ) ],
			'full_payment'    => [ __( 'Full payment', 'rentalbench' ), __( 'Get full payment link', 'rentalbench' ) ],
		];
		foreach ( $options['offers'] as $offer ) {
			$method = $offer['payment_method'];
			if ( ! isset( $labels[ $method ] ) ) {
				continue;
			}
			?>
			<h3><?php echo esc_html( $labels[ $method ][0] ); ?></h3>
			<p><?php echo esc_html( self::amount( $offer['amount_cents'], $options['currency'] ) ); ?></p>
			<?php
			Staff::form_open( 'order_payment', $base + [
				'payment_method' => $method,
				'amount_cents'   => $offer['amount_cents'],
				'currency'       => $options['currency'],
			] );
			submit_button( $labels[ $method ][1], 'secondary' );
			?>
			</form>
			<?php
		}
	}

	public static function submit( Api $api, string $token, array $input, Credential_Store $credentials ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$order    = Staff::uuid( $input['order'] ?? null );
		$review   = [
			'payment_method' => Staff::field( $input, 'payment_method' ),
			'amount_cents'   => Staff::field( $input, 'amount_cents' ),
			'currency'       => Staff::field( $input, 'currency' ),
		];
		$page = [ 'view' => 'orders', 'location' => $location, 'order' => $order, 'step' => 'payment' ];
		if ( '' === $token || '' === $location || '' === $order || ! in_array( $review['payment_method'], [ 'deposit_payment', 'full_payment' ], true ) ||
			! preg_match( '/\A[1-9][0-9]{0,15}\z/', $review['amount_cents'] ) || ! preg_match( '/\A[A-Za-z]{3}\z/', $review['currency'] ) ) {
			return [ __( 'Open the order and review the current payment amount.', 'rentalbench' ), $page ];
		}
		$result = $api->staff( 'POST', self::path( $location, $order ), [ 'order_payment' => $review ], $token, 40 );
		if ( is_wp_error( $result ) ) {
			if ( 'rentalbench_unavailable' === $result->get_error_code() ) {
				return [ __( 'WordPress could not confirm the payment link. Review the current options and retry the same payment method.', 'rentalbench' ), $page ];
			}
			return [ $result, $page ];
		}
		$url = Payment_Settings::hosted_url( $result['checkout_url'] ?? '' );
		if ( '' === $url || ! $credentials->write( self::slot( $location, $order ), $url, MINUTE_IN_SECONDS ) ) {
			return [ __( 'WordPress could not display the payment link. Open the order in RentalBench to review the request.', 'rentalbench' ), $page ];
		}
		return [ __( 'Payment link ready.', 'rentalbench' ), $page ];
	}

	private static function path( string $location, string $order ): string {
		return '/locations/' . $location . '/orders/' . $order . '/payments';
	}

	private static function slot( string $location, string $order ): string {
		return 'order_payment:' . $location . ':' . $order;
	}

	private static function amount( mixed $cents, string $currency ): string {
		return number_format_i18n( (float) $cents / 100, 2 ) . ' ' . strtoupper( $currency );
	}
}
