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
		public int $http_status,
	) {}

	/** @param list<list<mixed>> $rows */
	public static function success( array $rows ): self {
		return new self( true, $rows, '', 200 );
	}

	public static function failure( string $code, int $http_status = 0 ): self {
		return new self( false, array(), $code, $http_status );
	}
}
