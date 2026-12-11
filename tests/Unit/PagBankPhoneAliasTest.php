<?php

namespace GVN\Checkout\Tests\Unit;

use GVN\Checkout\Compatibility\PagBankPhoneAlias;
use PHPUnit\Framework\TestCase;

final class PagBankPhoneAliasTest extends TestCase {

    public function test_pagbank_receives_phone_when_cellphone_is_empty(): void {
        $data = PagBankPhoneAlias::sync_posted_data([
            'payment_method' => 'pagbank_boleto',
            'billing_phone' => '(11) 90000-0000',
            'billing_cellphone' => '',
        ]);

        $this->assertSame('(11) 90000-0000', $data['billing_cellphone']);
    }

    public function test_existing_cellphone_is_not_overwritten(): void {
        $data = PagBankPhoneAlias::sync_posted_data([
            'payment_method' => 'pagbank_pix',
            'billing_phone' => '(11) 90000-0000',
            'billing_cellphone' => '(21) 98888-7777',
        ]);

        $this->assertSame('(21) 98888-7777', $data['billing_cellphone']);
    }

    public function test_pagbank_maps_gvn_person_types_to_its_contract(): void {
        foreach ([['pf', '1'], ['pj', '2'], ['1', '1'], ['2', '2']] as [$input, $expected]) {
            $data = PagBankPhoneAlias::sync_posted_data([
                'payment_method' => 'pagbank_boleto',
                'billing_persontype' => $input,
            ]);

            $this->assertSame($expected, $data['billing_persontype']);
        }
    }

    public function test_other_gateways_are_not_changed(): void {
        $input = [
            'payment_method' => 'paypal-brasil-bcdc-gateway',
            'billing_persontype' => 'pj',
            'billing_phone' => '(11) 90000-0000',
            'billing_cellphone' => '',
        ];

        $this->assertSame($input, PagBankPhoneAlias::sync_posted_data($input));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_hidden_alias_uses_checkout_phone_when_pagbank_is_active(): void {
        define('PAGBANK_WOOCOMMERCE_VERSION', '2.0.3');
        $checkout = new class {
            public function get_value($key) {
                return 'billing_phone' === $key ? '(11) 90000-0000' : '';
            }
        };

        ob_start();
        PagBankPhoneAlias::render_hidden_field($checkout);
        $html = ob_get_clean();
        $this->assertSame('', $html, 'O alias não deve duplicar campos fora do shortcode GVN.');

        $GLOBALS['post'] = (object) ['post_content' => '[gvn-checkout]'];
        ob_start();
        PagBankPhoneAlias::render_hidden_field($checkout);
        $html = ob_get_clean();

        $this->assertStringContainsString('name="billing_cellphone"', $html);
        $this->assertStringContainsString('value="(11) 90000-0000"', $html);
        $this->assertStringContainsString('data-gvn-pagbank-phone-alias="1"', $html);
    }
}
