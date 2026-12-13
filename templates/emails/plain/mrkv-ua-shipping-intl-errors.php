<?php
/**
 * Email to the shop: international shipping was not calculated (plain text).
 *
 * @var string                             $email_heading
 * @var string                             $additional_content
 * @var array                              $rows   MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS::get_rows()
 * @var MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS $email
 */

# Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

echo esc_html__( 'This is an automatic morkva email that checks for errors in international shipping calculation.', 'mrkv-ua-shipping' ) . "\n\n";

echo esc_html__( 'The carrier could not calculate international shipping for these buyers, so they did not get the shipping price at checkout. Fix the cause, and the price will be calculated again.', 'mrkv-ua-shipping' ) . "\n\n";

foreach ( $rows as $row ) {
	echo "----------\n";
	echo esc_html__( 'Shipping method', 'mrkv-ua-shipping' ) . ': ' . esc_html( $row['method'] ) . "\n";
	echo esc_html__( 'Country', 'mrkv-ua-shipping' ) . ': ' . esc_html( $row['country'] ) . "\n";
	echo esc_html__( 'Goods', 'mrkv-ua-shipping' ) . ":\n";

	foreach ( $row['products'] as $product ) {
		echo '- ' . esc_html( $product['name'] ) . ' ' . esc_url_raw( $product['url'] ) . "\n";
	}

	echo esc_html__( 'Error', 'mrkv-ua-shipping' ) . ': ' . esc_html( $row['error'] ) . "\n";
	echo esc_html__( 'What to do', 'mrkv-ua-shipping' ) . ': ' . esc_html( $row['hint'] ) . "\n";
	/* translators: 1: how many times the error happened, 2: date and time of the last one */
	echo esc_html__( 'Times', 'mrkv-ua-shipping' ) . ': ' . esc_html( sprintf( __( '%1$d, the last on %2$s', 'mrkv-ua-shipping' ), $row['count'], $row['last'] ) ) . "\n\n";
}

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
