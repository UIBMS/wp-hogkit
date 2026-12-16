<?php
/**
 * Isolated staging registry; a failed registration is never published.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

final class ModuleAdminRegistry {
	/** @var array<string,array{id:string,label:string,module:string}> */
	private array $workspaces = array();

	public function __construct( private readonly ModuleDescriptor $descriptor ) {}

	public function add_workspace( string $id, string $label ): void {
		if ( ! in_array( $id, $this->descriptor->workspaces, true ) || isset( $this->workspaces[ $id ] ) || '' === trim( $label ) ) {
			throw new \InvalidArgumentException( 'invalid_workspace_registration' );
		}
		$this->workspaces[ $id ] = array(
			'id'     => $id,
			'label'  => $label,
			'module' => $this->descriptor->id,
		);
	}

	/** @return list<array{id:string,label:string,module:string}> */
	public function snapshot(): array {
		if ( count( $this->workspaces ) !== count( $this->descriptor->workspaces ) ) {
			throw new \RuntimeException( 'incomplete_workspace_registration' );
		}
		return array_values( $this->workspaces );
	}
}
