<?php
/**
 * Plugin Name:       Payment Method Report for WooCommerce
 * Plugin URI:        https://store.qaisarsatti.com/download/free-woocommerce-payment-method-report-plugin/
 * Description:       See which payment methods sell and which ones fail: a dashboard widget for this month and a detailed report for any dates.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Qaisar Satti
 * Author URI:        https://store.qaisarsatti.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       payment-method-report-for-woocommerce
 *
 * @package PaymentMethodReportForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Compatible with WooCommerce order storage (HPOS) and the cart and checkout blocks.
add_action(
	'before_woocommerce_init',
	function () {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
);

add_action( 'wp_dashboard_setup', 'qaisarsatti_pmr_add_widget' );

if ( is_admin() ) {
	require_once __DIR__ . '/includes/report-page.php';
}

/**
 * Add the report to the dashboard for administrators and shop managers.
 */
function qaisarsatti_pmr_add_widget() {
	if ( ! function_exists( 'WC' ) || ! current_user_can( 'view_woocommerce_reports' ) ) {
		return;
	}
	wp_add_dashboard_widget( 'qaisarsatti_dashboard_payment', __( 'Payment Method Report', 'payment-method-report-for-woocommerce' ), 'qaisarsatti_pmr_render_widget' );
}

/**
 * Get the start and end of a period in UTC, because orders are stored in UTC.
 *
 * @param DateTimeImmutable $from First day, in the store's timezone.
 * @param DateTimeImmutable $to   Last day, in the store's timezone.
 * @return string[] Start (included) and end (not included).
 */
function qaisarsatti_pmr_get_utc_range( $from, $to ) {
	$utc = new DateTimeZone( 'UTC' );
	return array(
		$from->modify( 'midnight' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
		$to->modify( 'tomorrow midnight' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
	);
}

/**
 * Get the orders of a period, grouped by payment method.
 *
 * Paid orders are the ones with the status Processing or Completed; items and total only count these.
 * The database adds up the orders, so a busy store doesn't load all of them on every visit.
 *
 * @param DateTimeImmutable $from First day, in the store's timezone.
 * @param DateTimeImmutable $to   Last day, in the store's timezone.
 * @return array Rows with method, title, paid, failed, quantity and total, highest total first.
 */
function qaisarsatti_pmr_get_rows( $from, $to ) {
	global $wpdb;

	list( $start, $end ) = qaisarsatti_pmr_get_utc_range( $from, $to );

	if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
		$sql = $wpdb->prepare(
			"SELECT COALESCE( o.payment_method, '' ) AS method, MAX( o.payment_method_title ) AS title,
				SUM( o.status <> 'wc-failed' ) AS paid, SUM( o.status = 'wc-failed' ) AS failed,
				SUM( IF( o.status = 'wc-failed', 0, o.total_amount ) ) AS total,
				SUM( IF( o.status = 'wc-failed', 0, ( SELECT SUM( m.meta_value ) FROM {$wpdb->prefix}woocommerce_order_items i
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = i.order_item_id AND m.meta_key = '_qty'
					WHERE i.order_id = o.id AND i.order_item_type = 'line_item' ) ) ) AS quantity
			FROM {$wpdb->prefix}wc_orders o
			WHERE o.type = 'shop_order' AND o.status IN ( 'wc-processing', 'wc-completed', 'wc-failed' ) AND o.date_created_gmt >= %s AND o.date_created_gmt < %s
			GROUP BY COALESCE( o.payment_method, '' ) ORDER BY total DESC, failed DESC",
			$start,
			$end
		);
	} else {
		$sql = $wpdb->prepare(
			"SELECT COALESCE( pm.meta_value, '' ) AS method, MAX( pt.meta_value ) AS title,
				SUM( o.post_status <> 'wc-failed' ) AS paid, SUM( o.post_status = 'wc-failed' ) AS failed,
				SUM( IF( o.post_status = 'wc-failed', 0, CAST( t.meta_value AS DECIMAL( 26, 8 ) ) ) ) AS total,
				SUM( IF( o.post_status = 'wc-failed', 0, ( SELECT SUM( m.meta_value ) FROM {$wpdb->prefix}woocommerce_order_items i
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = i.order_item_id AND m.meta_key = '_qty'
					WHERE i.order_id = o.ID AND i.order_item_type = 'line_item' ) ) ) AS quantity
			FROM {$wpdb->posts} o
			LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = o.ID AND pm.meta_key = '_payment_method'
			LEFT JOIN {$wpdb->postmeta} pt ON pt.post_id = o.ID AND pt.meta_key = '_payment_method_title'
			LEFT JOIN {$wpdb->postmeta} t ON t.post_id = o.ID AND t.meta_key = '_order_total'
			WHERE o.post_type = 'shop_order' AND o.post_status IN ( 'wc-processing', 'wc-completed', 'wc-failed' ) AND o.post_date_gmt >= %s AND o.post_date_gmt < %s
			GROUP BY COALESCE( pm.meta_value, '' ) ORDER BY total DESC, failed DESC",
			$start,
			$end
		);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared above; WooCommerce has no function for grouped totals, and the report must show new orders at once.
	return $wpdb->get_results( $sql, ARRAY_A );
}

/**
 * Get the name to show for a payment method, also when it is turned off or removed.
 *
 * @param array $row Row from qaisarsatti_pmr_get_rows().
 * @return string Plain text, not escaped.
 */
function qaisarsatti_pmr_get_name( $row ) {
	$gateways = WC()->payment_gateways()->payment_gateways();
	$name     = isset( $gateways[ $row['method'] ] ) ? $gateways[ $row['method'] ]->get_title() : $row['title'];
	$name     = wp_strip_all_tags( (string) $name );
	if ( '' === $name ) {
		$name = '' === $row['method'] ? __( 'No payment method', 'payment-method-report-for-woocommerce' ) : $row['method'];
	}
	return $name;
}

/**
 * Show this month's sales in the dashboard widget.
 */
function qaisarsatti_pmr_render_widget() {
	$today = current_datetime();
	$rows  = array_filter(
		qaisarsatti_pmr_get_rows( $today->modify( 'first day of this month' ), $today ),
		function ( $row ) {
			return $row['total'] > 0;
		}
	);
	$link  = '<p><a href="' . esc_url( admin_url( 'admin.php?page=payment-method-report' ) ) . '">' . esc_html__( 'View detailed report', 'payment-method-report-for-woocommerce' ) . '</a></p>';
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No sales yet this month.', 'payment-method-report-for-woocommerce' ) . '</p>' . wp_kses_post( $link );
		return;
	}

	$total = array_sum( array_column( $rows, 'total' ) );
	?>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Payment method', 'payment-method-report-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Items sold', 'payment-method-report-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total', 'payment-method-report-for-woocommerce' ); ?></th>
				<th scope="col">%</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<td><?php echo esc_html( qaisarsatti_pmr_get_name( $row ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (float) $row['quantity'] ) ); ?></td>
					<td><?php echo wp_kses_post( wc_price( $row['total'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( $row['total'] / $total * 100, 2 ) ); ?>%</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
		<tfoot>
			<tr>
				<th scope="row" colspan="2"><?php esc_html_e( 'Total', 'payment-method-report-for-woocommerce' ); ?></th>
				<td><strong><?php echo wp_kses_post( wc_price( $total ) ); ?></strong></td>
				<td>100%</td>
			</tr>
		</tfoot>
	</table>
	<?php
	echo wp_kses_post( $link );
}
