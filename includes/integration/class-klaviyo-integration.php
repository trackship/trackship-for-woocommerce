<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WOO_Klaviyo_TS4WC { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- class name already carries a plugin prefix; renaming it breaks any code referencing it.

	/**
	 * Klaviyo API revision. Sent on both endpoints so there is only ever one to keep up.
	 */
	const REVISION = '2026-10-15';

	/**
	 * WooCommerce log source. Unchanged, so existing log files stay one series.
	 */
	const LOG_SOURCE = 'trackship-klaviyo-response';

	/**
	 * Instance of this class.
	 *
	 * @var object Class Instance
	 */
	private static $instance;

	/**
	 * Initialize the main plugin function
	*/
	public function __construct() {
		$this->init();
	}
	
	/**
	 * Get the class instance
	 *
	 * @return WOO_Klaviyo_TS4WC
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
		add_action( 'trackship_shipment_status_trigger', array( $this, 'ts_status_change_callback'), 10, 4 );
	}
	
	/**
	 * Schedule action callback for integrately_callback
	 */
	public function ts_status_change_callback( $order_id, $old_status, $new_status, $tracking_number ) {

		if ( !get_trackship_settings( 'klaviyo', '') ) {
			return;
		}

		$transport = $this->get_transport();
		if ( ! $transport ) {
			// get_transport() has already said why in the log.
			return;
		}

		$row = trackship_for_woocommerce()->actions->get_shipment_row( $order_id , $tracking_number );

		if ( ! $row ) {
			// No shipment row means there is nothing to describe, and every property
			// below would fatal on null.
			return;
		}

		$order = wc_get_order( $order_id );
		$phone = $order ? $order->get_billing_phone() : '';
		$items = $order ? $order->get_items() : [];

		$products = array();
		foreach ( $items as $item_id => $item ) {
			
			$variation_id = $item->get_variation_id();
			$product_id = $item->get_product_id();
			
			if ( 0 != $variation_id ) {
				$product_id = $variation_id;
			}
			
			$products[$item_id] = array(
				'item_id' => $item_id,
				'product_id' => $product_id,
				'product_name' => $item->get_name(),
				'product_qty' => $item->get_quantity(),
				'items_total_price' => $item->get_total(),
				'item_unit_price' => $item->get_subtotal() / $item->get_quantity(),
				'product_image' => get_the_post_thumbnail_url( $product_id, 'thumbnail' ),
			);
		}
		$products_array = trackship_for_woocommerce()->front->tracking_widget_product_array_callback ( $products, $order_id, [], '', $tracking_number );

		$body = array(
			'data' => array(
				'type' => 'event',
				'attributes' => array(
					'properties' => array(
						'order_id'						=> $order_id,
						'order_number'					=> $order ? $order->get_order_number() : $order_id,
						'tracking_number'				=> $tracking_number,
						'tracking_provider'				=> $row->shipping_provider,
						'tracking_event_status'			=> $row->shipment_status,
						'tracking_event_status_label'	=> apply_filters('trackship_status_filter', $row->shipment_status ),
						'tracking_est_delivery_date'	=> $row->est_delivery_date,
						'tracking_link'					=> trackship_for_woocommerce()->actions->get_tracking_page_link( $order_id, $tracking_number ),
						'latest_event' 					=> $row->last_event,
						'origin_country'				=> $row->origin_country,
						'destination_country'			=> $row->destination_country,
						'delivery_number'				=> $row->delivery_number,
						'delivery_provider'				=> $row->delivery_provider,
						'shipping_service'				=> $row->shipping_service,
						'last_event_time'				=> $row->last_event_time,
						'products'						=> array_values($products_array),
						'order_status'					=> $order ? $order->get_status() : '',
					),
					'metric' => array(
						'data' => array(
							'type' => 'metric',
							'attributes' => array(
								'name' => 'TrackShip Shipments events',
							)
						)
					),
					'profile' => array(
						'data' => array(
							'type' => 'profile',
							'attributes' => array(
								'email'			=> $order ? $order->get_billing_email() : '',
								'phone_number'	=> trackship_for_woocommerce()->actions->get_formated_number($phone, $order),
								'first_name'	=> $order ? $order->get_billing_first_name() : '',
								'last_name'		=> $order ? $order->get_billing_last_name() : '',
								'location'		=> array(
									'address1'		=> $order ? $order->get_billing_address_1() : '',
									'address2'		=> $order ? $order->get_billing_address_2() : '',
									'city'			=> $order ? $order->get_billing_city() : '',
									'country'		=> $order ? $order->get_billing_country() : '',
									'region'		=> $order ? $order->get_billing_state() : '',
									'zip'			=> $order ? $order->get_billing_postcode() : '',
								),
							)
						)
					),
				)
			)
		);

		if ( apply_filters( 'exclude_klaviyo_phone', false ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
			unset( $body['data']['attributes']['profile']['data']['attributes']['phone_number'] );
		}

		$response = wp_remote_post(
			$transport['url'],
			array(
				'body' => wp_json_encode( $body ),
				'headers' => $transport['headers'],
				// This runs inline in the TrackShip webhook, so the request sits on the
				// response path. WP's 5 second default is tight for an authenticated call.
				'timeout' => 10,
			)
		);

		$this->log_response( $response, $transport['mode'] );

	}

	/**
	 * Which Klaviyo endpoint to use, and how to authenticate to it.
	 *
	 * Server mode, when a private key has been entered in TrackShip. Klaviyo's own docs
	 * say not to call the client endpoint from a server, and they mean it: wp_remote_post
	 * sends no Origin or Referer, so a store that has put a domain allowlist on its public
	 * key gets 403 permission_denied on traffic Klaviyo reads as coming from an empty
	 * domain. An authenticated request is not subject to that allowlist.
	 *
	 * Client mode otherwise: the public key in the query string, exactly as before. Most
	 * stores have no allowlist and this is what has been shipping.
	 *
	 * The request body is the same either way -- Klaviyo documents one event and profile
	 * schema for both routes -- so only the URL and the headers differ here.
	 *
	 * @return array|false array{url:string, headers:array, mode:string}, or false when
	 *                     neither route is available.
	 */
	private function get_transport() {

		$private_key = Trackship_Klaviyo_Key::key();

		if ( '' !== $private_key ) {
			return array(
				'url' => 'https://a.klaviyo.com/api/events',
				'headers' => array(
					'Authorization' => 'Klaviyo-API-Key ' . $private_key,
					'accept' => 'application/vnd.api+json',
					'content-type' => 'application/vnd.api+json',
					'revision' => self::REVISION,
				),
				'mode' => 'server',
			);
		}

		$klaviyo_settings = get_option( 'klaviyo_settings' );
		$api_key = isset( $klaviyo_settings['klaviyo_public_api_key'] ) ? $klaviyo_settings['klaviyo_public_api_key'] : '';

		if ( ! $api_key ) {
			wc_get_logger()->warning(
				'Klaviyo API key not found. Add a private API key on the TrackShip Integrations tab, or configure the Klaviyo plugin.',
				array( 'source' => self::LOG_SOURCE )
			);
			return false;
		}

		return array(
			'url' => 'https://a.klaviyo.com/client/events/?company_id=' . $api_key,
			'headers' => array(
				'accept' => 'application/json',
				'Content-Type' => 'application/json',
				'revision' => self::REVISION,
			),
			'mode' => 'client',
		);
	}

	/**
	 * Record what Klaviyo said, and nothing else.
	 *
	 * The old line encoded the whole wp_remote_post envelope, which is mostly noise: the
	 * headers object and the response object both keep their contents in protected
	 * properties, so they encode to empty. What was useful was the body on a failure.
	 * This keeps that, adds the status code, and says what to do about the two replies
	 * that have an answer.
	 *
	 * Neither key is ever passed in here, and anything that might have picked one up on
	 * the way is redacted before it reaches disk.
	 *
	 * @param array|WP_Error $response What wp_remote_post returned.
	 * @param string         $mode     'server' or 'client', for telling the two apart.
	 * @return void
	 */
	private function log_response( $response, $mode ) {

		$logger = wc_get_logger();
		$context = array( 'source' => self::LOG_SOURCE );

		if ( is_wp_error( $response ) ) {
			$logger->error(
				sprintf( 'Klaviyo %1$s request failed: %2$s', $mode, $this->redact( $response->get_error_message() ) ),
				$context
			);
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code >= 200 && $code < 300 ) {
			// A 202 with an empty body is the documented success, and there is one of these
			// per shipment event. Only write it down when somebody is watching.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				$logger->debug( sprintf( 'Klaviyo %1$s accepted the event (HTTP %2$d).', $mode, $code ), $context );
			}
			return;
		}

		$hint = '';
		if ( 401 === $code ) {
			$hint = ' The key was rejected -- check the private API key on the TrackShip Integrations tab.';
		} elseif ( 403 === $code ) {
			$hint = 'server' === $mode
				? ' The key is valid but is missing the events:write scope. Add it in Klaviyo, or create a new key that has it.'
				: ' Klaviyo refused the public key. This usually means an allowlist on that key, which a request sent from your server cannot satisfy -- add a private API key on the TrackShip Integrations tab to switch to the authenticated endpoint.';
		} elseif ( 429 === $code ) {
			$hint = ' Rate limited by Klaviyo, so this event was not recorded.';
		}

		$body = $this->redact( (string) wp_remote_retrieve_body( $response ) );

		$logger->error(
			sprintf(
				'Klaviyo %1$s returned HTTP %2$d.%3$s Response: %4$s',
				$mode,
				$code,
				$hint,
				'' === $body ? '(empty)' : substr( $body, 0, 500 )
			),
			$context
		);
	}

	/**
	 * Strip either key out of a string before it is written anywhere.
	 *
	 * Belt and braces. Nothing logged here is built from the URL or the headers, but cURL
	 * and Klaviyo both sometimes echo a request back inside an error, and a log file is a
	 * bad place to discover that.
	 *
	 * @param string $text Text about to be logged.
	 * @return string
	 */
	private function redact( $text ) {
		$klaviyo_settings = get_option( 'klaviyo_settings' );

		$secrets = array_filter(
			array(
				Trackship_Klaviyo_Key::key(),
				isset( $klaviyo_settings['klaviyo_public_api_key'] ) ? (string) $klaviyo_settings['klaviyo_public_api_key'] : '',
			)
		);

		return $secrets ? str_replace( $secrets, '[redacted]', $text ) : $text;
	}
}
