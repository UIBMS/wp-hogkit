<?php
/**
 * Fixed, non-sensitive local module status reasons.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

enum ModuleReason: string {
	case Planned                 = 'planned';
	case Disabled                = 'disabled';
	case NotStarted              = 'not_started';
	case ConfigurationIncomplete = 'configuration_incomplete';
	case DependencyInactive      = 'dependency_inactive';
	case Ready                   = 'ready';
	case StartFailed             = 'module_start_failed';
}
