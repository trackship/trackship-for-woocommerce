<?php
/**
 * The Klaviyo private API key a merchant enters in TrackShip.
 *
 * Kept out of the trackship_settings option on purpose. That option is autoloaded on every
 * request, and the MCP settings service hands the whole of it to any connected AI client --
 * its whitelist constrains writes, not reads. A credential belongs in neither place, so it
 * lives in its own row with autoload off, the way trackship_apikey already does.
 *
 * What goes in trackship_settings is a plain boolean saying whether server mode is set up.
 * That is read on every request to decide whether to load the integration, and it carries
 * nothing worth hiding.
 *
 * @package TrackShip
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Trackship_Klaviyo_Key {

	/**
	 * The option holding the key. Never autoloaded.
	 */
	const OPTION = 'trackship_klaviyo_key';

	/**
	 * The non-secret flag inside trackship_settings, used for load-time gating.
	 *
	 * Named for what it means rather than for the secret it implies, so it reads correctly
	 * in the MCP settings dump it will appear in.
	 */
	const FLAG = 'klaviyo_server_mode';

	const NONCE = 'ts_integration_secret';
	const AJAX = 'trackship_integration_secret_update';

	/**
	 * Hook the save handler.
	 *
	 * Registered whether or not a key is stored, because without it there is no way to
	 * store the first one.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax_save' ) );
	}

	/**
	 * The stored record, or an empty array.
	 *
	 * @return array
	 */
	public static function record() {
		$record = get_option( self::OPTION, array() );
		return ( is_array( $record ) && ! empty( $record['key'] ) ) ? $record : array();
	}

	/**
	 * Whether server mode is configured.
	 *
	 * Reads the flag rather than the key, because this is called on every request from the
	 * bootstrap and the flag is already in the autoloaded settings. The key itself is only
	 * fetched when an event is actually being sent.
	 *
	 * @return bool
	 */
	public static function stored() {
		return (bool) get_trackship_settings( self::FLAG, '' );
	}

	/**
	 * The key itself, or an empty string.
	 *
	 * @return string
	 */
	public static function key() {
		$record = self::record();
		return isset( $record['key'] ) ? (string) $record['key'] : '';
	}

	/**
	 * Last four characters of the stored key, for telling one key from another on screen.
	 *
	 * @return string
	 */
	public static function truncated() {
		$record = self::record();
		return isset( $record['truncated'] ) ? (string) $record['truncated'] : '';
	}

	/**
	 * Forget the key and fall back to the public-key route.
	 *
	 * @return void
	 */
	public static function forget() {
		delete_option( self::OPTION );
		delete_trackship_settings( self::FLAG );
	}

	/**
	 * The line shown under the field, so a merchant can tell what is stored without it
	 * being shown back to them.
	 *
	 * @return string
	 */
	public static function hint() {
		$record = self::record();

		if ( empty( $record['truncated'] ) ) {
			return __( 'No private key stored. Events are sent with the public key from the Klaviyo plugin.', 'trackship-for-woocommerce' );
		}

		return sprintf(
			/* translators: 1: last four characters of the stored key, 2: how long ago it was entered, e.g. "2 days". */
			__( 'A key ending %1$s was entered here %2$s ago, and events are sent server-to-server. Enter another to replace it.', 'trackship-for-woocommerce' ),
			$record['truncated'],
			human_time_diff( (int) $record['created'], time() )
		);
	}

	/**
	 * Store, replace or forget the key.
	 *
	 * @return void
	 */
	public static function ajax_save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'trackship-for-woocommerce' ) ), 403 );
		}

		check_ajax_referer( self::NONCE, 'secret_nonce' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified immediately above.
		$integration = isset( $_POST['integration'] ) ? sanitize_key( wp_unslash( $_POST['integration'] ) ) : '';
		$forget = ! empty( $_POST['forget'] );
		$secret = isset( $_POST['secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['secret'] ) ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'klaviyo' !== $integration ) {
			wp_send_json_error( array( 'message' => __( 'Unknown integration.', 'trackship-for-woocommerce' ) ) );
		}

		if ( $forget ) {
			self::forget();
			wp_send_json_success(
				array(
					'hint' => self::hint(),
					'stored' => false,
				)
			);
		}

		// The field is empty on every page load, because the key is never rendered back into
		// it. Treating empty as "delete" would throw away a working key on a stray click, so
		// forgetting is its own button.
		if ( '' === $secret ) {
			wp_send_json_error( array( 'message' => __( 'Paste the private key, or use Remove to delete the one already stored.', 'trackship-for-woocommerce' ) ) );
		}

		// Shape-checked, not verified. Nothing here can prove a key works: the only call that
		// exercises events:write is one that writes a real event into the merchant's account
		// and may set a flow running. What this does catch is the mistake people actually
		// make -- pasting the short public site ID, which is the key the Klaviyo plugin shows.
		if ( 0 !== strpos( $secret, 'pk_' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'That does not look like a Klaviyo private key. Private keys start with pk_ -- the short code shown by the Klaviyo plugin is the public site ID, which is a different thing.', 'trackship-for-woocommerce' ),
				)
			);
		}

		update_option(
			self::OPTION,
			array(
				'truncated' => substr( $secret, -4 ),
				'created' => time(),
				'key' => $secret,
			),
			false
		);

		update_trackship_settings( self::FLAG, '1' );

		wp_send_json_success(
			array(
				'hint' => self::hint(),
				'stored' => true,
			)
		);
	}
}
