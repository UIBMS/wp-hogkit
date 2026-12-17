<?php
/**
 * Standalone PHP settings, lifecycle, permission and safe payload tests.
 * WordPress functions below are isolated stubs, not a substitute for WP smoke.
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/src/Bootstrap/Autoloader.php';
\WPHogKit\Bootstrap\Autoloader::register();
define( 'WPHOGKIT_VERSION', '0.0.20' );
define( 'WPHOGKIT_FILE', dirname( __DIR__ ) . '/wp-hogkit.php' );

use WPHogKit\Admin\DashboardConfig;
use WPHogKit\Admin\Navigation;
use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Identifiers;
use WPHogKit\Core\Storage\Lifecycle;
use WPHogKit\Core\Storage\Preferences;
use WPHogKit\Core\Storage\Settings;

$options = array();
$writes = array();
$users = array();
$allowed = array();
$role = new WP_Role();
$current_id = 12;
$fail_write = false;

class WP_Role {
	public array $caps = array();
	public function has_cap( string $cap ): bool { return isset( $this->caps[ $cap ] ); }
	public function add_cap( string $cap ): void { $this->caps[ $cap ] = true; }
}
function get_role( string $name ): ?WP_Role { global $role; return 'administrator' === $name ? $role : null; }
function get_option( string $key, mixed $default = false ): mixed { global $options; return array_key_exists( $key, $options ) ? $options[ $key ] : $default; }
function add_option( string $key, mixed $value, string $deprecated = '', bool $autoload = false ): bool {
	global $options, $writes, $fail_write;
	if ( $fail_write || array_key_exists( $key, $options ) ) { return false; }
	$options[ $key ] = $value; $writes[] = array( 'add', $key, $autoload ); return true;
}
function update_option( string $key, mixed $value, bool $autoload = false ): bool {
	global $options, $writes, $fail_write;
	if ( $fail_write ) { return false; }
	$options[ $key ] = $value; $writes[] = array( 'update', $key, $autoload ); return true;
}
function current_user_can( string $cap ): bool { global $allowed; return in_array( $cap, $allowed, true ); }
function get_current_user_id(): int { global $current_id; return $current_id; }
function get_current_network_id(): int { return 1; }
function get_current_blog_id(): int { return 1; }
function get_user_meta( int $id, string $key, bool $single ): mixed { global $users; return $users[ $id ][ $key ] ?? ''; }
function update_user_meta( int $id, string $key, mixed $value ): int|false { global $users, $fail_write; if ( $fail_write ) { return false; } $users[ $id ][ $key ] = $value; return 1; }
function __( string $label, string $domain ): string { return $label; }
function add_query_arg( array|string $args, string $value, ?string $url = null ): string {
	return is_array( $args ) ? $value . '?' . http_build_query( $args ) : $url . '?' . http_build_query( array( $args => $value ) );
}
function plugins_url( string $path, string $plugin ): string { return 'https://test.invalid/wp-content/plugins/wp-hogkit/' . $path; }
function admin_url( string $path ): string { return 'https://test.invalid/wp-admin/' . $path; }
function esc_url_raw( string $url ): string { return $url; }
function is_ssl(): bool { return true; }
function home_url(): string { return 'https://fixture.invalid'; }
function wp_parse_url( string $url, int $component ): mixed { return parse_url( $url, $component ); }
function wp_create_nonce( string $action ): string { return 'fixture-' . $action; }

function check( bool $condition, string $label ): void {
	if ( ! $condition ) { throw new RuntimeException( 'FAIL: ' . $label ); }
}
function rejects( Closure $operation, string $code ): void {
	try { $operation(); } catch ( InvalidArgumentException | RuntimeException $error ) {
		check( $code === $error->getMessage(), $code . ': wrong error (' . $error->getMessage() . ')' );
		return;
	}
	throw new RuntimeException( 'FAIL: expected rejection ' . $code );
}

$option = Identifiers::SETTINGS_OPTION;
$marker = Identifiers::SCHEMA_OPTION;
$default = Settings::defaults();
check( ! Settings::is_ready() && array() === $writes, 'Missing settings reads do not repair' );
Lifecycle::activate();
check( $default === $options[ $option ] && 3 === $options[ $marker ], 'Fresh activation defaults and schema' );
check( array( array( 'add', $option, false ), array( 'add', $marker, false ) ) === $writes, 'Non-autoload native options only' );
check( array_keys( $role->caps ) === Identifiers::CAPABILITIES, 'Central capabilities granted' );
$writes = array();
Lifecycle::activate();
check( array() === $writes, 'Activation idempotent and non-destructive' );

$changed = $default;
$changed['storage']['cache_bytes'] = 3000000;
$changed['storage']['history_bytes'] = 0;
$changed['storage'] = array_reverse( $changed['storage'], true );
$options = array( $marker => '1', $option => $changed, 'unrelated' => 'keep' );
$users[12][Identifiers::preference_key()] = array( 'appearance' => 'dark' );
$allowed = array( 'manage_options', Identifiers::VIEW_DASHBOARD );
rejects( fn() => Lifecycle::upgrade(), 'upgrade_not_authorized' );
check( array() === $writes && '1' === $options[ $marker ], 'No unauthorized upgrade' );
$allowed[] = Identifiers::MANAGE_SETTINGS;
Lifecycle::upgrade();
check( 3 === $options[ $marker ] && $changed === $options[ $option ] && 'keep' === $options['unrelated'], 'Legacy upgrade marker only, exact data preserved' );
check( array( array( 'update', $marker, false ) ) === $writes, 'No settings rewrite on upgrade' );
check( 3000000 === Settings::read()->cache_bytes && 0 === Settings::read()->history_bytes, 'Configured sizes accepted independently of array order' );
check( 'dark' === Preferences::appearance( 12 ), 'Preference retained' );
$writes = array();
Lifecycle::upgrade();
check( array() === $writes, 'Repeat migration is a no-op' );
$options[$marker] = '2';
Lifecycle::upgrade();
check( 3 === $options[$marker] && $changed === $options[$option], 'v2 to v3 marker-only upgrade' );
$writes = array();


$missing = array( 'storage' => array( 'cache_bytes' => 42 ) );
check( 42 === Settings::validate( $missing )->cache_bytes && 1000000 === Settings::validate( $missing )->diagnostics_bytes, 'Known missing fields use safe read defaults' );
foreach ( array( -1, '12', 1.5, true, null, PHP_INT_MAX ) as $bad ) {
	if ( PHP_INT_MAX <= \WPHogKit\Core\Storage\SettingsSnapshot::MAX_SAFE_BYTES && PHP_INT_MAX === $bad ) { continue; }
	$record = $default;
	$record['storage']['cache_bytes'] = $bad;
	rejects( fn() => Settings::validate( $record ), 'invalid_storage_limit' );
}
foreach ( array( 'history_enabled' => true, 'scheduled_sync' => true, 'history_retention' => 'other', 'history_on_full' => 'delete' ) as $key => $value ) {
	$record = $default;
	$record['storage'][ $key ] = $value;
	rejects( fn() => Settings::validate( $record ), 'unsupported_storage_policy' );
}
foreach ( array( 'collection_enabled' => true, 'modules' => array( 'web-analytics' => true ) ) as $key => $value ) {
	$record = $default; $record[ $key ] = $value;
	rejects( fn() => Settings::validate( $record ), 'inactive_foundation_required' );
}
rejects( fn() => Settings::validate( array( 'storage' => array(), 'secret' => 'not-a-settings-field' ) ), 'unknown_settings_field' );
rejects( fn() => Settings::validate( array( 'storage' => array( 'unknown' => 1 ) ) ), 'unknown_settings_field' );
rejects( fn() => Settings::validate( null ), 'invalid_settings_record' );

$options = array( $marker => 99, $option => $changed );
rejects( fn() => Lifecycle::upgrade(), 'unsupported_local_schema' );
rejects( fn() => Lifecycle::activate(), 'unsupported_local_schema' );
check( 99 === $options[$marker] && $changed === $options[$option] && array() === $writes, 'Unknown schema not modified' );
$options = array( $marker => 1, $option => array( 'storage' => array( 'cache_bytes' => -5 ) ) );
rejects( fn() => Lifecycle::upgrade(), 'invalid_storage_limit' );
check( 1 === $options[$marker] && array() === $writes, 'Corrupted predecessor not migrated' );
$options = array( $marker => 1, $option => $changed );
$fail_write = true;
rejects( fn() => Lifecycle::upgrade(), 'unsupported_local_schema' );
check( 1 === $options[$marker], 'Failed marker write verified' );
$fail_write = false;
$options = array( $marker => 2 );
rejects( fn() => Lifecycle::activate(), 'missing_local_settings' );
check( ! isset( $options[$option] ), 'Do not silently reinitialize missing settings for installed schema' );
$options = array( $option => $changed );
rejects( fn() => Lifecycle::upgrade(), 'missing_local_schema' );
Lifecycle::activate();
check( 3 === $options[$marker] && $changed === $options[$option], 'Explicit activation repairs partial missing marker only' );

$settings = Settings::read();
$allowed = array();
check( ! PermissionPolicy::can_view_dashboard() && array() === Navigation::views(), 'No dashboard for anonymous/ordinary roles' );
rejects( fn() => DashboardConfig::build( $settings, 'settings' ), 'dashboard_not_authorized' );
$allowed = array( 'manage_options', Identifiers::VIEW_DASHBOARD );
$config = DashboardConfig::build( $settings, 'settings' );
check( 'overview' === $config['view'] && ! isset( $config['storage'] ) && ! isset( $config['links']['settings'] ) && ! isset( $config['links']['diagnostics'] ), 'View-only payload does not leak settings' );
check( isset( $config['appearanceAction']['nonce'] ) && 4 === count( $config['products'] ), 'Own preference and safe catalog available' );
$allowed[] = Identifiers::VIEW_DIAGNOSTICS;
check( 'diagnostics' === Navigation::resolve( 'diagnostics' ) && 'overview' === Navigation::resolve( 'settings' ), 'Independent diagnostics grant' );
$allowed[] = Identifiers::MANAGE_SETTINGS;
$config = DashboardConfig::build( $settings, 'settings' );
check( in_array( 'analytics', Navigation::views(), true ), 'Manager receives analytics navigation' );
check( 3000000 === $config['storage']['cache_bytes'] && isset( $config['links']['settings'] ), 'Authorized settings shows saved limit' );
$overview = DashboardConfig::build( $settings, 'overview' );
check( ! isset( $overview['storage'] ), 'Even manager receives storage only on settings screen' );
check( 'https://test.invalid/wp-content/plugins/wp-hogkit/assets/admin/world-countries.json?ver=0.0.20' === $overview['analytics']['worldMapUrl'], 'Versioned local world map URL' );
check( ! Preferences::save_appearance( 12, 'invalid' ) && Preferences::save_appearance( 12, 'light' ) && 'light' === Preferences::appearance( 12 ), 'Preference validation and persistence' );
check( Preferences::remember( 12, 'analytics' ) && Preferences::save_dashboard( 12, 'overview', array( 'web-analytics:traffic' ) ), 'Dashboard preferences saved' );
check( 'light' === Preferences::appearance( 12 ) && 'analytics' === Preferences::dashboard( 12 )['last'], 'Independent preference fields retained' );
check( ! Preferences::save_dashboard( 12, 'auto', array( array() ) ) && ! Preferences::save_dashboard( 12, 'auto', array( 'invalid' ) ), 'Invalid widget IDs rejected' );
echo "PASS: settings validation, no destructive defaults, known schema upgrade, failure handling, scoped permissions and safe payload.\n";
