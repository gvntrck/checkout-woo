<?php

namespace GVN\Checkout\Tests\Unit;

use GVN_Checkout;
use GVN\Checkout\Settings\SettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * Testes unitários para a Fase F11: Assets, enfileiramento contextual e sanitização de CSS inline.
 */
class AssetsTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        global $wp_mock_options, $wp_mock_enqueued_styles, $wp_mock_enqueued_scripts, $wp_mock_inline_styles, $post;
        $wp_mock_options = [];
        $wp_mock_enqueued_styles = [];
        $wp_mock_enqueued_scripts = [];
        $wp_mock_inline_styles = [];
        $post = null;
        SettingsRepository::flush_cache();
    }

    public function test_navigation_style_is_opt_in_and_uses_accessible_text_colors(): void {
        global $post, $wp_mock_inline_styles;
        $post = (object) ['post_content' => '[gvn-checkout]'];
        $checkout = GVN_Checkout::get_instance();
        $inline_colors = new \ReflectionMethod(GVN_Checkout::class, 'enqueue_inline_colors');
        $inline_colors->setAccessible(true);
        $this->assertNotContains('gvn-navigation-plugin', $checkout->add_body_classes([]));
        $inline_colors->invoke($checkout);
        $this->assertStringNotContainsString('--gvn-navigation-text:', implode("\n", $wp_mock_inline_styles['gvn-checkout-css']));

        SettingsRepository::update('navigation_button_style', 'plugin');
        $this->assertContains('gvn-navigation-plugin', $checkout->add_body_classes([]));
        foreach (['#ff8a22' => '#000000', '#000' => '#ffffff', '#ffffff' => '#000000', '#0066d4' => '#ffffff'] as $background => $foreground) {
            SettingsRepository::update('button_color', $background);
            $wp_mock_inline_styles = [];
            $inline_colors->invoke($checkout);
            $this->assertStringContainsString('--gvn-navigation-text: ' . $foreground, implode("\n", $wp_mock_inline_styles['gvn-checkout-css']));
        }

        $post->post_content = '';
        $this->assertNotContains('gvn-navigation-plugin', $checkout->add_body_classes([]));
    }

    public function test_isolated_width_is_opt_in_and_only_marks_checkout_pages(): void {
        global $post;
        $post = (object) ['post_content' => '[gvn-checkout]'];
        $checkout = GVN_Checkout::get_instance();

        $this->assertNotContains('gvn-checkout-isolated', $checkout->add_body_classes([]));
        SettingsRepository::update('isolated_checkout_enabled', 'yes');
        SettingsRepository::update('isolated_checkout_container', 'article');
        $classes = $checkout->add_body_classes([]);
        $this->assertContains('gvn-checkout-isolated', $classes);
        $this->assertContains('gvn-checkout-expand-article', $classes);

        SettingsRepository::update('isolated_checkout_container', 'content');
        $this->assertContains('gvn-checkout-expand-content', $checkout->add_body_classes([]));
        SettingsRepository::update('isolated_checkout_container', 'invalid');
        $this->assertNotContains('gvn-checkout-expand-article', $checkout->add_body_classes([]));
        $this->assertNotContains('gvn-checkout-expand-content', $checkout->add_body_classes([]));

        $post->post_content = '<p>Página sem checkout</p>';
        $this->assertNotContains('gvn-checkout-isolated', $checkout->add_body_classes([]));
    }

    public function test_isolated_width_excludes_every_legacy_breakout_selector(): void {
        $css = file_get_contents(GVN_CHECKOUT_PLUGIN_DIR . 'assets/css/gvn-checkout.css');
        $css = preg_replace('!/\*.*?\*/!s', '', $css);
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);

        foreach (array_slice($rules, 0, 2) as $rule) {
            foreach (explode(",\n", trim($rule[1])) as $selector) {
                $this->assertStringContainsString(':not(.gvn-checkout-isolated)', $selector);
            }
        }
        $this->assertStringContainsString('body.gvn-checkout-isolated .gvn-checkout', $css);
        $this->assertStringContainsString('body.gvn-checkout-isolated #gvn-checkout', $css);
        $this->assertMatchesRegularExpression('/body\.gvn-checkout-isolated[^{}]+\{[^{}]*max-width:\s*1240px\s*!important;/', $css);
        $this->assertMatchesRegularExpression('/body\.gvn-checkout-isolated[^{}]+\{[^{}]*box-sizing:\s*border-box;/', $css);
        $this->assertStringContainsString('body.gvn-checkout-isolated.gvn-checkout-expand-article article:has(', $css);
        $this->assertStringContainsString('body.gvn-checkout-isolated.gvn-checkout-expand-content .wp-block-post-content:has(', $css);
    }

    public function test_enqueue_assets_does_not_enqueue_on_generic_pages(): void {
        global $post, $wp_mock_enqueued_styles;

        $post = new class {
            public $post_content = '<p>Página comum sem shortcode</p>';
        };

        $checkout = GVN_Checkout::get_instance();
        $checkout->enqueue_assets();

        $this->assertArrayNotHasKey('gvn-checkout-css', $wp_mock_enqueued_styles);
    }

    public function test_enqueue_assets_enqueues_on_checkout_page_with_sanitized_colors(): void {
        global $post, $wp_mock_enqueued_styles, $wp_mock_enqueued_scripts, $wp_mock_inline_styles;

        $post = (object) [
            'post_content' => '[gvn-checkout]',
        ];

        // Configura uma cor válida e uma cor com tentativa de injeção maliciosa de CSS
        update_option('gvn_checkout_primary_color', '#123456');
        update_option('gvn_checkout_button_color', '#ff0000; background: url(https://evil.com/xss);');

        $checkout = GVN_Checkout::get_instance();
        $checkout->enqueue_assets();

        // 1. Assets enfileirados
        $this->assertArrayHasKey('gvn-checkout-css', $wp_mock_enqueued_styles);
        $this->assertArrayHasKey('gvn-checkout-js', $wp_mock_enqueued_scripts);

        // 2. CSS inline sanitizado
        $this->assertArrayHasKey('gvn-checkout-css', $wp_mock_inline_styles);
        $inline_css = implode("\n", $wp_mock_inline_styles['gvn-checkout-css']);

        $this->assertStringContainsString('--gvn-primary: #123456;', $inline_css);
        // Cor maliciosa deve ser rejeitada e cair no default seguro (#ff8a22)
        $this->assertStringNotContainsString('evil.com', $inline_css);
        $this->assertStringContainsString('--gvn-button: #ff8a22;', $inline_css);
    }

    public function test_enqueue_assets_applies_typography_preset_and_override(): void {
        global $post, $wp_mock_inline_styles;

        $post = (object) [ 'post_content' => '[gvn-checkout]' ];
        update_option('gvn_checkout_typography_preset', 'compact');
        update_option('gvn_checkout_font_size_label', '13.5');
        update_option('gvn_checkout_summary_offset', '80');

        GVN_Checkout::get_instance()->enqueue_assets();

        $inline_css = implode("\n", $wp_mock_inline_styles['gvn-checkout-css']);
        $this->assertStringContainsString('--gvn-font-scale: 0.875;', $inline_css);
        $this->assertStringContainsString('font-size: 13.5px !important;', $inline_css);
        $this->assertStringContainsString('--gvn-summary-offset: 80px;', $inline_css);
    }
}
