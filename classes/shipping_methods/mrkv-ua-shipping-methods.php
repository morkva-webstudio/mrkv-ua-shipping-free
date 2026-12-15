<?php
# Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;
# Check if class exist
if (!class_exists('MRKV_UA_SHIPPING_METHODS'))
{
	/**
	 * Class for setup shipping methods 
	 */
	class MRKV_UA_SHIPPING_METHODS
	{
		/**
		 * Constructor for plugin shipping methods
		 * */
		function __construct()
		{
			# Setup woo plugin shipping methods ajax
			new MRKV_UA_SHIPPING_METHODS_AJAX();

			# Email to the shop about international shipping errors
			new MRKV_UA_SHIPPING_METHODS_NOTIFICATION();

			# Load settings page constants
			add_action( 'wp_loaded', array($this, 'get_shipping_admin_settings'));
			add_action( 'admin_init', array($this, 'get_shipping_admin_settings_admin'));
			add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_nova_quote' ), 10, 2 );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_block_nova_quote' ), 5, 2 );
			add_action( 'woocommerce_after_shipping_rate', array( $this, 'show_rejected_division' ) );
			add_filter('template_redirect', array($this, 'mrkv_save_page_context_to_session'), 10, 2);
		}

		const NOVA_WAREHOUSE = 'mrkv-ua-shipping/mrkv_ua_shipping_nova-poshta_international_warehouse';

		// WooCommerce can recalculate the same package after we clear its session fields.
		private static $rejected_divisions = array();

		public static function rejected_nova_division( $country ) {
			return self::$rejected_divisions[ $country ] ?? '';
		}

		public static function clear_nova_warehouse( $fields ) {
			foreach ( array( '', '_ref', '_number' ) as $suffix ) {
				unset( $fields[ self::NOVA_WAREHOUSE . $suffix ], $fields[ self::NOVA_WAREHOUSE . $suffix . '_hidden_val' ] );
			}
			return $fields;
		}

		// Keep the rate selectable while the customer corrects their destination.
		public static function pending_nova_rate( $rate, $division = '', $country = '' ) {
			$rate['meta_data']['_mrkv_pending_quote'] = 'yes';
			if ( '' !== $division ) {
				$fields = (array) WC()->session->get( 'mrkv_checkout_block_fields', array() );
				if ( ( $fields[ self::NOVA_WAREHOUSE . '_ref' ] ?? '' ) === (string) $division ) {
					if ( $country ) {
						self::$rejected_divisions[ $country ] = (string) $division;
					}
					WC()->session->set( 'mrkv_checkout_block_fields', self::clear_nova_warehouse( $fields ) ?: null );
					WC()->session->set( 'mrkv_nova_warehouse_country', null );
				}
				$rate['meta_data']['mrkv_rejected_division'] = (string) $division;
				$rate['label'] .= ' — ' . __( 'Please select another Nova Post branch.', 'mrkv-ua-shipping' );
			}
			return $rate;
		}

		public function show_rejected_division( $rate ) {
			$division = $rate->get_meta_data()['mrkv_rejected_division'] ?? '';
			if ( '' !== $division ) {
				echo '<span hidden data-mrkv-rejected-division="' . esc_attr( $division ) . '"></span>';
			}
		}

		public function validate_nova_quote( $data, $errors ) {
			$chosen = WC()->session->get( 'chosen_shipping_methods', array() );
			if ( ! $chosen ) {
				$chosen = $data['shipping_method'] ?? array();
			}
			foreach ( WC()->shipping()->get_packages() as $index => $package ) {
				$rate = $package['rates'][ $chosen[ $index ] ?? '' ] ?? null;
				if ( $rate && ! empty( $rate->get_meta_data()['_mrkv_pending_quote'] ) ) {
					$errors->add( 'mrkv_pending_quote', __( 'Select a Nova Post destination to calculate shipping or choose another shipping method.', 'mrkv-ua-shipping' ) );
					return;
				}
			}
		}

		public function validate_block_nova_quote( $order, $request ) {
			if ( 'POST' !== $request->get_method() ) {
				return;
			}
			foreach ( $order->get_shipping_methods() as $item ) {
				if ( $item->get_meta( '_mrkv_pending_quote' ) ) {
					throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
						'mrkv_pending_quote',
						__( 'Select a Nova Post destination to calculate shipping or choose another shipping method.', 'mrkv-ua-shipping' ),
						400
					);
				}
			}
		}

		public function mrkv_save_page_context_to_session() {

			if (is_admin() || !WC()->session) return;

			$url = '';
			if ( isset( $_SERVER['REQUEST_URI'] ) ) {
				$url = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			}

			if ( empty( $url ) ) {
				return;
			}

			$shop_id   = wc_get_page_id( 'shop' );
			$shop_slug = $shop_id > 0 ? wp_make_link_relative( get_permalink( $shop_id ) ) : '/shop';

			if ( '/' === $shop_slug ) {
				$is_forbidden = ( strpos( $url, 'product' ) !== false || rtrim( strtok( $url, '?' ), '/' ) === '' );
			} else {
				$is_forbidden = ( strpos( $url, 'product' ) !== false || strpos( $url, $shop_slug ) !== false );
			}

			if ( $is_forbidden !== WC()->session->get( 'mrkv_is_on_product_page', false ) ) {
				WC()->session->set( 'mrkv_is_on_product_page', $is_forbidden );
				WC()->session->save_data();
			}

		}

		/**
		 * Add shippings settings admin page
		 * **/
		public function get_shipping_admin_settings_admin()
		{
			global $plugin_page;

			# Check page data
			if(isset( $plugin_page ))
			{
				# Loop all shipping
				foreach(MRKV_UA_SHIPPING_LIST as $slug => $shipping)
				{
					# Check if settings shipping page
					if($plugin_page == 'mrkv_ua_shipping_' . $slug)
					{
						define('MRKV_UA_SHIPPING_SETTINGS_SLUG', $slug);

						global $mrkv_global_option_generator;
						$mrkv_global_option_generator = new MRKV_UA_SHIPPING_OPTION_FIELDS();
						define('MRKV_OPTION_OBJECT_NAME', MRKV_UA_SHIPPING_SETTINGS_SLUG . '_m_ua_settings');
						define('MRKV_SHIPPING_SETTINGS', get_option(MRKV_OPTION_OBJECT_NAME));
						
						$api_class = MRKV_UA_SHIPPING_LIST[MRKV_UA_SHIPPING_SETTINGS_SLUG]['api_class'];
						global $mrkv_global_shipping_object;
						$mrkv_global_shipping_object = new $api_class(MRKV_SHIPPING_SETTINGS);
						$shipping_setting_class = MRKV_UA_SHIPPING_LIST[$slug]['settings_class'];

						new $shipping_setting_class();
					}
					elseif(str_contains($plugin_page, 'mrkv_ua_shipping_' . $slug))
					{
						define('MRKV_UA_SHIPPING_SETTINGS_SLUG', $slug);
						define('MRKV_UA_SHIPPING_SETTINGS_PAGE_SLUG', str_replace('mrkv_ua_shipping_' . $slug . '_', "", $plugin_page));

						if(MRKV_UA_SHIPPING_SETTINGS_PAGE_SLUG == 'invoices')
						{
							define('MRKV_OPTION_OBJECT_NAME', MRKV_UA_SHIPPING_SETTINGS_SLUG . '_m_ua_settings');
							define('MRKV_SHIPPING_SETTINGS', get_option(MRKV_OPTION_OBJECT_NAME));
						
							$api_class = MRKV_UA_SHIPPING_LIST[MRKV_UA_SHIPPING_SETTINGS_SLUG]['api_class'];
							global $mrkv_global_shipping_object;
							$mrkv_global_shipping_object = new $api_class(MRKV_SHIPPING_SETTINGS);
						}
					}
				}
			}
		}

		/**
		 * Add shippings settings admin page
		 * **/
		public function get_shipping_admin_settings()
		{
			$m_ua_active_plugins = get_option('m_ua_active_plugins');
			
			foreach(MRKV_UA_SHIPPING_LIST as $slug => $shipping)
			{
				if(isset($m_ua_active_plugins[$slug]['enabled']) && $m_ua_active_plugins[$slug]['enabled'] == 'on')
				{
					# Setup woo plugin shipping methods checkout
					new MRKV_UA_SHIPPING_METHODS_CHECKOUT();

					# Setup woo plugin shipping methods order
					new MRKV_UA_SHIPPING_METHODS_ORDER();

					# Setup woo plugin shipping methods cron
					new MRKV_UA_SHIPPING_METHODS_CRON();

					break;
				}
			}
		}
	}
}