<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- partial included from inside a class method, so these are locals, not globals.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$integrations = $this->get_trackship_integrations_data();
?>
<?php
/*
 * One form wraps the cards and every modal.
 *
 * trackship_integration_form_update_cb() loops get_trackship_integrations_data() and
 * writes '' for any key it does not find in the payload, so a per-modal form would
 * switch the other integration off on every save. Keeping a single form means
 * serialize() always carries both toggles, exactly as it did before.
 */
?>
<form id="trackship_integrations_form">
	<div class="outer_form_table ts_integrations_outer_table">

		<div class="ts-intg-banner">
			<span class="ts-intg-banner__icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="7" y1="6.5" x2="7.01" y2="6.5"/><line x1="10" y1="6.5" x2="10.01" y2="6.5"/></svg>
			</span>
			<div>
				<h4 class="ts-intg-banner__title"><?php esc_html_e( 'Marketing integrations', 'trackship-for-woocommerce' ); ?></h4>
				<p class="ts-intg-banner__text"><?php esc_html_e( 'Send TrackShip shipment events to the marketing tools you already use, so your flows can fire on every tracking update. Use the gear on a card to switch an integration on and set up its credentials.', 'trackship-for-woocommerce' ); ?></p>
			</div>
		</div>

		<div class="ts-intg-grid">
			<?php foreach ( $integrations as $key => $value ) : ?>
				<?php $checked = ! empty( $value['value'] ); ?>
				<div class="ts-intg-card<?php echo $checked ? ' is-active' : ''; ?>" data-integration-card="<?php echo esc_attr( $key ); ?>"
					data-label-active="<?php esc_attr_e( 'Active', 'trackship-for-woocommerce' ); ?>"
					data-label-disabled="<?php esc_attr_e( 'Disabled', 'trackship-for-woocommerce' ); ?>">
					<span class="ts-intg-card__logo"><img src="<?php echo esc_url( $value['image'] ); ?>" alt="" loading="lazy" /></span>
					<span class="ts-intg-card__info">
						<span class="ts-intg-card__name">
							<?php echo esc_html( $value['title'] ); ?>
							<span class="ts-intg-card__dot" aria-hidden="true"></span>
						</span>
						<span class="ts-intg-card__meta">
							<?php echo esc_html( $value['category'] ); ?> &bull;
							<span class="ts-intg-card__status"><?php echo $checked ? esc_html__( 'Active', 'trackship-for-woocommerce' ) : esc_html__( 'Disabled', 'trackship-for-woocommerce' ); ?></span>
						</span>
					</span>
					<?php /* translators: %s: integration name, e.g. Klaviyo. */ ?>
					<button type="button" class="ts-intg-card__gear ts_integration_edit" data-integration="<?php echo esc_attr( $key ); ?>" title="<?php printf( esc_attr__( 'Configure %s', 'trackship-for-woocommerce' ), esc_attr( $value['title'] ) ); ?>">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
					</button>
				</div>
			<?php endforeach; ?>
		</div>
	</div>

	<?php foreach ( $integrations as $key => $value ) : ?>
		<?php $checked = ! empty( $value['value'] ) ? 'checked' : ''; ?>
		<div class="popupwrapper ts-intg-modal" data-integration-modal="<?php echo esc_attr( $key ); ?>" style="display:none;">
			<div class="popuprow">
				<div class="popup_header">
					<h3 class="popup_title"><?php esc_html_e( 'Edit Integration', 'trackship-for-woocommerce' ); ?></h3>
					<?php /* translators: %s: integration name, e.g. Klaviyo. */ ?>
					<p class="ts-intg-modal__sub"><?php printf( esc_html__( 'Customize display preferences for %s', 'trackship-for-woocommerce' ), esc_html( $value['title'] ) ); ?></p>
					<span class="dashicons dashicons-no-alt popup_close_icon"></span>
					<div class="ts-intg-modal__preview">
						<span class="ts-intg-modal__logo"><img src="<?php echo esc_url( $value['image'] ); ?>" alt="" /></span>
						<div class="ts-intg-modal__preview-text">
							<h4><?php echo esc_html( $value['title'] ); ?></h4>
							<?php if ( $value['docs'] ) : ?>
								<a class="ts-intg-modal__doc" href="<?php echo esc_url( $value['docs'] ); ?>" target="_blank" rel="noopener noreferrer">
									<?php esc_html_e( 'More Info', 'trackship-for-woocommerce' ); ?>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
								</a>
							<?php endif; ?>
						</div>
					</div>
				</div>
				<div class="popup_body">
					<div class="ts-intg-modal__row">
						<div>
							<span class="ts-intg-modal__row-title"><?php esc_html_e( 'Enable Integration', 'trackship-for-woocommerce' ); ?></span>
							<?php /* translators: %s: integration name, e.g. Klaviyo. */ ?>
							<p class="ts-intg-modal__row-sub"><?php printf( esc_html__( 'Send shipment status events to %s.', 'trackship-for-woocommerce' ), esc_html( $value['title'] ) ); ?></p>
						</div>
						<div class="ts_integration_checkbox">
							<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="0"/>
							<input class="tgl tgl-flat" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" type="checkbox" <?php echo esc_attr( $checked ); ?> value="1"/>
							<label class="tgl-btn" for="<?php echo esc_attr( $key ); ?>"></label>
						</div>
					</div>

					<?php if ( ! empty( $value['secret'] ) ) : ?>
						<?php $secret = $value['secret']; ?>
						<div class="ts_integration_secret" data-integration="<?php echo esc_attr( $key ); ?>" <?php echo $checked ? '' : 'hidden'; ?>>
							<label for="ts_secret_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $secret['label'] ); ?></label>
							<?php
							/*
							 * No name attribute, deliberately, and the value is always empty.
							 *
							 * Save Changes saves by serialising this whole form, so a named field
							 * would post an empty value alongside the toggles and wipe the stored
							 * key every time anyone pressed Save without retyping it. Leaving it
							 * unnamed keeps it out of jQuery.serialize() entirely; it is sent by
							 * its own request, which Save Changes fires first when a key is typed.
							 *
							 * The key is never rendered back either. A merchant never needs to read
							 * it, only replace it, and printing a live credential into the admin
							 * page puts it in the page source, in browser autofill, and in anything
							 * recording the screen. The hint below says which key is stored without
							 * showing it.
							 */
							?>
							<input type="password" autocomplete="off" spellcheck="false" id="ts_secret_<?php echo esc_attr( $key ); ?>" class="ts_integration_secret_input" placeholder="<?php echo esc_attr( $secret['placeholder'] ); ?>" value="" />
							<p class="ts_integration_secret_hint"><?php echo esc_html( $secret['hint'] ); ?></p>
							<p class="ts_integration_secret_help"><?php echo esc_html( $secret['help'] ); ?></p>
							<div class="ts_integration_secret_actions">
								<button type="button" class="button-link ts_integration_secret_forget" <?php echo $secret['stored'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove stored key', 'trackship-for-woocommerce' ); ?></button>
							</div>
						</div>
					<?php endif; ?>

					<div class="ts-intg-modal__features">
						<span class="ts-intg-modal__features-title"><?php esc_html_e( 'Integration features:', 'trackship-for-woocommerce' ); ?></span>
						<p><?php echo esc_html( $value['desc'] ); ?></p>
					</div>

					<div class="ts-intg-modal__actions">
						<button type="button" class="button ts_integration_cancel"><?php esc_html_e( 'Cancel', 'trackship-for-woocommerce' ); ?></button>
						<button type="button" class="button button-primary button-trackship ts_integration_save"><?php esc_html_e( 'Save Changes', 'trackship-for-woocommerce' ); ?></button>
					</div>
				</div>
			</div>
			<div class="popupclose"></div>
		</div>
	<?php endforeach; ?>

	<input type="hidden" name="action" value="trackship_integration_form_update">
	<?php $nonce = wp_create_nonce( 'ts_integrations' ); ?>
	<input type="hidden" id="integrations_nonce" name="integrations_nonce" value="<?php echo esc_attr( $nonce ); ?>" />
	<?php $secret_nonce = wp_create_nonce( Trackship_Klaviyo_Key::NONCE ); ?>
	<input type="hidden" id="integration_secret_nonce" value="<?php echo esc_attr( $secret_nonce ); ?>" />
</form>
