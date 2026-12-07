<?php
/**
 * Read only the fields accepted by the nonce-verified staff form.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Form_Input {
	private const CONDITION = [
		'return_condition_notes' => 'notes',
		'deposit_retention_reason' => 'notes',
		'damage_charge_snapshot' => 13,
		'deposit_retained_snapshot' => 13,
	];

	public static function read( string $command ): array|\WP_Error {
		$input = [];
		// Staff::submit() checks the user, request method, and nonce before this reader runs.
		foreach ( self::schema( $command ) as $key => $type ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read this allowlisted field and validate it below.
			$value = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : null;
			if ( null === $value ) {
				continue;
			}
			$clean = self::clean( $value, $type );
			if ( null === $clean ) {
				return new \WP_Error( 'invalid_staff_form', __( 'One or more form fields are invalid. Open the form again and check your entries.', 'rentalbench' ) );
			}
			$input[ $key ] = $clean;
		}
		return $input;
	}

	private static function schema( string $command ): array {
		$fields = match ( $command ) {
			'create_order' => self::text( [ 'complete', 'starts_at', 'ends_at', 'fulfillment_type', 'payment_method' ] ) + self::ids( [ 'customer', 'billing_customer_address_id', 'delivery_customer_address_id' ] ) + [
				'selection' => [ 'index' => 73 ],
				'quantity'  => [ 'index' => 9 ],
				'billing'   => self::text( Staff_Orders::ADDRESS_KEYS ),
				'delivery'  => self::text( Staff_Orders::ADDRESS_KEYS ),
			],
			'return_order' => self::text( [ 'complete' ] ) + self::ids( [ 'order' ] ) + [
				'items' => [ 'uuid' => [ 'status' => 'text' ] + self::CONDITION ],
			],
			'order_item' => self::text( [ 'complete', 'operation' ] ) + self::ids( [ 'order', 'entry' ] ) + [
				'checkout_condition_notes' => 'notes',
			] + self::CONDITION,
			'order_management' => self::text( [ 'operation' ] ) + self::ids( [ 'order', 'assignee' ] ),
			'order_payment' => self::text( [ 'payment_method', 'amount_cents', 'currency' ] ) + self::ids( [ 'order' ] ),
			'save_customer' => self::text( [ 'name', 'email_address', 'phone' ] ) + self::ids( [ 'customer' ] ) + [ 'notes' => 'notes' ],
			'customer_operation' => self::text( [ 'operation' ] ) + self::ids( [ 'customer', 'entry' ] ) + [
				'address' => self::text( array_merge( Storefront_Account::ADDRESS_FIELDS, Storefront_Account::ADDRESS_FLAGS ) ),
			],
			'tax_profile' => self::text( [ 'operation', 'name', 'rate', 'scope', 'jurisdiction', 'provider_tax_code', 'exemption_reason', 'taxable', 'active', 'default_profile', 'profile' ] ) + self::ids( [ 'order', 'entry' ] ),
			'order_document' => self::text( [ 'operation', 'recipient' ] ) + self::ids( [ 'order', 'entry' ] ),
			'inventory' => self::inventory(),
			'inventory_imports' => self::text( [ 'operation', 'preview_revision' ] ) + self::ids( [ 'import' ] ) + [ 'mapping' => [ 'key' => 'index' ] ],
			'inventory_images' => self::ids( [ 'product', 'variant' ] ) + [ 'image' => 'attachment' ],
			'comment' => self::text( [ 'operation', 'view' ] ) + self::ids( [ 'entry', 'order', 'record' ] ) + [ 'body' => 'notes', 'mentions' => [ 'index' => 'uuid' ] ],
			'notification' => self::text( [ 'operation', 'preview_page' ] ) + self::ids( [ 'entry' ] ),
			'item_scan' => self::text( [ 'intent', 'sku' ] ) + self::ids( [ 'order', 'key' ] ) + [ 'payload' => 8192 ],
			'custom_fields' => self::text( [ 'complete', 'view' ] ) + self::ids( [ 'order', 'record', 'entry' ] ) + [ 'fields' => [ 'uuid' => 'text' ] ],
			'field_definition' => self::text( [ 'operation', 'name', 'applies_to', 'data_type', 'position', 'required' ] ) + self::ids( [ 'entry' ] ),
			'workspace_action' => self::workspace(),
			'account_action' => self::text( [ 'operation', 'first_name', 'last_name', 'email_address' ] ) + self::ids( [ 'entry' ] ) + [
				'current_password' => 256,
				'password' => 256,
				'password_confirmation' => 256,
			],
		};
		return [ 'location' => 'uuid' ] + $fields;
	}

	private static function inventory(): array {
		$fields = self::text( [ 'operation', 'inventory_kind', 'name', 'tax_profile', 'sale_price', 'sku', 'quantity', 'deposit', 'status', 'value' ] );
		foreach ( array_keys( Staff_Inventory_Forms::cadences() ) as $cadence ) {
			$fields[ 'rate_' . $cadence ] = 'text';
			$fields[ 'existing_rate_' . $cadence ] = 'text';
		}
		return $fields + self::ids( [ 'product', 'entry', 'category', 'variant' ] ) + [ 'description' => 'notes', 'notes' => 'notes' ];
	}

	private static function workspace(): array {
		return self::text( [
			'operation', 'complete', 'name', 'email_address', 'role', 'locations_complete',
			'address_line_1', 'address_line_2', 'city', 'state', 'postal_code', 'country', 'time_zone', 'currency',
			'slug', 'template_variant_key', 'status', 'pay_on_pickup_enabled', 'deposit_payment_enabled', 'full_payment_enabled',
			'hostname', 'billing_type', 'company_name', 'recipient_name', 'line1', 'line2', 'region',
			'tax_id_type', 'tax_id_value', 'registration_number', 'lookup_key', 'expected_amount_cents',
			'expected_introductory_offer', 'payment_method',
		] ) + self::ids( [ 'entry', 'workspace_id' ] ) + [
			'confirmation' => 'exact_text',
			'location_ids' => [ 'index' => 'uuid' ],
			'featured_ids' => [ 'index' => 'uuid' ],
			'hours' => self::text( [ 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ] ),
			'copy' => Staff_Webstore_Editor::copy_fields(),
		];
	}

	private static function text( array $keys ): array {
		return array_fill_keys( $keys, 'text' );
	}

	private static function ids( array $keys ): array {
		return array_fill_keys( $keys, 'uuid' );
	}

	private static function clean( mixed $value, array|string|int $type ): array|string|null {
		if ( is_array( $type ) ) {
			return is_array( $value ) ? self::clean_array( $value, $type ) : null;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}

		if ( is_int( $type ) ) {
			// Validate values whose exact bytes matter, such as a password or scanned code.
			return strlen( $value ) <= $type && preg_match( '//u', $value ) ? $value : null;
		}
		return match ( $type ) {
			'text'       => sanitize_text_field( $value ),
			'notes'      => sanitize_textarea_field( $value ),
			'exact_text' => preg_match( '//u', $value ) ? $value : null,
			'uuid'       => '' === $value || '' !== Staff::uuid( $value ) ? $value : null,
			'attachment' => '' === $value || '' !== Staff_Inventory_Images::attachment_id( $value ) ? $value : null,
			'index'      => '' === $value || ctype_digit( $value ) ? $value : null,
		};
	}

	private static function clean_array( array $values, array $schema ): ?array {
		$map_key = array_key_first( $schema );
		$map = 1 === count( $schema ) && in_array( $map_key, [ 'index', 'uuid', 'key' ], true );
		$clean = [];
		foreach ( $values as $key => $value ) {
			if ( $map ) {
				$valid_key = match ( $map_key ) {
					'index' => is_int( $key ) && $key >= 0,
					'uuid'  => '' !== Staff::uuid( $key ),
					'key'   => is_string( $key ) && preg_match( '/\A[a-z][a-z0-9_]*\z/', $key ),
				};
				if ( ! $valid_key ) {
					return null;
				}
				$type = $schema[ $map_key ];
			} elseif ( isset( $schema[ $key ] ) ) {
				$type = $schema[ $key ];
			} else {
				continue;
			}
			$clean[ $key ] = self::clean( $value, $type );
			if ( null === $clean[ $key ] ) {
				return null;
			}
		}
		return $clean;
	}
}
