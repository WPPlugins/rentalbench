<?php
/**
 * WordPress forms for inventory changes.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Inventory_Forms {
	public static function product( array $base, array $product, array $profiles ): void {
		$existing = ! empty( $product['id'] );
		$rental   = 'rental' === $product['inventory_kind'];
		$title    = $existing ? __( 'Edit product', 'rentalbench' ) : ( $rental ? __( 'Add rental product', 'rentalbench' ) : __( 'Add consumable product', 'rentalbench' ) );
		$prices   = array_column( $product['pricing'] ?? [], 'price', 'cadence' );

		self::back( $base );
		?>
		<h2><?php echo esc_html( $title ); ?></h2>
		<?php self::open( $base, 'save_product' ); ?>
		<input type="hidden" name="inventory_kind" value="<?php echo esc_attr( $product['inventory_kind'] ); ?>">
		<?php self::text( 'name', __( 'Product name', 'rentalbench' ), $product['name'] ?? '', true ); ?>
		<p>
			<label for="rb-inventory-description"><?php esc_html_e( 'Description', 'rentalbench' ); ?></label><br>
			<textarea class="large-text" id="rb-inventory-description" name="description" rows="4"><?php echo esc_textarea( $product['description'] ?? '' ); ?></textarea>
		</p>
		<?php if ( $rental ) : ?>
			<fieldset>
				<legend><strong><?php esc_html_e( 'Rental rates', 'rentalbench' ); ?></strong></legend>
				<?php foreach ( self::cadences() as $key => $label ) : ?>
					<?php if ( isset( $prices[ $key ] ) ) : ?>
						<input type="hidden" name="<?php echo esc_attr( 'existing_rate_' . $key ); ?>" value="1">
					<?php endif; ?>
					<?php self::number( 'rate_' . $key, $label, (string) ( $prices[ $key ] ?? '' ), false, true ); ?>
				<?php endforeach; ?>
			</fieldset>
			<?php self::number( 'deposit', __( 'Deposit', 'rentalbench' ), (string) ( $product['deposit'] ?? '0' ), true, true ); ?>
		<?php else : ?>
			<?php self::number( 'sale_price', __( 'Unit sale price', 'rentalbench' ), (string) ( $product['sale_price'] ?? '' ), true, true ); ?>
			<?php if ( ! $existing ) : ?>
				<?php self::text( 'sku', __( 'Initial SKU', 'rentalbench' ), '', true ); ?>
				<?php self::number( 'quantity', __( 'Initial quantity on hand', 'rentalbench' ), '1', true ); ?>
			<?php endif; ?>
		<?php endif; ?>
		<?php
		$current  = $product['tax_profile_id'] ?? '';
		$choices  = [ '' => __( 'Use location tax rules', 'rentalbench' ) ];
		foreach ( $profiles as $profile ) {
			$choices[ $profile['id'] ] = $profile['name'];
		}
		if ( '' !== $current && ! isset( $choices[ $current ] ) ) {
			$choices[ $current ] = __( 'Current tax profile', 'rentalbench' );
		}
		self::select( 'tax_profile', __( 'Tax profile', 'rentalbench' ), $choices, $current );
		self::close( __( 'Save product', 'rentalbench' ) );
	}

	public static function variant( array $base, array $product, array $variant ): void {
		self::back( $base );
		?>
		<h2><?php echo esc_html( $variant ? __( 'Edit variant', 'rentalbench' ) : __( 'Add variant', 'rentalbench' ) ); ?></h2>
		<?php
		self::open( $base, 'save_variant', $variant['id'] ?? '' );
		self::text( 'name', __( 'Option name', 'rentalbench' ), $variant['name'] ?? '', true );
		self::text( 'value', __( 'Option value', 'rentalbench' ), $variant['value'] ?? '', true );
		self::text( 'sku', __( 'SKU', 'rentalbench' ), $variant['sku'] ?? '', 'consumable' === $product['inventory_kind'] );
		self::close( __( 'Save variant', 'rentalbench' ) );
	}

	public static function stock( array $base, array $variant ): void {
		self::back( $base );
		?>
		<h2><?php esc_html_e( 'Update stock', 'rentalbench' ); ?></h2>
		<p><?php echo esc_html( $variant['label'] ); ?></p>
		<?php
		self::open( $base, 'save_stock', $variant['id'] );
		self::number( 'quantity', __( 'Quantity on hand', 'rentalbench' ), (string) $variant['quantity_on_hand'], true );
		self::close( __( 'Save stock', 'rentalbench' ) );
	}

	public static function unit( array $base, array $product, array $unit ): void {
		$variants = [ '' => __( 'Choose a variant', 'rentalbench' ) ];
		foreach ( $product['variants'] ?? [] as $variant ) {
			$variants[ $variant['id'] ] = $variant['label'];
		}
		$assigned_variant = $unit['product_variant_id'] ?? '';
		if ( '' !== $assigned_variant && ! isset( $variants[ $assigned_variant ] ) ) {
			$variants[ $assigned_variant ] = $unit['variant_label'] ?? __( 'Current variant', 'rentalbench' );
		}
		$status = $unit['status'] ?? 'available';

		self::back( $base );
		?>
		<h2><?php echo esc_html( $unit ? __( 'Edit rental unit', 'rentalbench' ) : __( 'Add rental unit', 'rentalbench' ) ); ?></h2>
		<?php
		self::open( $base, 'save_unit', $unit['id'] ?? '' );
		if ( count( $variants ) > 1 ) {
			self::select( 'variant', __( 'Variant', 'rentalbench' ), $variants, $assigned_variant, true );
		}
		self::text( 'sku', __( 'SKU', 'rentalbench' ), $unit['sku'] ?? '', ! empty( $unit ) );
		if ( isset( self::manual_unit_statuses()[ $status ] ) ) {
			self::select( 'status', __( 'Status', 'rentalbench' ), self::manual_unit_statuses(), $status );
		} else {
			?>
			<p><?php echo esc_html( self::unit_status( $status ) ); ?></p>
			<?php
		}
		?>
		<p>
			<label for="rb-inventory-notes"><?php esc_html_e( 'Notes', 'rentalbench' ); ?></label><br>
			<textarea id="rb-inventory-notes" class="large-text" name="notes" rows="4"><?php echo esc_textarea( $unit['notes'] ?? '' ); ?></textarea>
		</p>
		<?php self::close( __( 'Save rental unit', 'rentalbench' ) ); ?>
		<?php
	}

	public static function category( array $base ): void {
		self::back( $base + [ 'step' => 'categories' ] );
		?>
		<h2><?php esc_html_e( 'Add category', 'rentalbench' ); ?></h2>
		<?php
		self::open( $base, 'save_category' );
		self::text( 'name', __( 'Category name', 'rentalbench' ), '', true );
		self::close( __( 'Save category', 'rentalbench' ) );
	}

	public static function assign_category( array $base, array $choices ): void {
		self::open( $base, 'assign_category' );
		self::select( 'category', __( 'Category', 'rentalbench' ), [ '' => __( 'Choose a category', 'rentalbench' ) ] + $choices, '', true );
		self::close( __( 'Add to product', 'rentalbench' ) );
	}

	public static function confirm( array $base, string $operation, string $entry, string $label, string $description ): void {
		self::back( 'delete_category' === $operation ? $base + [ 'step' => 'categories' ] : $base );
		?>
		<h2><?php echo esc_html( $label ); ?></h2>
		<p><?php echo esc_html( $description ); ?></p>
		<?php self::button( $base, $operation, $entry, $label ); ?>
		<?php
	}

	public static function button( array $base, string $operation, string $entry, string $label ): void {
		self::open( $base, $operation, $entry );
		?>
		<button class="button" type="submit"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	public static function cadences(): array {
		return [
			'day'   => __( 'Daily rate', 'rentalbench' ),
			'week'  => __( 'Weekly rate', 'rentalbench' ),
			'month' => __( 'Monthly rate', 'rentalbench' ),
			'year'  => __( 'Yearly rate', 'rentalbench' ),
		];
	}

	public static function manual_unit_statuses(): array {
		return [
			'available'   => __( 'Available', 'rentalbench' ),
			'maintenance' => __( 'Maintenance', 'rentalbench' ),
			'retired'     => __( 'Retired', 'rentalbench' ),
			'lost'        => __( 'Lost', 'rentalbench' ),
		];
	}

	public static function unit_status( string $status ): string {
		$statuses = self::manual_unit_statuses() + [
			'reserved'    => __( 'Reserved', 'rentalbench' ),
			'checked_out' => __( 'Checked out', 'rentalbench' ),
			'overdue'     => __( 'Overdue', 'rentalbench' ),
		];
		return $statuses[ $status ] ?? $status;
	}

	private static function open( array $base, string $operation, string $entry = '' ): void {
		$fields = [
			'action'    => 'rentalbench_staff_inventory',
			'operation' => $operation,
			'location'  => $base['location'],
			'product'   => $base['record'] ?? '',
			'entry'     => $entry,
		];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-rentalbench-inventory-form>
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'rentalbench_staff_inventory' ) ); ?>">
			<?php foreach ( $fields as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
		<?php
	}

	private static function close( string $label ): void {
		submit_button( $label );
		?>
		</form>
		<?php
	}

	private static function text( string $name, string $label, string $value, bool $required ): void {
		?>
		<p>
			<label for="<?php echo esc_attr( 'rb-inventory-' . $name ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<input id="<?php echo esc_attr( 'rb-inventory-' . $name ); ?>" name="<?php echo esc_attr( $name ); ?>" class="regular-text" type="text" value="<?php echo esc_attr( $value ); ?>" <?php if ( $required ) : ?>required<?php endif; ?>>
		</p>
		<?php
	}

	private static function number( string $name, string $label, string $value, bool $required, bool $money = false ): void {
		?>
		<p>
			<label for="<?php echo esc_attr( 'rb-inventory-' . $name ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<input id="<?php echo esc_attr( 'rb-inventory-' . $name ); ?>" name="<?php echo esc_attr( $name ); ?>" type="number" min="0"
				max="<?php echo esc_attr( $money ? '9999999999.99' : '2147483647' ); ?>" step="<?php echo esc_attr( $money ? '0.01' : '1' ); ?>"
				value="<?php echo esc_attr( $value ); ?>" <?php if ( $required ) : ?>required<?php endif; ?>>
		</p>
		<?php
	}

	private static function select( string $name, string $label, array $options, string $value, bool $required = false ): void {
		?>
		<p>
			<label for="<?php echo esc_attr( 'rb-inventory-' . $name ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<select id="<?php echo esc_attr( 'rb-inventory-' . $name ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php if ( $required ) : ?>required<?php endif; ?>>
				<?php foreach ( $options as $key => $option ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( (string) $key, $value ); ?>><?php echo esc_html( $option ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	private static function back( array $base ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Cancel', 'rentalbench' ); ?></a></p>
		<?php
	}
}
