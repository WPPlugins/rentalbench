<?php
/**
 * DNS and registration for RentalBench webstore domains.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Webstore_Domains {
	public static function show( array $page, array $store, bool $allowed, string $step, string $id, Credential_Store $credentials ): void {
		$base = array_replace( $page, [ 'step' => 'webstore-domains' ] );
		Staff_Workspace::back( $page, __( 'Back to webstore', 'rentalbench' ) );
		$domain = array_column( $store['domains'] ?? [], null, 'id' )[ $id ] ?? [];
		if ( 'webstore-domain-retire' === $step && $domain && 'retired' !== $domain['status'] ) {
			self::retirement( $base, $domain );
			return;
		}
		if ( 'webstore-domain-review' === $step && $allowed && '' !== $id ) {
			self::review( $base, $id, $credentials );
			return;
		}
		?>
		<h3><?php esc_html_e( 'Webstore domains', 'rentalbench' ); ?></h3>
		<?php if ( ! $allowed ) : ?>
			<p><?php esc_html_e( 'Connecting, verifying, and registering domains requires Plus or Pro.', 'rentalbench' ); ?></p>
			<p><a href="<?php echo esc_url( Api::origin() . '/user/billing/plans' ); ?>"><?php esc_html_e( 'Compare plans in RentalBench', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<?php if ( ! empty( $store['domains'] ) ) : ?>
			<ul class="rentalbench-staff-feed">
				<?php foreach ( $store['domains'] as $domain ) : ?>
					<li><?php self::domain( $base, $domain, $store['domain_dns'] ?? [], $allowed ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><?php esc_html_e( 'No custom domains are connected.', 'rentalbench' ); ?></p>
		<?php endif; ?>
		<?php if ( $allowed ) : ?>
			<h4><?php esc_html_e( 'Connect a domain you own', 'rentalbench' ); ?></h4>
			<?php self::host_form( $base, 'domain-connect', __( 'Domain to connect', 'rentalbench' ), __( 'Add domain', 'rentalbench' ) ); ?>
			<h4><?php esc_html_e( 'Register a new domain', 'rentalbench' ); ?></h4>
			<?php self::host_form( $base, 'domain-quote', __( 'Domain to register', 'rentalbench' ), __( 'Check registration price', 'rentalbench' ) ); ?>
		<?php endif; ?>
		<?php if ( ! empty( $store['purchases'] ) ) : ?>
			<h4><?php esc_html_e( 'Recent registrations', 'rentalbench' ); ?></h4>
			<ul class="rentalbench-staff-feed">
				<?php foreach ( $store['purchases'] as $purchase ) : ?>
					<li>
						<strong><?php echo esc_html( $purchase['domain_name'] ); ?></strong>
						<p><?php echo esc_html( self::status( $purchase['status'] ) . ' · ' . self::money( $purchase['total_cents'], $purchase['currency'] ) ); ?></p>
						<?php if ( ! empty( $purchase['last_error'] ) ) : ?>
							<p><?php echo esc_html( $purchase['last_error'] ); ?></p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	private static function domain( array $page, array $domain, array $dns, bool $allowed ): void {
		$custom = 'custom' === $domain['kind'];
		$retired = 'retired' === $domain['status'];
		?>
		<strong><?php echo esc_html( $domain['hostname'] ); ?></strong>
		<p><?php echo esc_html( self::status( $domain['status'] ) ); ?> · <?php echo esc_html( $custom ? __( 'Connected domain', 'rentalbench' ) : __( 'Registered through RentalBench', 'rentalbench' ) ); ?></p>
		<?php if ( $custom && ! $retired && 'active' !== $domain['status'] ) : ?>
			<?php self::dns( $domain, $dns ); ?>
		<?php endif; ?>
		<?php if ( ! $retired && ! empty( $domain['last_error'] ) ) : ?>
			<p><?php echo esc_html( $domain['last_error'] ); ?></p>
		<?php endif; ?>
		<?php if ( ! $retired ) : ?>
			<div class="rentalbench-staff-actions">
				<?php if ( $allowed && $custom ) : ?>
					<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'domain-verify', 'entry' => $domain['id'] ] ); ?>
					<button class="button" type="submit"
						aria-label="<?php /* translators: %s is the domain hostname. */ echo esc_attr( sprintf( __( 'Verify DNS for %s', 'rentalbench' ), $domain['hostname'] ) ); ?>"><?php esc_html_e( 'Verify DNS', 'rentalbench' ); ?></button>
					</form>
				<?php endif; ?>
				<a href="<?php echo esc_url( Staff::url( array_replace( $page, [ 'step' => 'webstore-domain-retire', 'entry' => $domain['id'] ] ) ) ); ?>"><?php esc_html_e( 'Remove domain', 'rentalbench' ); ?></a>
			</div>
		<?php endif; ?>
		<?php
	}

	private static function dns( array $domain, array $dns ): void {
		?>
		<p><?php esc_html_e( 'Add the TXT record at your DNS provider, then point the domain to RentalBench.', 'rentalbench' ); ?></p>
		<dl class="rentalbench-domain-details">
			<dt><?php esc_html_e( 'TXT record name', 'rentalbench' ); ?></dt>
			<dd><code><?php echo esc_html( $domain['dns_txt_name'] ?? '' ); ?></code></dd>
			<dt><?php esc_html_e( 'TXT value', 'rentalbench' ); ?></dt>
			<dd><code><?php echo esc_html( $domain['verification_token'] ); ?></code></dd>
			<?php if ( ! empty( $dns['cname_target'] ) ) : ?>
				<dt><?php esc_html_e( 'CNAME target', 'rentalbench' ); ?></dt>
				<dd><code><?php echo esc_html( $dns['cname_target'] ); ?></code></dd>
			<?php endif; ?>
			<?php if ( ! empty( $dns['web_ipv4'] ) ) : ?>
				<dt><?php esc_html_e( 'A record target for a root domain', 'rentalbench' ); ?></dt>
				<dd><code><?php echo esc_html( $dns['web_ipv4'] ); ?></code></dd>
			<?php endif; ?>
		</dl>
		<?php
	}

	private static function retirement( array $page, array $domain ): void {
		Staff_Workspace::back( $page, __( 'Back to domains', 'rentalbench' ) );
		?>
		<h3><?php esc_html_e( 'Remove domain', 'rentalbench' ); ?></h3>
		<p>
			<?php
			/* translators: %s is the domain hostname. */
			echo esc_html( sprintf( __( '%s will stop serving the webstore and customer sessions on that domain will end.', 'rentalbench' ), $domain['hostname'] ) );
			?>
		</p>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'domain-retire', 'entry' => $domain['id'] ] ); ?>
		<?php submit_button( __( 'Remove domain', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function host_form( array $page, string $operation, string $label, string $submit ): void {
		$id = 'rb-' . $operation;
		Staff::form_open( 'workspace_action', $page + [ 'operation' => $operation ] );
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<input id="<?php echo esc_attr( $id ); ?>" name="hostname" type="text" class="regular-text" maxlength="253" autocapitalize="none" spellcheck="false" required>
		</p>
		<?php submit_button( $submit, 'secondary' ); ?>
		</form>
		<?php
	}

	private static function review( array $page, string $id, Credential_Store $credentials ): void {
		Staff_Workspace::back( $page, __( 'Back to domains', 'rentalbench' ) );
		?>
		<h3><?php esc_html_e( 'Review domain registration', 'rentalbench' ); ?></h3>
		<?php
		$quote = self::saved_quote( $credentials, $page, $id );
		if ( ! $quote ) {
			( new Staff_Screen() )->notice( __( 'This quote expired. Check the registration price again.', 'rentalbench' ) );
			return;
		}
		?>
		<p><strong><?php echo esc_html( $quote['domain'] ); ?></strong></p>
		<dl class="rentalbench-domain-details">
			<dt><?php esc_html_e( 'One year of registration', 'rentalbench' ); ?></dt>
			<dd><?php echo esc_html( self::money( $quote['price_cents'], $quote['currency'] ) ); ?></dd>
			<dt><?php esc_html_e( 'RentalBench setup', 'rentalbench' ); ?></dt>
			<dd><?php echo esc_html( self::money( $quote['premium_cents'], $quote['currency'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Total', 'rentalbench' ); ?></dt>
			<dd><strong><?php echo esc_html( self::money( $quote['total_cents'], $quote['currency'] ) ); ?></strong></dd>
		</dl>
		<?php // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- A normal link to the registrar's agreement. The page loads no assets from that URL. ?>
		<p><a href="<?php echo esc_url( 'https://www.cloudflare.com/domain-registration-agreement/' ); ?>"><?php esc_html_e( 'Cloudflare Domain Registration Agreement', 'rentalbench' ); ?></a></p>
		<?php if ( ! empty( $quote['checkout_url'] ) ) : ?>
			<p><a class="button button-primary" href="<?php echo esc_url( $quote['checkout_url'], [ 'https' ] ); ?>"><?php esc_html_e( 'Open Stripe Checkout', 'rentalbench' ); ?></a></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Stripe collects payment and registration details. RentalBench updates the domain status after payment.', 'rentalbench' ); ?></p>
			<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'domain-checkout', 'entry' => $id ] ); ?>
			<?php submit_button( __( 'Prepare Stripe Checkout', 'rentalbench' ) ); ?>
			</form>
		<?php endif; ?>
		<?php
	}

	public static function submit( Api $api, string $token, array $page, string $operation, string $id, array $input, Credential_Store $credentials ): array {
		$page += [ 'step' => 'webstore-domains' ];
		if ( '' === $token || '' === $page['location'] ) {
			return [ __( 'Open the webstore domains from an assigned location and try again.', 'rentalbench' ), $page ];
		}
		$path = '/locations/' . $page['location'] . '/webstore';
		if ( in_array( $operation, [ 'domain-verify', 'domain-retire' ], true ) ) {
			return self::change_domain( $api, $token, $path, $page, $operation, $id );
		}
		if ( 'domain-checkout' === $operation ) {
			return self::checkout( $api, $token, $path, $page, $id, $credentials );
		}

		$hostname = rtrim( strtolower( Staff::field( $input, 'hostname' ) ), '.' );
		if ( strlen( $hostname ) > 253 || ! preg_match( '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+\z/', $hostname ) ) {
			return [ __( 'Enter a domain such as rentals.example.com.', 'rentalbench' ), $page ];
		}
		if ( 'domain-connect' === $operation ) {
			$result = $api->staff( 'POST', $path . '/domains', [ 'hostname' => $hostname ], $token );
			return [ is_wp_error( $result ) ? $result : __( 'Domain added. Add the DNS records and verify it.', 'rentalbench' ), $page ];
		}

		$quote = $api->staff( 'GET', $path . '/domain_availability', [ 'domain' => $hostname, 'mode' => 'purchase' ], $token, 40 );
		if ( is_wp_error( $quote ) ) {
			return [ $quote, $page ];
		}
		if ( empty( $quote['available'] ) || empty( $quote['review_token'] ) ) {
			return [ $quote['message'] ?? __( 'This domain is unavailable for registration.', 'rentalbench' ), $page ];
		}
		$id = wp_generate_uuid4();
		if ( ! self::save_quote( $credentials, $page, $id, $quote ) ) {
			return [ __( 'WordPress could not save the domain quote. Try checking the price again.', 'rentalbench' ), $page ];
		}
		return [ '', array_replace( $page, [ 'step' => 'webstore-domain-review', 'entry' => $id ] ) ];
	}

	private static function change_domain( Api $api, string $token, string $path, array $page, string $operation, string $id ): array {
		if ( '' === $id ) {
			return [ __( 'Choose a connected domain.', 'rentalbench' ), $page ];
		}
		$path .= '/domains/' . $id;
		if ( 'domain-retire' === $operation ) {
			$result = $api->staff( 'DELETE', $path, [], $token );
			return [ is_wp_error( $result ) ? $result : __( 'Domain removed.', 'rentalbench' ), $page ];
		}
		$result = $api->staff( 'POST', $path . '/verification', [], $token, 40 );
		if ( is_wp_error( $result ) ) {
			return [ $result, $page ];
		}
		return [ ! empty( $result['verified'] ) ? __( 'DNS verified. The domain is active.', 'rentalbench' ) :
			( $result['error'] ?? __( 'DNS could not be verified.', 'rentalbench' ) ), $page ];
	}

	private static function checkout( Api $api, string $token, string $path, array $page, string $id, Credential_Store $credentials ): array {
		$review = array_replace( $page, [ 'step' => 'webstore-domain-review', 'entry' => $id ] );
		$quote = '' === $id ? [] : self::saved_quote( $credentials, $page, $id );
		if ( ! $quote ) {
			return [ __( 'This quote expired. Check the registration price again.', 'rentalbench' ), $page ];
		}
		$result = $api->staff( 'POST', $path . '/domain_purchases', [ 'review_token' => $quote['review_token'], 'return_url' => Staff::url( $page ) ], $token, 40 );
		if ( is_wp_error( $result ) ) {
			if ( in_array( $result->get_error_code(), [ 'domain_review_expired', 'domain_price_changed', 'domain_unavailable', 'domain_checkout_closed' ], true ) ) {
				$credentials->forget( self::slot( $page, $id ) );
				return [ $result, $page ];
			}
			return [ $result, $review ];
		}
		$url = Payment_Settings::hosted_url( $result['url'] ?? null );
		if ( '' === $url || ! self::save_quote( $credentials, $page, $id, array_replace( $quote, [ 'checkout_url' => $url ] ) ) ) {
			return [ __( 'WordPress could not save the checkout link. Open the reviewed quote and try again.', 'rentalbench' ), $review ];
		}
		return [ __( 'Stripe Checkout is ready.', 'rentalbench' ), $review ];
	}

	private static function saved_quote( Credential_Store $credentials, array $page, string $id ): array {
		$quote = json_decode( $credentials->read( self::slot( $page, $id ) ), true );
		return is_array( $quote ) ? $quote : [];
	}

	private static function save_quote( Credential_Store $credentials, array $page, string $id, array $quote ): bool {
		$value = wp_json_encode( $quote );
		return is_string( $value ) && $credentials->write( self::slot( $page, $id ), $value, 10 * MINUTE_IN_SECONDS );
	}

	private static function slot( array $page, string $id ): string {
		return 'domain_quote:' . $page['location'] . ':' . $id;
	}

	private static function money( int $amount, string $currency ): string {
		return number_format_i18n( $amount / 100, 2 ) . ' ' . strtoupper( $currency );
	}

	private static function status( string $status ): string {
		return match ( $status ) {
			'pending_dns'      => __( 'Awaiting DNS', 'rentalbench' ),
			'active'           => __( 'Active', 'rentalbench' ),
			'retired'          => __( 'Removed', 'rentalbench' ),
			'quoted'           => __( 'Quoted', 'rentalbench' ),
			'checkout_pending' => __( 'Awaiting payment', 'rentalbench' ),
			'paid'             => __( 'Paid', 'rentalbench' ),
			'registering'      => __( 'Registration in progress', 'rentalbench' ),
			'registered'       => __( 'Registered', 'rentalbench' ),
			'failed'           => __( 'Failed', 'rentalbench' ),
			'refunded'         => __( 'Refunded', 'rentalbench' ),
			default            => '',
		};
	}
}
