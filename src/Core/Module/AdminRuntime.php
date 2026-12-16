<?php
/**
 * Local admin registration lifecycle. Not a collection or remote state.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Module;

enum AdminRuntime: string {
	case Inactive = 'inactive';
	case Active   = 'active';
	case Blocked  = 'blocked';
	case Faulted  = 'faulted';
}
