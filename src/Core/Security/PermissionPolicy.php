<?php
/**
 * Single authorization policy for the local administration boundary.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Core\Security;

use WPHogKit\Core\Storage\Identifiers;

final class PermissionPolicy {
	public static function can_view_dashboard(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( Identifiers::VIEW_DASHBOARD );
	}

	public static function can_manage_settings(): bool {
		return self::can_view_dashboard() && current_user_can( Identifiers::MANAGE_SETTINGS );
	}

	public static function can_view_diagnostics(): bool {
		return self::can_view_dashboard() && current_user_can( Identifiers::VIEW_DIAGNOSTICS );
	}

	public static function can_edit_appearance(): bool {
		return self::can_view_dashboard() && get_current_user_id() > 0;
	}
}
