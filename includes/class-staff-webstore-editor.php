<?php
/**
 * Webstore copy, featured products, and hero image.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Webstore_Editor {
	private const HERO_TEXT = [
		'eyebrow' => 'hero_eyebrow', 'title' => 'hero_title', 'body' => 'hero_body',
		'cta_label' => 'hero_cta_label', 'secondary_label' => 'hero_secondary_label',
	];

	public static function show( array $page, string $step, array $result ): void {
		Staff_Workspace::back( $page, __( 'Back to webstore', 'rentalbench' ) );
		$store = $result['webstore'];
		match ( $step ) {
			'webstore-copy'     => self::copy_form( $page, $store['content'] ),
			'webstore-featured' => self::featured_form( $page, $result['products'], $store['featured_product_ids'] ),
			'webstore-hero'     => self::hero_form( $page, $store ),
		};
	}

	private static function copy_form( array $page, array $content ): void {
		$sections = self::sections();
		?>
		<h3><?php esc_html_e( 'Storefront copy', 'rentalbench' ); ?></h3>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'webstore-copy' ] ); ?>
		<?php foreach ( $sections as $section => [ $title, $fields ] ) : ?>
			<fieldset class="rentalbench-workspace-locations rentalbench-webstore-section">
				<legend><?php echo esc_html( $title ); ?></legend>
				<?php foreach ( $fields as $key => [ $label, $multiline ] ) : ?>
					<?php
					$id = 'rb-webstore-' . $section . '-' . $key;
					$name = 'copy[' . $section . '][' . $key . ']';
					$value = $content[ $section ][ $key ] ?? '';
					if ( 'hero' === $section && isset( self::HERO_TEXT[ $key ] ) ) {
						$value = $content['design']['pages']['home']['text'][ self::HERO_TEXT[ $key ] ]['content'] ?? $value;
					}
					?>
					<p>
						<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br>
						<?php if ( $multiline ) : ?>
							<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" maxlength="280" rows="3" class="large-text rentalbench-staff-compose"><?php echo esc_textarea( $value ); ?></textarea>
						<?php else : ?>
							<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" maxlength="280" class="regular-text" value="<?php echo esc_attr( $value ); ?>">
						<?php endif; ?>
					</p>
				<?php endforeach; ?>
			</fieldset>
		<?php endforeach; ?>
		<input type="hidden" name="complete" value="1">
		<?php submit_button( __( 'Save storefront copy', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function featured_form( array $page, array $products, array $selected ): void {
		?>
		<h3><?php esc_html_e( 'Featured products', 'rentalbench' ); ?></h3>
		<?php if ( ! $products ) : ?>
			<p><?php esc_html_e( 'Add products to this location before featuring them on the webstore.', 'rentalbench' ); ?></p>
			<?php
			return;
		endif;
		$products = array_column( $products, 'name', 'id' );
		$visible = array_values( array_intersect( $selected, array_keys( $products ) ) );
		$slots = min( count( $products ), max( 6, count( $visible ) + 1 ) );
		?>
		<p class="description"><?php esc_html_e( 'Choose products in the order they should appear. Empty positions are skipped. Products featured at other locations stay selected.', 'rentalbench' ); ?></p>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'webstore-featured' ] ); ?>
		<?php for ( $index = 0; $index < $slots; ++$index ) : ?>
			<?php $id = 'rb-featured-' . $index; ?>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>">
					<?php
					/* translators: %s is the slot number. */
					echo esc_html( sprintf( __( 'Position %s', 'rentalbench' ), number_format_i18n( $index + 1 ) ) );
					?>
				</label><br>
				<select id="<?php echo esc_attr( $id ); ?>" name="featured_ids[]">
					<option value=""><?php esc_html_e( 'Choose a product', 'rentalbench' ); ?></option>
					<?php foreach ( $products as $product_id => $name ) : ?>
						<option value="<?php echo esc_attr( $product_id ); ?>" <?php selected( $visible[ $index ] ?? '', $product_id ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endfor; ?>
		<input type="hidden" name="complete" value="1">
		<?php submit_button( __( 'Save featured products', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function hero_form( array $page, array $store ): void {
		$path = $store['hero_image_url'] ?? '';
		?>
		<h3><?php esc_html_e( 'Hero image', 'rentalbench' ); ?></h3>
		<?php if ( str_starts_with( $path, '/rails/active_storage/blobs/' ) ) : ?>
			<p><img class="rentalbench-webstore-hero" src="<?php echo esc_url( Api::origin() . $path ); ?>" alt="<?php esc_attr_e( 'Current storefront hero image', 'rentalbench' ); ?>" referrerpolicy="no-referrer"></p>
			<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'webstore-hero-remove' ] ); ?>
			<p><button class="button" type="submit"><?php esc_html_e( 'Remove hero image', 'rentalbench' ); ?></button></p>
			</form>
		<?php else : ?>
			<p><?php esc_html_e( 'The webstore is using the template’s default image.', 'rentalbench' ); ?></p>
		<?php endif; ?>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'webstore-hero-upload' ], multipart: true ); ?>
		<p>
			<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) Staff_Upload::limit( true ) ); ?>">
			<label for="rb-webstore-image"><?php esc_html_e( 'Hero image file', 'rentalbench' ); ?></label><br>
			<input type="file" id="rb-webstore-image" name="upload" accept=".jpg,.jpeg,.png,.webp,.gif" aria-describedby="rb-webstore-image-size" required>
		</p>
		<p class="description" id="rb-webstore-image-size">
			<?php
			/* translators: %s is the maximum image upload size. */
			echo esc_html( sprintf( __( 'JPG, PNG, WebP, or GIF up to %s.', 'rentalbench' ), size_format( Staff_Upload::limit( true ) ) ) );
			?>
		</p>
		<?php submit_button( $path ? __( 'Replace hero image', 'rentalbench' ) : __( 'Upload hero image', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, string $path, array $page, string $operation, array $input ): array {
		if ( in_array( $operation, [ 'webstore-hero-upload', 'webstore-hero-remove' ], true ) ) {
			$page['step'] = 'webstore-hero';
			if ( 'webstore-hero-remove' === $operation ) {
				$result = $api->staff( 'DELETE', $path . '/hero_image', [], $token );
				$message = __( 'Hero image removed.', 'rentalbench' );
			} else {
				$file = Staff_Upload::read( true );
				$result = is_wp_error( $file ) ? $file : $api->staff_upload( $path . '/hero_image', 'image', $file, $token );
				$message = __( 'Hero image uploaded.', 'rentalbench' );
			}
			return [ is_wp_error( $result ) ? $result : $message, $page ];
		}

		$page['step'] = $operation;
		if ( '1' !== ( $input['complete'] ?? null ) ) {
			return [ __( 'Submit the complete storefront form.', 'rentalbench' ), $page ];
		}
		if ( 'webstore-copy' === $operation ) {
			$copy = [];
			foreach ( self::sections() as $section => [ $title, $fields ] ) {
				foreach ( $fields as $key => [ $label, $multiline ] ) {
					$value = $input['copy'][ $section ][ $key ] ?? null;
					if ( ! is_string( $value ) ) {
						return [ __( 'Submit the complete storefront form.', 'rentalbench' ), $page ];
					}
					$copy[ $section ][ $key ] = $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
				}
			}
			$data = [ 'content_patch' => $copy ];
			$message = __( 'Storefront copy saved.', 'rentalbench' );
		} else {
			$ids = $input['featured_ids'] ?? [];
			if ( ! is_array( $ids ) ) {
				return [ __( 'Choose products from the featured products form.', 'rentalbench' ), $page ];
			}
			$ids = array_values( array_filter( $ids, static fn ( $id ) => '' !== $id ) );
			if ( in_array( '', array_map( [ Staff::class, 'uuid' ], $ids ), true ) || count( $ids ) !== count( array_unique( $ids ) ) ) {
				return [ __( 'Choose a different product for each position.', 'rentalbench' ), $page ];
			}
			$data = [ 'featured_product_ids' => $ids ];
			$message = __( 'Featured products saved.', 'rentalbench' );
		}
		$result = $api->staff( 'PATCH', $path, [ 'webstore' => $data ], $token );
		return [ is_wp_error( $result ) ? $result : $message, $page ];
	}

	public static function copy_fields(): array {
		$schema = [];
		foreach ( self::sections() as $section => [ , $fields ] ) {
			foreach ( $fields as $key => [ , $multiline ] ) {
				$schema[ $section ][ $key ] = $multiline ? 'notes' : 'text';
			}
		}
		return $schema;
	}

	private static function sections(): array {
		$section_fields = [ 'title' => [ __( 'Title', 'rentalbench' ), false ], 'subtitle' => [ __( 'Subtitle', 'rentalbench' ), true ] ];
		return [
			'hero' => [ __( 'Landing page', 'rentalbench' ), [
				'eyebrow'         => [ __( 'Intro label', 'rentalbench' ), false ],
				'title'           => [ __( 'Hero title', 'rentalbench' ), false ],
				'body'            => [ __( 'Hero description', 'rentalbench' ), true ],
				'cta_label'       => [ __( 'Primary button label', 'rentalbench' ), false ],
				'secondary_label' => [ __( 'Secondary button label', 'rentalbench' ), false ],
				'offer_badge'     => [ __( 'Offer badge', 'rentalbench' ), false ],
				'offer_title'     => [ __( 'Offer title', 'rentalbench' ), false ],
				'offer_body'      => [ __( 'Offer description', 'rentalbench' ), true ],
				'image_alt'       => [ __( 'Hero image alternative text', 'rentalbench' ), false ],
			] ],
			'featured_products'  => [ __( 'Featured products section', 'rentalbench' ), $section_fields ],
			'products_section'   => [ __( 'Catalog section', 'rentalbench' ), $section_fields ],
			'categories_section' => [ __( 'Categories section', 'rentalbench' ), $section_fields ],
		];
	}
}
