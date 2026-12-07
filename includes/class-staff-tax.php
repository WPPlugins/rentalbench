<?php
/**
 * Location and workspace tax profiles and order item tax selection.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Tax {
	public static function show( array $location, string $step, string $entry, Api $api, string $token ): void {
		$base = [ 'view' => 'products', 'location' => $location['id'], 'step' => 'tax-profiles' ];
		if ( 'tax-new' === $step ) {
			self::form( $base, [] );
			return;
		}

		$profiles = $api->staff( 'GET', '/locations/' . $location['id'] . '/tax_profiles', [], $token );
		if ( is_wp_error( $profiles ) ) {
			( new Staff_Screen() )->notice( $profiles->get_error_message() );
			return;
		}
		if ( '' !== $entry ) {
			$profile = array_column( $profiles, null, 'id' )[ $entry ] ?? null;
			if ( null === $profile ) {
				( new Staff_Screen() )->notice( __( 'Choose a tax profile available at this location.', 'rentalbench' ) );
			} else {
				self::form( $base, $profile );
			}
			return;
		}

		?>
		<p><a href="<?php echo esc_url( Staff::url( [ 'view' => 'products', 'location' => $location['id'] ] ) ); ?>"><?php esc_html_e( 'Back to inventory', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Tax profiles', 'rentalbench' ); ?></h2>
		<p><a class="button button-primary" href="<?php echo esc_url( Staff::url( [ 'view' => 'products', 'location' => $location['id'], 'step' => 'tax-new' ] ) ); ?>"><?php esc_html_e( 'Add tax profile', 'rentalbench' ); ?></a></p>
		<?php if ( ! $profiles ) : ?>
			<p><?php esc_html_e( 'No tax profiles are available at this location.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Profile', 'rentalbench' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Rate', 'rentalbench' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Scope', 'rentalbench' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'rentalbench' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $profiles as $profile ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( Staff::url( $base + [ 'entry' => $profile['id'] ] ) ); ?>"><?php echo esc_html( $profile['name'] ); ?></a></td>
							<td><?php echo esc_html( empty( $profile['taxable'] ) ? __( 'Exempt', 'rentalbench' ) : number_format_i18n( (int) $profile['rate_bps'] / 100, 2 ) . '%' ); ?></td>
							<td><?php echo esc_html( empty( $profile['location_id'] ) ? __( 'Workspace', 'rentalbench' ) : $location['name'] ); ?></td>
							<td><?php echo esc_html( empty( $profile['active'] ) ? __( 'Inactive', 'rentalbench' ) : __( 'Active', 'rentalbench' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	private static function form( array $base, array $profile ): void {
		$id     = $profile['id'] ?? '';
		$values = $profile + [ 'taxable' => true, 'active' => true ];
		$fields = [
			'name'              => __( 'Profile name', 'rentalbench' ),
			'jurisdiction'      => __( 'Jurisdiction', 'rentalbench' ),
			'provider_tax_code' => __( 'Payment provider tax code', 'rentalbench' ),
			'exemption_reason'  => __( 'Exemption reason', 'rentalbench' ),
		];
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to tax profiles', 'rentalbench' ); ?></a></p>
		<h2><?php echo esc_html( '' === $id ? __( 'Add tax profile', 'rentalbench' ) : __( 'Edit tax profile', 'rentalbench' ) ); ?></h2>
		<?php Staff::form_open( 'tax_profile', [ 'location' => $base['location'], 'profile' => $id, 'operation' => 'save_profile' ] ); ?>
		<?php foreach ( $fields as $key => $label ) : ?>
			<p>
				<label for="<?php echo esc_attr( 'rb-tax-' . $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
				<input id="<?php echo esc_attr( 'rb-tax-' . $key ); ?>" name="<?php echo esc_attr( $key ); ?>" type="text" class="regular-text" value="<?php echo esc_attr( $values[ $key ] ?? '' ); ?>" <?php if ( 'name' === $key ) : ?>required<?php endif; ?>>
			</p>
		<?php endforeach; ?>
		<p>
			<label for="rb-tax-rate"><?php esc_html_e( 'Tax rate (%)', 'rentalbench' ); ?></label><br>
			<input id="rb-tax-rate" name="rate" type="number" min="0" max="21474836.47" step="0.01" value="<?php echo esc_attr( number_format( (int) ( $values['rate_bps'] ?? 0 ) / 100, 2, '.', '' ) ); ?>" required>
		</p>
		<?php if ( '' === $id ) : ?>
			<p>
				<label for="rb-tax-scope"><?php esc_html_e( 'Scope', 'rentalbench' ); ?></label><br>
				<select id="rb-tax-scope" name="scope">
					<option value="location"><?php esc_html_e( 'This location', 'rentalbench' ); ?></option>
					<option value="workspace"><?php esc_html_e( 'Entire workspace', 'rentalbench' ); ?></option>
				</select>
			</p>
		<?php endif; ?>
		<?php
		$flags = [
			'taxable'         => __( 'Taxable', 'rentalbench' ),
			'active'          => __( 'Active', 'rentalbench' ),
			'default_profile' => __( 'Default profile', 'rentalbench' ),
		];
		foreach ( $flags as $key => $label ) :
			?>
			<p><label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( ! empty( $values[ $key ] ) ); ?>> <?php echo esc_html( $label ); ?></label></p>
			<?php
		endforeach;
		submit_button( __( 'Save tax profile', 'rentalbench' ) );
		?>
		</form>
		<?php
	}

	public static function show_item( array $location, array $order, string $entry, Api $api, string $token ): void {
		$base = [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order['id'] ];
		$item = array_column( $order['items'] ?? [], null, 'id' )[ $entry ] ?? null;
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to order', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Order item tax', 'rentalbench' ); ?></h2>
		<?php
		if ( null === $item || 'active' !== ( $order['recording_status'] ?? 'active' ) ) {
			( new Staff_Screen() )->notice( __( 'Choose an item on an active order.', 'rentalbench' ) );
			return;
		}
		$profiles = $api->staff( 'GET', '/locations/' . $location['id'] . '/tax_profiles', [], $token );
		if ( is_wp_error( $profiles ) ) {
			( new Staff_Screen() )->notice( $profiles->get_error_message() );
			return;
		}
		$selected = $item['tax_profile_id'] ?? 'none';
		$profiles = array_filter( $profiles, static fn ( array $profile ): bool => ! empty( $profile['active'] ) );
		?>
		<p><?php echo esc_html( implode( ' · ', array_filter( [ $item['product_name'], $item['variant_label'] ?? '', $item['sku'] ?? '' ] ) ) ); ?></p>
		<?php if ( ! empty( $item['tax_profile_snapshot']['name'] ) ) : ?>
			<p>
				<?php
				/* translators: %s is the tax profile recorded on the order item. */
				echo esc_html( sprintf( __( 'Current tax profile: %s', 'rentalbench' ), $item['tax_profile_snapshot']['name'] ) );
				?>
			</p>
		<?php endif; ?>
		<?php Staff::form_open( 'tax_profile', [ 'location' => $location['id'], 'order' => $order['id'], 'entry' => $entry, 'operation' => 'item_tax' ] ); ?>
		<p>
			<label for="rb-order-tax-profile"><?php esc_html_e( 'Tax profile', 'rentalbench' ); ?></label><br>
			<select id="rb-order-tax-profile" name="profile" required>
				<option value=""><?php esc_html_e( 'Choose tax treatment', 'rentalbench' ); ?></option>
				<option value="none" <?php selected( 'none', $selected ); ?>><?php esc_html_e( 'No tax profile', 'rentalbench' ); ?></option>
				<?php foreach ( $profiles as $profile ) : ?>
					<option value="<?php echo esc_attr( $profile['id'] ); ?>" <?php selected( $profile['id'], $selected ); ?>>
						<?php echo esc_html( $profile['name'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php submit_button( __( 'Update item tax', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location  = Staff::uuid( $input['location'] ?? null );
		$operation = Staff::field( $input, 'operation' );
		$base      = [ 'view' => 'products', 'location' => $location, 'step' => 'tax-profiles' ];
		$invalid   = __( 'Open the tax form at an assigned location and try again.', 'rentalbench' );
		if ( '' === $token || '' === $location ) {
			return [ $invalid, $base ];
		}
		if ( 'item_tax' === $operation ) {
			return self::save_item( $api, $token, $location, $input );
		}
		$id = Staff::uuid( $input['profile'] ?? null );
		if ( 'save_profile' !== $operation || ( '' === $id && '' !== ( $input['profile'] ?? null ) ) ) {
			return [ $invalid, $base ];
		}

		$return  = '' === $id ? array_replace( $base, [ 'step' => 'tax-new' ] ) : $base + [ 'entry' => $id ];
		$name    = Staff::field( $input, 'name' );
		$rate    = Staff::field( $input, 'rate' );
		$payload = [];
		$scope   = Staff::field( $input, 'scope' );
		if ( '' === $name || ! preg_match( '/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $rate ) || ( '' === $id && ! in_array( $scope, [ 'location', 'workspace' ], true ) ) ) {
			return [ __( 'Enter a profile name and a valid nonnegative rate.', 'rentalbench' ), $return ];
		}
		[ $whole, $fraction ] = array_pad( explode( '.', $rate, 2 ), 2, '0' );
		$bps = (int) $whole * 100 + (int) str_pad( $fraction, 2, '0' );
		if ( $bps > 2147483647 ) {
			return [ __( 'The tax rate is too large.', 'rentalbench' ), $return ];
		}
		foreach ( [ 'jurisdiction', 'provider_tax_code', 'exemption_reason' ] as $key ) {
			$payload[ $key ] = Staff::field( $input, $key );
		}
		foreach ( [ 'taxable', 'active', 'default_profile' ] as $key ) {
			$payload[ $key ] = '1' === ( $input[ $key ] ?? null );
		}
		$payload += [ 'name' => $name, 'rate_bps' => $bps ];
		if ( '' === $id ) {
			$payload['location_scoped'] = 'location' === $scope;
		}
		$result = $api->staff( '' === $id ? 'POST' : 'PATCH', '/locations/' . $location . '/tax_profiles' . ( '' === $id ? '' : '/' . $id ), [ 'tax_profile' => $payload ], $token );
		return is_wp_error( $result ) ? [ $result, $return ] : [ __( 'Tax profile saved.', 'rentalbench' ), $base ];
	}

	private static function save_item( Api $api, string $token, string $location, array $input ): array {
		$order   = Staff::uuid( $input['order'] ?? null );
		$entry   = Staff::uuid( $input['entry'] ?? null );
		$profile = Staff::field( $input, 'profile' );
		$base    = [ 'view' => 'orders', 'location' => $location, 'order' => $order, 'step' => 'item-tax', 'entry' => $entry ];
		if ( '' === $order || '' === $entry || ( 'none' !== $profile && '' === Staff::uuid( $profile ) ) ) {
			return [ __( 'Choose an order item and its tax treatment.', 'rentalbench' ), $base ];
		}
		$path   = '/locations/' . $location . '/orders/' . $order . '/order_items/' . $entry . '/tax';
		$result = $api->staff( 'PATCH', $path, [ 'order_item' => [ 'tax_profile_id' => $profile ] ], $token );
		return [ is_wp_error( $result ) ? $result : __( 'Item tax updated.', 'rentalbench' ), $base ];
	}
}
