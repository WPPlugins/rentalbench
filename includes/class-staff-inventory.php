<?php
/**
 * Location inventory management in WordPress admin.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Inventory {
	private readonly array $base;
	private readonly string $path;

	public function __construct( private readonly Api $api, private readonly string $token, string $location ) {
		$this->base = [ 'view' => 'products', 'location' => $location ];
		$this->path = '/locations/' . $location;
	}

	public function show( array $location, string $step, string $id, string $entry, string $image ): void {
		if ( '' !== $id ) {
			$this->show_product( $location, $step, $id, $entry, $image );
		} elseif ( 'new-rental' === $step || 'new-consumable' === $step ) {
			$this->product_form( $this->base, [ 'inventory_kind' => substr( $step, 4 ) ] );
		} elseif ( 'new-category' === $step ) {
			Staff_Inventory_Forms::category( $this->base );
		} elseif ( 'delete-category' === $step && '' !== $entry ) {
			$this->confirm_category_deletion( $entry );
		} elseif ( 'categories' === $step ) {
			$this->categories();
		} else {
			$this->listing( 'archived' === $step );
		}
	}

	private function listing( bool $archived ): void {
		?>
		<h2><?php echo esc_html( $archived ? __( 'Archived products', 'rentalbench' ) : __( 'Inventory', 'rentalbench' ) ); ?></h2>
		<p>
			<?php if ( $archived ) : ?>
				<a class="button" href="<?php echo esc_url( Staff::url( $this->base ) ); ?>"><?php esc_html_e( 'Active inventory', 'rentalbench' ); ?></a>
			<?php else : ?>
				<a class="button button-primary" href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'new-rental' ] ) ); ?>"><?php esc_html_e( 'Add rental product', 'rentalbench' ); ?></a>
				<a class="button" href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'new-consumable' ] ) ); ?>"><?php esc_html_e( 'Add consumable product', 'rentalbench' ); ?></a>
				<a class="button" href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'archived' ] ) ); ?>"><?php esc_html_e( 'Archived products', 'rentalbench' ); ?></a>
				<a class="button" href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'categories' ] ) ); ?>"><?php esc_html_e( 'Manage categories', 'rentalbench' ); ?></a>
				<a class="button" href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'imports' ] ) ); ?>"><?php esc_html_e( 'Inventory imports', 'rentalbench' ); ?></a>
				<a class="button" href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'tax-profiles' ] ) ); ?>"><?php esc_html_e( 'Tax profiles', 'rentalbench' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
		$products = $this->api->staff( 'GET', $this->path . '/products', $archived ? [ 'archived' => 'true' ] : [], $this->token );
		if ( is_wp_error( $products ) ) {
			( new Staff_Screen() )->notice( $products->get_error_message() );
			return;
		}
		if ( $archived && $products && count( array_filter( $products, static fn ( array $product ): bool => 'trashed' === ( $product['recording_status'] ?? '' ) ) ) !== count( $products ) ) {
			( new Staff_Screen() )->notice( __( 'Archived inventory is unavailable from RentalBench.', 'rentalbench' ) );
			return;
		}
		if ( ! $products ) {
			?>
			<p><?php echo esc_html( $archived ? __( 'No archived products at this location.', 'rentalbench' ) : __( 'No products at this location.', 'rentalbench' ) ); ?></p>
			<?php
			return;
		}
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Product', 'rentalbench' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'rentalbench' ); ?></th>
					<?php if ( ! $archived ) : ?>
						<th scope="col"><?php esc_html_e( 'Available', 'rentalbench' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Total stock', 'rentalbench' ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $products as $product ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( Staff::url( $this->base + [ 'record' => $product['id'] ] ) ); ?>"><?php echo esc_html( $product['name'] ); ?></a></td>
						<td><?php echo esc_html( 'rental' === $product['inventory_kind'] ? __( 'Rental', 'rentalbench' ) : __( 'Consumable', 'rentalbench' ) ); ?></td>
						<?php if ( ! $archived ) : ?>
							<td><?php echo esc_html( number_format_i18n( (int) $product['available_count'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $product['total_count'] ) ); ?></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function show_product( array $location, string $step, string $id, string $entry, string $image ): void {
		$base    = $this->base + [ 'record' => $id ];
		$product = $this->api->staff( 'GET', $this->path . '/products/' . $id, [], $this->token );
		if ( is_wp_error( $product ) ) {
			( new Staff_Screen() )->notice( $product->get_error_message() );
			return;
		}

		$status = $product['recording_status'] ?? 'active';
		if ( 'history' === $step ) {
			Staff_Record_History::show( $base, $location, $product['name'], $product['history'] ?? [] );
			return;
		}
		if ( Staff_Comments::handles( $step ) ) {
			Staff_Comments::show( $base, $product['name'], $step, $entry, 'active' === $status, $this->api, $this->token );
			return;
		}
		if ( 'active' !== $status ) {
			?>
			<p><a href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'archived' ] ) ); ?>"><?php esc_html_e( 'Back to archived products', 'rentalbench' ); ?></a></p>
			<h2><?php echo esc_html( $product['name'] ); ?></h2>
			<?php Staff_Comments::link( $base ); ?>
			<?php Staff_Record_History::link( $base ); ?>
			<?php
			if ( 'trashed' === $status ) {
				Staff_Inventory_Forms::button( $base, 'restore_product', '', __( 'Restore product', 'rentalbench' ) );
			}
			return;
		}

		$variants = array_column( $product['variants'] ?? [], null, 'id' );
		$units    = array_column( $product['items'] ?? [], null, 'id' );
		$variant  = $variants[ $entry ] ?? [];
		$unit     = $units[ $entry ] ?? [];
		if ( 'custom-fields' === $step && ( '' === $entry || $unit ) ) {
			Staff_Custom_Fields::show( $unit ? $base + [ 'entry' => $entry ] : $base, $unit ?: $product );
		} elseif ( 'bookings' === $step && 'rental' === $product['inventory_kind'] ) {
			Staff_Product_Bookings::show( $base, $product['name'], $this->api, $this->token );
		} elseif ( 'edit' === $step ) {
			$this->product_form( $base, $product );
		} elseif ( 'images' === $step && ( '' === $entry || $variant ) ) {
			Staff_Inventory_Images::show( $variant ? $base + [ 'entry' => $entry ] : $base, $product, $variant, $image );
		} elseif ( 'new-variant' === $step || ( 'edit-variant' === $step && $variant ) ) {
			Staff_Inventory_Forms::variant( $base, $product, $variant );
		} elseif ( 'stock' === $step && isset( $variant['quantity_on_hand'] ) ) {
			Staff_Inventory_Forms::stock( $base, $variant );
		} elseif ( 'rental' === $product['inventory_kind'] && ( 'new-unit' === $step || ( 'edit-unit' === $step && $unit ) ) ) {
			Staff_Inventory_Forms::unit( $base, $product, $unit );
		} elseif ( 'archive' === $step && 'active' === ( $product['recording_status'] ?? '' ) ) {
			Staff_Inventory_Forms::confirm( $base, 'archive_product', '', __( 'Archive product', 'rentalbench' ), __( 'This hides the product and its stock at this location. You can restore it from Archived products.', 'rentalbench' ) );
		} elseif ( 'archive-variant' === $step && $variant ) {
			Staff_Inventory_Forms::confirm( $base, 'archive_variant', $entry, __( 'Archive variant', 'rentalbench' ), __( 'This hides the variant and its rental units at this location. You can restore it from the product.', 'rentalbench' ) );
		} elseif ( 'archive-unit' === $step && $unit ) {
			Staff_Inventory_Forms::confirm( $base, 'archive_unit', $entry, __( 'Archive rental unit', 'rentalbench' ), __( 'This hides the unit from active stock. You can restore it from the product.', 'rentalbench' ) );
		} else {
			$this->product_details( $base, $product );
		}
	}

	private function product_form( array $base, array $product ): void {
		$profiles = $this->api->staff( 'GET', $this->path . '/tax_profiles', [], $this->token );
		if ( is_wp_error( $profiles ) ) {
			( new Staff_Screen() )->notice( $profiles->get_error_message() );
			return;
		}
		Staff_Inventory_Forms::product( $base, $product, $profiles );
	}

	private function product_details( array $base, array $product ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $this->base ) ); ?>"><?php esc_html_e( 'Back to inventory', 'rentalbench' ); ?></a></p>
		<h2><?php echo esc_html( $product['name'] ); ?></h2>
		<?php Staff_Comments::link( $base ); ?>
		<?php Staff_Record_History::link( $base ); ?>
		<p><?php Staff_Custom_Fields::link( $base ); ?></p>
		<?php if ( ! empty( $product['description'] ) ) : ?>
			<p><?php echo nl2br( esc_html( wp_strip_all_tags( $product['description'] ) ) ); ?></p>
		<?php endif; ?>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'edit' ] ) ); ?>"><?php esc_html_e( 'Edit product', 'rentalbench' ); ?></a>
			<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'images' ] ) ); ?>"><?php esc_html_e( 'Product images', 'rentalbench' ); ?></a>
			<?php if ( 'active' === ( $product['recording_status'] ?? '' ) ) : ?>
				<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'archive' ] ) ); ?>"><?php esc_html_e( 'Archive product', 'rentalbench' ); ?></a>
			<?php endif; ?>
		</p>
		<p>
			<?php
			/* translators: 1: available stock, 2: total stock. */
			echo esc_html( sprintf( __( '%1$s available out of %2$s in stock', 'rentalbench' ), number_format_i18n( (int) $product['available_count'] ), number_format_i18n( (int) $product['total_count'] ) ) );
			?>
		</p>
		<?php $this->product_categories( $base, $product ); ?>
		<h3><?php esc_html_e( 'Variants', 'rentalbench' ); ?></h3>
		<p><a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'new-variant' ] ) ); ?>"><?php esc_html_e( 'Add variant', 'rentalbench' ); ?></a></p>
		<?php $this->entries( $base, $product['variants'] ?? [], 'variant' ); ?>
		<?php $this->archived_entries( $base, $product['archived_variants'] ?? [], 'variant' ); ?>
		<?php if ( 'rental' === $product['inventory_kind'] ) : ?>
			<h3><?php esc_html_e( 'Rental units', 'rentalbench' ); ?></h3>
			<p>
				<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'new-unit' ] ) ); ?>"><?php esc_html_e( 'Add rental unit', 'rentalbench' ); ?></a>
				<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'bookings' ] ) ); ?>"><?php esc_html_e( 'View bookings', 'rentalbench' ); ?></a>
			</p>
			<?php $this->entries( $base, $product['items'] ?? [], 'unit' ); ?>
			<?php $this->archived_entries( $base, $product['archived_items'] ?? [], 'unit' ); ?>
		<?php endif; ?>
		<?php
	}

	private function entries( array $base, array $entries, string $kind ): void {
		if ( ! $entries ) {
			return;
		}
		?>
		<ul class="ul-disc">
			<?php foreach ( $entries as $item ) : ?>
				<?php $target = $base + [ 'entry' => $item['id'] ]; ?>
				<li>
					<?php echo esc_html( $this->entry_label( $item ) ); ?>
					<?php if ( isset( $item['status'] ) ) : ?>
						<?php echo esc_html( Staff_Inventory_Forms::unit_status( $item['effective_status'] ?? $item['status'] ) ); ?>
					<?php endif; ?>
					<?php if ( isset( $item['available_quantity'] ) ) : ?>
						<?php
						/* translators: 1: available units, 2: total units. */
						echo esc_html( sprintf( __( '%1$s available out of %2$s', 'rentalbench' ), number_format_i18n( (int) $item['available_quantity'] ), number_format_i18n( (int) $item['quantity_on_hand'] ) ) );
						?>
						<a href="<?php echo esc_url( Staff::url( $target + [ 'step' => 'stock' ] ) ); ?>"><?php esc_html_e( 'Update stock', 'rentalbench' ); ?></a>
					<?php endif; ?>
					<a href="<?php echo esc_url( Staff::url( $target + [ 'step' => 'edit-' . $kind ] ) ); ?>"><?php echo esc_html( 'variant' === $kind ? __( 'Edit variant', 'rentalbench' ) : __( 'Edit rental unit', 'rentalbench' ) ); ?></a>
					<?php if ( 'variant' === $kind ) : ?>
						<a href="<?php echo esc_url( Staff::url( $target + [ 'step' => 'images' ] ) ); ?>"><?php esc_html_e( 'Variant images', 'rentalbench' ); ?></a>
					<?php else : ?>
						<?php Staff_Custom_Fields::link( $target ); ?>
					<?php endif; ?>
					<a href="<?php echo esc_url( Staff::url( $target + [ 'step' => 'archive-' . $kind ] ) ); ?>"><?php echo esc_html( 'variant' === $kind ? __( 'Archive variant', 'rentalbench' ) : __( 'Archive rental unit', 'rentalbench' ) ); ?></a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private function archived_entries( array $base, array $entries, string $kind ): void {
		if ( ! $entries ) {
			return;
		}
		?>
		<h4><?php echo esc_html( 'variant' === $kind ? __( 'Archived variants', 'rentalbench' ) : __( 'Archived rental units', 'rentalbench' ) ); ?></h4>
		<ul class="ul-disc">
			<?php foreach ( $entries as $item ) : ?>
				<li>
					<?php echo esc_html( $this->entry_label( $item ) ); ?>
					<?php Staff_Inventory_Forms::button( $base, 'restore_' . $kind, $item['id'], __( 'Restore', 'rentalbench' ) ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private function entry_label( array $item ): string {
		return implode( ' · ', array_filter( [ $item['label'] ?? $item['variant_label'] ?? '', $item['sku'] ?? '' ] ) );
	}

	private function product_categories( array $base, array $product ): void {
		$all = $this->api->staff( 'GET', $this->path . '/categories', [], $this->token );
		?>
		<h3><?php esc_html_e( 'Categories', 'rentalbench' ); ?></h3>
		<?php if ( ! empty( $product['categories'] ) ) : ?>
			<?php $memberships = array_column( $product['categorizations'] ?? [], 'id', 'category_id' ); ?>
			<ul class="ul-disc">
				<?php foreach ( $product['categories'] as $category ) : ?>
					<li>
						<?php echo esc_html( $category['name'] ); ?>
						<?php if ( isset( $memberships[ $category['id'] ] ) ) : ?>
							<?php Staff_Inventory_Forms::button( $base, 'remove_category', $memberships[ $category['id'] ], __( 'Remove from product', 'rentalbench' ) ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
		if ( is_wp_error( $all ) ) {
			( new Staff_Screen() )->notice( $all->get_error_message() );
			return;
		}
		$assigned  = array_column( $product['categories'] ?? [], 'name', 'id' );
		$available = array_diff_key( array_column( $all, 'name', 'id' ), $assigned );
		if ( $available ) {
			Staff_Inventory_Forms::assign_category( $base, $available );
		} elseif ( ! $all ) {
			?>
			<p><a href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'new-category' ] ) ); ?>"><?php esc_html_e( 'Add a category', 'rentalbench' ); ?></a></p>
			<?php
		}
	}

	private function categories(): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $this->base ) ); ?>"><?php esc_html_e( 'Back to inventory', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Categories', 'rentalbench' ); ?></h2>
		<p><a class="button button-primary" href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'new-category' ] ) ); ?>"><?php esc_html_e( 'Add category', 'rentalbench' ); ?></a></p>
		<?php
		$categories = $this->api->staff( 'GET', $this->path . '/categories', [], $this->token );
		if ( is_wp_error( $categories ) ) {
			( new Staff_Screen() )->notice( $categories->get_error_message() );
			return;
		}
		?>
		<ul class="ul-disc">
			<?php foreach ( $categories as $category ) : ?>
				<li>
					<?php echo esc_html( $category['name'] ); ?>
					<a href="<?php echo esc_url( Staff::url( $this->base + [ 'step' => 'delete-category', 'entry' => $category['id'] ] ) ); ?>"><?php esc_html_e( 'Delete category', 'rentalbench' ); ?></a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private function confirm_category_deletion( string $id ): void {
		$category = $this->api->staff( 'GET', $this->path . '/categories/' . $id, [], $this->token );
		if ( is_wp_error( $category ) ) {
			( new Staff_Screen() )->notice( $category->get_error_message() );
			return;
		}
		/* translators: %s is the category name. */
		$description = sprintf( __( 'Deleting %s removes it from products across the workspace. Products and their stock stay in inventory.', 'rentalbench' ), $category['name'] );
		Staff_Inventory_Forms::confirm( $this->base, 'delete_category', $id, __( 'Delete category', 'rentalbench' ), $description );
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location  = Staff::uuid( $input['location'] ?? null );
		$product   = Staff::uuid( $input['product'] ?? null );
		$entry     = Staff::uuid( $input['entry'] ?? null );
		$operation = Staff::field( $input, 'operation' );
		$invalid   = __( 'Open the inventory form at an assigned location and check the values.', 'rentalbench' );
		$base      = [ 'view' => 'products', 'location' => $location ];
		if ( '' === $token || '' === $location ||
			( '' === $product && '' !== ( $input['product'] ?? null ) ) ||
			( '' === $entry && '' !== ( $input['entry'] ?? null ) )
		) {
			return [ $invalid, $base ];
		}

		$inventory = new self( $api, $token, $location );
		if ( '' !== $product ) {
			$base += [ 'record' => $product ];
		}
		if ( 'save_product' === $operation ) {
			return $inventory->save_product( $base, $product, $input );
		}

		$command = '' === $product ? self::category_command( $operation, $entry, $input ) : self::product_command( $operation, $product, $entry, $input );
		if ( ! $command ) {
			return [ $invalid, $base ];
		}

		[ $method, $path, $body, $message, $step ] = $command;
		$result = $api->staff( $method, $inventory->path . $path, $body, $token );
		if ( is_wp_error( $result ) ) {
			$return = '' === $step ? $base : $base + [ 'step' => $step, 'entry' => $entry ];
			return [ $result, $return ];
		}
		if ( 'archive_product' === $operation ) {
			return [ $message, $inventory->base + [ 'step' => 'archived' ] ];
		}
		if ( '' === $product ) {
			$base += [ 'step' => 'categories' ];
		}
		return [ $message, $base ];
	}

	private function save_product( array $base, string $id, array $input ): array {
		$kind    = Staff::field( $input, 'inventory_kind' );
		$new     = '' === $id;
		$payload = self::product_attributes( $input, $kind, $new );
		$return  = $base + [ 'step' => $new ? ( 'consumable' === $kind ? 'new-consumable' : 'new-rental' ) : 'edit' ];
		if ( ! $payload ) {
			$message = 'consumable' === $kind
				? __( 'Enter a product name, unit sale price, and valid initial stock details.', 'rentalbench' )
				: __( 'Enter a product name and valid amounts. Rental products need at least one rate.', 'rentalbench' );
			return [ $message, $return ];
		}

		$result = $this->api->staff( $new ? 'POST' : 'PATCH', $this->path . '/products' . ( $new ? '' : '/' . $id ), [ 'product' => $payload ], $this->token );
		if ( is_wp_error( $result ) ) {
			if ( $new && 'rentalbench_unavailable' === $result->get_error_code() ) {
				return [ __( 'WordPress could not confirm whether RentalBench created the product. Check Inventory before submitting again.', 'rentalbench' ), $base ];
			}
			return [ $result, $return ];
		}
		return [ __( 'Product saved.', 'rentalbench' ), $base + [ 'record' => $result['id'] ] ];
	}

	private static function product_attributes( array $input, string $kind, bool $new ): array {
		$name = Staff::field( $input, 'name' );
		$tax  = Staff::field( $input, 'tax_profile' );
		if ( '' === $name || ! in_array( $kind, [ 'rental', 'consumable' ], true ) || ( '' !== $tax && '' === Staff::uuid( $tax ) ) ) {
			return [];
		}

		$payload = [ 'name' => $name, 'description' => Staff::notes( $input, 'description' ), 'tax_profile_id' => '' === $tax ? null : $tax ];
		if ( $new ) {
			$payload['inventory_kind'] = $kind;
		}
		if ( 'consumable' === $kind ) {
			$sale = Staff::field( $input, 'sale_price' );
			if ( ! self::amount( $sale ) ) {
				return [];
			}
			$payload['sale_price'] = $sale;
			if ( $new ) {
				$sku      = Staff::field( $input, 'sku' );
				$quantity = Staff::field( $input, 'quantity' );
				if ( '' === $sku || ! self::quantity( $quantity ) ) {
					return [];
				}
				$payload['variants'] = [ [ 'name' => 'Variant', 'value' => 'Standard', 'sku' => $sku, 'quantity_on_hand' => $quantity ] ];
			}
			return $payload;
		}

		$rates  = [];
		$remove = [];
		foreach ( array_keys( Staff_Inventory_Forms::cadences() ) as $cadence ) {
			$amount = Staff::field( $input, 'rate_' . $cadence );
			if ( '' === $amount ) {
				if ( '1' === ( $input[ 'existing_rate_' . $cadence ] ?? null ) ) {
					$remove[] = $cadence;
				}
			} elseif ( self::amount( $amount ) ) {
				$rates[ $cadence ] = $amount;
			} else {
				return [];
			}
		}
		$deposit = Staff::field( $input, 'deposit' );
		if ( ! $rates || ! self::amount( $deposit ) ) {
			return [];
		}

		if ( ! $new && $remove ) {
			$payload['remove_pricing_cadences'] = $remove;
		}
		return $payload + [ 'deposit_override' => $deposit, 'pricing_rules' => $rates ];
	}

	private static function amount( string $value ): bool {
		return (bool) preg_match( '/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', $value );
	}

	private static function quantity( string $value ): bool {
		return preg_match( '/\A[0-9]{1,10}\z/', $value ) && (float) $value <= 2147483647;
	}

	private static function category_command( string $operation, string $id, array $input ): array {
		$name = Staff::field( $input, 'name' );
		return match ( $operation ) {
			'save_category'   => '' !== $name && '' === $id ? [ 'POST', '/categories', [ 'category' => [ 'name' => $name ] ], __( 'Category added.', 'rentalbench' ), 'new-category' ] : [],
			'delete_category' => '' !== $id ? [ 'DELETE', '/categories/' . $id, [], __( 'Category deleted.', 'rentalbench' ), 'delete-category' ] : [],
			default           => [],
		};
	}

	private static function product_command( string $operation, string $product, string $id, array $input ): array {
		$path = '/products/' . $product;
		if ( in_array( $operation, [ 'save_variant', 'save_unit', 'save_stock' ], true ) ) {
			return self::save_entry( $operation, $path, $id, $input );
		}
		if ( in_array( $operation, [ 'archive_product', 'restore_product', 'archive_variant', 'restore_variant', 'archive_unit', 'restore_unit' ], true ) ) {
			return self::archive_command( $operation, $path, $id );
		}

		$category = Staff::uuid( $input['category'] ?? null );
		return match ( $operation ) {
			'assign_category' => '' !== $category && '' === $id ? [ 'POST', '/categorizations', [ 'categorization' => [ 'product_id' => $product, 'category_id' => $category ] ], __( 'Category added to product.', 'rentalbench' ), '' ] : [],
			'remove_category' => '' !== $id ? [ 'DELETE', '/categorizations/' . $id, [], __( 'Category removed from product.', 'rentalbench' ), '' ] : [],
			default           => [],
		};
	}

	private static function save_entry( string $operation, string $path, string $id, array $input ): array {
		$method = '' === $id ? 'POST' : 'PATCH';
		$suffix = '' === $id ? '' : '/' . $id;
		if ( 'save_stock' === $operation ) {
			$quantity = Staff::field( $input, 'quantity' );
			if ( '' === $id || ! self::quantity( $quantity ) ) {
				return [];
			}
			return [ 'PATCH', $path . '/variants/' . $id . '/stock_level', [ 'product_variant_stock_level' => [ 'quantity_on_hand' => $quantity ] ], __( 'Stock updated.', 'rentalbench' ), 'stock' ];
		}
		if ( 'save_variant' === $operation ) {
			$values = [ 'name' => Staff::field( $input, 'name' ), 'value' => Staff::field( $input, 'value' ), 'sku' => Staff::field( $input, 'sku' ) ];
			if ( '' === $values['name'] || '' === $values['value'] ) {
				return [];
			}
			$values['sku'] = '' === $values['sku'] ? null : $values['sku'];
			return [ $method, $path . '/variants' . $suffix, [ 'product_variant' => $values ], __( 'Variant saved.', 'rentalbench' ), '' === $id ? 'new-variant' : 'edit-variant' ];
		}

		$status  = Staff::field( $input, 'status' );
		$variant = Staff::field( $input, 'variant' );
		$sku     = Staff::field( $input, 'sku' );
		if ( ( '' !== $status && ! isset( Staff_Inventory_Forms::manual_unit_statuses()[ $status ] ) ) ||
			( '' !== $variant && '' === Staff::uuid( $variant ) ) ||
			( '' === $sku && '' !== $id )
		) {
			return [];
		}
		$values = [ 'notes' => Staff::notes( $input, 'notes' ) ];
		foreach ( [ 'sku' => $sku, 'status' => $status, 'product_variant_id' => $variant ] as $key => $value ) {
			if ( '' !== $value ) {
				$values[ $key ] = $value;
			}
		}
		return [ $method, $path . '/product_items' . $suffix, [ 'product_item' => $values ], __( 'Rental unit saved.', 'rentalbench' ), '' === $id ? 'new-unit' : 'edit-unit' ];
	}

	private static function archive_command( string $operation, string $path, string $id ): array {
		[ $action, $kind ] = explode( '_', $operation, 2 );
		if ( ( 'product' === $kind ) !== ( '' === $id ) ) {
			return [];
		}
		$resource = match ( $kind ) {
			'product' => $path,
			'variant' => $path . '/variants/' . $id,
			'unit'    => $path . '/product_items/' . $id,
		};
		$labels = [
			'archive_product' => __( 'Product archived.', 'rentalbench' ),
			'restore_product' => __( 'Product restored.', 'rentalbench' ),
			'archive_variant' => __( 'Variant archived.', 'rentalbench' ),
			'restore_variant' => __( 'Variant restored.', 'rentalbench' ),
			'archive_unit'    => __( 'Rental unit archived.', 'rentalbench' ),
			'restore_unit'    => __( 'Rental unit restored.', 'rentalbench' ),
		];
		return [ 'archive' === $action ? 'POST' : 'DELETE', $resource . '/trash', [], $labels[ $operation ], '' ];
	}
}
