<?php
/**
 * Plan comparison and subscription price review.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Billing_Plans {
	public static function show( array $page, array $data ): void {
		Staff_Workspace::back( $page, __( 'Back to billing', 'rentalbench' ) );
		$access = $data['access'];
		$offer = $data['introductory_offer'] ?? [];
		$recover = ! empty( $access['recoverable_subscription'] );
		$trial = ! empty( $access['trial_eligible'] );
		$can_select = ! $recover && ( ! $trial || ! empty( $data['billing_profile']['adopted'] ) );
		?>
		<h3><?php esc_html_e( 'Compare plans', 'rentalbench' ); ?></h3>
		<?php if ( $recover ) : ?>
			<p><?php esc_html_e( 'Manage plan changes and payment methods for your existing subscription in Stripe.', 'rentalbench' ); ?></p>
			<?php Staff_Billing::portal_button( $page, ! empty( $access['blocked'] ) ); ?>
		<?php elseif ( ! $can_select ) : ?>
			<p><?php esc_html_e( 'Save your billing details before starting checkout.', 'rentalbench' ); ?></p>
			<p><a href="<?php echo esc_url( Staff::url( array_replace( $page, [ 'step' => 'billing-profile' ] ) ) ); ?>"><?php esc_html_e( 'Edit billing details', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<?php if ( $trial && ! empty( $data['trial']['days'] ) ) : ?>
			<?php
			$names = array_column( $data['plans'] ?? [], 'name', 'key' );
			$trial_plan = $names[ $data['trial']['plan_key'] ] ?? '';
			if ( '' !== $trial_plan ) :
				?>
				<p>
					<?php
					/* translators: 1: length of the trial in days, 2: name of the trial plan. */
					echo esc_html( sprintf( __( 'Start with %1$s days of %2$s. The plan you choose is billed after the trial.', 'rentalbench' ), number_format_i18n( (int) $data['trial']['days'] ), $trial_plan ) );
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( ! empty( $offer['ends_at'] ) ) : ?>
			<?php $end = strtotime( $offer['ends_at'] ); ?>
			<?php if ( false !== $end ) : ?>
				<p>
					<?php
					/* translators: %s is the offer cutoff in Bucharest local time, including the UTC offset. */
					echo esc_html( sprintf( __( 'Start checkout before %s Bucharest time to use the introductory price.', 'rentalbench' ),
						wp_date( get_option( 'date_format' ) . ' H:i (P)', $end, new \DateTimeZone( 'Europe/Bucharest' ) ) ) );
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>

		<ul class="rentalbench-staff-feed">
			<?php foreach ( $data['plans'] ?? [] as $plan ) : ?>
				<li>
					<h4><?php echo esc_html( $plan['name'] ); ?></h4>
					<p><?php echo esc_html( $plan['description'] ); ?></p>
					<ul class="ul-disc">
						<?php foreach ( $plan['highlights'] as $highlight ) : ?>
							<li><?php echo esc_html( $highlight ); ?></li>
						<?php endforeach; ?>
					</ul>
					<div class="rentalbench-billing-prices">
						<?php foreach ( $plan['prices'] as $price ) : ?>
							<?php self::price( $page, $plan['name'], $price, $offer, $can_select ); ?>
						<?php endforeach; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private static function price( array $page, string $plan, array $price, array $offer, bool $can_select ): void {
		$yearly = 'yearly' === $price['interval'];
		$amount = Staff_Billing::money( (int) $price['amount_cents'] / 100, $price['currency'] );
		$intro = $offer['price_amounts_cents'][ $price['lookup_key'] ] ?? null;
		$interval = $yearly ? __( 'Yearly', 'rentalbench' ) : __( 'Monthly', 'rentalbench' );
		?>
		<section>
			<h5><?php echo esc_html( $interval ); ?></h5>
			<?php if ( null !== $intro ) : ?>
				<p>
					<?php esc_html_e( 'Regular price', 'rentalbench' ); ?>
					<del><?php echo esc_html( $amount ); ?></del>
				</p>
				<p>
					<strong><?php echo esc_html( Staff_Billing::money( (int) $intro / 100, $price['currency'] ) ); ?></strong><br>
					<?php if ( $yearly ) : ?>
						<?php esc_html_e( 'First yearly invoice', 'rentalbench' ); ?>
					<?php else : ?>
						<?php
						$count = (int) $offer['monthly_payments'];
						/* translators: %s is the number of monthly payments at the introductory price. */
						echo esc_html( sprintf( _n( 'First %s monthly payment', 'Each of the first %s monthly payments', $count, 'rentalbench' ), number_format_i18n( $count ) ) );
						?>
					<?php endif; ?>
				</p>
			<?php else : ?>
				<p><strong><?php echo esc_html( $amount ); ?></strong></p>
				<?php if ( ! empty( $price['savings_label'] ) ) : ?>
					<p><?php echo esc_html( $price['savings_label'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $can_select ) : ?>
				<?php Staff::form_open( 'workspace_action', $page + [
					'operation' => 'billing-checkout',
					'lookup_key' => $price['lookup_key'],
					'expected_amount_cents' => (string) $price['amount_cents'],
					'expected_introductory_offer' => null === $intro ? '0' : '1',
				] ); ?>
				<button class="button" type="submit">
					<?php
					/* translators: 1: subscription plan name, 2: billing interval. */
					echo esc_html( sprintf( __( 'Choose %1$s (%2$s)', 'rentalbench' ), $plan, $interval ) );
					?>
				</button>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}
}
