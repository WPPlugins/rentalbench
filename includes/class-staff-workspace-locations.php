<?php
/**
 * Location information and weekly hours in workspace settings.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Workspace_Locations {
	private const CURRENCIES = [ 'USD', 'CAD', 'EUR', 'GBP', 'AUD', 'NZD', 'JPY', 'CHF', 'SEK', 'NOK', 'DKK', 'RON' ];

	public static function show( Api $api, string $token, array $workspace, array $base, string $step, string $id ): void {
		$locations = $workspace['locations'];
		$limit = $workspace['organization']['plan']['limits']['locations'] ?? null;
		if ( 'location-new' === $step && ( null === $limit || count( $locations ) < $limit ) ) {
			self::details( $base, [] );
			return;
		}

		if ( in_array( $step, [ 'location-edit', 'location-hours' ], true ) && isset( array_column( $locations, null, 'id' )[ $id ] ) ) {
			$result = $api->staff( 'GET', '/locations/' . $id . '/settings', [], $token );
			if ( is_wp_error( $result ) ) {
				( new Staff_Screen() )->notice( $result->get_error_message() );
			} elseif ( 'location-hours' === $step ) {
				self::schedule( $base, $result['location'], $result['schedule']['weekly_intervals'] );
			} else {
				self::details( $base, $result['location'] );
			}
			return;
		}
		?>
		<h3><?php esc_html_e( 'Locations', 'rentalbench' ); ?></h3>
		<?php if ( null === $limit || count( $locations ) < $limit ) : ?>
			<p><a class="button button-primary" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'location-new' ] ) ); ?>"><?php esc_html_e( 'Add location', 'rentalbench' ); ?></a></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Your plan includes no additional locations.', 'rentalbench' ); ?></p>
		<?php endif; ?>
		<?php if ( $locations ) : ?>
			<ul class="rentalbench-staff-feed">
				<?php foreach ( $locations as $location ) : ?>
					<li>
						<strong><?php echo esc_html( $location['name'] ); ?></strong>
						<p><?php echo esc_html( implode( ', ', array_filter( [ $location['address_line_1'], $location['city'], $location['country'] ] ) ) ); ?></p>
						<div class="rentalbench-staff-actions">
							<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'location-edit', 'entry' => $location['id'] ] ) ); ?>"><?php esc_html_e( 'Edit location', 'rentalbench' ); ?></a>
							<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'location-hours', 'entry' => $location['id'] ] ) ); ?>"><?php esc_html_e( 'Opening hours', 'rentalbench' ); ?></a>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	private static function details( array $base, array $location ): void {
		Staff_Workspace::back( $base, __( 'Back to locations', 'rentalbench' ) );
		?>
		<h3><?php echo esc_html( $location ? __( 'Edit location', 'rentalbench' ) : __( 'Add location', 'rentalbench' ) ); ?></h3>
		<?php Staff::form_open( 'workspace_action', $base + [ 'operation' => $location ? 'location-edit' : 'location-new', 'entry' => $location['id'] ?? '' ] ); ?>
		<?php foreach ( self::fields() as $key => [ $label, $required ] ) : ?>
			<?php if ( 'currency' !== $key ) : ?>
				<p>
					<label for="<?php echo esc_attr( 'rb-location-' . $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
					<input type="text" class="regular-text" id="<?php echo esc_attr( 'rb-location-' . $key ); ?>" name="<?php echo esc_attr( $key ); ?>"
						value="<?php echo esc_attr( $location[ $key ] ?? ( 'time_zone' === $key ? 'UTC' : '' ) ); ?>"
						<?php if ( $required ) : ?>required<?php endif; ?>
						<?php if ( 'country' === $key ) : ?>maxlength="2" pattern="[A-Za-z]{2}" aria-describedby="rb-location-country-help"<?php endif; ?>
						<?php if ( 'time_zone' === $key ) : ?>list="rb-location-timezones"<?php endif; ?>>
					<?php if ( 'country' === $key ) : ?>
						<br><span class="description" id="rb-location-country-help"><?php esc_html_e( 'Use a two-letter code such as US or RO.', 'rentalbench' ); ?></span>
					<?php endif; ?>
				</p>
			<?php endif; ?>
		<?php endforeach; ?>
		<datalist id="rb-location-timezones">
			<?php foreach ( timezone_identifiers_list() as $zone ) : ?>
				<option value="<?php echo esc_attr( $zone ); ?>"></option>
			<?php endforeach; ?>
		</datalist>
		<p>
			<label for="rb-location-currency"><?php esc_html_e( 'Currency', 'rentalbench' ); ?></label><br>
			<select id="rb-location-currency" name="currency" required>
				<option value=""><?php esc_html_e( 'Choose a currency', 'rentalbench' ); ?></option>
				<?php foreach ( self::CURRENCIES as $currency ) : ?>
					<option value="<?php echo esc_attr( $currency ); ?>" <?php selected( $location['currency'] ?? '', $currency ); ?>><?php echo esc_html( $currency ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php submit_button( __( 'Save location', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	private static function schedule( array $base, array $location, array $intervals ): void {
		Staff_Workspace::back( $base, __( 'Back to locations', 'rentalbench' ) );
		?>
		<h3><?php esc_html_e( 'Opening hours', 'rentalbench' ); ?></h3>
		<p><?php echo esc_html( $location['name'] . ' · ' . $location['time_zone'] ); ?></p>
		<p id="rb-hours-help" class="description"><?php esc_html_e( 'Use 24-hour ranges like 09:00-12:00, 13:00-17:00. Leave a day blank when closed. Use 24:00 only as the end of a range.', 'rentalbench' ); ?></p>
		<?php Staff::form_open( 'workspace_action', $base + [ 'operation' => 'location-hours', 'entry' => $location['id'] ] ); ?>
		<?php foreach ( self::weekdays() as $day => $label ) : ?>
			<?php
			$hours = array_map( static fn ( array $range ): string => self::time( $range['start_minute'] ) . '-' . self::time( $range['end_minute'] ), $intervals[ $day ] ?? [] );
			?>
			<p>
				<label for="<?php echo esc_attr( 'rb-hours-' . $day ); ?>"><?php echo esc_html( $label ); ?></label><br>
				<input type="text" class="regular-text" id="<?php echo esc_attr( 'rb-hours-' . $day ); ?>" name="<?php echo esc_attr( 'hours[' . $day . ']' ); ?>"
					value="<?php echo esc_attr( implode( ', ', $hours ) ); ?>" aria-describedby="rb-hours-help">
			</p>
		<?php endforeach; ?>
		<?php submit_button( __( 'Save opening hours', 'rentalbench' ) ); ?>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $base, string $operation, string $id, array $input ): array {
		$page = $base + [ 'step' => $operation, 'entry' => $id ];
		$create = 'location-new' === $operation;
		if ( '' === $token || ( ! $create && '' === $id ) ) {
			return [ __( 'Open an available location before making changes.', 'rentalbench' ), $base ];
		}

		$path = $create ? '/locations' : '/locations/' . $id . '/settings';
		if ( 'location-hours' === $operation ) {
			$hours = self::parse_hours( $input['hours'] ?? null );
			if ( is_wp_error( $hours ) ) {
				return [ $hours, $page ];
			}
			$result = $api->staff( 'PATCH', $path, [ 'schedule' => [ 'weekly_intervals' => $hours ] ], $token );
			$message = __( 'Opening hours saved.', 'rentalbench' );
		} else {
			$details = [];
			foreach ( self::fields() as $key => [ $label, $required ] ) {
				$details[ $key ] = Staff::field( $input, $key );
				if ( $required && '' === $details[ $key ] ) {
					return [ __( 'Complete all required location fields.', 'rentalbench' ), $page ];
				}
			}
			if ( ! in_array( $details['currency'], self::CURRENCIES, true ) || ! preg_match( '/\A[a-z]{2}\z/i', $details['country'] ) ) {
				return [ __( 'Choose a currency and enter a two-letter country code.', 'rentalbench' ), $page ];
			}
			$result = $api->staff( $create ? 'POST' : 'PATCH', $path, [ 'location' => $details ], $token );
			$message = $create ? __( 'Location added.', 'rentalbench' ) : __( 'Location saved.', 'rentalbench' );
		}
		return is_wp_error( $result ) ? [ $result, $page ] : [ $message, $base ];
	}

	private static function parse_hours( mixed $input ): array|\WP_Error {
		$intervals = [];
		foreach ( self::weekdays() as $day => $label ) {
			if ( ! is_array( $input ) || ! is_string( $input[ $day ] ?? null ) ) {
				return new \WP_Error( 'incomplete_hours', __( 'Submit the complete weekly schedule.', 'rentalbench' ) );
			}
			$value = Staff::field( $input, $day );
			$intervals[ $day ] = [];
			if ( '' === $value ) {
				continue;
			}
			foreach ( explode( ',', $value ) as $range ) {
				if ( ! preg_match( '/\A\s*([01][0-9]|2[0-3]):([0-5][0-9])\s*[-–]\s*([01][0-9]|2[0-4]):([0-5][0-9])\s*\z/u', $range, $matches ) || ( '24' === $matches[3] && '00' !== $matches[4] ) ) {
					/* translators: %s is the weekday containing the invalid range. */
					return new \WP_Error( 'invalid_hours', sprintf( __( 'Enter valid 24-hour ranges for %s.', 'rentalbench' ), $label ) );
				}
				$intervals[ $day ][] = [ 'start_minute' => (int) $matches[1] * 60 + (int) $matches[2], 'end_minute' => (int) $matches[3] * 60 + (int) $matches[4] ];
			}
		}
		return $intervals;
	}

	private static function time( int $minute ): string {
		return sprintf( '%02d:%02d', intdiv( $minute, 60 ), $minute % 60 );
	}

	private static function weekdays(): array {
		return [
			'monday'    => __( 'Monday', 'rentalbench' ),
			'tuesday'   => __( 'Tuesday', 'rentalbench' ),
			'wednesday' => __( 'Wednesday', 'rentalbench' ),
			'thursday'  => __( 'Thursday', 'rentalbench' ),
			'friday'    => __( 'Friday', 'rentalbench' ),
			'saturday'  => __( 'Saturday', 'rentalbench' ),
			'sunday'    => __( 'Sunday', 'rentalbench' ),
		];
	}

	private static function fields(): array {
		return [
			'name'           => [ __( 'Location name', 'rentalbench' ), true ],
			'address_line_1' => [ __( 'Address', 'rentalbench' ), true ],
			'address_line_2' => [ __( 'Address line 2', 'rentalbench' ), false ],
			'city'           => [ __( 'City', 'rentalbench' ), true ],
			'state'          => [ __( 'State or region', 'rentalbench' ), false ],
			'postal_code'    => [ __( 'Postal code', 'rentalbench' ), false ],
			'country'        => [ __( 'Country code', 'rentalbench' ), true ],
			'time_zone'      => [ __( 'Time zone', 'rentalbench' ), true ],
			'currency'       => [ __( 'Currency', 'rentalbench' ), true ],
		];
	}
}
