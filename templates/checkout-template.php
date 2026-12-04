<?php
/**
 * Template do checkout personalizado GVN.
 *
 * @package GVN_Checkout
 * @version 1.13.41
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$checkout = isset( $checkout ) ? $checkout : ( ( function_exists( 'WC' ) && WC()->checkout() ) ? WC()->checkout() : null );

$header_enabled    = 'yes' === ( class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'header_enabled', 'yes' ) : get_option( 'gvn_checkout_header_enabled', 'yes' ) );
$header_text       = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'header_text', 'EFEAD - Conectando Saberes' ) : get_option( 'gvn_checkout_header_text', 'EFEAD - Conectando Saberes' );
$header_badge_text = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'header_badge_text', 'COMPRA SEGURA' ) : get_option( 'gvn_checkout_header_badge_text', 'COMPRA SEGURA' );
$title_text        = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'title_text', 'Finalize sua inscrição' ) : get_option( 'gvn_checkout_title_text', 'Finalize sua inscrição' );
$subtitle_text     = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'subtitle_text', 'Acesso imediato após confirmação do pagamento' ) : get_option( 'gvn_checkout_subtitle_text', 'Acesso imediato após confirmação do pagamento' );
$button_text       = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'button_text', 'Finalizar pedido' ) : get_option( 'gvn_checkout_button_text', 'Finalizar pedido' );
$privacy_policy_text = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'privacy_policy_text', 'Os seus dados pessoais serão utilizados para processar a sua compra, apoiar a sua experiência em todo este site e para outros fins descritos na nossa' ) : get_option( 'gvn_checkout_privacy_policy_text', 'Os seus dados pessoais serão utilizados para processar a sua compra, apoiar a sua experiência em todo este site e para outros fins descritos na nossa' );
$coupon_enabled    = 'yes' === ( class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'coupon_enabled', 'yes' ) : get_option( 'gvn_checkout_coupon_enabled', 'yes' ) );
$bump_enabled      = 'yes' === ( class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'order_bump_enabled', 'no' ) : get_option( 'gvn_checkout_order_bump_enabled', 'no' ) ) && 'yes' !== \GVN\Checkout\Settings\SettingsRepository::get( 'single_product_checkout' );
$bump_product_id   = absint( class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'order_bump_product_id', 0 ) : get_option( 'gvn_checkout_order_bump_product_id', 0 ) );
$bump_title        = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'order_bump_title', 'Oferta Exclusiva' ) : get_option( 'gvn_checkout_order_bump_title', 'Oferta Exclusiva' );
$bump_description  = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'order_bump_description', '' ) : get_option( 'gvn_checkout_order_bump_description', '' );
$bump_cta_text     = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'order_bump_cta_text', 'Sim! Quero adicionar ao meu pedido' ) : get_option( 'gvn_checkout_order_bump_cta_text', 'Sim! Quero adicionar ao meu pedido' );
$bump_price        = class_exists( 'GVN\Checkout\Settings\SettingsRepository' ) ? \GVN\Checkout\Settings\SettingsRepository::get( 'order_bump_price', '' ) : get_option( 'gvn_checkout_order_bump_price', '' );
$bump_product      = $bump_enabled && $bump_product_id && function_exists( 'wc_get_product' ) ? wc_get_product( $bump_product_id ) : null;

$available_gateways = ( function_exists( 'WC' ) && WC()->payment_gateways() ) ? WC()->payment_gateways()->get_available_payment_gateways() : array();
$cart               = ( function_exists( 'WC' ) ) ? WC()->cart : null;
$edit_cart_enabled  = 'yes' === \GVN\Checkout\Settings\SettingsRepository::get( 'edit_cart_enabled', 'no' );
$cart_url           = $edit_cart_enabled && function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';

if ( false === strpos( $privacy_policy_text, 'gvn-privacy__link' ) && function_exists( 'get_privacy_policy_url' ) && get_privacy_policy_url() ) {
    $privacy_policy_text = rtrim( $privacy_policy_text ) . ' <a href="' . esc_url( get_privacy_policy_url() ) . '" class="gvn-privacy__link" target="_blank">' . esc_html__( 'política de privacidade', 'gvn-checkout' ) . '</a>.';
}

if ( class_exists( 'GVN\Checkout\Checkout\TextPlaceholderResolver' ) ) {
    $header_text       = \GVN\Checkout\Checkout\TextPlaceholderResolver::resolve( (string) $header_text, $cart );
    $header_badge_text = \GVN\Checkout\Checkout\TextPlaceholderResolver::resolve( (string) $header_badge_text, $cart );
    $title_text        = \GVN\Checkout\Checkout\TextPlaceholderResolver::resolve( (string) $title_text, $cart );
    $subtitle_text     = \GVN\Checkout\Checkout\TextPlaceholderResolver::resolve( (string) $subtitle_text, $cart );
    $button_text       = \GVN\Checkout\Checkout\TextPlaceholderResolver::resolve( (string) $button_text, $cart );
    $bump_title        = \GVN\Checkout\Checkout\TextPlaceholderResolver::resolve( (string) $bump_title, $cart );
    $bump_description  = \GVN\Checkout\Checkout\TextPlaceholderResolver::resolve( (string) $bump_description, $cart );
    $bump_cta_text     = \GVN\Checkout\Checkout\TextPlaceholderResolver::resolve( (string) $bump_cta_text, $cart );
}

$bump_in_cart = false;
if ( $bump_product && $cart ) {
    foreach ( $cart->get_cart() as $cart_item ) {
        if ( isset( $cart_item['product_id'] ) && (int) $cart_item['product_id'] === (int) $bump_product_id && ! empty( $cart_item['gvn_order_bump'] ) ) {
            $bump_in_cart = true;
            break;
        }
    }
}
?>

<div class="gvn-checkout" id="gvn-checkout">

    <?php if ( $header_enabled ) : ?>
    <!-- Header -->
    <header class="gvn-header">
        <div class="gvn-header__text">
            <?php echo esc_html( $header_text ); ?>
        </div>
        <div class="gvn-header__badge">
            <svg class="gvn-header__badge-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
            </svg>
            <?php echo esc_html( $header_badge_text ); ?>
        </div>
    </header>
    <?php endif; ?>

    <!-- Título -->
    <?php if ( ! empty( trim( (string) $title_text ) ) || ! empty( trim( (string) $subtitle_text ) ) ) : ?>
        <div class="gvn-title">
            <?php if ( ! empty( trim( (string) $title_text ) ) ) : ?>
                <h1 class="gvn-title__heading">
                    <span class="gvn-title__dot">&bull;</span> <?php echo esc_html( $title_text ); ?>
                </h1>
            <?php endif; ?>
            <?php if ( ! empty( trim( (string) $subtitle_text ) ) ) : ?>
                <p class="gvn-title__sub"><?php echo esc_html( $subtitle_text ); ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php do_action( 'woocommerce_before_checkout_form', $checkout ); ?>

    <!-- Form de Checkout do WooCommerce -->
    <form name="checkout" method="post" class="checkout woocommerce-checkout gvn-form" action="<?php echo esc_url( function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '' ); ?>" enctype="multipart/form-data">
        <input type="hidden" name="gvn_payment_dirty" value="0" />
        <?php echo \GVN\Checkout\Checkout\QuantityField::state_html(); ?>

        <div class="gvn-grid">

            <!-- Bloco 1: Dados do Usuário (Coluna Esquerda Topo) -->
            <div class="gvn-col-main-details">
                <?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

                <div class="gvn-card" id="customer_details">
                    <div class="gvn-card__header"><?php esc_html_e( 'SEUS DADOS', 'gvn-checkout' ); ?></div>
                    <div class="gvn-card__body">
                        <?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); ?>

                    <?php $gvn_fields = class_exists( 'GVN_Custom_Fields' ) ? GVN_Custom_Fields::get_enabled_fields() : array(); ?>
                    <?php $gvn_steps = class_exists( 'GVN_Custom_Fields' ) ? GVN_Custom_Fields::get_steps() : array(); ?>
                    <div class="gvn-fields-dynamic">
                        <?php if ( count( $gvn_steps ) > 1 ) : ?>
                            <div class="gvn-checkout-steps" data-gvn-steps="<?php echo esc_attr( wp_json_encode( $gvn_steps ) ); ?>" data-back="<?php esc_attr_e( 'Voltar', 'gvn-checkout' ); ?>" data-next="<?php esc_attr_e( 'Avançar', 'gvn-checkout' ); ?>" data-finish="<?php esc_attr_e( 'Ir para pagamento', 'gvn-checkout' ); ?>" data-step-label="<?php esc_attr_e( 'Etapa', 'gvn-checkout' ); ?>" data-of="<?php esc_attr_e( 'de', 'gvn-checkout' ); ?>"></div>
                        <?php endif; ?>
                            <?php
                            // Contador por chave: ocorrências duplicadas da mesma key ganham
                            // id único (name permanece igual). A 1ª mantém o id original.
                            $gvn_key_counts = array();
                            $gvn_groups = class_exists( 'GVN_Custom_Fields' ) ? GVN_Custom_Fields::get_groups() : array();
                            $gvn_open_group = '';
                            ?>
                                    <?php foreach ( $gvn_fields as $gvn_field ) :
                                        echo GVN_Custom_Fields::group_boundary_html( $gvn_field, $gvn_groups, $gvn_open_group ); // HTML escapado pelo helper.
                                        $f_key         = esc_attr( $gvn_field['key'] );
                                        if ( ! isset( $gvn_key_counts[ $gvn_field['key'] ] ) ) {
                                            $gvn_key_counts[ $gvn_field['key'] ] = 0;
                                        }
                                        $gvn_key_counts[ $gvn_field['key'] ]++;
                                        $f_id            = 1 === $gvn_key_counts[ $gvn_field['key'] ] ? $f_key : $f_key . '--' . $gvn_key_counts[ $gvn_field['key'] ];
                                        $f_id_attr       = esc_attr( $f_id );
                                        $f_label       = esc_html( apply_filters( 'gvn_checkout_field_label', $gvn_field['label'], $gvn_field['key'] ) );
                                        $f_type        = $gvn_field['type'];
                                        $f_required    = ! empty( $gvn_field['required'] );
                                        $f_placeholder = esc_attr( $gvn_field['placeholder'] );
                                        $f_width       = $gvn_field['width'];
                                        $f_mask        = ! empty( $gvn_field['mask'] ) ? $gvn_field['mask'] : '';
                                        $f_raw_value   = ( $checkout && method_exists( $checkout, 'get_value' ) ) ? $checkout->get_value( $gvn_field['key'] ) : '';
                                        $f_value       = esc_attr( $f_raw_value );
                                        $width_class   = 'gvn-field--w' . $f_width;
                                        $f_conditions  = isset( $gvn_field['conditions'] ) ? $gvn_field['conditions'] : array( 'logic' => 'and', 'rules' => array() );
                                        $has_conditions = class_exists( 'GVN_Custom_Fields' ) ? GVN_Custom_Fields::has_conditions( $gvn_field ) : false;
                                        $f_orig_required = $f_required;
                                    ?>
                                <div class="gvn-field <?php echo esc_attr( $width_class ); ?><?php echo $has_conditions ? ' gvn-field--conditional' : ''; ?>" data-gvn-step="<?php echo esc_attr( isset( $gvn_field['step_id'] ) ? $gvn_field['step_id'] : 'dados-pessoais' ); ?>" data-field-key="<?php echo $f_key; ?>" data-mask="<?php echo esc_attr( $f_mask ); ?>"<?php if ( $has_conditions ) : ?> data-conditions="<?php echo esc_attr( wp_json_encode( $f_conditions ) ); ?>" data-required="<?php echo $f_orig_required ? '1' : '0'; ?>"<?php endif; ?>>
                                        <?php if ( 'html' === $f_type ) : ?>
                                            <div class="gvn-field__html"><?php echo wp_kses_post( isset( $gvn_field['html_content'] ) ? $gvn_field['html_content'] : '' ); ?></div>
                                        <?php elseif ( 'quantity' === $f_type ) : ?>
                                            <?php \GVN\Checkout\Checkout\QuantityField::render( $gvn_field, $f_id ); ?>
                                        <?php else : ?>
                                        <label class="gvn-field__label<?php echo 'checkbox' === $f_type ? ' gvn-field__label--checkbox' : ''; ?>" for="<?php echo $f_id_attr; ?>">
                                            <?php if ( 'checkbox' === $f_type ) : ?><input type="checkbox" class="gvn-field__input gvn-field__checkbox" name="<?php echo $f_key; ?>" id="<?php echo $f_id_attr; ?>" value="1" <?php checked( $f_raw_value, '1' ); ?> <?php echo $f_required ? 'required' : ''; ?> /><?php endif; ?>
                                            <?php echo $f_label; ?>
                                            <?php if ( $f_required ) : ?><span class="gvn-field__required">*</span><?php endif; ?>
                                            <?php if ( ! $f_required && 'order_comments' === $f_key ) : ?><span class="gvn-field__optional">(<?php esc_html_e( 'opcional', 'gvn-checkout' ); ?>)</span><?php endif; ?>
                                        </label>
                                        <?php if ( 'checkbox' === $f_type ) : ?>
                                        <?php elseif ( 'textarea' === $f_type ) : ?>
                                            <textarea class="gvn-field__input gvn-field__textarea" name="<?php echo $f_key; ?>" id="<?php echo $f_id_attr; ?>" rows="3" placeholder="<?php echo $f_placeholder; ?>" <?php echo $f_required ? 'required' : ''; ?>><?php echo esc_textarea( $f_raw_value ); ?></textarea>
                                        <?php elseif ( in_array( $f_type, array( 'select', 'radio' ), true ) ) :
                                            $f_options_raw  = isset( $gvn_field['options'] ) ? $gvn_field['options'] : '';
                                            $f_options      = class_exists( 'GVN_Custom_Fields' ) ? GVN_Custom_Fields::parse_select_options( $f_options_raw ) : array();
                                            $f_default_opt  = isset( $gvn_field['default_option'] ) ? $gvn_field['default_option'] : '';
                                            if ( '' !== $f_default_opt && ! isset( $f_options[ $f_default_opt ] ) ) {
                                                $f_default_opt = '';
                                            }
                                            $f_select_value = ( ( is_string( $f_raw_value ) || is_int( $f_raw_value ) ) && '' !== $f_raw_value && isset( $f_options[ $f_raw_value ] ) ) ? $f_raw_value : $f_default_opt;
                                        ?>
                                            <?php if ( 'radio' === $f_type ) : ?>
                                                <div class="gvn-field__radios" role="radiogroup" aria-label="<?php echo esc_attr( $gvn_field['label'] ); ?>" aria-required="<?php echo $f_required ? 'true' : 'false'; ?>">
                                                    <?php $radio_index = 0; foreach ( $f_options as $opt_value => $opt_label ) :
                                                        $radio_id = 0 === $radio_index ? $f_id : $f_id . '-radio-' . $radio_index;
                                                        $radio_index++;
                                                    ?>
                                                        <label class="gvn-field__radio-option" for="<?php echo esc_attr( $radio_id ); ?>">
                                                            <input type="radio" class="gvn-field__radio" name="<?php echo $f_key; ?>" id="<?php echo esc_attr( $radio_id ); ?>" value="<?php echo esc_attr( $opt_value ); ?>" <?php checked( $f_select_value, $opt_value ); ?> <?php echo $f_required ? 'required' : ''; ?> />
                                                            <span><?php echo esc_html( $opt_label ); ?></span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else : ?>
                                            <select class="gvn-field__input gvn-field__select" name="<?php echo $f_key; ?>" id="<?php echo $f_id_attr; ?>" <?php echo $f_required ? 'required' : ''; ?>>
                                                <option value=""><?php echo $f_placeholder ? esc_html( $f_placeholder ) : '-- ' . esc_html__( 'Selecione', 'gvn-checkout' ) . ' --'; ?></option>
                                                <?php if ( empty( $f_options ) ) : ?>
                                                    <option value="" disabled><?php echo esc_html__( 'Nenhuma opção configurada', 'gvn-checkout' ); ?></option>
                                                <?php else : ?>
                                                    <?php foreach ( $f_options as $opt_value => $opt_label ) : ?>
                                                        <option value="<?php echo esc_attr( $opt_value ); ?>" <?php selected( $f_select_value, $opt_value ); ?>><?php echo esc_html( $opt_label ); ?></option>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </select>
                                            <?php endif; ?>
                                        <?php else : ?>
                                            <input type="<?php echo esc_attr( $f_type ); ?>" class="gvn-field__input" name="<?php echo $f_key; ?>" id="<?php echo $f_id_attr; ?>" value="<?php echo $f_value; ?>" placeholder="<?php echo $f_placeholder; ?>" <?php echo $f_required ? 'required' : ''; ?> />
                                        <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                    <?php if ( '' !== $gvn_open_group ) { echo '</div>'; } ?>
                        </div>

                        <?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); ?>

                        <?php
                        // Campos ocultos padrão do WooCommerce: só renderizar os que o admin NÃO inseriu como campo visual
                        $woo_hidden_defaults = array(
                            'billing_country'   => 'BR',
                            'billing_address_1' => '',
                            'billing_address_2' => '',
                            'billing_city'      => '',
                            'billing_state'     => '',
                            'billing_postcode'  => '',
                            'billing_company'   => '',
                        );

                        // Verificar campos habilitados
                        foreach ( $gvn_fields as $f ) {
                            if ( ! empty( $f['enabled'] ) && isset( $woo_hidden_defaults[ $f['key'] ] ) ) {
                                unset( $woo_hidden_defaults[ $f['key'] ] );
                            }
                        }

                        // Um gateway pode declarar que um campo nativo precisa permanecer visível.
                        // A declaração é específica do gateway; não executamos código do gateway aqui.
                        $gvn_gateway_resolver = new \GVN\Checkout\Payments\GatewayRequirementsResolver();
                        $gvn_posted_data      = array();
                        if ( isset( $_POST['payment_method'] ) ) {
                            $gvn_posted_data['payment_method'] = sanitize_key( wp_unslash( $_POST['payment_method'] ) );
                        }
                        foreach ( array( 'payment_method_variant', 'gateway_variant', 'payment_variant' ) as $gvn_context_key ) {
                            if ( isset( $_POST[ $gvn_context_key ] ) ) {
                                $gvn_posted_data[ $gvn_context_key ] = sanitize_key( wp_unslash( $_POST[ $gvn_context_key ] ) );
                            }
                        }
                        $gvn_gateway_id       = $gvn_gateway_resolver->get_current_gateway_id( $gvn_posted_data );
                        $gvn_checkout_fields  = array();
                        if ( $checkout && method_exists( $checkout, 'get_checkout_fields' ) ) {
                            $gvn_checkout_fields = (array) $checkout->get_checkout_fields();
                        }

                        // Renderiza os campos não exigidos como hidden e os requisitos confirmados como campo nativo.
                        foreach ( $woo_hidden_defaults as $wk => $wval ) {
                            if ( $gvn_gateway_resolver->is_field_required( $wk, $gvn_checkout_fields, $gvn_gateway_id, $gvn_posted_data, false ) ) {
                                $gvn_native_field = isset( $gvn_checkout_fields['billing'][ $wk ] ) && is_array( $gvn_checkout_fields['billing'][ $wk ] )
                                    ? $gvn_checkout_fields['billing'][ $wk ]
                                    : array(
                                        'type'     => 'text',
                                        'label'    => ucwords( str_replace( '_', ' ', preg_replace( '/^billing_/', '', $wk ) ) ),
                                        'required' => true,
                                    );
                                $gvn_native_field['required'] = true;
                                $gvn_native_value = ( $checkout && method_exists( $checkout, 'get_value' ) ) ? $checkout->get_value( $wk ) : $wval;

                                if ( function_exists( 'woocommerce_form_field' ) ) {
                                    woocommerce_form_field( $wk, $gvn_native_field, $gvn_native_value );
                                } else {
                                    echo '<p class="form-row form-row-wide"><label for="' . esc_attr( $wk ) . '">' . esc_html( $gvn_native_field['label'] ) . ' <abbr class="required" title="required">*</abbr></label><input type="text" name="' . esc_attr( $wk ) . '" id="' . esc_attr( $wk ) . '" value="' . esc_attr( $gvn_native_value ) . '" required /></p>';
                                }
                            } else {
                                echo '<input type="hidden" name="' . esc_attr( $wk ) . '" value="' . esc_attr( $wval ) . '" />';
                            }
                        }
                        ?>
                    </div>
                </div>

                <?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>
            </div><!-- .gvn-col-main-details -->

            <!-- Bloco 2: Resumo do Pedido (Coluna Direita/Sidebar) -->
            <aside class="gvn-col-sidebar">
                <?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>

                <div class="gvn-card gvn-card--summary">
                    <div class="gvn-card__header">
                        <?php esc_html_e( 'RESUMO DO PEDIDO', 'gvn-checkout' ); ?>
                        <?php if ( $cart_url ) : ?>
                            <a class="gvn-edit-cart" href="<?php echo esc_url( $cart_url ); ?>"><?php esc_html_e( 'Editar carrinho', 'gvn-checkout' ); ?></a>
                        <?php endif; ?>
                    </div>

                    <?php do_action( 'woocommerce_checkout_before_order_review' ); ?>

                    <div class="gvn-card__body">
                        <div class="gvn-order-labels">
                            <span class="gvn-order-labels__prod"><?php esc_html_e( 'Produto', 'gvn-checkout' ); ?></span>
                            <span class="gvn-order-labels__sub"><?php esc_html_e( 'Subtotal', 'gvn-checkout' ); ?></span>
                        </div>

                        <div class="gvn-order-items" id="gvn-order-items">
                            <?php if ( $cart ) : ?>
                                <?php foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) :
                                    $product  = $cart_item['data'];
                                    $quantity = $cart_item['quantity'];
                                    $subtotal = $cart->get_product_subtotal( $product, $quantity );
                                ?>
                                    <div class="gvn-order-item" data-key="<?php echo esc_attr( $cart_item_key ); ?>">
                                        <div class="gvn-order-item__name">
                                            <?php echo esc_html( $product->get_name() ); ?>
                                            <div class="gvn-order-item__qty">&times; <?php echo esc_html( $quantity ); ?></div>
                                        </div>
                                        <div class="gvn-order-item__subtotal"><?php echo $subtotal; ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="gvn-order-totals" id="gvn-order-totals">
                            <div class="gvn-order-totals__row cart-subtotal">
                                <span class="gvn-order-totals__label"><?php esc_html_e( 'Subtotal', 'gvn-checkout' ); ?></span>
                                <span class="gvn-order-totals__value" id="gvn-subtotal"><?php echo ( $cart && function_exists( 'wc_price' ) ) ? wc_price( $cart->get_subtotal() ) : ''; ?></span>
                            </div>

                            <?php if ( $cart && $cart->get_discount_total() > 0 ) : ?>
                                <div class="gvn-order-totals__row gvn-order-totals__row--discount cart-discount" id="gvn-discount-row">
                                    <span class="gvn-order-totals__label"><?php esc_html_e( 'Desconto', 'gvn-checkout' ); ?></span>
                                    <span class="gvn-order-totals__value" id="gvn-discount">-<?php echo function_exists( 'wc_price' ) ? wc_price( $cart->get_discount_total() ) : ''; ?></span>
                                </div>
                            <?php endif; ?>

                            <div class="gvn-order-totals__total order-total">
                                <span class="gvn-order-totals__total-label"><?php esc_html_e( 'Total', 'gvn-checkout' ); ?></span>
                                <span class="gvn-order-totals__total-value" id="gvn-total"><bdi><?php echo ( $cart && function_exists( 'wc_price' ) ) ? wc_price( $cart->get_total( 'edit' ) ) : '0'; ?></bdi></span>
                            </div>
                        </div>

                        <!-- Selos de Confiança -->
                        <div class="gvn-trust-badges">
                            <div class="gvn-trust-badge">
                                <svg class="gvn-trust-badge__icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                                </svg>
                                <span><?php esc_html_e( 'Pagamento 100% Seguro', 'gvn-checkout' ); ?></span>
                            </div>
                            <div class="gvn-trust-badge">
                                <svg class="gvn-trust-badge__icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                                </svg>
                                <span><?php esc_html_e( 'Ambiente Criptografado SSL', 'gvn-checkout' ); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Order Bump na Barra Lateral (se ativo) -->
                <?php if ( $bump_product ) :
                    $bump_price_raw = $bump_price;
                    if ( '' !== $bump_price_raw && floatval( $bump_price_raw ) > 0 && function_exists( 'wc_price' ) ) {
                        $bump_display_price = wc_price( floatval( $bump_price_raw ) );
                    } elseif ( function_exists( 'wc_price' ) ) {
                        $bump_display_price = wc_price( $bump_product->get_price() );
                    } else {
                        $bump_display_price = '';
                    }
                ?>
                    <div class="gvn-order-bump" id="gvn-order-bump">
                        <div class="gvn-order-bump__inner">
                            <div class="gvn-order-bump__checkbox">
                                <input type="checkbox" class="gvn-order-bump__input" id="gvn-bump-checkbox" <?php checked( $bump_in_cart ); ?> />
                            </div>
                            <div class="gvn-order-bump__content">
                                <div class="gvn-order-bump__badge">
                                    ⚡ <?php echo esc_html( strtoupper( $bump_title ) ); ?>
                                </div>
                                <h3 class="gvn-order-bump__product">
                                    <?php echo esc_html( $bump_product->get_name() ); ?><br />
                                    <span class="gvn-order-bump__price"><?php esc_html_e( 'por apenas', 'gvn-checkout' ); ?> <?php echo $bump_display_price; ?></span>
                                </h3>
                                <?php if ( $bump_description ) : ?>
                                    <p class="gvn-order-bump__desc"><?php echo esc_html( $bump_description ); ?></p>
                                <?php endif; ?>
                                <label class="gvn-order-bump__cta" for="gvn-bump-checkbox">
                                    <?php echo esc_html( $bump_cta_text ); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php do_action( 'woocommerce_checkout_after_order_review' ); ?>
            </aside><!-- .gvn-col-sidebar -->

            <!-- Bloco 3: Forma de Pagamento (Coluna Esquerda Abaixo) -->
            <div class="gvn-col-main-payment" data-gvn-payment-panel>
                <div class="gvn-card gvn-card--payment">
                    <div class="gvn-card__header"><?php esc_html_e( 'FORMA DE PAGAMENTO', 'gvn-checkout' ); ?></div>
                    <div class="gvn-card__body">

                        <?php if ( $coupon_enabled ) : ?>
                            <!-- Cupom Integrado -->
                            <div class="gvn-coupon" id="gvn-coupon-toggle">
                                <div class="gvn-coupon__trigger">
                                    <div class="gvn-coupon__trigger-inner">
                                        <span class="gvn-coupon__icon">🏷️</span>
                                        <span class="gvn-coupon__text"><?php esc_html_e( 'Tem um cupom de desconto?', 'gvn-checkout' ); ?></span>
                                    </div>
                                    <span class="gvn-coupon__arrow" id="gvn-coupon-arrow">▼</span>
                                </div>
                            </div>
                            <div class="gvn-coupon__form" id="gvn-coupon-form" style="display: none;">
                                <div class="gvn-coupon__form-inner">
                                    <input type="text" class="gvn-field__input" id="gvn-coupon-code" placeholder="<?php esc_attr_e( 'Digite o código do cupom', 'gvn-checkout' ); ?>" />
                                    <button type="button" class="gvn-coupon__btn" id="gvn-apply-coupon"><?php esc_html_e( 'Aplicar', 'gvn-checkout' ); ?></button>
                                </div>
                                <div class="gvn-coupon__message" id="gvn-coupon-message"></div>

                                <div id="gvn-coupon-applied-list">
                                    <?php if ( $cart ) : ?>
                                        <?php foreach ( $cart->get_applied_coupons() as $coupon_code ) : ?>
                                            <div class="gvn-coupon__applied">
                                                <span><?php esc_html_e( 'Cupom:', 'gvn-checkout' ); ?> <strong><?php echo esc_html( $coupon_code ); ?></strong></span>
                                                <button type="button" class="gvn-coupon__remove" data-coupon="<?php echo esc_attr( $coupon_code ); ?>"><?php esc_html_e( 'Remover', 'gvn-checkout' ); ?></button>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php do_action( 'woocommerce_review_order_before_payment' ); ?>

                        <!-- Gateways de Pagamento -->
                        <div class="gvn-gateways" id="payment">
                            <?php if ( ! empty( $available_gateways ) ) : ?>
                                <div class="gvn-gateways__list">
                                    <?php
                                    $gateway_icons = array(
                                        'pix'    => '<img class="gvn-gateway__icon-svg" src="' . esc_url( GVN_CHECKOUT_PLUGIN_URL . 'assets/images/pix.svg' ) . '" alt="" aria-hidden="true" />',
                                        'bacs'   => '<svg class="gvn-gateway__icon-svg" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/></svg>',
                                        'boleto' => '<svg class="gvn-gateway__icon-svg" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/></svg>',
                                        'card'   => '<svg class="gvn-gateway__icon-svg" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/></svg>',
                                    );

                                    $gvn_chosen_gateway = '';
                                    if ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session ) {
                                        $gvn_chosen_gateway = (string) WC()->session->get( 'chosen_payment_method', '' );
                                    }
                                    if ( ! isset( $available_gateways[ $gvn_chosen_gateway ] ) ) {
                                        $gvn_gateway_ids    = array_keys( $available_gateways );
                                        $gvn_chosen_gateway = (string) reset( $gvn_gateway_ids );
                                    }

                                    foreach ( $available_gateways as $gateway_id => $gateway ) :
                                        $is_selected = ( $gateway_id === $gvn_chosen_gateway );
                                        $icon_key   = 'card';
                                        $extra_info = '';
                                        $is_recommended = false;

                                        if ( stripos( $gateway_id, 'pix' ) !== false ) {
                                            $icon_key       = 'pix';
                                            $extra_info     = __( 'Confirmação imediata', 'gvn-checkout' );
                                            $is_recommended = true;
                                        } elseif ( stripos( $gateway_id, 'boleto' ) !== false || stripos( $gateway_id, 'bacs' ) !== false || stripos( $gateway_id, 'ticket' ) !== false ) {
                                            $icon_key   = 'boleto';
                                            $extra_info = __( 'Compensação bancária', 'gvn-checkout' );
                                        } elseif ( stripos( $gateway_id, 'card' ) !== false || stripos( $gateway_id, 'credit' ) !== false || stripos( $gateway_id, 'cc' ) !== false || stripos( $gateway_id, 'stripe' ) !== false ) {
                                            $icon_key   = 'card';
                                            $extra_info = __( 'Parcelamento disponível', 'gvn-checkout' );
                                        }

                                        $icon_svg = isset( $gateway_icons[ $icon_key ] ) ? $gateway_icons[ $icon_key ] : $gateway_icons['card'];
                                    ?>
                                        <div class="gvn-gateway <?php echo $is_selected ? 'gvn-gateway--active' : ''; ?>" data-gateway="<?php echo esc_attr( $gateway_id ); ?>">
                                            <input type="radio" name="payment_method" id="payment_method_<?php echo esc_attr( $gateway_id ); ?>" value="<?php echo esc_attr( $gateway_id ); ?>" <?php checked( $is_selected ); ?> class="gvn-gateway__radio" />
                                            <div class="gvn-gateway__icon <?php echo $is_recommended ? 'gvn-gateway__icon--recommended' : 'gvn-gateway__icon--default'; ?>">
                                                <?php echo $icon_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            </div>
                                            <div class="gvn-gateway__info">
                                                <div class="gvn-gateway__name-row">
                                                    <span class="gvn-gateway__name"><?php echo esc_html( $gateway->get_title() ); ?></span>
                                                    <?php if ( $is_recommended ) : ?>
                                                        <span class="gvn-gateway__badge"><?php esc_html_e( 'Recomendado', 'gvn-checkout' ); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ( $extra_info ) : ?>
                                                    <p class="gvn-gateway__desc"><?php echo esc_html( $extra_info ); ?></p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php
                                    endforeach;
                                    ?>
                                </div>

                                <!-- Conteúdo dos gateways (campos extras como cartão de crédito) -->
                                <div class="gvn-gateways__content" id="gvn-gateway-content">
                                    <?php foreach ( $available_gateways as $gateway_id => $gateway ) : ?>
                                        <div class="gvn-gateway-fields" id="gvn-gateway-fields-<?php echo esc_attr( $gateway_id ); ?>" style="display: none;">
                                            <?php
                                            if ( $gateway->has_fields() || $gateway->get_description() ) {
                                                $gateway->payment_fields();
                                            }
                                            ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else : ?>
                                <div class="gvn-gateways__empty-box">
                                    <svg class="gvn-gateways__empty-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                    <div class="gvn-gateways__empty"><?php echo wp_kses_post( \GVN\Checkout\Settings\SettingsRepository::get( 'no_payment_methods_message' ) ); ?></div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Termos e Condições e Política de Privacidade do WooCommerce -->
                        <div class="woocommerce-terms-and-conditions-wrapper gvn-terms-wrapper">
                            <?php
                            /**
                             * Terms and conditions hook.
                             *
                             * @hooked wc_terms_and_conditions_page_content - 30
                             */
                            $privacy_policy_hook_priority = has_action( 'woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text' );
                            if ( false !== $privacy_policy_hook_priority ) {
                                remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text', $privacy_policy_hook_priority );
                            }
                            do_action( 'woocommerce_checkout_terms_and_conditions' );
                            if ( false !== $privacy_policy_hook_priority ) {
                                add_action( 'woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text', $privacy_policy_hook_priority );
                            }
                            ?>

                            <?php if ( function_exists( 'wc_terms_and_conditions_checkbox_enabled' ) && wc_terms_and_conditions_checkbox_enabled() ) : ?>
                                <p class="form-row validate-required gvn-terms-row">
                                    <label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox gvn-terms-label">
                                        <input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox gvn-terms-checkbox" name="terms" <?php checked( apply_filters( 'woocommerce_terms_is_checked_default', isset( $_POST['terms'] ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing ?> id="terms" />
                                        <span class="woocommerce-terms-and-conditions-checkbox-text"><?php function_exists( 'wc_terms_and_conditions_checkbox_text' ) ? wc_terms_and_conditions_checkbox_text() : esc_html_e( 'Concordo com os termos e condições', 'gvn-checkout' ); ?></span>&nbsp;<abbr class="required" title="<?php esc_attr_e( 'required', 'woocommerce' ); ?>">*</abbr>
                                    </label>
                                    <input type="hidden" name="terms-field" value="1" />
                                </p>
                            <?php endif; ?>
                            <?php if ( '' !== trim( wp_strip_all_tags( $privacy_policy_text ) ) ) : ?>
					<div class="gvn-privacy">
						<?php echo wp_kses_post( $privacy_policy_text ); ?>
					</div>
                            <?php endif; ?>
                        </div>

                        <?php do_action( 'woocommerce_after_checkout_terms_and_conditions' ); ?>

                        <?php do_action( 'woocommerce_review_order_before_submit' ); ?>

                        <!-- Botão Finalizar -->
                        <div class="gvn-submit">
                            <?php wp_nonce_field( 'woocommerce-process_checkout', 'woocommerce-process-checkout-nonce' ); ?>
                            <?php
                            $order_button_text = apply_filters( 'woocommerce_order_button_text', $button_text );
                            $order_button_html = '<button type="submit" class="gvn-submit__btn" name="woocommerce_checkout_place_order" id="place_order" value="' . esc_attr( $order_button_text ) . '">' . esc_html( $order_button_text ) . '</button>';
                            echo apply_filters( 'woocommerce_order_button_html', $order_button_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            ?>
                        </div>

                        <?php do_action( 'woocommerce_review_order_after_submit' ); ?>

                        <?php do_action( 'woocommerce_review_order_after_payment' ); ?>

                    </div>
                </div>
            </div><!-- .gvn-col-main-payment -->

        </div><!-- .gvn-grid -->

    </form>

    <?php do_action( 'woocommerce_after_checkout_form', $checkout ); ?>

</div><!-- .gvn-checkout -->
