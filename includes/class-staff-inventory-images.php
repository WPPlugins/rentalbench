<?php
/**
 * Product and variant gallery management for a location.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Inventory_Images {
	public static function show( array $base, array $product, array $variant, string $image ): void {
		$base   += [ 'step' => 'images' ];
		$images = $variant ? ( $variant['images'] ?? [] ) : ( $product['images'] ?? [] );
		$title  = $variant ? __( 'Variant images', 'rentalbench' ) : __( 'Product images', 'rentalbench' );

		if ( '' !== $image ) {
			$attachments = array_column( $images, null, 'id' );
			if ( isset( $attachments[ $image ] ) ) {
				self::confirm_removal( $base, $attachments[ $image ] );
				return;
			}
			( new Staff_Screen() )->notice( __( 'That image is no longer attached.', 'rentalbench' ) );
		}

		$back = [ 'view' => $base['view'], 'location' => $base['location'], 'record' => $base['record'] ];
		?>
		<p><a href="<?php echo esc_url( Staff::url( $back ) ); ?>"><?php esc_html_e( 'Back to product', 'rentalbench' ); ?></a></p>
		<h2><?php echo esc_html( $title ); ?></h2>
		<p><?php echo esc_html( $product['name'] . ( $variant ? ' · ' . $variant['label'] : '' ) ); ?></p>
		<?php if ( $images ) : ?>
			<ul class="rentalbench-inventory-gallery">
				<?php foreach ( $images as $attachment ) : ?>
					<li>
						<?php $source = self::source( $attachment['url'] ?? '' ); ?>
						<?php if ( '' !== $source ) : ?>
							<img src="<?php echo esc_url( $source ); ?>" alt="" width="128" height="96" loading="lazy" decoding="async" referrerpolicy="no-referrer">
						<?php endif; ?>
						<div><?php echo esc_html( $attachment['filename'] ); ?></div>
						<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'image' => $attachment['id'] ] ) ); ?>"><?php esc_html_e( 'Remove image', 'rentalbench' ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><?php esc_html_e( 'No images attached.', 'rentalbench' ); ?></p>
		<?php endif; ?>
		<?php self::form_open( $base ); ?>
		<p>
			<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) Staff_Upload::limit( true ) ); ?>">
			<label for="rb-inventory-image"><?php esc_html_e( 'Image file', 'rentalbench' ); ?></label><br>
			<input id="rb-inventory-image" name="upload" type="file" accept=".jpg,.jpeg,.png,.webp,.gif" aria-describedby="rb-inventory-image-size" required>
		</p>
		<p id="rb-inventory-image-size" class="description">
			<?php
			/* translators: %s is the maximum image upload size. */
			echo esc_html( sprintf( __( 'JPG, PNG, WebP, or GIF up to %s.', 'rentalbench' ), size_format( Staff_Upload::limit( true ) ) ) );
			?>
		</p>
		<?php submit_button( __( 'Upload image', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function source( string $path ): string {
		return str_starts_with( $path, '/rails/active_storage/blobs/' ) ? Api::origin() . $path : '';
	}

	private static function confirm_removal( array $base, array $attachment ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Cancel', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Remove image', 'rentalbench' ); ?></h2>
		<p>
			<?php
			/* translators: %s is the image filename. */
			echo esc_html( sprintf( __( 'Remove %s from this gallery?', 'rentalbench' ), $attachment['filename'] ) );
			?>
		</p>
		<?php self::form_open( $base, (string) $attachment['id'] ); ?>
		<?php submit_button( __( 'Remove image', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function form_open( array $base, string $image = '' ): void {
		$fields = [
			'action'   => 'rentalbench_staff_inventory_images',
			'location' => $base['location'],
			'product'  => $base['record'],
			'variant'  => $base['entry'] ?? '',
			'image'    => $image,
		];
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" data-rentalbench-inventory-form>
			<?php wp_nonce_field( 'rentalbench_staff_inventory_images' ); ?>
			<?php foreach ( $fields as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$product  = Staff::uuid( $input['product'] ?? null );
		$variant  = Staff::uuid( $input['variant'] ?? null );
		$image    = self::attachment_id( $input['image'] ?? null );
		$base     = [ 'view' => 'products', 'location' => $location, 'record' => $product, 'step' => 'images' ];
		if ( '' !== $variant ) {
			$base['entry'] = $variant;
		}

		if ( '' === $token || '' === $location || '' === $product ||
			( '' === $variant && '' !== ( $input['variant'] ?? null ) ) ||
			( '' === $image && '' !== ( $input['image'] ?? null ) )
		) {
			return [ __( 'Open the gallery from an assigned location and try again.', 'rentalbench' ), $base ];
		}
		$path = '/locations/' . $location . '/products/' . $product;
		if ( '' !== $variant ) {
			$path .= '/variants/' . $variant;
		}
		$path .= '/images';

		if ( '' !== $image ) {
			$result = $api->staff( 'DELETE', $path . '/' . $image, [], $token );
			return [ is_wp_error( $result ) ? $result : __( 'Image removed.', 'rentalbench' ), $base ];
		}
		$file = Staff_Upload::read( true );
		if ( is_wp_error( $file ) ) {
			return [ $file, $base ];
		}
		$result = $api->staff_upload( $path, '' === $variant ? 'product[images][]' : 'product_variant[images][]', $file, $token );
		if ( is_wp_error( $result ) && 'rentalbench_unavailable' === $result->get_error_code() ) {
			return [ __( 'WordPress could not confirm the upload. Check the gallery before uploading again.', 'rentalbench' ), $base ];
		}
		return [ is_wp_error( $result ) ? $result : __( 'Image uploaded.', 'rentalbench' ), $base ];
	}

	public static function attachment_id( mixed $value ): string {
		return is_string( $value ) && preg_match( '/\A[1-9][0-9]{0,18}\z/', $value ) ? $value : Staff::uuid( $value );
	}
}
