<?php
/**
 * Workspace payment account and Stripe Connect handoffs.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff_Payment_Account {
	public const CALLBACK = 'rentalbench_staff_payment_account_return';

	public static function show( Api $api, string $token, array $page ): void {
		$data = $api->staff( 'GET', '/organization', [], $token );
		if ( is_wp_error( $data ) ) {
			( new Staff_Screen() )->notice( $data->get_error_message() );
			return;
		}

		$account = $data['payment_account'];
		$connected = ! empty( $account['connected'] );
		$ready = ! empty( $account['ready'] );
		$updated = strtotime( $account['last_synced_at'] ?? '' );
		?>
		<h3><?php esc_html_e( 'Storefront payment account', 'rentalbench' ); ?></h3>
		<?php if ( $connected ) : ?>
			<dl class="rentalbench-domain-details">
				<dt><?php esc_html_e( 'Status', 'rentalbench' ); ?></dt>
				<dd><?php echo esc_html( self::status( $account ) ); ?></dd>
				<dt><?php esc_html_e( 'Card payments', 'rentalbench' ); ?></dt>
				<dd><?php echo esc_html( self::availability( $account['charges_enabled'] ) ); ?></dd>
				<dt><?php esc_html_e( 'Payouts', 'rentalbench' ); ?></dt>
				<dd><?php echo esc_html( self::availability( $account['payouts_enabled'] ) ); ?></dd>
				<?php if ( false !== $updated ) : ?>
					<dt><?php esc_html_e( 'Last checked', 'rentalbench' ); ?></dt>
					<dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $updated ) ); ?></dd>
				<?php endif; ?>
			</dl>
		<?php endif; ?>
		<?php if ( ! $ready ) : ?>
			<p><?php esc_html_e( 'Stripe collects your business and bank details. RentalBench offers online storefront payments once the account is ready.', 'rentalbench' ); ?></p>
		<?php endif; ?>
		<div class="rentalbench-staff-actions">
			<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'payment-account-open' ] ); ?>
				<button class="button button-primary" type="submit"><?php echo esc_html( self::button_label( $connected, $ready ) ); ?></button>
			</form>
			<?php if ( $connected ) : ?>
				<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'payment-account-sync' ] ); ?>
					<button class="button" type="submit"><?php esc_html_e( 'Refresh status', 'rentalbench' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php self::default_payment( $page, $data['default_storefront_payment_method'] ); ?>
		<?php
	}

	private static function default_payment( array $page, string $selected ): void {
		?>
		<h3><?php esc_html_e( 'Default storefront collection', 'rentalbench' ); ?></h3>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'payment-default' ] ); ?>
		<p>
			<label for="rb-payment-default"><?php esc_html_e( 'Default payment method', 'rentalbench' ); ?></label><br>
			<select id="rb-payment-default" name="payment_method" required>
				<?php foreach ( self::methods() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $selected, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php submit_button( __( 'Save payment default', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function methods(): array {
		return [
			'pay_on_pickup'   => __( 'Pay on pickup', 'rentalbench' ),
			'deposit_payment' => __( 'Online deposit', 'rentalbench' ),
			'full_payment'    => __( 'Full payment online', 'rentalbench' ),
		];
	}

	private static function status( array $account ): string {
		if ( ! empty( $account['ready'] ) ) {
			return __( 'Ready to accept payments', 'rentalbench' );
		}
		if ( ! empty( $account['details_submitted'] ) && empty( $account['action_required'] ) ) {
			return __( 'Awaiting Stripe confirmation', 'rentalbench' );
		}
		return __( 'Setup or verification required', 'rentalbench' );
	}

	private static function availability( mixed $enabled ): string {
		return $enabled ? __( 'Enabled', 'rentalbench' ) : __( 'Unavailable', 'rentalbench' );
	}

	private static function button_label( bool $connected, bool $ready ): string {
		return match ( true ) {
			$ready => __( 'Open Stripe Dashboard', 'rentalbench' ),
			$connected => __( 'Continue Stripe setup', 'rentalbench' ),
			default => __( 'Set up Stripe', 'rentalbench' ),
		};
	}

	public static function submit( Api $api, string $token, array $page, string $operation, array $input ): array {
		$page['step'] = 'payments';
		if ( '' === $token ) {
			return [ __( 'Connect to RentalBench before managing the payment account.', 'rentalbench' ), $page ];
		}

		$result = match ( $operation ) {
			'payment-account-open' => self::open( $api, $token ),
			'payment-account-sync' => self::sync( $api, $token ),
			'payment-default' => self::save_default( $api, $token, Staff::field( $input, 'payment_method' ) ),
		};
		return [ $result, $page ];
	}

	private static function save_default( Api $api, string $token, string $method ): string|WP_Error {
		if ( ! array_key_exists( $method, self::methods() ) ) {
			return __( 'Choose an available payment method.', 'rentalbench' );
		}
		$result = $api->staff( 'PATCH', '/organization', [ 'organization' => [ 'default_storefront_payment_method' => $method ] ], $token );
		return is_wp_error( $result ) ? $result : __( 'Default payment method saved.', 'rentalbench' );
	}

	public static function callback( Credential_Store $credentials ): void {
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		$token = $credentials->read( 'token' );
		if ( '' === $token ) {
			wp_safe_redirect( Staff::url( self::page() ), 303 );
			exit;
		}

		// The phase selects the specific nonce to check before calling RentalBench.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$phase = is_string( $_GET['phase'] ?? null ) ? sanitize_key( wp_unslash( $_GET['phase'] ) ) : '';
		if ( ! in_array( $phase, [ 'return', 'refresh' ], true ) ) {
			wp_die( esc_html__( 'Open the payment account from WordPress.', 'rentalbench' ), '', [ 'response' => 400 ] );
		}
		check_admin_referer( self::nonce_action( $token, $phase ) );

		$api = new Api();
		$result = 'refresh' === $phase ? self::open( $api, $token ) : self::sync( $api, $token );
		$credentials->write( 'notice', is_wp_error( $result ) ? $result->get_error_message() : $result, MINUTE_IN_SECONDS );
		wp_safe_redirect( Staff::url( self::page() ), 303 );
		exit;
	}

	private static function open( Api $api, string $token ): string|WP_Error {
		$data = $api->staff( 'POST', '/organization/payment_account_links', [
			'return_url'  => self::callback_url( $token, 'return' ),
			'refresh_url' => self::callback_url( $token, 'refresh' ),
		], $token, 40 );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$url = Payment_Settings::hosted_url( $data['url'] ?? '', 'connect.stripe.com' );
		if ( '' === $url ) {
			return __( 'WordPress could not open the Stripe link. Try again from the payment account.', 'rentalbench' );
		}

		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The URL is restricted to the Stripe Connect origin above.
		wp_redirect( $url, 303, 'RentalBench' );
		exit;
	}

	private static function sync( Api $api, string $token ): string|WP_Error {
		$result = $api->staff( 'POST', '/organization/payment_account_sync', [], $token, 40 );
		return is_wp_error( $result ) ? $result : __( 'Stripe payment account status updated.', 'rentalbench' );
	}

	private static function callback_url( string $token, string $phase ): string {
		return add_query_arg( [
			'action'   => self::CALLBACK,
			'phase'    => $phase,
			'_wpnonce' => wp_create_nonce( self::nonce_action( $token, $phase ) ),
		], admin_url( 'admin-post.php' ) );
	}

	private static function nonce_action( string $token, string $phase ): string {
		return self::CALLBACK . ':' . $phase . ':' . hash( 'sha256', $token );
	}

	public static function page(): array {
		return [ 'view' => 'workspace', 'step' => 'payments' ];
	}
}
