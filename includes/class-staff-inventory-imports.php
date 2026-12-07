<?php
/**
 * Upload, map, preview, and confirm location inventory imports.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff_Inventory_Imports {
	public static function show( Api $api, string $token, array $location, string $id, int $page ): void {
		$base = [ 'view' => 'products', 'location' => $location['id'], 'step' => 'imports' ];
		$path = '/locations/' . $location['id'] . '/inventory_imports';
		if ( '' === $id ) {
			self::listing( $base, $api->staff( 'GET', $path, [ 'compact' => 'true' ], $token ) );
			return;
		}

		$data = $api->staff( 'GET', $path . '/' . $id, [ 'compact' => 'true', 'row_page' => $page ], $token );
		if ( is_wp_error( $data ) ) {
			( new Staff_Screen() )->notice( $data->get_error_message() );
			return;
		}
		self::detail( $base + [ 'entry' => $id ], $data );
	}

	private static function listing( array $base, array|WP_Error $imports ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( [ 'view' => 'products', 'location' => $base['location'] ] ) ); ?>"><?php esc_html_e( 'Back to inventory', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Inventory imports', 'rentalbench' ); ?></h2>
		<?php self::form_open( $base, 'upload' ); ?>
		<p>
			<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) Staff_Upload::limit( false ) ); ?>">
			<label for="rb-inventory-spreadsheet"><?php esc_html_e( 'Inventory spreadsheet', 'rentalbench' ); ?></label><br>
			<input id="rb-inventory-spreadsheet" name="upload" type="file" accept=".csv,.xlsx" aria-describedby="rb-inventory-spreadsheet-size" required>
		</p>
		<p id="rb-inventory-spreadsheet-size" class="description">
			<?php
			/* translators: %s is the maximum spreadsheet upload size. */
			echo esc_html( sprintf( __( 'Upload CSV or XLSX up to %s. Map the columns and preview the changes before importing stock.', 'rentalbench' ), size_format( Staff_Upload::limit( false ) ) ) );
			?>
		</p>
		<?php submit_button( __( 'Upload spreadsheet', 'rentalbench' ) ); ?>
		</form>
		<h3><?php esc_html_e( 'Import history', 'rentalbench' ); ?></h3>
		<?php
		if ( is_wp_error( $imports ) ) {
			( new Staff_Screen() )->notice( $imports->get_error_message() );
			return;
		}
		if ( ! $imports ) {
			?>
			<p><?php esc_html_e( 'No imports at this location.', 'rentalbench' ); ?></p>
			<?php
			return;
		}
		?>
		<ul class="ul-disc">
			<?php foreach ( $imports as $import ) : ?>
				<li>
					<a href="<?php echo esc_url( Staff::url( $base + [ 'entry' => $import['id'] ] ) ); ?>"><?php echo esc_html( $import['filename'] ?? __( 'Inventory spreadsheet', 'rentalbench' ) ); ?></a>
					<?php echo esc_html( ' · ' . self::status( $import['status'] ) ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private static function detail( array $base, array $import ): void {
		$status = $import['status'];
		?>
		<p><a href="<?php echo esc_url( Staff::url( [ 'view' => $base['view'], 'location' => $base['location'], 'step' => $base['step'] ] ) ); ?>"><?php esc_html_e( 'Back to imports', 'rentalbench' ); ?></a></p>
		<h2><?php echo esc_html( $import['filename'] ?? __( 'Inventory import', 'rentalbench' ) ); ?></h2>
		<p><?php echo esc_html( self::status( $status ) ); ?></p>
		<?php if ( ! empty( $import['summary'] ) ) : ?>
			<?php self::summary( $import['summary'] ); ?>
		<?php endif; ?>
		<?php if ( ! empty( $import['preview_rows'] ) ) : ?>
			<?php self::preview_rows( $base, $import ); ?>
		<?php endif; ?>
		<?php
		if ( 'completed' === $status ) {
			return;
		}
		if ( 'previewed' === $status && 0 === (int) ( $import['summary']['error_rows'] ?? -1 ) && ! empty( $import['preview_revision'] ) ) {
			self::form_open( $base, 'confirm' );
			?>
			<input type="hidden" name="preview_revision" value="<?php echo esc_attr( $import['preview_revision'] ); ?>">
			<?php submit_button( __( 'Confirm import', 'rentalbench' ), 'primary', 'confirm-import' ); ?>
			</form>
			<?php
		}
		if ( ! empty( $import['columns'] ) && ! empty( $import['target_fields'] ) ) {
			self::mapping( $base, $import );
		}
	}

	private static function mapping( array $base, array $import ): void {
		$saved = array_flip( (array) ( $import['mapping'] ?? [] ) );
		?>
		<h3><?php esc_html_e( 'Map spreadsheet columns', 'rentalbench' ); ?></h3>
		<p><?php esc_html_e( 'Choose the spreadsheet column for Product name and for at least one of SKU, Variant SKU, or Quantity.', 'rentalbench' ); ?></p>
		<?php self::form_open( $base, 'preview' ); ?>
		<div class="rentalbench-import-columns">
			<?php foreach ( $import['target_fields'] as $field ) : ?>
				<?php
				$key     = $field['key'];
				$current = $saved[ $key ] ?? '';
				if ( 'uploaded' === $import['status'] && '' === $current ) {
					foreach ( $import['columns'] as $column ) {
						if ( $key === ( $column['suggestion'] ?? '' ) ) {
							$current = $column['header'];
							break;
						}
					}
				}
				?>
				<p>
					<label for="<?php echo esc_attr( 'rb-import-' . $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label><br>
					<select id="<?php echo esc_attr( 'rb-import-' . $key ); ?>" name="<?php echo esc_attr( 'mapping[' . $key . ']' ); ?>" <?php if ( $field['required'] ) : ?>required<?php endif; ?>>
						<option value=""><?php esc_html_e( 'Skip field', 'rentalbench' ); ?></option>
						<?php foreach ( $import['columns'] as $index => $column ) : ?>
							<option value="<?php echo esc_attr( (string) $index ); ?>" <?php selected( $current, $column['header'] ); ?>>
								<?php
								$sample = $column['samples'][0] ?? '';
								echo esc_html( $column['header'] . ( '' === $sample ? '' : ' · ' . wp_html_excerpt( (string) $sample, 60, '…' ) ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endforeach; ?>
		</div>
		<?php submit_button( __( 'Preview import', 'rentalbench' ), 'secondary', 'preview-import' ); ?>
		</form>
		<?php
	}

	private static function summary( array $summary ): void {
		$labels = [
			'total_rows'                  => __( 'Rows', 'rentalbench' ),
			'ready_rows'                  => __( 'Ready rows', 'rentalbench' ),
			'error_rows'                  => __( 'Rows with errors', 'rentalbench' ),
			'created_products'            => __( 'New products', 'rentalbench' ),
			'matched_products'            => __( 'Existing products matched', 'rentalbench' ),
			'created_items'               => __( 'Rental units', 'rentalbench' ),
			'created_consumable_variants' => __( 'Consumable variants', 'rentalbench' ),
			'stock_quantity_on_hand'      => __( 'Consumable quantity on hand', 'rentalbench' ),
		];
		?>
		<h3><?php esc_html_e( 'Import summary', 'rentalbench' ); ?></h3>
		<dl class="rentalbench-import-summary">
			<?php foreach ( $labels as $key => $label ) : ?>
				<?php if ( isset( $summary[ $key ] ) ) : ?>
					<div>
						<dt><strong><?php echo esc_html( $label ); ?></strong></dt>
						<dd><?php echo esc_html( number_format_i18n( (int) $summary[ $key ] ) ); ?></dd>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
		</dl>
		<?php
	}

	private static function preview_rows( array $base, array $import ): void {
		$page  = (int) ( $import['row_page'] ?? 1 );
		$pages = (int) ( $import['row_pages'] ?? 1 );
		?>
		<h3><?php esc_html_e( 'Review rows', 'rentalbench' ); ?></h3>
		<?php foreach ( $import['preview_rows'] as $row ) : ?>
			<?php
			/* translators: %d is the spreadsheet row number. */
			$number = sprintf( __( 'Row %d', 'rentalbench' ), $row['row_number'] );
			$name   = $row['product_name'] ?: __( 'Missing product name', 'rentalbench' );
			$state  = ! empty( $row['errors'] ) ? __( 'Errors', 'rentalbench' ) : ( ! empty( $row['warnings'] ) ? __( 'Warnings', 'rentalbench' ) : __( 'Ready', 'rentalbench' ) );
			?>
			<details <?php if ( ! empty( $row['errors'] ) ) : ?>open<?php endif; ?>>
				<summary><?php echo esc_html( implode( ' · ', [ $number, $name, $state ] ) ); ?></summary>
				<?php self::row_details( $row ); ?>
			</details>
		<?php endforeach; ?>
		<?php if ( $pages > 1 ) : ?>
			<nav aria-label="<?php esc_attr_e( 'Import preview pages', 'rentalbench' ); ?>">
				<p>
					<?php if ( $page > 1 ) : ?>
						<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'preview_page' => $page - 1 ] ) ); ?>"><?php esc_html_e( 'Previous rows', 'rentalbench' ); ?></a>
					<?php endif; ?>
					<?php
					/* translators: 1: current page number, 2: total number of pages. */
					echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'rentalbench' ), $page, $pages ) );
					?>
					<?php if ( $page < $pages ) : ?>
						<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'preview_page' => $page + 1 ] ) ); ?>"><?php esc_html_e( 'Next rows', 'rentalbench' ); ?></a>
					<?php endif; ?>
				</p>
			</nav>
		<?php endif; ?>
		<?php
	}

	private static function row_details( array $row ): void {
		$values = [
			__( 'Product action', 'rentalbench' ) => 'match' === $row['product_action'] ? __( 'Match existing product', 'rentalbench' ) : __( 'Create product', 'rentalbench' ),
			__( 'Type', 'rentalbench' )           => 'consumable' === $row['product_type'] ? __( 'Consumable', 'rentalbench' ) : __( 'Rental', 'rentalbench' ),
			__( 'Quantity', 'rentalbench' )       => number_format_i18n( (int) $row['quantity'] ),
			__( 'SKU', 'rentalbench' )            => $row['variant_sku'] ?: implode( ', ', $row['skus'] ),
			__( 'Category', 'rentalbench' )       => $row['category'] ?? '',
			__( 'Variant', 'rentalbench' )        => implode( ' · ', array_filter( [ $row['variant_name'] ?? '', $row['variant_value'] ?? '' ] ) ),
			__( 'Sale price', 'rentalbench' )     => (string) ( $row['sale_price'] ?? '' ),
			__( 'Deposit', 'rentalbench' )        => (string) ( $row['deposit_override'] ?? '' ),
			__( 'Description', 'rentalbench' )   => $row['description'] ?? '',
			__( 'Notes', 'rentalbench' )         => $row['notes'] ?? '',
		];
		if ( 'rental' === $row['product_type'] ) {
			$values[ __( 'Status', 'rentalbench' ) ] = Staff_Inventory_Forms::unit_status( $row['status'] );
		}
		foreach ( Staff_Inventory_Forms::cadences() as $key => $label ) {
			$values[ $label ] = (string) ( $row['prices'][ $key ] ?? '' );
		}
		?>
		<dl class="rentalbench-import-summary">
			<?php foreach ( $values as $label => $value ) : ?>
				<?php if ( '' !== $value ) : ?>
					<div><dt><strong><?php echo esc_html( $label ); ?></strong></dt><dd><?php echo esc_html( $value ); ?></dd></div>
				<?php endif; ?>
			<?php endforeach; ?>
		</dl>
		<?php foreach ( [ 'errors' => __( 'Errors', 'rentalbench' ), 'warnings' => __( 'Warnings', 'rentalbench' ) ] as $key => $label ) : ?>
			<?php if ( ! empty( $row[ $key ] ) ) : ?>
				<p><strong><?php echo esc_html( $label ); ?></strong></p>
				<ul class="ul-disc">
					<?php foreach ( $row[ $key ] as $message ) : ?>
						<li><?php echo esc_html( $message ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php
	}

	private static function form_open( array $base, string $operation ): void {
		$fields = [
			'action'    => 'rentalbench_staff_inventory_imports',
			'operation' => $operation,
			'location'  => $base['location'],
			'import'    => $base['entry'] ?? '',
		];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" data-rentalbench-inventory-form>
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'rentalbench_staff_inventory_imports' ) ); ?>">
			<?php foreach ( $fields as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
		<?php
	}

	private static function status( string $status ): string {
		$labels = [
			'uploaded'  => __( 'Awaiting column mapping', 'rentalbench' ),
			'previewed' => __( 'Preview ready', 'rentalbench' ),
			'completed' => __( 'Import complete', 'rentalbench' ),
			'failed'    => __( 'Import failed', 'rentalbench' ),
		];
		return $labels[ $status ] ?? $status;
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location  = Staff::uuid( $input['location'] ?? null );
		$id        = Staff::uuid( $input['import'] ?? null );
		$operation = Staff::field( $input, 'operation' );
		$base      = [ 'view' => 'products', 'location' => $location, 'step' => 'imports', 'entry' => $id ];
		$invalid   = __( 'Open the inventory import at an assigned location and try again.', 'rentalbench' );
		if ( '' === $location || '' === $token ) {
			return [ $invalid, $base ];
		}

		$path = '/locations/' . $location . '/inventory_imports';
		if ( 'upload' === $operation && '' === ( $input['import'] ?? null ) ) {
			$file = Staff_Upload::read( false );
			if ( is_wp_error( $file ) ) {
				return [ $file, $base ];
			}
			$result = $api->staff_upload( $path, 'inventory_import[file]', $file, $token, true );
			if ( is_wp_error( $result ) ) {
				$message = 'rentalbench_unavailable' === $result->get_error_code()
					? __( 'WordPress could not confirm the upload. Check import history before uploading again.', 'rentalbench' ) : $result;
				return [ $message, $base ];
			}
			$base['entry'] = $result['id'];
			return [ __( 'Spreadsheet uploaded.', 'rentalbench' ), $base ];
		}
		if ( '' === $id ) {
			return [ $invalid, $base ];
		}

		$path .= '/' . $id;
		if ( 'preview' === $operation ) {
			return [ self::save_preview( $api, $token, $path, $input ), $base ];
		}
		$revision = Staff::field( $input, 'preview_revision' );
		if ( 'confirm' !== $operation || ! preg_match( '/\A[0-9T:.+Z-]{25,40}\z/', $revision ) ) {
			return [ $invalid, $base ];
		}
		$result = $api->staff( 'POST', $path . '/confirmation', [ 'preview_revision' => $revision, 'compact' => 'true' ], $token, 40 );
		if ( is_wp_error( $result ) && 'rentalbench_unavailable' === $result->get_error_code() ) {
			return [ __( 'WordPress could not confirm the result. Reload the import status before trying again.', 'rentalbench' ), $base ];
		}
		return [ is_wp_error( $result ) ? $result : __( 'Inventory imported.', 'rentalbench' ), $base ];
	}

	private static function save_preview( Api $api, string $token, string $path, array $input ): string|WP_Error {
		$result = $api->staff( 'GET', $path, [ 'compact' => 'true' ], $token );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$submitted = is_array( $input['mapping'] ?? null ) ? $input['mapping'] : [];
		$fields    = array_column( $result['target_fields'] ?? [], 'key' );
		$columns   = array_column( $result['columns'] ?? [], 'header' );
		$mapping   = [];
		foreach ( $fields as $field ) {
			$index = $submitted[ $field ] ?? '';
			if ( '' === $index ) {
				continue;
			}
			if ( ! is_string( $index ) || ! ctype_digit( $index ) || ! isset( $columns[ (int) $index ] ) || isset( $mapping[ $columns[ (int) $index ] ] ) ) {
				return __( 'Choose a different spreadsheet column for each mapped field.', 'rentalbench' );
			}
			$mapping[ $columns[ (int) $index ] ] = $field;
		}
		if ( ! $mapping ) {
			return __( 'Map the required columns before previewing the import.', 'rentalbench' );
		}
		$preview = $api->staff( 'POST', $path . '/preview', [ 'inventory_import' => [ 'mapping' => (object) $mapping ], 'compact' => 'true' ], $token, 40 );
		return is_wp_error( $preview ) ? $preview : __( 'Import preview updated.', 'rentalbench' );
	}
}
