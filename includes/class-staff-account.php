<?php
/**
 * Personal account navigation, password changes, and session management.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff_Account {
	public static function show( Api $api, string $token, array $page, string $step, string $entry ): void {
		$sections = [
			'profile' => __( 'Profile', 'rentalbench' ),
			'password' => __( 'Password', 'rentalbench' ),
			'sessions' => __( 'Sessions', 'rentalbench' ),
			'connected' => __( 'Connected accounts', 'rentalbench' ),
		];
		$selected = 'session-review' === $step ? 'sessions' : $step;
		$selected = array_key_exists( $selected, $sections ) ? $selected : 'profile';
		?>
		<p><a href="<?php echo esc_url( Staff::url( [ 'location' => $page['location'] ] ) ); ?>"><?php esc_html_e( 'Back to operations', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Account settings', 'rentalbench' ); ?></h2>
		<nav aria-label="<?php esc_attr_e( 'RentalBench account settings', 'rentalbench' ); ?>">
			<ul class="rentalbench-staff-actions rentalbench-workspace-nav">
				<?php foreach ( $sections as $section => $label ) : ?>
					<li><a href="<?php echo esc_url( Staff::url( $page + [ 'step' => $section ] ) ); ?>" <?php if ( $section === $selected ) : ?>aria-current="page"<?php endif; ?>><?php echo esc_html( $label ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</nav>
		<?php
		match ( $selected ) {
			'password' => self::password( $page ),
			'sessions' => self::sessions( $api, $token, $page, 'session-review' === $step ? $entry : '' ),
			'connected' => self::connected( $api, $token ),
			default => Staff_Account_Profile::show( $api, $token, $page ),
		};
	}

	private static function password( array $page ): void {
		?>
		<h3><?php esc_html_e( 'Change RentalBench password', 'rentalbench' ); ?></h3>
		<p><?php esc_html_e( 'Changing the password signs out your other RentalBench sessions.', 'rentalbench' ); ?></p>
		<?php Staff::form_open( 'account_action', $page + [ 'operation' => 'password' ] ); ?>
		<?php self::password_input( 'current_password', __( 'Current RentalBench password', 'rentalbench' ) ); ?>
		<?php self::password_input( 'password', __( 'New password', 'rentalbench' ) ); ?>
		<?php self::password_input( 'password_confirmation', __( 'Confirm new password', 'rentalbench' ) ); ?>
		<?php submit_button( __( 'Change password', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function password_input( string $name, string $label ): void {
		$id = 'rb-account-' . $name;
		$current = 'current_password' === $name;
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<input id="<?php echo esc_attr( $id ); ?>" type="password" name="<?php echo esc_attr( $name ); ?>" class="regular-text"
				autocomplete="<?php echo esc_attr( $current ? 'current-password' : 'new-password' ); ?>" <?php if ( ! $current ) : ?>minlength="8"<?php endif; ?> required>
		</p>
		<?php
	}

	public static function password_value( array $input, string $name ): string {
		$value = $input[ $name ] ?? null;
		return is_string( $value ) && strlen( $value ) <= 256 ? $value : '';
	}

	private static function sessions( Api $api, string $token, array $page, string $entry ): void {
		$sessions = $api->staff( 'GET', '/sessions', [], $token );
		?>
		<h3><?php esc_html_e( 'RentalBench sessions', 'rentalbench' ); ?></h3>
		<?php
		if ( is_wp_error( $sessions ) ) {
			( new Staff_Screen() )->notice( $sessions->get_error_message() );
			return;
		}
		if ( '' !== $entry ) {
			self::review_session( $sessions, $entry, $page );
			return;
		}
		?>
		<ul class="rentalbench-staff-feed">
			<?php foreach ( $sessions as $session ) : ?>
				<li>
					<strong><?php echo esc_html( self::session_name( $session ) ); ?></strong>
					<?php self::session_details( $session ); ?>
					<?php if ( ! empty( $session['current'] ) ) : ?>
						<p><?php esc_html_e( 'This WordPress connection', 'rentalbench' ); ?></p>
					<?php else : ?>
						<a href="<?php echo esc_url( Staff::url( $page + [ 'step' => 'session-review', 'entry' => $session['id'] ] ) ); ?>"><?php esc_html_e( 'End session…', 'rentalbench' ); ?></a>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private static function review_session( array $sessions, string $id, array $page ): void {
		Staff_Workspace::back( $page + [ 'step' => 'sessions' ], __( 'Back to sessions', 'rentalbench' ) );
		foreach ( $sessions as $session ) {
			if ( $id === $session['id'] && empty( $session['current'] ) ) {
				?>
				<h4><?php echo esc_html( self::session_name( $session ) ); ?></h4>
				<?php self::session_details( $session ); ?>
				<?php Staff::form_open( 'account_action', $page + [ 'operation' => 'session-end', 'entry' => $id ] ); ?>
				<p><button class="button button-primary" type="submit"><?php esc_html_e( 'End this session', 'rentalbench' ); ?></button></p>
				</form>
				<?php
				return;
			}
		}
		( new Staff_Screen() )->notice( __( 'This session is no longer available to end.', 'rentalbench' ) );
	}

	private static function session_name( array $session ): string {
		if ( ! empty( $session['device_name'] ) ) {
			return $session['device_name'];
		}
		return match ( $session['platform'] ?? '' ) {
			'wordpress' => __( 'WordPress', 'rentalbench' ),
			'chatgpt' => __( 'ChatGPT', 'rentalbench' ),
			'claude' => __( 'Claude', 'rentalbench' ),
			'browser' => __( 'Web browser', 'rentalbench' ),
			default => __( 'Mobile app', 'rentalbench' ),
		};
	}

	private static function session_details( array $session ): void {
		$used = strtotime( $session['last_used_at'] ?? '' );
		?>
		<dl class="rentalbench-domain-details">
			<?php if ( false !== $used ) : ?>
				<dt><?php esc_html_e( 'Last active', 'rentalbench' ); ?></dt>
				<dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $used ) ); ?></dd>
			<?php endif; ?>
			<?php if ( ! empty( $session['ip_address'] ) ) : ?>
				<dt><?php esc_html_e( 'IP address', 'rentalbench' ); ?></dt>
				<dd><?php echo esc_html( $session['ip_address'] ); ?></dd>
			<?php endif; ?>
		</dl>
		<?php
	}

	private static function connected( Api $api, string $token ): void {
		$result = $api->staff( 'GET', '/connected_accounts', [], $token );
		?>
		<h3><?php esc_html_e( 'Connected sign-in providers', 'rentalbench' ); ?></h3>
		<?php if ( is_wp_error( $result ) ) : ?>
			<?php ( new Staff_Screen() )->notice( $result->get_error_message() ); ?>
			<?php return; ?>
		<?php endif; ?>
		<?php if ( empty( $result['accounts'] ) ) : ?>
			<p><?php esc_html_e( 'No sign-in providers are connected.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<ul class="rentalbench-staff-feed">
				<?php foreach ( $result['accounts'] as $account ) : ?>
					<li><strong><?php echo esc_html( 'google' === $account['provider'] ? 'Google' : ( 'apple' === $account['provider'] ? 'Apple' : $account['provider'] ) ); ?></strong>
						<?php if ( ! empty( $account['email_address'] ) ) : ?>
							<br><?php echo esc_html( $account['email_address'] ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p><?php esc_html_e( 'To connect a provider, open Connected accounts in the RentalBench mobile app.', 'rentalbench' ); ?></p>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$page = [ 'view' => 'account', 'location' => Staff::uuid( $input['location'] ?? null ) ];
		if ( '' === $token ) {
			return [ __( 'Connect to RentalBench before changing your account.', 'rentalbench' ), $page ];
		}
		$operation = Staff::field( $input, 'operation' );
		return match ( $operation ) {
			'name', 'email', 'avatar-upload', 'avatar-remove' => [ Staff_Account_Profile::submit( $api, $token, $operation, $input ), $page ],
			'password' => [ self::change_password( $api, $token, $input ), $page + [ 'step' => 'password' ] ],
			'session-end' => [ self::end_session( $api, $token, Staff::uuid( $input['entry'] ?? null ) ), $page + [ 'step' => 'sessions' ] ],
			default => [ __( 'Open Account settings to make changes.', 'rentalbench' ), $page ],
		};
	}

	private static function change_password( Api $api, string $token, array $input ): string|WP_Error {
		$passwords = [];
		foreach ( [ 'current_password', 'password', 'password_confirmation' ] as $field ) {
			$passwords[ $field ] = self::password_value( $input, $field );
			if ( '' === $passwords[ $field ] ) {
				return __( 'Complete all password fields.', 'rentalbench' );
			}
		}
		if ( $passwords['password'] !== $passwords['password_confirmation'] ) {
			return __( 'The new passwords must match.', 'rentalbench' );
		}

		$result = $api->staff( 'PATCH', '/password', [ 'password' => $passwords ], $token );
		return is_wp_error( $result ) ? $result : __( 'RentalBench password changed.', 'rentalbench' );
	}

	private static function end_session( Api $api, string $token, string $entry ): string|WP_Error {
		if ( '' === $entry ) {
			return __( 'Choose an active session to end.', 'rentalbench' );
		}
		$result = $api->staff( 'DELETE', '/sessions/' . $entry, [], $token );
		return is_wp_error( $result ) ? $result : __( 'RentalBench session ended.', 'rentalbench' );
	}
}
