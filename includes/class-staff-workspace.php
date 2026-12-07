<?php
/**
 * Workspace navigation and administration.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Workspace {
	public static function show( Api $api, string $token, array $workspace, string $location, string $step, string $entry, Credential_Store $credentials ): void {
		if ( 'admin' !== $workspace['user']['role'] ) {
			( new Staff_Screen() )->notice( __( 'Administrator access is required.', 'rentalbench' ) );
			return;
		}

		$base = self::page( $location );
		$team = str_starts_with( $step, 'team' );
		$webstore = str_starts_with( $step, 'webstore' );
		$billing = Staff_Billing::handles( $step );
		$payments = 'payments' === $step;
		$general = 'general' === $step;
		$blocked = ! empty( $workspace['organization']['billing_activation_required'] );
		?>
		<h2><?php esc_html_e( 'Workspace settings', 'rentalbench' ); ?></h2>
		<nav aria-label="<?php esc_attr_e( 'Workspace settings', 'rentalbench' ); ?>">
			<ul class="rentalbench-staff-actions rentalbench-workspace-nav">
				<?php if ( ! $blocked ) : ?>
					<li><a href="<?php echo esc_url( Staff::url( $base ) ); ?>" <?php if ( ! $team && ! $webstore && ! $billing && ! $payments && ! $general ) : ?>aria-current="true"<?php endif; ?>><?php esc_html_e( 'Locations', 'rentalbench' ); ?></a></li>
					<li><a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'team' ] ) ); ?>" <?php if ( $team ) : ?>aria-current="true"<?php endif; ?>><?php esc_html_e( 'Team', 'rentalbench' ); ?></a></li>
					<?php if ( '' !== $location ) : ?>
						<li><a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'webstore' ] ) ); ?>" <?php if ( $webstore ) : ?>aria-current="true"<?php endif; ?>><?php esc_html_e( 'Webstore', 'rentalbench' ); ?></a></li>
					<?php endif; ?>
					<li><a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'general' ] ) ); ?>" <?php if ( $general ) : ?>aria-current="true"<?php endif; ?>><?php esc_html_e( 'General', 'rentalbench' ); ?></a></li>
					<li><a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'payments' ] ) ); ?>" <?php if ( $payments ) : ?>aria-current="true"<?php endif; ?>><?php esc_html_e( 'Payments', 'rentalbench' ); ?></a></li>
				<?php endif; ?>
				<li><a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'billing' ] ) ); ?>" <?php if ( $billing ) : ?>aria-current="true"<?php endif; ?>><?php esc_html_e( 'Billing', 'rentalbench' ); ?></a></li>
			</ul>
		</nav>
		<?php
		if ( $team ) {
			Staff_Workspace_Team::show( $api, $token, $workspace['locations'], $base, $step, $entry );
		} elseif ( 'billing-close' === $step ) {
			Staff_Workspace_Closure::show( $base, $workspace['organization'] );
		} elseif ( $billing ) {
			Staff_Billing::show( $api, $token, $base, $step, $entry, $credentials );
		} elseif ( $payments ) {
			Staff_Payment_Account::show( $api, $token, $base + [ 'step' => 'payments' ] );
		} elseif ( $general ) {
			Staff_Workspace_General::show( $api, $token, $base + [ 'step' => 'general' ] );
		} elseif ( $webstore ) {
			$domains = in_array( 'custom_domains', $workspace['organization']['plan']['features'] ?? [], true );
			Staff_Workspace_Webstore::show( $api, $token, $base, $step, $entry, $domains, $credentials );
		} else {
			Staff_Workspace_Locations::show( $api, $token, $workspace, $base, $step, $entry );
		}
	}

	public static function submit( Api $api, string $token, array $input, Credential_Store $credentials ): array {
		$base = self::page( Staff::uuid( $input['location'] ?? null ) );
		$operation = Staff::field( $input, 'operation' );
		$entry = Staff::uuid( $input['entry'] ?? null );
		return match ( $operation ) {
			'location-new', 'location-edit', 'location-hours' => Staff_Workspace_Locations::submit( $api, $token, $base, $operation, $entry, $input ),
			'team-invite', 'team-role', 'team-access', 'team-deactivate', 'team-reactivate' => Staff_Workspace_Team::submit( $api, $token, $base, $operation, $entry, $input ),
			'webstore-create', 'webstore-update', 'webstore-copy', 'webstore-featured', 'webstore-hero-upload', 'webstore-hero-remove' => Staff_Workspace_Webstore::submit( $api, $token, $base, $operation, $input ),
			'domain-connect', 'domain-verify', 'domain-retire', 'domain-quote', 'domain-checkout' => Staff_Webstore_Domains::submit( $api, $token, $base, $operation, $entry, $input, $credentials ),
			'billing-profile', 'billing-checkout', 'billing-portal' => Staff_Billing::submit( $api, $token, $base, $operation, $input, $credentials ),
			'payment-account-open', 'payment-account-sync', 'payment-default' => Staff_Payment_Account::submit( $api, $token, $base, $operation, $input ),
			'workspace-name', 'workspace-logo-upload', 'workspace-logo-remove' => Staff_Workspace_General::submit( $api, $token, $base, $operation, $input ),
			'workspace-close' => Staff_Workspace_Closure::submit( $api, $token, $base, $input, $credentials ),
			default => [ __( 'Open workspace settings before making changes.', 'rentalbench' ), $base ],
		};
	}

	public static function page( string $location ): array {
		return [ 'view' => 'workspace', 'location' => $location ];
	}

	public static function back( array $page, string $label ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $page ) ); ?>"><?php echo esc_html( $label ); ?></a></p>
		<?php
	}
}
