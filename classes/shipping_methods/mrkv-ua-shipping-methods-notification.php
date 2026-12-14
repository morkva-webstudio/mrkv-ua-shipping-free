<?php
# Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

# Check if class exist
if (!class_exists('MRKV_UA_SHIPPING_METHODS_NOTIFICATION'))
{
	/**
	 * Class for notification
	 */
	class MRKV_UA_SHIPPING_METHODS_NOTIFICATION
	{
		/**
		 * @var string Errors of international shipping waiting for the email
		 * */
		const INTL_ERRORS_OPTION = 'mrkv_ua_shipping_intl_errors';

		/**
		 * @var string Set while the last email is less than a day old
		 * */
		const INTL_ERRORS_SENT = 'mrkv_ua_shipping_intl_errors_sent';

		/**
		 * @var string Id of the email in WooCommerce → Settings → Emails
		 * */
		const INTL_ERRORS_EMAIL = 'mrkv_ua_shipping_intl_errors';

		/**
		 * @var int Different errors kept until the email: the oldest go first
		 * */
		const INTL_ERRORS_MAX = 30;

		/**
		 * @var bool The email is planned for the end of this request
		 * */
		private static $intl_errors_planned = false;

		/**
		 * Constructor for notification
		 * */
		function __construct()
		{
			add_filter( 'woocommerce_email_classes', array( $this, 'add_email_classes' ) );
		}

		/**
		 * Email about international shipping errors in WooCommerce → Settings → Emails
		 * @param array $emails Email classes
		 * @return array
		 * */
		public function add_email_classes( $emails )
		{
			$emails['MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS'] = new MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS();

			return $emails;
		}

		/**
		 * Keep an error of international shipping for the shop's email: the buyer got no price from the carrier.
		 * The same error (carrier, method, country, code, text, goods) is counted, not repeated.
		 * @param array $error carrier, method, country, code, message, products (from products_of_package())
		 * */
		public static function add_international_error( $error )
		{
			$settings = get_option( 'woocommerce_' . self::INTL_ERRORS_EMAIL . '_settings' );

			if ( is_array( $settings ) && isset( $settings['enabled'] ) && 'no' === $settings['enabled'] ) {
				return;
			}

			$error = wp_parse_args( $error, array(
				'carrier'  => '',
				'method'   => '',
				'country'  => '',
				'code'     => '',
				'message'  => '',
				'products' => array(),
			) );

			$key = md5( wp_json_encode( array( $error['carrier'], $error['method'], $error['country'], $error['code'], $error['message'], $error['products'] ) ) );
			$errors = get_option( self::INTL_ERRORS_OPTION, array() );
			$errors = is_array( $errors ) ? $errors : array();
			$now = time();

			if ( isset( $errors[ $key ] ) ) {
				$errors[ $key ]['count']++;
				$errors[ $key ]['last'] = $now;
			} else {
				$errors[ $key ] = $error + array( 'count' => 1, 'first' => $now, 'last' => $now );
			}

			if ( count( $errors ) > self::INTL_ERRORS_MAX ) {
				uasort( $errors, function ( $a, $b ) { return $b['last'] - $a['last']; } );
				$errors = array_slice( $errors, 0, self::INTL_ERRORS_MAX, true );
			}

			update_option( self::INTL_ERRORS_OPTION, $errors, false );

			if ( ! self::$intl_errors_planned ) {
				self::$intl_errors_planned = true;
				// After the cart is calculated: all the errors of this request go in one email.
				add_action( 'shutdown', array( __CLASS__, 'send_international_errors' ) );
			}
		}

		/**
		 * Send the kept errors, at most one email a day. A failed email keeps the errors for the next day.
		 * @return bool Sent
		 * */
		public static function send_international_errors()
		{
			if ( get_transient( self::INTL_ERRORS_SENT ) ) {
				return false;
			}

			$errors = get_option( self::INTL_ERRORS_OPTION, array() );

			if ( empty( $errors ) || ! is_array( $errors ) || ! function_exists( 'WC' ) ) {
				return false;
			}

			// Taken before sending: a parallel request does not send a second email.
			set_transient( self::INTL_ERRORS_SENT, time(), DAY_IN_SECONDS );

			$emails = WC()->mailer()->get_emails();

			if ( empty( $emails['MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS'] ) ) {
				return false;
			}

			uasort( $errors, function ( $a, $b ) { return $b['last'] - $a['last']; } );

			if ( ! $emails['MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS']->trigger( array_values( $errors ) ) ) {
				return false;
			}

			delete_option( self::INTL_ERRORS_OPTION );

			return true;
		}

		/**
		 * Goods of the package for the email: product and variation ids
		 * @param array $package Package of the cart
		 * @return array
		 * */
		public static function products_of_package( $package )
		{
			$products = array();

			if ( empty( $package['contents'] ) || ! is_array( $package['contents'] ) ) {
				return $products;
			}

			foreach ( $package['contents'] as $item ) {
				$products[] = array(
					'product_id'   => isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0,
					'variation_id' => isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0,
				);
			}

			return $products;
		}

		/**
		 * What the shop can do about the error
		 * @param array $error Kept error
		 * @return string
		 * */
		public static function get_international_error_hint( $error )
		{
			switch ( isset( $error['code'] ) ? $error['code'] : '' ) {
				case 'UPE10002':
					return __( 'US customs did not accept the product name: the error text says what to add. Rename the product so that it says what the item is, what it is made of and what it is for. Customs gets the name in the language of the cart, in Latin letters.', 'mrkv-ua-shipping' );
				case 'UPE01002':
					return __( 'The HS code does not exist. Check the code in the product attribute or the general HS code in the Ukrposhta settings.', 'mrkv-ua-shipping' );
				case 'UPE01003':
					return __( 'Ukrposhta does not accept this kind of shipment to this country. Choose another package type in the shipping method or turn the method off in this shipping zone.', 'mrkv-ua-shipping' );
				case 'currency':
					return __( 'There is no exchange rate for this currency. Check the rates of your currency switcher.', 'mrkv-ua-shipping' );
				case 'http':
					return __( 'The carrier could not be reached. If this repeats, check the connection of the site to the carrier API.', 'mrkv-ua-shipping' );
				default:
					return __( 'Check the error text and the plugin log.', 'mrkv-ua-shipping' );
			}
		}
	}
}
