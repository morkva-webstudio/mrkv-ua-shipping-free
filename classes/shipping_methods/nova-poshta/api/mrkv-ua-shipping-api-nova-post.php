<?php
# Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit; 

# Check if class exist
if (!class_exists('MRKV_UA_SHIPPING_API_NOVA_POST'))
{
	/**
	 * Class for setup nova poshta api
	 */
	class MRKV_UA_SHIPPING_API_NOVA_POST
	{
		/**
		 * @var string API URL
		 * */
		private $api_url = 'https://api.novapost.com/v.1.0/';

		/**
		 * @var string API URL
		 * */
		private $sandbox_api_url = 'https://api-stage.novapost.pl/v.1.0/';

		/**
		 * @param array Settings
		 * */
		private $settings_method;

		private $jwt_key_key;

		/**
		 * @param object Log
		 * */
		public $debug_log;
		public $last_status = 0;

		/**
		 * @var mixed API Active
		 * */
		public $active_api;

		/**
		 * @var string Method Slug
		 * */
		public $slug_method = 'nova-poshta';

		/**
		 * Constructor for nova poshta api
		 * */
		function __construct($settings)
		{
			# Set data
			$this->settings_method = $settings;
			$this->debug_log = new MRKV_UA_SHIPPING_LOG($this->get_debug_enabled());
			$this->active_api = $this->get_api_key_active();
		}

		public function get_current_api_url()
		{
			if(isset($this->settings_method['internal_api_server']) && $this->settings_method['internal_api_server'] == 'production')
	    	{
	    		return $this->api_url;
	    	}
	    	else
	    	{
	    		return $this->sandbox_api_url;
	    	}
		}

		/**
		 * Return the international delivery cost in shop currency or a loggable error.
		 */
		public function international_quote( $args ) {
			$data = $this->send_post_request( $args, 'shipments/calculations', 'POST' );
			// Nova Post can omit the type, especially when the sender pays.
			$delivery = null;
			foreach ( (array) ( $data['services'] ?? array() ) as $service ) {
				$type = $service['serviceType'] ?? '';
				// For some countries the insurance comes without a type, only with its code.
				if ( 'AdditionalServices' === $type || 'Insurance' === ( $service['serviceCode'] ?? '' ) ) {
					continue;
				}
				$price = $service['price'] ?? null;
				$currency = $service['currencyCode'] ?? '';
				if ( ! is_numeric( $price ) || $price <= 0 || ! is_string( $currency ) || '' === trim( $currency ) ) {
					continue;
				}
				if ( 'InternationalServices' === $type ) {
					$delivery = $service;
					break;
				}
				$delivery = $delivery ?? $service;
			}

			if ( $delivery ) {
				$price = $delivery['price'];
				$currency = $delivery['currencyCode'];
				$target = get_woocommerce_currency();
				if ( $currency === $target ) {
					return array( 'cost' => $price );
				}

				$date = new DateTime( 'today', wp_timezone() );
				$date->setTimezone( new DateTimeZone( 'UTC' ) );
				$exchange = $this->send_post_request( array(
					'amount'       => $price,
					'countryCode'  => 'UA',
					'currencyCode' => $currency,
					'date'         => $date->format( 'Y-m-d\T00:00:00.000000\Z' ),
				), 'exchange-rates/conversion', 'POST' );

				foreach ( (array) ( $exchange['convertedCurrencies'] ?? array() ) as $converted ) {
					$amount = $converted['amount'] ?? null;
					if ( $target === ( $converted['currencyCode'] ?? '' ) && is_numeric( $amount ) && $amount > 0 ) {
						return array( 'cost' => $amount );
					}
				}

				$error = MRKV_UA_SHIPPING_METHODS_NOTIFICATION::rate_error( $exchange, $this->last_status, sprintf( 'Nova Post returned no exchange rate %s/%s', $currency, $target ) );
				if ( ! $error['code'] ) {
					$error['code'] = 'currency';
				}
				return array( 'error' => $error );
			}

			return array( 'error' => MRKV_UA_SHIPPING_METHODS_NOTIFICATION::rate_error( $data, $this->last_status, 'Nova Post returned no delivery price' ) );
		}

		/**
		 * Send general request
		 * @param array Params query
		 * 
		 * @return mixed Answer
		 * */
		public function send_post_request($mrkv_ua_shipping_args, $slug, $method) 
	    {
			# Save to log
			$this->debug_log->add_data_request(\wp_json_encode( $mrkv_ua_shipping_args ));

			if($method == 'POST')
			{	
				$response = wp_remote_post( $this->get_current_api_url() . $slug, array(
                    'method'      => 'POST',
                    'timeout'     => 30,
                    'headers'     => [
                        'Content-Type' => 'application/json',
                        'Authorization' => $this->jwt_key_key
                    ],
                    'body'        => wp_json_encode( $mrkv_ua_shipping_args ),
                    'data_format' => 'body',
                ) );
			}
			else
			{
				$response = wp_remote_get($this->get_current_api_url() . $slug, [
				    'headers' => [
				      'Authorization' => $this->jwt_key_key
				    ],
				  'timeout' => 30
				]);
			}

			$this->last_status = (int) wp_remote_retrieve_response_code( $response );

			if ( !is_wp_error( $response ) ) 
            {
                $body = wp_remote_retrieve_body( $response );
                return json_decode( $body, true );
            }
            else
            {
            	$error_message = $response->get_error_message();

            	# Save to log
				$this->debug_log->add_data_error($error_message);
            	# Return error string
				return $error_message;
            }
	    }

	    public function get_jwt_key()
	    {
	    	$api_url = 
	    	$token_json = wp_remote_get($this->get_current_api_url() . 'clients/authorization?apiKey=' . $this->settings_method['internal_api_key'], [
			    'headers' => [
			      
			    ],
			  'timeout' => 30
			]);

			$token = json_decode($token_json['body'], true);

			if(is_array($token) && isset($token['jwt']))
			{
				$this->jwt_key_key = $token['jwt'];
				return $token['jwt'];
			}
			else
			{
				return false;
			}
	    }

	    /**
	     * Check api key correct
	     * @return mixed Api status
	     * */
		private function get_api_key_active()
	    {
	    	if(isset($this->settings_method['internal_api_key']) && $this->settings_method['internal_api_key'])
	    	{
	    		# Send request
	    		$obj = $this->get_jwt_key();

	    		if($obj)
	    		{
	    			return true;
	    		}
	    		else
	    		{
	    			# Return false
	    			return __('API key incorrect', 'mrkv-ua-shipping');
	    		}
	    	}
	    	else
	    	{
				# Return false
	    		return false;
	    	}
	    }

	    /**
	     * Get Api Key
	     * @return string API Key
	     * */
	    public function get_api_key()
	    {
	    	if(isset($this->settings_method['internal_api_key']) && $this->settings_method['internal_api_key'])
	    	{
	    		return $this->settings_method['internal_api_key'];	
	    	}
	    	else
	    	{
	    		return '';
	    	}
	    }

	    /**
	     * Get Debug enabled
	     * @return boolean Debug
	     * */
	    public function get_debug_enabled()
	    {
	    	if(isset($this->settings_method['debug']['log']) && $this->settings_method['debug']['log'] == 'on')
	    	{
	    		return true;	
	    	}
	    	else
	    	{
	    		return false;	
	    	}
	    }
	}
}