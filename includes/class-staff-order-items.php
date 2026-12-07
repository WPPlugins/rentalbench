<?php
/**
 * Individual order item operations in WordPress admin.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Order_Items {
	public static function show( array $location, array $order, string $id, string $action ): void {
		$base = self::order_page( $location['id'], $order['id'] );
		$item = self::find( $order, $id );
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to order', 'rentalbench' ); ?></a></p>
		<?php
		if ( ! $item ) {
			( new Staff_Screen() )->notice( __( 'This item does not belong to the order.', 'rentalbench' ) );
			return;
		}

		$detail = $base + [ 'step' => 'item-actions', 'entry' => $id ];
		$labels = self::labels( $item );
		$actions = self::actions( $order, $item );
		?>
		<h2><?php echo esc_html( implode( ' · ', array_filter( [ $item['product_name'], $item['variant_label'] ?? '', $item['sku'] ?? '' ] ) ) ); ?></h2>
		<p><strong><?php echo esc_html( Staff_Screen::status( $item['status'] ) ); ?></strong></p>
		<?php
		if ( '' !== $action && in_array( $action, $actions, true ) ) {
			self::form( $detail, $order, $item, $location, $action, $labels[ $action ] );
			return;
		}
		if ( '' !== $action ) {
			( new Staff_Screen() )->notice( __( 'That action is no longer available for this item.', 'rentalbench' ) );
		}
		self::condition_details( $item, $location );
		if ( $actions ) {
			?>
			<ul class="ul-disc">
				<?php foreach ( $actions as $available ) : ?>
					<li><a href="<?php echo esc_url( Staff::url( array_replace( $detail, [ 'step' => 'item-' . $available ] ) ) ); ?>"><?php echo esc_html( $labels[ $available ] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<?php
		}
	}

	private static function form( array $detail, array $order, array $item, array $location, string $action, string $label ): void {
		?>
		<h3><?php echo esc_html( $label ); ?></h3>
		<?php
		Staff::form_open( 'order_item', [
			'location' => $detail['location'],
			'order'    => $detail['order'],
			'entry'    => $detail['entry'],
			'operation' => $action,
		] );
		if ( 'checkout' === $action && 'rental' === $item['inventory_kind'] ) {
			self::textarea( 'checkout_condition_notes', __( 'Checkout condition notes', 'rentalbench' ) );
		}
		$inspection = in_array( $action, [ 'return', 'damage', 'loss' ], true );
		$has_return = (bool) array_intersect( array_column( $order['items'], 'status' ), [ 'returned', 'damaged', 'lost' ] );
		if ( $inspection || ( $has_return && ( 'cancellation' === $action || ( 'checkout' === $action && 'consumable' === $item['inventory_kind'] ) ) ) ) {
			?>
			<p class="description"><?php esc_html_e( 'If this completes the order return, RentalBench refunds any eligible online deposit after retention.', 'rentalbench' ); ?></p>
			<?php
		}
		if ( $inspection ) {
			self::textarea( 'return_condition_notes', __( 'Return condition notes', 'rentalbench' ) );
			if ( 'return' !== $action ) {
				self::amount_field( 'damage_charge_snapshot', __( 'Damage or loss charge', 'rentalbench' ), '9999999999.99' );
			}
			/* translators: %s is the item deposit with its currency. */
			$retention = sprintf( __( 'Deposit to retain (up to %s)', 'rentalbench' ), self::money( $item['deposit'], $location ) );
			self::amount_field( 'deposit_retained_snapshot', $retention, (string) $item['deposit'] );
			self::textarea( 'deposit_retention_reason', __( 'Reason for retaining a deposit', 'rentalbench' ) );
		}
		if ( 'cancellation' === $action ) {
			?>
			<p><?php esc_html_e( 'Cancel this item and release any stock held for it.', 'rentalbench' ); ?></p>
			<?php
		}
		?>
		<input type="hidden" name="complete" value="1">
		<p class="submit">
			<button class="button button-primary" type="submit"><?php echo esc_html( $label ); ?></button>
			<a class="button" href="<?php echo esc_url( Staff::url( $detail ) ); ?>"><?php esc_html_e( 'Back to item', 'rentalbench' ); ?></a>
		</p>
		</form>
		<?php
	}

	private static function textarea( string $name, string $label ): void {
		?>
		<p><label for="<?php echo esc_attr( 'rb-item-' . $name ); ?>"><?php echo esc_html( $label ); ?></label><br>
		<textarea id="<?php echo esc_attr( 'rb-item-' . $name ); ?>" name="<?php echo esc_attr( $name ); ?>" class="large-text" rows="2"></textarea></p>
		<?php
	}

	private static function amount_field( string $name, string $label, string $max ): void {
		?>
		<p><label for="<?php echo esc_attr( 'rb-item-' . $name ); ?>"><?php echo esc_html( $label ); ?></label><br>
		<input id="<?php echo esc_attr( 'rb-item-' . $name ); ?>" name="<?php echo esc_attr( $name ); ?>" type="number" min="0" max="<?php echo esc_attr( $max ); ?>" step="0.01"></p>
		<?php
	}

	private static function condition_details( array $item, array $location ): void {
		$details = array_filter( [
			__( 'Checkout condition', 'rentalbench' ) => $item['checkout_condition_notes'] ?? '',
			__( 'Return condition', 'rentalbench' )   => $item['return_condition_notes'] ?? '',
			__( 'Damage or loss charge', 'rentalbench' ) => (float) ( $item['damage_charge'] ?? 0 ) > 0 ? self::money( $item['damage_charge'], $location ) : '',
			__( 'Deposit retained', 'rentalbench' ) => (float) ( $item['deposit_retained'] ?? 0 ) > 0 ? self::money( $item['deposit_retained'], $location ) : '',
			__( 'Reason for retaining a deposit', 'rentalbench' ) => $item['deposit_retention_reason'] ?? '',
		] );
		if ( $details ) {
			?>
			<dl>
				<?php foreach ( $details as $label => $value ) : ?>
					<dt><strong><?php echo esc_html( $label ); ?></strong></dt>
					<dd><?php echo nl2br( esc_html( $value ) ); ?></dd>
				<?php endforeach; ?>
			</dl>
			<?php
		}
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$order_id = Staff::uuid( $input['order'] ?? null );
		$id       = Staff::uuid( $input['entry'] ?? null );
		$action   = Staff::field( $input, 'operation' );
		$detail   = self::order_page( $location, $order_id ) + [ 'step' => 'item-actions', 'entry' => $id ];
		if ( '' === $token || '' === $location || '' === $order_id || '' === $id || '1' !== ( $input['complete'] ?? null ) ) {
			return [ __( 'Open the order item and submit the complete form.', 'rentalbench' ), $detail ];
		}
		$path  = '/locations/' . $location . '/orders/' . $order_id;
		$order = $api->staff( 'GET', $path, [], $token );
		if ( is_wp_error( $order ) ) {
			return [ $order, $detail ];
		}
		$item = self::find( $order, $id );
		if ( ! in_array( $action, self::actions( $order, $item ), true ) ) {
			return [ __( 'That action is no longer available for this item.', 'rentalbench' ), $detail ];
		}
		$edit = array_replace( $detail, [ 'step' => 'item-' . $action ] );
		$payload = [];
		if ( in_array( $action, [ 'return', 'damage', 'loss' ], true ) ) {
			$payload = Staff_Orders::condition_input( $input, 'return' !== $action );
			if ( ! $payload || (float) $payload['deposit_retained_snapshot'] > (float) $item['deposit'] ) {
				return [ __( 'Enter valid amounts and give a reason for any retained deposit.', 'rentalbench' ), $edit ];
			}
		} elseif ( 'checkout' === $action && 'rental' === $item['inventory_kind'] ) {
			$payload = [ 'checkout_condition_notes' => Staff::notes( $input, 'checkout_condition_notes' ) ];
		}
		$result = $api->staff( 'POST', $path . '/order_items/' . $id . '/' . $action, $payload ? [ 'order_item' => $payload ] : [], $token, 40 );
		if ( is_wp_error( $result ) ) {
			if ( 'rentalbench_unavailable' === $result->get_error_code() ) {
				return [ __( 'WordPress could not confirm the item update. Review the current item before trying again.', 'rentalbench' ), $detail ];
			}
			return [ $result, $edit ];
		}
		return [ __( 'Order item updated.', 'rentalbench' ), $detail ];
	}

	private static function find( array $order, string $id ): array {
		foreach ( $order['items'] ?? [] as $item ) {
			if ( $id === $item['id'] ) {
				return $item;
			}
		}
		return [];
	}

	private static function actions( array $order, array $item ): array {
		if ( 'active' !== ( $order['recording_status'] ?? 'active' ) ) {
			return [];
		}
		return array_values( array_unique( array_intersect( $item['allowed_transitions'] ?? [], array_keys( self::labels( $item ) ) ) ) );
	}

	private static function labels( array $item ): array {
		return [
			'reservation'  => __( 'Reserve item', 'rentalbench' ),
			'checkout'     => 'consumable' === ( $item['inventory_kind'] ?? '' ) ? __( 'Fulfill item', 'rentalbench' ) : __( 'Check out item', 'rentalbench' ),
			'return'       => __( 'Return item', 'rentalbench' ),
			'damage'       => __( 'Mark item damaged', 'rentalbench' ),
			'loss'         => __( 'Mark item lost', 'rentalbench' ),
			'cancellation' => __( 'Cancel item', 'rentalbench' ),
		];
	}

	private static function order_page( string $location, string $order ): array {
		return [ 'view' => 'orders', 'location' => $location, 'order' => $order ];
	}

	private static function money( mixed $number, array $location ): string {
		return number_format_i18n( (float) $number, 2 ) . ' ' . strtoupper( $location['currency'] ?? '' );
	}
}
