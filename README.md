# Payment Method Report for WooCommerce

Free WooCommerce plugin that shows how much your customers paid with each payment method, and which payment methods are failing.

![Detailed report with failed orders and warnings](screenshots/screenshot-1.jpg)

- Dashboard widget with this month's items sold, total and percentage for each payment method
- Detailed report for this month, last month, this year or your own dates
- Paid orders, failed orders, items sold, total and the change from the period before
- A warning when many orders of a payment method fail, or when it suddenly stops getting paid orders
- The items customers bought with each payment method
- CSV export of the report and of the items
- Only reads orders. No settings, and no data is sent to other websites

## Requirements

WordPress 6.5, WooCommerce and PHP 7.4 or newer. Tested with WordPress 7.2, WooCommerce 11.3 (High-Performance Order Storage on and off) and PHP 8.3.

## Installation

1. Download the plugin from the [store page](https://store.qaisarsatti.com/download/free-woocommerce-payment-method-report-plugin/).
2. If you have version 1.0.2 or older ("Qaisar Satti Dashboard Payment"), deactivate and delete it first. The new version has a different folder name, so it doesn't replace the old one.
3. Go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip file, click **Install Now** and activate the plugin.
4. Open the **Dashboard** to see the widget, or go to **WooCommerce > Payment Method Report** for the details.

## How the sales are counted

- Sales are orders with the status Processing or Completed, with tax and shipping.
- Item totals include tax and discounts, but not shipping and fees.
- A partial refund is not subtracted. An order with the status Refunded is not counted.
- If a payment fails and the customer then pays the same order, it counts as paid.
- Days start at midnight in your store's timezone.

## Changelog

**1.1.0**
- New detailed report with your own dates, failed orders, warnings, items sold for each payment method and CSV export.
- Payment methods that are turned off now show when they have orders this month.
- The month now starts by the store's timezone.
- Faster on stores with many orders.
- The report can now be translated.
- New plugin name and folder: `payment-method-report-for-woocommerce`.
- The license is now GPLv2 or later, the same as WordPress.

**1.0.2**
- Released under the MIT license. Added a LICENSE file.

**1.0.1**
- Only administrators and shop managers see the report; other dashboard users no longer see your sales.
- The widget is skipped when WooCommerce is inactive.
- Declares compatibility with WooCommerce High-Performance Order Storage (HPOS) and the cart and checkout blocks.

**1.0.0**
- First release.

## License

GPLv2 or later. Made by [Qaisar Satti](https://qaisarsatti.com).
