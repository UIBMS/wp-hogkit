<?php
/**
 * WordPress admin shell, with page-scoped assets and own-user theme action.
 *
 * @package WPHogKit
 */

namespace WPHogKit\Admin;

use WPHogKit\Core\Module\Catalog;
use WPHogKit\Core\Module\ModuleManager;
use WPHogKit\Core\Storage\Preferences;
use WPHogKit\Core\Storage\Settings;

defined( 'ABSPATH' ) || exit;

final class AdminPage {
	private string $hook = '';
	private const VIEWS = array( 'overview', 'products', 'settings', 'diagnostics' );

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_wphogkit_save_appearance', array( $this, 'save_appearance' ) );
	}

	private function allowed(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'wphogkit_view_dashboard' );
	}

	public function menu(): void {
		if ( ! $this->allowed() ) {
			return;
		}
		$this->hook = (string) add_menu_page(
			__( 'WP HogKit', 'wp-hogkit' ),
			__( 'HogKit', 'wp-hogkit' ),
			'wphogkit_view_dashboard',
			'wp-hogkit',
			array( $this, 'render' ),
			'dashicons-chart-area'
		);
	}

	public function assets( string $hook ): void {
		if ( '' === $this->hook || $hook !== $this->hook || ! $this->allowed() ) {
			return;
		}
		wp_enqueue_style( 'wphogkit-admin', plugins_url( 'assets/admin/admin.css', WPHOGKIT_FILE ), array(), WPHOGKIT_VERSION );
		wp_enqueue_script( 'wphogkit-admin', plugins_url( 'assets/admin/admin.js', WPHOGKIT_FILE ), array( 'wp-element', 'wp-i18n' ), WPHOGKIT_VERSION, true );
		wp_set_script_translations( 'wphogkit-admin', 'wp-hogkit', plugin_dir_path( WPHOGKIT_FILE ) . 'languages' );
	}

	private function view(): string {
		// Navigation only; no state is changed on GET.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		if ( ! in_array( $raw, self::VIEWS, true ) ) {
			return 'overview';
		}
		if ( 'diagnostics' === $raw && ! current_user_can( 'wphogkit_view_diagnostics' ) ) {
			return 'overview';
		}
		if ( 'settings' === $raw && ! current_user_can( 'wphogkit_manage_settings' ) ) {
			return 'overview';
		}
		return $raw;
	}

	public function render(): void {
		if ( ! $this->allowed() ) {
			wp_die( esc_html__( 'You do not have permission to access WP HogKit.', 'wp-hogkit' ), '', array( 'response' => 403 ) );
		}
		$links = array();
		foreach ( self::VIEWS as $view ) {
			if ( ( 'settings' === $view && ! current_user_can( 'wphogkit_manage_settings' ) ) || ( 'diagnostics' === $view && ! current_user_can( 'wphogkit_view_diagnostics' ) ) ) {
				continue;
			}
			$links[ $view ] = esc_url_raw( add_query_arg( array( 'page' => 'wp-hogkit', 'view' => $view ), admin_url( 'admin.php' ) ) );
		}
		// Product metadata and runtime registration happen only on this authorized screen.
		// Schema v1 permits only empty local intent; no actual product exists yet.
		try {
			$manager = new ModuleManager( Catalog::registry(), Settings::module_intent() );
			$manager->boot_admin();
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'WP HogKit could not load its local module registry. No products have been started.', 'wp-hogkit' ), '', array( 'response' => 503 ) );
		}
		$config = array(
			'version'    => WPHOGKIT_VERSION,
			'view'       => $this->view(),
			'appearance' => Preferences::appearance( get_current_user_id() ),
			'links'      => $links,
			'actionUrl'  => admin_url( 'admin-post.php' ),
			'nonce'      => wp_create_nonce( 'wphogkit_save_appearance' ),
			'storage'    => Settings::defaults()['storage'],
			'productGroups' => Catalog::groups(),
			'products'   => $manager->products(),
			'enabledCount' => $manager->enabled_count(),
		);
		?>
		<div id="wphogkit-root" class="wrap" data-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<p><?php esc_html_e( 'Loading WP HogKit…', 'wp-hogkit' ); ?></p>
			<noscript><p><?php esc_html_e( 'JavaScript is required for the HogKit administration interface. No tracking is active.', 'wp-hogkit' ); ?></p></noscript>
		</div>
		<?php
	}

	public function save_appearance(): void {
		if ( ! $this->allowed() ) {
			wp_die( esc_html__( 'You do not have permission to change this preference.', 'wp-hogkit' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wphogkit_save_appearance' );
		$appearance = isset( $_POST['appearance'] ) && is_string( $_POST['appearance'] ) ? sanitize_key( wp_unslash( $_POST['appearance'] ) ) : '';
		if ( ! in_array( $appearance, Preferences::THEMES, true ) || ! Preferences::save_appearance( get_current_user_id(), $appearance ) ) {
			wp_die( esc_html__( 'WP HogKit could not save the selected appearance.', 'wp-hogkit' ), '', array( 'response' => 400 ) );
		}
		$view = isset( $_POST['return_view'] ) && is_string( $_POST['return_view'] ) ? sanitize_key( wp_unslash( $_POST['return_view'] ) ) : '';
		$view = in_array( $view, self::VIEWS, true ) ? $view : 'overview';
		wp_safe_redirect( add_query_arg( array( 'page' => 'wp-hogkit', 'view' => $view ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
