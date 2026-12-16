<?php
/**
 * Immutable validated catalog with lazy bundled implementation factories.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

final class ModuleRegistry {
	/** @var array<string,ModuleDescriptor> */
	private array $descriptors = array();
	/** @var array<string,\Closure> */
	private array $factories;
	/** @var list<string> */
	private array $ordered = array();

	/**
	 * @param list<ModuleDescriptor> $descriptors Catalog in display order.
	 * @param array<string, \Closure> $factories Internal lazy factories, keyed by ID.
	 */
	public function __construct( array $descriptors, array $factories = array() ) {
		if ( ! array_is_list( $descriptors ) ) {
			throw new \InvalidArgumentException( 'invalid_module_catalog' );
		}
		$workspace_ids = array();
		foreach ( $descriptors as $descriptor ) {
			if ( ! $descriptor instanceof ModuleDescriptor || isset( $this->descriptors[ $descriptor->id ] ) ) {
				throw new \InvalidArgumentException( 'duplicate_or_invalid_module' );
			}
			$this->descriptors[ $descriptor->id ] = $descriptor;
			if ( $descriptor->installed() !== isset( $factories[ $descriptor->id ] ) ) {
				throw new \InvalidArgumentException( 'module_factory_mismatch' );
			}
			foreach ( $descriptor->workspaces as $id ) {
				if ( isset( $workspace_ids[ $id ] ) ) {
					throw new \InvalidArgumentException( 'duplicate_workspace' );
				}
				$workspace_ids[ $id ] = true;
			}
		}
		foreach ( $factories as $id => $factory ) {
			if ( ! isset( $this->descriptors[ $id ] ) || ! $factory instanceof \Closure ) {
				throw new \InvalidArgumentException( 'invalid_module_factory' );
			}
		}
		$this->factories = $factories;
		$visiting        = array();
		$visited         = array();
		foreach ( array_keys( $this->descriptors ) as $id ) {
			$this->visit( $id, $visiting, $visited );
		}
	}

	private function visit( string $id, array &$visiting, array &$visited ): void {
		if ( isset( $visited[ $id ] ) ) {
			return;
		}
		if ( isset( $visiting[ $id ] ) ) {
			throw new \InvalidArgumentException( 'module_dependency_cycle' );
		}
		if ( ! isset( $this->descriptors[ $id ] ) ) {
			throw new \InvalidArgumentException( 'unknown_module_dependency' );
		}
		$visiting[ $id ] = true;
		foreach ( $this->descriptors[ $id ]->dependencies as $dependency ) {
			$this->visit( $dependency, $visiting, $visited );
		}
		unset( $visiting[ $id ] );
		$visited[ $id ]  = true;
		$this->ordered[] = $id;
	}

	/** @return array<string,ModuleDescriptor> */
	public function all(): array {
		return $this->descriptors;
	}

	public function find( string $id ): ?ModuleDescriptor {
		return $this->descriptors[ $id ] ?? null;
	}

	/** Find an ID already validated by the registry. */
	public function require_descriptor( string $id ): ModuleDescriptor {
		return $this->find( $id ) ?? throw new \InvalidArgumentException( 'unknown_module' );
	}

	/** @return list<string> */
	public function ordered_ids(): array {
		return $this->ordered;
	}

	public function instantiate( string $id ): ModuleInterface {
		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new \InvalidArgumentException( 'module_not_installed' );
		}
		$module = ( $this->factories[ $id ] )();
		if ( ! $module instanceof ModuleInterface ) {
			throw new \UnexpectedValueException( 'invalid_module_implementation' );
		}
		return $module;
	}
}
