<?php
/**
 * Exact rental unit actions by QR code or SKU.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Scans {
	private const EDITABLE = [ 'requested', 'reserved', 'approved' ];

	public static function available( array $order ): bool {
		return (bool) self::actions( $order );
	}

	public static function show( array $location, array $order, Credential_Store $credentials ): void {
		$base = self::order_page( $location['id'], $order['id'] );
		$actions = self::actions( $order );
		$slot = self::slot( $location['id'], $order['id'] );
		$attempt = json_decode( $credentials->read( $slot ), true );
		$retry = is_array( $attempt ) && '' !== Staff::uuid( $attempt['key'] ?? null );
		?>
		<p><a href="<?php echo esc_url( Staff::url( array_diff_key( $base, [ 'step' => true ] ) ) ); ?>"><?php esc_html_e( 'Back to order', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Scan rental unit', 'rentalbench' ); ?></h2>
		<p><?php echo esc_html( $order['customer_name'] ); ?></p>
		<?php
		if ( ! $actions && ! $retry ) {
			?>
			<p><?php esc_html_e( 'No scan actions are available for this order.', 'rentalbench' ); ?></p>
			<?php
			return;
		}
		$key = $retry ? $attempt['key'] : wp_generate_uuid4();
		Staff::form_open( 'item_scan', $base + [ 'key' => $key ] );
		?>
		<p>
			<label for="rb-scan-action"><?php esc_html_e( 'Action', 'rentalbench' ); ?></label><br>
			<select id="rb-scan-action" name="intent" required>
				<option value=""><?php esc_html_e( 'Choose an action', 'rentalbench' ); ?></option>
				<?php foreach ( $actions + ( $retry ? array_intersect_key( self::labels(), [ $attempt['intent'] => true ] ) : [] ) as $action => $label ) : ?>
					<option value="<?php echo esc_attr( $action ); ?>" <?php selected( $attempt['intent'] ?? '', $action ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="description"><?php esc_html_e( 'Scan a rental unit label, paste its QR code contents, or enter its exact SKU. If a scan completes the order return, RentalBench refunds any eligible online deposit.', 'rentalbench' ); ?></p>
		<div data-rb-scan-camera hidden
			data-rb-camera-error="<?php esc_attr_e( 'The camera could not start. Enter the SKU or paste the QR contents.', 'rentalbench' ); ?>"
			data-rb-camera-ready="<?php esc_attr_e( 'Point the camera at the rental unit label.', 'rentalbench' ); ?>"
			data-rb-camera-captured="<?php esc_attr_e( 'QR code captured. Choose an action and apply the scan.', 'rentalbench' ); ?>">
			<p class="rentalbench-staff-actions">
				<button class="button" type="button" data-rb-camera-start><?php esc_html_e( 'Use camera', 'rentalbench' ); ?></button>
				<button class="button" type="button" data-rb-camera-stop hidden><?php esc_html_e( 'Stop camera', 'rentalbench' ); ?></button>
			</p>
			<video class="rentalbench-scan-preview" aria-label="<?php esc_attr_e( 'Camera preview', 'rentalbench' ); ?>" playsinline muted hidden></video>
			<p role="status" data-rb-camera-status></p>
		</div>
		<p>
			<label for="rb-scan-sku"><?php esc_html_e( 'Rental unit SKU', 'rentalbench' ); ?></label><br>
			<input id="rb-scan-sku" name="sku" class="regular-text" type="text" maxlength="512" value="<?php echo esc_attr( $attempt['sku'] ?? '' ); ?>">
		</p>
		<p>
			<label for="rb-scan-payload"><?php esc_html_e( 'QR code contents', 'rentalbench' ); ?></label><br>
			<textarea id="rb-scan-payload" name="payload" class="large-text rentalbench-staff-compose" rows="3" maxlength="8192"><?php echo esc_textarea( $attempt['payload'] ?? '' ); ?></textarea>
		</p>
		<?php submit_button( __( 'Apply scan', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $input, Credential_Store $credentials ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$order    = Staff::uuid( $input['order'] ?? null );
		$key      = Staff::uuid( $input['key'] ?? null );
		$intent   = Staff::field( $input, 'intent' );
		$sku      = Staff::field( $input, 'sku' );
		$payload  = is_string( $input['payload'] ?? null ) ? trim( $input['payload'] ) : '';
		$page     = self::order_page( $location, $order );
		if ( '' === $token || '' === $location || '' === $order || '' === $key || ! isset( self::labels()[ $intent ] ) ) {
			return [ __( 'Open the order and choose a scan action.', 'rentalbench' ), $page ];
		}
		if ( ( '' === $sku ) === ( '' === $payload ) || strlen( $sku ) > 512 || strlen( $payload ) > 8192 ) {
			return [ __( 'Enter one rental unit SKU or QR code.', 'rentalbench' ), $page ];
		}
		// Treat captured contents as opaque data. RentalBench validates its format, type, and location.
		$result = $api->staff( 'POST', '/locations/' . $location . '/orders/' . $order . '/item_scans',
			[ 'intent' => $intent ] + ( '' === $sku ? [ 'payload' => $payload ] : [ 'sku' => $sku ] ), $token, 40, $key );
		$slot = self::slot( $location, $order );
		if ( is_wp_error( $result ) ) {
			if ( 'rentalbench_unavailable' === $result->get_error_code() ) {
				$attempt = wp_json_encode( [ 'key' => $key, 'intent' => $intent, 'sku' => $sku, 'payload' => $payload ] );
				if ( is_string( $attempt ) && $credentials->write( $slot, $attempt, 10 * MINUTE_IN_SECONDS ) ) {
					return [ __( 'WordPress could not confirm the scan. Retry with the same action and rental unit.', 'rentalbench' ), $page ];
				}
				return [ __( 'WordPress could not confirm the scan. Check the order before scanning again.', 'rentalbench' ), $page ];
			}
			$credentials->forget( $slot );
			return [ $result, $page ];
		}
		$credentials->forget( $slot );
		$sku = $result['product_item']['sku'] ?? '';
		$next = 'returned' === ( $result['order']['status'] ?? '' ) ? array_diff_key( $page, [ 'step' => true ] ) : $page;
		/* translators: %s is the exact rental unit SKU. */
		return [ sprintf( __( 'Scan recorded for %s.', 'rentalbench' ), $sku ), $next ];
	}

	private static function actions( array $order ): array {
		if ( 'active' !== ( $order['recording_status'] ?? 'active' ) ) {
			return [];
		}
		$labels = self::labels();
		$enabled = in_array( $order['status'] ?? '', self::EDITABLE, true ) ? [ 'add', 'remove' ] : [];
		foreach ( $order['items'] ?? [] as $item ) {
			if ( 'rental' === $item['inventory_kind'] && ! empty( $item['product_item_id'] ) ) {
				foreach ( [ 'reserve' => 'reservation', 'checkout' => 'checkout', 'return' => 'return' ] as $intent => $transition ) {
					if ( in_array( $transition, $item['allowed_transitions'] ?? [], true ) ) {
						$enabled[] = $intent;
					}
				}
			}
		}
		return array_intersect_key( $labels, array_fill_keys( $enabled, true ) );
	}

	private static function labels(): array {
		return [
			'add'      => __( 'Add to order', 'rentalbench' ),
			'remove'   => __( 'Remove from order', 'rentalbench' ),
			'reserve'  => __( 'Reserve', 'rentalbench' ),
			'checkout' => __( 'Check out', 'rentalbench' ),
			'return'   => __( 'Return', 'rentalbench' ),
		];
	}

	private static function order_page( string $location, string $order ): array {
		return [ 'view' => 'orders', 'location' => $location, 'order' => $order, 'step' => 'scan' ];
	}

	private static function slot( string $location, string $order ): string {
		return 'scan_retry:' . $location . ':' . $order;
	}
}
