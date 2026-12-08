<?php

namespace GVN\Checkout\Checkout;

use GVN\Checkout\Fields\FieldConditionEvaluator;
use GVN\Checkout\Settings\SettingsRepository;

/** Cart quantities belong to line items, not billing fields or order metadata. */
final class QuantityField {
    public function __construct() {
        add_action('woocommerce_checkout_update_order_review', [$this, 'update_review']);
        add_action('woocommerce_checkout_process', [$this, 'update_checkout']);
        add_filter('woocommerce_update_order_review_fragments', [$this, 'fragments']);
    }

    private static function items(): array {
        if (!function_exists('WC') || !WC()->cart) {
            return [];
        }
        return array_filter(WC()->cart->get_cart(), static function ($item) {
            return empty($item['gvn_order_bump']) && !empty($item['data']);
        });
    }

    private static function last_item_message(): string {
        return __('Mantenha pelo menos um curso no carrinho para continuar.', 'gvn-checkout');
    }

    public static function state_html(): string {
        $quantities = [];
        foreach (self::items() as $key => $item) {
            $quantities[$key] = $item['quantity'];
        }
        return '<div id="gvn-quantity-state" hidden data-quantities="' . esc_attr(wp_json_encode($quantities)) . '"'
            . ' data-last-item-message="' . esc_attr(self::last_item_message()) . '">'
            . '<input type="hidden" name="gvn_quantity_nonce" value="' . esc_attr(wp_create_nonce('gvn_quantity')) . '" /></div>';
    }

    public function fragments(array $fragments): array {
        $fragments['#gvn-quantity-state'] = self::state_html();
        return $fragments;
    }

    public static function render(array $field, string $id): void {
        $items = self::items();
        if (!$items) {
            return;
        }
        if ('yes' === SettingsRepository::get('single_product_checkout')) {
            echo '<p>' . esc_html__('A compra está limitada a uma unidade.', 'gvn-checkout') . '</p>';
            return;
        }
        $can_remove = count($items) > 1;
        foreach ($items as $key => $item) {
            $product = $item['data'];
            $input_id = $id . '-' . $key;
            $label = !empty($field['label']) ? $field['label'] : __('Quantidade de vagas', 'gvn-checkout');
            if ($can_remove) {
                $label .= ' — ' . $product->get_name();
            }
            $sold_individually = $product->is_sold_individually();
            $min = max(1, $product->get_min_purchase_quantity());
            $max = $sold_individually ? 1 : $product->get_max_purchase_quantity();
            ?>
            <div class="gvn-quantity-row">
                <label class="gvn-field__label" for="<?php echo esc_attr($input_id); ?>"><?php echo esc_html($label); ?></label>
                <input type="number" class="gvn-field__input gvn-quantity" id="<?php echo esc_attr($input_id); ?>"
                    name="gvn_quantity[<?php echo esc_attr($field['key']); ?>][<?php echo esc_attr($key); ?>]"
                    data-cart-key="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($item['quantity']); ?>"
                    data-minimum="<?php echo esc_attr($min); ?>" min="<?php echo esc_attr($can_remove ? 0 : $min); ?>" step="1"
                    aria-describedby="<?php echo esc_attr($input_id . '-message'); ?>"
                    <?php if ($max >= 0) : ?>max="<?php echo esc_attr($max); ?>"<?php endif; ?>
                    <?php if ($sold_individually) : ?>data-sold-individually <?php echo $can_remove ? '' : 'readonly'; ?><?php endif; ?> required />
                <small id="<?php echo esc_attr($input_id . '-message'); ?>" role="status"></small>
            </div>
            <?php
        }
    }

    public function update_review($post_data): void {
        $data = [];
        if (is_string($post_data)) {
            parse_str($post_data, $data);
        }
        $this->update($data);
    }

    public function update_checkout(): void {
        // WooCommerce also checks its own checkout nonce before this hook.
        $this->update(wp_unslash($_POST));
    }

    private function update(array $data): void {
        if (empty($data['gvn_quantity']) || !is_array($data['gvn_quantity'])) {
            return;
        }
        if (!isset($data['gvn_quantity_nonce']) || !is_string($data['gvn_quantity_nonce']) || !wp_verify_nonce($data['gvn_quantity_nonce'], 'gvn_quantity')) {
            wc_add_notice(__('Não foi possível atualizar as vagas. Recarregue a página e tente novamente.', 'gvn-checkout'), 'error');
            return;
        }
        if ('yes' === SettingsRepository::get('single_product_checkout') || !self::items()) {
            return;
        }

        $changed = false;
        foreach (\GVN_Custom_Fields::get_enabled_fields() as $field) {
            if ('quantity' !== $field['type'] || !FieldConditionEvaluator::is_field_visible($field, $data)) {
                continue;
            }
            $quantities = $data['gvn_quantity'][$field['key']] ?? [];
            if (!is_array($quantities)) {
                wc_add_notice(__('Informe uma quantidade inteira de vagas, a partir de 1.', 'gvn-checkout'), 'error');
                continue;
            }
            // Only existing, non-bump lines and enabled, visible editor fields are writable.
            foreach (self::items() as $key => $item) {
                if (!array_key_exists($key, $quantities)) {
                    continue;
                }
                $raw = $quantities[$key];
                $quantity = is_scalar($raw) ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : false;
                $product = $item['data'];
                if (0 === $quantity) {
                    if (count(self::items()) <= 1) {
                        wc_add_notice(self::last_item_message(), 'error');
                    } elseif (apply_filters('woocommerce_update_cart_validation', true, $key, $item, $quantity) && WC()->cart->remove_cart_item($key)) {
                        $changed = true;
                    } else {
                        wc_add_notice(sprintf(__('Não foi possível alterar a quantidade de "%s".', 'gvn-checkout'), $product->get_name()), 'error');
                    }
                    continue;
                }
                $max = $product->is_sold_individually() ? 1 : $product->get_max_purchase_quantity();
                if (false === $quantity || $quantity < $product->get_min_purchase_quantity() || ($max >= 0 && $quantity > $max)) {
                    wc_add_notice(sprintf(__('Informe uma quantidade válida de vagas para "%s", respeitando o limite disponível.', 'gvn-checkout'), $product->get_name()), 'error');
                    continue;
                }
                if ((int) $item['quantity'] === $quantity) {
                    continue;
                }
                $stock_quantities = WC()->cart->get_cart_item_quantities();
                $stock_id = $product->get_stock_managed_by_id();
                $stock_quantity = ($stock_quantities[$stock_id] ?? 0) - $item['quantity'] + $quantity;
                if (!$product->is_in_stock() || !$product->has_enough_stock($stock_quantity)) {
                    wc_add_notice(sprintf(__('Não há vagas suficientes disponíveis para "%s".', 'gvn-checkout'), $product->get_name()), 'error');
                    continue;
                }
                if (!apply_filters('woocommerce_update_cart_validation', true, $key, $item, $quantity)) {
                    wc_add_notice(sprintf(__('Não foi possível alterar a quantidade de "%s".', 'gvn-checkout'), $product->get_name()), 'error');
                    continue;
                }
                WC()->cart->set_quantity($key, $quantity, false);
                $changed = true;
            }
        }
        if ($changed) {
            WC()->cart->calculate_totals();
        }
    }
}
