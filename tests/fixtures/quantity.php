<?php
// Local browser-test fixture; never used by the plugin runtime.
require dirname(__DIR__) . '/bootstrap.php';

update_option('gvn_checkout_fields', [[
    'key' => 'course_seats', 'label' => 'Quantas vagas deseja?', 'type' => 'quantity',
    'enabled' => true, 'required' => true, 'width' => '100', 'position' => 1, 'placeholder' => '',
]]);
update_option('gvn_checkout_participants_enabled', 'yes');
update_option('gvn_checkout_participants_products', [1]);
$participants = new \GVN\Checkout\Checkout\Participants();
$quantity = max(1, (int) ($argv[2] ?? 1));
WC()->cart->add_to_cart(1, $quantity);
if (($argv[3] ?? '') === 'two-courses') {
    WC()->cart->add_to_cart(3, 1);
}
$checkout = WC()->checkout();
include GVN_CHECKOUT_PLUGIN_DIR . (($argv[1] ?? '') === 'split'
    ? 'templates/checkout/layout-split.php'
    : 'templates/checkout-template.php');
