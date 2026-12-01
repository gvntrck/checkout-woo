<?php

namespace GVN\Checkout\Tests\Unit;

use GVN_Custom_Fields;
use GVN\Checkout\Fields\FieldSanitizer;
use GVN\Checkout\Fields\FieldValidator;
use PHPUnit\Framework\TestCase;

class RadioFieldTest extends TestCase {
    protected function setUp(): void {
        $GLOBALS['wp_mock_options'] = [];
        $GLOBALS['wp_mock_actions'] = [];
        $GLOBALS['wp_mock_filters'] = [];
        $GLOBALS['wp_mock_user_caps'] = ['manage_woocommerce' => true];
        $GLOBALS['mock_woocommerce_instance'] = null;
        $_POST = [];
    }

    protected function tearDown(): void {
        $_POST = [];
    }

    public function test_radio_saves_registers_and_renders_in_both_layouts(): void {
        $_POST['fields'] = addslashes(json_encode([[
            'key' => 'course_choice', 'label' => 'Curso', 'type' => 'radio',
            'enabled' => true, 'required' => true, 'options' => "0|Primeiro\n1|Segundo", 'default_option' => '0',
        ]]));
        ob_start();
        GVN_Custom_Fields::get_instance()->ajax_save_fields();
        $response = json_decode(ob_get_clean(), true);
        $this->assertTrue($response['success']);
        $this->assertSame('radio', $response['data']['fields'][0]['type']);
        $registered = GVN_Custom_Fields::get_instance()->register_custom_fields_with_woo([]);
        $this->assertSame('radio', $registered['billing']['course_choice']['type']);
        $this->assertSame('0', $registered['billing']['course_choice']['default']);
        $this->assertCount(2, $registered['billing']['course_choice']['options']);

        foreach (['templates/checkout-template.php', 'templates/checkout/layout-split.php'] as $template) {
            $checkout = WC()->checkout();
            ob_start();
            include GVN_CHECKOUT_PLUGIN_DIR . $template;
            $html = ob_get_clean();
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $xpath = new \DOMXPath($dom);
            $this->assertSame(2, $xpath->query('//input[@type="radio" and @name="course_choice" and @required]')->length);
            $this->assertSame(1, $xpath->query('//input[@name="course_choice" and @value="0" and @checked]')->length);
            $this->assertSame(1, $xpath->query('//input[@id="course_choice"]')->length);
            $this->assertSame(1, $xpath->query('//input[@id="course_choice-radio-1"]')->length);
        }
    }

    public function test_select_and_radio_use_default_only_when_saved_value_is_not_a_choice(): void {
        foreach (['select', 'radio'] as $type) {
            $_POST['fields'] = addslashes(json_encode([[
                'key' => 'billing_persontype', 'label' => 'Tipo de Pessoa', 'type' => $type,
                'enabled' => true, 'options' => "0|Outro\n1|Pessoa Física\n2|Pessoa Jurídica",
                'default_option' => '1',
            ]]));
            ob_start();
            GVN_Custom_Fields::get_instance()->ajax_save_fields();
            ob_end_clean();

            foreach (['templates/checkout-template.php', 'templates/checkout/layout-split.php'] as $template) {
                foreach (['' => '1', 'pf' => '1', 'invalido' => '1', '0' => '0', '1' => '1', '2' => '2'] as $saved => $expected) {
                    $checkout = new class($saved) extends \Mock_WC_Checkout {
                        private $saved;
                        public function __construct($saved) { $this->saved = (string) $saved; }
                        public function get_value($key) { return 'billing_persontype' === $key ? $this->saved : ''; }
                    };
                    ob_start();
                    include GVN_CHECKOUT_PLUGIN_DIR . $template;
                    $html = ob_get_clean();
                    $dom = new \DOMDocument();
                    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
                    $xpath = new \DOMXPath($dom);
                    $query = 'select' === $type
                        ? '//select[@name="billing_persontype"]/option[@selected]'
                        : '//input[@name="billing_persontype" and @checked]';
                    $selected = $xpath->query($query);
                    $this->assertSame(1, $selected->length, "$template ($type): $saved");
                    $this->assertSame($expected, $selected->item(0)->getAttribute('value'));
                }
            }
        }
    }

    public function test_radio_accepts_only_configured_choices_and_enforces_required(): void {
        $field = ['key' => 'course_choice', 'label' => 'Curso', 'type' => 'radio', 'enabled' => true, 'required' => true, 'options' => "0|Primeiro\n1|Segundo"];
        $this->assertSame('0', FieldSanitizer::sanitize('radio', '0', $field));
        $this->assertSame('', FieldSanitizer::sanitize('radio', 'invalid', $field));
        $this->assertSame('', FieldSanitizer::sanitize('radio', ['0'], $field));
        $this->assertSame([], FieldValidator::validate([$field], ['course_choice' => '0']));
        $this->assertArrayHasKey('course_choice', FieldValidator::validate([$field], []));
        $this->assertArrayHasKey('course_choice', FieldValidator::validate([$field], ['course_choice' => 'invalid']));
    }
}
