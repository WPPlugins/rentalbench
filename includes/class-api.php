<?php
/**
 * RentalBench API transport.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Api {
	private const PRODUCTION_ORIGIN = 'https://app.rentalbench.com';
	private const STAGING_ORIGIN    = 'https://staging.rentalbench.com';

	public static function origin(): string {
		return self::uses_staging() ? self::STAGING_ORIGIN : self::PRODUCTION_ORIGIN;
	}

	public static function storefront_host( string $slug ): string {
		$domain = self::uses_staging() ? 'staging.rentalbench.com' : 'rentalbench.com';
		return $slug . '.' . $domain;
	}

	private static function uses_staging(): bool {
		return 'staging' === wp_get_environment_type() && defined( 'RENTALBENCH_USE_STAGING' ) && true === RENTALBENCH_USE_STAGING;
	}

	public function storefront( string $slug, string $method, string $resource = '', array $data = [], array $headers = [] ): array|WP_Error {
		return $this->request( $method, '/storefronts/' . rawurlencode( $slug ) . $resource, $data, $headers );
	}

	public function storefront_pdf( string $slug, string $order, string $document, array $headers ): array|WP_Error {
		$path = '/storefronts/' . rawurlencode( $slug ) . '/orders/' . $order . '/documents/' . $document . '/pdf';
		return $this->request( 'GET', $path, [], $headers, true );
	}

	public function staff( string $method, string $path, array $data = [], string $token = '', int $timeout = 12, string $idempotency_key = '' ): array|WP_Error {
		$headers = '' === $token ? [] : [ 'Authorization' => 'Bearer ' . $token ];
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = $idempotency_key;
		}
		return $this->request( $method, $path, $data, $headers, timeout: $timeout );
	}

	public function staff_pdf( string $path, string $token ): array|WP_Error {
		return $this->request( 'GET', $path, [], [ 'Authorization' => 'Bearer ' . $token ], pdf: true );
	}

	public function staff_upload( string $path, string $field, array $file, string $token, bool $compact = false, string $method = 'POST' ): array|WP_Error {
		$boundary = 'rentalbench-' . bin2hex( random_bytes( 24 ) );
		$body     = '';
		if ( $compact ) {
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"compact\"\r\n\r\ntrue\r\n";
		}
		$body   .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$field}\"; filename=\"{$file['name']}\"\r\n";
		$body   .= "Content-Type: {$file['type']}\r\n\r\n{$file['content']}\r\n--{$boundary}--\r\n";
		$headers = [ 'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ];
		return $this->request( $method, $path, [], $headers, timeout: 40, body: $body );
	}

	private function request( string $method, string $path, array $data, array $headers, bool $pdf = false, int $timeout = 12, ?string $body = null ): array|WP_Error {
		$url  = self::origin() . '/api/mobile/v1' . $path;
		$args = [
			'method'              => $method,
			'headers'             => array_merge( [ 'Accept' => $pdf ? 'application/pdf, application/json' : 'application/json' ], $headers ),
			'redirection'         => 0,
			'timeout'             => $timeout,
			'limit_response_size' => 8 * MB_IN_BYTES,
			'user-agent'          => 'RentalBench-WordPress/0.2.0',
		];

		if ( null !== $body ) {
			$args['body'] = $body;
		} elseif ( $data && 'GET' === $method ) {
			$url = add_query_arg( $data, $url );
		} elseif ( $data ) {
			$args['body']                    = wp_json_encode( $data );
			$args['headers']['Content-Type'] = 'application/json';
		}

		$response = wp_safe_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $this->unavailable();
		}

		$status = wp_remote_retrieve_response_code( $response );
		if ( 204 === $status ) {
			return [];
		}

		$body = wp_remote_retrieve_body( $response );
		if ( 200 === $status && $pdf ) {
			$content_type = wp_remote_retrieve_header( $response, 'content-type' );
			if ( 'application/pdf' === $content_type && str_starts_with( $body, '%PDF-' ) && str_ends_with( rtrim( $body ), '%%EOF' ) ) {
				return [ 'pdf' => base64_encode( $body ) ];
			}
			return $this->unavailable();
		}
		$document = json_decode( $body, true );
		if ( ! is_array( $document ) || $status >= 500 ) {
			return $this->unavailable();
		}
		if ( $status >= 400 && $status <= 499 && is_array( $document['error'] ?? null ) ) {
			$error = $document['error'];
			return new WP_Error(
				sanitize_key( $error['code'] ?? 'rentalbench_request_failed' ),
				sanitize_text_field( $error['message'] ?? __( 'RentalBench could not complete this request.', 'rentalbench' ) ),
				[ 'status' => $status ]
			);
		}
		if ( $status < 200 || $status >= 300 || ! is_array( $document['data'] ?? null ) ) {
			return $this->unavailable();
		}

		return $document['data'];
	}

	private function unavailable(): WP_Error {
		return new WP_Error(
			'rentalbench_unavailable',
			__( 'RentalBench is temporarily unavailable. Try again shortly.', 'rentalbench' ),
			[ 'status' => 502 ]
		);
	}
}
