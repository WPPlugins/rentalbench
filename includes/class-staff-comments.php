<?php
/**
 * Location-scoped staff discussion on rental records.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

defined( 'ABSPATH' ) || exit;

final class Staff_Comments {
	public static function handles( string $step ): bool {
		return in_array( $step, [ 'comments', 'edit-comment', 'delete-comment' ], true );
	}

	public static function link( array $record ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $record + [ 'step' => 'comments' ] ) ); ?>"><?php esc_html_e( 'Staff comments', 'rentalbench' ); ?></a></p>
		<?php
	}

	public static function show( array $base, string $title, string $step, string $id, bool $active, Api $api, string $token ): void {
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to record', 'rentalbench' ); ?></a></p>
		<h2><?php esc_html_e( 'Staff comments', 'rentalbench' ); ?></h2>
		<p><?php echo esc_html( $title ); ?></p>
		<?php
		$comments = $api->staff( 'GET', self::path( $base ), [], $token );
		if ( is_wp_error( $comments ) ) {
			( new Staff_Screen() )->notice( $comments->get_error_message() );
			return;
		}

		$comment = array_column( $comments, null, 'id' )[ $id ] ?? [];
		if ( 'edit-comment' === $step && $active && ! empty( $comment['permissions']['edit'] ) ) {
			self::editor( $base, $comment, $api, $token );
			return;
		}
		if ( 'delete-comment' === $step && $active && ! empty( $comment['permissions']['delete'] ) ) {
			self::confirm_delete( $base, $comment );
			return;
		}
		if ( 'comments' !== $step ) {
			( new Staff_Screen() )->notice( __( 'That comment action is no longer available.', 'rentalbench' ) );
		}
		if ( $comments ) {
			?>
			<ol class="rentalbench-staff-feed">
				<?php foreach ( $comments as $comment ) : ?>
					<li id="<?php echo esc_attr( 'comment-' . $comment['id'] ); ?>">
						<?php self::comment( $comment ); ?>
						<?php if ( $active && ! empty( $comment['permissions']['edit'] ) ) : ?>
							<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'edit-comment', 'entry' => $comment['id'] ] ) ); ?>"><?php esc_html_e( 'Edit comment', 'rentalbench' ); ?></a>
						<?php endif; ?>
						<?php if ( $active && ! empty( $comment['permissions']['delete'] ) ) : ?>
							<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'delete-comment', 'entry' => $comment['id'] ] ) ); ?>"><?php esc_html_e( 'Delete comment', 'rentalbench' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php
		} else {
			?>
			<p><?php esc_html_e( 'No staff comments yet.', 'rentalbench' ); ?></p>
			<?php
		}
		if ( $active ) {
			self::editor( $base, [], $api, $token );
		}
	}

	private static function comment( array $comment ): void {
		$mentions = array_column( $comment['mentions'] ?? [], 'name' );
		?>
		<p>
			<strong><?php echo esc_html( $comment['author']['name'] ?? '' ); ?></strong>
			<?php Staff_Notifications::date( $comment['created_at'] ?? '' ); ?>
			<?php if ( ! empty( $comment['edited'] ) ) : ?>
				<?php esc_html_e( 'Edited', 'rentalbench' ); ?>
			<?php endif; ?>
		</p>
		<p class="rentalbench-staff-message"><?php echo esc_html( $comment['body'] ); ?></p>
		<?php if ( $mentions ) : ?>
			<p>
				<?php
				/* translators: %s is the list of teammates mentioned in the comment. */
				echo esc_html( sprintf( __( 'Mentioned %s', 'rentalbench' ), implode( ', ', $mentions ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php
	}

	private static function editor( array $base, array $comment, Api $api, string $token ): void {
		$teammates = $api->staff( 'GET', '/locations/' . $base['location'] . '/collaborators', [], $token );
		if ( is_wp_error( $teammates ) ) {
			( new Staff_Screen() )->notice( $teammates->get_error_message() );
			return;
		}
		$mentioned = array_column( $comment['mentions'] ?? [], 'id' );
		?>
		<h3><?php echo esc_html( $comment ? __( 'Edit comment', 'rentalbench' ) : __( 'Add comment', 'rentalbench' ) ); ?></h3>
		<?php Staff::form_open( 'comment', $base + [ 'entry' => $comment['id'] ?? '', 'operation' => $comment ? 'update' : 'create' ] ); ?>
		<p>
			<label for="rb-staff-comment"><?php esc_html_e( 'Comment', 'rentalbench' ); ?></label><br>
			<textarea id="rb-staff-comment" name="body" class="large-text rentalbench-staff-compose" rows="4" maxlength="10000" required><?php echo esc_textarea( $comment['body'] ?? '' ); ?></textarea>
		</p>
		<?php if ( $teammates ) : ?>
			<details <?php if ( $mentioned ) : ?>open<?php endif; ?>>
				<summary><?php esc_html_e( 'Mention teammates', 'rentalbench' ); ?></summary>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Teammates to notify', 'rentalbench' ); ?></legend>
					<?php foreach ( $teammates as $teammate ) : ?>
						<p><label>
							<input type="checkbox" name="mentions[]" value="<?php echo esc_attr( $teammate['id'] ); ?>" <?php checked( in_array( $teammate['id'], $mentioned, true ) ); ?>>
							<?php echo esc_html( $teammate['name'] ); ?>
						</label></p>
					<?php endforeach; ?>
				</fieldset>
			</details>
		<?php endif; ?>
		<p class="submit">
			<button class="button button-primary" type="submit"><?php echo esc_html( $comment ? __( 'Save comment', 'rentalbench' ) : __( 'Post comment', 'rentalbench' ) ); ?></button>
			<?php if ( $comment ) : ?>
				<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'comments' ] ) ); ?>"><?php esc_html_e( 'Back to comments', 'rentalbench' ); ?></a>
			<?php endif; ?>
		</p>
		</form>
		<?php
	}

	private static function confirm_delete( array $base, array $comment ): void {
		?>
		<h3><?php esc_html_e( 'Delete comment', 'rentalbench' ); ?></h3>
		<?php self::comment( $comment ); ?>
		<?php Staff::form_open( 'comment', $base + [ 'entry' => $comment['id'], 'operation' => 'delete' ] ); ?>
		<p class="submit">
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Delete comment', 'rentalbench' ); ?></button>
			<a class="button" href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'comments' ] ) ); ?>"><?php esc_html_e( 'Back to comments', 'rentalbench' ); ?></a>
		</p>
		</form>
		<?php
	}

	public static function submit( Api $api, string $token, array $input ): array {
		$view     = Staff::field( $input, 'view' );
		$location = Staff::uuid( $input['location'] ?? null );
		$key      = 'orders' === $view ? 'order' : 'record';
		$parent   = Staff::uuid( $input[ $key ] ?? null );
		$base     = [ 'location' => $location, 'view' => $view, $key => $parent ];
		$page     = $base + [ 'step' => 'comments' ];
		$action   = Staff::field( $input, 'operation' );
		$id       = Staff::uuid( $input['entry'] ?? null );
		$methods  = [ 'create' => 'POST', 'update' => 'PATCH', 'delete' => 'DELETE' ];
		if ( '' === $token || '' === $location || '' === $parent || ! in_array( $view, [ 'orders', 'customers', 'products' ], true ) ||
			! isset( $methods[ $action ] ) || ( 'create' !== $action && '' === $id ) ) {
			return [ __( 'Open the record again before changing its comments.', 'rentalbench' ), $page ];
		}

		$data = [];
		if ( 'delete' !== $action ) {
			$body = Staff::notes( $input, 'body' );
			$mentions = $input['mentions'] ?? [];
			if ( '' === $body || ! is_array( $mentions ) || count( $mentions ) > 100 ) {
				return [ __( 'Enter a comment and select valid teammates.', 'rentalbench' ), $page ];
			}
			$mentions = array_map( [ Staff::class, 'uuid' ], $mentions );
			if ( in_array( '', $mentions, true ) ) {
				return [ __( 'Select valid teammates at this location.', 'rentalbench' ), $page ];
			}
			$data = [ 'comment' => [ 'body' => $body, 'mentioned_user_ids' => array_values( array_unique( $mentions ) ) ] ];
		}

		$path = self::path( $base ) . ( 'create' === $action ? '' : '/' . $id );
		$result = $api->staff( $methods[ $action ], $path, $data, $token );
		if ( is_wp_error( $result ) ) {
			if ( 'create' === $action && 'rentalbench_unavailable' === $result->get_error_code() ) {
				return [ __( 'WordPress could not confirm the comment. Check the thread before posting again.', 'rentalbench' ), $page ];
			}
			$error_page = 'update' === $action ? $base + [ 'step' => 'edit-comment', 'entry' => $id ] : $page;
			return [ $result, $error_page ];
		}
		return [ 'delete' === $action ? __( 'Comment deleted.', 'rentalbench' ) : __( 'Comment saved.', 'rentalbench' ), $page ];
	}

	private static function path( array $base ): string {
		return '/locations/' . $base['location'] . '/' . $base['view'] . '/' . ( $base['order'] ?? $base['record'] ) . '/comments';
	}
}
