<?php
/**
 * Staff order creation and return workflows.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff_Orders {
	public const AVAILABILITY_ACTION = 'rentalbench_staff_order_availability';
	public const ADDRESS_KEYS = [ 'recipient_name', 'line1', 'line2', 'city', 'region', 'postal_code', 'country' ];

	public static function show_create( array $location, string $customer_id, Api $api, string $token, Credential_Store $credentials, bool $can_check_availability ): void {
		$base = [ 'view' => 'orders', 'location' => $location['id'], 'step' => 'new' ];
		$path = '/locations/' . $location['id'];
		?>
		<h2><?php esc_html_e( 'Create order', 'rentalbench' ); ?></h2>
		<?php
		if ( '' === $customer_id ) {
			self::choose_customer( $base, $api->staff( 'GET', $path . '/customers', [], $token ) );
			return;
		}

		$customer = $api->staff( 'GET', $path . '/customers/' . $customer_id, [], $token );
		if ( is_wp_error( $customer ) ) {
			( new Staff_Screen() )->notice( $customer->get_error_message() );
			return;
		}
		if ( 'trashed' === ( $customer['recording_status'] ?? '' ) ) {
			( new Staff_Screen() )->notice( __( 'Choose an active customer to create an order.', 'rentalbench' ) );
			self::choose_customer( $base, $api->staff( 'GET', $path . '/customers', [], $token ) );
			return;
		}
		$products = $api->staff( 'GET', $path . '/products', [], $token );
		if ( is_wp_error( $products ) ) {
			( new Staff_Screen() )->notice( $products->get_error_message() );
			return;
		}
		if ( ! $products ) {
			?>
			<p><?php esc_html_e( 'Add inventory at this location before creating an order.', 'rentalbench' ); ?></p>
			<?php
			return;
		}
		$draft = self::recover_form( $credentials, $token, $location['id'], $customer_id );
		$lines = $draft['lines'] ?? [];
		?>
		<p>
			<strong><?php echo esc_html( $customer['name'] ); ?></strong>
			<a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Change customer', 'rentalbench' ); ?></a>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-rentalbench-order-form>
			<input type="hidden" name="action" value="rentalbench_staff_create_order">
			<input type="hidden" name="location" value="<?php echo esc_attr( $location['id'] ); ?>">
			<input type="hidden" name="customer" value="<?php echo esc_attr( $customer_id ); ?>">
			<?php wp_nonce_field( 'rentalbench_staff_create_order' ); ?>
			<p>
				<label for="rb-order-start"><?php esc_html_e( 'Start', 'rentalbench' ); ?></label>
				<input id="rb-order-start" type="datetime-local" name="starts_at" value="<?php echo esc_attr( $draft['starts_at'] ?? '' ); ?>" required>
			</p>
			<p>
				<label for="rb-order-end"><?php esc_html_e( 'End', 'rentalbench' ); ?></label>
				<input id="rb-order-end" type="datetime-local" name="ends_at" value="<?php echo esc_attr( $draft['ends_at'] ?? '' ); ?>" required>
			</p>
			<p class="description">
				<?php
				/* translators: %s is the rental location time zone. */
				echo esc_html( sprintf( __( 'Times are local to the rental location (%s).', 'rentalbench' ), $location['time_zone_identifier'] ?? $location['time_zone'] ?? 'UTC' ) );
				?>
			</p>
			<p>
				<label for="rb-fulfillment"><?php esc_html_e( 'Fulfillment', 'rentalbench' ); ?></label>
				<select id="rb-fulfillment" name="fulfillment_type">
					<option value="pickup" <?php selected( 'pickup', $draft['fulfillment_type'] ?? 'pickup' ); ?>><?php esc_html_e( 'Pickup', 'rentalbench' ); ?></option>
					<option value="delivery" <?php selected( 'delivery', $draft['fulfillment_type'] ?? '' ); ?>><?php esc_html_e( 'Delivery', 'rentalbench' ); ?></option>
				</select>
			</p>
			<p>
				<label for="rb-payment"><?php esc_html_e( 'Payment method', 'rentalbench' ); ?></label>
				<select id="rb-payment" name="payment_method">
					<option value="pay_on_pickup" <?php selected( 'pay_on_pickup', $draft['payment_method'] ?? 'pay_on_pickup' ); ?>><?php esc_html_e( 'Pay on pickup', 'rentalbench' ); ?></option>
					<option value="deposit_payment" <?php selected( 'deposit_payment', $draft['payment_method'] ?? '' ); ?>><?php esc_html_e( 'Deposit payment', 'rentalbench' ); ?></option>
					<option value="full_payment" <?php selected( 'full_payment', $draft['payment_method'] ?? '' ); ?>><?php esc_html_e( 'Full payment', 'rentalbench' ); ?></option>
				</select>
			</p>
			<?php self::address_fields( 'billing', $customer['addresses'] ?? [], $draft ); ?>
			<?php self::address_fields( 'delivery', $customer['addresses'] ?? [], $draft ); ?>
			<fieldset>
				<legend><strong><?php esc_html_e( 'Items', 'rentalbench' ); ?></strong></legend>
				<?php if ( $can_check_availability ) : ?>
					<p>
						<button type="button" class="button" data-rb-order-check="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
							data-action="<?php echo esc_attr( self::AVAILABILITY_ACTION ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( self::AVAILABILITY_ACTION ) ); ?>" hidden><?php esc_html_e( 'Check availability and price', 'rentalbench' ); ?></button>
					</p>
					<p role="status" data-rb-order-check-status hidden></p>
				<?php endif; ?>
				<div data-rb-order-lines>
					<?php foreach ( $lines ?: [ [] ] as $line ) : ?>
						<?php self::product_line( $products, $line ); ?>
					<?php endforeach; ?>
				</div>
				<template data-rb-order-line-template><?php self::product_line( $products ); ?></template>
				<p><button class="button" type="button" data-rb-order-add hidden><?php esc_html_e( 'Add product', 'rentalbench' ); ?></button></p>
			</fieldset>
			<input type="hidden" name="complete" value="1">
			<?php submit_button( __( 'Create order', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function choose_customer( array $base, array|WP_Error $customers ): void {
		if ( is_wp_error( $customers ) ) {
			( new Staff_Screen() )->notice( $customers->get_error_message() );
			return;
		}
		if ( ! $customers ) {
			?>
			<p><a href="<?php echo esc_url( Staff::url( [ 'view' => 'customers', 'location' => $base['location'], 'step' => 'new' ] ) ); ?>"><?php esc_html_e( 'Add a customer at this location', 'rentalbench' ); ?></a></p>
			<?php
			return;
		}
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( Staff::PAGE ); ?>">
			<?php foreach ( $base as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<label for="rb-order-customer"><?php esc_html_e( 'Customer', 'rentalbench' ); ?></label>
			<select id="rb-order-customer" name="record" required>
				<option value=""><?php esc_html_e( 'Choose a customer', 'rentalbench' ); ?></option>
				<?php foreach ( $customers as $customer ) : ?>
					<option value="<?php echo esc_attr( $customer['id'] ); ?>"><?php echo esc_html( implode( ' · ', array_filter( [ $customer['name'], $customer['email_address'] ?? '' ] ) ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button button-primary"><?php esc_html_e( 'Continue', 'rentalbench' ); ?></button>
		</form>
		<?php
	}

	private static function address_fields( string $role, array $addresses, array $draft ): void {
		$addresses = array_filter( $addresses, static fn ( array $address ): bool => ! empty( $address[ 'use_for_' . $role ] ) );
		$choice    = $draft[ $role . '_customer_address_id' ] ?? null;
		if ( null !== $choice && ! in_array( $choice, array_column( $addresses, 'id' ), true ) ) {
			$choice = '';
		}
		$fields    = [
			'recipient_name' => __( 'Recipient name', 'rentalbench' ),
			'line1'          => __( 'Street address', 'rentalbench' ),
			'line2'          => __( 'Address line 2', 'rentalbench' ),
			'city'           => __( 'City', 'rentalbench' ),
			'region'         => __( 'Region', 'rentalbench' ),
			'postal_code'    => __( 'Postal code', 'rentalbench' ),
			'country'        => __( 'Country (two-letter code)', 'rentalbench' ),
		];
		?>
		<fieldset data-rb-address="<?php echo esc_attr( $role ); ?>">
			<legend><strong><?php echo esc_html( 'billing' === $role ? __( 'Billing address', 'rentalbench' ) : __( 'Delivery address', 'rentalbench' ) ); ?></strong></legend>
			<?php if ( $addresses ) : ?>
				<p>
					<label for="<?php echo esc_attr( 'rb-saved-' . $role ); ?>"><?php esc_html_e( 'Address', 'rentalbench' ); ?></label>
					<select id="<?php echo esc_attr( 'rb-saved-' . $role ); ?>" name="<?php echo esc_attr( $role . '_customer_address_id' ); ?>">
						<?php foreach ( $addresses as $address ) : ?>
							<option value="<?php echo esc_attr( $address['id'] ); ?>" <?php selected( null === $choice ? ! empty( $address[ 'default_for_' . $role ] ) : $choice === $address['id'] ); ?>>
								<?php echo esc_html( implode( ', ', array_filter( [ $address['company_name'] ?? $address['recipient_name'] ?? '', $address['line1'], $address['city'], $address['country'] ] ) ) ); ?>
							</option>
						<?php endforeach; ?>
						<option value="" <?php selected( '' === $choice ); ?>><?php esc_html_e( 'Enter an address for this order', 'rentalbench' ); ?></option>
					</select>
				</p>
			<?php endif; ?>
			<div data-rb-address-fields>
				<?php foreach ( $fields as $key => $label ) : ?>
					<p>
						<label for="<?php echo esc_attr( 'rb-' . $role . '-' . $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
						<input id="<?php echo esc_attr( 'rb-' . $role . '-' . $key ); ?>" name="<?php echo esc_attr( $role . '[' . $key . ']' ); ?>" class="regular-text" type="text" value="<?php echo esc_attr( $draft[ $role ][ $key ] ?? '' ); ?>"
							<?php if ( in_array( $key, [ 'line1', 'city', 'postal_code', 'country' ], true ) ) : ?>data-rb-required-address-field<?php endif; ?>
							<?php if ( 'country' === $key ) : ?>maxlength="2" pattern="[A-Za-z]{2}"<?php endif; ?>>
					</p>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<?php
	}

	private static function product_line( array $products, array $line = [] ): void {
		$selection = $line['selection'] ?? '';
		?>
		<p data-rb-order-line>
			<label>
				<?php esc_html_e( 'Product', 'rentalbench' ); ?>
				<select name="selection[]" required>
					<option value=""><?php esc_html_e( 'Choose a product', 'rentalbench' ); ?></option>
					<?php foreach ( $products as $product ) : ?>
						<?php if ( empty( $product['variants'] ) ) : ?>
							<option value="<?php echo esc_attr( $product['id'] ); ?>" <?php selected( $selection, $product['id'] ); ?>><?php echo esc_html( $product['name'] ); ?></option>
						<?php else : ?>
							<optgroup label="<?php echo esc_attr( $product['name'] ); ?>">
								<?php if ( 'rental' === $product['inventory_kind'] ) : ?>
									<option value="<?php echo esc_attr( $product['id'] ); ?>" <?php selected( $selection, $product['id'] ); ?>>
										<?php
										/* translators: %s is the rental product name. */
										echo esc_html( sprintf( __( '%s (without a variant)', 'rentalbench' ), $product['name'] ) );
										?>
									</option>
								<?php endif; ?>
								<?php foreach ( $product['variants'] as $variant ) : ?>
									<option value="<?php echo esc_attr( $product['id'] . ':' . $variant['id'] ); ?>" <?php selected( $selection, $product['id'] . ':' . $variant['id'] ); ?>><?php echo esc_html( implode( ' · ', array_filter( [ $product['name'], $variant['label'] ?? '', $variant['sku'] ?? '' ] ) ) ); ?></option>
								<?php endforeach; ?>
							</optgroup>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<?php esc_html_e( 'Quantity', 'rentalbench' ); ?>
				<input type="number" name="quantity[]" min="1" step="1" value="<?php echo esc_attr( $line['quantity'] ?? '1' ); ?>" class="small-text" required>
			</label>
			<button class="button" type="button" data-rb-order-remove hidden><?php esc_html_e( 'Remove product', 'rentalbench' ); ?></button>
			<span class="description rentalbench-order-line-quote" data-rb-order-line-quote hidden></span>
		</p>
		<?php
	}

	public static function check_availability( Api $api, string $token ): void {
		check_ajax_referer( self::AVAILABILITY_ACTION );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method || '' === $token ) {
			wp_send_json_error( [ 'message' => __( 'Connect RentalBench to check inventory.', 'rentalbench' ) ], 'POST' === $method ? 401 : 405 );
		}
		$location = isset( $_POST['location'] ) && is_string( $_POST['location'] ) ? Staff::uuid( sanitize_text_field( wp_unslash( $_POST['location'] ) ) ) : '';
		$starts   = isset( $_POST['starts_at'] ) && is_string( $_POST['starts_at'] ) ? sanitize_text_field( wp_unslash( $_POST['starts_at'] ) ) : '';
		$ends     = isset( $_POST['ends_at'] ) && is_string( $_POST['ends_at'] ) ? sanitize_text_field( wp_unslash( $_POST['ends_at'] ) ) : '';
		if ( '' === $location || ! self::valid_datetime( $starts ) || ! self::valid_datetime( $ends ) || $starts >= $ends ) {
			wp_send_json_error( [ 'message' => __( 'Choose a location, a rental start, and a later end.', 'rentalbench' ) ], 422 );
		}
		$result = $api->staff( 'GET', '/locations/' . $location . '/order_item_options', [ 'starts_at' => $starts, 'ends_at' => $ends ], $token );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], $result->get_error_data()['status'] ?? 502 );
		}
		wp_send_json_success( $result );
	}

	public static function create( Api $api, string $token, array $input, Credential_Store $credentials ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$customer = Staff::uuid( $input['customer'] ?? null );
		$params   = [ 'view' => 'orders', 'location' => $location, 'step' => 'new', 'record' => $customer ];
		$starts   = Staff::field( $input, 'starts_at' );
		$ends     = Staff::field( $input, 'ends_at' );
		$fulfill  = Staff::field( $input, 'fulfillment_type' );
		$payment  = Staff::field( $input, 'payment_method' );
		$items    = self::items( $input );
		if ( '' === $token || '' === $location || '' === $customer || '1' !== ( $input['complete'] ?? null ) ) {
			return [ __( 'Choose a location and customer, then submit the complete order form.', 'rentalbench' ), $params ];
		}
		$retry = static fn ( string|WP_Error $error ): array => [ $error, $params + self::save_form( $credentials, $token, $location, $customer, $input ) ];
		if ( ! self::valid_datetime( $starts ) || ! self::valid_datetime( $ends ) || $starts >= $ends ) {
			return $retry( __( 'Choose a rental start and a later end.', 'rentalbench' ) );
		}
		if ( ! $items || ! in_array( $fulfill, [ 'pickup', 'delivery' ], true ) || ! in_array( $payment, [ 'pay_on_pickup', 'deposit_payment', 'full_payment' ], true ) ) {
			return $retry( __( 'Choose valid items, quantities, fulfillment and payment.', 'rentalbench' ) );
		}
		$order = [
			'customer_id'      => $customer,
			'starts_at'        => $starts,
			'ends_at'          => $ends,
			'fulfillment_type' => $fulfill,
			'payment_method'   => $payment,
			'items'            => $items,
		];
		foreach ( 'delivery' === $fulfill ? [ 'billing', 'delivery' ] : [ 'billing' ] as $role ) {
			$address = self::address_input( $input, $role );
			if ( ! $address ) {
				return $retry( __( 'Choose saved addresses or enter the street, city, postal code and two-letter country code.', 'rentalbench' ) );
			}
			$order += $address;
		}

		$result = $api->staff( 'POST', '/locations/' . $location . '/orders', [ 'order' => $order ], $token );
		if ( is_wp_error( $result ) ) {
			if ( 'rentalbench_unavailable' === $result->get_error_code() ) {
				return [ __( 'WordPress could not confirm whether RentalBench created the order. Check Orders before submitting it again.', 'rentalbench' ), [ 'view' => 'orders', 'location' => $location ] ];
			}
			return 422 === ( $result->get_error_data()['status'] ?? null ) ? $retry( $result ) : [ $result, $params ];
		}
		return [ __( 'Order created.', 'rentalbench' ), [ 'view' => 'orders', 'location' => $location, 'order' => $result['id'] ] ];
	}

	private static function save_form( Credential_Store $credentials, string $token, string $location, string $customer, array $input ): array {
		$snapshot = [ 'lines' => [] ];
		foreach ( [ 'starts_at', 'ends_at', 'fulfillment_type', 'payment_method' ] as $key ) {
			$snapshot[ $key ] = Staff::field( $input, $key );
		}
		$selections = is_array( $input['selection'] ?? null ) ? $input['selection'] : [];
		$quantities = is_array( $input['quantity'] ?? null ) ? $input['quantity'] : [];
		foreach ( array_keys( $selections ) as $index ) {
			$snapshot['lines'][] = [ 'selection' => Staff::field( $selections, (string) $index ), 'quantity' => Staff::field( $quantities, (string) $index ) ];
		}
		foreach ( [ 'billing', 'delivery' ] as $role ) {
			$saved = $role . '_customer_address_id';
			$snapshot[ $saved ] = Staff::uuid( $input[ $saved ] ?? null );
			$source = is_array( $input[ $role ] ?? null ) ? $input[ $role ] : [];
			foreach ( self::ADDRESS_KEYS as $key ) {
				$snapshot[ $role ][ $key ] = Staff::field( $source, $key );
			}
		}
		$draft = wp_json_encode( $snapshot );
		if ( ! is_string( $draft ) || strlen( $draft ) > 64 * KB_IN_BYTES ) {
			return [];
		}
		$id   = bin2hex( random_bytes( 16 ) );
		$slot = self::draft_slot( $token, $location, $customer, $id );
		return $credentials->write( $slot, $draft, 5 * MINUTE_IN_SECONDS ) ? [ 'order_draft' => $id ] : [];
	}

	private static function recover_form( Credential_Store $credentials, string $token, string $location, string $customer ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read the user's encrypted retry state for this open form.
		$id = is_string( $_GET['order_draft'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['order_draft'] ) ) : '';
		if ( ! preg_match( '/\A[a-f0-9]{32}\z/', $id ) ) {
			return [];
		}
		$slot  = self::draft_slot( $token, $location, $customer, $id );
		$draft = $credentials->read( $slot );
		if ( '' !== $draft ) {
			$credentials->forget( $slot );
		}
		return json_decode( $draft, true ) ?? [];
	}

	private static function draft_slot( string $token, string $location, string $customer, string $id ): string {
		return 'order_draft:' . hash( 'sha256', $token ) . ':' . $location . ':' . $customer . ':' . $id;
	}

	private static function valid_datetime( string $value ): bool {
		if ( ! preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/', $value ) ) {
			return false;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, new \DateTimeZone( 'UTC' ) );
		return false !== $date && $value === $date->format( 'Y-m-d\TH:i' );
	}

	private static function items( array $input ): array {
		$selections = $input['selection'] ?? [];
		$quantities = $input['quantity'] ?? [];
		if ( ! is_array( $selections ) || ! is_array( $quantities ) || array_keys( $selections ) !== array_keys( $quantities ) ) {
			return [];
		}
		$items = [];
		foreach ( $selections as $index => $selection ) {
			$parts    = is_string( $selection ) ? explode( ':', $selection, 2 ) : [];
			$product  = Staff::uuid( $parts[0] ?? null );
			$variant  = Staff::uuid( $parts[1] ?? null );
			$quantity = $quantities[ $index ];
			if ( '' === $product || ( isset( $parts[1] ) && '' === $variant ) || ! is_string( $quantity ) || ! preg_match( '/\A[1-9][0-9]{0,8}\z/', $quantity ) ) {
				return [];
			}
			$items[ $selection ] ??= [ 'product_id' => $product, 'product_variant_id' => $variant, 'quantity' => 0 ];
			$items[ $selection ]['quantity'] += (int) $quantity;
			if ( $items[ $selection ]['quantity'] > 2147483647 ) {
				return [];
			}
		}
		return array_values( $items );
	}

	private static function address_input( array $input, string $role ): array {
		$saved = $input[ $role . '_customer_address_id' ] ?? '';
		if ( '' !== $saved ) {
			$id = Staff::uuid( $saved );
			return '' === $id ? [] : [ $role . '_customer_address_id' => $id ];
		}
		$source = $input[ $role ] ?? [];
		if ( ! is_array( $source ) ) {
			return [];
		}
		$address = [];
		foreach ( self::ADDRESS_KEYS as $key ) {
			$address[ $key ] = Staff::field( $source, $key );
		}
		if ( '' === $address['line1'] || '' === $address['city'] || '' === $address['postal_code'] || ! preg_match( '/\A[A-Za-z]{2}\z/', $address['country'] ) ) {
			return [];
		}
		$address['country'] = strtoupper( $address['country'] );
		return [ $role . '_address' => $address ];
	}

	public static function returnable( array $order ): bool {
		return 'active' === ( $order['recording_status'] ?? 'active' ) && in_array( 'return', $order['allowed_transitions'] ?? [], true ) && self::return_items( $order );
	}

	private static function return_items( array $order ): array {
		return array_filter( $order['items'] ?? [], static fn ( array $item ): bool => 'rental' === $item['inventory_kind'] && 'checked_out' === $item['status'] );
	}

	public static function show_return( array $location, array $order ): void {
		$back = Staff::url( [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order['id'] ] );
		?>
		<p><a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back to order', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Review return', 'rentalbench' ); ?></h2>
		<?php if ( ! self::returnable( $order ) ) : ?>
			<p><?php esc_html_e( 'This order has no items ready to return.', 'rentalbench' ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<p><?php echo esc_html( $order['customer_name'] ); ?></p>
		<p><?php esc_html_e( 'Review each checked-out item and confirm any deposit retention. RentalBench refunds eligible online deposits when the order return is complete.', 'rentalbench' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-rentalbench-order-form>
			<input type="hidden" name="action" value="rentalbench_staff_return_order">
			<input type="hidden" name="location" value="<?php echo esc_attr( $location['id'] ); ?>">
			<input type="hidden" name="order" value="<?php echo esc_attr( $order['id'] ); ?>">
			<?php wp_nonce_field( 'rentalbench_staff_return_order' ); ?>
			<?php foreach ( self::return_items( $order ) as $item ) : ?>
				<?php
				$prefix = 'items[' . $item['id'] . ']';
				$label  = implode( ' · ', array_filter( [ $item['product_name'], $item['variant_label'] ?? '', $item['sku'] ?? '' ] ) );
				?>
				<fieldset data-rb-return-item>
					<legend><strong><?php echo esc_html( $label ); ?></strong></legend>
					<p><label>
						<?php esc_html_e( 'Condition', 'rentalbench' ); ?>
						<select name="<?php echo esc_attr( $prefix . '[status]' ); ?>" required>
							<option value=""><?php esc_html_e( 'Choose a condition', 'rentalbench' ); ?></option>
							<option value="returned"><?php esc_html_e( 'Returned in good condition', 'rentalbench' ); ?></option>
							<option value="damaged"><?php esc_html_e( 'Damaged', 'rentalbench' ); ?></option>
							<option value="lost"><?php esc_html_e( 'Lost', 'rentalbench' ); ?></option>
						</select>
					</label></p>
					<p><label>
						<?php esc_html_e( 'Condition notes', 'rentalbench' ); ?><br>
						<textarea class="large-text" rows="2" name="<?php echo esc_attr( $prefix . '[return_condition_notes]' ); ?>"></textarea>
					</label></p>
					<p><label>
						<?php esc_html_e( 'Damage or loss charge', 'rentalbench' ); ?>
						<input type="number" min="0" max="9999999999.99" step="0.01" name="<?php echo esc_attr( $prefix . '[damage_charge_snapshot]' ); ?>" data-rb-damage-charge>
					</label></p>
					<p><label>
						<?php
						/* translators: %s is the amount and currency of the deposit. */
						echo esc_html( sprintf( __( 'Deposit to retain (base deposit %s)', 'rentalbench' ), number_format_i18n( (float) $item['deposit'], 2 ) . ' ' . strtoupper( $location['currency'] ?? '' ) ) );
						?>
						<input type="number" min="0" max="9999999999.99" step="0.01" name="<?php echo esc_attr( $prefix . '[deposit_retained_snapshot]' ); ?>" data-rb-retained>
					</label></p>
					<p><label>
						<?php esc_html_e( 'Retention reason', 'rentalbench' ); ?><br>
						<textarea class="large-text" rows="2" name="<?php echo esc_attr( $prefix . '[deposit_retention_reason]' ); ?>" data-rb-retention-reason></textarea>
					</label></p>
				</fieldset>
			<?php endforeach; ?>
			<input type="hidden" name="complete" value="1">
			<?php submit_button( __( 'Record return', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function return_order( Api $api, string $token, array $input ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$order_id = Staff::uuid( $input['order'] ?? null );
		$params   = [ 'view' => 'orders', 'location' => $location, 'order' => $order_id, 'step' => 'return' ];
		$rows     = $input['items'] ?? [];
		if ( '' === $token || '' === $location || '' === $order_id || '1' !== ( $input['complete'] ?? null ) || ! is_array( $rows ) ) {
			return [ __( 'Open the order again and submit the complete return form.', 'rentalbench' ), $params ];
		}

		$path  = '/locations/' . $location . '/orders/' . $order_id;
		$order = $api->staff( 'GET', $path, [], $token );
		if ( is_wp_error( $order ) ) {
			return [ $order, $params ];
		}
		$ids = array_column( self::return_items( $order ), 'id' );
		if ( ! self::returnable( $order ) || count( $rows ) !== count( $ids ) || array_diff( $ids, array_keys( $rows ) ) ) {
			return [ __( 'The checked-out items changed. Review the current order before recording a return.', 'rentalbench' ), $params ];
		}

		$items = [];
		foreach ( $ids as $id ) {
			$item = self::return_item_input( $id, $rows[ $id ] );
			if ( ! $item ) {
				return [ __( 'Choose a condition for every item and enter valid amounts. Add a reason for each retained deposit.', 'rentalbench' ), $params ];
			}
			$items[] = $item;
		}
		$result = $api->staff( 'POST', $path . '/return', [ 'order' => [ 'items' => $items ] ], $token );
		if ( is_wp_error( $result ) ) {
			return [ $result, $params ];
		}
		unset( $params['step'] );
		return [ __( 'Return recorded.', 'rentalbench' ), $params ];
	}

	private static function return_item_input( string $id, mixed $row ): array {
		if ( ! is_array( $row ) ) {
			return [];
		}
		$status = Staff::field( $row, 'status' );
		if ( ! in_array( $status, [ 'returned', 'damaged', 'lost' ], true ) ) {
			return [];
		}
		$condition = self::condition_input( $row, 'returned' !== $status );
		return $condition ? [ 'id' => $id, 'status' => $status ] + $condition : [];
	}

	public static function condition_input( array $row, bool $can_charge ): array {
		$charge = $row['damage_charge_snapshot'] ?? '';
		$retain = $row['deposit_retained_snapshot'] ?? '';
		$reason = Staff::notes( $row, 'deposit_retention_reason' );
		if ( ! self::valid_amount( $charge ) || ! self::valid_amount( $retain ) ||
			( '' !== $retain && (float) $retain > 0 && '' === $reason ) ||
			( ! $can_charge && '' !== $charge && (float) $charge > 0 )
		) {
			return [];
		}
		return [
			'return_condition_notes'    => Staff::notes( $row, 'return_condition_notes' ),
			'damage_charge_snapshot'    => $charge,
			'deposit_retained_snapshot' => $retain,
			'deposit_retention_reason'  => $reason,
		];
	}

	private static function valid_amount( mixed $value ): bool {
		return is_string( $value ) && ( '' === $value || preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', $value ) );
	}
}
