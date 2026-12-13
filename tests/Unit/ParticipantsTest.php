<?php

namespace GVN\Checkout\Tests\Unit;

use GVN\Checkout\Checkout\Participants;
use PHPUnit\Framework\TestCase;

class ParticipantsTest extends TestCase {
    protected function setUp(): void {
        $GLOBALS['wp_mock_options'] = [];
        $GLOBALS['wp_mock_filters'] = [];
        $GLOBALS['wp_mock_actions'] = [];
        $GLOBALS['wp_mock_enqueued_styles'] = [];
        $GLOBALS['wp_mock_enqueued_scripts'] = [];
        $GLOBALS['wc_mock_notices'] = [];
        $GLOBALS['wp_mock_user_caps'] = ['manage_woocommerce' => true];
        $GLOBALS['mock_woocommerce_instance'] = new \Mock_WooCommerce();
        $GLOBALS['post'] = new \WP_Post(['post_content' => '[gvn-checkout]']);
        $_POST = [];
        $_GET = [];
        $GLOBALS['mock_participants_queue'] = [];
        $GLOBALS['mock_participants_mail'] = [];
        $GLOBALS['mock_participants_queue_throw'] = false;
        $GLOBALS['mock_participants_mail_throw'] = false;
        $GLOBALS['mock_participants_mail_result'] = true;
        $GLOBALS['wp_mock_orders'] = [];
    }

    protected function tearDown(): void {
        $_POST = [];
        $_GET = [];
        unset($GLOBALS['post']);
    }

    private function enable(): Participants {
        update_option(Participants::PREFIX . 'enabled', 'yes');
        update_option(Participants::PREFIX . 'products', [1]);
        return new Participants();
    }

    private function person(): array {
        return ['name' => 'Maria Silva', 'email' => 'maria@example.com', 'cpf' => '529.982.247-25'];
    }

    private function payload(string $key, int $quantity = 1): array {
        return ['gvn_participants_nonce' => 'mock_nonce_gvn_participants',
            'gvn_participants' => [$key => ['people' => array_fill(0, $quantity, $this->person())]]];
    }

    public function test_disabled_has_no_checkout_hooks_assets_output_or_validation(): void {
        WC()->cart->add_to_cart(1, 2);
        $module = new Participants();
        $this->assertSame([], $module->groups());
        $this->assertSame('', $module->html());
        $module->enqueue();
        $this->assertSame([], $GLOBALS['wp_mock_enqueued_scripts']);
        $this->assertSame([], $GLOBALS['wp_mock_enqueued_styles']);
        $this->assertArrayNotHasKey('woocommerce_after_checkout_validation', $GLOBALS['wp_mock_filters']);
        $errors = new \WP_Error();
        $module->validate([], $errors);
        $this->assertFalse($errors->has_errors());
    }

    public function test_enabled_without_matching_products_does_nothing(): void {
        $module = $this->enable();
        WC()->cart->add_to_cart(2, 4);
        $module->enqueue();
        ob_start();
        $module->render();
        $this->assertSame('', ob_get_clean());
        $this->assertSame([], $GLOBALS['wp_mock_enqueued_scripts']);
        $errors = new \WP_Error();
        $module->validate([], $errors);
        $this->assertFalse($errors->has_errors());
        $this->assertSame(['keep' => 'value'], $module->fragments(['keep' => 'value']));
        update_option(Participants::PREFIX . 'products', ['', 0, 'invalid', ['bad']]);
        $this->assertSame([], $module->groups());
    }

    public function test_quantities_are_scoped_per_item_including_variations_and_excluding_bumps(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1, 3);
        WC()->cart->add_to_cart(2, 9);
        WC()->cart->items['variation'] = ['product_id' => 1, 'variation_id' => 7, 'quantity' => 2, 'data' => new \Mock_WC_Product(7)];
        WC()->cart->items['bump'] = ['product_id' => 1, 'quantity' => 4, 'data' => new \Mock_WC_Product(1), 'gvn_order_bump' => true];
        $this->assertSame([$key, 'variation'], array_keys($module->groups()));
        $this->assertSame([3, 2], array_column($module->groups(), 'quantity'));
        update_option(Participants::PREFIX . 'products', [7]);
        $this->assertSame(['variation'], array_keys($module->groups()));
    }

    public function test_cart_quantity_is_authoritative_and_missing_people_are_errors(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1, 3);
        $data = $this->payload($key);
        $data['gvn_participants']['fake'] = ['people' => [$this->person()]];
        $errors = new \WP_Error();
        $people = $module->collect($data, $errors);
        $this->assertSame([$key], array_keys($people));
        $this->assertCount(3, $people[$key]);
        $this->assertCount(6, $errors->get_error_messages());
        WC()->cart->set_quantity($key, 1);
        $this->assertCount(1, $module->collect($this->payload($key, 5))[$key]);
        $this->assertSame([], $GLOBALS['wc_mock_notices']);
    }

    public function test_buyer_uses_billing_identity_not_forged_first_participant(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1, 2);
        $data = $this->payload($key, 2);
        $data['gvn_participants'][$key]['buyer'] = '1';
        $data += ['billing_first_name' => 'João', 'billing_last_name' => 'Silva', 'billing_email' => 'joao@example.com', 'billing_cpf' => '529.982.247-25'];
        $errors = new \WP_Error();
        $people = $module->collect($data, $errors)[$key];
        $this->assertFalse($errors->has_errors());
        $this->assertSame('João Silva', $people[0]['name']);
        $this->assertSame('joao@example.com', $people[0]['email']);
        $this->assertSame('Maria Silva', $people[1]['name']);
        update_option(Participants::PREFIX . 'buyer', 'no');
        $this->assertSame('Maria Silva', $module->collect($data)[$key][0]['name']);
    }

    public function test_buyer_without_billing_cpf_uses_participant_cpf(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $data = $this->payload($key);
        $data['gvn_participants'][$key]['buyer'] = '1';
        $data += ['billing_first_name' => 'João', 'billing_last_name' => 'Silva', 'billing_email' => 'joao@example.com'];

        // Compra com CNPJ: sem CPF de cobrança, a vaga usa o CPF digitado no participante.
        $errors = new \WP_Error();
        $people = $module->collect($data, $errors)[$key];
        $this->assertFalse($errors->has_errors());
        $this->assertSame('João Silva', $people[0]['name']);
        $this->assertSame('joao@example.com', $people[0]['email']);
        $this->assertSame('52998224725', $people[0]['cpf']);
    }

    public function test_buyer_billing_cpf_wins_over_participant_input(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $data = $this->payload($key);
        $data['gvn_participants'][$key]['buyer'] = '1';
        $data['gvn_participants'][$key]['people'][0]['cpf'] = '111.444.777-35';
        $data += ['billing_first_name' => 'João', 'billing_last_name' => 'Silva', 'billing_email' => 'joao@example.com', 'billing_cpf' => '529.982.247-25'];

        $errors = new \WP_Error();
        $people = $module->collect($data, $errors)[$key];
        $this->assertFalse($errors->has_errors());
        $this->assertSame('52998224725', $people[0]['cpf'], 'O CPF de cobrança tem precedência sobre o campo do participante.');
    }

    public function test_buyer_without_any_cpf_keeps_required_error(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $data = $this->payload($key);
        $data['gvn_participants'][$key]['buyer'] = '1';
        $data['gvn_participants'][$key]['people'][0]['cpf'] = '';
        $data += ['billing_first_name' => 'João', 'billing_last_name' => 'Silva', 'billing_email' => 'joao@example.com'];

        $errors = new \WP_Error();
        $module->collect($data, $errors);
        $this->assertTrue($errors->has_errors(), 'Sem CPF de cobrança e sem CPF do participante, a exigência do produto continua valendo.');
    }

    public function test_validate_uses_participant_cpf_when_pagbank_clears_billing_cpf(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $_POST = $this->payload($key);
        $_POST['gvn_participants'][$key]['buyer'] = '1';
        $_POST += ['billing_first_name' => 'João', 'billing_last_name' => 'Silva', 'billing_email' => 'joao@example.com'];

        // O PagBank limpa billing_cpf de pedidos PJ: o $data normalizado chega
        // vazio e o CPF do participante precisa prevalecer mesmo assim.
        $errors = new \WP_Error();
        $module->validate(['billing_persontype' => '2', 'billing_cpf' => ''], $errors);
        $this->assertFalse($errors->has_errors());
    }

    public function test_email_cpf_and_malformed_values_are_validated(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        foreach ([['name' => ['bad'], 'email' => 'invalid', 'cpf' => '11111111111'], 'invalid', ['name' => 'Maria', 'email' => ['bad'], 'cpf' => ['bad']]] as $person) {
            $data = $this->payload($key);
            $data['gvn_participants'][$key]['people'][0] = $person;
            $errors = new \WP_Error();
            $module->collect($data, $errors);
            $this->assertTrue($errors->has_errors());
        }
    }

    public function test_optional_and_hidden_fields_and_sanitization(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        update_option(Participants::PREFIX . 'cpf', 'hidden');
        update_option(Participants::PREFIX . 'email', 'optional');
        $data = $this->payload($key);
        $data['gvn_participants'][$key]['people'][0]['name'] = '<b>Maria</b>';
        $data['gvn_participants'][$key]['people'][0]['email'] = '';
        $errors = new \WP_Error();
        $this->assertSame(['name' => 'Maria', 'email' => ''], $module->collect($data, $errors)[$key][0]);
        $this->assertFalse($errors->has_errors());
        $this->assertStringNotContainsString('[cpf]', $module->html());
    }

    public function test_nonce_required_and_normalized_billing_wins(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $_POST = $this->payload($key);
        $_POST['gvn_participants_nonce'] = ['invalid'];
        $errors = new \WP_Error();
        $module->validate([], $errors);
        $this->assertTrue($errors->has_errors());
        $_POST = $this->payload($key);
        $errors = new \WP_Error();
        $module->validate([], $errors);
        $this->assertFalse($errors->has_errors());
        $_POST['gvn_participants'][$key]['buyer'] = '1';
        $_POST += ['billing_first_name' => 'Maria', 'billing_email' => 'valid@example.com', 'billing_cpf' => '52998224725'];
        $errors = new \WP_Error();
        $module->validate(['billing_email' => 'invalid'], $errors);
        $this->assertTrue($errors->has_errors());
    }

    public function test_ajax_fragment_preserves_values_and_reflects_new_quantity(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $_POST['post_data'] = http_build_query($this->payload($key));
        WC()->cart->set_quantity($key, 2);
        $fragment = $module->fragments(['unchanged' => 'value']);
        $this->assertSame('value', $fragment['unchanged']);
        $this->assertStringContainsString('value="Maria Silva"', $fragment['#gvn-participants']);
        $this->assertStringContainsString('Participante 2', $fragment['#gvn-participants']);
        WC()->cart->remove_cart_item($key);
        $this->assertStringNotContainsString('Participante 1', $module->fragments([])['#gvn-participants']);
    }

    public function test_both_layouts_render_inside_checkout_without_changing_billing_fields(): void {
        $this->enable();
        WC()->cart->add_to_cart(1, 2);
        foreach (['templates/checkout-template.php', 'templates/checkout/layout-split.php'] as $template) {
            $checkout = WC()->checkout();
            ob_start();
            include GVN_CHECKOUT_PLUGIN_DIR . $template;
            $html = ob_get_clean();
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $xpath = new \DOMXPath($dom);
            $this->assertSame(1, $xpath->query('//form[@name="checkout"]//section[@id="gvn-participants"]')->length);
            $this->assertSame(2, $xpath->query('//fieldset[contains(@class,"gvn-participants__person")]')->length);
            $this->assertSame(3, $xpath->query('//h3[@class="gvn-section__title"]')->length);
            $this->assertSame(1, $xpath->query('//input[@name="billing_first_name"]')->length);
        }
    }

    public function test_save_private_item_metadata_and_admin_visibility_after_disable(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1, 2);
        $_POST = $this->payload($key, 2);
        $item = new class {
            public $meta = [];
            public function add_meta_data($key, $value, $unique) { $this->meta[$key] = $value; }
            public function get_meta($key, $single) { return $this->meta[$key] ?? ''; }
        };
        $module->save($item, 'unrelated', [], new \Mock_WC_Order_Complete());
        $this->assertSame([], $item->meta);
        unset($_POST['gvn_participants_nonce']);
        try {
            $module->save($item, $key, [], new \Mock_WC_Order_Complete());
            $this->fail('Saving without nonce must fail.');
        } catch (\Exception $exception) {
            $this->assertSame([], $item->meta);
        }
        $_POST = $this->payload($key, 2);
        $module->save($item, $key, [], new \Mock_WC_Order_Complete());
        $this->assertCount(2, $item->meta['_gvn_participants']);
        $this->assertSame('52998224725', $item->meta['_gvn_participants'][0]['cpf']);
        update_option(Participants::PREFIX . 'enabled', 'no');
        ob_start();
        $module->admin_details(1, $item, null);
        $this->assertStringContainsString('Maria Silva', ob_get_clean());
        $GLOBALS['wp_mock_user_caps'] = [];
        ob_start();
        $module->admin_details(1, $item, null);
        $this->assertSame('', ob_get_clean());
    }

    public function test_disabled_module_preserves_existing_layout_output_byte_for_byte(): void {
        WC()->cart->add_to_cart(1, 2);
        foreach (['templates/checkout-template.php', 'templates/checkout/layout-split.php'] as $template) {
            $checkout = WC()->checkout();
            ob_start();
            include GVN_CHECKOUT_PLUGIN_DIR . $template;
            $before = ob_get_clean();
            new Participants();
            ob_start();
            include GVN_CHECKOUT_PLUGIN_DIR . $template;
            $this->assertSame($before, ob_get_clean());
        }
    }

    public function test_output_escapes_raw_draft_values(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $data = $this->payload($key);
        $data['gvn_participants'][$key]['people'][0]['name'] = '"><script>alert(1)</script>';
        $html = $module->html($data);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_admin_settings_offer_safe_defaults_without_manual_field_configuration(): void {
        $settings = array_column(Participants::settings(), null, 'id');
        $this->assertSame('no', $settings[Participants::PREFIX . 'enabled']['default']);
        $this->assertSame('multiselect', $settings[Participants::PREFIX . 'products']['type']);
        foreach (['name', 'email', 'cpf'] as $field) {
            $this->assertSame('required', $settings[Participants::PREFIX . $field]['default']);
            $this->assertSame(['required', 'optional', 'hidden'], array_keys($settings[Participants::PREFIX . $field]['options']));
        }
    }

    public function test_cart_link_can_be_hidden_without_hiding_participant_fields(): void {
        $module = $this->enable();
        WC()->cart->add_to_cart(1);
        $link_text = 'Alterar quantidade de vagas no carrinho';
        $this->assertStringContainsString($link_text, $module->html());

        $_GET['subtab'] = 'participants';
        $_POST = [
            '_wpnonce' => 'mock_nonce_woocommerce-settings',
            Participants::PREFIX . 'show_cart_link' => 'no',
        ];
        \GVN_Admin::get_instance()->save_settings();

        $html = $module->fragments([])['#gvn-participants'];
        $this->assertStringNotContainsString($link_text, $html);
        $this->assertStringContainsString('data-participant-field="name"', $html);
    }

    public function test_admin_save_is_nonce_and_capability_protected_and_preserves_existing_settings(): void {
        $_GET['subtab'] = 'participants';
        update_option('gvn_checkout_button_text', 'Não alterar');
        $_POST = [Participants::PREFIX . 'enabled' => 'yes'];
        try {
            \GVN_Admin::get_instance()->save_settings();
            $this->fail('Missing admin nonce must fail.');
        } catch (\Exception $exception) {
            $this->assertSame('no', get_option(Participants::PREFIX . 'enabled', 'no'));
        }
        $_POST['_wpnonce'] = 'mock_nonce_woocommerce-settings';
        $GLOBALS['wp_mock_user_caps'] = [];
        \GVN_Admin::get_instance()->save_settings();
        $this->assertSame('no', get_option(Participants::PREFIX . 'enabled', 'no'));
        $GLOBALS['wp_mock_user_caps'] = ['manage_woocommerce' => true];
        \GVN_Admin::get_instance()->save_settings();
        $this->assertSame('yes', get_option(Participants::PREFIX . 'enabled'));
        $this->assertSame('Não alterar', get_option('gvn_checkout_button_text'));
    }

    public function test_intent_options_follow_quantity_and_replace_bottom_checkbox(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $this->assertStringContainsString('Eu mesmo', $module->intent_html());
        $this->assertStringContainsString('Outra pessoa', $module->intent_html());
        $this->assertStringNotContainsString('type="checkbox"', $module->html());
        WC()->cart->set_quantity($key, 3);
        $this->assertStringContainsString('Eu e outras pessoas', $module->intent_html());
        $this->assertStringContainsString('Somente outras pessoas', $module->intent_html());
        update_option(Participants::PREFIX . 'buyer', 'no');
        $this->assertStringNotContainsString('value="1"', $module->intent_html());
    }

    public function test_buyer_is_default_but_explicit_other_people_and_legacy_submissions_are_preserved(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        foreach ([1, 3] as $quantity) {
            WC()->cart->set_quantity($key, $quantity);
            $this->assertStringContainsString('value="1"  checked="checked"', $module->intent_html());
            $data = $this->payload($key, $quantity);
            $data['gvn_participants'][$key]['buyer'] = '0';
            $this->assertStringContainsString('value="0"  checked="checked"', $module->intent_html($data));
            $this->assertSame('Maria Silva', $module->collect($data)[$key][0]['name']);
            unset($data['gvn_participants'][$key]['buyer']);
            $this->assertStringContainsString('value="0"  checked="checked"', $module->intent_html($data));
        }
        update_option(Participants::PREFIX . 'buyer', 'no');
        $this->assertStringContainsString('value="0"  checked="checked"', $module->intent_html());
        $this->assertStringNotContainsString('value="1"', $module->intent_html());
    }

    public function test_display_labels_do_not_mutate_saved_fields_or_unrelated_carts(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $saved = [['key' => 'billing_first_name', 'label' => 'Seu nome', 'enabled' => true]];
        update_option(\GVN_Custom_Fields::OPTION_KEY, $saved);
        $this->assertSame('Nome do comprador', apply_filters('gvn_checkout_field_label', 'Seu nome', 'billing_first_name'));
        $this->assertSame('CPF do comprador/pagador', $module->buyer_label('CPF', 'billing_cpf'));
        $this->assertSame('E-mail do comprador', $module->native_label(['label' => 'Email'], 'billing_email')['label']);
        $this->assertSame($saved, get_option(\GVN_Custom_Fields::OPTION_KEY));
        WC()->cart->remove_cart_item($key);
        $this->assertSame('Seu nome', $module->buyer_label('Seu nome', 'billing_first_name'));
        $this->assertSame('', $module->intent_html());
        $this->assertSame([], $module->native_label([], 'billing_first_name'));
    }

    public function test_both_layouts_show_intent_before_billing_and_preserve_choice_in_ajax(): void {
        $module = $this->enable();
        $key = WC()->cart->add_to_cart(1);
        $_POST = $this->payload($key);
        $_POST['gvn_participants'][$key]['buyer'] = '1';
        foreach (['templates/checkout-template.php', 'templates/checkout/layout-split.php'] as $template) {
            $checkout = WC()->checkout();
            ob_start();
            include GVN_CHECKOUT_PLUGIN_DIR . $template;
            $html = ob_get_clean();
            $this->assertLessThan(strpos($html, 'name="billing_first_name"'), strpos($html, 'id="gvn-participants-intent"'));
            $this->assertStringContainsString('Nome do comprador', $html);
        }
        $_POST = ['post_data' => http_build_query($_POST)];
        $fragments = $module->fragments([]);
        $this->assertStringContainsString('value="1"  checked="checked"', $fragments['#gvn-participants-intent']);
    }

    private function alert_order(int $quantity, string $buyer) {
        $item = new class($quantity, $buyer, $this->person()) extends \Mock_WC_Order_Item {
            private $meta;
            public function __construct($quantity, $buyer, $person) {
                parent::__construct('Curso de Direito', $quantity);
                $this->meta = ['_gvn_participants' => array_fill(0, $quantity, $person), '_gvn_participants_buyer' => $buyer];
            }
            public function get_meta($key, $single = true) { return $this->meta[$key] ?? ''; }
        };
        $order = new class($item) extends \Mock_WC_Order_Complete {
            private $item;
            public function __construct($item) { parent::__construct(); $this->item = $item; }
            public function get_items() { return [$this->item]; }
            public function get_edit_order_url() { return 'https://example.com/wp-admin/admin.php?page=wc-orders&action=edit&id=123'; }
        };
        $GLOBALS['wp_mock_orders'][123] = $order;
        return $order;
    }

    private function enable_alert(): Participants {
        update_option(Participants::PREFIX . 'alert_enabled', 'yes');
        update_option(Participants::PREFIX . 'alert_email', 'equipe@example.com');
        return $this->enable();
    }

    public function test_alert_is_optional_and_has_a_recipient_setting(): void {
        $settings = array_column(Participants::settings(), null, 'id');
        $this->assertSame('no', $settings[Participants::PREFIX . 'alert_enabled']['default']);
        $this->assertSame('email', $settings[Participants::PREFIX . 'alert_email']['type']);
        $module = $this->enable();
        $module->queue_alert($this->alert_order(1, 'no'));
        $this->assertSame([], $GLOBALS['mock_participants_queue']);
        $module = $this->enable_alert();
        foreach (['', 'invalid', ['invalid']] as $email) {
            update_option(Participants::PREFIX . 'alert_email', $email);
            $module->queue_alert($this->alert_order(1, 'no'));
            $module->send_alert(123);
        }
        $this->assertSame([], $GLOBALS['mock_participants_queue']);
        $this->assertSame([], $GLOBALS['mock_participants_mail']);
    }

    public function test_only_third_party_orders_are_queued_and_never_send_mail_in_checkout(): void {
        $module = $this->enable_alert();
        $module->queue_alert($this->alert_order(1, 'yes'));
        $this->assertSame([], $GLOBALS['mock_participants_queue']);
        foreach ([[1, 'no'], [3, 'yes'], [2, 'no']] as [$quantity, $buyer]) {
            $GLOBALS['mock_participants_queue'] = [];
            $order = $this->alert_order($quantity, $buyer);
            // No cart or current course configuration is required after order creation.
            update_option(Participants::PREFIX . 'products', []);
            $module->queue_alert($order);
            $module->queue_alert($order);
            $this->assertCount(1, $GLOBALS['mock_participants_queue']);
            $job = current($GLOBALS['mock_participants_queue']);
            $this->assertSame(['order_id' => 123], $job['args']);
            $this->assertSame(Participants::ALERT_HOOK, $job['hook']);
            $this->assertTrue($job['unique']);
        }
        $this->assertSame([], $GLOBALS['mock_participants_mail']);
    }

    public function test_background_alert_links_to_order_without_leaking_student_data_and_sends_once(): void {
        $module = $this->enable_alert();
        $order = $this->alert_order(2, 'yes');
        $module->send_alert(123);
        $module->send_alert(123);
        $this->assertCount(1, $GLOBALS['mock_participants_mail']);
        $mail = $GLOBALS['mock_participants_mail'][0];
        $this->assertSame('equipe@example.com', $mail['to']);
        $this->assertStringContainsString('#123', $mail['subject']);
        $this->assertStringContainsString('Curso de Direito', $mail['message']);
        $this->assertStringContainsString('2 vaga(s)', $mail['message']);
        $this->assertStringContainsString('não confirma o pagamento', $mail['message']);
        $this->assertStringContainsString($order->get_edit_order_url(), $mail['message']);
        foreach ($this->person() as $value) {
            $this->assertStringNotContainsString($value, $mail['message']);
        }
        $this->assertSame('yes', $order->get_meta('_gvn_participants_alert_sent'));
    }

    public function test_queue_and_smtp_failures_never_escape_or_mark_alert_sent(): void {
        $module = $this->enable_alert();
        $order = $this->alert_order(1, 'no');
        $GLOBALS['mock_participants_queue_throw'] = true;
        $module->queue_alert($order);
        $this->assertSame([], $GLOBALS['mock_participants_mail']);
        $GLOBALS['mock_participants_mail_result'] = false;
        $module->send_alert(123);
        $this->assertSame('', $order->get_meta('_gvn_participants_alert_sent'));
        $GLOBALS['mock_participants_mail_throw'] = true;
        $module->send_alert(123);
        $this->assertSame('', $order->get_meta('_gvn_participants_alert_sent'));
        $this->assertSame([], $GLOBALS['wc_mock_notices']);
    }

    public function test_background_job_rechecks_settings_and_ignores_missing_or_buyer_only_orders(): void {
        $module = $this->enable_alert();
        $module->send_alert(0);
        $module->send_alert(456);
        $this->alert_order(1, 'yes');
        $module->send_alert(123);
        $this->alert_order(1, 'no');
        update_option(Participants::PREFIX . 'alert_enabled', 'no');
        $module->send_alert(123);
        update_option(Participants::PREFIX . 'alert_enabled', 'yes');
        update_option(Participants::PREFIX . 'enabled', 'no');
        $module->send_alert(123);
        $this->assertSame([], $GLOBALS['mock_participants_mail']);
    }
}
