<?php
/**
 * Personal profile and avatar settings for the connected staff user.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff_Account_Profile {
	private const AVATAR_LIMIT = 5 * MB_IN_BYTES;

	public static function show( Api $api, string $token, array $page ): void {
		$profile = $api->staff( 'GET', '/profile', [], $token );
		if ( is_wp_error( $profile ) ) {
			( new Staff_Screen() )->notice( $profile->get_error_message() );
			return;
		}
		?>
		<h3><?php esc_html_e( 'Name', 'rentalbench' ); ?></h3>
		<?php Staff::form_open( 'account_action', $page + [ 'operation' => 'name' ] ); ?>
		<p>
			<label for="rb-account-first-name"><?php esc_html_e( 'First name', 'rentalbench' ); ?></label><br>
			<input id="rb-account-first-name" type="text" name="first_name" class="regular-text" autocomplete="given-name" value="<?php echo esc_attr( $profile['first_name'] ?? '' ); ?>">
		</p>
		<p>
			<label for="rb-account-last-name"><?php esc_html_e( 'Last name', 'rentalbench' ); ?></label><br>
			<input id="rb-account-last-name" type="text" name="last_name" class="regular-text" autocomplete="family-name" value="<?php echo esc_attr( $profile['last_name'] ?? '' ); ?>">
		</p>
		<?php submit_button( __( 'Save name', 'rentalbench' ) ); ?>
		</form>

		<h3><?php esc_html_e( 'Sign-in email', 'rentalbench' ); ?></h3>
		<?php Staff::form_open( 'account_action', $page + [ 'operation' => 'email' ] ); ?>
		<p>
			<label for="rb-account-email"><?php esc_html_e( 'RentalBench email address', 'rentalbench' ); ?></label><br>
			<input id="rb-account-email" type="email" name="email_address" class="regular-text" autocomplete="email" value="<?php echo esc_attr( $profile['email_address'] ); ?>" required>
		</p>
		<?php Staff_Account::password_input( 'current_password', __( 'Current RentalBench password', 'rentalbench' ) ); ?>
		<?php submit_button( __( 'Save email address', 'rentalbench' ) ); ?>
		</form>
		<?php self::avatar( $api, $token, $page, ! empty( $profile['avatar_url'] ) ); ?>
		<?php
	}

	private static function avatar( Api $api, string $token, array $page, bool $attached ): void {
		$limit = Staff_Upload::limit( true, self::AVATAR_LIMIT );
		?>
		<h3><?php esc_html_e( 'Profile image', 'rentalbench' ); ?></h3>
		<?php if ( $attached ) : ?>
			<?php
			$image = $api->staff( 'GET', '/profile/avatar', [], $token );
			$encoded = is_wp_error( $image ) ? '' : ( $image['png'] ?? '' );
			$decoded = is_string( $encoded ) && strlen( $encoded ) < 262144 ? base64_decode( $encoded, true ) : false;
			?>
			<?php if ( is_string( $decoded ) && str_starts_with( $decoded, "\x89PNG\r\n\x1a\n" ) ) : ?>
				<p><img width="128" src="<?php echo esc_attr( 'data:image/png;base64,' . base64_encode( $decoded ) ); ?>" alt="<?php esc_attr_e( 'Current RentalBench profile image', 'rentalbench' ); ?>"></p>
			<?php else : ?>
				<p><?php esc_html_e( 'The current image could not be displayed.', 'rentalbench' ); ?></p>
			<?php endif; ?>
			<?php Staff::form_open( 'account_action', $page + [ 'operation' => 'avatar-remove' ] ); ?>
			<p><button class="button" type="submit"><?php esc_html_e( 'Remove profile image', 'rentalbench' ); ?></button></p>
			</form>
		<?php endif; ?>
		<?php Staff::form_open( 'account_action', $page + [ 'operation' => 'avatar-upload' ], multipart: true ); ?>
		<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) $limit ); ?>">
		<p>
			<label for="rb-account-avatar"><?php esc_html_e( 'Profile image file', 'rentalbench' ); ?></label><br>
			<input type="file" id="rb-account-avatar" name="upload" accept=".jpg,.jpeg,.png,.gif,.webp" aria-describedby="rb-account-avatar-help" required>
		</p>
		<p id="rb-account-avatar-help" class="description">
			<?php
			/* translators: %s is the maximum profile image file size. */
			echo esc_html( sprintf( __( 'JPG, PNG, GIF, or WebP up to %s.', 'rentalbench' ), size_format( $limit ) ) );
			?>
		</p>
		<?php submit_button( $attached ? __( 'Replace profile image', 'rentalbench' ) : __( 'Upload profile image', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, string $operation, array $input ): string|WP_Error {
		if ( 'avatar-upload' === $operation ) {
			$file = Staff_Upload::read( true, self::AVATAR_LIMIT );
			$result = is_wp_error( $file ) ? $file : $api->staff_upload( '/profile/avatar', 'avatar', $file, $token );
			return is_wp_error( $result ) ? $result : __( 'Profile image saved.', 'rentalbench' );
		}
		if ( 'avatar-remove' === $operation ) {
			$result = $api->staff( 'DELETE', '/profile/avatar', [], $token );
			return is_wp_error( $result ) ? $result : __( 'Profile image removed.', 'rentalbench' );
		}
		if ( 'email' === $operation ) {
			$email = Staff::field( $input, 'email_address' );
			$password = Staff_Account::password_value( $input, 'current_password' );
			if ( ! is_email( $email ) || '' === $password ) {
				return __( 'Enter a valid email address and your current RentalBench password.', 'rentalbench' );
			}
			$result = $api->staff( 'PATCH', '/profile', [ 'profile' => [ 'email_address' => $email, 'current_password' => $password ] ], $token );
			return is_wp_error( $result ) ? $result : __( 'RentalBench sign-in email saved.', 'rentalbench' );
		}
		$result = $api->staff( 'PATCH', '/profile', [ 'profile' => [
			'first_name' => Staff::field( $input, 'first_name' ),
			'last_name'  => Staff::field( $input, 'last_name' ),
		] ], $token );
		return is_wp_error( $result ) ? $result : __( 'Profile name saved.', 'rentalbench' );
	}
}
