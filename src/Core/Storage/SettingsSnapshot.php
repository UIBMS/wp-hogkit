<?php
/**
 * Validated immutable settings for the inactive foundation.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Storage;

final readonly class SettingsSnapshot {
	// Bound by exact integer representation in PHP and the admin JSON consumer.
	public const MAX_SAFE_BYTES = 9007199254740991;

	public function __construct(
		public int $cache_bytes,
		public int $diagnostics_bytes,
		public int $history_bytes,
	) {
		foreach ( array( $cache_bytes, $diagnostics_bytes, $history_bytes ) as $size ) {
			if ( $size < 0 || $size > self::MAX_SAFE_BYTES ) {
				throw new \InvalidArgumentException( 'invalid_storage_limit' );
			}
		}
	}

	/** @return array{cache_bytes:int,diagnostics_bytes:int,history_bytes:int,history_enabled:false,history_retention:string,history_on_full:string,history_sync:string,scheduled_sync:false} */
	public function storage(): array {
		return array(
			'cache_bytes'       => $this->cache_bytes,
			'diagnostics_bytes' => $this->diagnostics_bytes,
			'history_bytes'     => $this->history_bytes,
			'history_enabled'   => false,
			'history_retention' => 'forever',
			'history_on_full'   => 'stop',
			'history_sync'      => 'manual-and-scheduled',
			'scheduled_sync'    => false,
		);
	}

	/** @return array<string,true> No installed module supports persistence yet. */
	public function module_intent(): array {
		return array();
	}

	/** @return array{storage:array<string,mixed>,collection_enabled:false,modules:array<string,true>} */
	public function to_array(): array {
		return array(
			'storage'            => $this->storage(),
			'collection_enabled' => false,
			'modules'            => $this->module_intent(),
		);
	}
}
