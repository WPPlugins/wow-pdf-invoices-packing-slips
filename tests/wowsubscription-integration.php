<?php
/**
 * WowSubscription integration checks.
 *
 * Run with: wp eval-file wp-content/plugins/wow-pdf-invoices-packing-slips/tests/wowsubscription-integration.php
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

use WINV\Includes\Integrations\WowSubscription\DocumentGate;
use WINV\Includes\Integrations\WowSubscription\Integration;
use WINV\Includes\Integrations\WowSubscription\ItemGrouper;
use WINV\Includes\Integrations\WowSubscription\MetaSuppressor;
use WINV\Includes\Integrations\WowSubscription\SubscriptionContext;
use WINV\Includes\Integrations\WowSubscription\SubscriptionMetaBuilder;
use WINV\Includes\Utils\BuilderValidator;

$check = static function ( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
$same  = static function ( $expected, $actual, $message ) use ( $check ) {
	$check( $expected === $actual, $message . ': ' . var_export( $actual, true ) );
};

$row     = static function ( $id, $name = '' ) {
	return array(
		'order_item_id' => $id,
		'name'          => '' !== $name ? $name : 'Item ' . $id,
	);
};
$context = array(
	'version'    => 1,
	'order_kind' => 'checkout',
	'contracts'  => array(
		7 => array( 'number' => 'SUB-000007', 'family' => 'recurring', 'interval' => 'Every month' ),
		8 => array( 'number' => 'SUB-000008', 'family' => 'split_payment', 'interval' => '' ),
		9 => array( 'number' => 'SUB-000009', 'family' => 'split_payment', 'interval' => '' ),
	),
	'items'      => array(
		11 => array( 'contract_id' => 8, 'installment' => array( 'current' => 1, 'total' => 4 ) ),
		16 => array( 'contract_id' => 9, 'installment' => array( 'current' => 1, 'total' => 3 ), 'down_payment' => array( 'amount' => 50.0, 'purchase_total' => 150.0 ) ),
		17 => array( 'contract_id' => 9, 'installment' => array( 'current' => 1, 'total' => 3 ), 'down_payment' => null ),
		12 => array( 'contract_id' => 7 ),
		13 => array( 'contract_id' => 7, 'gift' => true ),
	),
);
$options = array(
	'group_title'        => 'Subscription {{id}}',
	'show_interval'      => true,
	'show_installment'   => true,
	'installment_label'  => 'Installment {{installment_number}} of {{installment_count}}',
	'down_payment_title' => 'Down payment',
	'one_time_title'     => 'One-time Purchase',
);

// Grouper: orders without subscription rows give one plain group.
$plain = ItemGrouper::group( array( $row( 1 ) ), array( $row( 2 ) ), null, $options );
$same( array( 'all' ), array_column( $plain, 'key' ), 'No context gives one plain group' );
$same( '', $plain[0]['title'], 'The plain group has no header' );
$same( array( $row( 1 ) ), $plain[0]['items'], 'The plain group keeps the rows as they are' );
$same( array( 'all' ), array_column( ItemGrouper::group( array( $row( 99 ) ), array(), $context, $options ), 'key' ), 'An order without subscription rows stays plain' );
$legacy_options = Integration::group_options( array( 'wowsubGrouping' => false ), 'inv' );
$same( array( 'contract:7' ), array_column( ItemGrouper::group( array( $row( 12 ) ), array(), $context, $legacy_options ), 'key' ), 'Previously disabled grouping is now automatic' );
$same( array( 'type' => 'inv' ), BuilderValidator::without_unknown_document_fields( array( 'type' => 'inv', 'wowsubGrouping' => false ) ), 'The retired grouping setting is ignored by the builder schema' );

// Grouper: mixed order with two contracts, a gift and a one-time line.
$mixed = ItemGrouper::group( array( $row( 14 ), $row( 12 ), $row( 11 ) ), array( $row( 13 ), $row( 15 ) ), $context, $options );
$same( array( 'contract:8', 'contract:7', 'one_time' ), array_column( $mixed, 'key' ), 'Groups follow the order of their first line; one-time is last' );
$same( 'Subscription SUB-000007', $mixed[1]['title'], 'The group title uses the subscription number' );
$same( 'Every month', $mixed[1]['subtitle'], 'The group subtitle is the interval' );
$same( 'Installment 1 of 4', $mixed[0]['subtitle'], 'Split plans show the installment number in the heading' );
$same( 'Down payment', ItemGrouper::group( array( $row( 17 ), $row( 16 ) ), array(), $context, $options )[0]['subtitle'], 'A plan whose down payment this order pays says so in the heading' );
$same( 'Installment 1 of 4', ItemGrouper::group( array( $row( 11 ) ), array(), $context, Integration::group_options( array(), 'inv' ) )[0]['subtitle'], 'The installment heading has a default' );
$same( 'Down payment', ItemGrouper::group( array( $row( 16 ) ), array(), $context, Integration::group_options( array(), 'cn' ) )[0]['subtitle'], 'The down payment heading has a default' );
$same(
	array( 'Payment 1/4', 'Deposit 1/3' ),
	array_column( ItemGrouper::group( array( $row( 11 ), $row( 16 ) ), array(), $context, Integration::group_options( array( 'wowsubInstallmentLabel' => 'Payment {{x}}/{{y}}', 'wowsubDownPaymentTitle' => 'Deposit {{installment_number}}/{{installment_count}}' ), 'inv' ) ), 'subtitle' ),
	'Both installment headings are configurable'
);
foreach ( array( 'ps', 'dn' ) as $type ) {
	$same( '', ItemGrouper::group( array( $row( 11 ) ), array(), $context, Integration::group_options( array(), $type ) )[0]['subtitle'], "{$type} leaves installments out of the heading" );
}
$same( '', ItemGrouper::group( array( $row( 11 ) ), array(), $context, Integration::group_options( array( 'wowsubShowInstallment' => false ), 'inv' ) )[0]['subtitle'], 'The installment heading can be turned off' );
$same( array( 13 ), array_column( $mixed[1]['free_items'], 'order_item_id' ), 'A $0 gift stays inside its subscription' );
$same( array( 14 ), array_column( $mixed[2]['items'], 'order_item_id' ), 'One-time rows go last' );
$same( array( 15 ), array_column( $mixed[2]['free_items'], 'order_item_id' ), 'One-time $0 rows stay one-time' );
$same( 'One-time Purchase', $mixed[2]['title'], 'The one-time title is configurable' );
$no_interval = ItemGrouper::group( array( $row( 12 ) ), array(), $context, array( 'show_interval' => false ) + $options );
$same( '', $no_interval[0]['subtitle'], 'The interval can be hidden' );
$same( 'Installment 1 of 4', ItemGrouper::group( array( $row( 11 ) ), array(), $context, array( 'show_interval' => false ) + $options )[0]['subtitle'], 'Hiding the interval leaves the installment heading' );

// Grouper: sorted rows keep their order inside a group; credit-note rows use the refunded line.
$sorted = ItemGrouper::group( array( $row( 12, 'B' ), $row( 13, 'A' ) ), array(), $context, $options );
$same( array( 'B', 'A' ), array_column( $sorted[0]['items'], 'name' ), 'Rows keep their sorted order' );
$credit = ItemGrouper::group( array( array( 'order_item_id' => 0, 'original_order_item_id' => 12 ) ), array(), $context, $options );
$same( array( 'contract:7' ), array_column( $credit, 'key' ), 'Credit-note rows group by the refunded line' );

// Meta builder.
$money = static function ( $amount ) {
	return '$' . number_format( $amount, 2 );
};
$date  = array( Integration::class, 'format_date' );
$facts = array(
	'billing_period' => array( 'start' => '2026-01-10', 'end' => '2026-02-09' ),
	'signup_fee'     => array( 'amount' => 5.0, 'currency' => 'USD' ),
	'installment'    => array( 'current' => 1, 'total' => 4 ),
	'down_payment'   => array( 'amount' => 150.0, 'purchase_total' => 600.0 ),
	'delivery'       => array( 'current' => 3, 'total' => 12 ),
);
$values = static function ( array $rows ) {
	return array_map(
		static function ( $meta ) {
			return trim( $meta['label'] . ' ' . $meta['value'] );
		},
		$rows
	);
};
$all = array(
	'Billing period Jan 10, 2026 – Feb 9, 2026',
	'Sign-up fee (One-time): $5.00',
	'Delivery 3 of 12',
);
foreach ( array( 'inv', 'pi', 'cn' ) as $type ) {
	$same(
		array( $all[0], $all[1] ),
		$values( SubscriptionMetaBuilder::rows( $facts, $type, array( 'wowsubShowDelivery' => true ), $money, $date ) ),
		"{$type} hides delivery numbers and leaves installments and down payments to the heading"
	);
}
$later = array_merge( $facts, array( 'installment' => array( 'current' => 2, 'total' => 4 ), 'down_payment' => null ) );
$same(
	array( $all[0], $all[1] ),
	$values( SubscriptionMetaBuilder::rows( $later, 'inv', array(), $money, $date ) ),
	'A later installment line has no installment or down payment line'
);
foreach ( array( 'ps', 'dn' ) as $type ) {
	$same(
		array( $all[0], $all[2] ),
		$values( SubscriptionMetaBuilder::rows( $facts, $type, array( 'wowsubShowInstallment' => true ), $money, $date ) ),
		"{$type} hides installments and other payment details, including on older templates"
	);
}
$same( array(), SubscriptionMetaBuilder::rows( $facts, 'pl', array(), $money, $date ), 'Pick lists are out of scope' );
$same( array(), SubscriptionMetaBuilder::rows( null, 'inv', array(), $money, $date ), 'One-time lines get no details' );
$recurring = array( 'billing_period' => $facts['billing_period'], 'signup_fee' => null, 'installment' => null, 'down_payment' => null, 'delivery' => null );
$same( array( $all[0] ), $values( SubscriptionMetaBuilder::rows( $recurring, 'inv', array(), $money, $date ) ), 'A renewal line shows only its period' );
$off = array(
	'wowsubShowBillingPeriod' => false,
	'wowsubShowSignupFee'     => '0',
	'wowsubShowInstallment'   => false,
	'wowsubShowDelivery'      => false,
);
$same( array(), SubscriptionMetaBuilder::rows( $facts, 'inv', $off, $money, $date ), 'Every detail can be turned off' );
$custom = SubscriptionMetaBuilder::rows(
	$facts,
	'inv',
	array(
		'wowsubBillingPeriodFormat' => 'YYYY-MM-DD',
		'wowsubSignupFeeLabel'      => 'Setup {{amount}}',
	),
	$money,
	$date
);
$check( in_array( 'Setup $5.00', $values( $custom ), true ), 'Labels are configurable' );
$check( in_array( 'Billing period 2026-01-10 – 2026-02-09', $values( $custom ), true ), 'The date format is configurable' );
$same(
	array( 'Subscription SUB-000007' ),
	array_column( ItemGrouper::group( array( $row( 12 ) ), array(), $context, array( 'group_title' => 'Subscription {{subscription_number}}' ) + $options ), 'title' ),
	'The named placeholder renders the subscription number'
);
$same( true, BuilderValidator::validate_preview( array( 'wowsubGroupTitle' => 'Plan {{subscription_number}}', 'wowsubInstallmentLabel' => '{{installment_number}}/{{installment_count}}' ), 'inv' ), 'Builder accepts named placeholders' );
$same( true, BuilderValidator::validate_preview( array( 'wowsubGroupTitle' => 'Plan {{id}}', 'wowsubInstallmentLabel' => '{{x}}/{{y}}' ), 'inv' ), 'Builder accepts previously saved placeholders in their original fields' );
$same( true, BuilderValidator::validate_preview( array( 'wowsubDownPaymentTitle' => 'Deposit {{installment_number}}/{{installment_count}}' ), 'inv' ), 'Builder accepts installment placeholders in the down payment heading' );
$check( is_wp_error( BuilderValidator::validate_preview( array( 'wowsubGroupTitle' => '{{x}}' ), 'inv' ) ), 'Builder rejects an installment placeholder in a group title' );

// Suppressor: owned rows are hidden only while it runs, even when rendering fails.
$suppressor = new MetaSuppressor( array( 'items' => array( 21 => array( 'owned_meta_ids' => array( 501, 'wowsub_next_payment' ) ) ) ) );
try {
	$suppressor->run(
		static function () use ( $check ) {
			$check( false !== has_filter( 'woocommerce_order_item_get_formatted_meta_data' ), 'The filter is active while rendering' );
			throw new RuntimeException( 'render failed' );
		}
	);
} catch ( RuntimeException $error ) {
	$check( 'render failed' === $error->getMessage(), 'The rendering error reaches the caller' );
}
$check( false === has_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $suppressor, 'filter' ) ), 'The filter is removed after an exception' );
$item = new WC_Order_Item_Product();
$item->set_id( 21 );
$formatted = array(
	501                   => (object) array( 'key' => 'Recurring price' ),
	502                   => (object) array( 'key' => 'Color' ),
	'wowsub_next_payment' => (object) array( 'key' => 'Next payment' ),
);
$same( array( 502 ), array_keys( $suppressor->filter( $formatted, $item ) ), 'Owned rows are dropped by ID' );
$other = new WC_Order_Item_Product();
$other->set_id( 22 );
$same( array_keys( $formatted ), array_keys( $suppressor->filter( $formatted, $other ) ), 'Other lines are untouched' );

// Gate: $0 prepaid deliveries get no invoice; a delivery with a fee does; other $0 orders are unaffected.
$delivery = array(
	'version'    => 1,
	'order_kind' => 'prepaid_delivery',
	'contracts'  => array( 7 => array( 'number' => 'SUB-000007', 'family' => 'prepaid', 'interval' => 'Every month' ) ),
	'items'      => array( 1 => array( 'contract_id' => 7 ) ),
);
$zero   = wc_create_order();
$with_fee = wc_create_order();
$with_fee->set_total( '4.00' );
$with_fee->save();
$plain_zero = wc_create_order();
$contexts   = array(
	$zero->get_id()     => $delivery,
	$with_fee->get_id() => $delivery,
);
$provider   = static function ( $context, $order ) use ( $contexts ) {
	return $contexts[ $order->get_id() ] ?? $context;
};
$prior_user = get_current_user_id();
$preview = static function ( $order, $type, array $settings = array() ) use ( $same ) {
	$request = new WP_REST_Request( 'POST', '/wow-pdf-invoices-packing-slips/v1/builder/preview-order' );
	$request->set_body_params( array( 'order_id' => $order->get_id(), 'doc_type' => $type ) + $settings );
	$response = rest_do_request( $request );
	$same( 200, $response->get_status(), 'The builder can load the order selection' );
	return $response->get_data()['data'];
};
add_filter( 'wowsub_document_order_context', $provider, 5, 2 );
SubscriptionContext::flush();
try {
	$check( SubscriptionContext::is_available(), 'The context filter is present' );
	$same( false, DocumentGate::filter( true, 'inv', $zero ), 'A $0 delivery gets no invoice' );
	$same( false, DocumentGate::filter( true, 'pi', $zero ), 'A $0 delivery gets no proforma invoice' );
	$same( true, DocumentGate::filter( true, 'ps', $zero ), 'A $0 delivery still gets a packing slip' );
	$same( true, DocumentGate::filter( true, 'inv', $with_fee ), 'A delivery with a fee is invoiced' );
	$same( true, DocumentGate::filter( true, 'inv', $plain_zero ), 'Other $0 orders follow the zero-total setting' );
	$same( false, DocumentGate::filter( false, 'inv', $with_fee ), 'An earlier refusal stands' );

	// Prepaid delivery slips merge $0 lines into the paid list and keep the chosen product sorting (all rows belong to contract 7 via item 1).
	$sorted = Integration::prepare_document(
		$zero,
		'ps',
		array(),
		static function () use ( $row ) {
			return array(
				'product_sorting' => 'name_asc',
				'items'           => array( $row( 1, 'Bravo' ), $row( 1, 'Delta' ) ),
				'freeLineItems'   => array( $row( 1, 'Alpha' ), $row( 1, 'Charlie' ) ),
			);
		}
	);
	$same( array( 'Alpha', 'Bravo', 'Charlie', 'Delta' ), array_column( $sorted['item_groups'][0]['items'], 'name' ), 'Merged prepaid delivery lines are sorted again' );

	$admins = get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) );
	$check( ! empty( $admins ), 'The builder test needs an administrator' );
	wp_set_current_user( $admins[0] );

	$disallow_free = array( 'enableGenerateForFreeOrder' => false );
	$allow_free    = array( 'enableGenerateForFreeOrder' => true );
	$no_amount     = __( 'This order has no billable amount.', 'wow-pdf-invoices-packing-slips' );
	$same( $no_amount, $preview( $plain_zero, 'inv', $disallow_free )['invoicePreviewNotice'] ?? '', 'An ordinary $0 order shows the notice when free orders cannot be invoiced' );
	$same( '', $preview( $plain_zero, 'inv', $allow_free )['invoicePreviewNotice'] ?? '', 'Enabling free invoices makes an ordinary $0 order invoiceable in the preview' );
	$same( $no_amount, $preview( $zero, 'inv', $allow_free )['invoicePreviewNotice'] ?? '', 'A prepaid delivery is still blocked when free invoices are enabled' );
	$same( '', $preview( $zero, 'ps' )['invoicePreviewNotice'] ?? '', 'A prepaid delivery stays available for a packing slip' );
	$same( '', $preview( $with_fee, 'inv' )['invoicePreviewNotice'] ?? '', 'A delivery with a billable amount can be invoiced' );

	$veto = static function ( $should, $type, $order ) use ( $with_fee ) {
		return 'inv' === $type && $with_fee->get_id() === $order->get_id() ? false : $should;
	};
	add_filter( 'winv_should_generate_document', $veto, 20, 3 );
	try {
		$notice = $preview( $with_fee, 'inv' )['invoicePreviewNotice'] ?? '';
		$check( '' !== $notice && $no_amount !== $notice, 'A filter that blocks a billable invoice shows the general notice' );
	} finally {
		remove_filter( 'winv_should_generate_document', $veto, 20 );
	}

	$with_fee->set_date_created( '2001-01-01 00:00:00' );
	$with_fee->save();
	$notice = $preview( $with_fee, 'inv', array( 'enableGenerateForOldOrder' => false ) )['invoicePreviewNotice'] ?? '';
	$check( '' !== $notice && $no_amount !== $notice, 'An ineligible order with a billable amount gets the general notice' );
	$same( '', $preview( $with_fee, 'inv', array( 'enableGenerateForOldOrder' => true ) )['invoicePreviewNotice'] ?? '', 'Enabling old-order invoices makes that order invoiceable in the preview' );

	$with_fee->update_meta_data( '_winv_inv_removed', true );
	$with_fee->save();
	$notice = $preview( $with_fee, 'inv', array( 'enableGenerateForOldOrder' => true ) )['invoicePreviewNotice'] ?? '';
	$check( '' !== $notice && $no_amount !== $notice, 'A removed invoice shows the general notice even when the order is billable' );
	$same( '', $preview( $with_fee, 'ps' )['invoicePreviewNotice'] ?? '', 'Invoice removal does not block the packing slip preview' );
} finally {
	wp_set_current_user( $prior_user );
	remove_filter( 'wowsub_document_order_context', $provider, 5 );
	SubscriptionContext::flush();
	foreach ( array( $zero, $with_fee, $plain_zero ) as $order ) {
		$order->delete( true );
	}
}

WP_CLI::success( 'WowSubscription integration checks passed.' );
