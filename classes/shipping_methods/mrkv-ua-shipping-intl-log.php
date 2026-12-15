<?php
defined( 'ABSPATH' ) || exit;

class MRKV_UA_SHIPPING_INTL_LOG {
	const PAGE = 'mrkv_ua_shipping_intl_log';
	const PER_PAGE = 20;

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . self::PAGE;
	}

	public static function install() {
		global $wpdb;
		if ( get_option( 'mrkv_ua_shipping_intl_log_version' ) === '1' ) {
			return;
		}

		$table = self::table();
		$charset = $wpdb->get_charset_collate();
		$result = $wpdb->query(
			"CREATE TABLE IF NOT EXISTS $table (
				id bigint unsigned NOT NULL AUTO_INCREMENT,
				fingerprint char(64) NOT NULL,
				method_id varchar(100) NOT NULL,
				method varchar(255) NOT NULL,
				country char(2) NOT NULL,
				product_id bigint unsigned NOT NULL,
				code varchar(40) NOT NULL,
				message mediumtext NOT NULL,
				occurrences bigint unsigned NOT NULL DEFAULT 1,
				first_seen bigint unsigned NOT NULL,
				last_seen bigint unsigned NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY fingerprint (fingerprint),
				KEY recent (last_seen,id),
				KEY shipping (method_id,last_seen),
				KEY destination (country,last_seen)
			) $charset"
		);
		if ( false !== $result ) {
			update_option( 'mrkv_ua_shipping_intl_log_version', '1', false );
		}
	}

	public static function record( $error ) {
		global $wpdb;
		self::install();
		$table = self::table();
		$method_id = $error['method_id'];
		$reason = $error['code'] ?: wc_strtolower( preg_replace( '/\s+/u', ' ', $error['message'] ) );
		$ids = array();
		if ( ! in_array( $error['code'], array( 'http', 'currency', 'auth', 'items', 'UPE01003' ), true ) ) {
			foreach ( $error['products'] as $item ) {
				$id = absint( ! empty( $item['variation_id'] ) ? $item['variation_id'] : ( $item['product_id'] ?? 0 ) );
				$ids[ $id ] = $id;
			}
		}

		ksort( $ids, SORT_NUMERIC );
		$values = array();
		foreach ( $ids ?: array( 0 ) as $id ) {
			$key = hash( 'sha256', wp_json_encode( array( $method_id, $error['country'], $id, $reason ) ) );
			$values[] = $wpdb->prepare(
				'(%s,%s,%s,%s,%d,%s,%s,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())',
				$key, $method_id, $error['method'], $error['country'], $id, $error['code'], $error['message']
			);
		}

		$wpdb->query(
			"INSERT INTO $table (fingerprint,method_id,method,country,product_id,code,message,first_seen,last_seen)
			VALUES " . implode( ',', $values ) . '
			ON DUPLICATE KEY UPDATE occurrences = occurrences + 1,
			method = VALUES(method), message = VALUES(message),
			first_seen = LEAST(first_seen, VALUES(first_seen)), last_seen = GREATEST(last_seen, VALUES(last_seen))'
		);
	}

	public static function prune() {
		global $wpdb;
		if ( get_option( 'mrkv_ua_shipping_intl_log_version' ) ) {
			$table = self::table();
			$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE last_seen < %d", time() - 30 * DAY_IN_SECONDS ) );
		}
	}

	public static function handle_action() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'mrkv-ua-shipping' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::PAGE, isset( $_POST['save_email'] ) ? '_wpnonce' : 'log_nonce' );
		$table = self::table();
		if ( isset( $_POST['save_email'] ) ) {
			$key = MRKV_UA_SHIPPING_METHODS_NOTIFICATION::SETTINGS;
			$settings = (array) get_option( $key, array() );
			$settings['enabled'] = isset( $_POST['enabled'] ) ? 'yes' : 'no';
			update_option( $key, $settings );
		} elseif ( isset( $_POST['delete_id'] ) ) {
			$wpdb->delete( $table, array( 'id' => absint( $_POST['delete_id'] ) ), array( '%d' ) );
		} elseif ( isset( $_POST['clear'] ) && ! empty( $_POST['confirm_clear'] ) ) {
			$wpdb->query( "DELETE FROM $table" );
		}

		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	public static function render() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::install();
		$table = self::table();
		$methods = $wpdb->get_results( "SELECT method_id, MAX(method) AS label FROM $table GROUP BY method_id" );
		$countries = WC()->countries->get_countries();
		$destinations = $wpdb->get_col( "SELECT DISTINCT country FROM $table ORDER BY country" );
		$method = isset( $_GET['method'] ) ? sanitize_key( wp_unslash( $_GET['method'] ) ) : '';
		$country = isset( $_GET['country'] ) ? sanitize_text_field( wp_unslash( $_GET['country'] ) ) : '';
		$search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$sql = "FROM $table l";
		$where = ' WHERE 1=1';
		if ( 'nova-global' === $method ) {
			$prefix = $wpdb->esc_like( 'mrkv_ua_shipping_nova-global_' );
			$where .= $wpdb->prepare( ' AND l.method_id LIKE %s', $prefix . '%' );
		} elseif ( $method ) {
			$where .= $wpdb->prepare( ' AND l.method_id = %s', $method );
		}
		if ( $country ) {
			$where .= $wpdb->prepare( ' AND l.country = %s', $country );
		}
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$sql .= " LEFT JOIN $wpdb->posts p ON p.ID = l.product_id";
			$where .= $wpdb->prepare( ' AND (p.post_title LIKE %s OR l.message LIKE %s OR l.code LIKE %s)', $like, $like, $like );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) $sql $where" );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page = min( $pages, $page );
		$limit = $wpdb->prepare( 'LIMIT %d OFFSET %d', self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$rows = $wpdb->get_results( "SELECT l.* $sql $where ORDER BY l.last_seen DESC, l.id DESC $limit" );
		include MRKV_UA_SHIPPING_PLUGIN_PATH_TEMP . '/settings/template-mrkv-ua-shipping-intl-log.php';
	}
}
