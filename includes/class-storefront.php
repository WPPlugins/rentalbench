<?php
/**
 * Same-origin storefront requests from the WordPress page.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Storefront {
	private const MAX_QUANTITY = 999;

	public static function register(): void {
		register_rest_route(
			'rentalbench/v1',
			'/storefront',
			[
				'methods'             => 'POST',
				'permission_callback' => [ self::class, 'same_origin' ],
				'callback'            => [ self::class, 'respond' ],
			]
		);
	}

	public static function same_origin( WP_REST_Request $request ): bool|WP_Error {
		$origin = wp_parse_url( (string) $request->get_header( 'origin' ) );
		$site   = wp_parse_url( home_url() );

		if ( isset( $origin['scheme'], $origin['host'], $site['scheme'], $site['host'] ) &&
			$site['scheme'] === $origin['scheme'] &&
			0 === strcasecmp( $site['host'], $origin['host'] ) &&
			self::port( $site ) === self::port( $origin ) &&
			! isset( $origin['user'] ) && ! isset( $origin['pass'] ) &&
			! isset( $origin['path'] ) && ! isset( $origin['query'] ) && ! isset( $origin['fragment'] )
		) {
			return true;
		}

		return new WP_Error( 'rentalbench_origin', __( 'Reload the storefront and try again.', 'rentalbench' ), [ 'status' => 403 ] );
	}

	public static function respond( WP_REST_Request $request ): WP_REST_Response {
		$slug    = (string) get_option( Plugin::OPTION, '' );
		$data    = $request->get_json_params();
		$session = new Storefront_Session( $slug );

		if ( '' === $slug ) {
			$result = new WP_Error( 'rentalbench_unconfigured', __( 'The rental storefront is being set up.', 'rentalbench' ), [ 'status' => 503 ] );
		} elseif ( ! is_array( $data ) || ! is_string( $data['action'] ?? null ) ) {
			$result = self::invalid();
		} elseif ( 'start' === ( $data['action'] ?? '' ) ) {
			$result = $session->start()
				? [
					'csrf'      => $session->csrf(),
					'signed_in' => '' !== $session->read( 'customer' ),
				]
				: new WP_Error( 'rentalbench_session_unavailable', __( 'Could not start a storefront session. Check that cookies are enabled and try again.', 'rentalbench' ), [ 'status' => 503 ] );
		} elseif ( ! $session->accepts( (string) $request->get_header( 'x-rentalbench-csrf' ) ) ) {
			$result = new WP_Error( 'rentalbench_session_expired', __( 'Your storefront session expired. Reload the page to continue.', 'rentalbench' ), [ 'status' => 403 ] );
		} else {
			$result = self::run( new Api(), $session, $slug, $data );
		}

		$response = is_wp_error( $result ) ? rest_convert_error_to_response( $result ) : new WP_REST_Response( $result );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	private static function run( Api $api, Storefront_Session $session, string $slug, array $data ): array|WP_Error {
		$action        = $data['action'] ?? '';
		$location      = self::id( $data['location'] ?? null );
		$customer      = $session->read( 'customer' );
		$customer_auth = '' === $customer ? [] : [ 'Authorization' => 'Bearer ' . $customer ];

		switch ( $action ) {
			case 'catalog':
				$catalog = $api->storefront( $slug, 'GET', '', '' === $location ? [] : [ 'location_id' => $location ] );
				return is_wp_error( $catalog ) ? $catalog : self::catalog( $catalog );
			case 'sign_in':
			case 'register':
				return $customer_auth ? [ 'signed_in' => true ] : self::authenticate( $api, $session, $slug, $data, 'register' === $action );
			case 'google_support':
			case 'google_start':
			case 'google_finish':
				return $customer_auth ? [ 'enabled' => false ] : Storefront_Google::request( $api, $session, $slug, $data );
			case 'reset_password':
				$email = self::email( $data['email'] ?? null );
				return '' === $email ? self::invalid() : $api->storefront( $slug, 'POST', '/customer_password_resets', [ 'email_address' => $email ] );
			case 'sign_out':
				if ( $customer_auth ) {
					$api->storefront( $slug, 'DELETE', '/customer_session', [], $customer_auth );
				}
				$session->forget( 'customer' );
				$session->forget( 'google_sign_in' );
				return [];
			case 'orders':
			case 'order':
			case 'document':
			case 'signing_link':
			case 'resume_payment':
				if ( ! $customer_auth ) {
					return self::sign_in_required();
				}
				$id       = self::id( $data['id'] ?? null );
				$document = self::id( $data['document'] ?? null );
				if ( ( 'orders' !== $action && '' === $id ) || ( in_array( $action, [ 'document', 'signing_link' ], true ) && '' === $document ) ) {
					return self::invalid();
				}
				$result = match ( $action ) {
					'document'       => $api->storefront_pdf( $slug, $id, $document, $customer_auth ),
					'signing_link'   => self::signing_link( $api, $slug, $id, $document, $customer_auth ),
					'resume_payment' => self::resume_payment( $api, $slug, $id, $customer_auth ),
					default          => $api->storefront( $slug, 'GET', 'order' === $action ? '/orders/' . $id : '/orders', [], $customer_auth ),
				};
				if ( is_wp_error( $result ) && 'invalid_token' === $result->get_error_code() ) {
					$session->forget( 'customer' );
					return self::sign_in_required();
				}
				return $result;
			case 'profile':
			case 'save_profile':
			case 'change_password':
			case 'email_change':
			case 'request_email_change':
			case 'confirm_email_change':
			case 'cancel_email_change':
			case 'save_address':
			case 'remove_address':
				if ( ! $customer_auth ) {
					return self::sign_in_required();
				}
				$result = Storefront_Account::request( $api, $slug, $customer_auth, $data );
				if ( is_wp_error( $result ) && 'invalid_token' === $result->get_error_code() ) {
					$session->forget( 'customer' );
					return self::sign_in_required();
				}
				return $result;
			case 'cart':
			case 'add':
			case 'quantity':
			case 'remove':
			case 'quote':
			case 'checkout_context':
			case 'checkout':
				if ( '' === $location ) {
					return self::invalid();
				}
				return self::cart_request( $api, $session, $slug, $location, $customer_auth, $data );
			default:
				return self::invalid();
		}
	}

	private static function signing_link( Api $api, string $slug, string $order, string $document, array $headers ): array|WP_Error {
		$result = $api->storefront( $slug, 'POST', '/orders/' . $order . '/documents/' . $document . '/signing_link', [], $headers );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$path = $result['path'] ?? '';
		return is_string( $path ) && preg_match( '~\A/documents/wps_[A-Za-z0-9._=%-]{20,1024}\z~', $path )
			? [ 'url' => Api::origin() . $path ]
			: self::invalid();
	}

	private static function authenticate( Api $api, Storefront_Session $session, string $slug, array $data, bool $register ): array|WP_Error {
		$email    = self::email( $data['email'] ?? null );
		$password = is_string( $data['password'] ?? null ) ? $data['password'] : '';
		if ( '' === $email || '' === $password || strlen( $password ) > 256 ) {
			return self::invalid();
		}

		if ( $register ) {
			$parameters = [
				'customer' => [
					'name'                  => self::field( $data['name'] ?? null ),
					'email_address'         => $email,
					'password'              => $password,
					'password_confirmation' => is_string( $data['confirmation'] ?? null ) ? substr( $data['confirmation'], 0, 257 ) : '',
				],
				'device_name' => 'WordPress storefront',
			];
			$resource = '/customer_registration';
		} else {
			$parameters = [ 'email_address' => $email, 'password' => $password, 'device_name' => 'WordPress storefront' ];
			$resource   = '/customer_session';
		}

		$result = $api->storefront( $slug, 'POST', $resource, $parameters );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_string( $result['token'] ?? null ) || ! $session->write( 'customer', $result['token'] ) ) {
			return self::storage_error();
		}

		return [ 'signed_in' => true ];
	}

	private static function cart_request( Api $api, Storefront_Session $session, string $slug, string $location, array $customer_auth, array $data ): array|WP_Error {
		$action = $data['action'];
		$slot   = 'cart:' . $location;
		$token  = $session->read( $slot );

		if ( 'add' === $action ) {
			$product  = self::id( $data['product'] ?? null );
			$variant  = self::id( $data['variant'] ?? null );
			$quantity = self::quantity( $data['quantity'] ?? null );
			$cadence  = self::field( $data['cadence'] ?? null );
			if ( '' === $product || 0 === $quantity || ! in_array( $cadence, [ '', 'day', 'week', 'month', 'year' ], true ) ) {
				return self::invalid();
			}

			$payload = array_filter(
				[
					'product_id'         => $product,
					'product_variant_id' => $variant,
					'quantity'           => $quantity,
					'pricing_cadence'    => $cadence,
				]
			);
			if ( '' !== $token ) {
				$result = $api->storefront( $slug, 'POST', '/cart/items', $payload, self::cart_auth( $token ) );
				if ( ! is_wp_error( $result ) || 'invalid_cart_token' !== $result->get_error_code() ) {
					return $result;
				}
				$session->forget( $slot );
			}

			$cart = $api->storefront( $slug, 'POST', '/cart', [ 'location_id' => $location ] );
			if ( is_wp_error( $cart ) ) {
				return $cart;
			}
			$token = $cart['token'] ?? '';
			if ( ! is_string( $token ) || '' === $token || ! $session->write( $slot, $token ) ) {
				return self::storage_error();
			}

			return $api->storefront( $slug, 'POST', '/cart/items', $payload, self::cart_auth( $token ) );
		}

		if ( '' === $token ) {
			if ( 'cart' === $action ) {
				return [ 'items' => [] ];
			}
			return new WP_Error( 'rentalbench_empty_cart', __( 'Add a product to your cart first.', 'rentalbench' ), [ 'status' => 409 ] );
		}

		$headers = self::cart_auth( $token ) + $customer_auth;
		switch ( $action ) {
			case 'cart':
				$result = $api->storefront( $slug, 'GET', '/cart', [], $headers );
				break;
			case 'remove':
			case 'quantity':
				$id       = self::id( $data['id'] ?? null );
				$quantity = self::quantity( $data['quantity'] ?? null );
				if ( '' === $id || ( 'quantity' === $action && 0 === $quantity ) ) {
					return self::invalid();
				}
				$method = 'remove' === $action ? 'DELETE' : 'PATCH';
				$result = $api->storefront( $slug, $method, '/cart/items/' . $id, 'PATCH' === $method ? [ 'quantity' => $quantity ] : [], $headers );
				break;
			case 'quote':
				$period = self::rental_period( $data );
				if ( is_wp_error( $period ) ) {
					return $period;
				}
				$result = $api->storefront( $slug, 'GET', '/cart/quote', $period, self::cart_auth( $token ) );
				break;
			case 'checkout_context':
			case 'checkout':
				if ( ! $customer_auth ) {
					return self::sign_in_required();
				}
				$result = self::checkout_request( $api, $slug, $headers, $data );
				if ( 'checkout' === $action && ! is_wp_error( $result ) ) {
					$session->forget( $slot );
				}
				break;
		}

		if ( is_wp_error( $result ) && 'invalid_cart_token' === $result->get_error_code() ) {
			$session->forget( $slot );
			if ( 'cart' === $action ) {
				return [ 'items' => [] ];
			}
		}
		if ( is_wp_error( $result ) && 'invalid_token' === $result->get_error_code() ) {
			$session->forget( 'customer' );
			return self::sign_in_required();
		}
		return $result;
	}

	private static function checkout_request( Api $api, string $slug, array $headers, array $data ): array|WP_Error {
		$token = Payment_Settings::installation( $slug );
		if ( 'checkout_context' === $data['action'] ) {
			if ( '' !== $token ) {
				$result = $api->storefront( $slug, 'GET', '/wordpress_checkout', [], self::installation_header( $token ) + $headers );
				if ( ! is_wp_error( $result ) || 'invalid_wordpress_installation' !== $result->get_error_code() ) {
					return $result;
				}
			}
			$result = $api->storefront( $slug, 'GET', '/checkout', [], $headers );
			if ( ! is_wp_error( $result ) ) {
				$result['payment_methods'] = array_values( array_intersect( [ 'pay_on_pickup' ], $result['payment_methods'] ?? [] ) );
			}
			return $result;
		}

		$payload = self::checkout_payload( $data );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		if ( 'pay_on_pickup' === $payload['payment_method'] ) {
			return $api->storefront( $slug, 'POST', '/checkout', $payload, $headers );
		}
		if ( '' === $token ) {
			return self::payment_unavailable();
		}
		$result = $api->storefront( $slug, 'POST', '/wordpress_checkout', $payload, self::installation_header( $token ) + $headers );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result['payment_url'] = Payment_Settings::hosted_url( $result['payment_url'] ?? '' );
		$result['payment_unavailable'] = '' === $result['payment_url'];
		return $result;
	}

	private static function resume_payment( Api $api, string $slug, string $order, array $headers ): array|WP_Error {
		$token = Payment_Settings::installation( $slug );
		if ( '' === $token ) {
			return self::payment_unavailable();
		}
		$result = $api->storefront( $slug, 'POST', '/orders/' . $order . '/wordpress_payment', [], self::installation_header( $token ) + $headers );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$url = Payment_Settings::hosted_url( $result['payment_url'] ?? '' );
		return '' === $url ? self::payment_unavailable() : [ 'payment_url' => $url ];
	}

	private static function installation_header( string $token ): array {
		return [ 'X-RentalBench-Installation' => $token ];
	}

	private static function payment_unavailable(): WP_Error {
		return new WP_Error( 'rentalbench_payment_unavailable', __( 'Online payment is unavailable. Try again from your order or contact the rental business.', 'rentalbench' ), [ 'status' => 409 ] );
	}

	private static function checkout_payload( array $data ): array|WP_Error {
		$period = self::rental_period( $data );
		if ( is_wp_error( $period ) ) {
			return $period;
		}

		$fulfillment = self::field( $data['fulfillment'] ?? null );
		if ( ! in_array( $fulfillment, [ 'pickup', 'delivery' ], true ) ) {
			return self::invalid();
		}

		$method = self::field( $data['payment_method'] ?? 'pay_on_pickup' );
		if ( ! in_array( $method, [ 'pay_on_pickup', 'deposit_payment', 'full_payment' ], true ) ) {
			return self::invalid();
		}
		$payload = $period + [
			'fulfillment_type' => $fulfillment,
			'payment_method'   => $method,
		];

		foreach ( 'delivery' === $fulfillment ? [ 'billing', 'delivery' ] : [ 'billing' ] as $role ) {
			$id = self::id( $data[ $role . '_id' ] ?? null );
			if ( '' !== $id ) {
				$payload[ $role . '_customer_address_id' ] = $id;
				continue;
			}

			$address = $data[ $role . '_address' ] ?? [];
			if ( ! is_array( $address ) ) {
				return self::invalid();
			}

			$fields = [];
			foreach ( Storefront_Account::ADDRESS_FIELDS as $field ) {
				$fields[ $field ] = self::field( $address[ $field ] ?? null );
			}
			$fields['country'] = strtoupper( $fields['country'] );
			if ( ! preg_match( '/\A[A-Z]{2}\z/', $fields['country'] ) ) {
				return self::invalid();
			}
			$payload[ $role . '_address_attributes' ] = array_filter( $fields, static fn ( string $value ): bool => '' !== $value );
		}
		return $payload;
	}

	private static function rental_period( array $data ): array|WP_Error {
		$starts_at = self::field( $data['starts_at'] ?? null );
		$ends_at   = self::field( $data['ends_at'] ?? null );
		if ( ! self::local_datetime( $starts_at ) || ! self::local_datetime( $ends_at ) || $starts_at >= $ends_at ) {
			return self::invalid();
		}
		return [ 'starts_at' => $starts_at, 'ends_at' => $ends_at ];
	}

	private static function catalog( array $result ): array {
		$webstore = $result['webstore'] ?? [];
		$fields   = array_flip( [ 'id', 'name', 'description', 'inventory_kind', 'sale_price', 'prices', 'deposit', 'availability', 'variants', 'categories', 'image', 'images' ] );
		$products = array_map(
			static fn ( array $product ): array => array_intersect_key( $product, $fields ),
			$result['products'] ?? []
		);

		return [
			'name'                 => $webstore['name'] ?? '',
			'ordering_paused'      => (bool) ( $webstore['ordering_paused'] ?? false ),
			'payment_default'      => $result['payments']['default_payment_method'] ?? '',
			'cart_quote'           => true === ( $result['capabilities']['cart_quote'] ?? false ),
			'locations'            => $result['locations'] ?? [],
			'selected_location'    => $result['selected_location'] ?? [],
			'categories'           => $result['categories'] ?? [],
			'products'             => $products,
			'featured_product_ids' => array_column( $result['featured_products'] ?? [], 'id' ),
		];
	}

	private static function port( array $parts ): int {
		return $parts['port'] ?? ( 'https' === $parts['scheme'] ? 443 : 80 );
	}

	private static function id( mixed $value ): string {
		return is_string( $value ) && preg_match( '/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $value ) ? $value : '';
	}

	private static function quantity( mixed $value ): int {
		return is_int( $value ) && $value > 0 && $value <= self::MAX_QUANTITY ? $value : 0;
	}

	private static function email( mixed $value ): string {
		$email = is_string( $value ) ? trim( $value ) : '';
		return is_email( $email ) ? sanitize_email( $email ) : '';
	}

	private static function field( mixed $value ): string {
		return is_string( $value ) && strlen( $value ) <= 512 ? sanitize_text_field( $value ) : '';
	}

	private static function local_datetime( string $value ): bool {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value );
		return $date && $date->format( 'Y-m-d\TH:i' ) === $value;
	}

	private static function cart_auth( string $token ): array {
		return '' === $token ? [] : [ 'X-Cart-Token' => $token ];
	}

	private static function invalid(): WP_Error {
		return new WP_Error( 'rentalbench_invalid_request', __( 'Check the details you entered and try again.', 'rentalbench' ), [ 'status' => 400 ] );
	}

	private static function sign_in_required(): WP_Error {
		return new WP_Error( 'rentalbench_sign_in_required', __( 'Sign in to your storefront account to continue.', 'rentalbench' ), [ 'status' => 401 ] );
	}

	private static function storage_error(): WP_Error {
		return new WP_Error( 'rentalbench_session_unavailable', __( 'The storefront could not save your session. Try again shortly.', 'rentalbench' ), [ 'status' => 503 ] );
	}
}
