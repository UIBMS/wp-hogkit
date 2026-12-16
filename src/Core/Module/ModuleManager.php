<?php
/**
 * Local intent transitions and request-local, dependency-ordered admin lifecycle.
 *
 * @package WPHogKit
 */

namespace WPHogKit\Core\Module;

defined( 'ABSPATH' ) || exit;

final class ModuleManager {
	private array $status = array();
	private array $workspaces = array();
	private bool $booted = false;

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
			foreach ( $registry->find( $id )->dependencies as $dependency ) {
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
		foreach ( $registry->all() as $id => $descriptor ) {
			$this->status[ $id ] = $this->initial_status( $descriptor );
		}
	}

	private function initial_status( ModuleDescriptor $descriptor ): array {
		$id = $descriptor->id;
		return array(
			'id'             => $id,
			'name'           => $descriptor->name,
			'description'    => $descriptor->description,
			'group'          => $descriptor->group,
			'implementation' => $descriptor->installed() ? 'installed' : 'planned',
			'intent'         => isset( $this->enabled[ $id ] ) ? 'enabled' : 'disabled',
			'configuration' => in_array( $id, $this->configured, true ) ? 'configured' : 'incomplete',
			'remote'        => 'unknown',
			'collection'    => 'off',
			'reporting'     => 'unconfigured',
			'adminRuntime'  => 'inactive',
			'reason'        => ! $descriptor->installed() ? 'planned' : ( isset( $this->enabled[ $id ] ) ? 'not_started' : 'disabled' ),
		);
	}

	/**
	 * Pure local transition proposal. No module instantiation or database write.
	 * A future authenticated controller must atomically commit the verified
	 * snapshot before a new request boots it. Never implicitly enable or cascade.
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
			$descriptor = $this->registry->find( $id );
			if ( 'configured' !== $this->status[ $id ]['configuration'] ) {
				$this->set_runtime( $id, 'blocked', 'configuration_incomplete' );
				continue;
			}
			foreach ( $descriptor->dependencies as $dependency ) {
				if ( 'active' !== $this->status[ $dependency ]['adminRuntime'] ) {
					$this->set_runtime( $id, 'blocked', 'dependency_inactive' );
					continue 2;
				}
			}
			try {
				$stage = new ModuleAdminRegistry( $descriptor );
				$this->registry->instantiate( $id )->register_admin( $stage );
				$published = $stage->snapshot();
				$this->workspaces = array_merge( $this->workspaces, $published );
				$this->set_runtime( $id, 'active', 'ready' );
			} catch ( \Throwable $error ) {
				// Do not expose raw exception messages or partially registered workspaces.
				$this->set_runtime( $id, 'faulted', 'module_start_failed' );
			}
		}
	}

	private function set_runtime( string $id, string $state, string $reason ): void {
		$this->status[ $id ]['adminRuntime'] = $state;
		$this->status[ $id ]['reason'] = $reason;
	}

	public function products(): array {
		return array_values( $this->status );
	}

	public function enabled_count(): int {
		return count( $this->enabled );
	}

	public function workspaces(): array {
		return $this->workspaces;
	}
}
