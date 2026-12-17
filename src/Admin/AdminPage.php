<?php
/**
 * Native admin menu, page-scoped assets and minimal render mount.
 *
 * @package WPHogKit
 */

declare(strict_types=1);

namespace WPHogKit\Admin;

use WPHogKit\Core\Security\PermissionPolicy;
use WPHogKit\Core\Storage\Identifiers;
use WPHogKit\Core\Storage\Lifecycle;
use WPHogKit\Core\Storage\Settings;
use WPHogKit\Core\Storage\SettingsSnapshot;

final class AdminPage {
	private string $hook                = '';
	private ?SettingsSnapshot $settings = null;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function menu(): void {
		if ( ! PermissionPolicy::can_view_dashboard() ) {
			return;
		}
		$this->hook = (string) add_menu_page(
			__( 'WP HogKit', 'wp-hogkit' ),
			__( 'HogKit', 'wp-hogkit' ),
			Identifiers::VIEW_DASHBOARD,
			'wp-hogkit',
			array( $this, 'render' ),
			'dashicons-chart-area'
		);
		if ( '' !== $this->hook ) {
			add_action( 'load-' . $this->hook, array( $this, 'load' ) );
		}
	}

	/** Only on this page: validate/migrate before rendering or enqueueing. */
	public function load(): void {
		if ( ! PermissionPolicy::can_view_dashboard() ) {
			wp_die( esc_html__( 'You do not have permission to access WP HogKit.', 'wp-hogkit' ), '', array( 'response' => 403 ) );
		}
		try {
			$schema = get_option( Identifiers::SCHEMA_OPTION, null );
			if ( Identifiers::known_schema( $schema ) && ! Identifiers::current_schema( $schema ) && PermissionPolicy::can_manage_settings() ) {
				Lifecycle::upgrade();
			}
			$this->settings = Settings::read();
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'WP HogKit local settings are unavailable. Review the stored schema before changing data.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
	}

	public function assets( string $hook ): void {
		if ( '' === $this->hook || $hook !== $this->hook || null === $this->settings || ! PermissionPolicy::can_view_dashboard() ) {
			return;
		}
		wp_enqueue_style( 'wphogkit-admin', plugins_url( 'assets/admin/admin.css', WPHOGKIT_FILE ), array(), WPHOGKIT_VERSION );
		$deps = array( 'wp-element', 'wp-i18n' );
		// Local official dependency; only loaded in the Heatmaps workspace.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		if ( ( '' === $view || 'heatmaps' === $view ) && PermissionPolicy::can_manage_settings() ) {
			wp_enqueue_script( 'wphogkit-heatmap-js', plugins_url( 'assets/admin/heatmap.js', WPHOGKIT_FILE ), array(), '2.0.5', true );
			wp_enqueue_script( 'wphogkit-heatmap-renderer', plugins_url( 'assets/admin/heatmap-renderer.js', WPHOGKIT_FILE ), array( 'wphogkit-heatmap-js', 'wp-element', 'wp-i18n' ), WPHOGKIT_VERSION, true );
			$deps[] = 'wphogkit-heatmap-renderer';
		}
		wp_enqueue_script( 'wphogkit-admin', plugins_url( 'assets/admin/admin.js', WPHOGKIT_FILE ), $deps, WPHOGKIT_VERSION, true );
		wp_set_script_translations( 'wphogkit-admin', 'wp-hogkit', plugin_dir_path( WPHOGKIT_FILE ) . 'languages' );
	}

	public function render(): void {
		if ( ! PermissionPolicy::can_view_dashboard() ) {
			wp_die( esc_html__( 'You do not have permission to access WP HogKit.', 'wp-hogkit' ), '', array( 'response' => 403 ) );
		}
		try {
			if ( null === $this->settings ) {
				throw new \RuntimeException( 'settings_not_loaded' );
			}
			// Navigation only; no state is changed by the view parameter.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
			$json = wp_json_encode( DashboardConfig::build( $this->settings, $view ) );
			if ( ! is_string( $json ) ) {
				throw new \RuntimeException( 'invalid_dashboard_config' );
			}
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'WP HogKit could not load its local administration configuration.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
		?>
		<div id="wphogkit-root" class="wrap" data-config="<?php echo esc_attr( $json ); ?>">
			<p><?php esc_html_e( 'Loading WP HogKit…', 'wp-hogkit' ); ?></p>
			<noscript><p><?php esc_html_e( 'JavaScript is required for the HogKit administration interface.', 'wp-hogkit' ); ?></p></noscript>
		</div>
		<?php
	}
}
