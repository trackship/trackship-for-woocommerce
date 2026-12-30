<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WC_Trackship_Actions { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- class name already carries a plugin prefix; renaming it breaks any code referencing it.
	
	/**
	 * Initialize the main plugin function
	*/
	public function __construct() {
		
	}
	
	/**
	 * Instance of this class.
	 *
	 * @var object Class Instance
	*/
	private static $instance;
	
	/**
	 * Get the class instance
	 *
	 * @since 1.0
	 * @return WC_Trackship_Actions
	*/
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}
	
	/*
	 * init function
	 *
	 * @since 1.0
	*/
	public function init() {
		
		//load trackship css js 
		add_action( 'admin_enqueue_scripts', array( $this, 'trackship_styles' ), 100 );

		//load trackship css js for Dokan
		add_action( 'dokan_enqueue_scripts', array( $this, 'dokan_enqueue_scripts' ), 10 );
		
		//ajax save admin trackship settings
		add_action( 'wp_ajax_wc_trackship_form_update', array( $this, 'wc_trackship_form_update_cb' ) );
		add_action( 'wp_ajax_trackship_tracking_page_form_update', array( $this, 'trackship_tracking_page_form_update_cb' ) );

		if ( is_trackship_connected() ) {
			//add Shipment status column after tracking
			add_filter( 'manage_edit-shop_order_columns', array( $this, 'wc_add_order_shipment_status_column_header'), 20 );
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'wc_add_order_shipment_status_column_header' ), 10 );
			add_action( 'manage_shop_order_posts_custom_column', array( $this, 'wc_add_order_shipment_status_column_content') );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_wc_add_order_shipment_status_column_content' ), 10, 2 );

			//add bulk action - get shipment status
			add_filter( 'bulk_actions-edit-shop_order', array( $this, 'add_bulk_actions_get_shipment_status'), 10, 1 );
			add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'add_bulk_actions_get_shipment_status' ), 10, 1 );

			// Make the action from selected orders to get shipment status
			add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'get_shipment_status_handle_bulk_action_edit_shop_order'), 10, 3 );
			add_filter( 'woocommerce_bulk_action_ids', array( $this, 'bulk_action_woocommerce_page_wc_orders' ), 10, 3 );

			// Bulk shipment status sync ajax call from settings
			add_action( 'wp_ajax_bulk_shipment_status_from_settings', array( $this, 'bulk_shipment_status_from_settings_fun' ) );

			// The results notice from bulk action on orders
			add_action( 'admin_notices', array( $this, 'shipment_status_bulk_action_admin_notice' ) );

			// add 'get_shipment_status' order meta box order action
			add_action( 'woocommerce_order_actions', array( $this, 'add_order_meta_box_get_shipment_status_actions' ) );
			add_action( 'woocommerce_order_action_get_shipment_status_edit_order', array( $this, 'process_order_meta_box_actions_get_shipment_status' ) );

			// add bulk order filter for exported / non-exported orders
			if ( get_trackship_settings( 'wc_ts_shipment_status_filter' ) ) {
				add_action( 'restrict_manage_posts', array( $this, 'filter_orders_by_shipment_status') , 20 );
				add_filter( 'request', array( $this, 'filter_orders_by_shipment_status_query' ) );

				add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( $this, 'filter_listtable_orders_by_shipment_status'), 10, 2 );
				add_filter( 'woocommerce_shop_order_list_table_prepare_items_query_args', array( $this, 'filter_listtable_orders_by_shipment_status_query' ) );
			}
		}
		
		// trigger when order status changed to shipped or completed
		
		// filter for shipment status
		add_filter( 'trackship_status_filter', array($this, 'trackship_status_filter_func' ), 10 , 1 );
		
		// filter for shipment status icon
		add_filter( 'trackship_status_icon_filter', array( $this, 'trackship_status_icon_filter_func' ), 10 , 2 );
		
		add_action( 'wp_ajax_update_shipment_status_email_status', array( $this, 'update_shipment_status_email_status_cb') );
		add_action( 'wp_ajax_update_all_shipment_status_delivered', array( $this, 'update_all_shipment_status_delivered_cb') );

		add_action( 'ast_shipment_tracking_end', array( $this, 'display_shipment_tracking_info'), 10, 2 );
		
		add_action( 'delete_tracking_number_from_trackship', array( $this, 'delete_tracking_number_from_trackship'), 10, 3 );
		add_action( 'admin_init', function () {
			add_action( 'delete_post', array( $this, 'delete_shipment_row_table') );
			add_action( 'woocommerce_before_delete_order', array( $this, 'delete_shipment_row_table') );
		} );
		
		// if trackship is connected
		if ( ! get_option( 'trackship_apikey' ) ) {
			return;
		}

		// Fulfillments: If WooCommerce Fulfillment already exists for this order
		// Check order status against TrackShip’s allowed trigger statuses.
		// If the order has tracking info
		add_filter( 'is_order_shipped', array( $this, 'maybe_order_shipped' ), 10, 2 );
		
		// CSV / manually
		add_action( 'send_order_to_trackship', array( $this, 'schedule_while_adding_tracking' ), 10, 1 );
		
		//run cron action
		add_action( 'wcast_retry_trackship_apicall', array( $this, 'trigger_trackship_apicall' ) );
		add_action( 'trackship_tracking_apicall', array( $this, 'trigger_trackship_apicall' ) );
		
		$valid_order_statuses = get_trackship_settings( 'trackship_trigger_order_statuses', ['completed', 'partial-shipped', 'shipped'] );
		foreach ( $valid_order_statuses as $order_status ) {
			// trigger Trackship for spacific order
			add_action( 'woocommerce_order_status_' . $order_status, array( $this, 'schedule_when_order_status_changed' ), 8, 2 );
		}
		
		add_action( 'admin_init', array( $this, 'register_scheduled_cron') );

		// filter from AST to change Tracking page link
		add_filter( 'ast_tracking_link', array( $this, 'ast_tracking_link' ), 10, 4 );

		//Cron for update shipment length 
		add_action( 'scheduled_cron_shipment_length', array( $this, 'scheduled_cron_shipment_length_callback') );
		add_action( 'update_shipment_length', array( $this, 'update_shipment_length' ) );
		//add_action( 'wp_ajax_update_shipment_length', array( $this, 'update_shipment_length' ) );
	}
	
	/**
	* Load trackship styles.
	*/
	public function trackship_styles( $hook ) {
		$screen = get_current_screen();

		wp_register_style( 'trackshipcss', trackship_for_woocommerce()->plugin_dir_url() . 'assets/css/trackship.css', array(), trackship_for_woocommerce()->version );
		wp_register_style( 'smswoo_ts', trackship_for_woocommerce()->plugin_dir_url() . 'assets/css/smswoo_ts.css', array(), trackship_for_woocommerce()->version );

		wp_register_script( 'trackship_script', trackship_for_woocommerce()->plugin_dir_url() . 'assets/js/trackship.js', array( 'jquery', 'jquery-tiptip' ), trackship_for_woocommerce()->version, true );
		wp_register_script( 'smswoo_ts', trackship_for_woocommerce()->plugin_dir_url() . 'assets/js/smswoo_ts.js', array( 'jquery', 'wp-util' ), trackship_for_woocommerce()->version, true );

		wp_localize_script( 'trackship_script', 'trackship_script', array(
			'i18n' => array(
				'data_saved'	=> __( 'Your settings have been successfully saved.', 'trackship-for-woocommerce' ),
				'user_plan'	=> get_option( 'user_plan' ),
			),
		) );

		wp_register_style( 'front_style', trackship_for_woocommerce()->plugin_dir_url() . 'assets/css/front.css', array(), trackship_for_woocommerce()->version );

		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability and nonce are verified by the enclosing handler.
		
		if ( 'shop_order' === $screen->post_type || 'wc-orders' == $page ) {
			wp_enqueue_style( 'trackshipcss' );
			wp_enqueue_script( 'trackship_script' );
			
			// front_style for tracking widget
			wp_enqueue_style( 'front_style' );
		}
		
		if ( !in_array( $page, array( 'trackship-for-woocommerce', 'trackship-shipments', 'trackship-dashboard', 'trackship_customizer', 'wcpv-vendor-order', 'trackship-logs' ) ) ) {
			return;
		}

		wp_enqueue_style( 'front_style' );

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'trackshipcss' );

		// Shared AI connection screen assets — must be enqueued here (admin_enqueue_scripts),
		// never during the screen render, or the CSS is silently dropped. This fork styles the
		// screen with TrackShip's own design tokens (assets/css/trackship.css), so no separate
		// framework is loaded.
		if ( 'trackship-for-woocommerce' === $page && function_exists( 'trackship_mcp_enqueue_assets' ) ) {
			trackship_mcp_enqueue_assets();
		}

		wp_enqueue_script( 'wp-color-picker' );
		wp_enqueue_script( 'jquery-blockui' );
		wp_enqueue_script( 'select2');
		wp_enqueue_script( 'selectWoo');
		wp_enqueue_script( 'wc-enhanced-select');

		wp_enqueue_script( 'trackship_script' );

		if ( !class_exists( 'SMS_for_WooCommerce' ) ) {
			wp_enqueue_script( 'smswoo_ts' );
			wp_enqueue_style( 'smswoo_ts' );
		}
	}
	
	/**
	* Load trackship styles in dokan.
	*/
	public function dokan_enqueue_scripts() {
		if ( DOKAN_LOAD_SCRIPTS ) {
			wp_register_style( 'trackshipcss', trackship_for_woocommerce()->plugin_dir_url() . 'assets/css/trackship.css', array(), trackship_for_woocommerce()->version );
			wp_enqueue_style( 'trackshipcss' );
		}
	}

	/*
	* Scheduled cron
	*/
	public function register_scheduled_cron() {
		if ( ! wp_next_scheduled( 'scheduled_cron_shipment_length' ) ) {
			wp_schedule_event( time(), 'daily', 'scheduled_cron_shipment_length' );
		}

		$hooks = array(
			'late_shipments_digest_time'		=> 'trackship_late_shipments_hook',
			'exception_shipments_digest_time'	=> 'trackship_exception_shipments_hook',
			'on_hold_shipments_digest_time'		=> 'trackship_on_hold_shipments_hook',
		);

		foreach ( $hooks as $key => $hook ) {
			$daily_digest_time = get_trackship_settings( $key, '10' );

			$first_cron = new DateTime( gmdate( 'Y-m-d' ) . ' ' . $daily_digest_time . ':00', new DateTimeZone( wc_timezone_string() ) );
			$first_cron->setTimeZone(new DateTimeZone('GMT'));
			$time = new DateTime( gmdate( 'Y-m-d H:i:s' ), new DateTimeZone( wc_timezone_string() ) );
			if ( $time->getTimestamp() > $first_cron->getTimestamp() ) {
				$first_cron->modify( '+1 day' );
			}

			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( $first_cron->format( 'U' ) + $first_cron->getOffset(), 'daily', $hook );
			}
		}
	}

	/*
	* Set shipment length
	*/
	public function scheduled_cron_shipment_length_callback() {
		global $wpdb;
		$today = gmdate('Y-m-d');
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
		$total_order = $wpdb->get_var($wpdb->prepare("
			SELECT
				COUNT(*)
				FROM {$wpdb->prefix}trackship_shipment
			WHERE 
				shipment_status NOT IN ( 'delivered', 'pending_trackship', 'carrier_unsupported', 'unknown', 'insufficient_balance', 'label_cancelled', 'invalid_tracking', 'return_to_sender', '' )
				AND ( ship_length_updated < %s OR ship_length_updated IS NULL )
				AND shipping_date > NOW() - INTERVAL 60 DAY
		", $today));
		$total_cron = ( int ) ( $total_order/300 ) + 1;
		for ( $i = 1; $i <= $total_cron; $i++ ) {
			as_schedule_single_action( time(), 'update_shipment_length' );
		}
	}
	
	/*
	* Update shipment length
	*/
	public function update_shipment_length() {
		global $wpdb;
		$today = gmdate('Y-m-d');
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
		$total_order = $wpdb->get_results($wpdb->prepare("
			SELECT *
				FROM {$wpdb->prefix}trackship_shipment
			WHERE
				shipment_status NOT IN ( 'delivered', 'pending_trackship', 'carrier_unsupported', 'unknown', 'insufficient_balance', 'label_cancelled', 'invalid_tracking', 'return_to_sender', '' )
				AND ( ship_length_updated < %s OR ship_length_updated IS NULL )
				AND shipping_date > NOW() - INTERVAL 60 DAY
			LIMIT 300
		", $today));
		foreach ( $total_order as $key => $value ) {
			$order_id = $value->order_id;
			$tracking_number = $value->tracking_number;

			$row = trackship_for_woocommerce()->actions->get_shipment_row( $order_id , $tracking_number );
			$shipment_length = trackship_for_woocommerce()->shipments->get_shipment_length( $row );
			
			$where = array(
				'order_id'			=> $order_id,
				'tracking_number'	=> $value->tracking_number,
			);
			$wpdb->update( $wpdb->prefix . 'trackship_shipment', array( 'shipping_length' => $shipment_length, 'ship_length_updated' => $today ), $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
		}
	}
	
	/*
	* settings form save
	*/
	public function wc_trackship_form_update_cb() {
		
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			exit( 'You are not allowed' );
		}
		if ( ! empty( $_POST ) && check_admin_referer( 'wc_trackship_form', 'wc_trackship_form_nonce' ) ) {
			$admin = WC_Trackship_Admin::get_instance();

			$data2 = $admin->get_trackship_general_data();
			foreach ( $data2 as $key2 => $val2 ) {
				if ( 'multiple_select' == $val2[ 'type' ] ) {
					$posted_val = isset( $_POST[ $key2 ] ) ? wc_clean( wp_unslash( $_POST[ $key2 ] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() is WooCommerce's recursive sanitiser.
					update_trackship_settings( $key2, $posted_val );
				} else {
					update_trackship_settings( $key2, wc_clean( wp_unslash( $_POST[ $key2 ] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() is WooCommerce's recursive sanitiser.
				}
			}
			echo json_encode( array('success' => 'true') );
			die();

		}
	}
	
	/*
	* tracking page form save
	*/
	public function trackship_tracking_page_form_update_cb() {
		if ( ! empty( $_POST ) && check_admin_referer( 'trackship_tracking_page_form', 'trackship_tracking_page_form_nonce' ) ) {
			
			$admin = WC_Trackship_Admin::get_instance();
			$data1 = $admin->get_tracking_page_data();
			
			foreach ( $data1 as $key1 => $val1 ) {
				if ( 'button' == $val1[ 'type' ] ) {
					continue;
				}
				$post_key1 = isset( $_POST[ $key1 ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key1 ] ) ) : '';
				update_trackship_settings( $key1, sanitize_text_field( $post_key1 ) );
			}
			wp_send_json( array('success' => 'true') );
		}
	}

	/**
	 * Adds 'shipment_status' column header to 'Orders' page immediately after 'woocommerce-advanced-shipment-tracking' column.
	 *
	 * @param string[] $columns
	 * @return string[] $new_columns
	 */
	public function wc_add_order_shipment_status_column_header( $columns ) {
		wp_enqueue_style( 'trackshipcss' );
		wp_enqueue_script( 'trackship_script' );
		
		//front_style for tracking widget
		wp_register_style( 'front_style', trackship_for_woocommerce()->plugin_dir_url() . 'assets/css/front.css', array(), trackship_for_woocommerce()->version );
		wp_enqueue_style( 'front_style' );
		
		$columns['shipment_status'] = __( 'Shipment status', 'trackship-for-woocommerce' );
		return $columns;
	}
	
	/**
	 * Adds 'shipment_status' column content to 'Orders' page.
	 *
	 * @param string[] $column name of column being displayed
	 */
	public function wc_add_order_shipment_status_column_content( $column ) {
		global $post;
		if ( 'shipment_status' === $column ) {
			$this->shipment_status_column_content( $post->ID );
		}
	}
	
	/**
	 * Adds 'shipment_status' column content to 'Orders' page.
	 *
	 * @param string[] $column name of column being displayed
	 */
	public function render_wc_add_order_shipment_status_column_content( $column_name, $order ) {
		if ( 'shipment_status' === $column_name ) {
			$this->shipment_status_column_content( $order->get_id() );
		}
	}

	/**
	 * Adds 'shipment_status' column content to 'Orders' page.
	 *
	 * @param string[] $column name of column being displayed
	 */
	public function shipment_status_column_content( $order_id ) {
		$tracking_items = trackship_for_woocommerce()->get_tracking_items( $order_id );
		
		$date_time_format = get_option( 'date_format' ) . ' ' . $this->get_time_format();

		if ( count( $tracking_items ) > 0 ) {
			?>
				<ul class="ts-shipment-status-list">
					<?php
					foreach ( $tracking_items as $key => $tracking_item ) {
						$row = trackship_for_woocommerce()->actions->get_shipment_row($order_id, $tracking_item['tracking_number']);
						if ( !$row ) {
							echo '<li class="tracking-item-';
							echo esc_html( $tracking_item['tracking_id'] );
							echo '">-</li>';
							continue;
						}
						$has_est_delivery = false;
						$status = $row->pending_status ? $row->pending_status : $row->shipment_status;

						$last_event_time = $row->last_event_time ? $row->last_event_time : '';
						$est_delivery_date = $row->est_delivery_date;
						$est_delivery_date1 = !empty($est_delivery_date) ? $this->get_est_delivery( $est_delivery_date ) : '';
						
						if ( 'delivered' != $status && 'return_to_sender' != $status && !empty($est_delivery_date) ) {
							$has_est_delivery = true;
						}
						?>
						<li id="shipment-item-<?php echo esc_html( $tracking_item['tracking_id'] ); ?>" class="tracking-item-<?php echo esc_html( $tracking_item['tracking_id'] ); ?>" >
							<div class="ts-shipment-status shipment-<?php echo esc_html( sanitize_title($status) ); ?> has_est_delivery_<?php echo esc_html( $has_est_delivery ? 1 : 0 ); ?>">
								<?php $class = in_array( $status, array( 'in_transit', 'on_hold', 'pre_transit', 'delivered', 'out_for_delivery', 'available_for_pickup', 'return_to_sender', 'exception', 'failure', 'unknown' ) ) ? 'open_tracking_details' : 'open_more_info_popup'; ?>
								<span style="display:block;">
									<span class="shipment-icon icon-default icon-<?php echo esc_html( $status ); ?> ast-shipment-tracking-status"> <?php echo esc_html( apply_filters( 'trackship_status_filter', $status ) ); ?></span>
									<?php if ( $has_est_delivery ) { ?>
										<span class="ts-shipment-est-delivery ft12">Est. delivery <?php echo esc_html( $est_delivery_date1 ); ?> <a class="ts4wc_track_button ft12 <?php echo esc_html( $class ); ?>" data-orderid="<?php echo esc_html( $order_id ); ?>" data-page="orders" data-tnumber="<?php echo esc_html( $tracking_item['tracking_number'] ); ?>" data-tracking_id="<?php echo esc_html( $tracking_item['tracking_id'] ); ?>" data-nonce="<?php echo esc_html( wp_create_nonce( 'tswc-' . $order_id ) ); ?>" ><?php esc_html_e( 'Track', 'trackship-for-woocommerce' ); ?></a></span>
									<?php } ?>
									<?php if ( '' != $last_event_time && !$has_est_delivery ) { ?>
										<span class="showif_has_est_delivery_0 ft12">
											<?php echo esc_html( gmdate( $date_time_format, strtotime($last_event_time) ) ); ?>
											<?php if ( in_array( $status, array( 'in_transit', 'on_hold', 'pre_transit', 'delivered', 'out_for_delivery', 'available_for_pickup', 'return_to_sender', 'exception', 'failure', 'unknown' ) ) ) { ?>
												<a class="ts4wc_track_button ft12 <?php echo esc_html( $class ); ?>" data-orderid="<?php echo esc_html( $order_id ); ?>" data-page="orders" data-tracking_id="<?php echo esc_html( $tracking_item['tracking_id'] ); ?>" data-tnumber="<?php echo esc_html( $tracking_item['tracking_number'] ); ?>" data-nonce="<?php echo esc_html( wp_create_nonce( 'tswc-' . $order_id ) ); ?>" ><?php esc_html_e( 'Track', 'trackship-for-woocommerce' ); ?></a>
											<?php } else { ?>
												<?php $tip_text = 'pending_trackship' == $status ? __( 'Pending Update is a temporary status that will display for a few minutes until we update the order with the first tracking event from the shipping provider. Please refresh the orders admin in 2-3 minutes.', 'trackship-for-woocommerce' ) : ''; ?>
												<a href="https://docs.trackship.com/docs/resources/shipment-status-reference/#trackship-status-messages" class="<?php echo 'pending_trackship' == $status ? 'trackship-tip' : ''; ?> <?php echo esc_html( $class ); ?>" title="<?php echo esc_attr($tip_text); ?>" target="_blank"><?php esc_html_e( 'more info', 'trackship-for-woocommerce' ); ?></a>
											<?php } ?>
										</span>
									<?php } ?>
								</span>
							</div>
						</li>
					<?php } ?>
				</ul>
			<?php
		} else {
			echo '–';
		}
	}
	
	/*
	* add bulk action
	* Change order status to delivered
	*/
	public function add_bulk_actions_get_shipment_status( $bulk_actions ) {
		$bulk_actions['get_shipment_status'] = 'Get Shipment Status';
		return $bulk_actions;
	}
	
	/*
	* order bulk action for get shipment status
	*/
	public function bulk_action_woocommerce_page_wc_orders ( $post_ids, $action, $type ) {
		if ( 'get_shipment_status' == $action ) {
			foreach ( $post_ids as $post_id ) {
				$this->schedule_trackship_trigger( $post_id );
			}
		}
		return $post_ids;
	}

	/*
	* order bulk action for get shipment status
	*/
	public function get_shipment_status_handle_bulk_action_edit_shop_order( $redirect_to, $action, $post_ids ) {
		if ( 'get_shipment_status' !== $action ) {
			return $redirect_to;
		}
	
		$processed_ids = array();
		$order_count = count($post_ids);
		
		foreach ( $post_ids as $post_id ) {
			$this->schedule_trackship_trigger( $post_id );
			$processed_ids[] = $post_id;
		}
	
		$redirect_to = add_query_arg( array(
			'get_shipment_status' => '1',
			'processed_count' => count( $processed_ids ),
			'processed_ids' => implode( ',', $processed_ids ),
		), $redirect_to );
		return $redirect_to;
	}
	
	/*
	* bulk shipment status action for completed order with tracking details and without shipment status
	*/
	public function bulk_shipment_status_from_settings_fun() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			exit( 'You are not allowed' );
		}
		$args = array(
			'status' => 'wc-completed',
			'limit' => 100,
			'date_created' => '>' . ( time() - 2592000 ),
			'type' => 'shop_order',
		);
		$orders = wc_get_orders( $args );
		foreach ( $orders as $order ) {
			$order_id = $order->get_id();
			$order = wc_get_order( $order_id );
			$tracking_items = trackship_for_woocommerce()->get_tracking_items( $order_id );

			if ( $tracking_items ) {
				foreach ( $tracking_items as $key => $tracking_item ) { 
					$row = trackship_for_woocommerce()->actions->get_shipment_row($order_id, $tracking_item['tracking_number']);
					//bulk shipment status action for completed order with tracking details and without shipment status
					if ( !$row ) {
						$this->schedule_trackship_trigger( $order_id );
					}
				}
			}
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
		$issue_shipments = $wpdb->get_col("
			SELECT
				order_id
				FROM {$wpdb->prefix}trackship_shipment
			WHERE 
				pending_status IN ( 'connection_issue', 'unauthorized', 'unauthorized_api_key', 'unauthorized_store', 'unauthorized_store_api_key', 'insufficient_balance' )
				AND shipping_date > NOW() - INTERVAL 30 DAY
		" );

		foreach ( $issue_shipments as $key => $shipment_id ) {
			$this->schedule_trackship_trigger( $shipment_id );
		}

		wp_send_json( ['success' => true] );
	}
	
	/*
	* The results notice from bulk action on orders
	*/
	public function shipment_status_bulk_action_admin_notice() {
		if ( empty( $_REQUEST['get_shipment_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability and nonce are verified by the enclosing handler.
			return; // Exit
		}
	
		//$count = intval( $_REQUEST['processed_count'] );
		
		echo '<div id="message" class="updated fade"><p>';
		esc_html_e( 'The shipment status updates will run in the background, please refresh the page in a few minutes.', 'trackship-for-woocommerce' );
		echo '</p></div>';
	}

	/**
	 * Add 'get_shipment_status' link to order actions select box on edit order page
	 *
	 * @since 1.0
	 * @param array $actions order actions array to display
	 * @return array
	 */
	public function add_order_meta_box_get_shipment_status_actions( $actions ) {
		// add download to CSV action
		$actions['get_shipment_status_edit_order'] = __( 'Get Shipment Status', 'trackship-for-woocommerce' );
		return $actions;
	}

	/*
	* order details meta box action
	*/
	public function process_order_meta_box_actions_get_shipment_status( $order ) {
		$this->trigger_trackship_apicall( $order->get_id() );
	}
	
	/**
	 * Add bulk filter for Shipment status in orders list
	 *
	 * @since 2.4
	 */
	public function filter_orders_by_shipment_status() {
		global $typenow;

		if ( 'shop_order' === $typenow ) {
			$this->ts_admin_shop_order_filter();
		}
	}
	
	/**
	 * Process bulk filter action for shipment status orders
	 *
	 * @since 3.0.0
	 * @param array $vars query vars without filtering
	 * @return array $vars query vars with (maybe) filtering
	 */
	public function filter_orders_by_shipment_status_query( $vars ) {
		global $typenow;
		if ( 'shop_order' === $typenow && isset( $_GET['_shop_order_shipment_status'] ) && '' != $_GET['_shop_order_shipment_status'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability and nonce are verified by the enclosing handler.
			$vars = $this->ts_admin_shop_order_filter_query($vars);
		}
		return $vars;
	}

	/**
	 * Add bulk filter for Shipment status in orders list
	 *
	 * @since 1.5.3
	 */
	public function filter_listtable_orders_by_shipment_status( $order_type, $which ) {
		if ( 'shop_order' === $order_type ) {
			$this->ts_admin_shop_order_filter();
		}
	}

	/**
	 * Process bulk filter action for shipment status orders
	 *
	 * @since 1.5.3
	 * @param array $vars query vars without filtering
	 * @return array $vars query vars with (maybe) filtering
	 */
	public function filter_listtable_orders_by_shipment_status_query( $vars ) {
		if ( isset( $_GET['_shop_order_shipment_status'] ) && '' != $_GET['_shop_order_shipment_status'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability and nonce are verified by the enclosing handler.
			$vars = $this->ts_admin_shop_order_filter_query($vars);
		}
		return $vars;
	}

	public function ts_admin_shop_order_filter() {
		$terms = array(
			'pending_trackship' => (object) array( 'term' => __( 'Pending Update', 'trackship-for-woocommerce' ) ),
			'unknown' => (object) array( 'term' => __( 'Unknown', 'trackship-for-woocommerce' ) ),
			'pre_transit' => (object) array( 'term' => __( 'Pre Transit', 'trackship-for-woocommerce' ) ),
			'in_transit' => (object) array( 'term' => __( 'In Transit', 'trackship-for-woocommerce' ) ),
			'available_for_pickup' => (object) array( 'term' => __( 'Available For Pickup', 'trackship-for-woocommerce' ) ),
			'out_for_delivery' => (object) array( 'term' => __( 'Out For Delivery', 'trackship-for-woocommerce' ) ),
			'delivered' => (object) array( 'term' => __( 'Delivered', 'trackship-for-woocommerce' ) ),
			'failure' => (object) array( 'term' => __( 'Delivery Failure', 'trackship-for-woocommerce' ) ),
			'cancelled' => (object) array( 'term' => __( 'Cancelled', 'trackship-for-woocommerce' ) ),
			'carrier_unsupported' => (object) array( 'term' => __( 'Carrier Unsupported', 'trackship-for-woocommerce' ) ),
			'return_to_sender' => (object) array( 'term' => __( 'Return To Sender', 'trackship-for-woocommerce' ) ),
			'exception' => (object) array( 'term' => __( 'Exception', 'trackship-for-woocommerce' ) ),
			'invalid_tracking' => (object) array( 'term' => __( 'Invalid Tracking', 'trackship-for-woocommerce' ) ),
		);

		?>
		<select name="_shop_order_shipment_status" id="dropdown_shop_order_shipment_status">
			<option value=""><?php esc_html_e( 'Filter by shipment status', 'trackship-for-woocommerce' ); ?></option>
			<?php foreach ( $terms as $value => $term ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php /* phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter; nothing is written. */ echo esc_attr( isset( $_GET['_shop_order_shipment_status'] ) ? selected( $value, sanitize_text_field( wp_unslash( $_GET['_shop_order_shipment_status'] ) ), false ) : '' ); ?>>
					<?php printf( '%1$s', esc_html( $term->term ) ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public function ts_admin_shop_order_filter_query ( $vars ) {
		$vars['meta_key'] = 'ts_shipment_status'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a meta lookup is the only way to find orders by shipment.
		$vars['meta_value'] = isset($_GET['_shop_order_shipment_status']) ? sanitize_text_field( wp_unslash( $_GET['_shop_order_shipment_status'] ) ) : ''; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value,WordPress.Security.NonceVerification.Recommended -- a meta lookup is the only way to find orders by shipment; capability and nonce are verified by the enclosing handler.
		$vars['meta_compare'] = 'LIKE';
		return $vars;
	}

	/*
	* filter for shipment status
	*/
	public function trackship_status_filter_func( $status ) {
		switch ($status) {
			case 'in_transit':
				$status = __( 'In Transit', 'trackship-for-woocommerce' );
				break;
			case 'on_hold':
				$status = __( 'On Hold', 'trackship-for-woocommerce' );
				break;
			case 'pre_transit':
				$status = __( 'Pre Transit', 'trackship-for-woocommerce' );
				break;
			case 'delivered':
				$status = __( 'Delivered', 'trackship-for-woocommerce' );
				break;
			case 'out_for_delivery':
				$status = __( 'Out For Delivery', 'trackship-for-woocommerce' );
				break;
			case 'available_for_pickup':
				$status = __( 'Available For Pickup', 'trackship-for-woocommerce' );
				break;
			case 'return_to_sender':
				$status = __( 'Return To Sender', 'trackship-for-woocommerce' );
				break;
			case 'exception':
				$status = __( 'Exception', 'trackship-for-woocommerce' );
				break;
			case 'failure':
				$status = __( 'Delivery Failure', 'trackship-for-woocommerce' );
				break;
			case 'unknown':
				$status = __( 'Unknown', 'trackship-for-woocommerce' );
				break;
			case 'shipped':
				$status = __( 'Shipped', 'trackship-for-woocommerce' );
				break;
			case 'label_cancelled':
				$status = __( 'Label Cancelled', 'trackship-for-woocommerce' );
				break;
			case 'invalid_tracking':
				$status = __( 'Invalid Tracking', 'trackship-for-woocommerce' );
				break;
			case 'invalid_carrier':
				$status = __( 'Invalid Carrier', 'trackship-for-woocommerce' );
				break;
			case 'pending_trackship':
				$status = __( 'Pending Update', 'trackship-for-woocommerce' );
				break;
			case 'pending':
				$status = __( 'Shipped', 'trackship-for-woocommerce' );
				break;
			case 'carrier_unsupported':
				$status = __( 'Carrier Unsupported', 'trackship-for-woocommerce' );
				break;
			case 'unauthorized':
				$status = __( 'Unauthorized', 'trackship-for-woocommerce' );
				break;
			case 'deleted':
				$status = __( 'Deleted', 'trackship-for-woocommerce' );
				break;
			case 'insufficient_balance':
				$status = __( 'Insufficient Balance', 'trackship-for-woocommerce' );
				break;
			case 'connection_issue':
				$status = __( 'Connection Issue', 'trackship-for-woocommerce' );
				break;
			case 'ssl_error':
				$status = __( 'SSL Error', 'trackship-for-woocommerce' );
				break;
			case 'expired':
				$status = __( 'Expired', 'trackship-for-woocommerce' );
				break;
			case 'missing_order_id':
				$status = __( 'Order id not found', 'trackship-for-woocommerce' );
				break;
			case 'missing_tracking':
				$status = __( 'Tracking number not found', 'trackship-for-woocommerce' );
				break;
			case 'missing_carrier':
				$status = __( 'Shipping provider not found', 'trackship-for-woocommerce' );
				break;
			case 'unauthorized_api_key':
				$status = __( 'User not found for this key', 'trackship-for-woocommerce' );
				break;
			case 'unauthorized_store':
				$status = __( 'Store is not Connected to TrackShip', 'trackship-for-woocommerce' );
				break;
			case 'unauthorized_store_api_key':
				$status = __( 'Store is connected with different account', 'trackship-for-woocommerce' );
				break;
		}
		return $status;
	}
	
	/*
	* filter for shipment status icon
	*/
	public function trackship_status_icon_filter_func( $html, $status ) {
		switch ($status) {
			case 'in_transit':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'on_hold':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'pre_transit':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'delivered':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'out_for_delivery':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'available_for_pickup':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'return_to_sender':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'failure':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'unknown':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'pending_trackship':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'invalid_user_key':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'carrier_unsupported':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'invalid_tracking':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			case 'invalid_carrier':
				$html = '<span class="shipment-icon icon-' . $status . '">';
				break;
			default:
				$html = '<span class="shipment-icon icon-default">';
				break;

		}
		return $html;
	}

	/*
	* update all shipment status email status
	*/
	public function update_shipment_status_email_status_cb() {
		check_ajax_referer( 'tswc_shipment_status_email', 'security' );
		$settings_data = wc_clean( wp_unslash( $_POST['settings_data'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() is WooCommerce's recursive sanitiser.
		$status = wc_clean( wp_unslash( $_POST['status'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() is WooCommerce's recursive sanitiser.
		$enable_status_email = wc_clean( wp_unslash( $_POST['enable_status_email'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() is WooCommerce's recursive sanitiser.

		$p_id = isset( $_POST['id'] ) ? wc_clean( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() is WooCommerce's recursive sanitiser.

		if ( 'trackship_email_settings' == $settings_data ) {
			update_trackship_email_settings( $status, 'enable', $enable_status_email );
		}
		
		if ( in_array( $settings_data, array( 'late_shipments_email_settings', 'exception_admin_email', 'on_hold_admin_email' ) ) ) {
			update_trackship_settings( $p_id, $enable_status_email );
			$Late_Shipments = new WC_TrackShip_Late_Shipments();
			$Late_Shipments->remove_cron();
			$Late_Shipments->setup_cron();

			$Exception_Shipments = new WC_TrackShip_Exception_Shipments();
			$Exception_Shipments->remove_cron();
			$Exception_Shipments->setup_cron();

			$On_Hold_Shipments = new WC_TrackShip_On_Hold_Shipments();
			$On_Hold_Shipments->remove_cron();
			$On_Hold_Shipments->setup_cron();
		}
		wp_send_json_success();
	}
	
	/*
	* update all shipment status email status
	*/
	public function update_all_shipment_status_delivered_cb() {
		check_ajax_referer( 'all_status_delivered', 'security' );
		$all_status = isset( $_POST['shipment_status_delivered'] ) ? wc_clean( wp_unslash( $_POST['shipment_status_delivered'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() is WooCommerce's recursive sanitiser.
		update_option( 'all-shipment-status-delivered', $all_status );
		exit;
	}

	public function get_date_format() {
		$wp_date_format = get_option( 'date_format' );
		
		switch ($wp_date_format) {
			case 'd/m/Y':
				$date_format = 'd/m';
				break;
			case 'm/d/Y':
				$date_format = 'm/d';
				break;
			case 'Y-m-d':
				$date_format = 'm-d';
				break;
			case 'F j, Y':
				$date_format = 'F j';
				break;
			default:
				$date_format = 'm/d';
		}
		return $date_format;
	}

	public function get_time_format() {
		return get_option('time_format');
	}
	
	/**
	 * Label an estimated delivery date, saying "Today" when it is the store's own date.
	 *
	 * est_delivery_date is a DATE column -- a calendar date carrying no time and no
	 * zone -- so it is read back in the frame it was written in and never shifted.
	 * "Today", though, has to mean today where the store is. This read the server's
	 * UTC clock, so a store west of Greenwich began labelling tomorrow's delivery
	 * "Today" the moment UTC rolled over: from 4pm local in America/Los_Angeles.
	 *
	 * The two dates are compared as Y-m-d so the answer does not depend on the display
	 * format the store has chosen.
	 *
	 * @param string $est_delivery_date Estimated delivery date, Y-m-d.
	 * @return string The formatted date, 'Today', or '' if the date cannot be read.
	 */
	public function get_est_delivery( $est_delivery_date ) {
		$timestamp = strtotime( $est_delivery_date );

		if ( ! $timestamp ) {
			return '';
		}

		if ( wp_date( 'Y-m-d' ) === gmdate( 'Y-m-d', $timestamp ) ) {
			return 'Today';
		}

		return gmdate( $this->get_date_format(), $timestamp );
	}
	
	/**
	 * Shipment tracking info html in orders details page
	 */
	public function display_shipment_tracking_info( $order_id, $item ) {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability and nonce are verified by the enclosing handler.

		$dokan = function_exists('dokan_is_seller_dashboard') && dokan_is_seller_dashboard() ? true : false;

		$order = wc_get_order( $order_id );
		$tracking_id = $item['tracking_id'];
		$tracking_number = $item['tracking_number'];
		$row = trackship_for_woocommerce()->actions->get_shipment_row($order_id, $tracking_number);

		$tracking_items = trackship_for_woocommerce()->get_tracking_items( $order_id );
		if ( count( $tracking_items ) < 1 ) {
			return;
		}

		$date_time_format = get_option( 'date_format' ) . ' ' . $this->get_time_format();
		
		if ( $row ) {
			$has_est_delivery = false;
			
			$status = $row->pending_status ? $row->pending_status : $row->shipment_status;
			$last_event_time = $row->last_event_time ? $row->last_event_time : '';
			
			$est_delivery_date = $row->est_delivery_date;
			$est_delivery_date1 = !empty($est_delivery_date) ? $this->get_est_delivery( $est_delivery_date ) : '';
			
			if ( 'delivered' != $status && 'return_to_sender' != $status && !empty($est_delivery_date) ) {
				$has_est_delivery = true;
			}
			$class = in_array( $status, array( 'in_transit', 'on_hold', 'pre_transit', 'delivered', 'out_for_delivery', 'available_for_pickup', 'return_to_sender', 'exception', 'failure', 'unknown' ) ) ? 'open_tracking_details' : 'open_more_info_popup';
			?>
			<div class="ts-shipment-status-div">
				<span class="ts-shipment-status shipment-<?php echo esc_html( sanitize_title($status) ); ?>">

					<span class="shipment-icon icon-default icon-<?php echo esc_html( $status ); ?>" >
						<strong><?php echo esc_html( apply_filters('trackship_status_filter', $status) ); ?></strong>
					</span>
					<?php if ( '' != $last_event_time && !$has_est_delivery ) { ?>
						<span class="ts-last-event-date">
							<?php
							esc_html_e( 'Last event date: ', 'trackship-for-woocommerce' );
							echo esc_html( gmdate( $date_time_format, strtotime($last_event_time) ) );
							if ( !$dokan ) {
								?>
								<?php if ( in_array( $status, array( 'in_transit', 'on_hold', 'pre_transit', 'delivered', 'out_for_delivery', 'available_for_pickup', 'return_to_sender', 'exception', 'failure', 'unknown' ) ) ) { ?>
									<a class="ts4wc_track_button ft12 <?php echo esc_html( $class ); ?>" data-page="<?php echo esc_html( $page ); ?>" data-orderid="<?php echo esc_html( $order_id ); ?>" data-tracking_id="<?php echo esc_html( $tracking_id ); ?>" data-tnumber="<?php echo esc_html( $tracking_number ); ?>" data-nonce="<?php echo esc_html( wp_create_nonce( 'tswc-' . $order_id ) ); ?>"><?php esc_html_e( 'Track', 'trackship-for-woocommerce' ); ?></a>
								<?php } else { ?> 
									<?php $tip_text = 'pending_trackship' == $status ? __( 'Pending Update is a temporary status that will display for a few minutes until we update the order with the first tracking event from the shipping provider. Please refresh the orders admin in 2-3 minutes.', 'trackship-for-woocommerce' ) : ''; ?>

									<a href="https://docs.trackship.com/docs/resources/shipment-status-reference/#trackship-status-messages" class="<?php echo 'pending_trackship' == $status ? 'trackship-tip' : ''; ?> <?php echo esc_html( $class ); ?>" title="<?php echo esc_html($tip_text); ?>" target="_blank"><?php esc_html_e( 'more info', 'trackship-for-woocommerce' ); ?></a> 
								<?php } ?>
							<?php } ?>
						</span>
					<?php } ?>
					<?php if ( !$dokan ) { ?>
						<?php if ( $has_est_delivery ) { ?>
							<span class="ts-shipment-est-delivery ft12">Est. delivery <?php echo esc_html( $est_delivery_date1 ); ?> <a class="ts4wc_track_button ft12 <?php echo esc_html( $class ); ?>" data-orderid="<?php echo esc_html( $order_id ); ?>" data-tnumber="<?php echo esc_html( $tracking_number ); ?>" data-tracking_id="<?php echo esc_html( $tracking_id ); ?>" data-nonce="<?php echo esc_html( wp_create_nonce( 'tswc-' . $order_id ) ); ?>"> <?php esc_html_e( 'Track', 'trackship-for-woocommerce' ); ?></a></span>
						<?php } ?>
						<?php $log_url = add_query_arg( array( 'page' => 'trackship-logs', 's' => $tracking_number ), admin_url('admin.php') ); ?>
						<span class="view_shipment_log"><a href="<?php echo esc_url($log_url); ?>"><?php esc_html_e( 'View Shipment log', 'trackship-for-woocommerce' ); ?></a></span>
					<?php } ?>
				</span>
			</div>
		<?php } else { ?>
			<?php
			$tracking_provider = ! empty( $item['formatted_tracking_provider'] ) ? $item['formatted_tracking_provider'] : ( !empty( $item['tracking_provider'] ) ? $item['tracking_provider'] : $item['custom_tracking_provider'] ) ;
			$tracking_provider = apply_filters( 'convert_provider_name_to_slug', $tracking_provider ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
			
			/**
			 * Filters whether tracking data should be sent to TrackShip for this shipment.
			 *
			 * Return false to exclude the order/provider from TrackShip entirely — no tracking
			 * is sent, no notifications fire, and no tracking credit is used.
			 *
			 * @param bool $bool Whether to send the shipment to TrackShip. Default true.
			 * @param string $tracking_provider Shipping provider slug.
			 * @param int $order_id WooCommerce order id.
			 */
			$bool = apply_filters( 'exclude_to_send_data_for_provider', true, $tracking_provider, $order_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
			if ( !$bool ) {
				return;
			}

			$valid_order_statuses = get_trackship_settings( 'trackship_trigger_order_statuses', ['completed', 'partial-shipped', 'shipped'] ); // Valid order statuses for send tracking number to TrackShip
			$cond = in_array( $order->get_status(), $valid_order_statuses ) ? true : false;
			$title = '';

			if ( !$cond ) {

				$order_statuses = wc_get_order_statuses(); // Wc order statuses
				foreach ( $valid_order_statuses as $slug => $status_name ) {
					$valid_order_statuses[$slug] = $order_statuses[ 'wc-' . $status_name ]; // Convert status slug to status name
				}
				$valid_order_statuses[array_key_last($valid_order_statuses)] = count($valid_order_statuses) > 1 ? 'and ' . $valid_order_statuses[array_key_last($valid_order_statuses)] : $valid_order_statuses[ array_key_last($valid_order_statuses) ];
				$valid_statuses = implode( ', ', $valid_order_statuses ); // Array to string
				$title = 'Get shipment status only available for the ' . $valid_statuses . ' order statuses';

			}
			?>
			<button type="button" class="button <?php echo !$cond ? 'ts-custom-tool-tip disabled' : 'metabox_get_shipment_status'; ?>" <?php echo !$cond ? 'title="' . esc_attr($title) . '"' : ''; ?>><?php esc_html_e( 'Get Shipment Status', 'trackship-for-woocommerce' ); ?></button>
			<input type="hidden" id="get_shipment_nonce" value="<?php echo esc_html( wp_create_nonce( 'tswc-' . $order_id ) ); ?>">
			<div class="ts-shipment-status-div temp-pending_trackship" style="display:none;">
				<span class="open_tracking_details ts-shipment-status shipment-pending_trackship" data-orderid="<?php echo esc_html( $order_id ); ?>" data-tracking_id="<?php echo esc_html( $tracking_id ); ?>" >
					<span class="shipment-icon icon-pending_trackship">
						<strong><?php echo esc_html( apply_filters( 'trackship_status_filter', 'pending_trackship' ) ); ?></strong>
					</span>
				</span>
			</div>
			<?php
		}
	}

	/**
	 * Delete tracking information from TrackShip when tracking deleted from AST
	 * Delete tracking information from shipment table when tracking deleted from AST
	 */
	public function delete_tracking_number_from_trackship( $tracking_items, $tracking_id, $order_id ) {
		global $wpdb;
		$shipment_table = $wpdb->prefix . 'trackship_shipment';
		$shipment_meta_table = $wpdb->prefix . 'trackship_shipment_meta';

		if ( is_trackship_connected() ) {
			foreach ( $tracking_items as $tracking_item ) {
				if ( $tracking_item['tracking_id'] == $tracking_id ) {
					$tracking_number = $tracking_item['tracking_number'];
					$tracking_provider = $tracking_item['tracking_provider'];
					$api = new WC_TrackShip_Api_Call();
					$api->delete_tracking_number_from_trackship( $order_id, $tracking_number, $tracking_provider );
					$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trackship_shipment WHERE order_id = %d", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.

					$wpdb->delete( $shipment_table, array( 'order_id' => $order_id, 'tracking_number' => $tracking_number ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
					$wpdb->delete( $shipment_meta_table, array( 'meta_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
				}
			}
		}
	}
	
	/*
	* Delete Shipment row when order is permanently delete
	*
	* @since 1.4.9
	*/
	public function delete_shipment_row_table( $post_id ) {
		$order_id = (int) $post_id;
		global $wpdb;
		$shipment_table = $wpdb->prefix . 'trackship_shipment';
		$shipment_meta_table = $wpdb->prefix . 'trackship_shipment_meta';

		$ids = $wpdb->get_results( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}trackship_shipment WHERE order_id = %d", $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.

		$wpdb->delete( $shipment_table, array( 'order_id' => $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
		foreach ( $ids as $id) {
			$wpdb->delete( $shipment_meta_table, array( 'meta_id' => $id['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
		}
	}

	/**
	 * Code for check if order id is delivered or not
	*/
	public function is_all_shipments_delivered( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( 'partial-shipped' == $order->get_status() ) {
			return false;
		}
		
		$rows = trackship_for_woocommerce()->actions->get_shipment_rows( $order_id );
		foreach ( (array) $rows as $row ) {
			$status = isset( $row->shipment_status ) ? $row->shipment_status : '';
			if ( 'delivered' != $status ) {
				return false;
			}
		}
		return true;
	}
	
	/**
	 * Code for check if tracking number in order is delivered or not
	*/
	public function check_tracking_delivered( $order_id ) {
		$delivered_status_enabled = get_trackship_settings( 'ts_delivered_status', 1 );
		if ( ! $delivered_status_enabled ) {
			return;
		}
		$delivered = true;

		$rows = trackship_for_woocommerce()->actions->get_shipment_rows( $order_id );
		foreach ( (array) $rows as $row ) {
			$status = isset( $row->shipment_status ) ? $row->shipment_status : '';
			if ( 'delivered' != $status ) {
				$delivered = false;
				break;
			}
		}

		if ( count( (array) $rows ) > 0 && true == $delivered ) {
			// trigger order delivered
			$order = wc_get_order( $order_id );
			$order_status = $order->get_status();
			$fulfillments = [];
			if ( trackship_for_woocommerce()->is_active_fulfillments() ) {
				$fulfillments = trackship_for_woocommerce()->fulfillment->get_fulfillments_by_order_id( $order_id );
				if ( $fulfillments ) {
					$has_pending_items = trackship_for_woocommerce()->fulfillment->has_pending_items( $order_id );
					if ( $has_pending_items ) {
						return;
					}
				}
			}
			
			if ( in_array( $order_status, apply_filters( 'allowed_order_status_for_delivered', array( 'completed', 'updated-tracking', 'shipped' ) ) ) || $fulfillments ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
				$order->update_status( 'delivered' );
			}
		}
	}
	
	/**
	* Create tracking page after store is connected
	*/
	public function create_tracking_page() {
		if ( version_compare( get_option( 'wc_advanced_shipment_tracking_ts_page' ), '1.0', '<' ) ) {
			$new_page_title = 'Shipment Tracking';
			$new_page_slug = 'ts-shipment-tracking';
			$new_page_content = '[trackship-track-order]';
			//don't change the code below, unless you know what you're doing
			// get_page_by_title() was deprecated in WordPress 6.2
			$page_check = get_posts( array(
				'post_type'              => 'page',
				'title'                  => $new_page_title,
				'post_status'            => 'any',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			) );

			if ( empty( $page_check ) ) {
				$new_page = array(
					'post_type' => 'page',
					'post_title' => $new_page_title,
					'post_name' => $new_page_slug,
					'post_content' => $new_page_content,
					'post_status' => 'publish',
					'post_author' => 1,
				);
				$new_page_id = wp_insert_post($new_page);
				update_trackship_settings( 'tracking_page_id', $new_page_id );
			}
			update_option( 'wc_advanced_shipment_tracking_ts_page', '1.0');
		}
	}
	
	/*
	* Return option value for customizer
	*/
	public function get_option_value_from_array( $array, $key, $default_value = '' ) {
		$array_data = get_option($array);
		$value = '';
		
		if ( isset( $array_data[$key] ) ) {
			$value = $array_data[$key];
		}
		
		if ( '' == $value ) {
			$value = $default_value;
		}
		return $value;
	}

	/*
	* Return checkbox option value for customizer
	*/
	public function get_checkbox_option_value_from_array( $array, $key, $default_value) {
		$array_data = get_option($array);
		$value = '';
		
		if ( isset( $array_data[$key] ) ) {
			$value = $array_data[$key];
			return $value;
		}
		if ( '' == $value ) {
			$value = $default_value;
		}
		return $value;
	}


	/**
	 * Determine whether an order should be considered "shipped" for TrackShip.
	 *
	 * Logic priority:
	 * 1. If WooCommerce Fulfillment exists → directly treat as shipped.
	 * 2. Otherwise, validate order status against TrackShip settings.
	 * 3. Finally, ensure the order actually has tracking items.
	 *
	 * @param bool	$bool Incoming value (ignored in our logic).
	 * @param WC_Order $order WooCommerce order object.
	 *
	 * @return bool True if the order qualifies as shipped, false otherwise.
	 */
	public function maybe_order_shipped( $bool, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		$order_id = $order->get_id();

		// 1. Fulfillments: If WooCommerce Fulfillment already exists for this order
		$fulfillments = trackship_for_woocommerce()->fulfillment->get_fulfillments_by_order_id( $order_id );
		if ( ! empty( $fulfillments ) ) {
			return true;
		}

		// 2. Check order status against TrackShip’s allowed trigger statuses.
		$valid_order_statuses = get_trackship_settings( 'trackship_trigger_order_statuses', array( 'completed', 'partial-shipped', 'shipped' ) );
		$status = $order->get_status();
		$status_ok = in_array( $status, $valid_order_statuses, true ) || ( 'delivered' == $status );

		if ( ! $status_ok ) {
			return false;
		}

		// 3. If the order has tracking info
		$tracking_items = trackship_for_woocommerce()->get_tracking_items( $order_id );

		if ( ! empty( $tracking_items ) ) {
			return true;
		}

		// No fulfillment, no valid status OR no tracking → not shipped.
		return false;
	}

	/*
	 * order status change
	 * schedule to trigger trackship
	*/
	public function schedule_when_order_status_changed( $order_id, $order ) {
		$this->trigger_trackship_apicall( $order_id );
	}
	
	/*
	 * schedule trackship trigger in action scheduler
	*/
	public function schedule_trackship_trigger( $order_id ) {
		$order = wc_get_order( $order_id );
		$order_shipped = apply_filters( 'is_order_shipped', false, $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
		if ( $order_shipped ) {
			as_schedule_single_action( time() + 1, 'trackship_tracking_apicall', array( $order_id ), 'TrackShip' );
			$this->set_temp_pending( $order_id );
			return true;
		}
		return false;
	}
	
	public function set_temp_pending( $order_id ) {
		
		$tracking_items = trackship_for_woocommerce()->get_tracking_items( $order_id, false );
		//echo '<pre>';print_r($tracking_items);echo '</pre>';
		
		foreach ( $tracking_items as $key => $tracking_item ) {
			$row = trackship_for_woocommerce()->actions->get_shipment_row( $order_id , $tracking_item['tracking_number'] );

			if ( isset($row->shipment_status) && 'delivered' == $row->shipment_status ) {
				continue;
			}

			if ( isset( $tracking_item['tracking_provider'] ) && '' != $tracking_item['tracking_provider'] ) {
				$tracking_provider = $tracking_item['tracking_provider'];
			} else {
				$tracking_provider = $tracking_item['custom_tracking_provider'];
			}
			$tracking_provider = apply_filters( 'convert_provider_name_to_slug', $tracking_provider ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
			
			/**
			 * Filters whether tracking data should be sent to TrackShip for this shipment.
			 *
			 * Return false to exclude the order/provider from TrackShip entirely — no tracking
			 * is sent, no notifications fire, and no tracking credit is used.
			 *
			 * @param bool $bool Whether to send the shipment to TrackShip. Default true.
			 * @param string $tracking_provider Shipping provider slug.
			 * @param int $order_id WooCommerce order id.
			 */
			$bool = apply_filters( 'exclude_to_send_data_for_provider', true, $tracking_provider, $order_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
			if ( !$bool ) {
				continue;
			}

			// set temp pending in shipment table 
			$args = array(
				'pending_status' => 'pending_trackship',
				'fulfillment_id' => $tracking_item['fulfillment_id'] ?? '',
				'shipping_provider'	=> $tracking_provider,
			);
			trackship_for_woocommerce()->actions->update_shipment_data( $order_id, $tracking_item['tracking_number'], $args );
		}
	}
	
	/*
	* trigger trackship api call
	*/
	public function trigger_trackship_apicall( $order_id ) {
		$order = wc_get_order( $order_id );
		$order_shipped = apply_filters( 'is_order_shipped', false, $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
		if ( $order_shipped ) {
			$api = new WC_TrackShip_Api_Call();
			$api->get_trackship_apicall( $order_id );
		}
	}

	/*
	* trigger when order status changed to shipped or completed or update tracking
	* param $order_id
	*/
	public function schedule_while_adding_tracking( $order_id ) {
		$this->schedule_trackship_trigger( $order_id );
	}

	/*
	* Get formated order id
	*/
	public function get_formated_order_id( $order_id ) {
		
		if ( is_plugin_active( 'custom-order-numbers-for-woocommerce/custom-order-numbers-for-woocommerce.php' ) || is_plugin_active( 'custom-order-numbers-for-woocommerce-pro/custom-order-numbers-for-woocommerce-pro.php' ) ) {
			$alg_wc_custom_order_numbers_enabled = get_option( 'alg_wc_custom_order_numbers_enabled' );

			if ( 'yes' == $alg_wc_custom_order_numbers_enabled ) {
				$args = array(
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a meta lookup is the only way to find orders by shipment.
						'relation'	=> 'OR',
						array(
							'key'	=> '_alg_wc_custom_order_number',
							'value'	=> $order_id
						),
						array(
							'key'	=> '_alg_wc_full_custom_order_number',
							'value'	=> $order_id
						),
					),
					'meta_key' => '_alg_wc_full_custom_order_number', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a meta lookup is the only way to find orders by shipment.
					'meta_value' => $order_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a meta lookup is the only way to find orders by shipment.
					'return' => 'ids',
					'limit' => 1
				);
				$orders = wc_get_orders($args);
				if ( !empty($orders) ) {
					list( $order_id ) = $orders;
				}
			}
		}

		if ( is_plugin_active( 'woocommerce-sequential-order-numbers/woocommerce-sequential-order-numbers.php' ) ) {
			$s_order_id = wc_sequential_order_numbers()->find_order_by_order_number( $order_id );
			if ( $s_order_id ) {
				$order_id = $s_order_id;
			}
		}

		if ( is_plugin_active( 'woocommerce-sequential-order-numbers-pro/woocommerce-sequential-order-numbers-pro.php' ) ) {

			$s_order_id = wc_seq_order_number_pro()->find_order_by_order_number( $order_id );
			if ( $s_order_id ) {
				$order_id = $s_order_id;
			}
		}
		
		if ( is_plugin_active( 'woocommerce-jetpack/woocommerce-jetpack.php' ) || is_plugin_active( 'booster-plus-for-woocommerce/booster-plus-for-woocommerce.php' ) ) {

			$wcj_order_numbers_enabled = get_option( 'wcj_order_numbers_enabled' );
			// Get prefix and suffix options
			$prefix = do_shortcode( get_option( 'wcj_order_number_prefix', '' ) );
			$prefix .= date_i18n( get_option( 'wcj_order_number_date_prefix', '' ) );
			$suffix = do_shortcode( get_option( 'wcj_order_number_suffix', '' ) );
			$suffix .= date_i18n( get_option( 'wcj_order_number_date_suffix', '' ) );

			// Ignore suffix and prefix from search input
			$search_no_suffix = preg_replace( "/\A{$prefix}/i", '', $order_id );
			$search_no_suffix_and_prefix = preg_replace( "/{$suffix}\z/i", '', $search_no_suffix );
			$final_search = empty( $search_no_suffix_and_prefix ) ? $order_id : $search_no_suffix_and_prefix;

			if ( 'yes' == $wcj_order_numbers_enabled ) {
				if ( 'no' == get_option( 'wcj_order_number_sequential_enabled' ) ) {
					$order_id = $final_search;
				} else {
					$args = array(
						'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a meta lookup is the only way to find orders by shipment.
							array(
								'key'	=> '_wcj_order_number',
								'value'	=> $final_search
							),
						),
						'meta_key' => '_wcj_order_number', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a meta lookup is the only way to find orders by shipment.
						'meta_value' => $final_search, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a meta lookup is the only way to find orders by shipment.
						'return' => 'ids',
						'limit' => 1
					);
					$orders = wc_get_orders($args);
					if ( !empty($orders) ) {
						list( $order_id ) = $orders;
					}
				}
			}
		}

		if ( is_plugin_active( 'wp-lister-amazon/wp-lister-amazon.php' ) ) {
			$wpla_use_amazon_order_number = get_option( 'wpla_use_amazon_order_number' );
			if ( 1 == $wpla_use_amazon_order_number ) {
				$args = array(
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a meta lookup is the only way to find orders by shipment.
						array(
							'key'	=> '_wpla_amazon_order_id',
							'value'	=> $order_id
						),
					),
					'meta_key' => '_wpla_amazon_order_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a meta lookup is the only way to find orders by shipment.
					'meta_value' => $order_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a meta lookup is the only way to find orders by shipment.
					'return' => 'ids',
					'limit' => 1
				);
				$orders = wc_get_orders($args);
				if ( !empty($orders) ) {
					list( $order_id ) = $orders;
				}
			}
		}

		if ( is_plugin_active( 'wp-lister/wp-lister.php' ) || is_plugin_active( 'wp-lister-for-ebay/wp-lister.php' ) ) {
			$args = array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a meta lookup is the only way to find orders by shipment.
					'relation'	=> 'OR',
					array(
						'key'	=> '_ebay_extended_order_id',
						'value'	=> $order_id
					),
					array(
						'key'	=> '_ebay_order_id',
						'value'	=> $order_id
					),
				),
				'return' => 'ids',
				'limit' => 1
			);
			$orders = wc_get_orders($args);
			if ( !empty($orders) ) {
				list( $order_id ) = $orders;
			}
		}

		if ( is_plugin_active( 'yith-woocommerce-sequential-order-number-premium/init.php' ) ) {
			$args = array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a meta lookup is the only way to find orders by shipment.
					array(
						'key'	=> '_ywson_custom_number_order_complete',
						'value'	=> $order_id
					),
				),
				'meta_key' => '_ywson_custom_number_order_complete', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a meta lookup is the only way to find orders by shipment.
				'meta_value' => $order_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a meta lookup is the only way to find orders by shipment.
				'return' => 'ids',
				'limit' => 1
			);
			$orders = wc_get_orders($args);
			if ( !empty($orders) ) {
				list( $order_id ) = $orders;
			}
		}

		if ( is_plugin_active( 'wt-woocommerce-sequential-order-numbers/wt-advanced-order-number.php' ) ) {
			$args = array(
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a meta lookup is the only way to find orders by shipment.
					array(
						'key'	=> '_order_number',
						'value'	=> $order_id,
					),
				),
				'meta_key' => '_order_number', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a meta lookup is the only way to find orders by shipment.
				'meta_value' => $order_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a meta lookup is the only way to find orders by shipment.
				'return' => 'ids',
				'limit' => 1
			);
			$orders = wc_get_orders($args);
			if ( !empty($orders) ) {
				list( $order_id ) = $orders;
			}
		}

		return apply_filters( 'trackship_formated_order_id', $order_id );
	}

	public function update_shipment_data( $order_id, $tracking_number, $args = array(), $args2 = array() ) {
		global $wpdb;
		$shipment_table = $wpdb->prefix . 'trackship_shipment';
		$shipment_meta = $wpdb->prefix . 'trackship_shipment_meta';
		$row = trackship_for_woocommerce()->actions->get_shipment_row( $order_id, $tracking_number );
		$query = [];
		
		$logger = wc_get_logger();
		$context = array( 'source' => 'trackship_database_update_error' );
		
		if ( $row ) {
			//update
			// main table
			if ( $args ) {
				$where = array(
					'order_id'			=> $order_id,
					'tracking_number'	=> $tracking_number,
				);
				if ( isset($args2['tracking_events']) && $args2['tracking_events'] && isset($args['last_event_time']) && $args['last_event_time'] ) {
					$row->tracking_events = $args2['tracking_events'];
					$row->last_event_time = $args['last_event_time'];
					$shipment_length = trackship_for_woocommerce()->shipments->get_shipment_length( $row );
					if ($shipment_length) {
						$args['shipping_length'] = $shipment_length;
						$args['ship_length_updated'] = gmdate('Y-m-d');
					}
				}
				$query['shipment_update'] = $wpdb->update( $shipment_table, $args, $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
				if ( false === $query['shipment_update'] ) {
					$query['shipment_update_error'] = $wpdb->last_error;
					$content = $wpdb->last_error . ' for the Query ' . $wpdb->last_query;
					$logger->error( "trackship_database_update_error \n" . $content . "\n", $context );
				}
			}
			//meta table
			if ( $args2 ) {
				$where2 = array(
					'meta_id' => $row->id,
				);
				$query['shipment_meta_update'] = $wpdb->update( $shipment_meta, $args2, $where2 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
				if ( false === $query['shipment_meta_update'] ) {
					$query['shipment_meta_update_error'] = $wpdb->last_error;
					$content = $wpdb->last_error . ' for the Query ' . $wpdb->last_query;
					$logger->error( "trackship_database_update_error \n" . $content . "\n", $context );
				}
			}

		} else {
			//insert
			// main table
			$args['order_id'] = $order_id;
			$args['order_number'] = wc_get_order( $order_id )->get_order_number();
			$args['tracking_number'] = $tracking_number;
			$args['shipping_date'] = gmdate('Y-m-d');
			$query['shipment_insert'] = $wpdb->insert( $shipment_table, $args ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own tables have no WP API.
			if ( false === $query['shipment_insert'] ) {
				$query['shipment_insert_error'] = $wpdb->last_error;
				$content = $wpdb->last_error . ' for the Query ' . $wpdb->last_query;
				$logger->error( "trackship_database_update_error \n" . $content . "\n", $context );
			}
			$id = $wpdb->insert_id;

			if ( $id ) {
				//meta table
				$data2 = [
					'meta_id'	=> $id
				];
				$query['shipment_meta_insert'] = $wpdb->insert( $shipment_meta, $data2 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own tables have no WP API.
				if ( false === $query['shipment_meta_insert'] ) {
					$query['shipment_meta_insert_error'] = $wpdb->last_error;
					$content = $wpdb->last_error . ' for the Query ' . $wpdb->last_query;
					$logger->error( "trackship_database_update_error \n" . $content . "\n", $context );
				}
			}
		}
		return $query;
	}

	public function update_notification_table ( $args ) {
		$install = WC_Trackship_Install::get_instance();
		$install->create_email_log_table();
		global $wpdb;
		$log_table = $wpdb->prefix . 'zorem_email_sms_log';
		$wpdb->insert( $log_table, $args ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own tables have no WP API.
	}

	public function get_shipment_row ( $order_id, $tracking_number ) {
		global $wpdb;
		$result = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}trackship_shipment t
				LEFT JOIN {$wpdb->prefix}trackship_shipment_meta m
				ON t.id = m.meta_id
				WHERE t.order_id = %d
				AND t.tracking_number = %s",
				$order_id, $tracking_number
			)
		);
		return $result;
	}

	public function get_shipment_rows ( $order_id ) {
		global $wpdb;
		$result = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
			"SELECT * FROM {$wpdb->prefix}trackship_shipment t
			LEFT JOIN {$wpdb->prefix}trackship_shipment_meta m ON t.id = m.meta_id
			WHERE t.order_id = %d"
		, $order_id));
		return $result;
	}

	/*
	* Get provider name from Slug
	*/
	public function get_provider_name ( $slug ) {
		global $wpdb;
		$tracking_provider = $wpdb->get_var( $wpdb->prepare( "SELECT provider_name FROM {$wpdb->prefix}trackship_shipping_provider WHERE ts_slug = %s", $slug ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
		return $tracking_provider ? $tracking_provider : $slug;
	}

	public function get_tracking_page_link( $order_id, $tracking_number = '' ) {
		$page_id = get_trackship_settings( 'tracking_page_id' );
		if ( ! get_trackship_settings( 'ts_tracking_page' ) || ! $page_id ) {
			return false;
		}

		// the page can have been trashed or deleted since it was chosen
		$page_link = $this->tracking_page_link_in_order_language( $page_id, $order_id );
		if ( ! $page_link ) {
			return false;
		}

		$tracking_number = $tracking_number ? $tracking_number : $this->get_tracking_number( $order_id );
		if ( ! $tracking_number ) {
			return false;
		}

		return add_query_arg( array( 'tracking' => $tracking_number ), $page_link );
	}

	/**
	 * Build the tracking page link in the language the order was placed in.
	 *
	 * A translation plugin keeps each translation of a page as a post of its own,
	 * with its own ID and its own permalink, and the page chosen in the settings is
	 * the default-language one: a Spanish customer got a Spanish email carrying an
	 * English "Track" link.
	 *
	 * Resolving the ID is not enough on its own. WPML's "Adjust IDs for multilingual
	 * functionality" option, which is on by default, maps an ID back to the language
	 * the request is running in, so get_permalink() called in the default language
	 * turns the translated ID straight back into the default page. The link has to be
	 * built while the order's language is the current one.
	 *
	 * The language is taken from the order and not from whichever language happens
	 * to be current, because most callers never switch -- the SMS, Klaviyo and
	 * Omnisend integrations and the admin order list build this link in the language
	 * of the request they run in, and the status email builds it before it switches.
	 * The language the order was placed in is the one the customer reads.
	 *
	 * Whatever language was in force is put back, rather than cleared, because the
	 * schema markup in the status email builds its link while the email manager has
	 * already switched to the order's language: clearing would drop the rest of that
	 * email back to the site default.
	 *
	 * The default-language link is returned when WPML is not installed, when the
	 * order carries no language, and when the page has no translation in that
	 * language: a link that works, where a fabricated one would not.
	 *
	 * @param int $page_id  The tracking page chosen in the settings.
	 * @param int $order_id The order the link is being built for.
	 * @return string|false
	 */
	private function tracking_page_link_in_order_language( $page_id, $order_id ) {
		$language = $this->order_language( $order_id );
		if ( '' === $language ) {
			return get_permalink( $page_id );
		}

		$post_type = get_post_type( $page_id );
		if ( ! $post_type ) {
			return get_permalink( $page_id );
		}

		// true: give back the page passed in when it has no translation in $language.
		$translated_id = apply_filters( 'wpml_object_id', $page_id, $post_type, true, $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter, consumed and not declared here; the name is theirs.
		if ( $translated_id ) {
			$page_id = $translated_id;
		}

		$restore_to = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter, consumed and not declared here; the name is theirs.

		do_action( 'wpml_switch_language', $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action, fired and not declared here; the name is theirs.
		$page_link = get_permalink( $page_id );
		do_action( 'wpml_switch_language', $restore_to ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action, fired and not declared here; the name is theirs.

		return $page_link;
	}

	/**
	 * The language an order was placed in, or '' when there is none to act on.
	 *
	 * @param int $order_id The order.
	 * @return string
	 */
	private function order_language( $order_id ) {
		if ( ! has_filter( 'wpml_object_id' ) ) {
			return '';
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return '';
		}

		$language = $order->get_meta( 'wpml_language', true );

		return is_string( $language ) ? $language : '';
	}

	public function ast_tracking_link( $formatted_tracking_link, $tracking_number, $order_id, $trackship_supported ) {
		if ( $trackship_supported && is_trackship_connected() ) {
			$tracking_page_link = $this->get_tracking_page_link( $order_id, $tracking_number );
			$formatted_tracking_link = $tracking_page_link ? $tracking_page_link : $formatted_tracking_link;
		}
		return $formatted_tracking_link;
	}
	
	public function get_tracking_number( $order_id ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( "SELECT tracking_number FROM {$wpdb->prefix}trackship_shipment WHERE order_id = %d", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
	}

	public function is_notification_on_for_amazon( $order_id ) {
		if ( is_plugin_active( 'wp-lister-for-amazon/wp-lister-amazon.php' ) || is_plugin_active( 'wp-lister-amazon/wp-lister-amazon.php' ) ) {
			if ( in_array( get_option( 'user_plan' ), array( 'Complimentary 100', 'Complimentary 150', 'Free 20', 'No active plan', 'Trial Ended' ) ) ) {
				$bool = true;
			} else {
				$order = wc_get_order( $order_id );
				$created_via = $order->get_meta( '_created_via', true );
				$bool = !get_trackship_settings( 'enable_notification_for_amazon_order' ) && 'amazon' == $created_via ? false : true;
			}
		} else {
			$bool = true;
		}
		return $bool;
	}

	public function get_formated_number( $phone, $order ) {
		
		// Check if number do not starts with '+'
		if ( '+' != substr( $phone, 0, 1 ) ) {
			$customer_country = ! empty( $order ) ? $order->get_billing_country() : '';
			$shop_country = substr( get_option( 'woocommerce_default_country' ), 0, 2 );
			$country_code = $customer_country ?? $shop_country;

			$WC_Countries = new WC_Countries();
			$calling_code = $WC_Countries->get_country_calling_code( $country_code );

			// remove leading zero
			$phone = preg_replace( '/^0/', '', $phone );

			$phone = $this->country_special_cases( $phone, $country_code, $calling_code );

			// Check if number has country code
			if ( substr( $phone, 0, strlen( substr($calling_code, 1) ) ) != $calling_code ) {
				$phone = $calling_code . $phone;
			}
		}
		return $phone;
	}

	public function country_special_cases( $phone, $country_code, $calling_code ) {

		switch ( $country_code ) {
			case 'IT':
				if ( strlen( $phone ) <= apply_filters( 'smswoo_italian_numbers_length', 10 ) ) {
					$mobile_prefixes = apply_filters( 'smswoo_italian_prefixes', array( '390', '391', '392', '393', '397' ) );
					if ( in_array( substr( $phone, 0, 3 ), $mobile_prefixes ) ) {
						$phone = $calling_code . $phone;
					}
				}
				break;
			case 'NO':
				if ( strlen( $phone ) <= apply_filters( 'smswoo_norwegian_numbers_length', 8 ) ) {
					$mobile_prefixes = apply_filters( 'smswoo_norwegian_prefixes', array( '47' ) );
					if ( in_array( substr( $phone, 0, 2 ), $mobile_prefixes ) ) {
						$phone = $calling_code . $phone;
					}
				}
				break;
		}
		return $phone;
	}
}

// if str_contains function not exists or for lower version of php
if (!function_exists('str_contains')) {
	function str_contains ( $haystack, $needle ) {
		return '' !== $needle && false !== mb_strpos($haystack, $needle);
	}
}
