<?php
/**
 * WordPress staff screens.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff_Screen {
	public function connection( array $pending, string $notice ): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'RentalBench operations', 'rentalbench' ); ?></h1>
			<?php $this->notice( $notice ); ?>
			<?php if ( $pending ) : ?>
				<h2><?php esc_html_e( 'Approve the connection in RentalBench', 'rentalbench' ); ?></h2>
				<p><?php esc_html_e( 'Compare this code in RentalBench, approve access, then return here.', 'rentalbench' ); ?></p>
				<p><code><?php echo esc_html( $pending['user_code'] ); ?></code></p>
				<?php $approval_url = add_query_arg( 'code', $pending['user_code'], Api::origin() . '/integrations/wordpress/authorization' ); ?>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $approval_url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Open RentalBench in a new tab', 'rentalbench' ); ?>
					</a>
				</p>
				<?php $this->button( 'finish', __( 'Finish connecting', 'rentalbench' ) ); ?>
				<?php $this->button( 'connect', __( 'Start a new connection', 'rentalbench' ) ); ?>
			<?php else : ?>
				<p><?php esc_html_e( 'Connect your existing RentalBench staff account to work with orders from WordPress.', 'rentalbench' ); ?></p>
				<?php $this->button( 'connect', __( 'Connect RentalBench', 'rentalbench' ), [], true ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public function unavailable( string $message ): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'RentalBench operations', 'rentalbench' ); ?></h1>
			<?php $this->notice( $message ); ?>
			<?php $this->button( 'disconnect', __( 'Disconnect RentalBench', 'rentalbench' ) ); ?>
		</div>
		<?php
	}

	public function operations( array $workspace, array $location, string $notice, string $view, string $step, callable $render ): void {
		$organization = $workspace['organization'];
		$locations    = $workspace['locations'];
		$admin        = 'admin' === $workspace['user']['role'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'RentalBench operations', 'rentalbench' ); ?></h1>
			<?php $this->notice( $notice ); ?>
			<p>
				<strong><?php echo esc_html( $organization['name'] ); ?></strong><br>
				<?php echo esc_html( $workspace['user']['email_address'] ); ?>
			</p>
			<div class="rentalbench-staff-actions">
				<?php $this->button( 'disconnect', __( 'Disconnect RentalBench', 'rentalbench' ) ); ?>
				<?php if ( 'account' !== $view ) : ?>
					<p><a href="<?php echo esc_url( Staff::url( [ 'view' => 'account', 'location' => $location['id'] ?? '' ] ) ); ?>"><?php esc_html_e( 'Account settings', 'rentalbench' ); ?></a></p>
				<?php endif; ?>
			</div>
			<?php if ( 'account' === $view ) : ?>
				<?php $render(); ?>
			<?php elseif ( ! empty( $organization['billing_activation_required'] ) ) : ?>
				<?php if ( $admin && 'workspace' === $view && Staff_Billing::handles( $step ) ) : ?>
					<?php $render(); ?>
				<?php elseif ( $admin ) : ?>
					<p><?php esc_html_e( 'Update workspace billing to use staff operations.', 'rentalbench' ); ?></p>
					<p><a href="<?php echo esc_url( Staff::url( Staff_Workspace::page( $location['id'] ?? '' ) + [ 'step' => 'billing' ] ) ); ?>"><?php esc_html_e( 'Open RentalBench billing', 'rentalbench' ); ?></a></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Contact your workspace administrator to update billing.', 'rentalbench' ); ?></p>
				<?php endif; ?>
			<?php elseif ( ! $locations && 'workspace' !== $view ) : ?>
				<p><?php esc_html_e( 'Your RentalBench account has no assigned locations.', 'rentalbench' ); ?></p>
				<?php if ( $admin ) : ?>
					<p><a href="<?php echo esc_url( Staff::url( Staff_Workspace::page( '' ) ) ); ?>"><?php esc_html_e( 'Open workspace settings', 'rentalbench' ); ?></a></p>
				<?php endif; ?>
			<?php else : ?>
				<?php if ( $locations ) : ?>
					<?php $this->location_form( $locations, $location, $view ); ?>
				<?php endif; ?>
				<?php if ( $location || 'workspace' === $view ) : ?>
					<?php if ( $location ) : ?>
						<?php $this->navigation( $location, $view, $admin, in_array( 'activity_logs', $organization['plan']['features'] ?? [], true ) ); ?>
					<?php endif; ?>
					<?php $render(); ?>
				<?php else : ?>
					<p><?php esc_html_e( 'Choose a location assigned to your RentalBench account.', 'rentalbench' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public function dashboard( array $location, Api $api, string $token ): void {
		$zone   = Staff_Period::timezone( $location );
		$views  = Staff_Period::views( [ 'day', 'week', 'month', 'year' ] );
		$period = Staff_Period::request( $views, ( new \DateTimeImmutable( 'today', $zone ) )->format( 'Y-m-d' ) );
		$base   = [ 'view' => 'dashboard', 'location' => $location['id'] ];
		$data   = $api->staff( 'GET', '/locations/' . $location['id'] . '/dashboard', $period, $token );
		if ( ! is_wp_error( $data ) ) {
			$period = [ 'view' => $data['period']['view'], 'date' => $data['period']['anchor_date'] ];
		}
		?>
		<h2><?php esc_html_e( 'Dashboard', 'rentalbench' ); ?></h2>
		<?php
		Staff_Period::form( $base, $views, $period, __( 'Update dashboard', 'rentalbench' ) );
		if ( is_wp_error( $data ) ) {
			$this->notice( $data->get_error_message() );
			return;
		}
		$metrics = $data['metrics'];
		$labels = [
			'rentals'         => __( 'Rentals in this period', 'rentalbench' ),
			'returns_due'     => __( 'Returns due in this period', 'rentalbench' ),
			'available_items' => __( 'Rental units available in this period', 'rentalbench' ),
			'total_items'     => __( 'Total rental units', 'rentalbench' ),
			'products'        => __( 'Products', 'rentalbench' ),
		];
		$revenue = $data['revenue'] ?? [];
		?>
		<p><?php echo esc_html( Staff_Period::label( $data['period']['start_date'], $data['period']['end_date'] ) ); ?></p>
		<div class="rentalbench-dashboard-summary">
			<section>
				<h3><?php esc_html_e( 'Rental activity', 'rentalbench' ); ?></h3>
				<dl>
					<?php foreach ( $labels as $key => $label ) : ?>
						<?php if ( isset( $metrics[ $key ] ) ) : ?>
							<dt><?php echo esc_html( $label ); ?></dt>
							<dd><?php echo esc_html( number_format_i18n( (int) $metrics[ $key ] ) ); ?></dd>
						<?php endif; ?>
					<?php endforeach; ?>
				</dl>
			</section>
			<section>
				<h3><?php esc_html_e( 'Settled revenue', 'rentalbench' ); ?></h3>
				<?php if ( ! empty( $revenue['totals'] ) ) : ?>
					<ul>
						<?php foreach ( $revenue['totals'] as $total ) : ?>
							<li><?php echo esc_html( $this->money( $total['amount'], $total ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php elseif ( ! empty( $revenue['configured'] ) ) : ?>
					<p><?php esc_html_e( 'No settled payments in this period.', 'rentalbench' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Connect a payment account to track settled revenue.', 'rentalbench' ); ?></p>
				<?php endif; ?>
			</section>
			<?php if ( ! empty( $data['inventory_statuses'] ) ) : ?>
				<section>
					<h3><?php esc_html_e( 'Current rental stock', 'rentalbench' ); ?></h3>
					<dl>
						<?php foreach ( $data['inventory_statuses'] as $stock ) : ?>
							<dt><?php echo esc_html( Staff_Inventory_Forms::unit_status( $stock['status'] ) ); ?></dt>
							<dd><?php echo esc_html( number_format_i18n( (int) $stock['count'] ) ); ?></dd>
						<?php endforeach; ?>
					</dl>
				</section>
			<?php endif; ?>
		</div>
		<h3><?php esc_html_e( 'Scheduled rentals', 'rentalbench' ); ?></h3>
		<?php $this->order_table( $location, $data['rentals_in_period'] ?? [] ); ?>
		<h3><?php esc_html_e( 'Recent order activity in this period', 'rentalbench' ); ?></h3>
		<?php $this->order_table( $location, $data['recent_order_activity'] ?? [] ); ?>
		<?php
	}

	public function orders( array $location, array|WP_Error $orders, bool $archived ): void {
		$base = [ 'view' => 'orders', 'location' => $location['id'] ];
		?>
		<h2><?php echo esc_html( $archived ? __( 'Archived orders', 'rentalbench' ) : __( 'Orders', 'rentalbench' ) ); ?></h2>
		<?php if ( $archived ) : ?>
			<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to active orders', 'rentalbench' ); ?></a></p>
		<?php else : ?>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'new' ] ) ); ?>"><?php esc_html_e( 'Create order', 'rentalbench' ); ?></a>
				<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'archived' ] ) ); ?>"><?php esc_html_e( 'View archived orders', 'rentalbench' ); ?></a>
			</p>
		<?php endif; ?>
		<?php
		if ( is_wp_error( $orders ) ) {
			$this->notice( $orders->get_error_message() );
			return;
		}
		$this->order_table( $location, $orders );
	}

	public function calendar( array $location, array|WP_Error $orders ): void {
		$zone   = Staff_Period::timezone( $location );
		$views  = Staff_Period::views( [ 'week', 'month' ] );
		$period = Staff_Period::request( $views, ( new \DateTimeImmutable( 'today', $zone ) )->format( 'Y-m-d' ) );
		$base   = [ 'view' => 'calendar', 'location' => $location['id'] ];
		$statuses = [ 'requested', 'reserved', 'approved', 'checked_out', 'fulfilled', 'returned', 'cancelled', 'rejected' ];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only order filtering.
		$status = is_string( $_GET['order_status'] ?? null ) ? sanitize_key( wp_unslash( $_GET['order_status'] ) ) : '';
		$status = in_array( $status, $statuses, true ) ? $status : '';
		$anchor = new \DateTimeImmutable( $period['date'], $zone );
		$month  = 'month' === $period['view'];
		$start  = $anchor->modify( $month ? 'first day of this month' : 'monday this week' )->format( 'Y-m-d' );
		$end    = $anchor->modify( $month ? 'last day of this month' : 'sunday this week' )->format( 'Y-m-d' );
		?>
		<h2><?php esc_html_e( 'Rental calendar', 'rentalbench' ); ?></h2>
		<?php
		Staff_Period::form( $base, $views, $period, __( 'Show calendar', 'rentalbench' ), 'period', $statuses, $status );
		if ( is_wp_error( $orders ) ) {
			$this->notice( $orders->get_error_message() );
			return;
		}
		$orders = array_filter( $orders, static function ( array $order ) use ( $status, $zone, $start, $end ): bool {
			$starts_at = strtotime( $order['starts_at'] ?? '' );
			$ends_at   = strtotime( $order['ends_at'] ?? '' );
			return ( '' === $status || $status === $order['status'] ) && false !== $starts_at && false !== $ends_at &&
				wp_date( 'Y-m-d', $starts_at, $zone ) <= $end && wp_date( 'Y-m-d', $ends_at, $zone ) >= $start;
		} );
		?>
		<p><?php echo esc_html( Staff_Period::label( $start, $end ) ); ?></p>
		<?php
		$this->order_table( $location, $orders, true );
	}

	public function order( array $location, array|WP_Error $order ): void {
		if ( is_wp_error( $order ) ) {
			$this->notice( $order->get_error_message() );
			return;
		}

		$labels = [
			'approval'     => __( 'Approve order', 'rentalbench' ),
			'rejection'    => __( 'Reject order', 'rentalbench' ),
			'reservation'  => __( 'Reserve stock', 'rentalbench' ),
			'checkout'     => __( 'Check out order', 'rentalbench' ),
			'cancellation' => __( 'Cancel order', 'rentalbench' ),
		];
		if ( ! empty( $order['woo_commerce_rental'] ) && 'paid' === ( $order['payment_status'] ?? '' ) ) {
			$labels['cancellation'] = __( 'Cancel and refund', 'rentalbench' );
		}
		$cancellation = match ( $order['woo_commerce_cancellation_state'] ?? '' ) {
			'pending'  => __( 'Cancellation requested. Stock remains held until the refund is confirmed.', 'rentalbench' ),
			'review'   => __( 'The refund needs review. Stock remains held.', 'rentalbench' ),
			'refunded' => __( 'The rental was cancelled and refunded.', 'rentalbench' ),
			default    => '',
		};
		$base   = [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order['id'] ];
		$active = 'active' === ( $order['recording_status'] ?? 'active' );
		?>
		<h2><?php echo esc_html( $order['customer_name'] ); ?></h2>
		<p>
			<strong><?php echo esc_html( $active ? self::status( $order['display_status'] ?? $order['status'] ) : __( 'Archived', 'rentalbench' ) ); ?></strong><br>
			<?php echo esc_html( self::order_period( $order, $location ) ); ?>
		</p>
		<?php if ( '' !== $cancellation ) : ?>
			<p role="status"><?php echo esc_html( $cancellation ); ?></p>
		<?php endif; ?>
		<?php Staff_Order_Management::summary( $base, $order ); ?>
		<dl>
			<dt><strong><?php esc_html_e( 'Order charges', 'rentalbench' ); ?></strong></dt>
			<dd><?php echo esc_html( $this->money( $order['charge_total'] ?? '', $location ) ); ?></dd>
			<dt><strong><?php esc_html_e( 'Deposit', 'rentalbench' ); ?></strong></dt>
			<dd><?php echo esc_html( $this->money( $order['deposit_total'] ?? '', $location ) ); ?></dd>
			<dt><strong><?php esc_html_e( 'Tax', 'rentalbench' ); ?></strong></dt>
			<dd><?php echo esc_html( $this->money( $order['tax_total'] ?? '', $location ) ); ?></dd>
		</dl>
		<h3><?php esc_html_e( 'Items', 'rentalbench' ); ?></h3>
		<?php if ( Staff_Scans::available( $order ) ) : ?>
			<p><a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'scan' ] ) ); ?>"><?php esc_html_e( 'Scan rental unit', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<?php if ( empty( $order['items'] ) ) : ?>
			<p><?php esc_html_e( 'This order has no items.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<ul class="ul-disc">
				<?php foreach ( $order['items'] as $item ) : ?>
					<li>
						<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'item-actions', 'entry' => $item['id'] ] ) ); ?>"><?php echo esc_html( implode( ' · ', array_filter( [ $item['product_name'], $item['variant_label'] ?? '', $item['sku'] ?? '' ] ) ) ); ?></a>
						<?php echo esc_html( ' · ' . self::status( $item['status'] ) ); ?>
						<?php
						/* translators: %d is the item quantity. */
						echo esc_html( sprintf( __( '(%d)', 'rentalbench' ), $item['quantity'] ) );
						?>
						<?php if ( $active ) : ?>
							<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'item-tax', 'entry' => $item['id'] ] ) ); ?>"><?php esc_html_e( 'Edit item tax', 'rentalbench' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( $active ) : ?>
			<?php foreach ( array_unique( $order['allowed_transitions'] ?? [] ) as $transition ) : ?>
				<?php if ( isset( $labels[ $transition ] ) ) : ?>
					<?php $this->button( 'transition', $labels[ $transition ], [ 'location' => $location['id'], 'order' => $order['id'], 'transition' => $transition ] ); ?>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php if ( Staff_Orders::returnable( $order ) ) : ?>
				<p><a class="button button-primary" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'return' ] ) ); ?>"><?php esc_html_e( 'Review return', 'rentalbench' ); ?></a></p>
			<?php endif; ?>
			<?php if ( in_array( $order['status'], [ 'checked_out', 'returned' ], true ) ) : ?>
				<?php $this->button( 'transition', __( 'Record inspection', 'rentalbench' ), [ 'location' => $location['id'], 'order' => $order['id'], 'transition' => 'inspection' ] ); ?>
			<?php endif; ?>
		<?php endif; ?>
		<?php $hosted_order = Api::origin() . '/' . rawurlencode( $location['id'] ) . '/orders/' . rawurlencode( $order['id'] ); ?>
		<?php Staff_Order_Financials::show( $order, $base ); ?>
		<?php Staff_Order_Documents::listing( $base, $order['documents'] ?? [] ); ?>
		<?php Staff_Comments::link( $base ); ?>
		<?php Staff_Record_History::link( $base ); ?>
		<?php if ( $active ) : ?>
			<p><?php Staff_Custom_Fields::link( $base ); ?></p>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( $hosted_order ); ?>"><?php esc_html_e( 'Open order in RentalBench', 'rentalbench' ); ?></a></p>
		<?php
	}

	private function location_form( array $locations, array $location, string $view ): void {
		?>
		<form action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" method="get">
			<p>
				<input type="hidden" name="page" value="<?php echo esc_attr( Staff::PAGE ); ?>">
				<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
				<label for="rentalbench-staff-location"><?php esc_html_e( 'Location', 'rentalbench' ); ?></label>
				<select id="rentalbench-staff-location" name="location">
					<?php foreach ( $locations as $option ) : ?>
						<option value="<?php echo esc_attr( $option['id'] ); ?>" <?php selected( $location['id'] ?? '', $option['id'] ); ?>>
							<?php echo esc_html( $option['name'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<button class="button"><?php esc_html_e( 'View location', 'rentalbench' ); ?></button>
			</p>
		</form>
		<?php
	}

	private function navigation( array $location, string $view, bool $admin, bool $activity ): void {
		$views = [
			'dashboard' => __( 'Dashboard', 'rentalbench' ),
			'orders'    => __( 'Orders', 'rentalbench' ),
			'calendar'  => __( 'Calendar', 'rentalbench' ),
			'customers' => __( 'Customers', 'rentalbench' ),
			'products'  => __( 'Inventory', 'rentalbench' ),
			'teammates' => __( 'Teammates', 'rentalbench' ),
			'notifications' => __( 'Notifications', 'rentalbench' ),
		];
		if ( $admin && $activity ) {
			$views['activity'] = __( 'Activity', 'rentalbench' );
		}
		if ( $admin ) {
			$views['field-settings'] = __( 'Custom fields', 'rentalbench' );
			$views['workspace'] = __( 'Workspace', 'rentalbench' );
		}
		?>
		<nav aria-label="<?php esc_attr_e( 'RentalBench operations', 'rentalbench' ); ?>">
			<ul class="subsubsub">
				<?php foreach ( $views as $key => $label ) : ?>
					<li>
						<a href="<?php echo esc_url( Staff::url( [ 'view' => $key, 'location' => $location['id'] ] ) ); ?>" <?php if ( $key === $view ) : ?>aria-current="page" class="current"<?php endif; ?>>
							<?php echo esc_html( $label ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>
		<div class="clear"></div>
		<?php
	}

	public function order_table( array $location, array $orders, bool $show_items = false, bool $customer_history = false ): void {
		if ( ! $orders ) {
			?>
			<p><?php esc_html_e( 'No orders to show.', 'rentalbench' ); ?></p>
			<?php
			return;
		}
		?>
		<table class="widefat striped rentalbench-staff-order-table">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html( $customer_history ? __( 'Rental period', 'rentalbench' ) : __( 'Customer', 'rentalbench' ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'rentalbench' ); ?></th>
					<?php if ( ! $customer_history ) : ?>
						<th scope="col"><?php esc_html_e( 'Rental period', 'rentalbench' ); ?></th>
					<?php endif; ?>
					<?php if ( $show_items ) : ?>
						<th scope="col"><?php esc_html_e( 'Items', 'rentalbench' ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $orders as $order ) : ?>
					<?php $period = self::order_period( $order, $location ); ?>
					<tr>
						<td>
							<a href="<?php echo esc_url( Staff::url( [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order['id'] ] ) ); ?>">
								<?php echo esc_html( $customer_history ? ( $period ?: __( 'Open order', 'rentalbench' ) ) : $order['customer_name'] ); ?>
							</a>
						</td>
						<td><?php echo esc_html( self::status( $order['display_status'] ?? $order['status'] ?? '' ) ); ?></td>
						<?php if ( ! $customer_history ) : ?>
							<td><?php echo esc_html( $period ); ?></td>
						<?php endif; ?>
						<?php if ( $show_items ) : ?>
							<td>
								<?php foreach ( $order['items'] ?? [] as $item ) : ?>
									<div><?php echo esc_html( implode( ' · ', array_filter( [ $item['product_name'], $item['sku'] ?? '' ] ) ) ); ?></div>
								<?php endforeach; ?>
							</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function button( string $command, string $label, array $values = [], bool $primary = false ): void {
		?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input name="action" type="hidden" value="<?php echo esc_attr( 'rentalbench_staff_' . $command ); ?>">
			<?php wp_nonce_field( 'rentalbench_staff_' . $command ); ?>
			<?php foreach ( $values as $name => $value ) : ?>
				<input name="<?php echo esc_attr( $name ); ?>" type="hidden" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<p><button class="<?php echo esc_attr( $primary ? 'button button-primary' : 'button' ); ?>"><?php echo esc_html( $label ); ?></button></p>
		</form>
		<?php
	}

	public function notice( string $message ): void {
		if ( '' !== $message ) {
			?>
			<div class="notice notice-info" role="status"><p><?php echo esc_html( $message ); ?></p></div>
			<?php
		}
	}

	public static function pagination( array $base, int $number, bool $has_more ): void {
		if ( $number > 1 || $has_more ) {
			?>
			<nav class="rentalbench-staff-actions" aria-label="<?php esc_attr_e( 'Page navigation', 'rentalbench' ); ?>">
				<?php if ( $number > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'preview_page' => $number - 1 ] ) ); ?>"><?php esc_html_e( 'Previous page', 'rentalbench' ); ?></a>
				<?php endif; ?>
				<?php if ( $has_more ) : ?>
					<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'preview_page' => $number + 1 ] ) ); ?>"><?php esc_html_e( 'Next page', 'rentalbench' ); ?></a>
				<?php endif; ?>
			</nav>
			<?php
		}
	}

	public static function order_period( array $order, array $location ): string {
		$zone   = Staff_Period::timezone( $location );
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$start  = strtotime( $order['starts_at'] ?? '' );
		$end    = strtotime( $order['ends_at'] ?? '' );
		if ( false === $start || false === $end ) {
			return '';
		}
		/* translators: 1: rental start, 2: rental end. */
		return sprintf( __( '%1$s to %2$s', 'rentalbench' ), wp_date( $format, $start, $zone ), wp_date( $format, $end, $zone ) );
	}

	private function money( mixed $number, array $location ): string {
		return is_numeric( $number ) ? number_format_i18n( (float) $number, 2 ) . ' ' . strtoupper( $location['currency'] ?? '' ) : '';
	}

	public static function status( string $status ): string {
		$labels = [
			'requested'             => __( 'Requested', 'rentalbench' ),
			'reserved'              => __( 'Reserved', 'rentalbench' ),
			'approved'              => __( 'Approved', 'rentalbench' ),
			'checked_out'           => __( 'Checked out', 'rentalbench' ),
			'fulfilled'             => __( 'Fulfilled', 'rentalbench' ),
			'returned'              => __( 'Returned', 'rentalbench' ),
			'cancelled'             => __( 'Cancelled', 'rentalbench' ),
			'rejected'              => __( 'Rejected', 'rentalbench' ),
			'damaged'               => __( 'Damaged', 'rentalbench' ),
			'lost'                  => __( 'Lost', 'rentalbench' ),
			'due_soon'              => __( 'Due soon', 'rentalbench' ),
			'overdue'               => __( 'Overdue', 'rentalbench' ),
			'partially_reserved'    => __( 'Partially reserved', 'rentalbench' ),
			'partially_checked_out' => __( 'Partially checked out', 'rentalbench' ),
			'partially_returned'    => __( 'Partially returned', 'rentalbench' ),
		];
		return $labels[ $status ] ?? '';
	}
}
