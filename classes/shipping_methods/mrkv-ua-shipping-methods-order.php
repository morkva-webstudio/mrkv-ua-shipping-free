<?php
if ( ! defined( 'ABSPATH' ) ) exit; 

if (!class_exists('MRKV_UA_SHIPPING_METHODS_ORDER'))
{
	class MRKV_UA_SHIPPING_METHODS_ORDER
	{
		function __construct()
		{
			add_action('woocommerce_checkout_create_order', array($this, 'mrkv_ua_ship_create_order'));
			add_action('woocommerce_checkout_update_user_meta', array($this, 'mrkv_ua_ship_update_user_meta'), 10, 2);
		}

		public function mrkv_ua_ship_create_order($order)
		{
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
	        if ( isset( $_POST['shipping_method'][0] ) ) 
	        {
				$shipping_method_post = sanitize_text_field( wp_unslash( $_POST['shipping_method'][0] ) );
	        	$keys_shipping = array_keys(MRKV_UA_SHIPPING_LIST);
	        	$key = '';
	        	$current_shipping = '';
	        	$has_mrkv_ua_ship = '';

				foreach($keys_shipping as $key_ship)
				{
					if(str_contains($shipping_method_post, $key_ship))
					{
						$key = $key_ship;
					}
				}

				if($key)
				{
					foreach(MRKV_UA_SHIPPING_LIST[$key]['method'] as $method_slug => $method_data)
					{
						$clean_shipping_method = preg_replace('/_\d+$/', '', $shipping_method_post);
						
						if($clean_shipping_method == $method_slug)
						{
							$current_shipping = $method_slug;
							$has_mrkv_ua_ship = true; 
							break;
						}
					}

					if($has_mrkv_ua_ship && $current_shipping)
					{
						foreach(MRKV_UA_SHIPPING_LIST[$key]['method'][$current_shipping]['checkout_fields'] as $field_id => $field_val)
		    			{
		    				if(isset($_POST[$current_shipping . $field_id]) && isset($field_val['replace']))
		    				{
								$raw = wp_unslash( $_POST[ $current_shipping . $field_id ] );
								$value = is_scalar( $raw ) ? sanitize_text_field( wp_specialchars_decode( $raw, ENT_QUOTES ) ) : '';
								$replace = $field_val['replace'];

								if ( in_array( $replace, array( '_city', '_state', '_address_1', '_address_2', '_postcode' ), true ) ) {
									$order->{ 'set_billing' . $replace }( $value );
									$order->{ 'set_shipping' . $replace }( $value );
									$order->update_meta_data( '_' . $current_shipping . $field_id, $value );
								} else {
									$order->update_meta_data( $current_shipping . $field_id, $value );
								}
		    				}
		    			}
		    			
		    			$order->save();
					}
				}
	        }
		}

		public function mrkv_ua_ship_update_user_meta($user_id, $posted)
		{
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
			if ( ! isset( $_POST['shipping_method'][0] ) ) {
				return;
			}

			$shipping_method_post = sanitize_text_field( wp_unslash( $_POST['shipping_method'][0] ) );
			$keys_shipping = array_keys(MRKV_UA_SHIPPING_LIST);
			$key = '';
			$current_shipping = '';
			
			foreach($keys_shipping as $key_ship)
			{
				if(str_contains($shipping_method_post, $key_ship))
				{
					$key = $key_ship;
				}
			}

			if($key)
			{
				foreach(MRKV_UA_SHIPPING_LIST[$key]['method'] as $method_slug => $method_data)
				{
					$clean_shipping_method = preg_replace('/_\d+$/', '', $shipping_method_post);
					if($clean_shipping_method == $method_slug)
					{
						$current_shipping = $method_slug;
						break;
					}
				}

				if($current_shipping)
				{
					foreach(MRKV_UA_SHIPPING_LIST[$key]['method'][$current_shipping]['checkout_fields'] as $field_id => $field_val)
					{
						if(isset($_POST[$current_shipping . $field_id]) && isset($field_val['replace']))
						{
							$field_data = sanitize_text_field( wp_unslash($_POST[$current_shipping . $field_id]));

							if($field_val['replace'] == '_city') {
								$clean_data = stripslashes($field_data);
								update_user_meta($user_id, 'billing_city', $clean_data);
								update_user_meta($user_id, 'shipping_city', $clean_data);
								update_user_meta($user_id, $current_shipping . $field_id, $clean_data);
							}
							elseif($field_val['replace'] == '_state') {
								$clean_data = stripslashes($field_data);
								update_user_meta($user_id, 'billing_state', $clean_data);
								update_user_meta($user_id, 'shipping_state', $clean_data);
								update_user_meta($user_id, $current_shipping . $field_id, $clean_data);
							}
							elseif($field_val['replace'] == '_address_1') {
								$clean_data = sanitize_text_field( wp_specialchars_decode( $field_data, ENT_QUOTES ) );
								update_user_meta($user_id, 'billing_address_1', $clean_data);
								update_user_meta($user_id, 'shipping_address_1', $clean_data);
								update_user_meta($user_id, $current_shipping . $field_id, $clean_data);
							}
							elseif($field_val['replace'] == '_postcode') {
								update_user_meta($user_id, 'billing_postcode', $field_data);
								update_user_meta($user_id, 'shipping_postcode', $field_data);
								update_user_meta($user_id, $current_shipping . $field_id, $field_data);
							}
							elseif($field_val['replace'] == '_address_2') {
								$clean_data = stripslashes($field_data);
								update_user_meta($user_id, 'billing_address_2', $clean_data);
								update_user_meta($user_id, 'shipping_address_2', $clean_data);
								update_user_meta($user_id, $current_shipping . $field_id, $clean_data);
							}
						}
					}
				}
			}
		}
	}
}