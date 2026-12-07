<?php
/**
 * WordPress settings and storefront shortcode.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	public const OPTION = 'rentalbench_storefront_slug';

	public static function register( string $file ): void {
		add_action( 'admin_menu', [ self::class, 'admin_menu' ] );
		add_action( 'admin_init', [ self::class, 'admin_init' ] );
		add_action( 'admin_init', [ self::class, 'privacy_policy' ] );
		add_action( 'init', static function () use ( $file ): void {
			wp_register_script(
				'rentalbench-storefront',
				plugins_url( 'assets/storefront.js', $file ),
				[ 'wp-i18n' ],
				'0.1.0',
				[ 'in_footer' => true ]
			);
			wp_set_script_translations( 'rentalbench-storefront', 'rentalbench' );
			wp_register_style( 'rentalbench-storefront', plugins_url( 'assets/storefront.css', $file ), [], '0.1.0' );
			wp_register_script(
				'rentalbench-storefront-editor',
				plugins_url( 'assets/storefront-editor.js', $file ),
				[ 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n' ],
				'0.1.0',
				[ 'in_footer' => true ]
			);
			wp_set_script_translations( 'rentalbench-storefront-editor', 'rentalbench' );
			register_block_type( dirname( $file ) . '/block.json', [ 'render_callback' => [ self::class, 'shortcode' ] ] );
		} );
		add_action( 'rest_api_init', [ Storefront::class, 'register' ] );
		add_shortcode( 'rentalbench_storefront', [ self::class, 'shortcode' ] );
	}

	public static function admin_menu(): void {
		add_options_page(
			__( 'RentalBench', 'rentalbench' ),
			__( 'RentalBench', 'rentalbench' ),
			'manage_options',
			'rentalbench',
			[ self::class, 'settings' ]
		);
	}

	public static function admin_init(): void {
		register_setting(
			'rentalbench',
			self::OPTION,
			[
				'type'              => 'string',
				'sanitize_callback' => [ self::class, 'sanitize_slug' ],
				'default'           => '',
			]
		);
	}

	public static function privacy_policy(): void {
		wp_add_privacy_policy_content(
			'RentalBench',
			wp_kses_post(
				wpautop(
					sprintf(
						/* translators: %s is the URL of the RentalBench privacy policy. */
						__( 'If you use the rental storefront, this site contacts RentalBench to display stock and handle customer accounts, carts, and rental orders. Details you enter for sign-in, registration, and checkout are sent to RentalBench. This site uses a first-party session cookie and temporarily keeps encrypted credentials to maintain your cart and sign-in. When staff connect RentalBench from WordPress admin, RentalBench receives the site address for approval and handles staff actions according to their account permissions. After an order validation error, WordPress saves the staff form details in an encrypted record that expires after five minutes so staff can correct the order. <a href="%s">Read the RentalBench Privacy Policy.</a>', 'rentalbench' ),
						esc_url( 'https://rentalbench.com/privacy' )
					)
				)
			)
		);
	}

	public static function sanitize_slug( mixed $value ): string {
		$slug = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		if ( '' === $slug || preg_match( '/\A[a-z0-9][a-z0-9-]{0,62}\z/', $slug ) ) {
			return $slug;
		}

		add_settings_error( self::OPTION, 'invalid_slug', __( 'Enter a RentalBench storefront slug with letters, digits, or hyphens.', 'rentalbench' ) );
		return (string) get_option( self::OPTION, '' );
	}

	public static function settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'RentalBench', 'rentalbench' ); ?></h1>
			<p><?php esc_html_e( 'Connect a published RentalBench storefront, then add the RentalBench storefront block to the WordPress page where customers should shop.', 'rentalbench' ); ?></p>
			<form action="options.php" method="post">
				<?php settings_fields( 'rentalbench' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="rentalbench-storefront-slug"><?php esc_html_e( 'Storefront slug', 'rentalbench' ); ?></label></th>
						<td>
							<input class="regular-text" id="rentalbench-storefront-slug" name="<?php echo esc_attr( self::OPTION ); ?>" value="<?php echo esc_attr( (string) get_option( self::OPTION, '' ) ); ?>" maxlength="63" spellcheck="false">
							<p class="description"><?php esc_html_e( 'Find the slug in your published storefront settings in RentalBench.', 'rentalbench' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rentalbench-checkout-page"><?php esc_html_e( 'Storefront return page', 'rentalbench' ); ?></label></th>
						<td><?php Payment_Settings::select_page(); ?></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p><code>[rentalbench_storefront]</code></p>
			<?php Payment_Settings::render(); ?>
		</div>
		<?php
	}

	public static function shortcode(): string {
		if ( '' === (string) get_option( self::OPTION, '' ) ) {
			return '';
		}

		wp_enqueue_style( 'rentalbench-storefront' );
		wp_enqueue_script( 'rentalbench-storefront' );

		return sprintf(
			'<section class="rentalbench-storefront" aria-label="%1$s" data-endpoint="%2$s" data-assets="%3$s"><p role="status">%4$s</p><noscript><p>%5$s</p></noscript></section>',
			esc_attr__( 'Rental storefront', 'rentalbench' ),
			esc_url( rest_url( 'rentalbench/v1/storefront' ) ),
			esc_url( plugins_url( 'assets', dirname( __DIR__ ) . '/rentalbench.php' ) ),
			esc_html__( 'Loading the rental storefront…', 'rentalbench' ),
			esc_html__( 'Enable JavaScript to use the rental storefront.', 'rentalbench' )
		);
	}
}
