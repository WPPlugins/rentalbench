<?php
/**
 * Encrypted short-lived credentials scoped to a WordPress session.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Credential_Store {
	public function __construct(
		private readonly string $prefix,
		private readonly string $context,
		private readonly string $purpose
	) {}

	public static function available(): bool {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' );
	}

	public function read( string $slot ): string {
		return $this->unseal( $slot, get_transient( $this->transient( $slot ) ) );
	}

	public function unseal( string $slot, mixed $stored ): string {
		if ( ! is_string( $stored ) || ! self::available() ) {
			return '';
		}

		$encrypted = base64_decode( $stored, true );
		if ( false === $encrypted || strlen( $encrypted ) < 29 ) {
			return '';
		}

		$value = openssl_decrypt(
			substr( $encrypted, 28 ),
			'aes-256-gcm',
			$this->key(),
			OPENSSL_RAW_DATA,
			substr( $encrypted, 0, 12 ),
			substr( $encrypted, 12, 16 ),
			$this->scope( $slot )
		);

		return is_string( $value ) ? $value : '';
	}

	public function write( string $slot, string $value, int $seconds ): bool {
		$sealed = $this->seal( $slot, $value );
		return '' !== $sealed && $seconds > 0 && set_transient( $this->transient( $slot ), $sealed, $seconds );
	}

	public function seal( string $slot, string $value ): string {
		if ( ! self::available() || '' === $value ) {
			return '';
		}

		$iv        = random_bytes( 12 );
		$tag       = '';
		$encrypted = openssl_encrypt( $value, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, $this->scope( $slot ) );

		return is_string( $encrypted ) ? base64_encode( $iv . $tag . $encrypted ) : '';
	}

	public function forget( string $slot ): void {
		delete_transient( $this->transient( $slot ) );
	}

	private function key(): string {
		return hash_hmac( 'sha256', $this->purpose, wp_salt( 'auth' ), true );
	}

	private function scope( string $slot ): string {
		return $this->context . ':' . $slot;
	}

	private function transient( string $slot ): string {
		return $this->prefix . hash( 'sha256', $this->scope( $slot ) );
	}
}
