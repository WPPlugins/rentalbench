<?php
/**
 * Optional rental bookings for WooCommerce product pages.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WC_Product;
use WP_Block;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Woo_Commerce {
	public const OPTION = 'rentalbench_woo_installation';
	public const MAPPINGS = '_rentalbench_woo_mappings';

	private static bool $rendered = false;

	public static function register(): void {
		add_action( 'plugins_loaded', [ self::class, 'load' ] );
	}

	public static function load(): void {
		if ( ! class_exists( '\WooCommerce' ) ) {
			return;
		}

		// Product metadata and cart guardrails apply whenever WooCommerce is present.
		add_filter( 'woocommerce_is_purchasable', [ self::class, 'purchasable' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', [ self::class, 'purchasable' ], PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', [ self::class, 'validate_add_to_cart' ], 10, 2 );
		add_action( 'woocommerce_check_cart_items', [ self::class, 'validate_cart' ] );
		add_action( 'woocommerce_store_api_cart_errors', [ self::class, 'validate_store_api_cart' ], 10, 2 );
		add_action( 'woocommerce_checkout_validate_order_before_payment', [ self::class, 'validate_order' ], 10, 2 );

		if ( version_compare( WC_VERSION, '11.2', '>=' ) ) {
			add_action( 'init', [ self::class, 'register_block' ] );
			add_action( 'rest_api_init', [ self::class, 'register_route' ] );
			add_action( 'woocommerce_single_product_summary', [ self::class, 'show_classic' ], 31 );
			Woo_Commerce_Admin::register();
		}
	}

	public static function register_block(): void {
		$plugin = dirname( __DIR__ ) . '/rentalbench.php';
		wp_register_script(
			'rentalbench-woo-booking-editor',
			plugins_url( 'assets/woo-booking-editor.js', $plugin ),
			[ 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n' ],
			'0.2.0',
			true
		);
		wp_set_script_translations( 'rentalbench-woo-booking-editor', 'rentalbench' );
		wp_register_script( 'rentalbench-woo-booking', plugins_url( 'assets/woo-booking.js', $plugin ), [ 'wp-i18n' ], '0.2.0', true );
		wp_set_script_translations( 'rentalbench-woo-booking', 'rentalbench' );
		wp_register_style( 'rentalbench-woo-booking', plugins_url( 'assets/woo-booking.css', $plugin ), [], '0.2.0' );
		register_block_type( dirname( __DIR__ ) . '/woo-booking-block.json', [ 'render_callback' => [ self::class, 'render_block' ] ] );
	}

	public static function register_route(): void {
		register_rest_route(
			'rentalbench/v1',
			'/woo-booking',
			[
				'methods'             => 'POST',
				'permission_callback' => [ Storefront::class, 'same_origin' ],
				'callback'            => [ self::class, 'respond' ],
			]
		);
	}

	public static function slug(): string {
		$slug = (string) get_option( Plugin::OPTION, '' );
		return preg_match( '/\A[a-z0-9][a-z0-9-]{0,62}\z/', $slug ) ? $slug : '';
	}

	public static function token(): string {
		return self::credentials()->unseal( 'installation', get_option( self::OPTION, '' ) );
	}

	public static function credentials(): Credential_Store {
		return new Credential_Store( 'rb_woo_', get_current_blog_id() . ':' . self::slug(), 'rentalbench-woo-installation-v1' );
	}

	public static function mappings( int $product_id ): array {
		$value = get_post_meta( $product_id, self::MAPPINGS, true );
		return is_array( $value ) ? $value : [];
	}

	public static function options( WC_Product $product ): array {
		if ( $product->is_type( 'simple' ) ) {
			return [ 0 => $product->get_name() ];
		}
		if ( ! $product->is_type( 'variable' ) ) {
			return [];
		}

		$options = [];
		foreach ( $product->get_children() as $id ) {
			$variation = wc_get_product( $id );
			if ( $variation && $variation->get_parent_id() === $product->get_id() && 'publish' === $variation->get_status() ) {
				$options[ $id ] = wc_get_formatted_variation( $variation, true, true, false );
			}
		}

		return $options;
	}

	public static function retail_prices_clear( WC_Product $product ): bool {
		$products = $product->is_type( 'variable' ) ? $product->get_children() : [ $product->get_id() ];
		foreach ( $products as $id ) {
			$item = wc_get_product( $id );
			if ( $item && ( '' !== $item->get_price( 'edit' ) || '' !== $item->get_regular_price( 'edit' ) || '' !== $item->get_sale_price( 'edit' ) ) ) {
				return false;
			}
		}
		return true;
	}

	public static function show_classic(): void {
		if ( ! wp_is_block_theme() && is_product() ) {
			echo self::form( (int) get_queried_object_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The form escapes its dynamic values.
		}
	}

	public static function render_block( array $attributes, string $content, WP_Block $block ): string {
		if ( ! is_product() ) {
			return '';
		}

		$id = (int) ( $block->context['postId'] ?? get_queried_object_id() );
		return $id === (int) get_queried_object_id() ? self::form( $id ) : '';
	}

	public static function respond( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data    = $request->get_json_params();
		$slug    = self::slug();
		$token   = self::token();
		$product = isset( $data['product_id'] ) && is_int( $data['product_id'] ) && $data['product_id'] > 0 ? wc_get_product( $data['product_id'] ) : null;
		$variant = $data['variation_id'] ?? null;
		$params  = self::selection( $data );

		if ( ! $product || 'publish' !== $product->get_status() || ! is_int( $variant ) || ! isset( self::options( $product )[ $variant ] ) || is_wp_error( $params ) ) {
			return self::invalid_selection();
		}

		$mapping = self::mappings( $product->get_id() )[ $variant ] ?? [];
		$id      = Staff::uuid( $mapping['id'] ?? '' );
		if ( '' === $token || '' === $slug || '' === $id || ! self::retail_prices_clear( $product ) ) {
			return new WP_Error( 'rentalbench_booking_unavailable', __( 'Rental booking is temporarily unavailable.', 'rentalbench' ), [ 'status' => 503 ] );
		}

		$api     = new Api();
		$route   = '/woo_commerce/product_mappings/' . $id;
		$headers = [ 'X-RentalBench-Installation' => $token ];
		if ( 'book' === ( $data['action'] ?? '' ) ) {
			$booking = [
				'request_key' => isset( $data['request_key'] ) && is_string( $data['request_key'] ) ? sanitize_text_field( $data['request_key'] ) : '',
				'return_url'  => get_permalink( $product->get_id() ),
			] + $params;
			$result = $api->storefront( $slug, 'POST', $route . '/bookings', [ 'booking' => $booking ], $headers );
			if ( ! is_wp_error( $result ) ) {
				$checkout_url = Payment_Settings::hosted_url( $result['checkout_url'] ?? null, Api::storefront_host( $slug ) );
				if ( '' === $checkout_url || '/rental-booking' !== wp_parse_url( $checkout_url, PHP_URL_PATH ) ) {
					return new WP_Error( 'rentalbench_booking_url', __( 'RentalBench could not open checkout. Please try again.', 'rentalbench' ), [ 'status' => 502 ] );
				}
				$result = [ 'checkout_url' => $checkout_url ];
			}
		} elseif ( 'estimate' === ( $data['action'] ?? '' ) ) {
			$result = $api->storefront( $slug, 'GET', $route . '/estimate', $params, $headers );
		} else {
			return self::invalid_selection();
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new WP_REST_Response( $result );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	public static function purchasable( bool $purchasable, WC_Product $product ): bool {
		$id = $product->get_parent_id() ?: $product->get_id();
		return $purchasable && ! self::mappings( $id );
	}

	public static function validate_add_to_cart( bool $valid, int $product_id ): bool {
		if ( self::mappings( $product_id ) ) {
			wc_add_notice( self::rental_message(), 'error' );
			return false;
		}
		return $valid;
	}

	public static function validate_cart(): void {
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( self::mappings( (int) $item['product_id'] ) ) {
				wc_add_notice( self::rental_message(), 'error' );
				break;
			}
		}
	}

	public static function validate_store_api_cart( WP_Error $errors, \WC_Cart $cart ): void {
		foreach ( $cart->get_cart() as $item ) {
			if ( self::mappings( (int) $item['product_id'] ) ) {
				$errors->add( 'rentalbench_rental_in_cart', self::rental_message() );
				break;
			}
		}
	}

	public static function validate_order( \WC_Order $order, WP_Error $errors ): void {
		foreach ( $order->get_items() as $item ) {
			if ( self::mappings( $item->get_product_id() ) ) {
				$errors->add( 'rentalbench_rental_in_order', self::rental_message() );
				break;
			}
		}
	}

	private static function rental_message(): string {
		return __( 'Book rental products on their product pages. Remove them to finish your purchase.', 'rentalbench' );
	}

	private static function selection( mixed $data ): array|WP_Error {
		$quantity = $data['quantity'] ?? null;
		$starts   = $data['starts_at'] ?? null;
		$ends     = $data['ends_at'] ?? null;
		$format   = '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/';
		if ( ! is_int( $quantity ) || $quantity < 1 || $quantity > 100 || ! is_string( $starts ) || ! is_string( $ends ) ||
			! preg_match( $format, $starts ) || ! preg_match( $format, $ends ) || $ends <= $starts
		) {
			return self::invalid_selection();
		}
		return [ 'quantity' => $quantity, 'starts_at' => $starts, 'ends_at' => $ends ];
	}

	private static function invalid_selection(): WP_Error {
		return new WP_Error( 'rentalbench_invalid_selection', __( 'Choose an available option, quantity, and rental dates.', 'rentalbench' ), [ 'status' => 422 ] );
	}

	private static function form( int $product_id ): string {
		if ( self::$rendered || '' === self::token() || ! self::mappings( $product_id ) ) {
			return '';
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() || ! self::retail_prices_clear( $product ) ) {
			return '';
		}

		$maps    = self::mappings( $product_id );
		$options = self::options( $product );
		if ( ! array_intersect_key( $options, $maps ) ) {
			return '';
		}

		self::$rendered = true;
		wp_enqueue_style( 'rentalbench-woo-booking' );
		wp_enqueue_script( 'rentalbench-woo-booking' );
		$first = array_key_first( array_intersect_key( $options, $maps ) );
		ob_start();
		?>
		<form class="rentalbench-woo-booking" data-product="<?php echo esc_attr( (string) $product_id ); ?>" data-endpoint="<?php echo esc_url( rest_url( 'rentalbench/v1/woo-booking' ) ); ?>" aria-label="<?php esc_attr_e( 'Rental booking', 'rentalbench' ); ?>">
			<?php if ( $product->is_type( 'variable' ) ) : ?>
				<label>
					<?php esc_html_e( 'Rental option', 'rentalbench' ); ?>
					<select name="variation_id" required>
						<?php foreach ( $options as $id => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $id ); ?>" data-location="<?php echo esc_attr( $maps[ $id ]['location_name'] ?? '' ); ?>" data-time-zone="<?php echo esc_attr( $maps[ $id ]['time_zone'] ?? '' ); ?>" <?php disabled( ! isset( $maps[ $id ] ) ); ?> <?php selected( $id, $first ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php else : ?>
				<input type="hidden" name="variation_id" value="0">
			<?php endif; ?>
			<p data-rentalbench-location><?php echo esc_html( $maps[ $first ]['location_name'] . ' · ' . $maps[ $first ]['time_zone'] ); ?></p>
			<div class="rentalbench-woo-dates">
				<label><?php esc_html_e( 'Pickup', 'rentalbench' ); ?> <input type="datetime-local" name="starts_at" required></label>
				<label><?php esc_html_e( 'Return', 'rentalbench' ); ?> <input type="datetime-local" name="ends_at" required></label>
				<label><?php esc_html_e( 'Quantity', 'rentalbench' ); ?> <input type="number" name="quantity" min="1" max="100" step="1" value="1" required></label>
			</div>
			<p role="status" data-rentalbench-status></p>
			<div class="rentalbench-woo-actions">
				<button type="submit" class="button wp-element-button" value="estimate"><?php esc_html_e( 'Check availability', 'rentalbench' ); ?></button>
				<button type="submit" class="button alt wp-element-button" value="book" disabled><?php esc_html_e( 'Book rental', 'rentalbench' ); ?></button>
			</div>
			<noscript><p><?php esc_html_e( 'Enable JavaScript to check rental availability.', 'rentalbench' ); ?></p></noscript>
		</form>
		<?php
		return (string) ob_get_clean();
	}
}
