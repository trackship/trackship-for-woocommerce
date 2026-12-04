<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- partial included from inside a class method, so these are locals, not globals.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$menu_tab = isset( $_GET[ 'tab' ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'tab' ] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- capability and nonce are verified by the enclosing handler.
?>
<div class="trackship_admin_layout">
	<div class="trackship_admin_content" >
		<div class="trackship_nav_div">
			<?php
			$array = array(
				'settings' => array(
					'label'	=> __( 'Settings', 'trackship-for-woocommerce' ),
					'slug'	=> 'settings',
					'show'	=> true,
				),
				'notifications' => array(
					'label'	=> __( 'Notifications', 'trackship-for-woocommerce' ),
					'slug'	=> 'notifications',
					'show'	=> true,
				),
				'integrations' => array(
					'label'	=> __( 'Integrations', 'trackship-for-woocommerce' ),
					'slug'	=> 'integrations',
					'show'	=> true,
				),
				'tools' => array(
					'label'	=> __( 'Tools', 'trackship-for-woocommerce' ),
					'slug'	=> 'tools',
					'show'	=> true,
				),
				'ai-assistant' => array(
					'label'	=> __( 'AI Assistant', 'trackship-for-woocommerce' ),
					'slug'	=> 'ai-assistant',
					'show'	=> function_exists( 'trackship_mcp_render_screen' ),
				),
				'setup' => array(
					'label'	=> __( 'WooCommerce Fulfillment', 'trackship-for-woocommerce' ),
					'slug'	=> 'setup',
					'show'	=> true,
				),
			);

			if ( version_compare( WC_VERSION, '10.2', '<' ) ) {
				unset( $array['setup'] ); // Remove Setup tab if WooCommerce version is less than 10.2
			}

			// Fallback when the requested tab is no longer available (e.g., setup removed after enabling fulfillments).
			if ( ! array_key_exists( $menu_tab, $array ) && 'setup' == $menu_tab ) {
				$menu_tab = 'settings';
			}

			?>
			<div>
				<?php foreach ( $array as $key => $val ) { ?>
					<?php 
					if ( 'notifications' == $val[ 'slug' ] ) {
						$checked = in_array( $menu_tab, array( $val[ 'slug' ], 'email-notification', 'sms-notification', 'admin-notification' ) ) ? 'checked' : '';
					} else {
						$checked = $val[ 'slug' ] == $menu_tab ? 'checked' : '';
					}
					?>
					<input id="tab_trackship_<?php echo esc_html( $val[ 'slug' ] ); ?>" type="radio" name="tabs" class="tab_input" data-label="<?php echo esc_html( $val[ 'label' ] ); ?>" data-tab="<?php echo esc_html( $val[ 'slug' ] ); ?>" <?php echo esc_html( $checked ); ?> >
					<label for="tab_trackship_<?php echo esc_html( $val[ 'slug' ] ); ?>" class="tab_label <?php echo 'settings' == $val[ 'slug' ] ? 'first_label' : ''; ?>">
						<?php echo esc_html( $val[ 'label' ] ); ?>
					</label>
				<?php } ?>
			</div>
			<?php $this->get_trackship_notice_msg(); ?>
			<?php foreach ( $array as $key => $val ) { ?>
				<?php if ( $val[ 'show' ] ) { ?>
					<section id="content_trackship_<?php echo esc_html( $val[ 'slug' ] ); ?>" class="inner_tab_section">
						<div class="tab_inner_container">
							<?php include __DIR__ . '/' . $val[ 'slug' ] . '.php'; ?>
						</div>
					</section>
				<?php } ?>
			<?php } ?>
		</div>
	</div>
</div>
