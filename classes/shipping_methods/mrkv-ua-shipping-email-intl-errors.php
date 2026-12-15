<?php
# Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

# Check if class exist
if ( ! class_exists( 'MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS' ) && class_exists( 'WC_Email' ) )
{
	/**
	 * Email to the shop: Nova Post or Nova Global could not calculate international shipping, the buyer got no price.
	 * Listed in WooCommerce → Settings → Emails: off by default, to the site admin; the manager changes the recipients there.
	 * Sent by MRKV_UA_SHIPPING_METHODS_NOTIFICATION, at most once a day.
	 */
	class MRKV_UA_SHIPPING_EMAIL_INTL_ERRORS extends WC_Email
	{
		/**
		 * @var array Errors of the email (MRKV_UA_SHIPPING_METHODS_NOTIFICATION::add_international_error())
		 * */
		public $errors = array();

		/**
		 * Constructor for the email
		 * */
		public function __construct()
		{
			$this->id             = MRKV_UA_SHIPPING_METHODS_NOTIFICATION::INTL_ERRORS_EMAIL;
			$this->title          = __( 'International shipping errors', 'mrkv-ua-shipping' );
			$this->description    = __( 'Sent when Nova Post or Nova Global could not calculate international shipping for a buyer. Lists the goods, the country, the error and what to fix. At most one email a day.', 'mrkv-ua-shipping' );
			$this->template_html  = 'emails/mrkv-ua-shipping-intl-errors.php';
			$this->template_plain = 'emails/plain/mrkv-ua-shipping-intl-errors.php';
			$this->template_base  = MRKV_UA_SHIPPING_PLUGIN_PATH . 'templates/';
			$this->placeholders   = array();

			parent::__construct();

			$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
		}

		/**
		 * Default subject
		 * @return string
		 * */
		public function get_default_subject()
		{
			return __( '[{site_title}]: international shipping was not calculated', 'mrkv-ua-shipping' );
		}

		/**
		 * Default heading
		 * @return string
		 * */
		public function get_default_heading()
		{
			return __( 'International shipping errors', 'mrkv-ua-shipping' );
		}

		/**
		 * Send the email in the language of the site: the error may come from a buyer on another language of the shop
		 * @param array $errors Errors, the latest first
		 * @return bool Sent
		 * */
		public function trigger( $errors )
		{
			if ( ! MRKV_UA_SHIPPING_METHODS_NOTIFICATION::enabled() || ! $this->is_enabled() || ! $this->get_recipient() || empty( $errors ) ) {
				return false;
			}

			$this->errors = $errors;
			$switched = function_exists( 'switch_to_locale' ) && switch_to_locale( get_option( 'WPLANG' ) ? get_option( 'WPLANG' ) : 'en_US' );

			$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );

			if ( $switched ) {
				restore_previous_locale();
			}

			return (bool) $sent;
		}

		/**
		 * Content of the email: HTML
		 * @return string
		 * */
		public function get_content_html()
		{
			return wc_get_template_html( $this->template_html, $this->get_template_args( false ), '', $this->template_base );
		}

		/**
		 * Content of the email: plain text
		 * @return string
		 * */
		public function get_content_plain()
		{
			return wc_get_template_html( $this->template_plain, $this->get_template_args( true ), '', $this->template_base );
		}

		/**
		 * Rows of the email: method, country, goods, error, what to fix
		 * @return array
		 * */
		public function get_rows()
		{
			$countries = WC()->countries ? WC()->countries->get_countries() : array();
			$rows = array();

			foreach ( $this->errors as $error ) {
				$products = array();

				foreach ( (array) $error['products'] as $item ) {
					$product = wc_get_product( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $item['product_id'] );

					$products[] = array(
						'name' => $product ? wp_strip_all_tags( $product->get_name() ) : '#' . $item['product_id'],
						// Not get_edit_post_link(): the email is sent in a buyer's request, the link depends on the user
						'url'  => admin_url( 'post.php?post=' . absint( $item['product_id'] ) . '&action=edit' ),
					);
				}

				$rows[] = array(
					'method'   => $error['method'],
					'country'  => isset( $countries[ $error['country'] ] ) ? $countries[ $error['country'] ] : $error['country'],
					'products' => $products,
					'error'    => trim( ( $error['code'] && ! in_array( $error['code'], array( 'http', 'currency', 'auth', 'weight', 'size', 'items' ), true ) ? $error['code'] . ': ' : '' ) . $error['message'] ),
					'hint'     => MRKV_UA_SHIPPING_METHODS_NOTIFICATION::get_international_error_hint( $error ),
					'count'    => (int) $error['count'],
					'last'     => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $error['last'] ),
				);
			}

			return $rows;
		}

		/**
		 * Arguments of the templates
		 * @param bool $plain_text Plain text email
		 * @return array
		 * */
		private function get_template_args( $plain_text )
		{
			return array(
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'rows'               => $this->get_rows(),
				'sent_to_admin'      => true,
				'plain_text'         => $plain_text,
				'email'              => $this,
			);
		}

		/**
		 * Settings of the email: WooCommerce ones and the recipients
		 * */
		public function init_form_fields()
		{
			parent::init_form_fields();
			$this->form_fields['enabled']['default'] = 'no';
			$this->form_fields['enabled']['label'] = __( 'Send international shipping error notifications', 'mrkv-ua-shipping' );
			$this->form_fields['enabled']['description'] = __( 'Send email notifications about international shipping calculation errors.', 'mrkv-ua-shipping' );

			$recipient = array(
				'recipient' => array(
					'title'       => __( 'Recipient(s)', 'mrkv-ua-shipping' ),
					'type'        => 'text',
					/* translators: %s: email of the site admin */
					'description' => sprintf( __( 'Recipients of this email, separated by commas. By default: %s.', 'mrkv-ua-shipping' ), '<code>' . esc_attr( get_option( 'admin_email' ) ) . '</code>' ),
					'placeholder' => '',
					'default'     => '',
					'desc_tip'    => true,
				),
			);

			$this->form_fields = array_slice( $this->form_fields, 0, 1, true ) + $recipient + array_slice( $this->form_fields, 1, null, true );
		}
	}
}
