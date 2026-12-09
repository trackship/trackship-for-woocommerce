<?php
/**
 * Plugin Name: TrackShip for WooCommerce
 * Description: TrackShip for WooCommerce integrates TrackShip into your WooCommerce Store and auto-tracks your orders, automates your post-shipping workflow and allows you to provide a superior Post-Purchase experience to your customers.
 * Version: 2.0.9.1
 * Author: TrackShip
 * Author URI: https://trackship.com/
 * License: GPL-2.0+
 * License URI:
 * Text Domain: trackship-for-woocommerce
 * Domain Path: /language/
 * WC tested up to: 11.3.0
 * Requires Plugins: woocommerce
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Trackship_For_Woocommerce {
	
	/**
	 * Trackship_For_Woocommerce version.
	 *
	 * @var string
	*/
	public $version = '2.0.9.1';
	public $plugin_path;
	public $ts_install;
	public $ts_actions;
	public $actions;
	public $front;
	public $admin;
	public $html;
	public $late_shipments;
	public $exception_shipments;
	public $on_hold_shipments;
	public $shipments;
	public $logs;
	public $analytics;
	public $trackship_admin_notice;
	public $wc_admin_notice;
	public $smswoo_admin;
	public $smswoo_init;
	public $mcp_abilities;
	public $wot_ts;
	public $kly_ts;
	public $omn_ts;
	public $fulfillment_init;
	public $fulfillment;

	/**
	 * Initialize the main plugin function
	*/
	public function __construct() {
		
		// WC & AST/ST are active
		if ( ! $this->is_wc_active() ) {
			add_action( 'admin_notices', array( $this, 'notice_activate_wc' ) );
			return;
		}

		if ( !$this->is_ast_active() && !$this->is_st_active() && !$this->is_active_woo_order_tracking() && !$this->is_active_yith_order_tracking() && ! $this->is_woocommerce_shipping_active() ) {
			add_action( 'admin_notices', array( $this, 'notice_required_shipment_tracking_extension' ) );
		}

		// Include required files.
		$this->includes();

		// Init REST API.
		$this->init_rest_api();

		//start adding hooks
		$this->init();

		//admin class init
		$this->ts_actions->init();
		
		//admin class init
		$this->admin->init();
		
		//plugin install class init
		$this->ts_install->init();

		//plugin shipments class init
		$this->shipments->init();

		//plugin Logs class init
		$this->logs->init();
	}
	
	/**
	 * Check if WooCommerce is active
	 *
	 * @since 1.0.0
	 * @return bool
	*/
	private function is_wc_active() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'woocommerce/woocommerce.php' ) ? true : false;
	}
	
	/**
	 * Display WC active notice
	 *
	 * @since 1.0.0
	*/
	public function notice_activate_wc() {
		?>
		<div class="error">
			<?php /* translators: %s: search for a tag */ ?>
			<p><?php printf( esc_html__( 'Please install and activate %1$sWooCommerce%2$s for TrackShip for WooCommerce!', 'trackship-for-woocommerce' ), '<a href="' . esc_url( admin_url( 'plugin-install.php?tab=search&s=WooCommerce&plugin-search-input=Search+Plugins' ) ) . '">', '</a>' ); ?></p>
		</div>
		<?php
	}
	
	/**
	 * Display AST active notice
	 *
	 * @since 1.0.0
	*/
	public function notice_required_shipment_tracking_extension() {
		$is_fulfillments = trackship_for_woocommerce()->is_active_fulfillments();
		if ( $is_fulfillments ) {
			return;
		}
		$install_url = esc_url( admin_url( 'plugin-install.php?tab=search&s=AST&plugin-search-input=Search+Plugins' ) );
		$docs_url = 'https://docs.trackship.com/docs/trackship-for-woocommerce/getting-started/requirements/#shipment-tracking-plugin';
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'TrackShip for WooCommerce requires a Shipment Tracking extension.', 'trackship-for-woocommerce' ); ?></strong>
			</p>
			<p><?php esc_html_e( 'You must have a Shipment Tracking extension installed and active to use TrackShip for WooCommerce.', 'trackship-for-woocommerce' ); ?></p>
			<p>
				<a href="<?php echo esc_url( $install_url ); ?>" class="button-primary button-trackship" target="_blank"><?php esc_html_e( 'Install Shipment Tracking extension', 'trackship-for-woocommerce' ); ?></a>
				&nbsp;
				<a href="<?php echo esc_url( $docs_url ); ?>" target="_blank"><?php esc_html_e( 'Learn more →', 'trackship-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}
	
	/*
	* init when class loaded
	*/
	public function init() {

		add_action( 'init', array( $this, 'on_plugins_loaded' ) );

		// Register MCP abilities hooks early — before the Abilities registry initializes
		// (which happens lazily on/after `init`). Registering later (init@10) misses the
		// wp_abilities_api_init / _categories_init actions. No-op if the Abilities API is absent.
		require_once $this->get_plugin_path() . '/includes/mcp/class-trackship-abilities.php';
		$this->mcp_abilities = Trackship_Abilities::get_instance();

		// AI Assistant (TrackShip MCP): TrackShip's own MCP server at /wp-json/trackship/v1/mcp,
		// with OAuth sign-in, the audit log and the AI Assistant screen. Its tools come from
		// Trackship_Abilities::tool_map(), the same list the WooCommerce MCP route uses.
		$mcp_dir = $this->get_plugin_path() . '/includes/mcp/';
		foreach ( array( 'settings', 'registry', 'audit', 'keys', 'oauth', 'htaccess', 'woo-key', 'server', 'selftest' ) as $mcp_class ) {
			require_once $mcp_dir . 'class-trackship-mcp-' . $mcp_class . '.php';
		}
		require_once $mcp_dir . 'ui-helpers.php';
		require_once $mcp_dir . 'screen.php';
		Trackship_MCP_Audit::init();
		Trackship_MCP_Keys::init();
		Trackship_MCP_OAuth::init();
		Trackship_MCP_Htaccess::init();
		Trackship_MCP_Woo_Key::init();
		Trackship_MCP_Selftest::init();
		Trackship_MCP_Server::instance()->init();

		add_action( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'tsw_plugin_action_links' ) );

		add_filter( 'yith_wcbm_add_badge_tags_in_wp_kses_allowed_html', '__return_true' );
		add_filter( 'yith_wcbm_is_allowed_adding_badge_tags_in_wp_kses', '__return_true' );
	}
	
	/**
	 * Init trackship REST API.
	 *
	*/
	private function init_rest_api() {
		add_action( 'rest_api_init', array( $this, 'rest_api_register_routes' ) );
	}

	/**
	 * Gets the absolute plugin path without a trailing slash, e.g.
	 * /path/to/wp-content/plugins/plugin-directory.
	 *
	 * @return string plugin path
	 */
	public function get_plugin_path() {
		return $this->plugin_path ?? untrailingslashit( plugin_dir_path( __FILE__ ) );
	}
	
	/*
	* include files
	*/
	private function includes() {
	
		require_once $this->get_plugin_path() . '/includes/class-wc-trackship-install.php';
		$this->ts_install = WC_Trackship_Install::get_instance();

		$trackship_apikey = get_option( 'trackship_apikey' );
		if ( $trackship_apikey ) {
			require_once $this->get_plugin_path() . '/includes/class-wc-trackship-front.php';
			$this->front = WC_TrackShip_Front::get_instance();
			add_action( 'template_redirect', array( $this->front, 'preview_tracking_page' ) );
			add_action( 'template_redirect', array( $this->front, 'track_form_preview' ) );
		}

		require_once $this->get_plugin_path() . '/includes/class-wc-trackship-actions.php';
		$this->ts_actions	= WC_Trackship_Actions::get_instance();
		$this->actions		= WC_Trackship_Actions::get_instance();

		require_once $this->get_plugin_path() . '/includes/class-wc-trackship-admin.php';
		$this->admin = WC_Trackship_Admin::get_instance();

		require_once $this->get_plugin_path() . '/includes/html/class-wc-trackship-html.php';
		$this->html = WC_Trackship_Html::get_instance();

		require_once $this->get_plugin_path() . '/includes/class-wc-trackship-late-shipments.php';
		$this->late_shipments = WC_TrackShip_Late_Shipments::get_instance();

		require_once $this->get_plugin_path() . '/includes/class-wc-trackship-exception-shipments.php';
		$this->exception_shipments = WC_TrackShip_Exception_Shipments::get_instance();

		require_once $this->get_plugin_path() . '/includes/class-wc-trackship-on-hold-shipments.php';
		$this->on_hold_shipments = WC_TrackShip_On_Hold_Shipments::get_instance();

		require_once $this->get_plugin_path() . '/includes/class-wc-trackship-api-call.php';

		require_once $this->get_plugin_path() . '/includes/shipments/class-wc-trackship-shipments.php';
		$this->shipments = WC_Trackship_Shipments::get_instance();

		require_once $this->get_plugin_path() . '/includes/ts-logs/class-wc-trackship-logs.php';
		$this->logs = WC_Trackship_Logs::get_instance();

		require_once $this->get_plugin_path() . '/includes/analytics/class-wc-trackship-analytics.php';
		$this->analytics = WC_Trackship_Analytics::get_instance();

		require_once $this->get_plugin_path() . '/includes/class-wc-trackship-notice.php';
		$this->trackship_admin_notice = WC_TrackShip_Admin_Notice::get_instance();

		require_once $this->get_plugin_path() . '/includes/class-wc-admin-notices.php';
		$this->wc_admin_notice = WC_TS4WC_Admin_Notices_Under_WC_Admin::get_instance();

		require_once $this->get_plugin_path() . '/includes/fulfillment/class-ts-wc-fulfillment.php';
		$this->fulfillment_init = TSWC_Fulfillment_Init::get_instance();

		require_once plugin_dir_path( __FILE__ ) . '/includes/integration/class-woo-fulfillment-integration.php';
		$this->fulfillment = WOO_Fulfillment_Tracking_TS4WC::get_instance();

		//SMSWOO
		require_once $this->get_plugin_path() . '/includes/smswoo/class-smswoo-init.php';
		$this->smswoo_init = TSWC_SMSWOO_Init::get_instance();

		if ( is_plugin_active( 'automatewoo/automatewoo.php' ) ) {
			require_once plugin_dir_path( __FILE__ ) . '/includes/integration/class-wc-automatewoo-integration.php';
		}

		if ( $this->is_active_woo_order_tracking() ) {
			require_once plugin_dir_path( __FILE__ ) . '/includes/integration/class-woo-order-tracking-integration.php';
			$this->wot_ts = WOO_Order_Tracking_TS4WC::get_instance();
		}

		// The key class is loaded whatever happens: without its save handler there is no
		// way to enter the first key.
		require_once plugin_dir_path( __FILE__ ) . '/includes/integration/class-trackship-klaviyo-key.php';
		Trackship_Klaviyo_Key::init();

		if ( $this->is_klaviyo_integration_available() ) {
			require_once plugin_dir_path( __FILE__ ) . '/includes/integration/class-klaviyo-integration.php';
			$this->kly_ts = WOO_Klaviyo_TS4WC::get_instance();
		}

		if ( $this->is_active_omnisend() ) {
			require_once plugin_dir_path( __FILE__ ) . '/includes/integration/class-omnisend-integration.php';
			$this->omn_ts = WOO_Omnisend_TS4WC::get_instance();
		}
	}
	
	/**
	 * Register shipment tracking routes.
	 *
	 */
	public function rest_api_register_routes() {

		require_once $this->get_plugin_path() . '/includes/api/class-trackship-rest-api-controller.php';

		$trackship_controller_v1 = new TrackShip_REST_API_Controller();
		$trackship_controller_v1->register_routes();

	}
	
	/*
	* include file on plugin load
	*/
	public function on_plugins_loaded() {
		$trackship_apikey = is_trackship_connected();
		
		//load customizer
		if ( $trackship_apikey ) {
			require_once $this->get_plugin_path() . '/includes/customizer/trackship-customizer.php';
			require_once $this->get_plugin_path() . '/includes/customizer/class-trackship-email-preview.php';
		}
		require_once $this->get_plugin_path() . '/includes/trackship-email-manager.php';
		
		//load plugin textdomain
		load_plugin_textdomain( 'trackship-for-woocommerce', false, dirname( plugin_basename(__FILE__) ) . '/language/' );
	}

	/*
	* return plugin directory URL
	*/
	public function plugin_dir_url() {
		return plugin_dir_url( __FILE__ );
	}
	
	/**
	* Add plugin action links.
	*
	* Add a link to the settings page on the plugins.php page.
	*
	* @since 1.0.0
	*
	* @param array $links List of existing plugin action links.
	* @return array List of modified plugin action links.
	*/
	public function tsw_plugin_action_links( $links ) {
		$admin_url = is_trackship_connected() ? admin_url( '/admin.php?page=trackship-for-woocommerce' ) : admin_url( '/admin.php?page=trackship-dashboard' );
		$name = is_trackship_connected() ? __( 'Settings', 'trackship-for-woocommerce' ) : __( 'Connect a Store', 'trackship-for-woocommerce' );
		$links = array_merge( array(
			'<a href="' . esc_url( $admin_url ) . '">' . esc_html( $name ) . '</a>',
			'<a href="https://docs.trackship.com/docs/trackship-for-woocommerce/">' . __( 'Docs', 'trackship-for-woocommerce' ) . '</a>',
			'<a href="https://wordpress.org/support/plugin/trackship-for-woocommerce/reviews/#new-post">' . __( 'Review', 'trackship-for-woocommerce' ) . '</a>'
		), $links );
		return $links;
	}
	
	/**
	 * Check if Advanced Shipment Tracking for WooCommerce is active
	 *
	 * @since 1.0.0
	 * @return bool
	*/
	public function is_ast_active() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'woo-advanced-shipment-tracking/woocommerce-advanced-shipment-tracking.php' ) || is_plugin_active( 'ast-pro/ast-pro.php' ) || is_plugin_active( 'advanced-shipment-tracking-pro/advanced-shipment-tracking-pro.php' ) ? true : false;
	}
	
	/**
	 * Check if Shipment Tracking is active
	 *
	 * @since 1.0.0
	 * @return bool
	*/
	public function is_st_active() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'woocommerce-shipment-tracking/woocommerce-shipment-tracking.php' ) ? true : false;
	}

	/**
	 * Check if WooCommerce Shipping is active
	 *
	 * @since 1.9.8
	 * @return bool
	*/
	public function is_woocommerce_shipping_active() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'woocommerce-shipping/woocommerce-shipping.php' ) ? true : false;
	}

	/**
	 * Check if Woo order Tracking is active
	 *
	 * @since 1.5.0
	 * @return bool
	*/
	public function is_active_woo_order_tracking() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'woo-orders-tracking/woo-orders-tracking.php' ) || is_plugin_active( 'woocommerce-orders-tracking/woocommerce-orders-tracking.php' ) ? true : false;
	}

	/**
	 * Check if WC Fulfillments is active
	 *
	 * @since 1.9.8
	 * @return bool
	*/
	public function is_active_fulfillments() {
		return 'yes' == get_option('woocommerce_feature_fulfillments_enabled') && version_compare( WC_VERSION, '10.2', '>=' ) ? true : false;
	}
	
	/**
	 * Check if Klaviyo is active
	 *
	 * @since 1.6.3
	 * @return bool
	*/
	public function is_active_klaviyo() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'klaviyo/klaviyo.php' ) ? true : false;
	}
	
	/**
	 * Whether the Klaviyo integration can run at all.
	 *
	 * Two ways in. The Klaviyo plugin being active gives us its public key, which is what
	 * this integration has always used. A private key entered in TrackShip gives us the
	 * authenticated server endpoint instead, and that needs nothing from the plugin, so a
	 * store can send events to Klaviyo without it installed.
	 *
	 * @since 2.1.0
	 * @return bool
	*/
	public function is_klaviyo_integration_available() {
		return $this->is_active_klaviyo() || Trackship_Klaviyo_Key::stored();
	}
	
	/**
	 * Check if Omnisend is active
	 *
	 * @since 1.6.3
	 * @return bool
	*/
	public function is_active_omnisend() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'omnisend-connect/omnisend-woocommerce.php' ) ? true : false;
	}

	/**
	 * Check if Villa Theme Email customizer(VITEC) is active
	 *
	 * @since 1.9.7
	 * @return bool
	*/
	public function is_active_villa_TEC() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'email-template-customizer-for-woo/email-template-customizer-for-woo.php' ) || is_plugin_active( 'woocommerce-email-template-customizer/woocommerce-email-template-customizer.php' ) ? true : false;
	}

	/**
	 * Check if Yith order Tracking is active
	 *
	 * @since 1.5.0
	 * @return bool
	*/
	public function is_active_yith_order_tracking() {
		
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
		}

		return is_plugin_active( 'yith-woocommerce-order-tracking/init.php' ) || is_plugin_active( 'yith-woocommerce-order-tracking-premium/init.php' ) ? true : false;
	}

	public function get_tracking_items( $order_id ) {

		if ( $this->is_active_fulfillments() ) {
			$tracking_items = $this->fulfillment->woo_orders_tracking_items( $order_id );
			if ( $tracking_items ) {
				return $tracking_items;
			}
		}
		
		if ( function_exists( 'ast_get_tracking_items' ) ) {
			$tracking_items = ast_get_tracking_items( $order_id );
		} elseif ( class_exists( 'WC_Shipment_Tracking' ) ) {
			$tracking_items = WC_Shipment_Tracking()->actions->get_tracking_items( $order_id, true );
			foreach ( $tracking_items as $key => $tracking_item ) {
				$tracking_items[$key]['formatted_tracking_provider'] = trackship_for_woocommerce()->actions->get_provider_name( apply_filters( 'convert_provider_name_to_slug', $tracking_item['tracking_provider'] ?? $tracking_item['custom_tracking_provider'] ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
			}
		} elseif ( class_exists( 'YITH_WooCommerce_Order_Tracking' ) ) {
			$order = wc_get_order( $order_id );
			if ( !$order || !$order->get_meta( 'ywot_tracking_code', true ) ) {
				return array();
			}
			$tracking_provider = $order->get_meta( 'ywot_carrier_name', true ) ? $order->get_meta( 'ywot_carrier_name', true ) : $order->get_meta( 'ywot_carrier_id', true );
			$tracking_items[0] = array(
				'formatted_tracking_provider'	=> trackship_for_woocommerce()->actions->get_provider_name( $tracking_provider ),
				'tracking_provider'				=> $tracking_provider,
				'formatted_tracking_link'		=> $order->get_meta( 'ywot_carrier_url', true ),
				'tracking_number'				=> $order->get_meta( 'ywot_tracking_code', true ),
				'tracking_id'					=> md5( "{$tracking_provider}-{$order->get_meta( 'ywot_tracking_code', true )}" . microtime() ),
				'tracking_page_link'			=> trackship_for_woocommerce()->actions->get_tracking_page_link( $order_id, $order->get_meta( 'ywot_tracking_code', true ) ),
				'date_shipped'					=> $order->get_meta( 'ywot_pick_up_date', true ),
			);
			$tracking_items = $tracking_items ? $tracking_items : array();
		} elseif ( $this->is_active_woo_order_tracking() ) {
			$tracking_items = $this->wot_ts->woo_orders_tracking_items( $order_id );
		} else {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return array();
			}
			$tracking_items = $order->get_meta( '_wc_shipment_tracking_items', true );
			$tracking_items = is_array( $tracking_items ) ? $tracking_items : [];
			foreach ( $tracking_items as $key => $tracking_item ) {
				$provider = ! empty( $tracking_item['custom_tracking_provider'] )? $tracking_item['custom_tracking_provider'] : $tracking_item['tracking_provider'];

				$provider_array = array(
					'USPS'	=> 'usps',
					'UPS'	=> 'ups',
					'DHL'	=> 'dhl-express',
				);
				foreach ( $provider_array as $provider_key => $val ) {
					if ( strpos( $provider, $provider_key ) !== false ) {
						$provider = $val;
						break;
					}
				}
				$tracking_items[$key]['tracking_provider'] = $provider;
				$tracking_items[$key]['formatted_tracking_provider'] = trackship_for_woocommerce()->actions->get_provider_name( apply_filters( 'convert_provider_name_to_slug', $provider ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
			}
			$tracking_items = $tracking_items ? $tracking_items : array();
		}

		foreach ( $tracking_items as $key => $tracking_item ) {
			$tracking_items[$key]['tracking_page_link'] = trackship_for_woocommerce()->actions->get_tracking_page_link( $order_id, $tracking_item['tracking_number'] );
		}

		return $tracking_items;
	}
}

if ( ! function_exists( 'trackship_for_woocommerce' ) ) {

	/**
	 * Returns an instance of Trackship_For_Woocommerce.
	 *
	 * @since 1.0.0
	 * @version 1.0.0
	 *
	 * @return Trackship_For_Woocommerce
	*/
	function trackship_for_woocommerce() {
		static $instance;
	
		if ( ! isset( $instance ) ) {
			$instance = new Trackship_For_Woocommerce();
		}
	
		return $instance;
	}


	/**
	 * Register this class globally.
	 *
	 * Backward compatibility.
	*/
	trackship_for_woocommerce();
}

add_action( 'before_woocommerce_init', function() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/*
* check trackship is connected
*
* @since 1.0.0
*
* Return @void
*
*/
function is_trackship_connected() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
	
	$trackship_apikey = get_option( 'trackship_apikey' );
	
	if ( ! $trackship_apikey ) {
		return false;
	}
	
	return true;
}
	
/*
* get trackship key
*
* @since 1.0
*
* Return @void
*
*/
function get_trackship_key() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
	$trackship_apikey = get_option( 'trackship_apikey' );
	return $trackship_apikey;
}

function get_trackship_settings( $key, $default_value = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
	$data_array = get_option( 'trackship_settings', array() );
	return $data_array[$key] ?? $default_value;
}

function update_trackship_settings( $key, $value ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
	$data_array = get_option( 'trackship_settings', array() );
	$data_array[ $key ] = $value;
	update_option( 'trackship_settings', $data_array );
}

function delete_trackship_settings( $key ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
	$data_array = get_option( 'trackship_settings', array() );
	unset($data_array[$key]);
	update_option( 'trackship_settings', $data_array );
}

// Example: 'in_transit', 'border_color' , 
function get_trackship_email_settings( $settings_group, $key, $default_value = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
	$data_array = get_option( 'trackship_email_settings', array() );
	return $data_array[$settings_group][$key] ?? $default_value;
}

// Example: 'in_transit', 'border_color', 'blue'
function update_trackship_email_settings( $settings_group, $key, $value ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
	$data_array = get_option( 'trackship_email_settings', array() );
	$data_array[$settings_group][$key] = $value;
	update_option( 'trackship_email_settings', $data_array );
}

// Example: 'in_transit', 'border_color'
function delete_trackship_email_settings( $settings_group, $key ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
	$data_array = get_option( 'trackship_email_settings', array() );
	unset($data_array[$settings_group][$key]);
	update_option( 'trackship_email_settings', $data_array );
}

if ( ! function_exists( 'zorem_tracking' ) ) {
	function zorem_tracking() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- documented public API used in customer snippets; renaming it breaks live sites.
		require_once dirname(__FILE__) . '/zorem-tracking/zorem-tracking.php';
		$plugin_name = 'TrackShip for WooCommerce';
		$plugin_slug = 'trackship-for-woocommerce';
		$user_id = '12';
		$setting_page_type = 'top-level';
		$setting_page_location = 'A custom top-level admin menu (admin.php)';
		$parent_menu_type = '';
		$menu_slug = 'trackship-for-woocommerce';
		$plugin_id = '12';
		$zorem_tracking = WC_Trackers::get_instance( $plugin_name, $plugin_slug, $user_id, $setting_page_type, $setting_page_location, $parent_menu_type, $menu_slug, $plugin_id );

		return $zorem_tracking;
	}
	if ( is_trackship_connected() ) {
		zorem_tracking();
	}
}
