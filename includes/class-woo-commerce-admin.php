<?php
/**
 * WooCommerce setup and rental product mappings.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WC_Product;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Woo_Commerce_Admin {
	private const PAGE = 'rentalbench-woo-rentals';
	private const ACTION = 'rentalbench_woo_setup';

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ], 20 );
		add_action( 'admin_post_' . self::ACTION, [ self::class, 'update' ] );
		add_action( 'add_meta_boxes_product', [ self::class, 'product_box' ] );
	}

	public static function menu(): void {
		add_submenu_page(
			Staff::PAGE,
			__( 'WooCommerce rentals', 'rentalbench' ),
			__( 'WooCommerce rentals', 'rentalbench' ),
			'manage_options',
			self::PAGE,
			[ self::class, 'show' ]
		);
	}

	public static function product_box(): void {
		if ( current_user_can( 'manage_options' ) ) {
			add_meta_box( 'rentalbench-woo', __( 'RentalBench booking', 'rentalbench' ), [ self::class, 'product_box_content' ], 'product', 'side' );
		}
	}

	public static function product_box_content( WP_Post $post ): void {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		?>
		<p><?php esc_html_e( 'Map this WooCommerce product to RentalBench rental inventory.', 'rentalbench' ); ?></p>
		<a class="button" href="<?php echo esc_url( self::url( $post->ID ) ); ?>"><?php esc_html_e( 'Manage rental mapping', 'rentalbench' ); ?></a>
		<?php
	}

	public static function show(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
		$product_id = isset( $_GET['product_id'] ) && is_scalar( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0;
		$location   = isset( $_GET['location_id'] ) && is_string( $_GET['location_id'] ) ? Staff::uuid( sanitize_text_field( wp_unslash( $_GET['location_id'] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$slug      = Woo_Commerce::slug();
		$staff     = Staff::current_token();
		$connected = '' !== Woo_Commerce::token();
		$notice    = Woo_Commerce::credentials()->read( self::notice_slot() );
		Woo_Commerce::credentials()->forget( self::notice_slot() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'WooCommerce rentals', 'rentalbench' ); ?></h1>
			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-info" role="status"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>
			<?php if ( '' === $slug ) : ?>
				<p><a href="<?php echo esc_url( add_query_arg( 'page', 'rentalbench', admin_url( 'options-general.php' ) ) ); ?>"><?php esc_html_e( 'Choose a published RentalBench storefront', 'rentalbench' ); ?></a></p>
			<?php elseif ( '' === $staff ) : ?>
				<p><a href="<?php echo esc_url( Staff::url() ); ?>"><?php esc_html_e( 'Connect as a RentalBench workspace administrator', 'rentalbench' ); ?></a></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php self::fields( $product_id ); ?>
					<p>
						<button class="button" name="command" value="connect"><?php echo esc_html( $connected ? __( 'Reconnect WooCommerce', 'rentalbench' ) : __( 'Connect WooCommerce', 'rentalbench' ) ); ?></button>
						<?php if ( $connected ) : ?>
							<button class="button" name="command" value="disconnect"><?php esc_html_e( 'Disconnect WooCommerce', 'rentalbench' ); ?></button>
						<?php endif; ?>
					</p>
				</form>
				<?php if ( $connected ) : ?>
					<?php if ( $product_id && current_user_can( 'edit_post', $product_id ) ) : ?>
						<?php self::show_mappings( $product_id, $location, $slug ); ?>
					<?php else : ?>
						<p><?php esc_html_e( 'Open a WooCommerce product and choose Manage rental mapping.', 'rentalbench' ); ?></p>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Open WooCommerce products', 'rentalbench' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function update(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'WordPress administrator access is required.', 'rentalbench' ), '', [ 'response' => 403 ] );
		}
		check_admin_referer( self::ACTION );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Submit the form to continue.', 'rentalbench' ), '', [ 'response' => 405 ] );
		}

		$product_id = absint( self::input( 'product_id' ) );
		$location   = Staff::uuid( self::input( 'location_id' ) );
		$slug       = Woo_Commerce::slug();
		$staff      = Staff::current_token();
		$command    = self::input( 'command' );
		if ( '' === $slug || '' === $staff ) {
			$message = __( 'Connect a RentalBench workspace administrator and choose a published storefront first.', 'rentalbench' );
		} elseif ( in_array( $command, [ 'connect', 'disconnect' ], true ) ) {
			$message = self::update_connection( $command, $slug, $staff );
		} elseif ( $product_id && current_user_can( 'edit_post', $product_id ) ) {
			$message = self::update_mapping( $command, $product_id, $location, $slug, $staff );
		} else {
			$message = __( 'Choose a WooCommerce product you can edit.', 'rentalbench' );
		}

		Woo_Commerce::credentials()->write( self::notice_slot(), $message, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( $product_id, $location ), 303 );
		exit;
	}

	private static function show_mappings( int $product_id, string $location, string $slug ): void {
		$product = wc_get_product( $product_id );
		$options = $product ? Woo_Commerce::options( $product ) : [];
		if ( ! $options ) {
			?>
			<p><?php esc_html_e( 'Choose a simple product or a variable product with enabled variations.', 'rentalbench' ); ?></p>
			<?php
			return;
		}

		$maps    = Woo_Commerce::mappings( $product_id );
		$catalog = ( new Api() )->storefront( $slug, 'GET', '', '' === $location ? [] : [ 'location_id' => $location ] );
		?>
		<h2><?php echo esc_html( $product->get_name() ); ?></h2>
		<p><a href="<?php echo esc_url( get_edit_post_link( $product_id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit WooCommerce product', 'rentalbench' ); ?></a></p>
		<?php foreach ( $maps as $variation => $mapping ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php self::fields( $product_id, $location ); ?>
				<input type="hidden" name="variation_id" value="<?php echo esc_attr( (string) $variation ); ?>">
				<p>
					<strong><?php echo esc_html( $options[ $variation ] ?? __( 'Removed variation', 'rentalbench' ) ); ?></strong>
					<span><?php echo esc_html( $mapping['location_name'] ?? '' ); ?></span>
					<button class="button" name="command" value="unmap"><?php esc_html_e( 'Remove mapping', 'rentalbench' ); ?></button>
				</p>
			</form>
		<?php endforeach; ?>
		<?php if ( ! Woo_Commerce::retail_prices_clear( $product ) ) : ?>
			<p><?php esc_html_e( 'Clear the regular and sale prices on this product and all its variations before mapping it as rental-only.', 'rentalbench' ); ?></p>
		<?php elseif ( is_wp_error( $catalog ) ) : ?>
			<p role="alert"><?php echo esc_html( $catalog->get_error_message() ); ?></p>
		<?php else : ?>
			<?php self::mapping_form( $product_id, $options, $catalog ); ?>
		<?php endif; ?>
		<?php if ( wp_is_block_theme() ) : ?>
			<p><?php esc_html_e( 'In Appearance → Editor, add the RentalBench booking block to your Single Product template.', 'rentalbench' ); ?></p>
		<?php endif; ?>
		<?php
	}

	private static function mapping_form( int $product_id, array $options, array $catalog ): void {
		$location = Staff::uuid( $catalog['selected_location']['id'] ?? '' );
		$products = array_filter( $catalog['products'] ?? [], static fn ( $product ) => 'rental' === ( $product['inventory_kind'] ?? '' ) && ! empty( $product['prices'] ) );
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $product_id ); ?>">
			<p>
				<label for="rentalbench-woo-location"><?php esc_html_e( 'Pickup location', 'rentalbench' ); ?></label>
				<select id="rentalbench-woo-location" name="location_id">
					<?php foreach ( $catalog['locations'] ?? [] as $entry ) : ?>
						<option value="<?php echo esc_attr( $entry['id'] ); ?>" <?php selected( $entry['id'], $location ); ?>><?php echo esc_html( $entry['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button"><?php esc_html_e( 'Show location inventory', 'rentalbench' ); ?></button>
			</p>
		</form>
		<?php if ( ! $products ) : ?>
			<p><?php esc_html_e( 'This location needs an active rental with a rate before you can map it.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php self::fields( $product_id, $location ); ?>
				<p>
					<label for="rentalbench-woo-variation"><?php esc_html_e( 'WooCommerce option', 'rentalbench' ); ?></label>
					<select id="rentalbench-woo-variation" name="variation_id">
						<?php foreach ( $options as $id => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="rentalbench-woo-rental"><?php esc_html_e( 'RentalBench inventory and rate', 'rentalbench' ); ?></label>
					<select id="rentalbench-woo-rental" name="rental" required>
						<option value=""><?php esc_html_e( 'Choose a rental', 'rentalbench' ); ?></option>
						<?php foreach ( $products as $product ) : ?>
							<optgroup label="<?php echo esc_attr( $product['name'] ); ?>">
								<?php foreach ( $product['variants'] ?: [ [ 'id' => '', 'label' => $product['name'] ] ] as $variant ) : ?>
									<?php foreach ( array_keys( $product['prices'] ) as $cadence ) : ?>
										<option value="<?php echo esc_attr( join( '|', [ $product['id'], $variant['id'], $cadence ] ) ); ?>"><?php echo esc_html( $variant['label'] . ' · ' . self::cadence_label( $cadence ) ); ?></option>
									<?php endforeach; ?>
								<?php endforeach; ?>
							</optgroup>
						<?php endforeach; ?>
					</select>
				</p>
				<button class="button button-primary" name="command" value="map"><?php esc_html_e( 'Save mapping', 'rentalbench' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
	}

	private static function update_connection( string $command, string $slug, string $staff ): string {
		$api    = new Api();
		$result = $api->staff( 'connect' === $command ? 'POST' : 'DELETE', '/woo_commerce/installation', [ 'slug' => $slug ], $staff );
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
		if ( 'disconnect' === $command ) {
			delete_option( Woo_Commerce::OPTION );
			return __( 'WooCommerce disconnected.', 'rentalbench' );
		}

		$token = $result['installation_token'] ?? '';
		if ( is_string( $token ) && preg_match( '/\A[A-Za-z0-9_-]{43}\z/', $token ) ) {
			$sealed = Woo_Commerce::credentials()->seal( 'installation', $token );
			if ( '' !== $sealed && update_option( Woo_Commerce::OPTION, $sealed, false ) ) {
				return __( 'WooCommerce connected.', 'rentalbench' );
			}
		}
		return __( 'WordPress could not save the connection. Try connecting again.', 'rentalbench' );
	}

	private static function update_mapping( string $command, int $product_id, string $location, string $slug, string $staff ): string {
		$product      = wc_get_product( $product_id );
		$variation_id = absint( self::input( 'variation_id' ) );
		$maps         = Woo_Commerce::mappings( $product_id );
		$route        = '/woo_commerce/product_mappings';
		$api          = new Api();
		if ( 'unmap' === $command && isset( $maps[ $variation_id ] ) ) {
			$id = Staff::uuid( $maps[ $variation_id ]['id'] ?? '' );
			// DELETE requests carry their data in a JSON body.
			$result = $api->staff( 'DELETE', $route . '/' . $id, [ 'slug' => $slug ], $staff );
			if ( is_wp_error( $result ) && 404 !== ( $result->get_error_data()['status'] ?? 0 ) ) {
				return $result->get_error_message();
			}
			unset( $maps[ $variation_id ] );
			update_post_meta( $product_id, Woo_Commerce::MAPPINGS, $maps );
			return __( 'Rental mapping removed.', 'rentalbench' );
		}

		$parts = explode( '|', self::input( 'rental' ) );
		if ( 'map' !== $command || ! $product instanceof WC_Product || ! isset( Woo_Commerce::options( $product )[ $variation_id ] ) ||
			! Woo_Commerce::retail_prices_clear( $product ) || '' === $location || 3 !== count( $parts ) || '' === Staff::uuid( $parts[0] )
		) {
			return __( 'Choose a valid rental and ensure the WooCommerce retail prices are blank.', 'rentalbench' );
		}
		$result = $api->staff(
			'POST',
			$route,
			[
				'slug' => $slug,
				'mapping' => [
					'woo_product_id'     => $product_id,
					'woo_variation_id'   => $variation_id,
					'location_id'        => $location,
					'product_id'         => Staff::uuid( $parts[0] ),
					'product_variant_id' => Staff::uuid( $parts[1] ) ?: null,
					'pricing_cadence'    => sanitize_key( $parts[2] ),
				],
			],
			$staff
		);
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
		$id = Staff::uuid( $result['id'] ?? '' );
		if ( '' === $id ) {
			return __( 'RentalBench could not confirm the mapping. Try saving again.', 'rentalbench' );
		}
		$maps[ $variation_id ] = [
			'id'            => $id,
			'location_name' => sanitize_text_field( $result['location_name'] ?? '' ),
			'time_zone'     => sanitize_text_field( $result['time_zone'] ?? '' ),
		];
		update_post_meta( $product_id, Woo_Commerce::MAPPINGS, $maps );
		return __( 'Rental mapping saved.', 'rentalbench' );
	}

	private static function cadence_label( string $cadence ): string {
		return match ( $cadence ) {
			'day'   => __( 'Daily', 'rentalbench' ),
			'week'  => __( 'Weekly', 'rentalbench' ),
			'month' => __( 'Monthly', 'rentalbench' ),
			'year'  => __( 'Yearly', 'rentalbench' ),
			default => $cadence,
		};
	}

	private static function fields( int $product_id, string $location = '' ): void {
		wp_nonce_field( self::ACTION );
		?>
		<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
		<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $product_id ); ?>">
		<input type="hidden" name="location_id" value="<?php echo esc_attr( $location ); ?>">
		<?php
	}

	private static function input( string $name ): string {
		// All callers use the verified setup form.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	private static function url( int $product_id = 0, string $location = '' ): string {
		$args = [ 'page' => self::PAGE ];
		if ( $product_id ) {
			$args['product_id'] = $product_id;
		}
		if ( '' !== $location ) {
			$args['location_id'] = $location;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	private static function notice_slot(): string {
		return 'notice:' . get_current_user_id();
	}
}
