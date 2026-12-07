<?php
/**
 * Google customer sign-in through the connected RentalBench storefront.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Storefront_Google {
	private const SLOT = 'google_sign_in';

	public static function request( Api $api, Storefront_Session $session, string $slug, array $input ): array|WP_Error {
		$token = Payment_Settings::installation( $slug );
		if ( '' === $token ) {
			return 'google_support' === $input['action'] ? [ 'enabled' => false ] : self::failed();
		}
		$headers = [ 'X-RentalBench-Installation' => $token ];
		return match ( $input['action'] ) {
			'google_support' => self::support( $api, $slug, $headers ),
			'google_start'   => self::start( $api, $session, $slug, $headers, $input ),
			default          => self::finish( $api, $session, $slug, $headers, $input ),
		};
	}

	private static function support( Api $api, string $slug, array $headers ): array {
		$result = $api->storefront( $slug, 'GET', '/wordpress_customer_oauth', [], $headers );
		return [ 'enabled' => ! is_wp_error( $result ) && true === ( $result['enabled'] ?? false ) ];
	}

	private static function start( Api $api, Storefront_Session $session, string $slug, array $headers, array $input ): array|WP_Error {
		$verifier  = bin2hex( random_bytes( 32 ) );
		$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
		$result    = $api->storefront( $slug, 'POST', '/wordpress_customer_oauth', [ 'code_challenge' => $challenge ], $headers );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$url   = $result['authorization_url'] ?? '';
		$state = $result['state'] ?? '';
		if ( ! self::state( $state ) || ! is_string( $url ) || ! str_starts_with( $url, 'https://accounts.google.com/o/oauth2/v2/auth?' ) ) {
			return self::failed();
		}
		$pending = wp_json_encode( [
			'state'              => $state,
			'verifier'           => $verifier,
			'location'           => Staff::uuid( $input['location'] ?? null ),
			'return_to_checkout' => true === ( $input['return_to_checkout'] ?? false ),
			'return_order'       => Staff::uuid( $input['return_order'] ?? null ),
		] );
		if ( ! is_string( $pending ) || ! $session->write( self::SLOT, $pending, 10 * MINUTE_IN_SECONDS ) ) {
			return self::failed();
		}
		return [ 'url' => $url ];
	}

	private static function finish( Api $api, Storefront_Session $session, string $slug, array $headers, array $input ): array|WP_Error {
		$pending = json_decode( $session->read( self::SLOT ), true );
		$state   = $input['state'] ?? '';
		if ( ! is_array( $pending ) || ! self::state( $state ) || ! hash_equals( $pending['state'] ?? '', $state ) ) {
			return self::failed();
		}
		$session->forget( self::SLOT );
		if ( 'cancelled' === ( $input['error'] ?? null ) ) {
			return new WP_Error( 'rentalbench_google_cancelled', __( 'Google sign-in was cancelled.', 'rentalbench' ), [ 'status' => 422 ] );
		}

		$code = $input['code'] ?? null;
		if ( ! is_string( $code ) || ! preg_match( '/\A[!-~]{1,2048}\z/', $code ) ) {
			return self::failed();
		}
		$result = $api->storefront( $slug, 'POST', '/wordpress_customer_oauth_exchange', [
			'state'         => $state,
			'code'          => $code,
			'code_verifier' => $pending['verifier'],
		], $headers );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$token = $result['token'] ?? '';
		if ( ! is_string( $token ) || ! preg_match( '/\A[A-Za-z0-9_-]{64}\z/', $token ) ) {
			return self::failed();
		}
		if ( ! $session->write( 'customer', $token ) ) {
			$api->storefront( $slug, 'DELETE', '/customer_session', [], [ 'Authorization' => 'Bearer ' . $token ] );
			return self::failed();
		}
		return [
			'signed_in'          => true,
			'location'           => $pending['location'],
			'return_to_checkout' => $pending['return_to_checkout'],
			'return_order'       => $pending['return_order'],
		];
	}

	private static function state( mixed $value ): bool {
		return is_string( $value ) && preg_match( '/\A[A-Za-z0-9+=\/_-]{40,1500}\z/', $value );
	}

	private static function failed(): WP_Error {
		return new WP_Error( 'rentalbench_google_failed', __( 'Google sign-in could not be completed. Try again.', 'rentalbench' ), [ 'status' => 422 ] );
	}
}
