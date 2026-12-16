<?php
/**
 * Request-local immutable status; only explicit safe fields are serialized.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

final readonly class ModuleStatus {
	public function __construct(
		public ModuleDescriptor $descriptor,
		public bool $enabled,
		public bool $configured,
		public AdminRuntime $runtime,
		public ModuleReason $reason,
	) {}

	public static function initial( ModuleDescriptor $descriptor, bool $enabled, bool $configured ): self {
		$reason = ! $descriptor->installed() ? ModuleReason::Planned : ( $enabled ? ModuleReason::NotStarted : ModuleReason::Disabled );
		return new self( $descriptor, $enabled, $configured, AdminRuntime::Inactive, $reason );
	}

	public function with_runtime( AdminRuntime $runtime, ModuleReason $reason ): self {
		return new self( $this->descriptor, $this->enabled, $this->configured, $runtime, $reason );
	}

	/** @return array<string,string> */
	public function to_array(): array {
		return array(
			'id'             => $this->descriptor->id,
			'name'           => $this->descriptor->name,
			'description'    => $this->descriptor->description,
			'group'          => $this->descriptor->group,
			'implementation' => $this->descriptor->installed() ? 'installed' : 'planned',
			'intent'         => $this->enabled ? 'enabled' : 'disabled',
			'configuration'  => $this->configured ? 'configured' : 'incomplete',
			'remote'         => 'unknown',
			'collection'     => 'off',
			'reporting'      => 'unconfigured',
			'adminRuntime'   => $this->runtime->value,
			'reason'         => $this->reason->value,
		);
	}
}
