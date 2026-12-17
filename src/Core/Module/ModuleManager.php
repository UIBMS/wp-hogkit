<?php
/**
 * Local intent transitions and request-local, dependency-ordered admin lifecycle.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

final class ModuleManager {
	/** @var array<string,ModuleStatus> */
	private array $status = array();
	/** @var list<array{id:string,label:string,module:string}> */
	private array $workspaces = array();
	/** @var list<array<string,string>> */
	private array $widgets = array();
	private bool $booted      = false;

	/**
	 * @param ModuleRegistry $registry   Immutable local registry.
	 * @param array<string,true> $enabled Committed local intent (only true flags).
	 * @param list<string> $configured Independently verified local readiness;
	 *                                 supplied by the core, never browser input.
	 */
	public function __construct(
		private readonly ModuleRegistry $registry,
		private readonly array $enabled = array(),
		private readonly array $configured = array(),
	) {
		foreach ( $enabled as $id => $flag ) {
			if ( ! is_string( $id ) || true !== $flag || ! $registry->find( $id )?->installed() ) {
				throw new \InvalidArgumentException( 'invalid_module_intent' );
			}
		}
		foreach ( array_keys( $enabled ) as $id ) {
			foreach ( $registry->require_descriptor( $id )->dependencies as $dependency ) {
				if ( ! isset( $enabled[ $dependency ] ) ) {
					throw new \InvalidArgumentException( 'inconsistent_module_dependencies' );
				}
			}
		}
		if ( ! array_is_list( $configured ) ) {
			throw new \InvalidArgumentException( 'invalid_module_configuration' );
		}
		foreach ( $configured as $id ) {
			if ( ! is_string( $id ) || ! $registry->find( $id )?->installed() ) {
				throw new \InvalidArgumentException( 'invalid_module_configuration' );
			}
		}
		if ( count( array_unique( $configured ) ) !== count( $configured ) ) {
			throw new \InvalidArgumentException( 'duplicate_module_configuration' );
		}
		foreach ( $registry->all() as $id => $descriptor ) {
			$this->status[ $id ] = ModuleStatus::initial( $descriptor, isset( $enabled[ $id ] ), in_array( $id, $configured, true ) );
		}
	}

	/**
	 * Pure local transition proposal. No module instantiation or database write.
	 * A future authenticated controller must atomically commit the verified
	 * snapshot before a new request boots it. Never implicitly enable or cascade.
	 *
	 * @return array<string,true>
	 */
	public function plan_transition( string $id, bool $enable ): array {
		$descriptor = $this->registry->find( $id );
		if ( ! $descriptor?->installed() ) {
			throw new \DomainException( 'module_not_installed' );
		}
		$next = $this->enabled;
		if ( $enable ) {
			foreach ( $descriptor->dependencies as $dependency ) {
				if ( ! isset( $next[ $dependency ] ) ) {
					throw new \DomainException( 'dependency_not_enabled' );
				}
			}
			$next[ $id ] = true;
		} else {
			foreach ( $this->registry->all() as $dependent ) {
				if ( isset( $next[ $dependent->id ] ) && in_array( $id, $dependent->dependencies, true ) ) {
					throw new \DomainException( 'enabled_dependent' );
				}
			}
			unset( $next[ $id ] );
		}
		ksort( $next, SORT_STRING );
		return $next;
	}

	/**
	 * Run once, only in the authorized HogKit admin workspace.
	 * Registration is staged locally, not arbitrary WordPress hook execution.
	 */
	public function boot_admin(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;
		foreach ( $this->registry->ordered_ids() as $id ) {
			if ( ! isset( $this->enabled[ $id ] ) ) {
				continue;
			}
			$descriptor = $this->registry->require_descriptor( $id );
			if ( ! $this->status[ $id ]->configured ) {
				$this->set_runtime( $id, AdminRuntime::Blocked, ModuleReason::ConfigurationIncomplete );
				continue;
			}
			foreach ( $descriptor->dependencies as $dependency ) {
				if ( AdminRuntime::Active !== $this->status[ $dependency ]->runtime ) {
					$this->set_runtime( $id, AdminRuntime::Blocked, ModuleReason::DependencyInactive );
					continue 2;
				}
			}
			try {
				$stage = new ModuleAdminRegistry( $descriptor );
				$this->registry->instantiate( $id )->register_admin( $stage );
				$published        = $stage->snapshot();
				$this->workspaces = array_merge( $this->workspaces, $published );
				$this->widgets = array_merge( $this->widgets, $stage->widgets() );
				$this->set_runtime( $id, AdminRuntime::Active, ModuleReason::Ready );
			} catch ( \Throwable $error ) {
				// Do not expose raw exception messages or partially registered workspaces.
				$this->set_runtime( $id, AdminRuntime::Faulted, ModuleReason::StartFailed );
			}
		}
	}

	private function set_runtime( string $id, AdminRuntime $state, ModuleReason $reason ): void {
		$this->status[ $id ] = $this->status[ $id ]->with_runtime( $state, $reason );
	}

	/** @return list<array<string,string>> */
	public function products(): array {
		return array_values( array_map( static fn( ModuleStatus $status ): array => $status->to_array(), $this->status ) );
	}

	/** @return list<array<string,string>> */
	public function widgets(): array {
		return $this->widgets;
	}

	public function enabled_count(): int {
		return count( $this->enabled );
	}

	/** @return list<array{id:string,label:string,module:string}> */
	public function workspaces(): array {
		return $this->workspaces;
	}
}
