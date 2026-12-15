<?php
defined( 'ABSPATH' ) || exit;

$post_url = admin_url( 'admin-post.php' );
$email_url = admin_url( 'admin.php?page=wc-settings&tab=email&section=mrkv_ua_shipping_email_intl_errors' );
$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$columns = array(
	__( 'Shipping method', 'mrkv-ua-shipping' ),
	__( 'Country', 'mrkv-ua-shipping' ),
	__( 'Product', 'mrkv-ua-shipping' ),
	__( 'Error', 'mrkv-ua-shipping' ),
	__( 'Recommendation', 'mrkv-ua-shipping' ),
	__( 'Occurrences', 'mrkv-ua-shipping' ),
	__( 'First occurrence', 'mrkv-ua-shipping' ),
	__( 'Last occurrence', 'mrkv-ua-shipping' ),
	__( 'Actions', 'mrkv-ua-shipping' ),
);
?>
<div class="admin_mrkv_ua_shipping_page">
	<div class="admin_mrkv_ua_shipping_page__header">
		<?php include MRKV_UA_SHIPPING_PLUGIN_PATH_TEMP . '/elements/template-mrkv-ua-shipping-header.php'; ?>
	</div>
	<div class="admin_mrkv_ua_shipping_page__inner mrkv-intl-log">
		<div class="admin_mrkv_ua_shipping__block col-mrkv-10" style="min-width:0">
			<div class="admin_mrkv_ua_shipping__settings mrkv_block_rounded">
				<h3><img src="<?php echo esc_url( MRKV_UA_SHIPPING_IMG_URL . '/global/alarm-icon.svg' ); ?>" alt=""><?php esc_html_e( 'Email notifications', 'mrkv-ua-shipping' ); ?></h3>
				<p><?php esc_html_e( 'Send email notifications about international shipping calculation errors.', 'mrkv-ua-shipping' ); ?>
					<?php esc_html_e( 'At most once a day. Logging stays on.', 'mrkv-ua-shipping' ); ?></p>
				<hr>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>">
					<?php wp_nonce_field( self::PAGE ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::PAGE ); ?>">
					<input type="checkbox" id="mrkv_enabled" name="enabled" value="yes" <?php checked( MRKV_UA_SHIPPING_METHODS_NOTIFICATION::enabled() ); ?>>
					<label for="mrkv_enabled">
						<span class="admin_mrkv_ua_shipping__checkbox__input"><span class="admin_mrkv_ua_shipping_slider"></span></span>
						<?php esc_html_e( 'Send international shipping error notifications', 'mrkv-ua-shipping' ); ?>
					</label>
					<p class="submit mrkv-log-actions">
						<?php submit_button( __( 'Save', 'mrkv-ua-shipping' ), 'primary large', 'save_email', false, array( 'id' => 'submit' ) ); ?>
						<a href="<?php echo esc_url( $email_url ); ?>"><?php esc_html_e( 'Recipients and email settings', 'mrkv-ua-shipping' ); ?></a>
					</p>
				</form>
			</div>
			<div class="admin_mrkv_ua_shipping__settings mrkv_block_rounded">
				<h3><img src="<?php echo esc_url( MRKV_UA_SHIPPING_IMG_URL . '/global/clipboard-list-icon.svg' ); ?>" alt=""><?php esc_html_e( 'International Shipping Log', 'mrkv-ua-shipping' ); ?></h3>
				<hr>
				<form class="admin_ua_ship_morkva_settings_row mrkv-log-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
					<div class="admin_ua_ship_morkva_settings_line">
						<label for="mrkv-log-method"><?php esc_html_e( 'Shipping method', 'mrkv-ua-shipping' ); ?></label>
						<select id="mrkv-log-method" name="method">
							<option value=""><?php esc_html_e( 'Shipping method', 'mrkv-ua-shipping' ); ?></option>
							<option value="nova-global" <?php selected( $method, 'nova-global' ); ?>><?php esc_html_e( 'Nova Global (all zones)', 'mrkv-ua-shipping' ); ?></option>
							<?php foreach ( $methods as $option ) : ?>
								<option value="<?php echo esc_attr( $option->method_id ); ?>" <?php selected( $method, $option->method_id ); ?>><?php echo esc_html( $option->label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="admin_ua_ship_morkva_settings_line">
						<label for="mrkv-log-country"><?php esc_html_e( 'Country', 'mrkv-ua-shipping' ); ?></label>
						<select id="mrkv-log-country" name="country">
							<option value=""><?php esc_html_e( 'Country', 'mrkv-ua-shipping' ); ?></option>
							<?php foreach ( $destinations as $iso ) : ?>
								<option value="<?php echo esc_attr( $iso ); ?>" <?php selected( $country, $iso ); ?>><?php echo esc_html( $countries[ $iso ] ?? $iso ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="admin_ua_ship_morkva_settings_line">
						<label for="mrkv-log-q"><?php esc_html_e( 'Product or error', 'mrkv-ua-shipping' ); ?></label>
						<input type="text" id="mrkv-log-q" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Product or error', 'mrkv-ua-shipping' ); ?>">
					</div>
					<div class="mrkv-log-actions">
						<button type="submit" class="button mrkv-log-filter"><?php esc_html_e( 'Filter', 'mrkv-ua-shipping' ); ?></button>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>"><?php esc_html_e( 'Reset', 'mrkv-ua-shipping' ); ?></a>
					</div>
				</form>
				<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="mrkv-log-results">
					<?php wp_nonce_field( self::PAGE, 'log_nonce' ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::PAGE ); ?>">
					<div class="mrkv-log-scroll">
						<table class="mrkv-log-table">
							<thead><tr>
								<?php foreach ( $columns as $column ) : ?>
									<th scope="col"><?php echo esc_html( $column ); ?></th>
								<?php endforeach; ?>
							</tr></thead>
							<tbody>
							<?php if ( ! $rows ) : ?>
								<tr><td colspan="9"><?php esc_html_e( 'No errors found.', 'mrkv-ua-shipping' ); ?></td></tr>
							<?php endif; ?>
							<?php foreach ( $rows as $row ) :
								$product = $row->product_id ? wc_get_product( $row->product_id ) : false;
								$link = $product ? get_edit_post_link( $product->get_parent_id() ?: $product->get_id() ) : '';
								$name = $product ? $product->get_name() : ( $row->product_id ? '#' . $row->product_id : '—' );
								$hint = MRKV_UA_SHIPPING_METHODS_NOTIFICATION::get_international_error_hint( (array) $row );
								?>
								<tr>
									<td data-label="<?php echo esc_attr( $columns[ 0 ] ); ?>"><?php echo esc_html( $row->method ); ?></td>
									<td data-label="<?php echo esc_attr( $columns[ 1 ] ); ?>"><?php echo esc_html( $countries[ $row->country ] ?? $row->country ); ?></td>
									<td data-label="<?php echo esc_attr( $columns[ 2 ] ); ?>"><?php if ( $link ) : ?>
										<a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $name ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $name ); ?>
									<?php endif; ?></td>
									<td data-label="<?php echo esc_attr( $columns[ 3 ] ); ?>"><?php echo esc_html( ( preg_match( '/\d$/', $row->code ) ? $row->code . ': ' : '' ) . $row->message ); ?></td>
									<td data-label="<?php echo esc_attr( $columns[ 4 ] ); ?>"><?php echo esc_html( $hint ?: '—' ); ?></td>
									<td data-label="<?php echo esc_attr( $columns[ 5 ] ); ?>"><?php echo absint( $row->occurrences ); ?></td>
									<td data-label="<?php echo esc_attr( $columns[ 6 ] ); ?>"><?php echo esc_html( wp_date( $format, $row->first_seen ) ); ?></td>
									<td data-label="<?php echo esc_attr( $columns[ 7 ] ); ?>"><?php echo esc_html( wp_date( $format, $row->last_seen ) ); ?></td>
									<td data-label="<?php echo esc_attr( $columns[ 8 ] ); ?>"><button class="mrkv-log-link" name="delete_id" value="<?php echo absint( $row->id ); ?>"><?php esc_html_e( 'Delete', 'mrkv-ua-shipping' ); ?></button></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php if ( $pages > 1 ) : ?>
						<p class="mrkv-log-pages"><?php echo wp_kses_post( paginate_links( array(
							'base'    => str_replace( '999999999', '%#%', add_query_arg( 'paged', 999999999 ) ),
							'current' => $page,
							'total'   => $pages,
						) ) ); ?></p>
					<?php endif; ?>
					<?php if ( $destinations ) : ?>
						<p class="mrkv-log-actions"><input type="checkbox" id="mrkv_confirm_clear" name="confirm_clear" value="1">
						<label for="mrkv_confirm_clear">
							<span class="admin_mrkv_ua_shipping__checkbox__input"><span class="admin_mrkv_ua_shipping_slider"></span></span> <?php esc_html_e( 'Confirm deletion of all entries, including filtered-out errors.', 'mrkv-ua-shipping' ); ?></label>
						<button class="mrkv-log-link" name="clear"><?php esc_html_e( 'Clear log', 'mrkv-ua-shipping' ); ?></button></p>
					<?php endif; ?>
				</form>
			</div>
		</div>
	</div>
</div>
