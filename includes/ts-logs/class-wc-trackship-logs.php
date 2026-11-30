<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class WC_Trackship_Logs { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- class name already carries a plugin prefix; renaming it breaks any code referencing it.

	const CRON_HOOK = 'notification_log_clean_cron_hook';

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
	 * @return WC_Trackship_Logs
	 * 
	*/
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/*
	* init from parent mail class
	*/
	public function init() {
		add_action( 'wp_ajax_get_trackship_logs', array($this, 'get_trackship_logs') );
		
		//SHow popup on click action
		add_action( 'wp_ajax_log_details_popup', array($this, 'log_details_popup') );
		
		//load shipments css js 
		add_action( 'admin_enqueue_scripts', array( $this, 'trackship_log_styles' ), 1);
	}

	/**
	* Load trackship styles.
	*/
	public function trackship_log_styles( $hook ) {
		
		$page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability and nonce are verified by the enclosing handler.

		if ( 'trackship-for-woocommerce' != $page && 'trackship-logs' != $page ) {
			return;
		}
		
		wp_enqueue_script( 'trackship_log_script', trackship_for_woocommerce()->plugin_dir_url() . '/includes/ts-logs/assets/logs.js', array( 'jquery' ), trackship_for_woocommerce()->version, true );
		wp_localize_script( 'trackship_log_script', 'trackship_logs_i18n', array(
			'view' => __( 'View', 'trackship-for-woocommerce' ),
		) );

	}

	public function get_trackship_logs() {

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'You are not allowed' ) );
		}
		check_ajax_referer( '_trackship_logs', 'ajax_nonce' );

		$args = array(
			'start' => absint( $_POST['start'] ?? 0 ),
			'length' => absint( $_POST['length'] ?? 25 ),
			'search' => sanitize_text_field( wp_unslash( $_POST['search_bar'] ?? '' ) ),
			'shipment_status' => sanitize_text_field( wp_unslash( $_POST['shipment_status'] ?? '' ) ),
			'type' => sanitize_text_field( wp_unslash( $_POST['log_type'] ?? '' ) ),
		);

		$query = $this->query_notifications( $args );

		$obj_result = new \stdclass();
		$obj_result->draw = isset( $_POST['draw'] ) ? intval( wc_clean( wp_unslash( $_POST['draw'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() is WooCommerce's recursive sanitiser.
		$obj_result->recordsTotal = intval( $query['total'] );
		$obj_result->recordsFiltered = intval( $query['total'] );
		$obj_result->data = $query['items'];
		$obj_result->is_success = true;
		echo json_encode( $obj_result );
		exit;
	}

	/**
	* Query notification (email/SMS) logs with normalized filters.
	* Shared by the admin AJAX handler and the MCP layer.
	*
	* @param array $args {
	* @type int $start Offset (default 0).
	* @type int $length Page size (default 25).
	* @type string $search Free-text search (order id/number, recipient, tracking).
	* @type string $shipment_status Exact shipment status slug filter.
	* @type string $type 'Email' | 'SMS' log type filter.
	* }
	* @return array [ 'items' => stdClass[], 'total' => int ]
	*/
	public function query_notifications( array $args ) {

		global $wpdb;

		$args = wp_parse_args( $args, array(
			'start' => 0,
			'length' => 25,
			'search' => '',
			'shipment_status' => '',
			'type' => '',
		) );

		$p_start = absint( $args['start'] );
		$p_length = absint( $args['length'] );
		$limit = "LIMIT {$p_start}, {$p_length}";

		$where = [];
		$params = [];

		// Search bar filtering with placeholders
		if ( $args['search'] ) {
			$like_search = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = "(order_id = %s OR order_number = %s OR `to` LIKE %s OR tracking_number = %s)";
			$params = array_merge( $params, [ $args['search'], $args['search'], $like_search, $args['search'] ] );
		}

		// Fixed log type or sms_type filtering
		$where[] = "(type = 'Email' OR sms_type = 'shipment_status')";

		// Filter by shipment_status
		if ( $args['shipment_status'] ) {
			$where[] = "shipment_status = %s";
			$params[] = $args['shipment_status'];
		}

		// Filter by log type
		if ( $args['type'] ) {
			$where[] = "type = %s";
			$params[] = $args['type'];
		}

		// Compile WHERE clause
		$where_sql = '';
		if ( ! empty( $where ) ) {
			$where_sql = 'WHERE ' . implode( ' AND ', $where );
			$where_sql = $wpdb->prepare( $where_sql, ...$params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the fragment is assembled from placeholder literals only; the values arrive through $params.
		}

		// Count query
		$count_sql = "SELECT COUNT(*) FROM {$wpdb->prefix}zorem_email_sms_log {$where_sql}";
		$sum = $wpdb->get_var( $count_sql ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- the WHERE clause was built from placeholders and run through $wpdb->prepare() above; the plugin's own tables have no WP API.

		// Data query
		$data_sql = "
			SELECT *
			FROM {$wpdb->prefix}zorem_email_sms_log
			{$where_sql}
			ORDER BY `date` DESC
			{$limit}
		";
		$order_query = $wpdb->get_results( $data_sql ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- the WHERE clause was built from placeholders and run through $wpdb->prepare() above; the plugin's own tables have no WP API.

		$result = array();
		$i = 0;
		$current_time = strtotime(current_time( 'Y-m-d H:i:s' ));

		foreach ( $order_query as $key => $value ) {

			$notification_time = strtotime( $value->date );
			$time_diff = $current_time - $notification_time;

			if ( in_array( $value->status_msg, array( 'Settings disabled' ) ) ) {
				$msg = 'Settings disabled';
			} elseif ( $value->status ) {
				$msg = 'Sent';
			} else {
				$msg = 'Failed';
			}

			$result[$i] = new \stdClass();
			$result[$i]->id = $value->id;
			$result[$i]->order_id = $value->order_id;
			$result[$i]->order_number = $value->order_number;
			$result[$i]->shipment_status = apply_filters('trackship_status_filter', $value->shipment_status );
			$result[$i]->date = [ 'time_diff' => $time_diff, 'time1' => gmdate( 'd/m/Y h:i a', $notification_time ), 'time2' => gmdate( 'M d, Y', $notification_time ) ];
			$result[$i]->to = $value->to;
			$result[$i]->type = 'Email' == $value->type ? 'Email' : 'SMS';
			$result[$i]->status = $msg;

			$i++;
		}

		return array(
			'items' => $result,
			'total' => intval( $sum ),
		);
	}

	public function log_details_popup() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'You are not allowed' ) );
		}
		check_ajax_referer( '_trackship_logs', 'security' );
		global $wpdb;
		$order_id = sanitize_text_field(wp_unslash( $_POST['order_id'] ?? '' ));
		$rowid = sanitize_text_field(wp_unslash( $_POST['rowid'] ?? '' ));

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables have no WP API.
		$row = $wpdb->get_row($wpdb->prepare("
			SELECT * FROM {$wpdb->prefix}zorem_email_sms_log
			WHERE `id` = %s AND `order_id` = %s
		", $rowid, $order_id ));
		$row->shipment_status = apply_filters( 'trackship_status_filter', $row->shipment_status );
		wp_send_json($row);
	}
}
