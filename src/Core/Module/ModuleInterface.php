<?php
/**
 * Internal contract v1. Trusted bundled PHP only; no external module discovery.
 *
 * @package WPHogKit
 */

namespace WPHogKit\Core\Module;

defined( 'ABSPATH' ) || exit;

interface ModuleInterface {
	/**
	 * Declare local admin workspaces. No hooks, network, jobs, data writes,
	 * credentials, tracking, reporting or remote provisioning in this method.
	 *
	 * @param ModuleAdminRegistry $registry Request-local staging registry.
	 */
	public function register_admin( ModuleAdminRegistry $registry ): void;
}
