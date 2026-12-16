<?php
/**
 * Sanitized result of a bounded read-only PostHog query.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

final readonly class QueryResponse {
	/** @param list<list<mixed>> $rows */
	private function __construct(
		public bool $ok,
		public array $rows,
		public string $error,
	) {}

	/** @param list<list<mixed>> $rows */
	public static function success( array $rows ): self {
		return new self( true, $rows, '' );
	}

	public static function failure( string $code ): self {
		return new self( false, array(), $code );
	}
}
