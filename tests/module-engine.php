<?php
/**
 * Standalone PHP contract tests. Not included in the distributable plugin.
 * Run: php tests/module-engine.php (PHP 8.3+; no WordPress or services needed).
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPHOGKIT_VERSION', '0.0.13' );
require_once dirname( __DIR__ ) . '/src/Bootstrap/Autoloader.php';
\WPHogKit\Bootstrap\Autoloader::register();

use WPHogKit\Core\Module\Catalog;
use WPHogKit\Core\Module\ModuleAdminRegistry;
use WPHogKit\Core\Module\ModuleDescriptor;
use WPHogKit\Core\Module\ModuleInterface;
use WPHogKit\Core\Module\ModuleManager;
use WPHogKit\Core\Module\ModuleRegistry;

// The catalog's only WordPress dependency is translation, stubbed for this test.
function __( string $label, string $domain ): string {
	return $label;
}

function check( bool $condition, string $label ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAIL: ' . $label );
	}
}

function rejects( Closure $operation, string $code ): void {
	try {
		$operation();
	} catch ( InvalidArgumentException | DomainException $error ) {
		check( $code === $error->getMessage(), $code . ': wrong error' );
		return;
	}
	throw new RuntimeException( 'FAIL: expected rejection ' . $code );
}

function descriptor( string $id, array $dependencies = array(), ?string $workspace = null ): ModuleDescriptor {
	return new ModuleDescriptor( $id, $id, 'Fixture only', 'fixture', '1.0.0', 1, $dependencies, array(), array(), array( $workspace ?? $id . '-workspace' ) );
}

function fixture( string $workspace, bool $fail = false ): ModuleInterface {
	return new class( $workspace, $fail ) implements ModuleInterface {
		public function __construct( private string $workspace, private bool $fail ) {}
		public function register_admin( ModuleAdminRegistry $registry ): void {
			$registry->add_workspace( $this->workspace, 'Fixture workspace' );
			if ( $this->fail ) {
				throw new RuntimeException( 'Never expose this exception detail' );
			}
		}
	};
}

$catalog = Catalog::registry();
check( array( 'web-analytics', 'heatmaps', 'session-replay', 'surveys' ) === array_keys( $catalog->all() ) && array( 'analytics', 'behavior', 'experience' ) === array_keys( Catalog::groups() ), 'WordPress-focused catalog contains exactly the agreed products' );
$planned = new ModuleManager( $catalog );
$planned->boot_admin();
$implemented = 0;
foreach ( $planned->products() as $product ) {
	if ( in_array( $product['id'], array( 'web-analytics', 'heatmaps' ), true ) ) {
		++$implemented;
		check( 'installed' === $product['implementation'] && 'disabled' === $product['intent'] && 'incomplete' === $product['configuration'] && 'off' === $product['collection'] && 'unknown' === $product['remote'] && 'unconfigured' === $product['reporting'] && 'inactive' === $product['adminRuntime'], 'Installed Web Analytics remains off by default' );
	} else {
		check( 'planned' === $product['implementation'] && 'disabled' === $product['intent'] && 'off' === $product['collection'] && 'unknown' === $product['remote'] && 'unconfigured' === $product['reporting'] && 'inactive' === $product['adminRuntime'], 'Planned products must remain inert' );
	}
	check( isset( Catalog::groups()[ $product['group'] ] ), 'Known group' );
}
check( 2 === $implemented && array() === $planned->workspaces() && 0 === $planned->enabled_count(), 'Implemented module remains disabled until selected' );
check( array( 'web-analytics' => true ) === $planned->plan_transition( 'web-analytics', true ), 'Installed module has an explicit local enable transition' );
$enabled_unconfigured = new ModuleManager( $catalog, array( 'web-analytics' => true ) );
$enabled_unconfigured->boot_admin();
$analytics_status = array_column( $enabled_unconfigured->products(), null, 'id' )['web-analytics'];
check( 'blocked' === $analytics_status['adminRuntime'] && 'configuration_incomplete' === $analytics_status['reason'] && array() === $enabled_unconfigured->workspaces(), 'Unconfigured module does not publish its workspace' );
rejects( fn() => $planned->plan_transition( 'unknown', true ), 'module_not_installed' );

$a = descriptor( 'alpha' );
$b = descriptor( 'beta', array( 'alpha' ) );
$c = descriptor( 'gamma', array( 'beta' ) );
$d = descriptor( 'delta' );
$events = array();
$factory = static function ( string $id, bool $fail = false ) use ( &$events ): Closure {
	return static function () use ( $id, $fail, &$events ): ModuleInterface {
		$events[] = $id;
		return fixture( $id . '-workspace', $fail );
	};
};
$factories = array( 'alpha' => $factory( 'alpha' ), 'beta' => $factory( 'beta' ), 'gamma' => $factory( 'gamma' ), 'delta' => $factory( 'delta' ) );
$registry = new ModuleRegistry( array( $c, $b, $d, $a ), $factories );
check( array() === $events, 'Catalog inspection does not instantiate modules' );
check( array( 'alpha', 'beta', 'gamma', 'delta' ) === $registry->ordered_ids(), 'Topological boot order' );
$manager = new ModuleManager( $registry );
rejects( fn() => $manager->plan_transition( 'beta', true ), 'dependency_not_enabled' );
rejects( fn() => $manager->plan_transition( 'gamma', true ), 'dependency_not_enabled' );
$alpha = $manager->plan_transition( 'alpha', true );
check( array( 'alpha' => true ) === $alpha && 0 === $manager->enabled_count(), 'Pure transition and immutable old intent' );
$alpha_manager = new ModuleManager( $registry, $alpha );
check( $alpha === $alpha_manager->plan_transition( 'alpha', true ), 'Idempotent enable' );
$both = $alpha_manager->plan_transition( 'beta', true );
$both_manager = new ModuleManager( $registry, $both );
rejects( fn() => $both_manager->plan_transition( 'alpha', false ), 'enabled_dependent' );
check( $alpha === $both_manager->plan_transition( 'beta', false ), 'Explicit disable only' );
check( array() === $alpha_manager->plan_transition( 'alpha', false ), 'Disable last module' );
check( array() === $manager->plan_transition( 'alpha', false ), 'Idempotent disable' );
rejects( fn() => new ModuleManager( $registry, array( 'alpha' => 'true' ) ), 'invalid_module_intent' );
rejects( fn() => new ModuleManager( $registry, array( 'gamma' => true ) ), 'inconsistent_module_dependencies' );
rejects( fn() => new ModuleManager( $registry, array(), array( 'unknown' ) ), 'invalid_module_configuration' );
rejects( fn() => new ModuleManager( $registry, array(), array( 'alpha', 'alpha' ) ), 'duplicate_module_configuration' );
rejects( fn() => new ModuleRegistry( array( 'non-list' => $a ), array( 'alpha' => $factories['alpha'] ) ), 'invalid_module_catalog' );
$manager->boot_admin();
$both_manager->boot_admin();
check( array() === $events && array() === $both_manager->workspaces(), 'Disabled or unconfigured modules are never instantiated' );

$all = array( 'alpha' => true, 'beta' => true, 'gamma' => true, 'delta' => true );
$ready = array_keys( $all );
$active = new ModuleManager( $registry, $all, $ready );
$active->boot_admin();
$active->boot_admin();
check( array( 'alpha', 'beta', 'gamma', 'delta' ) === $events, 'One boot per request, dependency order' );
check( 4 === count( $active->workspaces() ) && 4 === $active->enabled_count(), 'Workspaces published for each successful module' );
foreach ( $active->products() as $product ) {
	check( 'active' === $product['adminRuntime'] && 'off' === $product['collection'] && 'unknown' === $product['remote'] && 'unconfigured' === $product['reporting'], 'Admin readiness does not authorize data collection or reporting' );
}

$events = array();
$partial = new ModuleManager( $registry, $all, array( 'beta', 'gamma', 'delta' ) );
$partial->boot_admin();
check( array( 'delta' ) === $events, 'Incomplete dependencies block otherwise configured modules' );
$products = array_column( $partial->products(), null, 'id' );
check( 'configuration_incomplete' === $products['alpha']['reason'] && 'dependency_inactive' === $products['beta']['reason'] && 'blocked' === $products['gamma']['adminRuntime'], 'Safe block reasons' );

$events = array();
$factories['beta'] = $factory( 'beta', true );
$faulty = new ModuleManager( new ModuleRegistry( array( $c, $b, $d, $a ), $factories ), $all, $ready );
$faulty->boot_admin();
$faults = array_column( $faulty->products(), null, 'id' );
check( array( 'alpha', 'beta', 'delta' ) === $events, 'Fault blocks dependent but not independent module' );
check( 'faulted' === $faults['beta']['adminRuntime'] && 'module_start_failed' === $faults['beta']['reason'] && 'blocked' === $faults['gamma']['adminRuntime'], 'Redacted fault state' );
check( array( 'alpha-workspace', 'delta-workspace' ) === array_column( $faulty->workspaces(), 'id' ), 'No publication of partially registered workspace' );
check( ! str_contains( json_encode( $faulty->products() ), 'Never expose' ), 'No raw exception detail' );

rejects( fn() => new ModuleDescriptor( '../bad', 'Bad', 'Bad', 'fixture' ), 'invalid_module_metadata' );
rejects( fn() => new ModuleDescriptor( 'new-contract', 'New', 'New', 'fixture', '1.0.0', 2 ), 'unsupported_module_contract' );
rejects( fn() => new ModuleDescriptor( 'bad', 'Bad', 'Bad', 'fixture', null, 1, array( 'alpha' ) ), 'planned_module_has_runtime_metadata' );
rejects( fn() => new ModuleRegistry( array( $a, $a ), array( 'alpha' => $factories['alpha'] ) ), 'duplicate_or_invalid_module' );
rejects( fn() => new ModuleRegistry( array( $a ) ), 'module_factory_mismatch' );
rejects( fn() => new ModuleRegistry( array( $a ), array( 'alpha' => 'not-a-closure' ) ), 'invalid_module_factory' );
rejects( fn() => new ModuleRegistry( array( $b ), array( 'beta' => $factories['beta'] ) ), 'unknown_module_dependency' );
rejects( fn() => new ModuleRegistry( array( descriptor( 'alpha', array( 'beta' ) ), $b ), array_intersect_key( $factories, array( 'alpha' => true, 'beta' => true ) ) ), 'module_dependency_cycle' );
rejects( fn() => new ModuleRegistry( array( descriptor( 'alpha', array( 'alpha' ) ) ), array( 'alpha' => $factories['alpha'] ) ), 'module_dependency_cycle' );
rejects( fn() => new ModuleRegistry( array( $a, descriptor( 'delta', array(), 'alpha-workspace' ) ), array( 'alpha' => $factories['alpha'], 'delta' => $factories['delta'] ) ), 'duplicate_workspace' );
$bad_workspace = new ModuleManager( new ModuleRegistry( array( $a ), array( 'alpha' => fn() => fixture( 'unlisted-workspace' ) ) ), $alpha, array( 'alpha' ) );
$bad_workspace->boot_admin();
check( 'faulted' === $bad_workspace->products()[0]['adminRuntime'] && array() === $bad_workspace->workspaces(), 'Undeclared workspace fails closed' );
$bad_factory = new ModuleManager( new ModuleRegistry( array( $a ), array( 'alpha' => fn() => new stdClass() ) ), $alpha, array( 'alpha' ) );
$bad_factory->boot_admin();
check( 'faulted' === $bad_factory->products()[0]['adminRuntime'], 'Wrong factory type fails closed' );

echo "PASS: catalog, metadata, contracts, dependency graph, pure transitions, lazy boot, independent states, fault containment, workspace validation.\n";
