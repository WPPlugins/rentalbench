<?php
/**
 * Filtered activity at the selected RentalBench location.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Activity {
	public static function show( array $location, int $number, Api $api, string $token ): void {
		$base = [ 'view' => 'activity', 'location' => $location['id'] ];
		$path = '/locations/' . $location['id'];
		$filters = self::filters();
		$result = $api->staff( 'GET', $path . '/activity_events', $filters + [ 'offset' => ( $number - 1 ) * 25, 'limit' => 25 ], $token );
		?>
		<h2><?php esc_html_e( 'Location activity', 'rentalbench' ); ?></h2>
		<?php
		if ( is_wp_error( $result ) ) {
			( new Staff_Screen() )->notice( $result->get_error_message() );
			if ( in_array( $result->get_error_code(), [ 'invalid_date', 'not_found' ], true ) && $filters ) {
				?>
				<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Clear filters', 'rentalbench' ); ?></a></p>
				<?php
			}
			return;
		}

		$products = $api->staff( 'GET', $path . '/products', [], $token );
		$archived = $api->staff( 'GET', $path . '/products', [ 'archived' => 'true' ], $token );
		$categories = $api->staff( 'GET', $path . '/categories', [], $token );
		$product_options = array_merge( is_array( $products ) ? $products : [], is_array( $archived ) ? $archived : [] );
		self::form( $base, $filters, $result['actors'] ?? [], $product_options, $categories );

		$events = $result['events'] ?? [];
		if ( ! $events ) {
			?>
			<p><?php esc_html_e( 'No activity matches these filters on this page.', 'rentalbench' ); ?></p>
			<?php
		} else {
			try {
				$zone = new \DateTimeZone( $location['time_zone_identifier'] ?? $location['time_zone'] ?? 'UTC' );
			} catch ( \Exception ) {
				$zone = wp_timezone();
			}
			?>
			<ol class="rentalbench-staff-feed">
				<?php foreach ( $events as $event ) : ?>
					<li><?php self::entry( $location['id'], $zone, $event ); ?></li>
				<?php endforeach; ?>
			</ol>
			<?php
		}
		Staff_Screen::pagination( $base + $filters, $number, ! empty( $result['pagination']['has_more'] ) );
	}

	public static function teammates( array $location, string $id, Api $api, string $token ): void {
		$base = [ 'view' => 'teammates', 'location' => $location['id'] ];
		$path = '/locations/' . $location['id'] . '/collaborators';

		if ( '' === $id ) {
			self::teammate_list( $base, $api->staff( 'GET', $path, [], $token ) );
			return;
		}

		$result = $api->staff( 'GET', $path . '/' . $id, [], $token );
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to teammates', 'rentalbench' ); ?></a></p>
		<?php
		if ( is_wp_error( $result ) ) {
			( new Staff_Screen() )->notice( $result->get_error_message() );
			return;
		}

		$user = $result['user'];
		$email = sanitize_email( $user['email_address'] ?? '' );
		$events = $result['recent_events'] ?? [];
		$zone = Staff_Period::timezone( $location );
		?>
		<h2><?php echo esc_html( $user['name'] ); ?></h2>
		<?php if ( '' !== $email ) : ?>
			<p><a href="<?php echo esc_url( 'mailto:' . $email ); ?>"><?php echo esc_html( $email === $user['name'] ? __( 'Email teammate', 'rentalbench' ) : $email ); ?></a></p>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Recent activity at this location', 'rentalbench' ); ?></h3>
		<?php if ( $events ) : ?>
			<ol class="rentalbench-staff-feed">
				<?php foreach ( $events as $event ) : ?>
					<li><?php self::entry( $location['id'], $zone, $event, false ); ?></li>
				<?php endforeach; ?>
			</ol>
		<?php else : ?>
			<p><?php esc_html_e( 'No recent activity has been recorded here.', 'rentalbench' ); ?></p>
		<?php endif; ?>
		<?php
	}

	private static function teammate_list( array $base, array|\WP_Error $teammates ): void {
		?>
		<h2><?php esc_html_e( 'Teammates', 'rentalbench' ); ?></h2>
		<?php
		if ( is_wp_error( $teammates ) ) {
			( new Staff_Screen() )->notice( $teammates->get_error_message() );
			return;
		}
		if ( ! $teammates ) {
			?>
			<p><?php esc_html_e( 'No active teammates are assigned to this location.', 'rentalbench' ); ?></p>
			<?php
			return;
		}
		?>
		<ul class="rentalbench-staff-feed">
			<?php foreach ( $teammates as $teammate ) : ?>
				<li><a href="<?php echo esc_url( Staff::url( $base + [ 'entry' => $teammate['id'] ] ) ); ?>"><?php echo esc_html( $teammate['name'] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private static function form( array $base, array $filters, array $users, array $products, mixed $categories ): void {
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<?php foreach ( [ 'page' => Staff::PAGE ] + $base as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<div class="rentalbench-staff-actions">
				<?php self::select( $filters, 'user_id', __( 'Staff member', 'rentalbench' ), $users ); ?>
				<?php self::select( $filters, 'product_id', __( 'Product', 'rentalbench' ), $products ); ?>
				<?php self::select( $filters, 'category_id', __( 'Category', 'rentalbench' ), $categories ); ?>
				<?php foreach ( [ 'starts_on' => __( 'From date', 'rentalbench' ), 'ends_on' => __( 'Through date', 'rentalbench' ) ] as $key => $label ) : ?>
					<p>
						<label for="<?php echo esc_attr( 'rb-activity-' . $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
						<input id="<?php echo esc_attr( 'rb-activity-' . $key ); ?>" type="date" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $filters[ $key ] ?? '' ); ?>">
					</p>
				<?php endforeach; ?>
			</div>
			<p class="rentalbench-staff-actions">
				<button class="button button-primary" type="submit"><?php esc_html_e( 'Filter activity', 'rentalbench' ); ?></button>
				<?php if ( $filters ) : ?>
					<a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Clear filters', 'rentalbench' ); ?></a>
				<?php endif; ?>
			</p>
		</form>
		<?php
	}

	private static function select( array $filters, string $key, string $label, mixed $source ): void {
		$current = $filters[ $key ] ?? '';
		$options = is_array( $source ) ? array_column( $source, 'name', 'id' ) : [];
		if ( '' !== $current && ! isset( $options[ $current ] ) ) {
			$options[ $current ] = __( 'Selected filter', 'rentalbench' );
		}
		?>
		<p>
			<label for="<?php echo esc_attr( 'rb-activity-' . $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
			<select id="<?php echo esc_attr( 'rb-activity-' . $key ); ?>" name="<?php echo esc_attr( $key ); ?>">
				<option value=""><?php esc_html_e( 'All', 'rentalbench' ); ?></option>
				<?php foreach ( $options as $id => $name ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $current, $id ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	private static function entry( string $location, \DateTimeZone $zone, array $event, bool $show_creator = true ): void {
		$path = $event['recordable']['path'] ?? '';
		$page = self::record_page( $location, $path );
		?>
		<p><strong><?php echo esc_html( $event['summary'] ?? '' ); ?></strong></p>
		<p>
			<?php Staff_Notifications::date( $event['occurred_at'] ?? '', $zone ); ?>
			<?php if ( $show_creator && ! empty( $event['creator']['name'] ) ) : ?>
				· <?php Staff_Record_History::creator( $location, $event['creator'] ); ?>
			<?php endif; ?>
		</p>
		<?php if ( $page ) : ?>
			<p><a href="<?php echo esc_url( Staff::url( $page ) ); ?>"><?php esc_html_e( 'Open record', 'rentalbench' ); ?></a></p>
		<?php endif; ?>
		<?php if ( ! empty( $event['changes'] ) ) : ?>
			<details>
				<summary><?php esc_html_e( 'View changes', 'rentalbench' ); ?></summary>
				<dl>
					<?php foreach ( $event['changes'] as $change ) : ?>
						<dt><strong><?php echo esc_html( $change['label'] ); ?></strong></dt>
						<dd>
							<?php
							/* translators: 1: the previous value, 2: the new value. */
							echo esc_html( sprintf( __( '%1$s → %2$s', 'rentalbench' ), self::value( $change['before'] ?? null ), self::value( $change['after'] ?? null ) ) );
							?>
						</dd>
					<?php endforeach; ?>
				</dl>
			</details>
		<?php endif; ?>
		<?php
	}

	private static function value( mixed $value ): string {
		if ( null === $value || '' === $value ) {
			return __( 'Empty', 'rentalbench' );
		}
		return is_string( $value ) ? $value : (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	private static function record_page( string $location, string $path ): array {
		if ( ! preg_match( '~\A/([a-f0-9-]+)/(orders|customers|products)/([a-f0-9-]+)(?:#([a-z0-9-]+))?\z~', $path, $parts ) ||
			$location !== $parts[1] || '' === Staff::uuid( $parts[3] ) ) {
			return [];
		}
		$base = [ 'view' => $parts[2], 'location' => $location, ( 'orders' === $parts[2] ? 'order' : 'record' ) => $parts[3] ];
		return 'comments' === ( $parts[4] ?? '' ) ? $base + [ 'step' => 'comments' ] : $base;
	}

	private static function filters(): array {
		$filters = [];
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only activity filters.
		foreach ( [ 'user_id', 'product_id', 'category_id' ] as $key ) {
			$value = is_string( $_GET[ $key ] ?? null ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
			$filters[ $key ] = Staff::uuid( $value );
		}
		foreach ( [ 'starts_on', 'ends_on' ] as $key ) {
			$date = is_string( $_GET[ $key ] ?? null ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
			$filters[ $key ] = preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date ) ? $date : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return array_filter( $filters );
	}
}
