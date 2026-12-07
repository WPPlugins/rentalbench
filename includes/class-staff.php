<?php
/**
 * WordPress staff connection and location-scoped operations.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff {
	public const PAGE = 'rentalbench-operations';
	public const CAPABILITY = 'read';
	private const COMMANDS = [ 'connect', 'finish', 'disconnect', 'transition', 'create_order', 'return_order', 'order_item', 'order_management', 'order_payment', 'save_customer', 'customer_operation', 'tax_profile', 'order_document', 'inventory', 'inventory_imports', 'inventory_images', 'comment', 'notification', 'item_scan', 'custom_fields', 'field_definition', 'workspace_action', 'account_action' ];
	private const TRANSITIONS = [ 'approval', 'rejection', 'reservation', 'checkout', 'cancellation', 'inspection' ];

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'add_page' ] );
		foreach ( self::COMMANDS as $command ) {
			add_action( 'admin_post_rentalbench_staff_' . $command, static fn () => self::submit( $command ) );
		}
		add_action( 'wp_ajax_' . Staff_Orders::AVAILABILITY_ACTION, static function (): void {
			self::require_user();
			Staff_Orders::check_availability( new Api(), self::current_token() );
		} );
		add_action( 'admin_post_' . Staff_Payment_Account::CALLBACK, static function (): void {
			self::require_user();
			Staff_Payment_Account::callback( self::credentials() );
		} );
		add_action( 'admin_post_nopriv_' . Staff_Payment_Account::CALLBACK, static function (): void {
			wp_safe_redirect( wp_login_url( self::url( Staff_Payment_Account::page() ) ) );
			exit;
		} );
	}

	public static function add_page(): void {
		$page = add_menu_page(
			__( 'RentalBench operations', 'rentalbench' ),
			__( 'RentalBench', 'rentalbench' ),
			self::CAPABILITY,
			self::PAGE,
			[ self::class, 'show' ],
			'dashicons-clipboard'
		);
		add_action( 'load-' . $page, static function (): void {
			wp_enqueue_style( 'rentalbench-staff-orders', plugins_url( 'assets/staff-orders.css', dirname( __DIR__ ) . '/rentalbench.php' ), [], '0.1.0' );
			wp_enqueue_script( 'rentalbench-staff-orders', plugins_url( 'assets/staff-orders.js', dirname( __DIR__ ) . '/rentalbench.php' ), [ 'wp-i18n' ], '0.1.0', true );
			wp_set_script_translations( 'rentalbench-staff-orders', 'rentalbench' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
			if ( is_string( $_GET['step'] ?? null ) && 'scan' === sanitize_key( wp_unslash( $_GET['step'] ) ) ) {
				wp_enqueue_script( 'rentalbench-staff-scan', plugins_url( 'assets/staff-scan.js', dirname( __DIR__ ) . '/rentalbench.php' ), [], '0.1.0', true );
			}
		} );
	}

	public static function show(): void {
		self::require_user();
		$credentials = self::credentials();
		$notice      = $credentials->read( 'notice' );
		$credentials->forget( 'notice' );
		$session = $credentials->read( 'token' );
		$screen  = new Staff_Screen();
		if ( '' === $session ) {
			$screen->connection( self::pending( $credentials ), $notice );
			return;
		}

		$api       = new Api();
		$bootstrap = $api->staff( 'GET', '/bootstrap', [], $session );
		if ( is_wp_error( $bootstrap ) ) {
			self::forget_revoked( $credentials, $bootstrap );
			if ( '' === $credentials->read( 'token' ) ) {
				$screen->connection( [], $bootstrap->get_error_message() );
			} else {
				$screen->unavailable( $bootstrap->get_error_message() );
			}
			return;
		}

		// Navigation parameters only select a location and resource to read.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$location_id = self::uuid( isset( $_GET['location'] ) && is_string( $_GET['location'] ) ? sanitize_text_field( wp_unslash( $_GET['location'] ) ) : '' );
		$order_id    = self::uuid( isset( $_GET['order'] ) && is_string( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : '' );
		$view        = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$step        = isset( $_GET['step'] ) && is_string( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		$record_id   = self::uuid( isset( $_GET['record'] ) && is_string( $_GET['record'] ) ? sanitize_text_field( wp_unslash( $_GET['record'] ) ) : '' );
		$entry_id    = self::uuid( isset( $_GET['entry'] ) && is_string( $_GET['entry'] ) ? sanitize_text_field( wp_unslash( $_GET['entry'] ) ) : '' );
		$image_id    = Staff_Inventory_Images::attachment_id( isset( $_GET['image'] ) && is_string( $_GET['image'] ) ? sanitize_text_field( wp_unslash( $_GET['image'] ) ) : '' );
		$preview_page = isset( $_GET['preview_page'] ) && is_string( $_GET['preview_page'] ) ? self::page_number( sanitize_text_field( wp_unslash( $_GET['preview_page'] ) ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$locations = $bootstrap['locations'] ?? [];
		$location  = self::location( $locations, $location_id );
		$view      = in_array( $view, [ 'orders', 'calendar', 'customers', 'products', 'teammates', 'notifications', 'activity', 'field-settings', 'workspace', 'account' ], true ) ? $view : 'dashboard';
		$screen->operations( $bootstrap, $location, $notice, $view, $step, static function () use ( $view, $step, $record_id, $entry_id, $image_id, $preview_page, $order_id, $location, $api, $session, $screen, $bootstrap, $credentials ): void {
			if ( 'account' === $view ) {
				Staff_Account::show( $api, $session, [ 'view' => 'account', 'location' => $location['id'] ?? '' ], $step, $entry_id );
				return;
			}
			if ( 'workspace' === $view ) {
				Staff_Workspace::show( $api, $session, $bootstrap, $location['id'] ?? '', $step, $entry_id, $credentials );
				return;
			}
			$path = '/locations/' . $location['id'];
			if ( 'orders' === $view && '' !== $order_id ) {
				$order = $api->staff( 'GET', $path . '/orders/' . $order_id, [], $session );
				if ( 'history' === $step && ! is_wp_error( $order ) ) {
					Staff_Record_History::show( [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order_id ], $location, $order['customer_name'], $order['history'] ?? [] );
				} elseif ( 'return' === $step && ! is_wp_error( $order ) ) {
					Staff_Orders::show_return( $location, $order );
				} elseif ( 'document' === $step && '' !== $entry_id && ! is_wp_error( $order ) ) {
					Staff_Order_Documents::show( $location, $order, $entry_id, $api, $session, self::credentials() );
				} elseif ( 'payment' === $step && ! is_wp_error( $order ) ) {
					Staff_Order_Financials::payment( $location, $order, $api, $session, self::credentials() );
				} elseif ( 'scan' === $step && ! is_wp_error( $order ) ) {
					Staff_Scans::show( $location, $order, self::credentials() );
				} elseif ( 'custom-fields' === $step && ! is_wp_error( $order ) && 'active' === ( $order['recording_status'] ?? 'active' ) ) {
					Staff_Custom_Fields::show( [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order_id ], $order );
				} elseif ( Staff_Comments::handles( $step ) && ! is_wp_error( $order ) ) {
					Staff_Comments::show( [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order_id ], $order['customer_name'], $step, $entry_id, 'active' === ( $order['recording_status'] ?? 'active' ), $api, $session );
				} elseif ( 'item-tax' === $step && '' !== $entry_id && ! is_wp_error( $order ) ) {
					Staff_Tax::show_item( $location, $order, $entry_id, $api, $session );
				} elseif ( str_starts_with( $step, 'item-' ) && '' !== $entry_id && ! is_wp_error( $order ) ) {
					Staff_Order_Items::show( $location, $order, $entry_id, 'item-actions' === $step ? '' : substr( $step, 5 ) );
				} elseif ( in_array( $step, [ 'assignment', 'archive' ], true ) && ! is_wp_error( $order ) ) {
					Staff_Order_Management::show( $location, $order, $step, $api, $session );
				} else {
					$screen->order( $location, $order );
				}
			} elseif ( 'orders' === $view && 'new' === $step ) {
				Staff_Orders::show_create( $location, $record_id, $api, $session, $credentials, true === ( $bootstrap['capabilities']['order_item_options'] ?? false ) );
			} elseif ( 'orders' === $view ) {
				$archived = 'archived' === $step;
				$screen->orders( $location, $api->staff( 'GET', $path . '/orders', $archived ? [ 'archived' => 'true' ] : [], $session ), $archived );
			} elseif ( 'calendar' === $view ) {
				$screen->calendar( $location, $api->staff( 'GET', $path . '/calendar', [], $session ) );
			} elseif ( 'notifications' === $view ) {
				Staff_Notifications::show( $location, $preview_page, $api, $session );
			} elseif ( 'teammates' === $view ) {
				Staff_Activity::teammates( $location, $entry_id, $api, $session );
			} elseif ( 'activity' === $view ) {
				Staff_Activity::show( $location, $preview_page, $api, $session );
			} elseif ( 'field-settings' === $view ) {
				Staff_Field_Definitions::show( $location, $step, $entry_id, $api, $session );
			} elseif ( 'customers' === $view ) {
				Staff_Records::show( $location, $step, $record_id, $entry_id, $api, $session );
			} elseif ( 'products' === $view && 'imports' === $step ) {
				Staff_Inventory_Imports::show( $api, $session, $location, $entry_id, $preview_page );
			} elseif ( 'products' === $view && in_array( $step, [ 'tax-profiles', 'tax-new' ], true ) ) {
				Staff_Tax::show( $location, $step, $entry_id, $api, $session );
			} elseif ( 'products' === $view ) {
				( new Staff_Inventory( $api, $session, $location['id'] ) )->show( $location, $step, $record_id, $entry_id, $image_id );
			} else {
				$screen->dashboard( $location, $api, $session );
			}
		} );
	}

	public static function url( array $params = [] ): string {
		return add_query_arg( [ 'page' => self::PAGE ] + $params, admin_url( 'admin.php' ) );
	}

	public static function current_token(): string {
		return self::credentials()->read( 'token' );
	}

	private static function submit( string $command ): void {
		self::require_user();
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Submit the form to continue.', 'rentalbench' ), '', [ 'response' => 405 ] );
		}
		check_admin_referer( 'rentalbench_staff_' . $command );

		$credentials = self::credentials();
		$api         = new Api();
		$params      = [];
		switch ( $command ) {
			case 'connect':
				$message = self::connect( $api, $credentials );
				break;
			case 'finish':
				$message = self::finish( $api, $credentials );
				break;
			case 'disconnect':
				$message = self::disconnect( $api, $credentials );
				break;
			case 'transition':
				[ $message, $params ] = self::transition( $api, $credentials );
				break;
			case 'create_order':
			case 'return_order':
			case 'order_item':
			case 'order_management':
			case 'order_payment':
			case 'save_customer':
			case 'customer_operation':
			case 'tax_profile':
			case 'order_document':
			case 'inventory':
			case 'inventory_imports':
			case 'inventory_images':
			case 'comment':
			case 'notification':
			case 'item_scan':
			case 'custom_fields':
			case 'field_definition':
			case 'workspace_action':
			case 'account_action':
				[ $result, $params ] = self::submit_record( $command, $api, $credentials );
				if ( is_wp_error( $result ) ) {
					self::forget_revoked( $credentials, $result );
					$message = $result->get_error_message();
				} else {
					$message = $result;
				}
				break;
		}

		if ( '' !== $message ) {
			$credentials->write( 'notice', $message, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::url( $params ), 303 );
		exit;
	}

	private static function submit_record( string $command, Api $api, Credential_Store $credentials ): array {
		$input = Staff_Form_Input::read( $command );
		if ( is_wp_error( $input ) ) {
			return [ $input, [] ];
		}
		$token = $credentials->read( 'token' );
		return match ( $command ) {
			'create_order'      => Staff_Orders::create( $api, $token, $input, $credentials ),
			'return_order'      => Staff_Orders::return_order( $api, $token, $input ),
			'order_item'        => Staff_Order_Items::submit( $api, $token, $input ),
			'order_management'  => Staff_Order_Management::submit( $api, $token, $input ),
			'order_payment'     => Staff_Order_Financials::submit( $api, $token, $input, $credentials ),
			'save_customer'     => Staff_Records::save_customer( $api, $token, $input ),
			'customer_operation' => Staff_Customer_Details::submit( $api, $token, $input ),
			'tax_profile'       => Staff_Tax::submit( $api, $token, $input ),
			'order_document'    => Staff_Order_Documents::submit( $api, $token, $input, $credentials ),
			'inventory'         => Staff_Inventory::submit( $api, $token, $input ),
			'inventory_imports' => Staff_Inventory_Imports::submit( $api, $token, $input ),
			'inventory_images'  => Staff_Inventory_Images::submit( $api, $token, $input ),
			'comment'           => Staff_Comments::submit( $api, $token, $input ),
			'notification'      => Staff_Notifications::submit( $api, $token, $input ),
			'item_scan'         => Staff_Scans::submit( $api, $token, $input, $credentials ),
			'custom_fields'     => Staff_Custom_Fields::submit( $api, $token, $input ),
			'field_definition'  => Staff_Field_Definitions::submit( $api, $token, $input ),
			'workspace_action'  => Staff_Workspace::submit( $api, $token, $input, $credentials ),
			'account_action'    => Staff_Account::submit( $api, $token, $input ),
		};
	}

	public static function form_open( string $command, array $fields, bool $new_tab = false, bool $multipart = false ): void {
		$action = 'rentalbench_staff_' . $command;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" <?php if ( $multipart ) : ?>enctype="multipart/form-data"<?php endif; ?> <?php if ( $new_tab ) : ?>target="_blank" rel="noopener"<?php else : ?>data-rentalbench-inventory-form<?php endif; ?>>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( $action ) ); ?>">
			<?php foreach ( $fields as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
		<?php
	}

	private static function connect( Api $api, Credential_Store $credentials ): string {
		if ( '' !== $credentials->read( 'token' ) ) {
			return __( 'Disconnect this account before connecting another.', 'rentalbench' );
		}
		if ( ! Credential_Store::available() ) {
			return __( 'The PHP OpenSSL extension is required for a staff connection.', 'rentalbench' );
		}
		$result = $api->staff( 'POST', '/wordpress_authorization', [ 'site_url' => home_url() ] );
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
		$device = $result['device_code'] ?? '';
		$user   = $result['user_code'] ?? '';
		if ( ! is_string( $device ) || ! preg_match( '/\A[A-Za-z0-9_-]{43}\z/', $device ) ||
			! is_string( $user ) || ! preg_match( '/\A[0-9A-F]{5}-[0-9A-F]{5}\z/', $user )
		) {
			return __( 'RentalBench could not start a connection.', 'rentalbench' );
		}
		$pending = wp_json_encode( [ 'device_code' => $device, 'user_code' => $user ] );
		$seconds = self::remaining( $result['expires_at'] ?? '', 10 * MINUTE_IN_SECONDS );
		if ( ! is_string( $pending ) || ! $credentials->write( 'pending', $pending, $seconds ) ) {
			return __( 'WordPress could not save the connection request.', 'rentalbench' );
		}
		return '';
	}

	private static function finish( Api $api, Credential_Store $credentials ): string {
		if ( '' !== $credentials->read( 'token' ) ) {
			return '';
		}
		$pending = self::pending( $credentials );
		if ( ! $pending ) {
			return __( 'Start a new RentalBench connection.', 'rentalbench' );
		}
		$result = $api->staff( 'POST', '/wordpress_session', [ 'device_code' => $pending['device_code'] ] );
		if ( is_wp_error( $result ) ) {
			if ( 'authorization_expired' === $result->get_error_code() ) {
				$credentials->forget( 'pending' );
			}
			return $result->get_error_message();
		}
		$credentials->forget( 'pending' );
		$token   = $result['token'] ?? '';
		$seconds = self::remaining( $result['expires_at'] ?? '', 8 * HOUR_IN_SECONDS );
		if ( ! is_string( $token ) || ! preg_match( '/\A[A-Za-z0-9_-]{64}\z/', $token ) ) {
			return __( 'RentalBench could not finish connecting the account.', 'rentalbench' );
		}
		if ( ! $credentials->write( 'token', $token, $seconds ) ) {
			$api->staff( 'DELETE', '/session', [], $token );
			return __( 'WordPress could not save the staff connection.', 'rentalbench' );
		}
		return __( 'RentalBench connected.', 'rentalbench' );
	}

	private static function disconnect( Api $api, Credential_Store $credentials ): string {
		$token = $credentials->read( 'token' );
		if ( '' !== $token ) {
			$result = $api->staff( 'DELETE', '/session', [], $token );
			if ( is_wp_error( $result ) && 'invalid_token' !== $result->get_error_code() ) {
				return __( 'RentalBench could not confirm the disconnect. Try again or revoke this session from your RentalBench account.', 'rentalbench' );
			}
		}
		$credentials->forget( 'token' );
		$credentials->forget( 'pending' );
		return __( 'RentalBench disconnected.', 'rentalbench' );
	}

	private static function transition( Api $api, Credential_Store $credentials ): array {
		// The method and WordPress nonce were checked in submit().
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$location = self::uuid( isset( $_POST['location'] ) && is_string( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '' );
		$order    = self::uuid( isset( $_POST['order'] ) && is_string( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : '' );
		$action   = isset( $_POST['transition'] ) && is_string( $_POST['transition'] ) ? sanitize_key( wp_unslash( $_POST['transition'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$params = [ 'view' => 'orders', 'location' => $location, 'order' => $order ];
		$token  = $credentials->read( 'token' );
		if ( '' === $token ) {
			return [ __( 'Connect RentalBench before updating an order.', 'rentalbench' ), $params ];
		}
		if ( '' === $location || '' === $order || ! in_array( $action, self::TRANSITIONS, true ) ) {
			return [ __( 'Choose an available order action.', 'rentalbench' ), $params ];
		}

		$result = $api->staff( 'POST', '/locations/' . $location . '/orders/' . $order . '/' . $action, [], $token );
		if ( is_wp_error( $result ) ) {
			self::forget_revoked( $credentials, $result );
			return [ $result->get_error_message(), $params ];
		}

		return [ 'inspection' === $action ? __( 'Inspection recorded.', 'rentalbench' ) : __( 'Order updated.', 'rentalbench' ), $params ];
	}

	private static function location( array $locations, string $requested ): array {
		foreach ( $locations as $location ) {
			if ( $requested === $location['id'] ) {
				return $location;
			}
		}
		return '' === $requested ? ( $locations[0] ?? [] ) : [];
	}

	private static function pending( Credential_Store $credentials ): array {
		$value = json_decode( $credentials->read( 'pending' ), true );
		return is_array( $value ) ? $value : [];
	}

	private static function credentials(): Credential_Store {
		$scope = get_current_blog_id() . ':' . get_current_user_id() . ':' . wp_get_session_token();
		return new Credential_Store( 'rb_staff_', $scope, 'rentalbench-wordpress-staff-v1' );
	}

	private static function remaining( mixed $expires_at, int $limit ): int {
		$expires = is_string( $expires_at ) ? strtotime( $expires_at ) : false;
		return false === $expires ? 0 : min( $limit, max( 0, $expires - time() ) );
	}

	private static function forget_revoked( Credential_Store $credentials, WP_Error $error ): void {
		if ( 'invalid_token' === $error->get_error_code() ) {
			$credentials->forget( 'token' );
		}
	}

	public static function uuid( mixed $value ): string {
		return is_string( $value ) && preg_match( '/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/', $value ) ? $value : '';
	}

	public static function page_number( string $value ): int {
		return min( intdiv( 2147483647, 25 ) + 1, max( 1, (int) $value ) );
	}

	public static function field( array $input, string $key ): string {
		return is_string( $input[ $key ] ?? null ) ? sanitize_text_field( $input[ $key ] ) : '';
	}

	public static function notes( array $input, string $key ): string {
		return is_string( $input[ $key ] ?? null ) ? sanitize_textarea_field( $input[ $key ] ) : '';
	}

	private static function require_user(): void {
		if ( ! current_user_can( self::CAPABILITY ) || '' === wp_get_session_token() ) {
			wp_die( esc_html__( 'Sign in to WordPress to use RentalBench operations.', 'rentalbench' ), '', [ 'response' => 403 ] );
		}
	}
}
