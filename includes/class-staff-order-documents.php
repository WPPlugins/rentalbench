<?php
/**
 * Order document preview, finalization, and sharing in WordPress admin.
 *
 * @package RentalBench
 */

namespace RentalBench\WordPress;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Staff_Order_Documents {
	public static function show( array $location, array $order, string $id, Api $api, string $token, Credential_Store $credentials ): void {
		$base = [ 'view' => 'orders', 'location' => $location['id'], 'order' => $order['id'] ];
		?>
		<p><a href="<?php echo esc_url( Staff::url( $base ) ); ?>"><?php esc_html_e( 'Back to order', 'rentalbench' ); ?></a></p>
		<?php
		$document = $api->staff( 'GET', self::path( $location['id'], $order['id'], $id ), [], $token );
		if ( is_wp_error( $document ) ) {
			( new Staff_Screen() )->notice( $document->get_error_message() );
			return;
		}

		$slot = 'document_share:' . $id;
		$link = self::share_url( $credentials->read( $slot ) );
		$credentials->forget( $slot );
		$fields = [ 'location' => $location['id'], 'order' => $order['id'], 'entry' => $id ];
		$can_edit = 'active' === ( $order['recording_status'] ?? 'active' ) && 'voided' !== $document['status'];
		$awaiting_signature = ! empty( $document['signable'] ) && empty( $document['signed'] );
		?>
		<h2><?php echo esc_html( $document['title'] ); ?></h2>
		<p><?php echo esc_html( self::status( $document ) ); ?></p>
		<?php if ( '' !== $link ) : ?>
			<p>
				<label for="rb-document-link"><?php esc_html_e( 'Secure document link', 'rentalbench' ); ?></label><br>
				<input id="rb-document-link" class="large-text" type="url" readonly value="<?php echo esc_attr( $link ); ?>">
			</p>
		<?php endif; ?>
		<?php Staff::form_open( 'order_document', $fields + [ 'operation' => 'pdf' ], true ); ?>
		<p><button class="button" type="submit"><?php echo esc_html( empty( $document['pdf_attached'] ) ? __( 'Open PDF preview in a new tab', 'rentalbench' ) : __( 'Open stored PDF in a new tab', 'rentalbench' ) ); ?></button></p>
		</form>

		<?php if ( $can_edit && ! empty( $document['can_generate_pdf'] ) && empty( $document['pdf_attached'] ) ) : ?>
			<?php Staff::form_open( 'order_document', $fields + [ 'operation' => 'finalize' ] ); ?>
			<p><button class="button" type="submit"><?php esc_html_e( 'Finalize PDF', 'rentalbench' ); ?></button></p>
			</form>
		<?php endif; ?>
		<?php if ( $can_edit ) : ?>
			<h3><?php echo esc_html( $awaiting_signature ? __( 'Request signature', 'rentalbench' ) : __( 'Share document', 'rentalbench' ) ); ?></h3>
			<?php Staff::form_open( 'order_document', $fields + [ 'operation' => 'share' ] ); ?>
			<p>
				<label for="rb-document-recipient"><?php esc_html_e( 'Recipient email', 'rentalbench' ); ?></label><br>
				<input id="rb-document-recipient" name="recipient" class="regular-text" type="email" value="<?php echo esc_attr( $document['order']['customer_email'] ?? '' ); ?>">
			</p>
			<p class="description"><?php esc_html_e( 'RentalBench emails the secure link when a recipient is available. You can also copy the link after sharing.', 'rentalbench' ); ?></p>
			<?php submit_button( $awaiting_signature ? __( 'Request signature', 'rentalbench' ) : __( 'Share document', 'rentalbench' ) ); ?>
			</form>
		<?php endif; ?>
		<?php
	}

	public static function listing( array $base, array $documents ): void {
		?>
		<h3><?php esc_html_e( 'Order documents', 'rentalbench' ); ?></h3>
		<?php if ( ! $documents ) : ?>
			<p><?php esc_html_e( 'No documents are available for this order.', 'rentalbench' ); ?></p>
		<?php else : ?>
			<?php self::links( $base, $documents ); ?>
		<?php endif; ?>
		<?php
	}

	public static function links( array $base, array $documents ): void {
		?>
		<ul class="ul-disc">
			<?php foreach ( $documents as $document ) : ?>
				<li>
					<a href="<?php echo esc_url( Staff::url( $base + [ 'step' => 'document', 'entry' => $document['id'] ] ) ); ?>"><?php echo esc_html( $document['title'] ); ?></a>
					<?php echo esc_html( ' · ' . self::status( $document ) ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	private static function status( array $document ): string {
		if ( ! empty( $document['signed'] ) ) {
			return __( 'Signed', 'rentalbench' );
		}
		if ( ! empty( $document['finalized'] ) ) {
			return __( 'Finalized', 'rentalbench' );
		}
		$states = [
			'draft'  => __( 'Draft', 'rentalbench' ),
			'ready'  => __( 'Ready', 'rentalbench' ),
			'shared' => __( 'Shared', 'rentalbench' ),
			'voided' => __( 'Voided', 'rentalbench' ),
		];
		return $states[ $document['status'] ] ?? $document['status'];
	}

	private static function path( string $location, string $order, string $document ): string {
		return '/locations/' . $location . '/orders/' . $order . '/documents/' . $document;
	}

	private static function share_url( string $token ): string {
		return preg_match( '/\A[A-Za-z0-9_-]{43}\z/', $token ) ? Api::origin() . '/documents/' . $token : '';
	}

	public static function submit( Api $api, string $token, array $input, Credential_Store $credentials ): array {
		$location  = Staff::uuid( $input['location'] ?? null );
		$order     = Staff::uuid( $input['order'] ?? null );
		$document  = Staff::uuid( $input['entry'] ?? null );
		$operation = Staff::field( $input, 'operation' );
		$base      = [ 'view' => 'orders', 'location' => $location, 'order' => $order, 'step' => 'document', 'entry' => $document ];
		if ( '' === $token || '' === $location || '' === $order || '' === $document ) {
			return [ __( 'Open the order document at an assigned location and try again.', 'rentalbench' ), $base ];
		}

		$path = self::path( $location, $order, $document );
		if ( 'pdf' === $operation ) {
			return [ self::pdf( $api, $path, $token ), $base ];
		}
		if ( 'finalize' === $operation ) {
			$result = $api->staff( 'POST', $path . '/pdf', [ 'preserve_existing_pdf' => true ], $token, 40 );
			return [ is_wp_error( $result ) ? $result : __( 'PDF finalized.', 'rentalbench' ), $base ];
		}
		$recipient = Staff::field( $input, 'recipient' );
		if ( 'share' !== $operation || ( '' !== $recipient && ! is_email( $recipient ) ) ) {
			return [ __( 'Enter a valid recipient email address to share the document.', 'rentalbench' ), $base ];
		}
		$result = $api->staff( 'POST', $path . '/sharing', [ 'order_document_sharing' => [ 'recipient_email' => $recipient ] ], $token );
		if ( is_wp_error( $result ) ) {
			if ( 'rentalbench_unavailable' === $result->get_error_code() ) {
				return [ __( 'WordPress could not confirm sharing. Check the document before sharing it again.', 'rentalbench' ), $base ];
			}
			return [ $result, $base ];
		}
		$share = $result['token'] ?? '';
		if ( ! is_string( $share ) || '' === self::share_url( $share ) || ! $credentials->write( 'document_share:' . $document, $share, MINUTE_IN_SECONDS ) ) {
			return [ __( 'Document shared. WordPress could not display the link.', 'rentalbench' ), $base ];
		}
		return [ __( 'Document shared.', 'rentalbench' ), $base ];
	}

	private static function pdf( Api $api, string $path, string $token ): WP_Error {
		$result = $api->staff_pdf( $path . '/pdf', $token );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$bytes = base64_decode( $result['pdf'] ?? '', true );
		if ( ! is_string( $bytes ) || '' === $bytes ) {
			return new WP_Error( 'rentalbench_pdf_invalid', __( 'RentalBench could not open this PDF.', 'rentalbench' ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="rentalbench-order-document.pdf"' );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Emit PDF bytes validated by Api::staff_pdf(), with an explicit PDF content type.
		echo $bytes;
		exit;
	}
}
