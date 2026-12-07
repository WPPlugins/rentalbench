<?php
/**
 * Order assignment and archival in WordPress admin.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Order_Management {
	public static function show( array $location, array $order, string $step, Api $api, string $token ): void {
		$base = [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order['id'] ];
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to order', 'rentalbench' ); ?></a></p>
		<?php
		if ( ! self::active( $order ) ) {
			( new Staff_Screen() )->notice( __( 'This order is archived.', 'rentalbench' ) );
			return;
		}
		if ( 'archive' === $step ) {
			?>
			<h2><?php esc_html_e( 'Archive order', 'rentalbench' ); ?></h2>
			<p><?php esc_html_e( 'Archiving releases held stock and preserves the order history.', 'rentalbench' ); ?></p>
			<?php Staff::form_open( 'order_management', $base + [ 'operation' => 'archive' ] ); ?>
			<?php submit_button( __( 'Archive order', 'rentalbench' ) ); ?>
			</form>
			<?php
			return;
		}

		$collaborators = $api->staff( 'GET', '/locations/' . $location['id'] . '/collaborators', [], $token );
		?>
		<h2><?php esc_html_e( 'Assign order', 'rentalbench' ); ?></h2>
		<?php
		if ( is_wp_error( $collaborators ) ) {
			( new Staff_Screen() )->notice( $collaborators->get_error_message() );
			return;
		}
		Staff::form_open( 'order_management', $base + [ 'operation' => 'assignment' ] );
		?>
		<p>
			<label for="rb-order-assignee"><?php esc_html_e( 'Assigned to', 'rentalbench' ); ?></label><br>
			<select id="rb-order-assignee" name="assignee">
				<option value=""><?php esc_html_e( 'Unassigned', 'rentalbench' ); ?></option>
				<?php foreach ( $collaborators as $user ) : ?>
					<option value="<?php echo esc_attr( $user['id'] ); ?>" <?php selected( $order['assignee']['id'] ?? '', $user['id'] ); ?>><?php echo esc_html( $user['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php submit_button( __( 'Save assignment', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function summary( array $base, array $order ): void {
		?>
		<p>
			<?php
			/* translators: %s is the name of the assigned teammate. */
			echo esc_html( empty( $order['assignee']['name'] ) ? __( 'Unassigned', 'rentalbench' ) : sprintf( __( 'Assigned to %s', 'rentalbench' ), $order['assignee']['name'] ) );
			?>
		</p>
		<?php if ( self::active( $order ) ) : ?>
			<p>
				<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'assignment' ] ) ); ?>"><?php esc_html_e( 'Change assignment', 'rentalbench' ); ?></a> ·
				<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'archive' ] ) ); ?>"><?php esc_html_e( 'Archive order', 'rentalbench' ); ?></a>
			</p>
		<?php else : ?>
			<?php Staff::form_open( 'order_management', $base + [ 'operation' => 'restore' ] ); ?>
			<?php submit_button( __( 'Restore order', 'rentalbench' ), 'secondary' ); ?>
			</form>
		<?php endif; ?>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location  = Staff::uuid( $input['location'] ?? null );
		$order_id  = Staff::uuid( $input['order'] ?? null );
		$operation = Staff::field( $input, 'operation' );
		$base      = [ 'view' => 'orders', 'location' => $location, 'order' => $order_id ];
		if ( '' === $token || '' === $location || '' === $order_id || ! in_array( $operation, [ 'assignment', 'archive', 'restore' ], true ) ) {
			return [ __( 'Open the order again to make this change.', 'rentalbench' ), $base ];
		}
		$path = '/locations/' . $location . '/orders/' . $order_id;

		if ( 'assignment' === $operation ) {
			$assignee = Staff::uuid( $input['assignee'] ?? null );
			$edit     = $base + [ 'step' => 'assignment' ];
			if ( '' === $assignee && '' !== ( $input['assignee'] ?? null ) ) {
				return [ __( 'Choose an active teammate at this location or leave the order unassigned.', 'rentalbench' ), $edit ];
			}
			$result = $api->staff( '' === $assignee ? 'DELETE' : 'POST', $path . '/assignment', '' === $assignee ? [] : [ 'assignee_id' => $assignee ], $token );
			return is_wp_error( $result ) ? [ $result, $edit ] : [ __( 'Assignment saved.', 'rentalbench' ), $base ];
		}

		$result = $api->staff( 'archive' === $operation ? 'POST' : 'DELETE', $path . '/trash', [], $token );
		if ( is_wp_error( $result ) ) {
			return [ $result, $base ];
		}
		if ( 'archive' === $operation ) {
			return [ __( 'Order archived.', 'rentalbench' ), [ 'view' => 'orders', 'location' => $location, 'step' => 'archived' ] ];
		}
		return [ __( 'Order restored.', 'rentalbench' ), $base ];
	}

	private static function active( array $order ): bool {
		return 'active' === ( $order['recording_status'] ?? 'active' );
	}
}
