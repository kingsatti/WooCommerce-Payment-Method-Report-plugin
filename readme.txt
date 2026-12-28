=== Payment Method Report for WooCommerce ===
Contributors: qaisarsatti
Tags: woocommerce, report, payment method, payment gateway, dashboard
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which WooCommerce payment methods sell and which ones fail: a dashboard widget for this month and a detailed report for any dates.

== Description ==

Payment Method Report for WooCommerce shows how much your customers paid with each payment method, and warns you when a payment method may be broken.

= Dashboard widget =

One box on your WordPress dashboard shows this month's items sold, total and percentage for each payment method. The method with the most sales comes first.

= Detailed report =

Go to WooCommerce > Payment Method Report, or click "View detailed report" in the widget. Choose this month, last month, this year or your own dates. For each payment method you see:

* Paid orders
* Failed orders
* Items sold
* Total sales and the percentage of all sales
* The change from the period before

Below that, you see which items customers bought with each payment method, with the quantity and total. The page shows the 10 items with the highest total for each payment method.

You can download the report and the full list of items as CSV files.

= Warnings =

The detailed report shows a warning when:

* At least 5 orders, and at least 20% of the orders of a payment method, failed in the selected period.
* A payment method that is turned on had at least 5 paid orders in the 3 weeks before, but none in the last 7 days.

= Good to know =

* Sales are orders with the status Processing or Completed. Failed orders have the status Failed.
* Days start at midnight in your store's timezone.
* Payment methods you have turned off still show if they have orders in the period.
* Only administrators and shop managers can see the report.
* No settings, and no data is sent to other websites.
* Works with WooCommerce High-Performance Order Storage (HPOS) and with the older order storage.

== Installation ==

1. In your WordPress admin, go to Plugins > Add New Plugin and search for "Payment Method Report for WooCommerce".
2. Click Install Now, then Activate. WooCommerce must be active.
3. Open the Dashboard to see the widget, or go to WooCommerce > Payment Method Report for the details.

== Frequently Asked Questions ==

= I can't see the widget. Where is it? =

Open the Dashboard, click Screen Options at the top right and check that Payment Method Report is selected. You need to be an administrator or a shop manager.

= Does the total include tax and shipping? =

Yes. It is the full amount the customer paid. The totals in the list of items include tax and discounts, but not shipping and fees.

= Are refunds subtracted? =

No. A partial refund is not subtracted. An order with the status Refunded is not counted at all.

= Can I choose other dates? =

Yes, in the detailed report under WooCommerce > Payment Method Report. The widget always shows the current month.

= Does the report show every failed payment? =

No. It counts orders that still have the status Failed. When a payment fails and the customer then pays the same order, WooCommerce counts it as paid.

= My store sells in more than one currency. Does it work? =

The report adds up the order totals without converting them, so it is only correct when your orders are in one currency.

== Screenshots ==

1. Detailed report with warnings, failed orders and your own dates
2. Items sold for each payment method
3. This month's sales by payment method on the WordPress dashboard

== Changelog ==

= 1.1.0 =
* First version on WordPress.org.
* New detailed report with your own dates, failed orders, warnings, items sold for each payment method and CSV export.
* Payment methods that are turned off now show when they have orders this month.
* The month now starts by the store's timezone.
* Faster on stores with many orders.
* The report can now be translated.

= 1.0.1 =
* Only administrators and shop managers see the report.
* Works with High-Performance Order Storage (HPOS).

= 1.0.0 =
* First release.
