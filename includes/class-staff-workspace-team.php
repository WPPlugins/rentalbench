<?php
/**
 * Team invitations, roles, location access, and activation.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Workspace_Team {
	public static function show( Api $api, string $token, array $locations, array $base, string $step, string $id ): void {
		$team = $api->staff( 'GET', '/team', [], $token );
		if ( is_wp_error( $team ) ) {
			( new Staff_Screen() )->notice( $team->get_error_message() );
			return;
		}

		$features = $team['features'] ?? [];
		$invite = in_array( 'invitations', $features, true ) && $locations;
		$roles = in_array( 'user_roles', $features, true );
		$member = array_column( $team['members'], null, 'id' )[ $id ] ?? [];
		if ( 'team-invite' === $step && $invite ) {
			self::invitation( $base, $locations );
			return;
		}
		if ( $member && in_array( $step, self::actions( $member, $roles, (bool) $locations ), true ) ) {
			self::member( $base, $locations, $member, $step );
			return;
		}
		self::listing( $base, $locations, $team, $invite, $roles );
	}

	private static function listing( array $base, array $locations, array $team, bool $invite, bool $roles ): void {
		$names = array_column( $locations, 'name', 'id' );
		$usage = number_format_i18n( (int) $team['usage']['users'] );
		$limit = $team['limits']['users'] ?? null;
		?>
		<h3><?php esc_html_e( 'Team', 'rentalbench' ); ?></h3>
		<p>
			<?php
			if ( null === $limit ) {
				/* translators: %s is the number of active users. */
				echo esc_html( sprintf( __( 'Active users: %s', 'rentalbench' ), $usage ) );
			} else {
				/* translators: 1: active users, 2: plan's active user limit. */
				echo esc_html( sprintf( __( 'Active users: %1$s of %2$s', 'rentalbench' ), $usage, number_format_i18n( (int) $limit ) ) );
			}
			?>
		</p>
		<?php if ( $invite ) : ?>
			<p><a class="button button-primary" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'team-invite' ] ) ); ?>"><?php esc_html_e( 'Invite teammate', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<h4><?php esc_html_e( 'Team members', 'rentalbench' ); ?></h4>
		<ul class="rentalbench-staff-feed">
			<?php foreach ( $team['members'] as $member ) : ?>
				<li>
					<strong><?php echo esc_html( $member['name'] ); ?></strong>
					<?php if ( $member['name'] !== $member['email_address'] ) : ?>
						<br><?php echo esc_html( $member['email_address'] ); ?>
					<?php endif; ?>
					<p><?php echo esc_html( self::roles()[ $member['role'] ] ?? '' ); ?> · <?php echo esc_html( self::status( $member['status'] ) ); ?></p>
					<p><?php echo esc_html( self::location_names( $member, $names ) ); ?></p>
					<div class="rentalbench-staff-actions">
						<?php foreach ( self::actions( $member, $roles, (bool) $locations ) as $action ) : ?>
							<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => $action, 'entry' => $member['id'] ] ) ); ?>"><?php echo esc_html( self::action_label( $action ) ); ?></a>
						<?php endforeach; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
		<h4><?php esc_html_e( 'Invitations', 'rentalbench' ); ?></h4>
		<?php if ( empty( $team['invitations'] ) ) : ?>
			<p><?php esc_html_e( 'No invitations have been sent.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<ul class="rentalbench-staff-feed">
				<?php foreach ( $team['invitations'] as $invitation ) : ?>
					<li>
						<strong><?php echo esc_html( $invitation['email_address'] ); ?></strong>
						<p><?php echo esc_html( self::roles()[ $invitation['role'] ] ?? '' ); ?> · <?php echo esc_html( self::status( $invitation['status'] ) ); ?></p>
						<p><?php echo esc_html( self::location_names( $invitation, $names ) ); ?></p>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	private static function invitation( array $base, array $locations ): void {
		Staff_Workspace::back( $base + [ 'step' => 'team' ], __( 'Back to team', 'rentalbench' ) );
		?>
		<h3><?php esc_html_e( 'Invite teammate', 'rentalbench' ); ?></h3>
		<?php Staff::form_open( 'workspace_action', $base + [ 'operation' => 'team-invite' ] ); ?>
		<p>
			<label for="rb-team-email"><?php esc_html_e( 'Email address', 'rentalbench' ); ?></label><br>
			<input id="rb-team-email" name="email_address" type="email" class="regular-text" required>
		</p>
		<?php self::role( 'basic' ); ?>
		<p class="description"><?php esc_html_e( 'Select at least one location for a manager or staff member. Admins have access to all locations.', 'rentalbench' ); ?></p>
		<?php self::location_options( $locations, [] ); ?>
		<?php submit_button( __( 'Send invitation', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function member( array $base, array $locations, array $member, string $step ): void {
		$back = $base + [ 'step' => 'team' ];
		Staff_Workspace::back( $back, __( 'Back to team', 'rentalbench' ) );
		?>
		<h3><?php echo esc_html( self::action_label( $step ) ); ?></h3>
		<p><?php echo esc_html( $member['name'] ); ?></p>
		<?php Staff::form_open( 'workspace_action', $base + [ 'operation' => $step, 'entry' => $member['id'] ] ); ?>
		<?php if ( 'team-role' === $step ) : ?>
			<?php self::role( $member['role'] ); ?>
			<p class="description"><?php esc_html_e( 'Admins have access to all locations and workspace settings.', 'rentalbench' ); ?></p>
			<?php submit_button( __( 'Save role', 'rentalbench' ) ); ?>
		<?php elseif ( 'team-access' === $step ) : ?>
			<?php self::location_options( $locations, $member['location_ids'] ); ?>
			<?php submit_button( __( 'Save location access', 'rentalbench' ) ); ?>
		<?php else : ?>
			<p><?php echo esc_html( 'team-deactivate' === $step
				? __( 'This signs the teammate out of RentalBench and removes their access. Their activity history is preserved.', 'rentalbench' )
				: __( 'This restores access with the teammate’s assigned role and locations.', 'rentalbench' ) ); ?></p>
			<p class="submit rentalbench-staff-actions">
				<button type="submit" class="button button-primary"><?php echo esc_html( self::action_label( $step ) ); ?></button>
				<a class="button" href="<?php echo esc_url( Staff::url( $back ) ); ?>"><?php esc_html_e( 'Cancel', 'rentalbench' ); ?></a>
			</p>
		<?php endif; ?>
		</form>
		<?php
	}

	private static function role( string $selected ): void {
		?>
		<p>
			<label for="rb-team-role"><?php esc_html_e( 'Role', 'rentalbench' ); ?></label><br>
			<select id="rb-team-role" name="role" required>
				<?php foreach ( self::roles() as $role => $label ) : ?>
					<option value="<?php echo esc_attr( $role ); ?>" <?php selected( $selected, $role ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	private static function location_options( array $locations, array $selected ): void {
		?>
		<fieldset class="rentalbench-workspace-locations">
			<legend><?php esc_html_e( 'Location access', 'rentalbench' ); ?></legend>
			<?php foreach ( $locations as $location ) : ?>
				<p><label>
					<input type="checkbox" name="location_ids[]" value="<?php echo esc_attr( $location['id'] ); ?>" <?php checked( in_array( $location['id'], $selected, true ) ); ?>>
					<?php echo esc_html( $location['name'] ); ?>
				</label></p>
			<?php endforeach; ?>
		</fieldset>
		<input type="hidden" name="locations_complete" value="1">
		<?php
	}

	public static function submit( Api $api, string $token, array $base, string $operation, string $id, array $input ): array {
		$back = $base + [ 'step' => 'team' ];
		$page = $base + [ 'step' => $operation, 'entry' => $id ];
		if ( '' === $token || ( 'team-invite' !== $operation && '' === $id ) ) {
			return [ __( 'Open the team settings before making changes.', 'rentalbench' ), $back ];
		}
		$path = '/team/members/' . $id;
		$role = Staff::field( $input, 'role' );
		if ( in_array( $operation, [ 'team-invite', 'team-role' ], true ) && ! isset( self::roles()[ $role ] ) ) {
			return [ __( 'Choose a team role.', 'rentalbench' ), $page ];
		}
		if ( in_array( $operation, [ 'team-invite', 'team-access' ], true ) ) {
			$locations = self::locations_from( $input );
			if ( is_wp_error( $locations ) ) {
				return [ $locations, $page ];
			}
			if ( ! $locations && ( 'team-access' === $operation || 'admin' !== $role ) ) {
				return [ __( 'Select at least one location.', 'rentalbench' ), $page ];
			}
		}

		if ( 'team-invite' === $operation ) {
			$email = sanitize_email( Staff::field( $input, 'email_address' ) );
			if ( ! is_email( $email ) ) {
				return [ __( 'Enter a valid email address.', 'rentalbench' ), $page ];
			}
			$result = $api->staff( 'POST', '/team/invitations', [ 'invitation' => [ 'email_address' => $email, 'role' => $role, 'location_ids' => $locations ] ], $token );
			$message = __( 'Invitation sent.', 'rentalbench' );
		} elseif ( 'team-role' === $operation ) {
			$result = $api->staff( 'PATCH', $path . '/role', [ 'role' => $role ], $token );
			$message = __( 'Role saved.', 'rentalbench' );
		} elseif ( 'team-access' === $operation ) {
			$result = $api->staff( 'PATCH', $path . '/location_access', [ 'location_ids' => $locations ], $token );
			$message = __( 'Location access saved.', 'rentalbench' );
		} else {
			$deactivate = 'team-deactivate' === $operation;
			$result = $api->staff( $deactivate ? 'DELETE' : 'POST', $path . '/activation', [], $token );
			$message = $deactivate ? __( 'Teammate deactivated.', 'rentalbench' ) : __( 'Teammate reactivated.', 'rentalbench' );
		}

		return is_wp_error( $result ) ? [ $result, $page ] : [ $message, $back ];
	}

	private static function actions( array $member, bool $roles, bool $locations ): array {
		if ( $member['current'] ) {
			return [];
		}
		$actions = $roles ? [ 'team-role' ] : [];
		if ( $locations && 'admin' !== $member['role'] ) {
			$actions[] = 'team-access';
		}
		$actions[] = 'active' === $member['status'] ? 'team-deactivate' : 'team-reactivate';
		return $actions;
	}

	private static function locations_from( array $input ): array|\WP_Error {
		$ids = $input['location_ids'] ?? [];
		if ( ! is_array( $ids ) || '1' !== ( $input['locations_complete'] ?? null ) || in_array( '', array_map( [ Staff::class, 'uuid' ], $ids ), true ) ) {
			return new \WP_Error( 'invalid_location_access', __( 'Submit the complete location access form.', 'rentalbench' ) );
		}
		return array_values( array_unique( $ids ) );
	}

	private static function location_names( array $person, array $names ): string {
		if ( 'admin' === $person['role'] ) {
			return __( 'All locations', 'rentalbench' );
		}
		$assigned = array_intersect_key( $names, array_fill_keys( $person['location_ids'], true ) );
		return $assigned ? implode( ', ', $assigned ) : __( 'No assigned locations', 'rentalbench' );
	}

	private static function action_label( string $action ): string {
		return match ( $action ) {
			'team-role'       => __( 'Change role', 'rentalbench' ),
			'team-access'     => __( 'Edit location access', 'rentalbench' ),
			'team-deactivate' => __( 'Deactivate teammate', 'rentalbench' ),
			'team-reactivate' => __( 'Reactivate teammate', 'rentalbench' ),
		};
	}

	private static function roles(): array {
		return [
			'basic'   => __( 'Staff', 'rentalbench' ),
			'manager' => __( 'Manager', 'rentalbench' ),
			'admin'   => __( 'Admin', 'rentalbench' ),
		];
	}

	private static function status( string $status ): string {
		return match ( $status ) {
			'active'      => __( 'Active', 'rentalbench' ),
			'deactivated' => __( 'Deactivated', 'rentalbench' ),
			'pending'     => __( 'Pending', 'rentalbench' ),
			'accepted'    => __( 'Accepted', 'rentalbench' ),
			'expired'     => __( 'Expired', 'rentalbench' ),
			default       => '',
		};
	}
}
