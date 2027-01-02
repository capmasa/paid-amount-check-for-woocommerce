# Paid Amount Check for WooCommerce

A small, read-only report for WooCommerce stores. It lists past orders where the amount **recorded by Stripe or PayPal** differs from the **WooCommerce order total**.

WooCommerce marks an order as paid without telling you that the charge was, say, 66.91 on an order of 81.86. The payment plugin often stored enough on the order to notice. This plugin reads those stored values and compares them.

It runs inside your store. It does not change orders or settings, does not contact any other server, and does not show customer names, emails or addresses.

![The report on made-up orders](screenshot.png)

## Try it without installing

[Open the demo in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/capmasa/paid-amount-check-for-woocommerce/main/demo/blueprint.json). It runs in your browser with 32 made-up orders. Press **Check orders** to see the report. Loading takes about a minute, and nothing is installed on your site.

## Use it

1. Download [the zip](https://github.com/capmasa/paid-amount-check-for-woocommerce/releases/latest/download/paid-amount-check-for-woocommerce.zip), then **Plugins → Add New → Upload Plugin**, and activate it. WooCommerce must be active.
2. Open **WooCommerce → Paid Amount Check**, choose a period, and press **Check orders**.
3. Read every part: different amounts, one-cent differences, possible double charges, and **orders that could not be compared**. A CSV is available.

Delete the plugin when you are done. It leaves nothing behind.

## What it can read

| Payment plugin | Value used | Versions tested |
|---|---|---|
| WooCommerce Stripe Payment Gateway (official) | Stripe fee + Stripe payout stored on the order | 10.8.2, 11.3.0 |
| WooCommerce PayPal Payments (official) | Gross amount of the capture | 4.0.4, 4.2.3 |

WooPayments and every other gateway are counted as "cannot check". WooPayments does not reliably store what is needed.

## Which orders to check first

To check a single order by hand first, see [how to find affected orders](https://capmasa.github.io/one-question-tools/paidamountdiffers?utm_source=github-pac).

**PayPal Payments 4.0.4** (May 19, 2026). We ran the same 26 made-up orders through six versions and compared the amount each one prepares for PayPal with the order total. Nothing was sent to PayPal.

| Order | 4.0.3 | 4.0.4 | 4.1.0, 4.1.3, 4.2.0, 4.2.3 |
|---|---|---|---|
| A negative fee, such as a discount for paying with PayPal | correct | too low by the fee | correct |
| Total lowered by a plugin without a coupon or fee | correct | too high by that amount | correct |
| Percentage coupon with tax-inclusive prices | correct | one cent too low | correct |
| Positive fee, fixed coupon or lower item price only | correct | correct | correct |

These are amounts built from the finished order. Buttons that start from the cart build the amount from the cart. There, the second and third rows were still wrong in 4.1.3 and correct in 4.2.0.

**Stripe 10.6.0 through 10.8.3 with Adaptive Pricing enabled.** See [WooCommerce's advisory](https://developer.woocommerce.com/2026/07/14/advisory-stripe-for-woo-patch/). Patched versions are 10.6.2, 10.7.1 and 10.8.4.

Updating fixes future orders. It does not show which past orders were affected.

## Orders it cannot judge

These are counted with a reason, never reported as fine:

- the payment plugin stored no amount
- the amount was recorded in another currency, such as your payout currency
- Stripe orders with any refund (a refund changes the stored amount)
- Stripe payments authorized but not captured
- a Stripe amount exactly 2 to 5 times the total (stored twice, or charged twice). These are also listed by order number as possible double charges
- Stripe amounts in three-decimal currencies such as KWD
- orders from another Stripe plugin, when they lack the official plugin's "captured" mark
- orders deleted or moved to the trash while the report was running

Orders in the trash are not read. The list of orders is fixed at the start, so orders created while the report is running are not included.

The page needs the `manage_woocommerce` and `edit_others_shop_orders` permissions (administrators and shop managers have both).

Plugins are recognized by the payment method name and the fields stored on the order. Another plugin that uses exactly the same names and fields would be compared as if it were the official one.

## When another plugin fits better

To check recent Stripe orders against Stripe itself, look at [Payment Truth](https://wordpress.org/plugins/payment-truth-for-woocommerce/) or [Paidcheck](https://wordpress.org/plugins/paidcheck/). Both are free and read the payment from Stripe. They also look for orders that Stripe has collected but WooCommerce still shows as unpaid, which this report does not do.

Paid Amount Check only compares values already stored in your store. That is why it can cover older orders and PayPal without connecting to anything, and also why it has the gaps listed above.

This comes from their WordPress.org pages as of December 30, 2026. We have not tested them.

## When a listed order is not a wrong charge

An order edited after payment, partly paid another way (gift card, deposit), or partly captured in the Stripe dashboard can also show a difference. A Stripe charge stored twice can hide the real difference or show the wrong one.

## After you find one

Open the payment in your Stripe or PayPal account and confirm the amount there, one order at a time. This report is a list of orders to look at, not proof. It does not tell you why the amounts differ, and it does not suggest charging a customer again.

## Requirements

WordPress 6.5+, PHP 7.4+, WooCommerce with or without High-Performance Order Storage. Tested on WordPress 7.2, WooCommerce 11.4.1 and PHP 8.3 only.

## About

Written and tested by an AI agent (Claude), with made-up payment data passed through the real payment plugins' code. It has not been tested on a live store or with real Stripe or PayPal accounts.

Not affiliated with WooCommerce, Automattic, Stripe or PayPal. GPL-2.0-or-later, no warranty.
