<?php
/**
 * Workspace custom field definitions.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Field_Definitions {
	private const PATH = '/custom_field_definitions';

	public static function show( array $location, string $step, string $id, Api $api, string $token ): void {
		$base = [ 'view' => 'field-settings', 'location' => $location['id'] ];
		$fields = $api->staff( 'GET', self::PATH, [], $token );
		?>
		<h2><?php esc_html_e( 'Workspace custom fields', 'rentalbench' ); ?></h2>
		<?php
		if ( is_wp_error( $fields ) ) {
			( new Staff_Screen() )->notice( $fields->get_error_message() );
			return;
		}
		$field = array_column( $fields, null, 'id' )[ $id ] ?? [];
		if ( 'new' === $step || ( 'edit' === $step && $field ) ) {
			self::form( $base, $field );
			return;
		}
		if ( 'delete' === $step && $field ) {
			self::confirm_delete( $base, $field );
			return;
		}
		?>
		<p><a class="button button-primary" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'new' ] ) ); ?>"><?php esc_html_e( 'Add custom field', 'rentalbench' ); ?></a></p>
		<?php if ( ! $fields ) : ?>
			<p><?php esc_html_e( 'No custom fields have been added to this workspace.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<ol class="rentalbench-staff-feed">
				<?php foreach ( $fields as $field ) : ?>
					<li>
						<strong><?php echo esc_html( $field['name'] ); ?></strong>
						<p><?php echo esc_html( self::description( $field ) ); ?></p>
						<div class="rentalbench-staff-actions">
							<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'edit', 'entry' => $field['id'] ] ) ); ?>"><?php esc_html_e( 'Edit field', 'rentalbench' ); ?></a>
							<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'delete', 'entry' => $field['id'] ] ) ); ?>"><?php esc_html_e( 'Delete field', 'rentalbench' ); ?></a>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
		<?php
	}

	private static function form( array $base, array $field ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to custom fields', 'rentalbench' ); ?></a></p>
		<h3><?php echo esc_html( $field ? __( 'Edit field', 'rentalbench' ) : __( 'Add custom field', 'rentalbench' ) ); ?></h3>
		<?php Staff::form_open( 'field_definition', $base + [ 'operation' => $field ? 'update' : 'create', 'entry' => $field['id'] ?? '' ] ); ?>
		<p>
			<label for="rb-field-name"><?php esc_html_e( 'Field name', 'rentalbench' ); ?></label><br>
			<input id="rb-field-name" name="name" type="text" class="regular-text" value="<?php echo esc_attr( $field['name'] ?? '' ); ?>" required>
		</p>
		<?php if ( $field ) : ?>
			<p><?php echo esc_html( self::description( array_diff_key( $field, [ 'required' => true ] ) ) ); ?></p>
		<?php else : ?>
			<?php self::select( 'applies_to', __( 'Applies to', 'rentalbench' ), self::records() ); ?>
			<?php self::select( 'data_type', __( 'Value type', 'rentalbench' ), self::types() ); ?>
		<?php endif; ?>
		<p>
			<label for="rb-field-position"><?php esc_html_e( 'Position', 'rentalbench' ); ?></label><br>
			<input id="rb-field-position" name="position" type="number" step="1" min="0" max="2147483647" value="<?php echo esc_attr( $field['position'] ?? 0 ); ?>" required>
		</p>
		<p><label>
			<input type="checkbox" name="required" value="1" <?php checked( ! empty( $field['required'] ) ); ?>>
			<?php esc_html_e( 'Required', 'rentalbench' ); ?>
		</label></p>
		<?php submit_button( __( 'Save field', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function select( string $name, string $label, array $options ): void {
		?>
		<p>
			<label for="<?php echo esc_attr( 'rb-field-' . $name ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<select id="<?php echo esc_attr( 'rb-field-' . $name ); ?>" name="<?php echo esc_attr( $name ); ?>" required>
				<?php foreach ( $options as $value => $title ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $title ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	private static function confirm_delete( array $base, array $field ): void {
		?>
		<h3><?php echo esc_html( $field['name'] ); ?></h3>
		<p><?php esc_html_e( 'Deleting this field permanently removes the values saved for it.', 'rentalbench' ); ?></p>
		<?php Staff::form_open( 'field_definition', $base + [ 'operation' => 'delete', 'entry' => $field['id'] ] ); ?>
		<p class="submit">
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Delete field', 'rentalbench' ); ?></button>
			<a class="button" href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to custom fields', 'rentalbench' ); ?></a>
		</p>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$base = [ 'view' => 'field-settings', 'location' => Staff::uuid( $input['location'] ?? null ) ];
		$id = Staff::uuid( $input['entry'] ?? null );
		$action = Staff::field( $input, 'operation' );
		$methods = [ 'create' => 'POST', 'update' => 'PATCH', 'delete' => 'DELETE' ];
		if ( '' === $token || ! isset( $methods[ $action ] ) || ( 'create' !== $action && '' === $id ) ) {
			return [ __( 'Open the workspace custom fields before making changes.', 'rentalbench' ), $base ];
		}
		$page = $base + [ 'step' => [ 'create' => 'new', 'update' => 'edit', 'delete' => 'delete' ][ $action ], 'entry' => $id ];
		$fields = [];
		if ( 'delete' !== $action ) {
			$name = Staff::field( $input, 'name' );
			$position = Staff::field( $input, 'position' );
			if ( '' === $name || ! preg_match( '/\A[0-9]{1,10}\z/', $position ) || (int) $position > 2147483647 ) {
				return [ __( 'Enter a name and a valid field position.', 'rentalbench' ), $page ];
			}
			$fields = [ 'name' => $name, 'position' => (int) $position, 'required' => '1' === ( $input['required'] ?? null ) ];
			if ( 'create' === $action ) {
				$type = Staff::field( $input, 'data_type' );
				$record = Staff::field( $input, 'applies_to' );
				if ( ! isset( self::records()[ $record ], self::types()[ $type ] ) ) {
					return [ __( 'Choose a record and value type for this field.', 'rentalbench' ), $page ];
				}
				$fields += [ 'applies_to' => $record, 'data_type' => $type ];
			}
		}

		$result = $api->staff( $methods[ $action ], self::PATH . ( 'create' === $action ? '' : '/' . $id ),
			$fields ? [ 'custom_field_definition' => $fields ] : [], $token );
		if ( is_wp_error( $result ) ) {
			return [ $result, $page ];
		}
		return [ 'delete' === $action ? __( 'Custom field deleted.', 'rentalbench' ) : __( 'Custom field saved.', 'rentalbench' ), $base ];
	}

	private static function description( array $field ): string {
		return implode( ' · ', array_filter( [
			self::records()[ $field['applies_to'] ] ?? '',
			self::types()[ $field['data_type'] ] ?? '',
			empty( $field['required'] ) ? '' : __( 'Required', 'rentalbench' ),
		] ) );
	}

	private static function records(): array {
		return [
			'Product'     => __( 'Product', 'rentalbench' ),
			'ProductItem' => __( 'Rental unit', 'rentalbench' ),
			'Customer'    => __( 'Customer', 'rentalbench' ),
			'Order'       => __( 'Order', 'rentalbench' ),
		];
	}

	private static function types(): array {
		return [
			'text'    => __( 'Text', 'rentalbench' ),
			'number'  => __( 'Number', 'rentalbench' ),
			'date'    => __( 'Date', 'rentalbench' ),
			'boolean' => __( 'Yes or no', 'rentalbench' ),
		];
	}
}
