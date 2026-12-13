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

    public function test_person_type_is_normalized_for_every_gateway(): void {
        // O LegacyCheckoutFields do PagBank valida e limpa documentos em
        // qualquer checkout, não só nos métodos pagbank_*: sem a normalização
        // um pedido PJ via PayPal perde CNPJ/Razão Social e recebe "CPF é um
        // campo obrigatório".
        foreach (['paypal-brasil-bcdc-gateway', 'cod', ''] as $method) {
            foreach ([['pf', '1'], ['pj', '2']] as [$input, $expected]) {
                $data = PagBankPhoneAlias::sync_posted_data([
                    'payment_method' => $method,
                    'billing_persontype' => $input,
                ]);

                $this->assertSame($expected, $data['billing_persontype'], "Método '{$method}' com '{$input}' deve normalizar para '{$expected}'.");
            }
        }
    }

    public function test_cellphone_alias_stays_pagbank_only(): void {
        // Gateway fora do PagBank: celular nunca é alterado.
        $data = PagBankPhoneAlias::sync_posted_data([
            'payment_method' => 'paypal-brasil-bcdc-gateway',
            'billing_persontype' => 'pj',
            'billing_phone' => '(11) 90000-0000',
            'billing_cellphone' => '',
        ]);

        $this->assertSame('2', $data['billing_persontype']);
        $this->assertSame('', $data['billing_cellphone']);
        $this->assertSame('(11) 90000-0000', $data['billing_phone']);
    }

    public function test_unknown_person_type_values_are_preserved(): void {
        foreach (['1', '2', '', 'x'] as $input) {
            $data = PagBankPhoneAlias::sync_posted_data([
                'payment_method' => 'pagbank_pix',
                'billing_persontype' => $input,
            ]);

            $this->assertSame($input, $data['billing_persontype']);
        }
    }

    public function test_normalization_runs_before_pagbank_document_cleanup(): void {
        // O callback de limpeza de documentos do PagBank (LegacyCheckoutFields)
        // usa a prioridade padrão 10 no mesmo filtro; a normalização do GVN
        // precisa rodar antes para que ele encontre '2' e preserve CNPJ/Razão
        // Social de pedidos PJ.
        $this->assertLessThan(10, PagBankPhoneAlias::POSTED_DATA_PRIORITY);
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
