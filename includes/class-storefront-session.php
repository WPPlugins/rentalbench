<?php
/**
 * Browser session and encrypted storefront credentials.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Storefront_Session {
	private readonly string $cookie;
	private readonly string $slug;
	private readonly bool $secure;
	private string $id = '';

	public function __construct( string $slug ) {
		$this->slug   = $slug;
		$this->secure = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$prefix       = $this->secure ? '__Host-rentalbench_' : 'rentalbench_';
		$this->cookie = $prefix . substr( hash( 'sha256', home_url() . '/' . $slug ), 0, 20 );

		// The cookie is a random identifier. Validate its exact wire format before using it.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended
		$id = isset( $_COOKIE[ $this->cookie ] ) && is_string( $_COOKIE[ $this->cookie ] ) ? wp_unslash( $_COOKIE[ $this->cookie ] ) : '';
		if ( preg_match( '/\A[a-f0-9]{64}\z/', $id ) ) {
			$this->id = $id;
		}
	}

	public function start(): bool {
		if ( ! Credential_Store::available() ||
			( ! $this->secure && ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), [ 'localhost', '127.0.0.1', '[::1]' ], true ) )
		) {
			return false;
		}
		if ( '' !== $this->id ) {
			return true;
		}

		$id = bin2hex( random_bytes( 32 ) );
		if ( ! setcookie(
			$this->cookie,
			$id,
			[
				'expires'  => time() + DAY_IN_SECONDS,
				'path'     => '/',
				'secure'   => $this->secure,
				'httponly' => true,
				'samesite' => 'Lax',
			]
		) ) {
			return false;
		}

		$this->id = $id;
		return true;
	}

	public function csrf(): string {
		if ( '' === $this->id ) {
			return '';
		}

		return hash_hmac( 'sha256', $this->scope( 'csrf' ), wp_salt( 'nonce' ) );
	}

	public function accepts( string $token ): bool {
		return '' !== $this->id && hash_equals( $this->csrf(), $token );
	}

	public function read( string $slot ): string {
		return $this->credentials()->read( $slot );
	}

	public function write( string $slot, string $token, int $seconds = DAY_IN_SECONDS ): bool {
		return $this->credentials()->write( $slot, $token, $seconds );
	}

	public function forget( string $slot ): void {
		$this->credentials()->forget( $slot );
	}

	private function credentials(): Credential_Store {
		return new Credential_Store( 'rb_store_', $this->slug . ':' . $this->id, 'rentalbench-storefront-credentials-v1' );
	}

	private function scope( string $slot ): string {
		return $this->slug . ':' . $this->id . ':' . $slot;
	}
}
