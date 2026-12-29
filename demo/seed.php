<?php
// Demo only: made-up orders for the WordPress Playground preview. Not part of the plugin.
require '/wordpress/wp-load.php';
update_option( 'woocommerce_currency', 'USD' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_task_list_hidden', 'yes' );
update_option( 'woocommerce_coming_soon', 'no' );
delete_transient( '_wc_activation_redirect' );
add_filter( 'pre_wp_mail', '__return_true' );

$pac_order = function ( $days, $method, $total, $meta, $status = 'completed', $currency = 'USD' ) {
	$order = new WC_Order();
	$order->set_payment_method( $method );
	$order->set_currency( $currency );
	$order->set_total( $total );
	$order->set_date_created( time() - $days * DAY_IN_SECONDS );
	$order->set_date_paid( time() - $days * DAY_IN_SECONDS );
	foreach ( $meta as $key => $value ) {
		$order->update_meta_data( $key, $value );
	}
	$order->set_status( $status );
	$order->save();
};
$pac_stripe = function ( $charged, $currency = 'USD' ) {
	$fee = round( $charged * 0.029 + 0.3, 2 );
	return array(
		'_stripe_fee'             => (string) $fee,
		'_stripe_net'             => (string) round( $charged - $fee, 2 ),
		'_stripe_currency'        => $currency,
		'_stripe_charge_captured' => 'yes',
	);
};
$pac_paypal = function ( $charged ) {
	return array( '_ppcp_paypal_fees' => array( 'gross_amount' => array( 'currency_code' => 'USD', 'value' => number_format( $charged, 2, '.', '' ) ) ) );
};

// 24 orders where everything is fine.
for ( $i = 0; $i < 24; $i++ ) {
	$total = 20 + ( $i * 37 % 90 ) + 0.95;
	$pac_order( 170 - $i * 7, $i % 2 ? 'ppcp-gateway' : 'stripe', $total, $i % 2 ? $pac_paypal( $total ) : $pac_stripe( $total ) );
}
$pac_order( 160, 'stripe', 81.86, $pac_stripe( 66.91 ) );       // Shipping and its tax were not charged.
$pac_order( 150, 'ppcp-gateway', 120.00, $pac_paypal( 113.00 ) ); // A 7.00 discount was taken off twice.
$pac_order( 149, 'ppcp-gateway', 64.50, $pac_paypal( 57.50 ) );
$pac_order( 140, 'ppcp-gateway', 159.00, $pac_paypal( 159.01 ) ); // One cent.
$pac_order( 90, 'stripe', 45.00, $pac_stripe( 90.00 ) );          // Stored twice or charged twice.
$pac_order( 60, 'stripe', 38.00, $pac_stripe( 35.10, 'EUR' ) );   // Paid out in another currency.
$pac_order( 30, 'bacs', 75.00, array() );                         // Bank transfer.
$pac_order( 12, 'stripe', 52.00, array() );                       // No amount stored.
