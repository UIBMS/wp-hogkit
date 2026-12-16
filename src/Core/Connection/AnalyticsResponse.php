<?php
/**
 * Sanitized result of a bounded PostHog Web Analytics API request.
 *
 * @package WPHogKit
 */
declare(strict_types=1);

namespace WPHogKit\Core\Connection;

final readonly class AnalyticsResponse {
	/** @param array<string,mixed> $data */
	private function __construct(
		public bool $ok,
		public array $data,
		public string $error,
		public int $http_status,
	) {}

	/** @param array<string,mixed> $data */
	public static function success( array $data ): self {
		return new self( true, $data, '', 200 );
	}

	public static function failure( string $code, int $http_status = 0 ): self {
		return new self( false, array(), $code, $http_status );
	}
}
