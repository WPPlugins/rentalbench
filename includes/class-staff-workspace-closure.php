<?php
/**
 * Confirm deletion of the connected workspace.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Workspace_Closure {
	public static function show( array $page, array $workspace ): void {
		Staff_Workspace::back( $page + [ 'step' => 'billing' ], __( 'Back to billing', 'rentalbench' ) );
		?>
		<h3><?php esc_html_e( 'Delete workspace', 'rentalbench' ); ?></h3>
		<p><?php esc_html_e( 'Access ends immediately for all staff and customers. RentalBench cancels recurring subscription billing and schedules workspace data and uploaded files for permanent erasure after 30 days. Stripe retains its own billing records.', 'rentalbench' ); ?></p>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => 'workspace-close', 'workspace_id' => $workspace['id'] ] ); ?>
		<p>
			<label for="rb-workspace-closure">
				<?php
				/* translators: %s is the exact current workspace name. */
				echo esc_html( sprintf( __( 'Type %s to confirm', 'rentalbench' ), $workspace['name'] ) );
				?>
			</label><br>
			<input id="rb-workspace-closure" name="confirmation" type="text" class="regular-text" autocomplete="off" spellcheck="false" required>
		</p>
		<p><button class="button button-link-delete" type="submit"><?php esc_html_e( 'Delete workspace', 'rentalbench' ); ?></button></p>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $page, array $input, Credential_Store $credentials ): array {
		$page['step'] = 'billing-close';
		$id = Staff::uuid( $input['workspace_id'] ?? null );
		$confirmation = $input['confirmation'] ?? null;
		if ( '' === $token || '' === $id || ! is_string( $confirmation ) || '' === $confirmation ) {
			return [ __( 'Open the connected workspace and type its exact name to confirm deletion.', 'rentalbench' ), $page ];
		}

		$workspace = $api->staff( 'GET', '/bootstrap', [], $token );
		if ( is_wp_error( $workspace ) ) {
			return [ $workspace, $page ];
		}
		$name = $workspace['organization']['name'] ?? null;
		if ( 'admin' !== ( $workspace['user']['role'] ?? null ) || $id !== ( $workspace['organization']['id'] ?? null ) ||
			! is_string( $name ) || $confirmation !== $name ) {
			return [ __( 'Open the connected workspace and type its exact name to confirm deletion.', 'rentalbench' ), $page ];
		}

		$result = $api->staff( 'POST', '/organization_closure', [ 'workspace_id' => $id, 'confirmation' => $name ], $token, 40 );
		if ( is_wp_error( $result ) ) {
			return [ $result, $page ];
		}

		$credentials->forget( 'token' );
		return [ __( 'Workspace closed. RentalBench will erase its data after 30 days.', 'rentalbench' ), [] ];
	}
}
