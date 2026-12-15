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
		const SETTINGS = 'woocommerce_' . self::INTL_ERRORS_EMAIL . '_settings';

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
			add_action( 'wp_scheduled_delete', array( 'MRKV_UA_SHIPPING_INTL_LOG', 'prune' ) );
			add_action( 'admin_init', array( 'MRKV_UA_SHIPPING_INTL_LOG', 'install' ) );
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

		public static function enabled() {
			$settings = get_option( self::SETTINGS, array() );
			return isset( $settings['enabled'] ) && 'yes' === $settings['enabled'];
		}

		public static function api_message( $data, $fallback, $validation = false ) {
			if ( is_string( $data ) && '' !== $data ) {
				return $data;
			}
			$messages = array();
			$fields = array( 'fault', 'errors', 'error', 'message', 'errorMessage', 'detail', 'details', 'additionalInfo', 'additionalInformation', 'description', 'violations' );
			foreach ( (array) $data as $field => $value ) {
				// Only validation containers can use arbitrary field names as message keys.
				$known = is_int( $field ) || in_array( $field, $fields, true );
				if ( $validation && ! $known && preg_match( '/^(?:value|input|invalidValue|rejectedValue|code|field|path|payload|request|headers|password|api[_-]?key|token|authorization|secret)$/i', $field ) ) {
					continue;
				}
				if ( is_array( $value ) ) {
					$nested_validation = in_array( $field, array( 'errors', 'violations' ), true );
					if ( ! $known && ! $validation ) {
						$value = array_filter( $value, 'is_array' ) + array_intersect_key( $value, array_flip( $fields ) );
					}
					$value = self::api_message( $value, '', $nested_validation || ( $validation && ! $known ) );
				} elseif ( ! $known && ! $validation ) {
					continue;
				}
				if ( is_string( $value ) && '' !== $value ) {
					// Keep the field identifiable even when the message is just "Required".
					if ( $validation && preg_match( '/^sender[.\[_-]?divisionId\]?$/i', $field ) ) {
						$value = 'SenderDivisionId: ' . $value;
					}
					$messages[] = $value;
				}
			}
			return $messages ? implode( '; ', array_unique( $messages ) ) : $fallback;
		}

		public static function rate_error( $data, $status, $fallback ) {
			$status = absint( $status );
			$code = $data['code'] ?? $data['fault']['code'] ?? '';
			$code = is_scalar( $code ) && preg_match( '/^[A-Z]{0,8}[0-9]{1,6}$/', (string) $code ) ? (string) $code : '';
			$message = self::api_message( $data, $fallback );
			if ( ! $status && is_string( $data ) ) {
				$code = 'http';
			} elseif ( in_array( $status, array( 401, 403 ), true ) ) {
				if ( $code && (string) $status !== $code ) {
					$message = $code . ': ' . $message;
				}
				$code = 'auth';
			}

			if ( $status ) {
				$message = 'HTTP ' . $status . ': ' . $message;
			}
			return array( 'code' => $code, 'message' => $message );
		}

		private static function safe_message( $message ) {
			$message = sanitize_textarea_field( $message );
			if ( WC()->customer ) {
				$customer = WC()->customer;
				foreach ( array( 'billing', 'shipping' ) as $group ) {
					foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'postcode', 'email', 'phone' ) as $field ) {
						$getter = 'get_' . $group . '_' . $field;
						$value = method_exists( $customer, $getter ) ? trim( (string) $customer->$getter( 'edit' ) ) : '';
						if ( '' !== $value ) {
							$message = preg_replace( '~(?<![\p{L}\d])' . preg_quote( $value, '~' ) . '(?![\p{L}\d])~iu', '[…]', $message );
						}
					}
				}
			}
			$message = preg_replace( '~https?://\S+|[^\s;]+@[^\s;]+|(?:\+?\d[\s().-]*){7,}|[a-z0-9_-]{28,}~iu', '[…]', $message );
			return preg_replace( '~(?:authorization|bearer|api[ _-]?key|password|secret|token|phone(?:number)?|e-?mail|address(?:line)?[12]?|recipient|sender(?![. _-]+division(?:[. _-]*id)?\b)|customer|(?:first|last|full)Name|адрес[аи]|телефон|отримувач|відправник|прізвище|вул\.|street)(?!\p{L})[^;\n]*~iu', '[…]', $message );
		}

		public static function add_international_error( $error ) {
			$error = wp_parse_args( $error, array(
				'carrier'  => '',
				'method'   => '',
				'country'  => '',
				'code'     => '',
				'message'  => '',
				'products' => array(),
			) );
			$error['country'] = strtoupper( trim( $error['country'] ) );
			if ( 'UA' === $error['country'] || ! preg_match( '/^[A-Z]{2}$/', $error['country'] ) ) {
				return;
			}
			$error['method'] = sanitize_text_field( $error['method'] );
			$error['method_id'] = sanitize_key( $error['method_id'] ?? $error['carrier'] . '-' . md5( $error['method'] ) );
			$error['code'] = preg_match( '/^(?:http|currency|auth|weight|size|items|[A-Z]{0,8}\d{1,6})$/', $error['code'] ) ? $error['code'] : '';
			$error['message'] = self::safe_message( $error['message'] );
			MRKV_UA_SHIPPING_INTL_LOG::record( $error );

			if ( ! self::enabled() ) {
				return;
			}

			$key = md5( wp_json_encode( array( $error['method_id'], $error['country'], $error['code'] ?: $error['message'], $error['products'] ) ) );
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
			if ( ! self::enabled() || get_transient( self::INTL_ERRORS_SENT ) ) {
				return false;
			}

			$errors = get_option( self::INTL_ERRORS_OPTION, array() );

			if ( empty( $errors ) || ! is_array( $errors ) || ! function_exists( 'WC' ) ) {
				return false;
			}

			$emails = WC()->mailer()->get_emails();

			if ( empty( $emails['MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS'] ) ) {
				return false;
			}

			uasort( $errors, function ( $a, $b ) { return $b['last'] - $a['last']; } );

			foreach ( $errors as &$error ) {
				$error['message'] = self::safe_message( $error['message'] );
			}
			unset( $error );

			global $wpdb;
			$lock = md5( $wpdb->options . self::INTL_ERRORS_SENT );
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
				return false;
			}
			try {
				if ( ! wp_using_ext_object_cache() ) {
					wp_cache_delete( 'notoptions', 'options' );
					wp_cache_delete( '_transient_' . self::INTL_ERRORS_SENT, 'options' );
					wp_cache_delete( '_transient_timeout_' . self::INTL_ERRORS_SENT, 'options' );
				}
				if ( ! self::enabled() || get_transient( self::INTL_ERRORS_SENT ) ) {
					return false;
				}
				set_transient( self::INTL_ERRORS_SENT, time(), DAY_IN_SECONDS );
			} finally {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			}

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
			if ( 'nova-global' === ( $error['carrier'] ?? '' ) || 0 === strpos( $error['method_id'] ?? '', 'mrkv_ua_shipping_nova-global_' ) ) {
				if ( empty( $error['code'] ) ) {
					return __( 'Check the destination, shipment type and weight against the Nova Global rate table.', 'mrkv-ua-shipping' );
				}
			}
			switch ( isset( $error['code'] ) ? $error['code'] : '' ) {
				case 'UPE10002':
					return __( 'US customs did not accept the product name: the error text says what to add. Rename the product so that it says what the item is, what it is made of and what it is for. Customs gets the name in the language of the cart, in Latin letters.', 'mrkv-ua-shipping' );
				case 'UPE01002':
					return __( 'The HS code does not exist. Check the code in the product attribute or the general HS code in the Ukrposhta settings.', 'mrkv-ua-shipping' );
				case 'UPE01003':
					return __( 'Ukrposhta does not accept this kind of shipment to this country. Choose another package type in the shipping method or turn the method off in this shipping zone.', 'mrkv-ua-shipping' );
				case 'auth':
					return __( 'Check the carrier credentials and access to the rate API for the selected environment.', 'mrkv-ua-shipping' );
				case 'weight':
					return __( 'Check product weights and the default shipment weight. For an overweight shipment, choose a different package type.', 'mrkv-ua-shipping' );
				case 'size':
					return __( 'Check the package dimensions or choose a different package type.', 'mrkv-ua-shipping' );
				case 'items':
					return __( 'Reduce the number of different items in the shipment.', 'mrkv-ua-shipping' );
				case 'currency':
					return __( 'There is no exchange rate for this currency. Check the rates of your currency switcher.', 'mrkv-ua-shipping' );
				case 'http':
					return __( 'The carrier could not be reached. If this repeats, check the connection of the site to the carrier API.', 'mrkv-ua-shipping' );
				default:
					return '';
			}
		}
	}
}
