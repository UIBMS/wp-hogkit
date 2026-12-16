<?php
/**
 * Common administrative POST and body-nonce enforcement.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Admin;

final class PostRequest {
	public static function guard( bool $authorized, string $action ): void {
		if ( ! $authorized ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'wp-hogkit' ), '', array( 'response' => 403 ) );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action requires a POST request.', 'wp-hogkit' ), '', array( 'response' => 405 ) );
		}
		$nonce = sanitize_text_field( self::field( '_wpnonce' ) );
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			wp_die( esc_html__( 'The security token is invalid or expired.', 'wp-hogkit' ), '', array( 'response' => 403 ) );
		}
	}

	/** Call only after guard; callers enforce exact field-specific validation. */
	public static function field( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Guard runs first for mutations; exact validation at each consumer.
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : '';
	}
}
