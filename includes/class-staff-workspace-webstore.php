<?php
/**
 * Webstore identity, publication, and checkout settings.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Workspace_Webstore {
	public static function show( Api $api, string $token, array $page, string $step, string $entry, bool $domains, Credential_Store $credentials ): void {
		if ( '' === $page['location'] ) {
			( new Staff_Screen() )->notice( __( 'Choose a location to manage the webstore.', 'rentalbench' ) );
			return;
		}
		$result = $api->staff( 'GET', self::path( $page['location'] ), [], $token );
		if ( is_wp_error( $result ) ) {
			( new Staff_Screen() )->notice( $result->get_error_message() );
			return;
		}

		$store = $result['webstore'];
		$page += [ 'step' => 'webstore' ];
		if ( empty( $store['id'] ) || 'webstore-basics' === $step ) {
			self::form( $page, $store, $result['template_variants'] );
		} elseif ( str_starts_with( $step, 'webstore-domain' ) ) {
			Staff_Webstore_Domains::show( $page, $store, $domains, $step, $entry, $credentials );
		} elseif ( in_array( $step, [ 'webstore-copy', 'webstore-featured', 'webstore-hero' ], true ) ) {
			Staff_Webstore_Editor::show( $page, $step, $result );
		} else {
			self::overview( $page, $store );
		}
	}

	private static function overview( array $page, array $store ): void {
		$steps = [
			'webstore-basics'   => __( 'Store and checkout settings', 'rentalbench' ),
			'webstore-copy'     => __( 'Storefront copy', 'rentalbench' ),
			'webstore-featured' => __( 'Featured products', 'rentalbench' ),
			'webstore-hero'     => __( 'Hero image', 'rentalbench' ),
			'webstore-domains'  => __( 'Domains', 'rentalbench' ),
		];
		$published = 'published' === $store['status'];
		$url = $store['public_url'];
		if ( str_starts_with( $url, '/webstores/' ) ) {
			$url = Api::origin() . $url;
		}
		?>
		<h3><?php echo esc_html( $store['name'] ); ?></h3>
		<p><?php echo esc_html( $published ? __( 'Published', 'rentalbench' ) : __( 'Draft', 'rentalbench' ) ); ?></p>
		<?php if ( $published ) : ?>
			<p><a href="<?php echo esc_url( $url, [ 'https' ] ); ?>"><?php esc_html_e( 'View published webstore', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<ul class="rentalbench-staff-feed">
			<?php foreach ( $steps as $step => $label ) : ?>
				<li><a href="<?php echo esc_url( Staff::url( array_replace( $page, [ 'step' => $step ] ) ) ); ?>"><?php echo esc_html( $label ); ?></a></li>
			<?php endforeach; ?>
		</ul>
		<p><a href="<?php echo esc_url( Api::origin() . '/' . rawurlencode( $page['location'] ) . '/webstore' ); ?>"><?php esc_html_e( 'Open RentalBench editor', 'rentalbench' ); ?></a></p>
		<?php
	}

	private static function form( array $page, array $store, array $variants ): void {
		$exists = ! empty( $store['id'] );
		if ( $exists ) {
			Staff_Workspace::back( $page, __( 'Back to webstore', 'rentalbench' ) );
		}
		?>
		<h3><?php echo esc_html( $exists ? __( 'Store and checkout settings', 'rentalbench' ) : __( 'Create webstore', 'rentalbench' ) ); ?></h3>
		<?php Staff::form_open( 'workspace_action', $page + [ 'operation' => $exists ? 'webstore-update' : 'webstore-create' ] ); ?>
		<p>
			<label for="rb-webstore-name"><?php esc_html_e( 'Store name', 'rentalbench' ); ?></label><br>
			<input id="rb-webstore-name" name="name" type="text" class="regular-text" value="<?php echo esc_attr( $store['name'] ); ?>" required>
		</p>
		<p>
			<label for="rb-webstore-slug"><?php esc_html_e( 'Store address slug', 'rentalbench' ); ?></label><br>
			<input id="rb-webstore-slug" name="slug" type="text" class="regular-text" value="<?php echo esc_attr( $store['slug'] ); ?>"
				aria-describedby="rb-webstore-slug-help" maxlength="63" autocapitalize="none" spellcheck="false" required>
		</p>
		<p id="rb-webstore-slug-help" class="description"><?php esc_html_e( 'Use lowercase letters, numbers, and hyphens. If the slug changes, update any WordPress storefront block or shortcode configured with the old slug.', 'rentalbench' ); ?></p>
		<p>
			<label for="rb-webstore-template"><?php esc_html_e( 'Template', 'rentalbench' ); ?></label><br>
			<select id="rb-webstore-template" name="template_variant_key" required>
				<?php foreach ( $variants as $variant ) : ?>
					<option value="<?php echo esc_attr( $variant['key'] ); ?>" <?php selected( $store['template_variant_key'], $variant['key'] ); ?>><?php echo esc_html( $variant['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="rb-webstore-status"><?php esc_html_e( 'Visibility', 'rentalbench' ); ?></label><br>
			<select id="rb-webstore-status" name="status" required>
				<option value="draft" <?php selected( $store['status'], 'draft' ); ?>><?php esc_html_e( 'Draft', 'rentalbench' ); ?></option>
				<option value="published" <?php selected( $store['status'], 'published' ); ?>><?php esc_html_e( 'Published', 'rentalbench' ); ?></option>
			</select>
		</p>
		<fieldset class="rentalbench-workspace-locations">
			<legend><?php esc_html_e( 'Checkout methods', 'rentalbench' ); ?></legend>
			<?php foreach ( self::payments() as $key => $label ) : ?>
				<p><label>
					<input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( $store[ $key ] ?? 'pay_on_pickup_enabled' === $key ); ?>>
					<?php echo esc_html( $label ); ?>
				</label></p>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Deposit and full payment become available after the workspace payment account is ready.', 'rentalbench' ); ?></p>
		</fieldset>
		<input type="hidden" name="complete" value="1">
		<?php submit_button( $exists ? __( 'Save webstore', 'rentalbench' ) : __( 'Create webstore', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $page, string $operation, array $input ): array {
		$page += [ 'step' => 'webstore' ];
		if ( '' === $token || '' === $page['location'] ) {
			return [ __( 'Open the webstore from an assigned location and try again.', 'rentalbench' ), $page ];
		}

		$path = self::path( $page['location'] );
		if ( ! in_array( $operation, [ 'webstore-create', 'webstore-update' ], true ) ) {
			return Staff_Webstore_Editor::submit( $api, $token, $path, $page, $operation, $input );
		}

		$edit = array_replace( $page, [ 'step' => 'webstore-basics' ] );
		$slug = strtolower( Staff::field( $input, 'slug' ) );
		if ( ! preg_match( '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug ) || strlen( $slug ) > 63 ) {
			return [ __( 'Use an address slug with letters, numbers, and single hyphens between words.', 'rentalbench' ), $edit ];
		}

		$name = Staff::field( $input, 'name' );
		$template = Staff::field( $input, 'template_variant_key' );
		$status = Staff::field( $input, 'status' );
		if ( '' === $name || ! preg_match( '/\A[a-z0-9_]+\z/', $template ) || ! in_array( $status, [ 'draft', 'published' ], true ) || '1' !== ( $input['complete'] ?? null ) ) {
			return [ __( 'Complete the store settings before saving.', 'rentalbench' ), $edit ];
		}
		$found = $api->staff( 'GET', $path . '/slug_availability', [ 'slug' => $slug ], $token );
		if ( is_wp_error( $found ) ) {
			return [ $found, $edit ];
		}
		if ( empty( $found['available'] ) ) {
			$message = 'reserved' === ( $found['reason'] ?? '' )
				? __( 'This webstore address is reserved. Choose another slug.', 'rentalbench' )
				: __( 'This webstore address is already in use. Choose another slug.', 'rentalbench' );
			return [ $message, $edit ];
		}

		$data = [ 'name' => $name, 'slug' => $slug, 'template_variant_key' => $template, 'status' => $status ];
		foreach ( array_keys( self::payments() ) as $key ) {
			$data[ $key ] = '1' === ( $input[ $key ] ?? null );
		}
		$create = 'webstore-create' === $operation;
		$result = $api->staff( $create ? 'POST' : 'PATCH', $path, [ 'webstore' => $data ], $token );
		return is_wp_error( $result ) ? [ $result, $edit ] : [ $create ? __( 'Webstore created.', 'rentalbench' ) : __( 'Webstore saved.', 'rentalbench' ), $page ];
	}

	private static function path( string $location ): string {
		return '/locations/' . $location . '/webstore';
	}

	private static function payments(): array {
		return [
			'pay_on_pickup_enabled'    => __( 'Pay on pickup', 'rentalbench' ),
			'deposit_payment_enabled'  => __( 'Online deposit', 'rentalbench' ),
			'full_payment_enabled'     => __( 'Full payment online', 'rentalbench' ),
		];
	}
}
