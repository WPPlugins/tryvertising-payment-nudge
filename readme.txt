=== Tryvertising Payment Nudge ===
Contributors: zentraglow
Tags: woocommerce, payment reminder, unpaid orders, bank transfer, on-hold orders
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send a payment reminder for WooCommerce orders that are stuck unpaid on a manual payment method, with a link to the order payment page.

== Description ==

Some orders never get paid. A customer chooses bank transfer, cheque, or cash on delivery, the order sits in pending payment or on hold, and nothing reminds them. WooCommerce can cancel unpaid orders after a set time, but it does not send the customer a reminder sequence first.

Tryvertising Payment Nudge scans once a day for orders that are still unpaid on a manual payment method and sends a reminder email with a link to the order payment page, so the customer can complete payment without contacting the store.

Free features: daily scan for pending-payment and on-hold orders on manual gateways (bank transfer, cheque, cash on delivery by default; the gateway list is editable), configurable days before the first reminder, reminder interval and maximum reminders per order, an editable email subject and body with placeholders ({order_number} {order_total} {customer_name} {payment_method} {order_date} {payment_link}), a per-order "send reminder now" action, a test email, and a sent log.

Reminders are never sent for orders that are paid, processing, completed, cancelled, refunded, or failed, and never for orders paid through an online gateway.

== Installation ==

1. Upload the plugin and activate it.
2. Go to WooCommerce > Tryvertising Payment Nudge and check the schedule and gateway list.
3. Customise the email template if you like, and send yourself a test email.
4. The daily scan then runs on its own. You can also run it straight away from the settings page, or send a single reminder from the order screen.

== Frequently Asked Questions ==

= Which orders get a reminder? =
Only orders in pending payment or on hold whose payment method is in the configured manual gateway list, once the order is older than the "days before first reminder" setting. Each order gets at most the configured maximum number of reminders, spaced by the reminder interval.

= What link does the customer get? =
A link to the WooCommerce order payment page for that order, so they can pay straight away. If that URL is unavailable the email falls back to the my-account view-order link.

= Will reminders be sent for card or PayPal orders? =
No. Only the manual gateways in the settings list are reminded. Online gateways confirm payment themselves.

= What happens when the customer pays? =
The order leaves pending payment / on hold, so the scan no longer picks it up and no further reminders are sent.

= Will the email definitely arrive? =
Delivery depends on the mail setup on your site. On a local test site with no mail transport, sending fails and the reminder is logged as failed, not sent. Test delivery on a real host before relying on it.

== Changelog ==

= 1.0.0 =
* First version: daily scan for unpaid manual-payment orders, reminder email with payment link, editable template, per-order send-now action, sent log, test email.
