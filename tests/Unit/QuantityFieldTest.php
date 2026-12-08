<?php

namespace GVN\Checkout\Tests\Unit;

use GVN\Checkout\Checkout\Participants;
use GVN\Checkout\Checkout\QuantityField;
use GVN\Checkout\Fields\FieldSecurityPolicy;
use GVN\Checkout\Fields\FieldValidator;
use GVN\Checkout\Settings\SettingsRepository;
use PHPUnit\Framework\TestCase;

class QuantityFieldTest extends TestCase {
    private $module;
    private $key;
    private $field;

    protected function setUp(): void {
        $GLOBALS['wp_mock_options'] = [];
        $GLOBALS['wp_mock_actions'] = [];
        $GLOBALS['wp_mock_filters'] = [];
        $GLOBALS['wc_mock_notices'] = [];
        $GLOBALS['mock_woocommerce_instance'] = null;
        $GLOBALS['wc_mock_products'] = [];
        $_POST = [];
        SettingsRepository::flush_cache();
        $this->field = ['key' => 'course_seats', 'label' => 'Quantas vagas?', 'type' => 'quantity', 'enabled' => true, 'required' => true, 'width' => '100', 'position' => 1, 'placeholder' => ''];
        update_option('gvn_checkout_fields', [$this->field]);
        $this->key = WC()->cart->add_to_cart(1, 1);
        $this->module = new QuantityField();
    }

    protected function tearDown(): void {
        $_POST = [];
        SettingsRepository::flush_cache();
    }

    private function request($quantity): array {
        return ['gvn_quantity_nonce' => wp_create_nonce('gvn_quantity'), 'gvn_quantity' => ['course_seats' => [$this->key => $quantity]]];
    }

    public function test_editor_saves_type_and_does_not_register_billing_or_metadata(): void {
        $this->field['mask'] = 'cpf';
        $_POST['fields'] = addslashes(json_encode([$this->field]));
        ob_start();
        \GVN_Custom_Fields::get_instance()->ajax_save_fields();
        $result = json_decode(ob_get_clean(), true);
        $this->assertTrue($result['success']);
        $saved = $result['data']['fields'][0];
        $this->assertSame('quantity', $saved['type']);
        $this->assertSame('', $saved['mask']);
        $this->assertTrue(FieldSecurityPolicy::is_valid_type('quantity'));
        $this->assertFalse(FieldSecurityPolicy::is_persistable_custom_field($saved));
        $registered = \GVN_Custom_Fields::get_instance()->register_custom_fields_with_woo([]);
        $this->assertArrayNotHasKey('course_seats', $registered['billing'] ?? []);
        $this->assertSame([], FieldValidator::validate([$saved], []));
    }

    public function test_update_recalculates_summary_total_and_participants(): void {
        update_option('gvn_checkout_participants_enabled', 'yes');
        update_option('gvn_checkout_participants_products', [1]);
        $participants = new Participants();
        $this->module->update_review(http_build_query($this->request('3')));
        $this->assertSame(3, WC()->cart->get_cart_item($this->key)['quantity']);
        $this->assertSame(297.0, WC()->cart->get_subtotal());
        $fragments = \GVN_Checkout::get_instance()->refresh_checkout_fragments([]);
        $this->assertStringContainsString('&times; 3', $fragments['#gvn-order-items']);
        $this->assertStringContainsString('297,00', $fragments['#gvn-order-totals']);
        $this->assertSame(3, $participants->groups()[$this->key]['quantity']);
        $this->assertSame(3, substr_count($participants->fragments([])['#gvn-participants'], 'class="gvn-participants__person"'));
        $this->module->update_review(http_build_query($this->request('2')));
        $this->assertSame(198.0, WC()->cart->get_subtotal());
        $this->assertSame(2, $participants->groups()[$this->key]['quantity']);
        $this->assertSame([], $GLOBALS['wc_mock_notices']);
    }

    public function test_final_submit_also_updates_quantity_without_ajax(): void {
        $_POST = $this->request('4');
        $this->module->update_checkout();
        $this->assertSame(4, WC()->cart->get_cart_item($this->key)['quantity']);
    }

    public function test_invalid_quantities_never_remove_items_or_change_total(): void {
        foreach (['-2', '1.5', 'abc', '', ['3'], '9999999999999999999999999'] as $quantity) {
            $GLOBALS['wc_mock_notices'] = [];
            $this->module->update_review(http_build_query($this->request($quantity)));
            $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
            $this->assertNotEmpty($GLOBALS['wc_mock_notices']);
        }
    }

    public function test_zero_removes_course_from_cart_summary_and_participants(): void {
        $other = WC()->cart->add_to_cart(3, 2);
        WC()->cart->get_cart_item($this->key)['data']->sold_individually = true;
        update_option('gvn_checkout_participants_enabled', 'yes');
        update_option('gvn_checkout_participants_products', [1, 3]);
        $participants = new Participants();
        $request = http_build_query($this->request('0'));
        $this->module->update_review($request);
        $this->module->update_review($request);

        $this->assertSame([$other], array_keys(WC()->cart->get_cart()));
        $this->assertSame([$other], array_keys($participants->groups()));
        $this->assertSame(2, $participants->groups()[$other]['quantity']);
        $this->assertSame(198.0, WC()->cart->get_subtotal());
        $fragments = \GVN_Checkout::get_instance()->refresh_checkout_fragments([]);
        $this->assertStringContainsString('198,00', $fragments['#gvn-order-totals']);
        $this->assertSame([], $GLOBALS['wc_mock_notices']);
    }

    public function test_final_submit_cannot_remove_all_courses_even_with_an_order_bump(): void {
        WC()->cart->set_quantity($this->key, 2);
        $bump = WC()->cart->add_to_cart(2, 1, 0, [], ['gvn_order_bump' => true]);
        $other = WC()->cart->add_to_cart(3, 1);
        $_POST = $this->request('0');
        $_POST['gvn_quantity']['course_seats'] = [$this->key => '0', $other => '0', $bump => '0'];
        $this->module->update_checkout();

        $this->assertSame([$bump, $other], array_keys(WC()->cart->get_cart()));
        $this->assertSame(1, WC()->cart->get_cart_item($other)['quantity']);
        $this->assertSame(1, WC()->cart->get_cart_item($bump)['quantity']);
        $this->assertStringContainsString('Mantenha pelo menos um curso', json_encode($GLOBALS['wc_mock_notices']));
    }

    public function test_nonce_is_required_even_when_called_outside_woocommerce(): void {
        foreach (['', 'invalid', ['nonce']] as $nonce) {
            $data = $this->request('3');
            $data['gvn_quantity_nonce'] = $nonce;
            $this->module->update_review(http_build_query($data));
            $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
        }
    }

    public function test_disabled_hidden_unknown_fields_and_bump_lines_cannot_change_cart(): void {
        $bump = WC()->cart->add_to_cart(2, 1, 0, [], ['gvn_order_bump' => true]);
        foreach ([
            array_merge($this->field, ['enabled' => false]),
            array_merge($this->field, ['conditions' => ['rules' => [['field' => 'choice', 'operator' => 'equals', 'value' => 'yes']]]]),
            array_merge($this->field, ['type' => 'number']),
            array_merge($this->field, ['key' => 'other']),
        ] as $field) {
            update_option('gvn_checkout_fields', [$field]);
            $this->module->update_review(http_build_query($this->request('3')));
            $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
        }
        update_option('gvn_checkout_fields', [$this->field]);
        $data = $this->request('2');
        $data['gvn_quantity']['course_seats'][$bump] = '9';
        $data['gvn_quantity']['course_seats']['unknown'] = '9';
        $this->module->update_review(http_build_query($data));
        $this->assertSame(2, WC()->cart->get_cart_item($this->key)['quantity']);
        $this->assertSame(1, WC()->cart->get_cart_item($bump)['quantity']);
        $this->assertCount(2, WC()->cart->get_cart());
    }

    public function test_single_product_mode_sold_individually_stock_and_extensions_are_respected(): void {
        SettingsRepository::update('single_product_checkout', 'yes');
        $this->module->update_review(http_build_query($this->request('3')));
        $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
        SettingsRepository::update('single_product_checkout', 'no');
        $product = WC()->cart->get_cart_item($this->key)['data'];
        $product->sold_individually = true;
        $this->module->update_review(http_build_query($this->request('3')));
        $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
        $product->sold_individually = false;
        $product->stock_quantity = 2;
        $this->module->update_review(http_build_query($this->request('3')));
        $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
        $product->stock_quantity = null;
        $product->set_in_stock(false);
        $this->module->update_review(http_build_query($this->request('3')));
        $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
        $product->set_in_stock(true);
        add_filter('woocommerce_update_cart_validation', static function () { return false; });
        $this->module->update_review(http_build_query($this->request('3')));
        $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
    }

    public function test_shared_stock_in_multiple_cart_lines_cannot_be_exceeded(): void {
        $product = WC()->cart->get_cart_item($this->key)['data'];
        $product->stock_quantity = 4;
        WC()->cart->items['second'] = array_merge(WC()->cart->get_cart_item($this->key), ['quantity' => 2]);
        $this->module->update_review(http_build_query($this->request('3')));
        $this->assertSame(1, WC()->cart->get_cart_item($this->key)['quantity']);
        $this->assertNotEmpty($GLOBALS['wc_mock_notices']);
    }

    public function test_both_layouts_render_current_quantity_with_labels_and_exclude_bumps(): void {
        WC()->cart->set_quantity($this->key, 2);
        $second = WC()->cart->add_to_cart(3, 1);
        WC()->cart->add_to_cart(2, 1, 0, [], ['gvn_order_bump' => true]);
        foreach (['templates/checkout-template.php', 'templates/checkout/layout-split.php'] as $template) {
            $checkout = WC()->checkout();
            ob_start();
            include GVN_CHECKOUT_PLUGIN_DIR . $template;
            $html = ob_get_clean();
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $xpath = new \DOMXPath($dom);
            $inputs = $xpath->query('//input[contains(@class,"gvn-quantity")]');
            $this->assertSame(2, $inputs->length);
            $this->assertSame('2', $inputs->item(0)->getAttribute('value'));
            $this->assertSame('0', $inputs->item(0)->getAttribute('min'));
            foreach ($inputs as $input) {
                $this->assertSame(1, $xpath->query('//label[@for="' . $input->getAttribute('id') . '"]')->length);
            }
            $this->assertStringContainsString('gvn_quantity[course_seats][' . $second . ']', $html);
            $this->assertSame(1, $xpath->query('//input[@name="gvn_quantity_nonce"]')->length);
        }
    }
}
