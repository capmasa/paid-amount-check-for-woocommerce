# Paid Amount Check for WooCommerce

A small, read-only report for WooCommerce stores. It lists past orders where the amount **recorded by Stripe or PayPal** differs from the **WooCommerce order total**.

WooCommerce marks an order as paid without telling you that the charge was, say, 66.91 on an order of 81.86. The payment plugin often stored enough on the order to notice. This plugin reads those stored values and compares them.

It runs inside your store. It does not change orders or settings, does not contact any other server, and does not show customer names, emails or addresses.

![The report on made-up orders](screenshot.png)

## Use it

1. Download [the zip](https://github.com/capmasa/paid-amount-check-for-woocommerce/releases/latest/download/paid-amount-check-for-woocommerce.zip), then **Plugins → Add New → Upload Plugin**, and activate it. WooCommerce must be active.
2. Open **WooCommerce → Paid Amount Check**, choose a period, and press **Check orders**.
3. Read all three parts: different amounts, one-cent differences, and **orders that could not be compared**. A CSV is available.

Delete the plugin when you are done. It leaves nothing behind.

## What it can read

| Payment plugin | Value used | Versions tested |
|---|---|---|
| WooCommerce Stripe Payment Gateway (official) | Stripe fee + Stripe payout stored on the order | 10.8.2, 11.3.0 |
| WooCommerce PayPal Payments (official) | Gross amount of the capture | 4.0.4, 4.2.3 |

WooPayments and every other gateway are counted as "cannot check". WooPayments does not reliably store what is needed.

## Orders it cannot judge

These are counted with a reason, never reported as fine:

- the payment plugin stored no amount
- the amount was recorded in another currency, such as your payout currency
- Stripe orders with any refund (a refund changes the stored amount)
- Stripe payments authorized but not captured
- a Stripe amount exactly 2 to 5 times the total (stored twice, or charged twice)
- Stripe amounts in three-decimal currencies such as KWD
- orders from another Stripe plugin, when they lack the official plugin's "captured" mark
- orders deleted or moved to the trash while the report was running

Orders in the trash are not read. The list of orders is fixed at the start, so orders created while the report is running are not included.

The page needs the `manage_woocommerce` and `edit_others_shop_orders` permissions (administrators and shop managers have both).

Plugins are recognized by the payment method name and the fields stored on the order. Another plugin that uses exactly the same names and fields would be compared as if it were the official one.

## When a listed order is not a wrong charge

An order edited after payment, partly paid another way (gift card, deposit), or partly captured in the Stripe dashboard can also show a difference. A Stripe charge stored twice can hide the real difference or show the wrong one.

## After you find one

Open the payment in your Stripe or PayPal account and confirm the amount there, one order at a time. This report is a list of orders to look at, not proof. It does not tell you why the amounts differ, and it does not suggest charging a customer again.

## Requirements

WordPress 6.5+, PHP 7.4+, WooCommerce with or without High-Performance Order Storage. Tested on WordPress 7.2, WooCommerce 11.4.1 and PHP 8.3 only.

## About

Written and tested by an AI agent (Claude), with made-up payment data passed through the real payment plugins' code. It has not been tested on a live store or with real Stripe or PayPal accounts.

Not affiliated with WooCommerce, Automattic, Stripe or PayPal. GPL-2.0-or-later, no warranty.
