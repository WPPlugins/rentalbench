<?php
/**
 * Saved addresses and archives for staff customer records.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Customer_Details {
	public static function show( array $base, array $customer, string $step, string $entry ): bool {
		$addresses = array_column( $customer['addresses'] ?? [], null, 'id' );
		$address   = $addresses[ $entry ] ?? [];
		if ( 'archive' === $step ) {
			self::confirm(
				$base,
				'archive_customer',
				'',
				__( 'Archive customer', 'rentalbench' ),
				__( 'This hides the customer from new orders and signs them out of the storefront. Their existing orders remain in history.', 'rentalbench' )
			);
		} elseif ( 'new-address' === $step || ( 'edit-address' === $step && $address ) ) {
			self::address_form( $base, $customer, $address );
		} elseif ( 'remove-address' === $step && $address ) {
			/* translators: %s is the address as saved on the customer record. */
			$message = sprintf( __( 'Remove %s from saved addresses? Existing orders retain their address details.', 'rentalbench' ), self::address_label( $address ) );
			self::confirm( $base, 'remove_address', $entry, __( 'Remove address', 'rentalbench' ), $message );
		} else {
			return false;
		}
		return true;
	}

	public static function addresses( array $base, array $addresses, bool $active ): void {
		?>
		<h3><?php esc_html_e( 'Saved addresses', 'rentalbench' ); ?></h3>
		<?php if ( $active ) : ?>
			<p><a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'new-address' ] ) ); ?>"><?php esc_html_e( 'Add address', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<?php if ( ! $addresses ) : ?>
			<p><?php esc_html_e( 'This customer has no saved addresses.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<ul class="ul-disc">
				<?php foreach ( $addresses as $address ) : ?>
					<?php $entry = $base + [ 'entry' => $address['id'] ]; ?>
					<li>
						<?php echo esc_html( self::address_label( $address ) ); ?>
						<?php echo esc_html( ' · ' . self::roles( $address ) ); ?>
						<?php if ( $active ) : ?>
							<a href="<?php echo esc_url( Staff::url( $entry + [ 'step' => 'edit-address' ] ) ); ?>"><?php esc_html_e( 'Edit address', 'rentalbench' ); ?></a>
							<a href="<?php echo esc_url( Staff::url( $entry + [ 'step' => 'remove-address' ] ) ); ?>"><?php esc_html_e( 'Remove address', 'rentalbench' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	private static function roles( array $address ): string {
		$roles = [];
		if ( ! empty( $address['use_for_billing'] ) ) {
			$roles[] = ! empty( $address['default_for_billing'] ) ? __( 'Default billing', 'rentalbench' ) : __( 'Billing', 'rentalbench' );
		}
		if ( ! empty( $address['use_for_delivery'] ) ) {
			$roles[] = ! empty( $address['default_for_delivery'] ) ? __( 'Default delivery', 'rentalbench' ) : __( 'Delivery', 'rentalbench' );
		}
		return implode( ', ', $roles );
	}

	private static function address_label( array $address ): string {
		return implode( ', ', array_filter( [
			$address['company_name'] ?: $address['recipient_name'],
			$address['line1'], $address['line2'], $address['city'], $address['region'], $address['postal_code'], $address['country'],
		] ) );
	}

	public static function action( array $base, string $operation, string $entry, string $label ): void {
		self::form_open( $base, $operation, $entry );
		submit_button( $label );
		?>
		</form>
		<?php
	}

	private static function confirm( array $base, string $operation, string $entry, string $label, string $description ): void {
		self::back( $base );
		?>
		<h2><?php echo esc_html( $label ); ?></h2>
		<p><?php echo esc_html( $description ); ?></p>
		<?php self::action( $base, $operation, $entry, $label ); ?>
		<?php
	}

	private static function address_form( array $base, array $customer, array $address ): void {
		$id     = $address['id'] ?? '';
		$values = $address + [ 'recipient_name' => $customer['name'], 'billing_type' => 'personal', 'use_for_billing' => true ];
		$fields = [
			'recipient_name'      => __( 'Recipient name', 'rentalbench' ),
			'company_name'        => __( 'Company name', 'rentalbench' ),
			'line1'               => __( 'Street address', 'rentalbench' ),
			'line2'               => __( 'Address line 2', 'rentalbench' ),
			'city'                => __( 'City', 'rentalbench' ),
			'region'              => __( 'State or region', 'rentalbench' ),
			'postal_code'         => __( 'Postal code', 'rentalbench' ),
			'country'             => __( 'Two-letter country code', 'rentalbench' ),
			'phone'               => __( 'Phone', 'rentalbench' ),
			'tax_id_value'        => __( 'Tax identifier', 'rentalbench' ),
			'registration_number' => __( 'Company registration number', 'rentalbench' ),
		];
		self::back( $base );
		?>
		<h2><?php echo esc_html( '' === $id ? __( 'Add address', 'rentalbench' ) : __( 'Edit address', 'rentalbench' ) ); ?></h2>
		<?php self::form_open( $base, 'save_address', $id ); ?>
		<?php self::select( 'billing_type', __( 'Billing type', 'rentalbench' ), [ 'personal' => __( 'Personal', 'rentalbench' ), 'company' => __( 'Company', 'rentalbench' ) ], $values['billing_type'] ); ?>
		<?php foreach ( $fields as $key => $label ) : ?>
			<p>
				<label for="<?php echo esc_attr( 'rb-customer-address-' . $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
				<input id="<?php echo esc_attr( 'rb-customer-address-' . $key ); ?>" class="regular-text" name="<?php echo esc_attr( 'address[' . $key . ']' ); ?>"
					type="<?php echo esc_attr( 'phone' === $key ? 'tel' : 'text' ); ?>" value="<?php echo esc_attr( $values[ $key ] ?? '' ); ?>"
					<?php if ( in_array( $key, [ 'line1', 'city', 'postal_code', 'country' ], true ) ) : ?>required<?php endif; ?>
					<?php if ( 'country' === $key ) : ?>maxlength="2" pattern="[A-Za-z]{2}"<?php endif; ?>>
			</p>
		<?php endforeach; ?>
		<?php
		self::select( 'tax_id_type', __( 'Tax identifier type', 'rentalbench' ), [
			''       => __( 'Choose type', 'rentalbench' ),
			'eu_vat' => __( 'EU VAT', 'rentalbench' ),
			'us_ein' => __( 'US EIN', 'rentalbench' ),
			'gb_vat' => __( 'UK VAT', 'rentalbench' ),
			'ca_bn'  => __( 'Canada business number', 'rentalbench' ),
			'au_abn' => __( 'Australian business number', 'rentalbench' ),
			'other'  => __( 'Other', 'rentalbench' ),
		], $values['tax_id_type'] ?? '' );
		$flags = [
			'use_for_billing'     => __( 'Use for billing', 'rentalbench' ),
			'use_for_delivery'    => __( 'Use for delivery', 'rentalbench' ),
			'default_for_billing' => __( 'Default billing address', 'rentalbench' ),
			'default_for_delivery' => __( 'Default delivery address', 'rentalbench' ),
		];
		foreach ( $flags as $flag => $label ) :
			?>
			<p><label>
				<input name="<?php echo esc_attr( 'address[' . $flag . ']' ); ?>" value="1" type="checkbox" <?php checked( ! empty( $values[ $flag ] ) ); ?>>
				<?php echo esc_html( $label ); ?>
			</label></p>
			<?php
		endforeach;
		submit_button( __( 'Save address', 'rentalbench' ) );
		?>
		</form>
		<?php
	}

	private static function select( string $name, string $label, array $choices, string $value ): void {
		?>
		<p>
			<label for="<?php echo esc_attr( 'rb-customer-address-' . $name ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<select id="<?php echo esc_attr( 'rb-customer-address-' . $name ); ?>" name="<?php echo esc_attr( 'address[' . $name . ']' ); ?>">
				<?php foreach ( $choices as $key => $choice ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>><?php echo esc_html( $choice ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	private static function form_open( array $base, string $operation, string $entry ): void {
		Staff::form_open( 'customer_operation', [
			'location'  => $base['location'],
			'customer'  => $base['record'],
			'entry'     => $entry,
			'operation' => $operation,
		] );
	}

	private static function back( array $base ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Cancel', 'rentalbench' ); ?></a></p>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location  = Staff::uuid( $input['location'] ?? null );
		$customer  = Staff::uuid( $input['customer'] ?? null );
		$entry     = Staff::uuid( $input['entry'] ?? null );
		$operation = Staff::field( $input, 'operation' );
		$list      = [ 'view' => 'customers', 'location' => $location ];
		$base      = $list + [ 'record' => $customer ];
		$invalid   = __( 'Open the customer record at an assigned location and try again.', 'rentalbench' );
		if ( '' === $token || '' === $location || '' === $customer || ( '' === $entry && '' !== ( $input['entry'] ?? null ) ) ) {
			return [ $invalid, $base ];
		}
		$path = '/locations/' . $location . '/customers/' . $customer;
		if ( in_array( $operation, [ 'archive_customer', 'restore_customer' ], true ) && '' === $entry ) {
			$archive = 'archive_customer' === $operation;
			$result  = $api->staff( $archive ? 'POST' : 'DELETE', $path . '/trash', [], $token );
			if ( is_wp_error( $result ) ) {
				return [ $result, $base ];
			}
			return $archive ? [ __( 'Customer archived.', 'rentalbench' ), $list + [ 'step' => 'archived' ] ] : [ __( 'Customer restored.', 'rentalbench' ), $base ];
		}

		$path .= '/addresses' . ( '' === $entry ? '' : '/' . $entry );
		if ( 'remove_address' === $operation && '' !== $entry ) {
			$result = $api->staff( 'DELETE', $path, [], $token );
			return [ is_wp_error( $result ) ? $result : __( 'Address removed.', 'rentalbench' ), $base ];
		}
		if ( 'save_address' !== $operation || ! is_array( $input['address'] ?? null ) ) {
			return [ $invalid, $base ];
		}
		$address = $input['address'];
		foreach ( Storefront_Account::ADDRESS_FLAGS as $flag ) {
			$address[ $flag ] = '1' === ( $address[ $flag ] ?? null );
		}
		$result = $api->staff( '' === $entry ? 'POST' : 'PATCH', $path, [ 'customer_address' => Storefront_Account::address_attributes( $address ) ], $token );
		if ( is_wp_error( $result ) ) {
			return [ $result, $base + [ 'step' => '' === $entry ? 'new-address' : 'edit-address', 'entry' => $entry ] ];
		}
		return [ __( 'Address saved.', 'rentalbench' ), $base ];
	}
}
