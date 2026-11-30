<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- partial included from inside a class method, so these are locals, not globals.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Order details table shown in emails.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/email-order-details.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://docs.woocommerce.com/document/template-structure/
 * @package WooCommerce/Templates/Emails
 * @version 3.3.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$text_align = is_rtl() ? 'right' : 'left'; 
$margin_side = is_rtl() ? 'left' : 'right';

do_action( 'wcast_email_before_order_table', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook belongs to WooCommerce or another plugin; the name is not ours to change.

$table_font_size = '';
$kt_woomail = get_option( 'kt_woomail' );
if ( !empty($kt_woomail) && isset( $kt_woomail['font_size'] ) ) {
	$table_font_size = 'font-size:' . $kt_woomail['font_size'] . 'px';
}
$shipped_product_label = get_trackship_email_settings( 'common_settings', 'shipped_product_label' );
$shipped_product_label = apply_filters( 'ts_shipped_product_label', $shipped_product_label, $new_status ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- documented public hook; renaming it breaks customer integrations.
$class = $ts4wc_preview ? 'hide' : '';
?>
<br>
<div class="ts4wc_shipped_products <?php echo !$wcast_show_order_details ? esc_attr($class) : ''; ?>">
	<h2 class="shipment_email_shipped_product_label"><?php echo esc_html( $shipped_product_label ); ?></h2>
	<div style="margin-bottom: 20px;">
		<table class="td" cellspacing="0" cellpadding="6" style="background-color: transparent;width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif;border:0;<?php echo esc_html( $table_font_size ); ?>" border="0">
			<tbody>
				<?php
				foreach ( $order->get_items() as $item_id => $item ) :
					$product = $item->get_product();
					$sku = '';
					$purchase_note = '';
					$image = '';
					$image_size = array( 64, 64 );
				
					$product_name = $item->get_name();
					if ( is_object( $product ) ) {
						$sku			= $product->get_sku();
						$purchase_note	= $product->get_purchase_note();
						$image			= $product->get_image( $image_size );
						$product_name	= $product->get_name();
					} else {
						$image	= '<img src=' . esc_url( trackship_for_woocommerce()->plugin_dir_url() ) . 'assets/images/dummy-product-image.jpg>';
					}
					//echo $image = $wcast_show_product_image ? $image : '';
					?>
					<tr class="<?php echo esc_attr( /* phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook belongs to WooCommerce or another plugin; the name is not ours to change. */ apply_filters( 'woocommerce_order_item_class', 'order_item', $item, $order ) ); ?>">
						<td class="td ts4wc_shipped_product_image <?php echo !$wcast_show_product_image ? esc_attr($class) : ''; ?>" style="text-align:<?php echo esc_attr( $text_align ); ?>; vertical-align: middle; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;border-left:0;border:0;border-bottom:1px solid #e0e0e0;padding: 12px 5px;width: 70px;">
							<?php echo wp_kses_post( /* phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook belongs to WooCommerce or another plugin; the name is not ours to change. */ apply_filters( 'woocommerce_order_item_thumbnail', $image, $item ) ); ?>
						</td>
						<td class="td" style="text-align:<?php echo esc_attr( $text_align ); ?>; vertical-align: middle; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; word-wrap:break-word;border-left:0;border:0;border-bottom:1px solid #e0e0e0;padding: 12px 5px;">
							<?php 
							$qty = $item->get_quantity();
							echo wp_kses_post( apply_filters( 'woocommerce_order_item_name', $product_name, $item, false ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook belongs to WooCommerce or another plugin; the name is not ours to change.
							echo ' x ';
							echo esc_html( $qty );
							if ( !$ts4wc_preview ) {
								// allow other plugins to add additional product information here.
								do_action( 'woocommerce_order_item_meta_start', $item_id, $item, $order, $plain_text ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook belongs to WooCommerce or another plugin; the name is not ours to change.
						
								wc_display_item_meta(
									$item,
									array(
										'label_before' => '<strong class="wc-item-meta-label" style="float: ' . esc_attr( $text_align ) . '; margin-' . esc_attr( $margin_side ) . ': .25em; clear: both">',
									)
								);
						
								// allow other plugins to add additional product information here.
								do_action( 'woocommerce_order_item_meta_end', $item_id, $item, $order, $plain_text ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook belongs to WooCommerce or another plugin; the name is not ours to change.
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
<?php if ( !$ts4wc_preview ) { ?>
	<style>
		.ts4wc_shipped_products {
			display: <?php echo $wcast_show_order_details ? 'block' : 'none'; ?>;
		}
		.ts4wc_shipped_product_image {
			display: <?php echo $wcast_show_product_image ? 'table-cell' : 'none'; ?>;
		}
	</style>
<?php } ?>
<?php /* phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook belongs to WooCommerce or another plugin; the name is not ours to change. */ do_action( 'wcast_email_after_order_table', $order, $sent_to_admin, $plain_text, $email ); ?>
