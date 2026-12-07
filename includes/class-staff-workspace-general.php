<?php
/**
 * Workspace name and logo.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Workspace_General {
	private const LOGO_LIMIT = 5 * MB_IN_BYTES;

	public static function show( Api $api, string $token, array $page ): void {
		$data = $api->staff( 'GET', '/organization', [], $token );
		if ( is_wp_error( $data ) ) {
			( new Staff_Screen() )->notice( $data->get_error_message() );
			return;
		}

		$logo = $data['logo_url'] ?? '';
		$has_logo = str_starts_with( $logo, '/rails/active_storage/representations/' );
		$limit = Staff_Upload::limit( true, self::LOGO_LIMIT );
		?>
		<h3><?php esc_html_e( 'Workspace details', 'rentalbench' ); ?></h3>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'workspace-name' ] ); ?>
		<p>
			<label for="rb-workspace-name"><?php esc_html_e( 'Workspace name', 'rentalbench' ); ?></label><br>
			<input type="text" id="rb-workspace-name" name="name" class="regular-text" value="<?php echo esc_attr( $data['name'] ); ?>" required>
		</p>
		<?php submit_button( __( 'Save workspace name', 'rentalbench' ) ); ?>
		</form>

		<h3><?php esc_html_e( 'Workspace logo', 'rentalbench' ); ?></h3>
		<?php if ( $has_logo ) : ?>
			<p><img class="rentalbench-webstore-hero" src="<?php echo esc_url( Api::origin() . $logo ); ?>" alt="<?php esc_attr_e( 'Current workspace logo', 'rentalbench' ); ?>" referrerpolicy="no-referrer"></p>
			<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'workspace-logo-remove' ] ); ?>
				<p><button class="button" type="submit"><?php esc_html_e( 'Remove logo', 'rentalbench' ); ?></button></p>
			</form>
		<?php endif; ?>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'workspace-logo-upload' ], multipart: true ); ?>
		<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) $limit ); ?>">
		<p>
			<label for="rb-workspace-logo"><?php esc_html_e( 'Logo file', 'rentalbench' ); ?></label><br>
			<input type="file" id="rb-workspace-logo" name="upload" accept=".jpg,.jpeg,.png,.webp,.gif" aria-describedby="rb-workspace-logo-size" required>
		</p>
		<p class="description" id="rb-workspace-logo-size">
			<?php
			/* translators: %s is the maximum logo upload size. */
			echo esc_html( sprintf( __( 'JPG, PNG, WebP, or GIF up to %s.', 'rentalbench' ), size_format( $limit ) ) );
			?>
		</p>
		<?php submit_button( $has_logo ? __( 'Replace logo', 'rentalbench' ) : __( 'Upload logo', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $page, string $operation, array $input ): array {
		$page['step'] = 'general';
		if ( '' === $token ) {
			return [ __( 'Connect to RentalBench before updating the workspace.', 'rentalbench' ), $page ];
		}

		if ( 'workspace-logo-upload' === $operation ) {
			$file = Staff_Upload::read( true, self::LOGO_LIMIT );
			$result = is_wp_error( $file ) ? $file : $api->staff_upload( '/organization', 'organization[logo]', $file, $token, method: 'PATCH' );
			return [ is_wp_error( $result ) ? $result : __( 'Workspace logo saved.', 'rentalbench' ), $page ];
		}

		$remove = 'workspace-logo-remove' === $operation;
		$name = Staff::field( $input, 'name' );
		if ( ! $remove && '' === $name ) {
			return [ __( 'Enter a workspace name.', 'rentalbench' ), $page ];
		}

		$attributes = $remove ? [ 'remove_logo' => true ] : [ 'name' => $name ];
		$result = $api->staff( 'PATCH', '/organization', [ 'organization' => $attributes ], $token );
		$message = $remove ? __( 'Workspace logo removed.', 'rentalbench' ) : __( 'Workspace name saved.', 'rentalbench' );
		return [ is_wp_error( $result ) ? $result : $message, $page ];
	}
}
