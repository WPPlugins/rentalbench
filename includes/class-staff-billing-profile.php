<?php
/**
 * Workspace invoice identity and processor sync status.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Billing_Profile {
	public static function show( array $page, array $profile ): void {
		Staff_Workspace::back( $page, __( 'Back to billing', 'rentalbench' ) );
		?>
		<h3><?php esc_html_e( 'Edit billing details', 'rentalbench' ); ?></h3>
		<?php self::status( $profile ); ?>
		<?php if ( ! empty( $profile['unavailable'] ) ) : ?>
			<p><a href="<?php echo esc_url( Api::origin() . '/user/billing' ); ?>"><?php esc_html_e( 'Open billing in RentalBench', 'rentalbench' ); ?></a></p>
			<?php return; ?>
		<?php endif; ?>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'billing-profile' ] ); ?>
		<p>
			<label for="rb-billing-type"><?php esc_html_e( 'Bill to', 'rentalbench' ); ?></label><br>
			<select id="rb-billing-type" name="billing_type" required>
				<option value=""><?php esc_html_e( 'Choose a billing type', 'rentalbench' ); ?></option>
				<option value="personal" <?php selected( $profile['billing_type'] ?? '', 'personal' ); ?>><?php esc_html_e( 'Personal', 'rentalbench' ); ?></option>
				<option value="company" <?php selected( $profile['billing_type'] ?? '', 'company' ); ?>><?php esc_html_e( 'Company', 'rentalbench' ); ?></option>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'Enter a recipient for personal invoices or a legal company name for company invoices.', 'rentalbench' ); ?></p>
		<?php foreach ( self::fields() as $key => [ $label, $required, $maximum ] ) : ?>
			<?php self::input( $key, $label, $required, $maximum, $profile[ $key ] ?? '' ); ?>
		<?php endforeach; ?>
		<fieldset class="rentalbench-workspace-locations rentalbench-billing-company">
			<legend><?php esc_html_e( 'Company identifiers', 'rentalbench' ); ?></legend>
			<p class="description"><?php esc_html_e( 'Optional for company invoices.', 'rentalbench' ); ?></p>
			<p>
				<label for="rb-billing-tax-type"><?php esc_html_e( 'Tax identifier type', 'rentalbench' ); ?></label><br>
				<select id="rb-billing-tax-type" name="tax_id_type">
					<option value=""><?php esc_html_e( 'Choose a type', 'rentalbench' ); ?></option>
					<?php foreach ( self::tax_types() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $profile['tax_id_type'] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php self::input( 'tax_id_value', __( 'Tax identifier', 'rentalbench' ), false, 140, $profile['tax_id_value'] ?? '' ); ?>
			<?php self::input( 'registration_number', __( 'Company registration number', 'rentalbench' ), false, 140, $profile['registration_number'] ?? '' ); ?>
		</fieldset>
		<input type="hidden" name="complete" value="1">
		<?php submit_button( __( 'Save billing details', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function status( array $profile ): void {
		if ( ! empty( $profile['unavailable'] ) ) {
			$message = __( 'Existing Stripe billing details could not be loaded.', 'rentalbench' );
		} elseif ( ! empty( $profile['sync_error'] ) ) {
			$message = $profile['sync_error'];
		} elseif ( empty( $profile['adopted'] ) ) {
			$message = __( 'Confirm your billing details for future invoices.', 'rentalbench' );
		} else {
			$message = match ( $profile['sync_status'] ?? '' ) {
				'synced' => __( 'Billing details are synced with Stripe.', 'rentalbench' ),
				'pending' => __( 'Billing details are saved and awaiting Stripe sync.', 'rentalbench' ),
				default => __( 'Billing details are saved.', 'rentalbench' ),
			};
		}
		?>
		<p><?php echo esc_html( $message ); ?></p>
		<?php
	}

	private static function input( string $key, string $label, bool $required, int $maximum, string $value ): void {
		$id = 'rb-billing-' . $key;
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<input id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $key ); ?>" type="text"
				class="regular-text" value="<?php echo esc_attr( $value ); ?>" maxlength="<?php echo esc_attr( (string) $maximum ); ?>"
				<?php if ( $required ) : ?>required<?php endif; ?>>
		</p>
		<?php
	}

	public static function submit( Api $api, string $token, array $page, array $input ): array {
		$page['step'] = 'billing-profile';
		$type = Staff::field( $input, 'billing_type' );
		if ( ! in_array( $type, [ 'personal', 'company' ], true ) || '1' !== ( $input['complete'] ?? null ) ) {
			return [ __( 'Choose a billing type and submit the complete form.', 'rentalbench' ), $page ];
		}
		$data = [ 'billing_type' => $type ];
		foreach ( self::fields() as $key => [ $label, $required, $maximum ] ) {
			$data[ $key ] = Staff::field( $input, $key );
			if ( $required && '' === $data[ $key ] ) {
				return [ __( 'Complete all required billing fields.', 'rentalbench' ), $page ];
			}
		}
		if ( ! preg_match( '/\A[a-z]{2}\z/i', $data['country'] ) ) {
			return [ __( 'Use a two-letter country code such as US or RO.', 'rentalbench' ), $page ];
		}
		if ( 'company' === $type ) {
			if ( '' === $data['company_name'] ) {
				return [ __( 'Enter the legal company name for company invoices.', 'rentalbench' ), $page ];
			}
			$data['tax_id_type'] = Staff::field( $input, 'tax_id_type' );
			$data['tax_id_value'] = Staff::field( $input, 'tax_id_value' );
			$data['registration_number'] = Staff::field( $input, 'registration_number' );
			if ( '' !== $data['tax_id_value'] && ! isset( self::tax_types()[ $data['tax_id_type'] ] ) ) {
				return [ __( 'Choose the type of the tax identifier you entered.', 'rentalbench' ), $page ];
			}
		} elseif ( '' === $data['recipient_name'] ) {
			return [ __( 'Enter the recipient name for personal invoices.', 'rentalbench' ), $page ];
		}

		$result = $api->staff( 'PATCH', '/billing/profile', [ 'billing_profile' => $data ], $token, 40 );
		$message = is_wp_error( $result ) ? $result :
			( $result['billing_profile']['sync_error'] ?? __( 'Billing details saved.', 'rentalbench' ) );
		return [ $message, $page ];
	}

	private static function fields(): array {
		return [
			'recipient_name' => [ __( 'Recipient name', 'rentalbench' ), false, 150 ],
			'company_name'   => [ __( 'Legal company name', 'rentalbench' ), false, 150 ],
			'line1'          => [ __( 'Street address', 'rentalbench' ), true, 256 ],
			'line2'          => [ __( 'Address line 2', 'rentalbench' ), false, 256 ],
			'city'           => [ __( 'City', 'rentalbench' ), true, 150 ],
			'region'         => [ __( 'State or region', 'rentalbench' ), false, 150 ],
			'postal_code'    => [ __( 'Postal code', 'rentalbench' ), true, 30 ],
			'country'        => [ __( 'Two-letter country code', 'rentalbench' ), true, 2 ],
		];
	}

	private static function tax_types(): array {
		return [
			'eu_vat' => __( 'EU VAT', 'rentalbench' ),
			'us_ein' => __( 'US EIN', 'rentalbench' ),
			'gb_vat' => __( 'UK VAT', 'rentalbench' ),
			'ca_bn'  => __( 'Canada business number', 'rentalbench' ),
			'au_abn' => __( 'Australian business number', 'rentalbench' ),
			'other'  => __( 'Other tax identifier', 'rentalbench' ),
		];
	}
}
