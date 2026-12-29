<?php
/**
 * Plugin Name: Paid Amount Check for WooCommerce
 * Description: Read-only report that lists past orders where the amount recorded by Stripe or PayPal differs from the WooCommerce order total.
 * Version: 0.1.2
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: paid-amount-check-for-woocommerce
 *
 * Not affiliated with WooCommerce, Automattic, Stripe or PayPal.
 *
 * This plugin only reads. It never saves an order or an option, and never sends a request to another server.
 *
 * @package PaidAmountCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compares order totals with the amounts the payment plugins stored on the same orders.
 */
final class Paid_Amount_Check {

	const VERSION = '0.1.2';
	const SLUG    = 'paid-amount-check';
	const ACTION  = 'paid_amount_check_batch';
	const BATCH   = 100;

	/** Currencies Stripe records without decimals (same list as Stripe for WooCommerce). */
	const STRIPE_NO_DECIMALS = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/** Stripe for WooCommerce divides every other currency by 100, which is wrong for these. */
	const THREE_DECIMALS = array( 'BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND' );

	/** Currencies PayPal Payments records without decimals. */
	const PAYPAL_NO_DECIMALS = array( 'HUF', 'JPY', 'TWD' );

	/** Register hooks. */
	public static function init() {
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_compatibility' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
	}

	/** Declare support for High-Performance Order Storage. */
	public static function declare_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}

	/** Add the page under WooCommerce. */
	public static function menu() {
		if ( function_exists( 'wc_get_orders' ) && self::allowed() ) {
			add_submenu_page( 'woocommerce', 'Paid Amount Check', 'Paid Amount Check', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'page' ) );
		}
	}

	/**
	 * Load the script on our page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_script( self::SLUG, plugins_url( 'report.js', __FILE__ ), array(), self::VERSION, true );
		wp_localize_script(
			self::SLUG,
			'paidAmountCheck',
			array(
				'url'     => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( self::ACTION ),
				'batch'   => self::BATCH,
				'reasons' => self::reasons(),
			)
		);
	}

	/**
	 * Why an order was not compared.
	 *
	 * @return array<string, string>
	 */
	public static function reasons() {
		return array(
			'no_value'        => 'Stripe/PayPal order, but the payment plugin stored no amount on it',
			'not_captured'    => 'Stripe payment authorized but not captured yet',
			'other_currency'  => 'Amount was recorded in a different currency from the order (for example, your payout currency)',
			'no_currency'     => 'Amount was recorded without a currency',
			'refunded'        => 'Stripe order with a refund: refunds change the stored amount, so the original charge cannot be read back',
			'multiple'        => 'Stripe amount is exactly 2 to 5 times the order total: either stored more than once or charged more than once',
			'three_decimals'  => 'Stripe amount in a three-decimal currency, which is not stored reliably',
			'unknown_stripe'  => 'Stripe order without the mark left by the official Stripe for WooCommerce plugin (another Stripe plugin, or a very old order)',
			'unsupported'     => 'Payment method this plugin cannot check',
			'unpaid'          => 'No payment recorded in WooCommerce',
			'zero'            => 'Order total is zero and no charge is recorded',
			'gone'            => 'Order was deleted, moved to the trash or reopened as a draft while the report was running',
			'error'           => 'Order could not be read',
		);
	}

	/**
	 * Convert an amount to hundredths, rounded the way the payment company charges it.
	 *
	 * @param mixed $amount      Amount.
	 * @param bool  $no_decimals Whether the currency is charged in whole units.
	 * @return int
	 */
	private static function hundredths( $amount, $no_decimals ) {
		return $no_decimals ? (int) round( (float) $amount ) * 100 : (int) round( (float) $amount * 100 );
	}

	/**
	 * Compare one order. Reads only.
	 *
	 * @param WC_Order $order Order.
	 * @return array{result: string, reason: string, charged: int|null, total: int, whole: bool}
	 */
	public static function check( $order ) {
		$method   = (string) $order->get_payment_method();
		$currency = strtoupper( (string) $order->get_currency() );
		$is_paid  = (bool) $order->get_date_paid();
		$stripe   = 'stripe' === $method || 0 === strpos( $method, 'stripe_' );
		$paypal   = 0 === strpos( $method, 'ppcp-' );
		$whole    = in_array( $currency, $paypal ? self::PAYPAL_NO_DECIMALS : self::STRIPE_NO_DECIMALS, true );
		$total    = self::hundredths( $order->get_total(), $whole );
		$out      = array(
			'result'  => 'skipped',
			'reason'  => '',
			'charged' => null,
			'total'   => $total,
			'whole'   => $whole,
		);

		$amount        = null;
		$paid_currency = '';
		if ( $stripe ) {
			// Raw meta on purpose: the Stripe plugin's own getters can write to the order.
			$fee = $order->get_meta( '_stripe_fee' );
			$net = $order->get_meta( '_stripe_net' );
			if ( is_numeric( $fee ) && is_numeric( $net ) ) {
				$amount        = (float) $fee + (float) $net;
				$paid_currency = strtoupper( (string) $order->get_meta( '_stripe_currency' ) );
			}
		} elseif ( $paypal ) {
			$fees = $order->get_meta( '_ppcp_paypal_fees' );
			if ( is_array( $fees ) && isset( $fees['gross_amount']['value'] ) && is_numeric( $fees['gross_amount']['value'] ) ) {
				$amount        = (float) $fees['gross_amount']['value'];
				$paid_currency = strtoupper( (string) ( $fees['gross_amount']['currency_code'] ?? '' ) );
			}
		}

		if ( $stripe && null === $amount && 'no' === $order->get_meta( '_stripe_charge_captured' ) ) {
			$out['reason'] = 'not_captured';
			return $out;
		}
		if ( null === $amount ) {
			if ( ! $is_paid ) {
				$out['reason'] = 'unpaid';
			} elseif ( 0 === $total ) {
				$out['reason'] = 'zero';
			} else {
				$out['reason'] = $stripe || $paypal ? 'no_value' : 'unsupported';
			}
			return $out;
		}

		if ( $stripe ) {
			$captured = $order->get_meta( '_stripe_charge_captured' );
			if ( 'no' === $captured ) {
				$out['reason'] = 'not_captured';
			} elseif ( 'yes' !== $captured ) {
				$out['reason'] = 'unknown_stripe';
			} elseif ( $order->get_meta( '_stripe_refund_id' ) || (float) $order->get_total_refunded() > 0 ) {
				$out['reason'] = 'refunded';
			}
		}
		if ( ! $out['reason'] && '' === $paid_currency ) {
			$out['reason'] = 'no_currency';
		}
		if ( ! $out['reason'] && $paid_currency !== $currency ) {
			$out['reason'] = 'other_currency';
		}
		if ( ! $out['reason'] && $stripe && in_array( $currency, self::THREE_DECIMALS, true ) ) {
			$out['reason'] = 'three_decimals';
		}
		if ( $out['reason'] ) {
			return $out;
		}

		$charged = self::hundredths( $amount, $whole );
		if ( $stripe && $total > 0 && 0 === $charged % $total && $charged / $total >= 2 && $charged / $total <= 5 ) {
			$out['reason'] = 'multiple';
			return $out;
		}

		$difference     = abs( $charged - $total );
		$out['charged'] = $charged;
		if ( 0 === $difference ) {
			$out['result'] = 'match';
		} elseif ( ( $whole ? 100 : 1 ) === $difference ) {
			$out['result'] = 'small';
		} else {
			$out['result'] = 'different';
		}
		return $out;
	}

	/**
	 * List the orders to read. Fixed once, so orders that move while the report runs cannot be skipped.
	 *
	 * @param int $from First second of the period.
	 * @param int $to   Last second of the period.
	 * @return int[]
	 */
	public static function ids( $from, $to ) {
		return array_map(
			'intval',
			wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => self::statuses(),
					'date_created' => $from . '...' . $to,
					'orderby'      => 'ID',
					'order'        => 'ASC',
					'limit'        => -1,
					'return'       => 'ids',
				)
			)
		);
	}

	/** @return string[] Statuses to read: every one except unfinished checkouts. The trash is not a status here. */
	private static function statuses() {
		return array_values( array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ) );
	}

	/**
	 * Compare a few orders. Every requested ID gets exactly one row.
	 *
	 * @param int[] $ids Order IDs.
	 * @return array[]
	 */
	public static function batch( $ids ) {
		$found = array();
		$rows  = array();
		if ( ! $ids ) {
			return $rows;
		}
		// Loaded together: one by one is many times slower.
		$orders = wc_get_orders(
			array(
				'type'     => 'shop_order',
				'status'   => self::statuses(),
				'post__in' => $ids,
				'limit'    => count( $ids ),
			)
		);
		foreach ( $orders as $order ) {
			$found[ $order->get_id() ] = $order;
		}
		foreach ( $ids as $id ) {
			$order = $found[ $id ] ?? null;
			$check = array(
				'result'  => 'skipped',
				'reason'  => 'gone',
				'charged' => null,
				'total'   => null,
				'whole'   => false,
			);
			try {
				if ( $order ) {
					$check = self::check( $order );
				}
			} catch ( \Throwable $e ) {
				$check['reason'] = 'error';
			}
			$row = array(
				'id'     => $id,
				'result' => $check['result'],
			);
			if ( 'match' !== $check['result'] ) {
				$created = $order ? $order->get_date_created() : null;
				$row    += array(
					'number'   => $order ? (string) $order->get_order_number() : (string) $id,
					'date'     => $created ? $created->date( 'Y-m-d' ) : '',
					'status'   => $order ? $order->get_status() : '',
					'method'   => $order ? (string) $order->get_payment_method() : '',
					'currency' => $order ? (string) $order->get_currency() : '',
					'total'    => $check['total'],
					'stored'   => $order ? (string) $order->get_total() : '',
					'charged'  => $check['charged'],
					'whole'    => $check['whole'],
					'reason'   => $check['reason'],
					'url'      => $order ? esc_url_raw( $order->get_edit_order_url() ) : '',
				);
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/** @return bool Whether the current user may see store-wide order amounts. */
	private static function allowed() {
		return current_user_can( 'manage_woocommerce' ) && current_user_can( 'edit_others_shop_orders' );
	}

	/**
	 * Turn a Y-m-d date in the site's time zone into a timestamp.
	 *
	 * @param string $date Date.
	 * @param string $time Time of day.
	 * @return int|null
	 */
	private static function timestamp( $date, $time ) {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $date . ' ' . $time, wp_timezone() );
		return $parsed && $parsed->format( 'Y-m-d' ) === $date ? $parsed->getTimestamp() : null;
	}

	/** Answer one step of the report. */
	public static function ajax() {
		if ( ! check_ajax_referer( self::ACTION, 'nonce', false ) || ! self::allowed() ) {
			wp_send_json_error( 'You are not allowed to run this report, or the page has expired. Reload it and try again.', 403 );
		}
		if ( ! function_exists( 'wc_get_orders' ) ) {
			wp_send_json_error( 'WooCommerce is not active. Activate it and reload this page.', 400 );
		}
		if ( isset( $_POST['ids'] ) ) {
			$ids = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) );
			if ( count( $ids ) > self::BATCH ) {
				wp_send_json_error( 'Too many orders in one step.', 400 );
			}
			wp_send_json_success( self::batch( array_values( array_unique( $ids ) ) ) );
		}
		$from = self::timestamp( isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '', '00:00:00' );
		$to   = self::timestamp( isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '', '23:59:59' );
		if ( null === $from || null === $to || $from > $to ) {
			wp_send_json_error( 'Choose a valid start and end date.', 400 );
		}
		wp_send_json_success( self::ids( $from, $to ) );
	}

	/** Show the page. */
	public static function page() {
		$today = current_datetime();
		?>
		<div class="wrap" id="pac">
			<h1>Paid Amount Check</h1>
			<p>Compares each order total with the amount that Stripe for WooCommerce or PayPal Payments stored on the same order. It only reads: no order is changed and nothing is sent outside your store.</p>
			<form id="pac-form">
				<label>Orders created from <input type="date" id="pac-from" required value="<?php echo esc_attr( $today->modify( '-1 year' )->format( 'Y-m-d' ) ); ?>"></label>
				<label>to <input type="date" id="pac-to" required value="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>"></label>
				<button class="button button-primary" id="pac-run">Check orders</button>
				<button type="button" class="button" id="pac-csv" disabled>Download CSV</button>
			</form>
			<noscript><p>This report needs JavaScript.</p></noscript>
			<p id="pac-status" role="status"></p>
			<div id="pac-out"></div>
		</div>
		<?php
	}
}

Paid_Amount_Check::init();
