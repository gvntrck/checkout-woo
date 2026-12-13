<?php

namespace GVN\Checkout\Compatibility;

/**
 * Compatibiliza telefone e tipo de pessoa do GVN com o contrato do PagBank.
 *
 * O tipo de pessoa ('pf'/'pj' no seletor do GVN) é normalizado para o valor
 * interop ('1'/'2') em TODOS os gateways: o LegacyCheckoutFields do PagBank
 * valida e limpa os documentos (CPF/CNPJ/Razão Social) em qualquer checkout,
 * independentemente do método escolhido — e apaga CNPJ/Razão Social quando o
 * tipo não é '2'. Por isso a normalização roda com prioridade 5, antes do
 * callback de limpeza do PagBank (prioridade 10), que então preserva os
 * documentos corretos. O alias de celular permanece específico da API PagBank.
 */
final class PagBankPhoneAlias {

    /** Prioridade no filtro `woocommerce_checkout_posted_data`: antes da limpeza de documentos do PagBank (10). */
    const POSTED_DATA_PRIORITY = 5;

    public static function register(): void {
        add_action('woocommerce_after_checkout_billing_form', [__CLASS__, 'render_hidden_field']);
        add_filter('woocommerce_checkout_posted_data', [__CLASS__, 'sync_posted_data'], self::POSTED_DATA_PRIORITY);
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
     * Normaliza o tipo de pessoa e garante o alias de celular antes da
     * validação do WooCommerce e do PagBank.
     *
     * A normalização 'pf'→'1' / 'pj'→'2' acontece para qualquer método de
     * pagamento: o validador de documentos do PagBank roda em todo checkout e
     * precisa do valor interop, senão apaga CNPJ/Razão Social de pedidos PJ
     * ("CNPJ é um campo obrigatório") e exige CPF de pedidos PJ em outros
     * gateways. O alias de celular segue restrito aos métodos pagbank_*.
     *
     * @param mixed $data Dados enviados pelo checkout.
     * @return mixed
     */
    public static function sync_posted_data($data) {
        if (!is_array($data)) {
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

        $payment_method = isset($data['payment_method']) && is_scalar($data['payment_method'])
            ? sanitize_key($data['payment_method'])
            : '';
        if (0 !== strpos($payment_method, 'pagbank_')) {
            return $data;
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
