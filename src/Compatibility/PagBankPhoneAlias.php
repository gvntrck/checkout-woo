<?php

namespace GVN\Checkout\Compatibility;

/**
 * Compatibiliza telefone e tipo de pessoa do GVN com o contrato do PagBank.
 */
final class PagBankPhoneAlias {

    public static function register(): void {
        add_action('woocommerce_after_checkout_billing_form', [__CLASS__, 'render_hidden_field']);
        add_filter('woocommerce_checkout_posted_data', [__CLASS__, 'sync_posted_data']);
    }

    /**
     * Renderiza o alias somente quando não existe um campo Celular configurado no GVN.
     *
     * @param object|null $checkout Checkout do WooCommerce.
     */
    public static function render_hidden_field($checkout = null): void {
        global $post;

        $is_gvn_checkout = is_object($post) && isset($post->post_content) && has_shortcode($post->post_content, 'gvn-checkout');
        if (!$is_gvn_checkout || !defined('PAGBANK_WOOCOMMERCE_VERSION') || self::has_configured_cellphone()) {
            return;
        }

        $cellphone = '';
        $phone = '';
        if (is_object($checkout) && method_exists($checkout, 'get_value')) {
            $cellphone = trim((string) $checkout->get_value('billing_cellphone'));
            $phone = trim((string) $checkout->get_value('billing_phone'));
        }
        $value = '' !== $cellphone ? $cellphone : $phone;

        echo '<input type="hidden" id="billing_cellphone" name="billing_cellphone" value="' . esc_attr($value) . '" data-gvn-pagbank-phone-alias="1" />';
    }

    /**
     * Garante o alias no servidor antes da validação do WooCommerce e do PagBank.
     *
     * @param mixed $data Dados enviados pelo checkout.
     * @return mixed
     */
    public static function sync_posted_data($data) {
        if (!is_array($data)) {
            return $data;
        }

        $payment_method = isset($data['payment_method']) && is_scalar($data['payment_method'])
            ? sanitize_key($data['payment_method'])
            : '';
        if (0 !== strpos($payment_method, 'pagbank_')) {
            return $data;
        }

        $person_type = isset($data['billing_persontype']) && is_scalar($data['billing_persontype'])
            ? (string) $data['billing_persontype']
            : '';
        if ('pf' === $person_type) {
            $data['billing_persontype'] = '1';
        } elseif ('pj' === $person_type) {
            $data['billing_persontype'] = '2';
        }

        $cellphone = isset($data['billing_cellphone']) && is_scalar($data['billing_cellphone'])
            ? trim((string) $data['billing_cellphone'])
            : '';
        if ('' !== $cellphone) {
            return $data;
        }

        $phone = isset($data['billing_phone']) && is_scalar($data['billing_phone'])
            ? trim((string) $data['billing_phone'])
            : '';
        if ('' !== $phone) {
            $data['billing_cellphone'] = $phone;
        }

        return $data;
    }

    private static function has_configured_cellphone(): bool {
        if (!class_exists('GVN_Custom_Fields')) {
            return false;
        }

        foreach (\GVN_Custom_Fields::get_enabled_fields() as $field) {
            if (isset($field['key']) && 'billing_cellphone' === $field['key']) {
                return true;
            }
        }

        return false;
    }
}
