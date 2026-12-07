<?php
/**
 * Typed custom field values on rental records.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Custom_Fields {
	public static function link( array $base ): void {
		?>
		<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'custom-fields' ] ) ); ?>"><?php esc_html_e( 'Edit custom fields', 'rentalbench' ); ?></a>
		<?php
	}

	public static function show( array $base, array $record ): void {
		$fields = $record['custom_fields'] ?? [];
		$back = array_diff_key( $base, [ 'entry' => true ] );
		?>
		<p><a href="<?php echo esc_url( Staff::url( $back ) ); ?>"><?php esc_html_e( 'Back to record', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Custom fields', 'rentalbench' ); ?></h2>
		<p><?php echo esc_html( $record['name'] ?? $record['sku'] ?? $record['customer_name'] ?? '' ); ?></p>
		<?php
		if ( ! $fields ) {
			?>
			<p><?php esc_html_e( 'No custom fields are defined for this record type.', 'rentalbench' ); ?></p>
			<?php
			return;
		}
		Staff::form_open( 'custom_fields', $base );
		foreach ( $fields as $field ) {
			self::field( $field );
		}
		?>
		<input type="hidden" name="complete" value="1">
		<?php submit_button( __( 'Save custom fields', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function field( array $field ): void {
		$id = 'rb-custom-field-' . $field['id'];
		$name = 'fields[' . $field['id'] . ']';
		$value = $field['value'] ?? '';
		$required = ! empty( $field['required'] );
		$types = [ 'text' => 'text', 'number' => 'number', 'date' => 'date' ];
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>">
				<?php echo esc_html( $field['name'] ); ?>
				<?php if ( $required ) : ?>
					<span class="description"><?php esc_html_e( '(required)', 'rentalbench' ); ?></span>
				<?php endif; ?>
			</label><br>
			<?php if ( 'boolean' === $field['data_type'] ) : ?>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php if ( $required ) : ?>required<?php endif; ?>>
					<option value=""><?php esc_html_e( 'Choose a value', 'rentalbench' ); ?></option>
					<option value="true" <?php selected( 'true', $value ); ?>><?php esc_html_e( 'Yes', 'rentalbench' ); ?></option>
					<option value="false" <?php selected( 'false', $value ); ?>><?php esc_html_e( 'No', 'rentalbench' ); ?></option>
				</select>
			<?php elseif ( isset( $types[ $field['data_type'] ] ) ) : ?>
				<input id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" type="<?php echo esc_attr( $types[ $field['data_type'] ] ); ?>"
					value="<?php echo esc_attr( $value ); ?>" class="regular-text"
					<?php if ( 'number' === $field['data_type'] ) : ?>step="any"<?php endif; ?> <?php if ( $required ) : ?>required<?php endif; ?>>
			<?php endif; ?>
		</p>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$location = Staff::uuid( $input['location'] ?? null );
		$view = Staff::field( $input, 'view' );
		$key = 'orders' === $view ? 'order' : 'record';
		$record = Staff::uuid( $input[ $key ] ?? null );
		$unit = Staff::uuid( $input['entry'] ?? null );
		$page = [ 'view' => $view, 'location' => $location, $key => $record, 'step' => 'custom-fields', 'entry' => $unit ];
		$fields = $input['fields'] ?? null;
		if ( '' === $token || '' === $location || '' === $record || ! is_array( $fields ) || '1' !== ( $input['complete'] ?? null ) ||
			! in_array( $view, [ 'orders', 'customers', 'products' ], true ) || ( ! empty( $input['entry'] ) && ( '' === $unit || 'products' !== $view ) ) ) {
			return [ __( 'Open the record and submit the complete custom fields form.', 'rentalbench' ), $page ];
		}
		$values = [];
		foreach ( $fields as $id => $value ) {
			if ( '' === Staff::uuid( $id ) || ! is_string( $value ) ) {
				return [ __( 'Open the record again before editing its custom fields.', 'rentalbench' ), $page ];
			}
			$values[ $id ] = sanitize_text_field( $value );
		}
		$path = '/locations/' . $location . '/' . $view . '/' . $record;
		if ( '' !== $unit ) {
			$path .= '/product_items/' . $unit;
		}
		$result = $api->staff( 'PATCH', $path . '/custom_fields', [ 'custom_fields' => $values ], $token );
		return [ is_wp_error( $result ) ? $result : __( 'Custom fields saved.', 'rentalbench' ), $page ];
	}
}
