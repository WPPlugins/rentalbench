<?php
/**
 * Site-level setup for browser checkout and its return page.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Payment_Settings {
	private const PAGE_OPTION = 'rentalbench_checkout_page';
	private const INSTALLATION_OPTION = 'rentalbench_checkout_installation';
	private const ACTION = 'rentalbench_checkout_installation';

	public static function register(): void {
		add_action( 'admin_init', [ self::class, 'register_setting' ] );
		add_action( 'admin_post_' . self::ACTION, [ self::class, 'update' ] );
	}

	public static function register_setting(): void {
		register_setting( 'rentalbench', self::PAGE_OPTION, [
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 0,
		] );
	}

	public static function select_page(): void {
		$selected = (int) get_option( self::PAGE_OPTION, 0 );
		$pages    = get_pages( [ 'post_status' => [ 'publish' ] ] );
		?>
		<select id="rentalbench-checkout-page" name="<?php echo esc_attr( self::PAGE_OPTION ); ?>">
			<option value="0"><?php esc_html_e( 'Choose a page', 'rentalbench' ); ?></option>
			<?php foreach ( $pages ?: [] as $page ) : ?>
				<?php if ( self::eligible_page( $page ) ) : ?>
					<option value="<?php echo esc_attr( (string) $page->ID ); ?>" <?php selected( $selected, $page->ID ); ?>>
						<?php echo esc_html( $page->post_title ?: __( 'Untitled page', 'rentalbench' ) ); ?>
					</option>
				<?php endif; ?>
			<?php endforeach; ?>
		</select>
		<p class="description"><?php esc_html_e( 'Select a published page with the RentalBench storefront block or shortcode.', 'rentalbench' ); ?></p>
		<?php
	}

	public static function render(): void {
		$slug = (string) get_option( Plugin::OPTION, '' );
		$url  = self::return_page();
		?>
		<h2><?php esc_html_e( 'Storefront connection', 'rentalbench' ); ?></h2>
		<?php
		$notice = get_transient( self::notice_key() );
		if ( is_string( $notice ) ) {
			delete_transient( self::notice_key() );
			?>
			<div class="notice notice-info" role="status"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php
		}
		if ( '' === $slug || '' === $url ) {
			?>
			<p><?php esc_html_e( 'Save the storefront slug and a published return page to connect Google sign-in and online checkout.', 'rentalbench' ); ?></p>
			<?php
			return;
		}
		$connected = '' !== self::installation( $slug );
		if ( $connected ) {
			?>
			<p><?php esc_html_e( 'Google sign-in and online payment methods appear when available in RentalBench.', 'rentalbench' ); ?></p>
			<?php
		}
		if ( '' === Staff::current_token() ) {
			?>
			<p>
				<a href="<?php echo esc_url( Staff::url() ); ?>"><?php esc_html_e( 'Connect to RentalBench', 'rentalbench' ); ?></a>
				<?php esc_html_e( 'as a workspace admin to manage this storefront connection.', 'rentalbench' ); ?>
			</p>
			<?php
			return;
		}
		?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input name="action" type="hidden" value="<?php echo esc_attr( self::ACTION ); ?>">
			<?php wp_nonce_field( self::ACTION ); ?>
			<p>
				<button class="button button-primary" name="command" value="enable"><?php echo esc_html( $connected ? __( 'Reconnect storefront', 'rentalbench' ) : __( 'Connect storefront', 'rentalbench' ) ); ?></button>
				<?php if ( $connected ) : ?>
					<button class="button" name="command" value="disable"><?php esc_html_e( 'Disconnect storefront', 'rentalbench' ); ?></button>
				<?php endif; ?>
			</p>
		</form>
		<?php
	}

	public static function update(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'WordPress administrator access is required.', 'rentalbench' ), '', [ 'response' => 403 ] );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Submit the form to continue.', 'rentalbench' ), '', [ 'response' => 405 ] );
		}

		check_admin_referer( self::ACTION );
		$command = isset( $_POST['command'] ) && is_string( $_POST['command'] ) ? sanitize_key( wp_unslash( $_POST['command'] ) ) : '';
		$staff   = Staff::current_token();
		$slug    = (string) get_option( Plugin::OPTION, '' );
		$url     = self::return_page();
		$message = self::change_connection( $command, $staff, $slug, $url );

		set_transient( self::notice_key(), $message, MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'page', 'rentalbench', admin_url( 'options-general.php' ) ), 303 );
		exit;
	}

	public static function installation( string $slug ): string {
		$url = self::return_page();
		return '' === $url ? '' : self::credentials( $slug, $url )->unseal( 'installation', get_option( self::INSTALLATION_OPTION, '' ) );
	}

	public static function hosted_url( mixed $value, string $host = 'checkout.stripe.com' ): string {
		if ( ! is_string( $value ) || strlen( $value ) > 4096 ) {
			return '';
		}

		$url = wp_parse_url( $value );
		if ( ( $url['scheme'] ?? '' ) === 'https' && ( $url['host'] ?? '' ) === $host &&
			! isset( $url['user'] ) && ! isset( $url['pass'] ) && ! isset( $url['port'] )
		) {
			return esc_url_raw( $value, [ 'https' ] );
		}
		return '';
	}

	private static function change_connection( string $command, string $staff, string $slug, string $url ): string {
		if ( '' === $staff || '' === $slug || ! in_array( $command, [ 'enable', 'disable' ], true ) ) {
			return __( 'Connect to RentalBench as a workspace admin and save a storefront slug first.', 'rentalbench' );
		}
		if ( 'enable' === $command && '' === $url ) {
			return __( 'Choose a published checkout return page with the RentalBench storefront.', 'rentalbench' );
		}
		$api    = new Api();
		$result = $api->staff(
			'enable' === $command ? 'POST' : 'DELETE',
			'/wordpress_storefront_installation',
			[ 'slug' => $slug, 'return_url' => $url ],
			$staff
		);
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
		if ( 'disable' === $command ) {
			delete_option( self::INSTALLATION_OPTION );
			return __( 'Storefront disconnected.', 'rentalbench' );
		}

		$token = $result['installation_token'] ?? '';
		if ( is_string( $token ) && preg_match( '/\A[A-Za-z0-9_-]{43}\z/', $token ) ) {
			$sealed = self::credentials( $slug, $url )->seal( 'installation', $token );
			if ( '' !== $sealed && update_option( self::INSTALLATION_OPTION, $sealed, false ) ) {
				return __( 'Storefront connected.', 'rentalbench' );
			}
		}

		return __( 'WordPress could not save the online checkout connection. Try connecting again.', 'rentalbench' );
	}

	private static function return_page(): string {
		$page = get_post( (int) get_option( self::PAGE_OPTION, 0 ) );
		return self::eligible_page( $page ) ? (string) get_permalink( $page ) : '';
	}

	private static function eligible_page( mixed $page ): bool {
		return $page instanceof \WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password &&
			( has_block( 'rentalbench/storefront', $page ) || has_shortcode( $page->post_content, 'rentalbench_storefront' ) );
	}

	private static function credentials( string $slug, string $url ): Credential_Store {
		return new Credential_Store( 'rb_pay_', get_current_blog_id() . ':' . $slug . ':' . $url, 'rentalbench-wordpress-installation-v1' );
	}

	private static function notice_key(): string {
		return 'rb_checkout_notice_' . get_current_user_id();
	}
}
