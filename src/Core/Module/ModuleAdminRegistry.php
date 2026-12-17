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
	/** @var array<string,array<string,string>> */
	private array $widgets = array();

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

	/** Widgets are module-owned, declarative, and published only after successful module boot. */
	public function add_widget( string $id, string $label, string $workspace, string $kind ): void {
		if ( ! ModuleDescriptor::valid_id( $id ) || isset( $this->widgets[ $id ] ) || count( $this->widgets ) >= 16 || '' === trim( $label ) || ! in_array( $workspace, $this->descriptor->workspaces, true ) || ! ModuleDescriptor::valid_id( $kind ) ) {
			throw new \InvalidArgumentException( 'invalid_widget_registration' );
		}
		$this->widgets[ $id ] = array( 'id' => $this->descriptor->id . ':' . $id, 'label' => $label, 'module' => $this->descriptor->id, 'workspace' => $workspace, 'kind' => $kind );
	}

	/** @return list<array<string,string>> */
	public function widgets(): array {
		return array_values( $this->widgets );
	}

	/** @return list<array{id:string,label:string,module:string}> */
	public function snapshot(): array {
		if ( count( $this->workspaces ) !== count( $this->descriptor->workspaces ) ) {
			throw new \RuntimeException( 'incomplete_workspace_registration' );
		}
		return array_values( $this->workspaces );
	}
}
