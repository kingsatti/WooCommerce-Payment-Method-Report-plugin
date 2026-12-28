<?php
/**
 * Detailed report under WooCommerce > Payment Method Report.
 *
 * @package PaymentMethodReportForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'qaisarsatti_pmr_add_page', 60 );
add_action( 'admin_post_qaisarsatti_pmr_export', 'qaisarsatti_pmr_export' );

/**
 * Add the report to the WooCommerce menu.
 */
function qaisarsatti_pmr_add_page() {
	if ( function_exists( 'WC' ) ) {
		$title = __( 'Payment Method Report', 'payment-method-report-for-woocommerce' );
		add_submenu_page( 'woocommerce', $title, $title, 'view_woocommerce_reports', 'payment-method-report', 'qaisarsatti_pmr_render_page' );
	}
}

/**
 * Read the selected dates from the address. Missing or wrong dates give the current month.
 *
 * @return DateTimeImmutable[] First and last day, in the store's timezone.
 */
function qaisarsatti_pmr_get_dates() {
	$dates = array();
	foreach ( array( 'from', 'to' ) as $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects which dates to show; the export checks a nonce.
		$value = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		$date  = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
			$today = current_datetime()->modify( 'midnight' );
			return array( $today->modify( 'first day of this month' ), $today );
		}
		$dates[] = $date;
	}
	return $dates[0] <= $dates[1] ? $dates : array_reverse( $dates );
}

/**
 * Get the period of the same length right before the selected one.
 *
 * @param DateTimeImmutable $from First day.
 * @param DateTimeImmutable $to   Last day.
 * @return DateTimeImmutable[] First and last day.
 */
function qaisarsatti_pmr_get_previous_dates( $from, $to ) {
	$days = $from->diff( $to )->days + 1;
	return array( $from->modify( "-$days days" ), $from->modify( '-1 day' ) );
}

/**
 * Find payment methods that may be broken.
 *
 * @param array $rows Rows of the selected period.
 * @return string[] Plain text messages, not escaped.
 */
function qaisarsatti_pmr_get_warnings( $rows ) {
	$warnings = array();

	// A few failed orders are normal, so warn from 5 failed orders and 20% of the orders.
	foreach ( $rows as $row ) {
		$orders = $row['paid'] + $row['failed'];
		if ( $row['failed'] >= 5 && $row['failed'] / $orders >= 0.2 ) {
			/* translators: 1: payment method, 2: number of failed orders, 3: number of orders */
			$warnings[] = sprintf( __( '%1$s: %2$s of %3$s orders failed in this period. Check this payment method.', 'payment-method-report-for-woocommerce' ), qaisarsatti_pmr_get_name( $row ), number_format_i18n( $row['failed'] ), number_format_i18n( $orders ) );
		}
	}

	// Turned on, had at least 5 paid orders in the 3 weeks before, and none in the last 7 days.
	$today    = current_datetime()->modify( 'midnight' );
	$recent   = array_column( qaisarsatti_pmr_get_rows( $today->modify( '-6 days' ), $today ), 'paid', 'method' );
	$gateways = WC()->payment_gateways()->payment_gateways();
	foreach ( qaisarsatti_pmr_get_rows( $today->modify( '-27 days' ), $today->modify( '-7 days' ) ) as $row ) {
		$is_on = isset( $gateways[ $row['method'] ] ) && 'yes' === $gateways[ $row['method'] ]->enabled;
		if ( $is_on && $row['paid'] >= 5 && empty( $recent[ $row['method'] ] ) ) {
			/* translators: 1: payment method, 2: number of paid orders */
			$warnings[] = sprintf( __( '%1$s: no paid orders in the last 7 days, but %2$s in the 3 weeks before. Check this payment method.', 'payment-method-report-for-woocommerce' ), qaisarsatti_pmr_get_name( $row ), number_format_i18n( $row['paid'] ) );
		}
	}
	return $warnings;
}

/**
 * Get the items sold in a period for each payment method. Variations are separate items.
 *
 * @param DateTimeImmutable $from First day.
 * @param DateTimeImmutable $to   Last day.
 * @return array Payment method => rows with name, quantity and total (with tax), highest total first.
 */
function qaisarsatti_pmr_get_items( $from, $to ) {
	global $wpdb;

	if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
		$method = 'o.payment_method';
		$date   = 'o.date_created_gmt';
		$orders = "{$wpdb->prefix}wc_orders o";
		$where  = "o.type = 'shop_order' AND o.status IN ( 'wc-processing', 'wc-completed' )";
	} else {
		$method = 'pm.meta_value';
		$date   = 'o.post_date_gmt';
		$orders = "{$wpdb->posts} o LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = o.ID AND pm.meta_key = '_payment_method'";
		$where  = "o.post_type = 'shop_order' AND o.post_status IN ( 'wc-processing', 'wc-completed' )";
	}

	// Items without a product, such as ones typed into an order, are grouped by their name.
	// The database is much slower when it has to group long text, so numbers are converted first and names are cut at 200 characters.
	// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The variables above hold only table and column names; WooCommerce has no function for grouped totals.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT method, MAX( name ) AS name, SUM( quantity ) AS quantity, SUM( total ) AS total
			FROM (
				SELECT COALESCE( $method, '' ) AS method, LEFT( i.order_item_name, 200 ) AS name,
					MAX( IF( m.meta_key = '_product_id', CAST( m.meta_value AS UNSIGNED ), 0 ) ) AS product_id,
					MAX( IF( m.meta_key = '_variation_id', CAST( m.meta_value AS UNSIGNED ), 0 ) ) AS variation_id,
					SUM( IF( m.meta_key = '_qty', CAST( m.meta_value AS DECIMAL( 26, 8 ) ), 0 ) ) AS quantity,
					SUM( IF( m.meta_key IN ( '_line_total', '_line_tax' ), CAST( m.meta_value AS DECIMAL( 26, 8 ) ), 0 ) ) AS total
				FROM $orders
				INNER JOIN {$wpdb->prefix}woocommerce_order_items i ON i.order_id = o.ID AND i.order_item_type = 'line_item'
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id = i.order_item_id AND m.meta_key IN ( '_product_id', '_variation_id', '_qty', '_line_total', '_line_tax' )
				WHERE $where AND $date >= %s AND $date < %s
				GROUP BY i.order_item_id, method, name
			) items
			GROUP BY method, product_id, variation_id, IF( product_id = 0, name, '' ) ORDER BY total DESC, quantity DESC, name",
			qaisarsatti_pmr_get_utc_range( $from, $to )
		),
		ARRAY_A
	);
	// phpcs:enable

	$items = array();
	foreach ( $rows as $row ) {
		$row['name']               = wp_strip_all_tags( $row['name'] );
		$items[ $row['method'] ][] = $row;
	}
	return $items;
}

/**
 * Get the change between two totals.
 *
 * @param float $now    Total of the selected period.
 * @param float $before Total of the period before.
 * @return string For example "+12.5%", or a dash when there is nothing to compare with.
 */
function qaisarsatti_pmr_get_change( $now, $before ) {
	if ( $before <= 0 ) {
		return '–';
	}
	$change = round( ( $now - $before ) / $before * 100, 1 );
	return ( $change > 0 ? '+' : '' ) . number_format_i18n( $change, 1 ) . '%';
}

/**
 * Show the report.
 */
function qaisarsatti_pmr_render_page() {
	list( $from, $to )           = qaisarsatti_pmr_get_dates();
	list( $prev_from, $prev_to ) = qaisarsatti_pmr_get_previous_dates( $from, $to );

	$rows       = qaisarsatti_pmr_get_rows( $from, $to );
	$previous   = array_column( qaisarsatti_pmr_get_rows( $prev_from, $prev_to ), 'total', 'method' );
	$total      = array_sum( array_column( $rows, 'total' ) );
	$url        = admin_url( 'admin.php?page=payment-method-report' );
	$today      = current_datetime()->modify( 'midnight' );
	$last_month = $today->modify( 'first day of last month' );
	$periods    = array(
		__( 'This month', 'payment-method-report-for-woocommerce' ) => array( $today->modify( 'first day of this month' ), $today ),
		__( 'Last month', 'payment-method-report-for-woocommerce' ) => array( $last_month, $last_month->modify( 'last day of this month' ) ),
		__( 'This year', 'payment-method-report-for-woocommerce' )  => array( $today->modify( 'first day of january this year' ), $today ),
	);
	$selected   = array(
		'from' => $from->format( 'Y-m-d' ),
		'to'   => $to->format( 'Y-m-d' ),
	);
	$export_url = wp_nonce_url( add_query_arg( array( 'action' => 'qaisarsatti_pmr_export' ) + $selected, admin_url( 'admin-post.php' ) ), 'qaisarsatti_pmr_export' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Payment Method Report', 'payment-method-report-for-woocommerce' ); ?></h1>

		<?php foreach ( qaisarsatti_pmr_get_warnings( $rows ) as $warning ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( $warning ); ?></p></div>
		<?php endforeach; ?>

		<p>
			<?php
			foreach ( $periods as $label => $period ) :
				$dates     = array(
					'from' => $period[0]->format( 'Y-m-d' ),
					'to'   => $period[1]->format( 'Y-m-d' ),
				);
				$is_active = $dates === $selected;
				?>
				<a class="button<?php echo $is_active ? ' button-primary' : ''; ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( $dates, $url ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</p>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="payment-method-report">
			<label><?php esc_html_e( 'From', 'payment-method-report-for-woocommerce' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $selected['from'] ); ?>" required></label>
			<label><?php esc_html_e( 'To', 'payment-method-report-for-woocommerce' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $selected['to'] ); ?>" required></label>
			<button class="button"><?php esc_html_e( 'Show', 'payment-method-report-for-woocommerce' ); ?></button>
			<?php if ( $rows ) : ?>
				<a class="button" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Export CSV', 'payment-method-report-for-woocommerce' ); ?></a>
			<?php endif; ?>
		</form>

		<h2><?php echo esc_html( wp_date( get_option( 'date_format' ), $from->getTimestamp() ) . ' – ' . wp_date( get_option( 'date_format' ), $to->getTimestamp() ) ); ?></h2>
		<?php if ( ! $rows ) : ?>
			<p><?php esc_html_e( 'No paid or failed orders in this period.', 'payment-method-report-for-woocommerce' ); ?></p>
		<?php else : ?>
			<div style="overflow-x: auto;">
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Payment method', 'payment-method-report-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Paid orders', 'payment-method-report-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Failed orders', 'payment-method-report-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Items sold', 'payment-method-report-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Total', 'payment-method-report-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( '% of sales', 'payment-method-report-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Change', 'payment-method-report-for-woocommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr>
								<td><?php echo esc_html( qaisarsatti_pmr_get_name( $row ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $row['paid'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $row['failed'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (float) $row['quantity'] ) ); ?></td>
								<td><?php echo wp_kses_post( wc_price( $row['total'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $total > 0 ? $row['total'] / $total * 100 : 0, 2 ) ); ?>%</td>
								<td><?php echo esc_html( qaisarsatti_pmr_get_change( $row['total'], $previous[ $row['method'] ] ?? 0 ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
					<tfoot>
						<tr>
							<th scope="row"><?php esc_html_e( 'Total', 'payment-method-report-for-woocommerce' ); ?></th>
							<td><?php echo esc_html( number_format_i18n( array_sum( array_column( $rows, 'paid' ) ) ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( array_sum( array_column( $rows, 'failed' ) ) ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( array_sum( array_column( $rows, 'quantity' ) ) ) ); ?></td>
							<td><strong><?php echo wp_kses_post( wc_price( $total ) ); ?></strong></td>
							<td></td>
							<td><?php echo esc_html( qaisarsatti_pmr_get_change( $total, array_sum( $previous ) ) ); ?></td>
						</tr>
					</tfoot>
				</table>
			</div>
			<p class="description">
				<?php
				/* translators: 1: first day, 2: last day of the period before */
				echo esc_html( sprintf( __( 'Paid orders have the status Processing or Completed. Change compares the total with %1$s – %2$s.', 'payment-method-report-for-woocommerce' ), wp_date( get_option( 'date_format' ), $prev_from->getTimestamp() ), wp_date( get_option( 'date_format' ), $prev_to->getTimestamp() ) ) );
				?>
			</p>
			<?php qaisarsatti_pmr_render_items( $rows, qaisarsatti_pmr_get_items( $from, $to ), $export_url ); ?>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Show the items sold for each payment method.
 *
 * @param array  $rows       Rows of the selected period.
 * @param array  $items      Items from qaisarsatti_pmr_get_items().
 * @param string $export_url Address of the CSV export, not escaped.
 */
function qaisarsatti_pmr_render_items( $rows, $items, $export_url ) {
	if ( ! $items ) {
		return;
	}
	$limit = 10;
	?>
	<h2><?php esc_html_e( 'Items sold by payment method', 'payment-method-report-for-woocommerce' ); ?></h2>
	<p><a class="button" href="<?php echo esc_url( $export_url . '&report=items' ); ?>"><?php esc_html_e( 'Export items CSV', 'payment-method-report-for-woocommerce' ); ?></a></p>
	<?php
	foreach ( $rows as $row ) :
		$sold = $items[ $row['method'] ] ?? array();
		if ( ! $sold ) {
			continue;
		}
		?>
		<h3><?php echo esc_html( qaisarsatti_pmr_get_name( $row ) ); ?></h3>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Item', 'payment-method-report-for-woocommerce' ); ?></th>
					<th scope="col" style="width: 25%;"><?php esc_html_e( 'Quantity', 'payment-method-report-for-woocommerce' ); ?></th>
					<th scope="col" style="width: 25%;"><?php esc_html_e( 'Total', 'payment-method-report-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( array_slice( $sold, 0, $limit ) as $item ) : ?>
					<tr>
						<td><?php echo esc_html( $item['name'] ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (float) $item['quantity'] ) ); ?></td>
						<td><?php echo wp_kses_post( wc_price( $item['total'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( count( $sold ) > $limit ) : ?>
			<p class="description">
				<?php
				/* translators: 1: number of items shown, 2: number of all items */
				echo esc_html( sprintf( __( 'The %1$s items with the highest total, of %2$s. The items CSV has all of them.', 'payment-method-report-for-woocommerce' ), number_format_i18n( $limit ), number_format_i18n( count( $sold ) ) ) );
				?>
			</p>
			<?php
		endif;
	endforeach;
	?>
	<p class="description"><?php esc_html_e( 'Item totals include tax and discounts, but not shipping and fees.', 'payment-method-report-for-woocommerce' ); ?></p>
	<?php
}

/**
 * Prepare a name for a CSV file.
 *
 * @param string $name Plain text.
 * @return string
 */
function qaisarsatti_pmr_get_csv_name( $name ) {
	// A name starting with one of these characters would run as a formula in a spreadsheet.
	return preg_replace( '/^(?=[=+\-@\t\r])/', "'", html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) );
}

/**
 * Download the selected period as a CSV file.
 */
function qaisarsatti_pmr_export() {
	check_admin_referer( 'qaisarsatti_pmr_export' );
	if ( ! function_exists( 'WC' ) || ! current_user_can( 'view_woocommerce_reports' ) ) {
		wp_die( esc_html__( 'You are not allowed to see this report.', 'payment-method-report-for-woocommerce' ), 403 );
	}

	list( $from, $to ) = qaisarsatti_pmr_get_dates();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	$is_items = isset( $_GET['report'] ) && 'items' === $_GET['report'];
	header( 'Content-Disposition: attachment; filename=' . ( $is_items ? 'items-by-payment-method-' : 'payment-methods-' ) . $from->format( 'Y-m-d' ) . '-to-' . $to->format( 'Y-m-d' ) . '.csv' );

	$file = fopen( 'php://output', 'w' );
	$rows = qaisarsatti_pmr_get_rows( $from, $to );
	if ( $is_items ) {
		$items = qaisarsatti_pmr_get_items( $from, $to );
		fputcsv( $file, array( __( 'Payment method', 'payment-method-report-for-woocommerce' ), __( 'Item', 'payment-method-report-for-woocommerce' ), __( 'Quantity', 'payment-method-report-for-woocommerce' ), __( 'Total', 'payment-method-report-for-woocommerce' ) ), ',', '"', '' );
		foreach ( $rows as $row ) {
			$name = qaisarsatti_pmr_get_csv_name( qaisarsatti_pmr_get_name( $row ) );
			foreach ( $items[ $row['method'] ] ?? array() as $item ) {
				fputcsv( $file, array( $name, qaisarsatti_pmr_get_csv_name( $item['name'] ), (float) $item['quantity'], wc_format_decimal( $item['total'], wc_get_price_decimals() ) ), ',', '"', '' );
			}
		}
		exit;
	}

	fputcsv( $file, array( __( 'Payment method', 'payment-method-report-for-woocommerce' ), __( 'Paid orders', 'payment-method-report-for-woocommerce' ), __( 'Failed orders', 'payment-method-report-for-woocommerce' ), __( 'Items sold', 'payment-method-report-for-woocommerce' ), __( 'Total', 'payment-method-report-for-woocommerce' ) ), ',', '"', '' );
	foreach ( $rows as $row ) {
		fputcsv( $file, array( qaisarsatti_pmr_get_csv_name( qaisarsatti_pmr_get_name( $row ) ), $row['paid'], $row['failed'], (float) $row['quantity'], wc_format_decimal( $row['total'], wc_get_price_decimals() ) ), ',', '"', '' );
	}
	exit;
}
