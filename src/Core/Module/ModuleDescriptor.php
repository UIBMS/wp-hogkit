<?php
/**
 * Validated metadata for planned products and installed module contracts.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

final readonly class ModuleDescriptor {
	public const CONTRACT = 1;

	/**
	 * @param list<string> $dependencies Hard dependencies.
	 * @param list<string> $operations Allowlisted operation IDs.
	 * @param list<string> $collection_categories Declared collection categories.
	 * @param list<string> $workspaces Declared admin workspace IDs.
	 */
	public function __construct(
		public string $id,
		public string $name,
		public string $description,
		public string $group,
		public ?string $version = null,
		public int $contract = self::CONTRACT,
		public array $dependencies = array(),
		public array $operations = array(),
		public array $collection_categories = array(),
		public array $workspaces = array(),
	) {
		if ( ! self::valid_id( $id ) || ! self::valid_id( $group ) || '' === trim( $name ) || '' === trim( $description ) ) {
			throw new \InvalidArgumentException( 'invalid_module_metadata' );
		}
		if ( self::CONTRACT !== $contract || ( null !== $version && ! preg_match( '/^\d+\.\d+\.\d+$/D', $version ) ) ) {
			throw new \InvalidArgumentException( 'unsupported_module_contract' );
		}
		foreach ( array( $dependencies, $operations, $collection_categories, $workspaces ) as $ids ) {
			if ( ! array_is_list( $ids ) || count( $ids ) > 64 ) {
				throw new \InvalidArgumentException( 'invalid_module_metadata' );
			}
			foreach ( $ids as $item ) {
				if ( ! is_string( $item ) || ! self::valid_id( $item ) ) {
					throw new \InvalidArgumentException( 'invalid_module_identifier' );
				}
			}
			if ( count( array_unique( $ids ) ) !== count( $ids ) ) {
				throw new \InvalidArgumentException( 'duplicate_module_identifier' );
			}
		}
		if ( null === $version && ( $dependencies || $operations || $collection_categories || $workspaces ) ) {
			throw new \InvalidArgumentException( 'planned_module_has_runtime_metadata' );
		}
	}

	public static function valid_id( string $id ): bool {
		return strlen( $id ) <= 80 && 1 === preg_match( '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $id );
	}

	public function installed(): bool {
		return null !== $this->version;
	}
}
