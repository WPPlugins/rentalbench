<?php
/**
 * Customer-owned RentalBench account resources.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Storefront_Account {
	public const ADDRESS_FIELDS = [ 'billing_type', 'recipient_name', 'company_name', 'line1', 'line2', 'city', 'region', 'postal_code', 'country', 'phone', 'tax_id_type', 'tax_id_value', 'registration_number' ];
	public const ADDRESS_FLAGS = [ 'use_for_billing', 'use_for_delivery', 'default_for_billing', 'default_for_delivery' ];

	public static function request( Api $api, string $slug, array $headers, array $input ): array|WP_Error {
		return match ( $input['action'] ) {
			'profile' => $api->storefront( $slug, 'GET', '/customer_profile', [], $headers ),
			'save_profile' => $api->storefront( $slug, 'PATCH', '/customer_profile', [
				'customer' => [ 'name' => self::field( $input['name'] ?? null ), 'phone' => self::field( $input['phone'] ?? null ) ],
			], $headers ),
			'change_password' => self::change_password( $api, $slug, $headers, $input ),
			'email_change', 'request_email_change', 'confirm_email_change', 'cancel_email_change' => self::email_change( $api, $slug, $headers, $input ),
			default => self::address( $api, $slug, $headers, $input ),
		};
	}

	private static function email_change( Api $api, string $slug, array $headers, array $input ): array|WP_Error {
		$path = '/customer_email_change';
		if ( 'email_change' === $input['action'] ) {
			return $api->storefront( $slug, 'GET', $path, [], $headers );
		}
		if ( 'cancel_email_change' === $input['action'] ) {
			return $api->storefront( $slug, 'DELETE', $path, [], $headers );
		}
		if ( 'request_email_change' === $input['action'] ) {
			$email = is_string( $input['email_address'] ?? null ) ? trim( $input['email_address'] ) : '';
			if ( strlen( $email ) > 254 || ! is_email( $email ) ) {
				return new WP_Error( 'rentalbench_email_change_input', __( 'Enter a valid new email address.', 'rentalbench' ), [ 'status' => 422 ] );
			}
			return $api->storefront( $slug, 'POST', $path, [ 'email_address' => sanitize_email( $email ) ], $headers );
		}

		$id = Staff::uuid( $input['id'] ?? null );
		$inbox = $input['inbox'] ?? '';
		$code = $input['code'] ?? '';
		if ( '' === $id || ! in_array( $inbox, [ 'current', 'new' ], true ) || ! is_string( $code ) || ! preg_match( '/\A[0-9]{8}\z/', $code ) ) {
			return new WP_Error( 'rentalbench_email_change_input', __( 'Enter the eight-digit email code.', 'rentalbench' ), [ 'status' => 422 ] );
		}
		return $api->storefront( $slug, 'PATCH', $path, [ 'id' => $id, 'inbox' => $inbox, 'code' => $code ], $headers );
	}

	private static function change_password( Api $api, string $slug, array $headers, array $input ): array|WP_Error {
		$passwords = [];
		foreach ( [ 'current_password', 'password', 'password_confirmation' ] as $field ) {
			$value = $input[ $field ] ?? null;
			if ( ! is_string( $value ) || '' === $value || strlen( $value ) > 256 ) {
				return self::invalid();
			}
			$passwords[ $field ] = $value;
		}
		return $api->storefront( $slug, 'PATCH', '/customer_password', [ 'customer' => $passwords ], $headers );
	}

	private static function address( Api $api, string $slug, array $headers, array $input ): array|WP_Error {
		$base  = '/customer_profile/addresses';
		$raw   = $input['id'] ?? '';
		$id    = Staff::uuid( $raw );
		$write = 'save_address' === $input['action'];
		if ( '' === $id && ( ! $write || '' !== $raw ) ) {
			return self::invalid();
		}
		if ( ! $write ) {
			return $api->storefront( $slug, 'DELETE', $base . '/' . $id, [], $headers );
		}
		$address = $input['address'] ?? null;
		if ( ! is_array( $address ) ) {
			return self::invalid();
		}
		return $api->storefront( $slug, '' === $id ? 'POST' : 'PATCH', '' === $id ? $base : $base . '/' . $id, [ 'customer_address' => self::address_attributes( $address ) ], $headers );
	}

	public static function address_attributes( array $address ): array {
		$payload = [];
		foreach ( self::ADDRESS_FIELDS as $field ) {
			$payload[ $field ] = self::field( $address[ $field ] ?? null );
		}
		foreach ( self::ADDRESS_FLAGS as $flag ) {
			$payload[ $flag ] = true === ( $address[ $flag ] ?? false );
		}
		return $payload;
	}

	private static function field( mixed $value ): string {
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	private static function invalid(): WP_Error {
		return new WP_Error( 'rentalbench_account_input', __( 'Check the account details and try again.', 'rentalbench' ), [ 'status' => 422 ] );
	}
}
