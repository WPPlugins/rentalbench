<?php
/**
 * Read-only event history for a location-scoped record.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Record_History {
	private const PER_PAGE = 25;

	public static function link( array $record ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $record + [ 'step' => 'history' ] ) ); ?>"><?php esc_html_e( 'Record history', 'rentalbench' ); ?></a></p>
		<?php
	}

	public static function show( array $base, array $location, string $title, array $events ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to record', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Record history', 'rentalbench' ); ?></h2>
		<p><?php echo esc_html( $title ); ?></p>
		<?php
		if ( ! $events ) {
			?>
			<p><?php esc_html_e( 'No changes have been recorded yet.', 'rentalbench' ); ?></p>
			<?php
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only history pagination.
		$value  = is_string( $_GET['preview_page'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['preview_page'] ) ) : '';
		$pages  = (int) ceil( count( $events ) / self::PER_PAGE );
		$number = min( $pages, Staff::page_number( $value ) );
		$zone   = Staff_Period::timezone( $location );
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<ol class="rentalbench-staff-feed">
			<?php foreach ( array_slice( $events, ( $number - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $event ) : ?>
				<?php $timestamp = strtotime( $event['occurred_at'] ?? '' ); ?>
				<li>
					<p><strong><?php echo esc_html( $event['summary'] ); ?></strong></p>
					<p>
						<?php self::creator( $location['id'], $event['creator'] ?? [] ); ?>
						<?php if ( false !== $timestamp ) : ?>
							· <time datetime="<?php echo esc_attr( $event['occurred_at'] ); ?>"><?php echo esc_html( wp_date( $format, $timestamp, $zone ) ); ?></time>
						<?php endif; ?>
					</p>
					<?php if ( ! empty( $event['changes'] ) ) : ?>
						<?php self::changes( $event['changes'] ); ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
		Staff_Screen::pagination( $base + [ 'step' => 'history' ], $number, $number < $pages );
	}

	public static function creator( string $location, array $creator ): void {
		$id   = Staff::uuid( $creator['id'] ?? null );
		$name = $creator['name'] ?? __( 'RentalBench', 'rentalbench' );
		$path = '/' . $location . '/users/' . $id;
		if ( '' !== $id && $path === ( $creator['path'] ?? '' ) ) {
			?>
			<a href="<?php echo esc_url( Staff::url( [ 'view' => 'teammates', 'location' => $location, 'entry' => $id ] ) ); ?>"><?php echo esc_html( $name ); ?></a>
			<?php
		} else {
			echo esc_html( $name );
		}
	}

	private static function changes( array $changes ): void {
		?>
		<details class="rentalbench-record-changes">
			<summary><?php esc_html_e( 'View changes', 'rentalbench' ); ?></summary>
			<?php foreach ( $changes as $change ) : ?>
				<h3><?php echo esc_html( $change['label'] ); ?></h3>
				<dl>
					<dt><?php esc_html_e( 'Before', 'rentalbench' ); ?></dt>
					<dd class="rentalbench-staff-message"><?php echo esc_html( self::value( $change['before'] ?? null ) ); ?></dd>
					<dt><?php esc_html_e( 'After', 'rentalbench' ); ?></dt>
					<dd class="rentalbench-staff-message"><?php echo esc_html( self::value( $change['after'] ?? null ) ); ?></dd>
				</dl>
			<?php endforeach; ?>
		</details>
		<?php
	}

	private static function value( ?string $value ): string {
		if ( null === $value ) {
			return __( 'Not set', 'rentalbench' );
		}
		return '' === $value ? __( 'Empty', 'rentalbench' ) : $value;
	}
}
