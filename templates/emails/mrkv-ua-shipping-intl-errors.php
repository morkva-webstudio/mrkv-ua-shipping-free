<?php
/**
 * Email to the shop: international shipping was not calculated (HTML).
 *
 * @var string                             $email_heading
 * @var string                             $additional_content
 * @var array                              $rows   MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS::get_rows()
 * @var MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS $email
 */

# Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p><?php esc_html_e( 'This is an automatic morkva email that checks for errors in international shipping calculation.', 'mrkv-ua-shipping' ); ?></p>

<p><?php esc_html_e( 'The carrier could not calculate international shipping for these buyers, so they did not get the shipping price at checkout. Fix the cause, and the price will be calculated again.', 'mrkv-ua-shipping' ); ?></p>

<?php foreach ( $rows as $i => $row ) : ?>
	<?php if ( $i ) : ?>
		<hr style="border: 0; border-top: 1px solid #e5e5e5; margin: 0 0 24px;">
	<?php endif; ?>
	<table class="td" cellspacing="0" cellpadding="6" border="1" style="width: 100%; margin-bottom: 24px;">
		<tbody>
			<tr>
				<th class="td" scope="row" style="text-align: left; width: 30%;"><?php esc_html_e( 'Shipping method', 'mrkv-ua-shipping' ); ?></th>
				<td class="td" style="text-align: left;"><?php echo esc_html( $row['method'] ); ?></td>
			</tr>
			<tr>
				<th class="td" scope="row" style="text-align: left; width: 30%;"><?php esc_html_e( 'Country', 'mrkv-ua-shipping' ); ?></th>
				<td class="td" style="text-align: left;"><?php echo esc_html( $row['country'] ); ?></td>
			</tr>
			<tr>
				<th class="td" scope="row" style="text-align: left; width: 30%;"><?php esc_html_e( 'Goods', 'mrkv-ua-shipping' ); ?></th>
				<td class="td" style="text-align: left;">
					<?php foreach ( $row['products'] as $i => $product ) : ?>
						<?php echo $i ? '<br>' : ''; ?><a href="<?php echo esc_url( $product['url'] ); ?>"><?php echo esc_html( $product['name'] ); ?></a>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th class="td" scope="row" style="text-align: left; width: 30%;"><?php esc_html_e( 'Error', 'mrkv-ua-shipping' ); ?></th>
				<td class="td" style="text-align: left;"><?php echo esc_html( $row['error'] ); ?></td>
			</tr>
			<tr>
				<th class="td" scope="row" style="text-align: left; width: 30%;"><?php esc_html_e( 'What to do', 'mrkv-ua-shipping' ); ?></th>
				<td class="td" style="text-align: left;"><?php echo esc_html( $row['hint'] ); ?></td>
			</tr>
			<tr>
				<th class="td" scope="row" style="text-align: left; width: 30%;"><?php esc_html_e( 'Times', 'mrkv-ua-shipping' ); ?></th>
				<td class="td" style="text-align: left;">
					<?php
					/* translators: 1: how many times the error happened, 2: date and time of the last one */
					echo esc_html( sprintf( __( '%1$d, the last on %2$s', 'mrkv-ua-shipping' ), $row['count'], $row['last'] ) );
					?>
				</td>
			</tr>
		</tbody>
	</table>
<?php endforeach; ?>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
