<?php

namespace GVN\Checkout\Tests\Unit;

use GVN_Admin;
use GVN_Custom_Fields;
use GVN\Checkout\Settings\SettingsRepository;
use GVN\Checkout\Settings\SettingsSchema;
use GVN\Checkout\Support\Features;
use PHPUnit\Framework\TestCase;

/**
 * Testes unitários para a Fase F10: Segurança do Admin, verificação de capabilities, nonces e flush de cache.
 */
class AdminTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        global $wp_mock_options, $wp_mock_user_caps;
        $wp_mock_options = [];
        $wp_mock_user_caps = [
            'manage_woocommerce' => true,
            'manage_options' => true,
        ];
        $_GET = [];
        $_POST = [];
        SettingsRepository::flush_cache();
    }

    public function test_navigation_style_admin_options_and_persistence(): void {
        $admin = GVN_Admin::get_instance();
        $method = new \ReflectionMethod($admin, 'get_settings');
        $method->setAccessible(true);
        $settings = array_column($method->invoke($admin), null, 'id');
        $field = $settings['gvn_checkout_navigation_button_style'];
        $this->assertSame('theme', $field['default']);
        $this->assertSame(['theme', 'plugin'], array_keys($field['options']));
        update_option('gvn_checkout_navigation_button_style', 'plugin');
        SettingsRepository::sync_from_legacy_options();
        $this->assertSame('plugin', SettingsRepository::get('navigation_button_style'));
    }

    public function test_saved_choice_fields_show_options_when_reopened(): void {
        global $wp_mock_options;
        foreach (['radio', 'select', 'text'] as $type) {
            $wp_mock_options[GVN_Custom_Fields::OPTION_KEY] = [[
                'key' => 'gvn_custom_choice',
                'label' => 'Escolha',
                'type' => $type,
                'options' => "a|Opção A\nb|Opção B",
                'default_option' => 'b',
                'enabled' => true,
            ]];

            $method = new \ReflectionMethod(GVN_Admin::class, 'render_fields_manager');
            $method->setAccessible(true);
            ob_start();
            try {
                $method->invoke(GVN_Admin::get_instance());
                $html = ob_get_contents();
            } finally {
                ob_end_clean();
            }

            $this->assertSame(1, preg_match('/class="gvn-field-col gvn-field-col--options" style="([^"]*)"/', $html, $matches));
            $this->assertSame($type === 'text', strpos($matches[1], 'display:none;') !== false, $type);
            $this->assertStringContainsString("a|Opção A\nb|Opção B</textarea>", $html);
        }
    }

    public function test_saved_fields_receive_required_default_address_fields(): void {
        global $wp_mock_options;
        $wp_mock_options[GVN_Custom_Fields::OPTION_KEY] = [
            [
                'key' => 'billing_first_name',
                'label' => 'Nome',
                'enabled' => true,
            ],
        ];

        $fields = GVN_Custom_Fields::get_fields();
        $keys = array_column($fields, 'key');
        $postcode = $fields[array_search('billing_postcode', $keys, true)];
        $city = $fields[array_search('billing_city', $keys, true)];

        $this->assertTrue($postcode['required']);
        $this->assertTrue($postcode['enabled']);
        $this->assertTrue($postcode['is_default']);
        $this->assertSame('Cidade', $city['label']);
        $this->assertTrue($city['required']);
        $this->assertTrue($city['enabled']);
        $this->assertTrue($city['is_default']);

        $checkoutFields = GVN_Custom_Fields::get_instance()->register_custom_fields_with_woo([
            'billing' => [
                'billing_postcode' => ['class' => []],
                'billing_city' => ['class' => []],
            ],
        ]);
        $this->assertTrue($checkoutFields['billing']['billing_postcode']['required']);
        $this->assertNotContains('gvn-hidden-field', $checkoutFields['billing']['billing_postcode']['class']);
        $this->assertTrue($checkoutFields['billing']['billing_city']['required']);
        $this->assertNotContains('gvn-hidden-field', $checkoutFields['billing']['billing_city']['class']);
    }

    public function test_required_checkbox_is_validated_only_by_custom_validator(): void {
        global $wp_mock_options;
        $wp_mock_options[GVN_Custom_Fields::OPTION_KEY] = [[
            'key' => 'accept_terms',
            'label' => 'Aceito os termos',
            'type' => 'checkbox',
            'required' => true,
            'enabled' => true,
        ]];

        $checkout_fields = GVN_Custom_Fields::get_instance()->register_custom_fields_with_woo([
            'billing' => [], 'shipping' => [], 'account' => [], 'order' => [],
        ]);

        $this->assertFalse($checkout_fields['billing']['accept_terms']['required']);
        $this->assertArrayHasKey('accept_terms', \GVN\Checkout\Fields\FieldValidator::validate(GVN_Custom_Fields::get_enabled_fields(), []));
    }

    public function test_steps_fallback_and_field_step_normalization(): void {
        global $wp_mock_options;
        $wp_mock_options[GVN_Custom_Fields::OPTION_KEY] = [[
            'key' => 'billing_first_name',
            'label' => 'Nome',
            'enabled' => true,
            'step_id' => 'Etapa inválida!',
        ]];

        $steps = GVN_Custom_Fields::get_steps();
        $fields = GVN_Custom_Fields::get_fields();

        $this->assertSame('dados-pessoais', $steps[0]['id']);
        $this->assertSame('dados-pessoais', $fields[0]['step_id']);
        $this->assertSame('etapainvlida', GVN_Custom_Fields::sanitize_step_id('Etapa inválida!'));
    }

    public function test_legacy_direct_conditions_are_normalized_before_woocommerce_registration(): void {
        global $wp_mock_options;
        $wp_mock_options[GVN_Custom_Fields::OPTION_KEY] = SettingsSchema::get_default_fields();

        $fields = GVN_Custom_Fields::get_fields();
        $cnpj = $fields[array_search('billing_cnpj', array_column($fields, 'key'), true)];

        $this->assertSame('and', $cnpj['conditions']['logic']);
        $this->assertSame('equals', $cnpj['conditions']['rules'][0]['operator']);
        $this->assertTrue(GVN_Custom_Fields::has_conditions($cnpj));

        $checkout_fields = GVN_Custom_Fields::get_instance()->register_custom_fields_with_woo([
            'billing' => [], 'shipping' => [], 'account' => [], 'order' => [],
        ]);
        $this->assertArrayHasKey('1', $checkout_fields['billing']['billing_persontype']['options']);
        $this->assertFalse($checkout_fields['billing']['billing_cnpj']['required']);
    }

    public function test_render_settings_page_denies_unauthorized_users(): void {
        global $wp_mock_user_caps;
        $wp_mock_user_caps = []; // Sem nenhuma capacidade

        $admin = GVN_Admin::get_instance();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Você não tem permissão');

        $admin->render_settings_page();
    }

    public function test_render_settings_page_allows_authorized_users(): void {
        $admin = GVN_Admin::get_instance();

        ob_start();
        $admin->render_settings_page();
        $output = ob_get_clean();

        $this->assertStringContainsString('gvn-subtabs', $output);
        $this->assertStringContainsString('Configurações', $output);
    }

    public function test_save_settings_denies_unauthorized_users(): void {
        global $wp_mock_user_caps, $wp_mock_options;
        $wp_mock_user_caps = [];

        $_GET['subtab'] = 'settings';
        $_POST['gvn_checkout_button_text'] = 'Hack Button Text';

        $admin = GVN_Admin::get_instance();
        $admin->save_settings();

        $this->assertArrayNotHasKey('gvn_checkout_button_text', $wp_mock_options);
    }

    public function test_save_settings_updates_options_and_flushes_cache(): void {
        global $wp_mock_options;

        $_GET['subtab'] = 'settings';
        $_POST['gvn_checkout_header_text'] = 'Minha Loja Premium';

        $admin = GVN_Admin::get_instance();
        $admin->save_settings();

        $this->assertEquals('Minha Loja Premium', get_option('gvn_checkout_header_text'));
        $this->assertEquals('Minha Loja Premium', SettingsRepository::get('header_text'));
    }

    public function test_payment_message_uses_wysiwyg_and_preserves_html_when_saved(): void {
        $admin = GVN_Admin::get_instance();
        $method = new \ReflectionMethod($admin, 'get_settings');
        $method->setAccessible(true);
        $settings = array_column($method->invoke($admin), null, 'id');
        $field = $settings['gvn_checkout_no_payment_methods_message'];
        $this->assertSame('gvn_wysiwyg', $field['type']);
        $this->assertSame(SettingsSchema::get_defaults()['no_payment_methods_message'], $field['default']);

        $message = '<p><strong>Precisa de ajuda?</strong> <a href="https://example.com/suporte">Fale conosco</a>.</p>';
        $_POST['gvn_checkout_no_payment_methods_message'] = addslashes($message . '<script>alert(1)</script>');
        $admin->save_settings();

        $saved = SettingsRepository::get('no_payment_methods_message');
        $this->assertStringContainsString($message, $saved);
        $this->assertStringNotContainsString('<script>', $saved);
        $this->assertSame($saved, get_option('gvn_checkout_no_payment_methods_message'));

        $_POST['gvn_checkout_no_payment_methods_message'] = '';
        $admin->save_settings();
        $this->assertSame('', SettingsRepository::get('no_payment_methods_message'));
    }

    public function test_compatibility_subtab_has_explanation_and_safe_defaults(): void {
        $_GET['subtab'] = 'compatibility';
        $admin = GVN_Admin::get_instance();
        ob_start();
        $admin->render_settings_page();
        $output = ob_get_clean();
        $this->assertStringContainsString('Compatibilidade', $output);
        $this->assertStringContainsString('subtab=compatibility', $output);

        $method = new \ReflectionMethod($admin, 'get_compatibility_settings');
        $method->setAccessible(true);
        $settings = $method->invoke($admin);
        $this->assertSame('gvn_checkout_isolated_checkout_enabled', $settings[1]['id']);
        $this->assertSame('no', $settings[1]['default']);
        $this->assertStringContainsString('banners', $settings[1]['desc']);
        $this->assertSame('none', $settings[2]['default']);
        $this->assertSame(['none', 'article', 'content'], array_keys($settings[2]['options']));
    }

    public function test_save_compatibility_preserves_other_unified_settings(): void {
        global $wp_mock_options;
        $wp_mock_options[Features::FLAG_NEW_SETTINGS_SCHEMA] = 'yes';
        $wp_mock_options[SettingsRepository::OPTION_SCHEMA_VERSION] = 1;
        $wp_mock_options[SettingsRepository::OPTION_SETTINGS] = ['header_text' => 'Header preservado'];
        $_GET['subtab'] = 'compatibility';
        $_POST['gvn_checkout_isolated_checkout_enabled'] = 'yes';
        $_POST['gvn_checkout_isolated_checkout_container'] = 'article';
        $_POST['gvn_checkout_summary_offset'] = '80';
        GVN_Admin::get_instance()->save_settings();

        $this->assertSame('yes', SettingsRepository::get('isolated_checkout_enabled'));
        $this->assertSame('article', SettingsRepository::get('isolated_checkout_container'));
        $this->assertSame('Header preservado', SettingsRepository::get('header_text'));
        $this->assertSame('article', $wp_mock_options[SettingsRepository::OPTION_SETTINGS]['isolated_checkout_container']);
        $this->assertSame(80, SettingsRepository::get('summary_offset'));

        $_POST['gvn_checkout_isolated_checkout_enabled'] = 'no';
        $_POST['gvn_checkout_summary_offset'] = '-10';
        GVN_Admin::get_instance()->save_settings();
        $this->assertSame('no', SettingsRepository::get('isolated_checkout_enabled'));
        $this->assertSame(0, SettingsRepository::get('summary_offset'));
    }

    public function test_save_compatibility_denies_unauthorized_users(): void {
        global $wp_mock_user_caps;
        $wp_mock_user_caps = [];
        $_GET['subtab'] = 'compatibility';
        $_POST['gvn_checkout_isolated_checkout_enabled'] = 'yes';
        GVN_Admin::get_instance()->save_settings();
        $this->assertSame('no', SettingsRepository::get('isolated_checkout_enabled'));
    }

    public function test_settings_include_customizable_thankyou_texts(): void {
        $admin = GVN_Admin::get_instance();
        $method = new \ReflectionMethod($admin, 'get_settings');
        $method->setAccessible(true);

        $settings = $method->invoke($admin);
        $ids = array_column($settings, 'id');

        $this->assertContains('gvn_checkout_thankyou_text_section', $ids);
        $this->assertContains('gvn_checkout_thankyou_success_title', $ids);
        $this->assertContains('gvn_checkout_thankyou_failed_message', $ids);
        $this->assertContains('gvn_checkout_thankyou_not_found_title', $ids);
        $this->assertContains('gvn_checkout_thankyou_payment_title', $ids);
        $this->assertContains('gvn_checkout_thankyou_shop_button_text', $ids);
    }

    public function test_settings_include_coupon_visibility_option(): void {
        $admin = GVN_Admin::get_instance();
        $method = new \ReflectionMethod($admin, 'get_settings');
        $method->setAccessible(true);

        $settings = $method->invoke($admin);
        $coupon_setting = null;

        foreach ($settings as $setting) {
            if (isset($setting['id']) && 'gvn_checkout_coupon_enabled' === $setting['id']) {
                $coupon_setting = $setting;
                break;
            }
        }

        $this->assertIsArray($coupon_setting);
        $this->assertSame('checkbox', $coupon_setting['type']);
        $this->assertSame('yes', $coupon_setting['default']);
        $this->assertStringContainsString('Tem um cupom de desconto?', $coupon_setting['desc']);
    }

    public function test_save_coupon_visibility_syncs_the_unified_settings_container(): void {
        global $wp_mock_options;

        $_GET['subtab'] = 'settings';
        $_POST['gvn_checkout_coupon_enabled'] = 'no';

        GVN_Admin::get_instance()->save_settings();

        $this->assertSame('no', $wp_mock_options['gvn_checkout_coupon_enabled']);
        $this->assertSame('no', SettingsRepository::get('coupon_enabled'));
        $this->assertSame('no', $wp_mock_options[SettingsRepository::OPTION_SETTINGS]['coupon_enabled']);
    }

    public function test_save_thankyou_text_syncs_the_unified_settings_container(): void {
        global $wp_mock_options;

        $wp_mock_options[Features::FLAG_NEW_SETTINGS_SCHEMA] = 'yes';
        $wp_mock_options[SettingsRepository::OPTION_SCHEMA_VERSION] = 1;
        $wp_mock_options[SettingsRepository::OPTION_SETTINGS] = [
            'header_text' => 'Header preservado',
            'thankyou_success_title' => 'Título anterior',
        ];
        $_GET['subtab'] = 'settings';
        $_POST['gvn_checkout_thankyou_success_title'] = 'Obrigado, {primeiro-nome}!';

        GVN_Admin::get_instance()->save_settings();

        $this->assertSame('Obrigado, {primeiro-nome}!', SettingsRepository::get('thankyou_success_title'));
        $this->assertSame('Header preservado', SettingsRepository::get('header_text'));
        $this->assertSame(
            'Obrigado, {primeiro-nome}!',
            $wp_mock_options[SettingsRepository::OPTION_SETTINGS]['thankyou_success_title']
        );
    }

    public function test_ajax_save_fields_denies_unauthorized_users(): void {
        global $wp_mock_user_caps;
        $wp_mock_user_caps = [];

        $_POST['nonce'] = 'mock_nonce';
        $_POST['fields'] = json_encode([['key' => 'billing_cpf', 'label' => 'CPF']]);

        $custom_fields = GVN_Custom_Fields::get_instance();

        ob_start();
        $custom_fields->ajax_save_fields();
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('Permissão negada', $data['data']['message']);
    }

    public function test_ajax_save_fields_validates_and_sanitizes_payload(): void {
        $_POST['nonce'] = 'mock_nonce';
        $_POST['fields'] = json_encode([
            [
                'key' => 'billing_cpf',
                'label' => 'CPF do Comprador',
                'type' => 'text',
                'required' => true,
                'width' => '50',
                'mask' => 'cpf',
                'enabled' => true,
            ]
        ]);

        $custom_fields = GVN_Custom_Fields::get_instance();

        ob_start();
        $custom_fields->ajax_save_fields();
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertTrue($data['success']);
        $this->assertCount(1, $data['data']['fields']);
        $this->assertEquals('billing_cpf', $data['data']['fields'][0]['key']);
        $this->assertEquals('CPF do Comprador', $data['data']['fields'][0]['label']);
        $this->assertTrue($data['data']['fields'][0]['required']);
    }

    public function test_ajax_save_fields_keeps_duplicate_keys_with_own_conditions(): void {
        $_POST['nonce'] = 'mock_nonce';
        $_POST['fields'] = json_encode([
            [
                'key' => 'billing_first_name',
                'label' => 'Nome do aluno',
                'type' => 'text',
                'required' => true,
                'width' => '100',
                'enabled' => true,
                'conditions' => [
                    'logic' => 'and',
                    'rules' => [
                        ['field' => 'gvn_para_quem', 'operator' => 'equals', 'value' => 'mim'],
                    ],
                ],
            ],
            [
                'key' => 'billing_first_name',
                'label' => 'Nome do comprador',
                'type' => 'text',
                'required' => true,
                'width' => '100',
                'enabled' => true,
                'conditions' => [
                    'logic' => 'and',
                    'rules' => [
                        ['field' => 'gvn_para_quem', 'operator' => 'equals', 'value' => 'outra'],
                    ],
                ],
            ],
        ]);

        $custom_fields = GVN_Custom_Fields::get_instance();

        ob_start();
        $custom_fields->ajax_save_fields();
        $output = ob_get_clean();

        $data = json_decode($output, true);
        $this->assertTrue($data['success']);
        $this->assertCount(2, $data['data']['fields']);
        $this->assertEquals('Nome do aluno', $data['data']['fields'][0]['label']);
        $this->assertEquals('Nome do comprador', $data['data']['fields'][1]['label']);
        $this->assertEquals('mim', $data['data']['fields'][0]['conditions']['rules'][0]['value']);
        $this->assertEquals('outra', $data['data']['fields'][1]['conditions']['rules'][0]['value']);

        // O registro no Woo acontece uma única vez por chave (a 1ª vence).
        $checkout_fields = $custom_fields->register_custom_fields_with_woo([
            'billing' => [], 'shipping' => [], 'account' => [], 'order' => [],
        ]);
        $this->assertArrayHasKey('billing_first_name', $checkout_fields['billing']);
    }

    public function test_add_plugin_links(): void {
        $admin = GVN_Admin::get_instance();
        $links = $admin->add_plugin_links(['<a href="#">Desativar</a>']);

        $this->assertCount(2, $links);
        $this->assertStringContainsString('page=wc-settings&tab=gvn_checkout', $links[0]);
        $this->assertStringContainsString('Configurações', $links[0]);
    }

    public function test_admin_css_file_has_valid_syntax_and_balanced_braces(): void {
        $css_path = GVN_CHECKOUT_PLUGIN_DIR . 'assets/css/gvn-admin-fields.css';
        $this->assertFileExists($css_path);

        $content = file_get_contents($css_path);
        $this->assertNotEmpty($content);

        // Remove comentários CSS
        $clean = preg_replace('!/\*.*?\*/!s', '', $content);

        $depth = 0;
        $max_depth = 0;
        $lines = explode("\n", $clean);
        $errors = [];

        foreach ($lines as $line_num => $line) {
            $len = strlen($line);
            for ($i = 0; $i < $len; $i++) {
                if ($line[$i] === '{') {
                    $depth++;
                    if ($depth > $max_depth) {
                        $max_depth = $depth;
                    }
                } elseif ($line[$i] === '}') {
                    $depth--;
                    if ($depth < 0) {
                        $errors[] = "Chave de fechamento prematura/órfã na linha " . ($line_num + 1);
                        $depth = 0;
                    }
                }
            }
        }

        if ($depth !== 0) {
            $errors[] = "Chaves não fechadas ao final do arquivo (profundidade restante: {$depth})";
        }

        $this->assertEmpty($errors, 'Erros de sintaxe/chaves no CSS do admin: ' . implode('; ', $errors));
        $this->assertStringNotContainsString('font-style: italic;}', preg_replace('/\s+/', '', $content), 'CSS contém fragmento de declaração órfã');
    }

    public function test_enqueue_admin_assets_supports_various_wc_settings_hook_formats(): void {
        global $wp_mock_enqueued_styles, $wp_mock_enqueued_scripts;
        $wp_mock_enqueued_styles = [];
        $wp_mock_enqueued_scripts = [];

        $_GET['page'] = 'wc-settings';
        $_GET['tab'] = 'gvn_checkout';

        $admin = GVN_Admin::get_instance();

        // Cenário onde o hook não é exatamente a string woocommerce_page_wc-settings, mas o usuário está na aba do plugin
        $admin->enqueue_admin_assets('settings_page_wc-settings');

        $this->assertArrayHasKey(
            'gvn-admin-fields-css',
            $wp_mock_enqueued_styles,
            'O estilo gvn-admin-fields-css deve ser enfileirado quando o usuário está na aba gvn_checkout das configurações do WooCommerce'
        );
    }

    public function test_custom_fields_validation_uses_only_after_checkout_validation_hook(): void {
        global $wp_mock_filters;

        $original_filters = $wp_mock_filters;
        $property = new \ReflectionProperty(GVN_Custom_Fields::class, 'instance');
        $property->setAccessible(true);
        $original_instance = $property->getValue();

        try {
            $wp_mock_filters = [];
            $property->setValue(null, null);
            $instance = GVN_Custom_Fields::get_instance();

            $this->assertArrayNotHasKey('woocommerce_checkout_process', $wp_mock_filters);
            $this->assertArrayHasKey('woocommerce_after_checkout_validation', $wp_mock_filters);

            $callbacks = $wp_mock_filters['woocommerce_after_checkout_validation'][10];
            $this->assertNotEmpty($callbacks);
            $this->assertSame([$instance, 'validate_custom_fields_after'], $callbacks[0]['function']);
        } finally {
            $property->setValue(null, $original_instance);
            $wp_mock_filters = $original_filters;
        }
    }
}
