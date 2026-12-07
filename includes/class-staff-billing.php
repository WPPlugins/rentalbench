<?php
/**
 * Workspace subscription and hosted billing actions.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Billing {
	public static function handles( string $step ): bool {
		return in_array( $step, [ 'billing', 'billing-profile', 'billing-plans', 'billing-handoff', 'billing-close' ], true );
	}

	public static function show( Api $api, string $token, array $page, string $step, string $entry, Credential_Store $credentials ): void {
		$page['step'] = 'billing';
		if ( 'billing-handoff' === $step ) {
			self::handoff( $page, $entry, $token, $credentials );
			return;
		}

		$data = $api->staff( 'GET', '/billing', [], $token, 40 );
		if ( is_wp_error( $data ) ) {
			( new Staff_Screen() )->notice( $data->get_error_message() );
			return;
		}

		if ( 'billing-profile' === $step ) {
			Staff_Billing_Profile::show( $page, $data['billing_profile'] ?? [] );
		} elseif ( 'billing-plans' === $step ) {
			Staff_Billing_Plans::show( $page, $data );
		} else {
			self::overview( $page, $data );
		}
	}

	private static function overview( array $page, array $data ): void {
		$access = $data['access'];
		$subscription = $data['subscription'];
		$profile = $data['billing_profile'] ?? [];
		$plan = $data['effective_plan']['name'] ?? '';
		$trial = 'trialing' === $subscription['subscription_status'];
		$end = $trial ? $subscription['subscription_trial_ends_at'] : $subscription['subscription_current_period_end'];
		?>
		<h3><?php esc_html_e( 'Subscription', 'rentalbench' ); ?></h3>
		<dl class="rentalbench-domain-details">
			<?php if ( '' !== $plan && empty( $access['blocked'] ) ) : ?>
				<dt><?php esc_html_e( 'Current plan', 'rentalbench' ); ?></dt>
				<dd><?php echo esc_html( $plan ); ?></dd>
			<?php endif; ?>
			<dt><?php esc_html_e( 'Status', 'rentalbench' ); ?></dt>
			<dd><?php echo esc_html( self::status( (string) $subscription['subscription_status'] ) ); ?></dd>
			<?php if ( in_array( $subscription['subscription_interval'] ?? '', [ 'monthly', 'yearly' ], true ) ) : ?>
				<dt><?php esc_html_e( 'Billing interval', 'rentalbench' ); ?></dt>
				<dd><?php echo esc_html( 'monthly' === $subscription['subscription_interval'] ? __( 'Monthly', 'rentalbench' ) : __( 'Yearly', 'rentalbench' ) ); ?></dd>
			<?php endif; ?>
			<?php if ( $end ) : ?>
				<dt><?php echo esc_html( $trial ? __( 'Trial end', 'rentalbench' ) : __( 'Billing period end', 'rentalbench' ) ); ?></dt>
				<dd><?php echo esc_html( self::date( $end ) ); ?></dd>
			<?php endif; ?>
		</dl>
		<?php if ( ! empty( $access['blocked'] ) ) : ?>
			<p><?php esc_html_e( 'Orders and other staff operations are paused until workspace billing is active.', 'rentalbench' ); ?></p>
		<?php endif; ?>
		<?php if ( ! empty( $access['recoverable_subscription'] ) ) : ?>
			<?php self::portal_button( $page, ! empty( $access['blocked'] ) ); ?>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( Staff::url( array_replace( $page, [ 'step' => 'billing-plans' ] ) ) ); ?>"><?php esc_html_e( 'Compare plans', 'rentalbench' ); ?></a></p>

		<h4><?php esc_html_e( 'Billing details', 'rentalbench' ); ?></h4>
		<?php Staff_Billing_Profile::status( $profile ); ?>
		<p><a href="<?php echo esc_url( Staff::url( array_replace( $page, [ 'step' => 'billing-profile' ] ) ) ); ?>"><?php esc_html_e( 'Edit billing details', 'rentalbench' ); ?></a></p>

		<?php self::invoices( $data['invoices'] ?? [] ); ?>

		<h4><?php esc_html_e( 'Storefront payment account', 'rentalbench' ); ?></h4>
		<p><?php echo esc_html( ! empty( $data['payment_account']['ready'] ) ? __( 'Ready to accept payments.', 'rentalbench' ) : __( 'Bank account setup is required to accept online payments.', 'rentalbench' ) ); ?></p>
		<?php if ( empty( $access['blocked'] ) ) : ?>
			<p><a href="<?php echo esc_url( Staff::url( Staff_Payment_Account::page() ) ); ?>"><?php esc_html_e( 'Manage storefront payments', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( Staff::url( array_replace( $page, [ 'step' => 'billing-close' ] ) ) ); ?>"><?php esc_html_e( 'Review workspace deletion', 'rentalbench' ); ?></a></p>
		<?php
	}

	public static function portal_button( array $page, bool $blocked ): void {
		Staff::form_open( 'workspace_action', $page + [ 'operation' => 'billing-portal' ] );
		?>
		<p><button class="button button-primary" type="submit"><?php echo esc_html( $blocked ? __( 'Update payment in Stripe', 'rentalbench' ) : __( 'Manage subscription in Stripe', 'rentalbench' ) ); ?></button></p>
		</form>
		<?php
	}

	private static function invoices( array $invoices ): void {
		?>
		<h4><?php esc_html_e( 'Recent invoices', 'rentalbench' ); ?></h4>
		<?php if ( ! $invoices ) : ?>
			<p><?php esc_html_e( 'No invoices to display.', 'rentalbench' ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<ul class="rentalbench-staff-feed">
			<?php foreach ( $invoices as $invoice ) : ?>
				<li>
					<strong><?php echo esc_html( $invoice['number'] ?? self::date( $invoice['created_at'] ?? '' ) ); ?></strong>
					<p><?php echo esc_html( implode( ' · ', array_filter( [
						self::status( $invoice['status'] ?? '' ),
						self::date( $invoice['created_at'] ?? '' ),
						self::money( (float) $invoice['total'], $invoice['currency'] ?? '' ),
					] ) ) ); ?></p>
					<?php $url = Payment_Settings::hosted_url( $invoice['hosted_invoice_url'] ?? null, 'invoice.stripe.com' ); ?>
					<?php if ( '' !== $url ) : ?>
						<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open invoice', 'rentalbench' ); ?></a>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private static function handoff( array $page, string $id, string $token, Credential_Store $credentials ): void {
		Staff_Workspace::back( $page, __( 'Back to billing', 'rentalbench' ) );
		$url = '' === $id ? '' : $credentials->read( self::slot( $id, $token ) );
		if ( '' === $url ) {
			( new Staff_Screen() )->notice( __( 'The Stripe link expired. Request a new link from Billing.', 'rentalbench' ) );
			return;
		}
		?>
		<h3><?php esc_html_e( 'Continue in Stripe', 'rentalbench' ); ?></h3>
		<p><?php esc_html_e( 'Stripe handles payment and subscription changes, then returns you to this billing page.', 'rentalbench' ); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url( $url, [ 'https' ] ); ?>" referrerpolicy="no-referrer"><?php esc_html_e( 'Open Stripe', 'rentalbench' ); ?></a></p>
		<?php
	}

	public static function submit( Api $api, string $token, array $page, string $operation, array $input, Credential_Store $credentials ): array {
		$page['step'] = 'billing';
		if ( '' === $token ) {
			return [ __( 'Connect to RentalBench before changing billing.', 'rentalbench' ), $page ];
		}
		if ( 'billing-profile' === $operation ) {
			return Staff_Billing_Profile::submit( $api, $token, $page, $input );
		}

		$portal = 'billing-portal' === $operation;
		$data = [ 'return_url' => Staff::url( $page ) ];
		$error_page = $page;
		if ( ! $portal ) {
			$error_page['step'] = 'billing-plans';
			$lookup = Staff::field( $input, 'lookup_key' );
			$amount = Staff::field( $input, 'expected_amount_cents' );
			$offer = Staff::field( $input, 'expected_introductory_offer' );
			if ( ! preg_match( '/\A[a-z0-9_]{1,80}\z/', $lookup ) || ! preg_match( '/\A[1-9][0-9]{0,8}\z/', $amount ) || ! in_array( $offer, [ '0', '1' ], true ) ) {
				return [ __( 'Review an available plan before opening checkout.', 'rentalbench' ), $error_page ];
			}
			$data += [ 'lookup_key' => $lookup, 'expected_amount_cents' => (int) $amount, 'expected_introductory_offer' => '1' === $offer ];
		}
		$result = $api->staff( 'POST', $portal ? '/billing/portal_links' : '/billing/checkout_links', $data, $token, 40 );
		if ( is_wp_error( $result ) ) {
			return [ $result, $error_page ];
		}
		$url = Payment_Settings::hosted_url( $result['url'] ?? null, $portal ? 'billing.stripe.com' : 'checkout.stripe.com' );
		$id = wp_generate_uuid4();
		if ( '' === $url || ! $credentials->write( self::slot( $id, $token ), $url, 5 * MINUTE_IN_SECONDS ) ) {
			return [ __( 'WordPress could not open the billing link. Try again from Billing.', 'rentalbench' ), $error_page ];
		}
		return [ '', array_replace( $page, [ 'step' => 'billing-handoff', 'entry' => $id ] ) ];
	}

	private static function slot( string $id, string $token ): string {
		return 'billing_handoff:' . hash( 'sha256', $token ) . ':' . $id;
	}

	public static function money( float $amount, string $currency ): string {
		return number_format_i18n( $amount, 2 ) . ' ' . strtoupper( $currency );
	}

	private static function date( string $value ): string {
		$timestamp = strtotime( $value );
		return false === $timestamp ? '' : wp_date( get_option( 'date_format' ), $timestamp );
	}

	private static function status( string $value ): string {
		return match ( $value ) {
			'not_started' => __( 'Not started', 'rentalbench' ),
			'trialing' => __( 'Trial', 'rentalbench' ),
			'active' => __( 'Active', 'rentalbench' ),
			'past_due', 'unpaid' => __( 'Payment overdue', 'rentalbench' ),
			'canceled' => __( 'Canceled', 'rentalbench' ),
			'incomplete_expired' => __( 'Expired', 'rentalbench' ),
			'paid' => __( 'Paid', 'rentalbench' ),
			'open' => __( 'Open', 'rentalbench' ),
			'draft' => __( 'Draft', 'rentalbench' ),
			'void' => __( 'Voided', 'rentalbench' ),
			'uncollectible' => __( 'Uncollectible', 'rentalbench' ),
			'paused' => __( 'Paused', 'rentalbench' ),
			default => __( 'Pending', 'rentalbench' ),
		};
	}
}
