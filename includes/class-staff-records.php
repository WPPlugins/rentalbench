<?php
/**
 * Location customer records in WordPress admin.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Records {
	public static function show( array $location, string $step, string $id, string $entry, Api $api, string $token ): void {
		$base = [ 'view' => 'customers', 'location' => $location['id'] ];
		$path = '/locations/' . $location['id'] . '/customers';
		if ( 'new' === $step && '' === $id ) {
			self::customer_form( $base );
			return;
		}

		$archived = '' === $id && 'archived' === $step;
		$data     = $api->staff( 'GET', $path . ( '' === $id ? '' : '/' . $id ), $archived ? [ 'archived' => 'true' ] : [], $token );
		if ( is_wp_error( $data ) ) {
			( new Staff_Screen() )->notice( $data->get_error_message() );
		} elseif ( '' === $id ) {
			self::listing( $base, $data, $archived );
		} else {
			$status = $data['recording_status'] ?? 'active';
			if ( 'history' === $step ) {
				Staff_Record_History::show( $base + [ 'record' => $id ], $location, $data['name'], $data['history'] ?? [] );
			} elseif ( Staff_Comments::handles( $step ) ) {
				Staff_Comments::show( $base + [ 'record' => $id ], $data['name'], $step, $entry, 'active' === $status, $api, $token );
			} elseif ( 'active' === $status && 'custom-fields' === $step ) {
				Staff_Custom_Fields::show( $base + [ 'record' => $id ], $data );
			} elseif ( 'active' === $status && 'edit' === $step ) {
				self::customer_form( $base, $data );
			} elseif ( 'active' !== $status || ! Staff_Customer_Details::show( $base + [ 'record' => $id ], $data, $step, $entry ) ) {
				self::customer( $location, $base, $data, $status );
			}
		}
	}

	private static function listing( array $base, array $records, bool $archived ): void {
		?>
		<h2><?php echo esc_html( $archived ? __( 'Archived customers', 'rentalbench' ) : __( 'Customers', 'rentalbench' ) ); ?></h2>
		<p>
			<?php if ( $archived ) : ?>
				<a class="button" href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Active customers', 'rentalbench' ); ?></a>
			<?php else : ?>
				<a class="button button-primary" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'new' ] ) ); ?>"><?php esc_html_e( 'Add customer', 'rentalbench' ); ?></a>
				<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'archived' ] ) ); ?>"><?php esc_html_e( 'Archived customers', 'rentalbench' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
		if ( $archived ) {
			$records = array_filter( $records, static fn ( array $customer ): bool => 'trashed' === ( $customer['recording_status'] ?? '' ) );
		}
		?>
		<?php if ( ! $records ) : ?>
			<p><?php echo esc_html( $archived ? __( 'No archived customers at this location.', 'rentalbench' ) : __( 'No customers at this location.', 'rentalbench' ) ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Name', 'rentalbench' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Email', 'rentalbench' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Orders', 'rentalbench' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $records as $record ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( Staff::url( $base + [ 'record' => $record['id'] ] ) ); ?>"><?php echo esc_html( $record['name'] ); ?></a></td>
						<td><?php echo esc_html( $record['email_address'] ?? '' ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (int) $record['orders_count'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private static function customer( array $location, array $base, array $customer, string $status ): void {
		$active = 'active' === $status;
		$entry  = $base + [ 'record' => $customer['id'] ];
		$back   = $active ? $base : $base + [ 'step' => 'archived' ];
		?>
		<p><a href="<?php echo esc_url( Staff::url( $back ) ); ?>"><?php esc_html_e( 'Back to customers', 'rentalbench' ); ?></a></p>
		<h2><?php echo esc_html( $customer['name'] ); ?></h2>
		<?php Staff_Comments::link( $entry ); ?>
		<?php Staff_Record_History::link( $entry ); ?>
		<?php if ( $active ) : ?>
			<p><?php Staff_Custom_Fields::link( $entry ); ?></p>
			<p>
				<a class="button" href="<?php echo esc_url( Staff::url( $entry + [ 'step' => 'edit' ] ) ); ?>"><?php esc_html_e( 'Edit customer', 'rentalbench' ); ?></a>
				<a class="button button-primary" href="<?php echo esc_url( Staff::url( [ 'view' => 'orders', 'location' => $location['id'], 'step' => 'new', 'record' => $customer['id'] ] ) ); ?>"><?php esc_html_e( 'Create order for customer', 'rentalbench' ); ?></a>
				<?php if ( isset( $customer['recording_status'] ) ) : ?>
					<a class="button" href="<?php echo esc_url( Staff::url( $entry + [ 'step' => 'archive' ] ) ); ?>"><?php esc_html_e( 'Archive customer', 'rentalbench' ); ?></a>
				<?php endif; ?>
			</p>
		<?php elseif ( 'trashed' === $status ) : ?>
			<?php Staff_Customer_Details::action( $entry, 'restore_customer', '', __( 'Restore customer', 'rentalbench' ) ); ?>
		<?php endif; ?>
		<dl>
			<dt><strong><?php esc_html_e( 'Email', 'rentalbench' ); ?></strong></dt>
			<dd><?php echo esc_html( $customer['email_address'] ?? '' ); ?></dd>
			<dt><strong><?php esc_html_e( 'Phone', 'rentalbench' ); ?></strong></dt>
			<dd><?php echo esc_html( $customer['phone'] ?? '' ); ?></dd>
			<?php if ( ! empty( $customer['notes'] ) ) : ?>
				<dt><strong><?php esc_html_e( 'Notes', 'rentalbench' ); ?></strong></dt>
				<dd><?php echo nl2br( esc_html( $customer['notes'] ) ); ?></dd>
			<?php endif; ?>
		</dl>
		<?php Staff_Customer_Details::addresses( $entry, $customer['addresses'] ?? [], $active ); ?>
		<?php
		Staff_Customer_History::show( $location, $entry, $customer['orders'] ?? [], $customer['documents'] ?? [] );
	}

	private static function customer_form( array $base, array $customer = [] ): void {
		$id     = $customer['id'] ?? '';
		$back   = '' === $id ? $base : $base + [ 'record' => $id ];
		$fields = [
			'name'          => [ 'text', __( 'Name', 'rentalbench' ) ],
			'email_address' => [ 'email', __( 'Email', 'rentalbench' ) ],
			'phone'         => [ 'tel', __( 'Phone', 'rentalbench' ) ],
		];
		?>
		<p><a href="<?php echo esc_url( Staff::url( $back ) ); ?>"><?php esc_html_e( 'Cancel', 'rentalbench' ); ?></a></p>
		<h2><?php echo esc_html( '' === $id ? __( 'Add customer', 'rentalbench' ) : __( 'Edit customer', 'rentalbench' ) ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="rentalbench_staff_save_customer">
			<input type="hidden" name="location" value="<?php echo esc_attr( $base['location'] ); ?>">
			<input type="hidden" name="customer" value="<?php echo esc_attr( $id ); ?>">
			<?php wp_nonce_field( 'rentalbench_staff_save_customer' ); ?>
			<?php foreach ( $fields as $key => [ $type, $label ] ) : ?>
				<p>
					<label for="<?php echo esc_attr( 'rb-customer-' . $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
					<input id="<?php echo esc_attr( 'rb-customer-' . $key ); ?>" type="<?php echo esc_attr( $type ); ?>" class="regular-text" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $customer[ $key ] ?? '' ); ?>" <?php if ( 'name' === $key ) : ?>required<?php endif; ?>>
				</p>
			<?php endforeach; ?>
			<p>
				<label for="rb-customer-notes"><?php esc_html_e( 'Notes', 'rentalbench' ); ?></label><br>
				<textarea id="rb-customer-notes" class="large-text" rows="4" name="notes"><?php echo esc_textarea( $customer['notes'] ?? '' ); ?></textarea>
			</p>
			<?php submit_button( __( 'Save customer', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function save_customer( Api $api, string $token, array $input ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$id       = Staff::uuid( $input['customer'] ?? null );
		$base     = [ 'view' => 'customers', 'location' => $location ];
		if ( '' === $token || '' === $location || ( '' === $id && '' !== ( $input['customer'] ?? null ) ) ) {
			return [ __( 'Open the customer form at an assigned location.', 'rentalbench' ), $base ];
		}

		$form  = $base + ( '' === $id ? [ 'step' => 'new' ] : [ 'step' => 'edit', 'record' => $id ] );
		$name  = Staff::field( $input, 'name' );
		$email = Staff::field( $input, 'email_address' );
		if ( '' === $name || ( '' !== $email && ! is_email( $email ) ) ) {
			return [ __( 'Enter a name and a valid email address if the customer has one.', 'rentalbench' ), $form ];
		}

		$customer = [
			'name'          => $name,
			'email_address' => $email,
			'phone'         => Staff::field( $input, 'phone' ),
			'notes'         => Staff::notes( $input, 'notes' ),
		];
		$path = '/locations/' . $location . '/customers';
		$result = $api->staff( '' === $id ? 'POST' : 'PATCH', $path . ( '' === $id ? '' : '/' . $id ), [ 'customer' => $customer ], $token );
		if ( is_wp_error( $result ) ) {
			return [ $result, $form ];
		}

		return [ __( 'Customer saved.', 'rentalbench' ), $base + [ 'record' => $result['id'] ] ];
	}
}
