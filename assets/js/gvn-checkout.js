/**
 * GVN Checkout - Scripts do Checkout Personalizado
 * @version 1.16.56
 */

(function ($) {
    'use strict';

    var GVNCheckout = {

        init: function () {
            this.bindCoupon();
            this.bindGateways();
            this.bindOrderBump();
            this.bindQuantities();
            this.bindPaymentDirtyFlag();
            this.bindMasks();
            this.bindConditionalFields();
            this.bindPersonTypeDependencies();
            this.bindPayPalPersonType();
            this.bindPagBankPhoneAlias();
            this.bindViaCEP();
            this.bindSteps();
            this.bindCEPEnsure();
            this.syncFieldGroups();
            $(document.body).on('updated_checkout', this.syncFieldGroups);
            this.showFirstGatewayFields();
        },

        bindQuantities: function () {
            var submitted = {};
            function showQuantityMessage(input, message) {
                document.getElementById(input.getAttribute('aria-describedby')).textContent = message;
            }
            $(document.body).on('change', '.gvn-quantity', function () {
                if (this.disabled || this.readOnly) return;
                var $state = $('#gvn-quantity-state');
                var quantities = $state.data('quantities') || {};
                var key = this.dataset.cartKey;
                var value = this.value;
                var isZero = this.valueAsNumber === 0;
                var $matching = $('.gvn-quantity').filter(function () { return this.dataset.cartKey === key; });
                $matching.each(function () { showQuantityMessage(this, ''); });
                if (isZero && Object.keys(quantities).length === 1 && quantities[key] !== undefined) {
                    $matching.val(quantities[key]);
                    showQuantityMessage(this, $state.attr('data-last-item-message'));
                    return;
                }
                if (!this.checkValidity() || (!isZero && this.valueAsNumber < Number(this.dataset.minimum))) return;
                $matching.val(isZero ? '0' : value);
                $(document.body).trigger('update_checkout');
            });
            $(document.body).on('update_checkout', function () {
                $('.gvn-quantity').each(function () { submitted[this.name] = this.value; });
            });
            $(document.body).on('updated_checkout', function () {
                var $state = $('#gvn-quantity-state');
                if (!$state.length) return;
                var quantities = $state.data('quantities') || {};
                var canRemove = Object.keys(quantities).length > 1;
                $('.gvn-quantity').each(function () {
                    var quantity = quantities[this.dataset.cartKey];
                    if (quantity === undefined) {
                        $(this).closest('.gvn-quantity-row').remove();
                        return;
                    }
                    this.min = canRemove ? '0' : this.dataset.minimum;
                    this.readOnly = this.hasAttribute('data-sold-individually') && !canRemove;
                    // Do not overwrite a newer edit while an older request was in flight.
                    if (!this.disabled && this.value === submitted[this.name]) {
                        if (!canRemove && this.valueAsNumber === 0) {
                            showQuantityMessage(this, $state.attr('data-last-item-message'));
                        }
                        this.value = quantity;
                    }
                });
            });
        },

        syncFieldGroups: function () {
            document.querySelectorAll('.gvn-fields-dynamic .gvn-field-group').forEach(function (group) {
                group.classList.toggle('gvn-field-group--empty', !group.querySelector('.gvn-field:not(.gvn-field--conditional-hidden):not(.gvn-step-hidden)'));
            });
        },

        bindSteps: function () {
            $('.gvn-checkout-steps').each(function () {
                var $nav = $(this), steps = $nav.data('gvn-steps') || [], $fields = $nav.closest('.gvn-fields-dynamic').find('.gvn-field[data-gvn-step]');
                var labels = { back: $nav.data('back'), next: $nav.data('next'), finish: $nav.data('finish'), step: $nav.data('step-label'), of: $nav.data('of') };
                if (steps.length < 2 || !$fields.length) return;
                var active = 0;
                var activeStepId;
                var $payment = $('[data-gvn-payment-panel]');
                $payment.addClass('gvn-payment-pending');
                function visibleSteps() {
                    return $.grep(steps, function (step) {
                        return $fields.filter('[data-gvn-step="' + step.id + '"]').filter(function () { return !$(this).hasClass('gvn-field--conditional-hidden'); }).length;
                    });
                }
                function show(index, focus) {
                    var available = visibleSteps();
                    if (!available.length) return;
                    active = Math.max(0, Math.min(index, available.length - 1));
                    var step = available[active];
                    activeStepId = step.id;
                    $fields.each(function () {
                        $(this).toggleClass('gvn-step-hidden', $(this).data('gvn-step') !== step.id);
                    });
                    GVNCheckout.syncFieldGroups();
                    $nav.find('.gvn-checkout-steps__title').text(step.title);
                    $nav.find('.gvn-checkout-steps__count').text(labels.step + ' ' + (active + 1) + ' ' + labels.of + ' ' + available.length);
                    $controls.find('.gvn-checkout-steps__back').prop('disabled', active === 0);
                    $controls.find('.gvn-checkout-steps__next').text(active === available.length - 1 ? labels.finish : labels.next);
                    var $participants = $('#gvn-participants');
                    $participants.toggleClass('gvn-step-hidden', active < available.length - 1);
                    // Resolve again after checkout fragments replace the participants section.
                    ($participants.length ? $participants : $nav.closest('.gvn-fields-dynamic')).after($controls);
                    if (active < available.length - 1) {
                        $payment.addClass('gvn-payment-pending');
                    }
                    if (focus) $fields.filter('[data-gvn-step="' + step.id + '"]').find('input,select,textarea').filter(':visible').first().focus();
                }
                function syncSteps() {
                    var available = visibleSteps();
                    var index = $.map(available, function (step, i) { return step.id === activeStepId ? i : null; })[0];
                    show(index === undefined ? active : index, false);
                    return available;
                }
                function revealInvalidField(field) {
                    var $field = $(field).closest('.gvn-field[data-gvn-step]');
                    var available = visibleSteps();
                    var participant = $(field).closest('#gvn-participants').length > 0;
                    var index = participant ? available.length - 1 : $.map(available, function (step, i) { return step.id === $field.data('gvn-step') ? i : null; })[0];
                    if (index === undefined) return;
                    show(index, false);
                    if (participant) $field = $(field).closest('.form-row');
                    validationFields().find('.gvn-step-error').remove();
                    $('<p class="gvn-step-error" role="alert"></p>').text(field.validationMessage).appendTo($field);
                    field.scrollIntoView({ block: 'center' });
                    field.focus();
                    if (typeof field.reportValidity === 'function') field.reportValidity();
                }
                function validationFields() {
                    return $fields.add($('#gvn-participants'));
                }
                var $controls = $('<div class="gvn-checkout-step-actions"><button type="button" class="gvn-checkout-steps__back">' + labels.back + '</button><button type="button" class="gvn-checkout-steps__next">' + labels.next + '</button></div>');
                $nav.html('<div><strong class="gvn-checkout-steps__title"></strong><span class="gvn-checkout-steps__count"></span></div>');
                $controls.on('click', '.gvn-checkout-steps__back', function () { syncSteps(); show(active - 1, true); });
                $controls.on('click', '.gvn-checkout-steps__next', function () {
                    var available = syncSteps();
                    if (!available.length) return;
                    var lastStep = active === available.length - 1;
                    var invalid = (lastStep ? validationFields() : $fields.filter(':not(.gvn-step-hidden)')).find('input,select,textarea').filter(function () { return !this.disabled && !this.checkValidity(); }).first();
                    if (invalid.length) { revealInvalidField(invalid[0]); return; }
                    validationFields().find('.gvn-step-error').remove();
                    if (lastStep) {
                        $payment.removeClass('gvn-payment-pending');
                        if ($payment.length) {
                            $payment[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
                            $payment.find('input[name="payment_method"]:checked').focus();
                        }
                        return;
                    }
                    show(active + 1, true);
                });
                $nav.closest('form')[0].addEventListener('submit', function (event) {
                    var invalid = validationFields().find('input,select,textarea').filter(function () {
                        return !this.disabled && !this.checkValidity();
                    }).first();
                    if (!invalid.length) return;
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    revealInvalidField(invalid[0]);
                }, true);
                $nav.closest('.gvn-fields-dynamic').on('input change', '.gvn-field__input, .gvn-field__radio', function () {
                    validationFields().find('.gvn-step-error').remove();
                    syncSteps();
                });
                $nav.closest('form').on('input change', '#gvn-participants input', function () {
                    $(this).closest('.form-row').find('.gvn-step-error').remove();
                });
                $(document.body).on('updated_checkout', syncSteps);
                show(0, false);
            });
        },

        /* ============================
           Cupom de Desconto
           ============================ */

        bindCoupon: function () {
            var self = this;

            $('#gvn-coupon-toggle').on('click', function () {
                var $form = $('#gvn-coupon-form');
                var $arrow = $('#gvn-coupon-arrow');
                $form.slideToggle(200);
                $arrow.toggleClass('gvn-coupon__arrow--open');
            });

            $('#gvn-apply-coupon').on('click', function () {
                self.applyCoupon();
            });

            $('#gvn-coupon-code').on('keypress', function (e) {
                if (e.which === 13) {
                    e.preventDefault();
                    self.applyCoupon();
                }
            });

            $(document).on('click', '.gvn-coupon__remove', function () {
                self.removeCoupon($(this).data('coupon'));
            });
        },

        applyCoupon: function () {
            var code = $('#gvn-coupon-code').val().trim();
            var $message = $('#gvn-coupon-message');
            var $btn = $('#gvn-apply-coupon');

            if (!code) {
                $message
                    .removeClass('gvn-coupon__message--success')
                    .addClass('gvn-coupon__message--error')
                    .text('Informe um código de cupom.');
                return;
            }

            $btn.prop('disabled', true).text('Aplicando...');

            $.ajax({
                url: gvn_checkout_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'gvn_apply_coupon',
                    nonce: gvn_checkout_params.nonce,
                    coupon_code: code
                },
                success: function (response) {
                    if (response.success) {
                        $message
                            .removeClass('gvn-coupon__message--error')
                            .addClass('gvn-coupon__message--success')
                            .text(response.data.message);
                        $('#gvn-coupon-code').val('');

                        $(document.body).trigger('update_checkout');
                    } else {
                        $message
                            .removeClass('gvn-coupon__message--success')
                            .addClass('gvn-coupon__message--error')
                            .text(response.data.message);
                    }
                },
                error: function () {
                    $message
                        .removeClass('gvn-coupon__message--success')
                        .addClass('gvn-coupon__message--error')
                        .text('Erro ao aplicar o cupom. Tente novamente.');
                },
                complete: function () {
                    $btn.prop('disabled', false).text('Aplicar');
                }
            });
        },

        removeCoupon: function (couponCode) {
            $.ajax({
                url: gvn_checkout_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'gvn_remove_coupon',
                    nonce: gvn_checkout_params.nonce,
                    coupon_code: couponCode
                },
                success: function (response) {
                    if (response.success) {
                        $(document.body).trigger('update_checkout');
                    }
                }
            });
        },

        /* ============================
           Gateways de Pagamento
           ============================ */

        bindGateways: function () {
            var self = this;

            $(document).on('click', '.gvn-gateway', function (event) {
                if ($(event.target).is('.gvn-gateway__radio')) return;

                var $this = $(this);
                var gatewayId = $this.data('gateway');
                $this.find('.gvn-gateway__radio').trigger('click');

                $('.gvn-gateway').removeClass('gvn-gateway--active');
                $this.addClass('gvn-gateway--active');
                self.showGatewayFields(gatewayId);
                self.refreshConditionalFields();
            });

            $(document).on('change', 'input[name="payment_method"]', function () {
                var $gateway = $(this).closest('.gvn-gateway');
                $('.gvn-gateway').removeClass('gvn-gateway--active');
                $gateway.addClass('gvn-gateway--active');
                self.showGatewayFields($gateway.data('gateway'));
                self.refreshConditionalFields();
            });
        },

        bindPayPalPersonType: function () {
            var paypal = window.wc_bcdc_brasil_data;
            var mapping = paypal && paypal.checkout_field_mapping;
            var sourceName = mapping && mapping.person_type;
            if (!sourceName) return;

            var $form = $('form.woocommerce-checkout').has('.gvn-fields-dynamic').first();
            if (!$form.length) return;

            function personTypeFields() {
                return $form.find(':input[name]').filter(function () {
                    return this.name === sourceName;
                });
            }
            if (!personTypeFields().length) return;

            // O PayPal lê o campo ao criar o pedido; as regras do GVN continuam lendo o original.
            var $paypalType = $('<input>', { type: 'hidden', name: 'gvn_paypal_person_type' }).appendTo($form);
            function syncPersonType() {
                var $fields = personTypeFields().filter(':enabled').not(':radio:not(:checked), :checkbox:not(:checked)');
                var value = ($fields.filter(':visible').first().val() || $fields.first().val() || '').trim();
                $paypalType.val(value === 'pf' ? '1' : value === 'pj' ? '2' : value);
            }

            syncPersonType();
            mapping.person_type = $paypalType.attr('name');
            $form.on('input change', ':input[name]', function () {
                if (this.name === sourceName) syncPersonType();
            });
            $(document.body).on('updated_checkout', syncPersonType);
        },

        bindPagBankPhoneAlias: function () {
            var $form = $('form[name="checkout"]');
            if (!$form.length) return;

            function syncCellphone() {
                var phone = $form.find('[name="billing_phone"]').first().val() || '';
                $form.find('input[data-gvn-pagbank-phone-alias="1"]').val(phone);
            }

            $(document).on('input change', '[name="billing_phone"]', syncCellphone);
            $(document.body).on('updated_checkout', syncCellphone);
            $form.on('submit', syncCellphone);
            syncCellphone();
        },

        /**
         * Marca o form quando o cliente interage com os campos do gateway.
         * A flag viaja no post_data do update_order_review e impede que o
         * servidor substitua o bloco de pagamento com dados/tokenizacao digitados.
         */
        bindPaymentDirtyFlag: function () {
            $(document).on('input change keydown', '.gvn-gateway-fields input, .gvn-gateway-fields select, .gvn-gateway-fields textarea', function () {
                $('input[name="gvn_payment_dirty"]').val('1');
            });
        },

        showFirstGatewayFields: function () {
            var $active = $('.gvn-gateway--active');
            if ($active.length) {
                this.showGatewayFields($active.data('gateway'));
            }
        },

        showGatewayFields: function (gatewayId) {
            $('.gvn-gateway-fields').hide();
            var $fields = $('#gvn-gateway-fields-' + gatewayId);
            if ($fields.length && $fields.children().length > 0) {
                $fields.show();
            }
        },

        refreshConditionalFields: function () {
            var $container = $('.gvn-fields-dynamic');
            if (!$container.length) return;

            var $conditionalFields = $container.find('.gvn-field--conditional');
            if (!$conditionalFields.length) return;

            this.evaluateAllConditions($container, $conditionalFields);
        },

        /* ============================
           Order Bump
           ============================ */

        bumpRequestSeq: 0,

        bindOrderBump: function () {
            var self = this;

            $('#gvn-bump-checkbox').on('change', function () {
                var checked = $(this).is(':checked');
                self.toggleOrderBump(checked ? 'add' : 'remove');
            });
        },

        toggleOrderBump: function (action) {
            var self = this;
            var $checkbox = $('#gvn-bump-checkbox');
            $checkbox.prop('disabled', true);
            var currentSeq = ++self.bumpRequestSeq;

            $.ajax({
                url: gvn_checkout_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'gvn_toggle_order_bump',
                    nonce: gvn_checkout_params.nonce,
                    bump_action: action
                },
                success: function (response) {
                    if (currentSeq !== self.bumpRequestSeq) {
                        return; // Ignora respostas fora de ordem
                    }
                    if (response.success) {
                        $(document.body).trigger('update_checkout');

                        if (response.data && response.data.items) {
                            $('#gvn-order-items').html(response.data.items);
                        }
                        if (response.data && response.data.subtotal) {
                            $('#gvn-subtotal').html(response.data.subtotal);
                        }
                        if (response.data && response.data.total) {
                            $('#gvn-total').html('<bdi>' + response.data.total + '</bdi>');
                            $('#gvn-split-headline-total').html(response.data.total);
                        }
                    } else {
                        $checkbox.prop('checked', action !== 'add');
                    }
                },
                error: function () {
                    if (currentSeq === self.bumpRequestSeq) {
                        $checkbox.prop('checked', action !== 'add');
                    }
                },
                complete: function () {
                    if (currentSeq === self.bumpRequestSeq) {
                        $checkbox.prop('disabled', false);
                    }
                }
            });
        },

        /* ============================
           Campos Condicionais (E/OU)
           ============================ */

        bindConditionalFields: function () {
            var self = this;
            var $container = $('.gvn-fields-dynamic');
            if (!$container.length) return;

            var $conditionalFields = $container.find('.gvn-field--conditional');
            if (!$conditionalFields.length) return;

            // Avalia todas as condições ao mudar qualquer campo.
            // Reavalia em cascata (até 3 níveis) para suportar condições
            // que dependem de outros campos condicionais.
            $container.on('input change', '.gvn-field__input, .gvn-field__radio', function () {
                self.evaluateAllConditions($container, $conditionalFields);
                // Segunda passagem para propagar mudanças de visibilidade.
                self.evaluateAllConditions($container, $conditionalFields);
            });

            // Avalia no carregamento inicial.
            this.evaluateAllConditions($container, $conditionalFields);
            this.evaluateAllConditions($container, $conditionalFields);
        },

        evaluateAllConditions: function ($container, $conditionalFields) {
            var self = this;

            $conditionalFields.each(function () {
                var $field = $(this);
                var conditions = $field.data('conditions');

                if (!conditions || !conditions.rules || conditions.rules.length === 0) return;

                // Requisitos confirmados pelo gateway selecionado têm
                // precedência sobre a condição visual configurada no editor.
                if (self.isGatewayRequiredField($field.data('field-key'))) {
                    self.showConditionalField($field);
                    return;
                }

                var logic = conditions.logic || 'and';
                var rules = conditions.rules;
                var visible = self.evaluateRules(rules, logic, $container);

                if (visible) {
                    self.showConditionalField($field);
                } else {
                    self.hideConditionalField($field);
                }
            });
            this.syncFieldGroups();
        },

        isGatewayRequiredField: function (fieldKey) {
            var params = (typeof gvn_checkout_params !== 'undefined' && gvn_checkout_params) || {};
            var gatewayRequirements = params.gateway_requirements || {};
            var gatewayId = $('input[name="payment_method"]:checked').val() || '';
            var requirements = gatewayRequirements[gatewayId] || [];
            var self = this;

            for (var i = 0; i < requirements.length; i++) {
                var requirement = requirements[i] || {};
                if (String(requirement.field_key || '') !== String(fieldKey || '')) continue;

                if (requirement.variant) {
                    var activeVariant = this.getFieldValue('payment_method_variant', $('.gvn-fields-dynamic')) ||
                        this.getFieldValue('gateway_variant', $('.gvn-fields-dynamic')) ||
                        this.getFieldValue('payment_variant', $('.gvn-fields-dynamic'));
                    if (activeVariant && activeVariant !== requirement.variant) continue;
                    if (!activeVariant && (!requirement.when || !requirement.when.rules || !requirement.when.rules.length)) continue;
                }

                if (requirement.when && requirement.when.rules && requirement.when.rules.length) {
                    if (!self.evaluateRules(requirement.when.rules, requirement.when.logic || 'and', $('.gvn-fields-dynamic'))) continue;
                }

                return true;
            }

            return false;
        },

        evaluateRules: function (rules, logic, $container) {
            var results = [];

            for (var i = 0; i < rules.length; i++) {
                var rule = rules[i];
                var fieldValue = this.getFieldValue(rule.field, $container);
                var result = this.evaluateRule(rule, fieldValue);
                results.push(result);
            }

            if (logic === 'or') {
                for (var j = 0; j < results.length; j++) {
                    if (results[j]) return true;
                }
                return false;
            }

            // AND (default)
            for (var k = 0; k < results.length; k++) {
                if (!results[k]) return false;
            }
            return true;
        },

        evaluateRule: function (rule, fieldValue) {
            var op = rule.operator;
            var compareValue = rule.value || '';

            switch (op) {
                case 'equals':
                    return fieldValue === compareValue;
                case 'not_equals':
                    return fieldValue !== compareValue;
                case 'filled':
                    return fieldValue !== '' && fieldValue !== null && fieldValue !== undefined;
                case 'empty':
                    return fieldValue === '' || fieldValue === null || fieldValue === undefined;
                case 'contains':
                    return String(fieldValue).toLowerCase().indexOf(compareValue.toLowerCase()) !== -1;
                case 'greater':
                    return parseFloat(fieldValue) > parseFloat(compareValue);
                case 'less':
                    return parseFloat(fieldValue) < parseFloat(compareValue);
                default:
                    return false;
            }
        },

        getFieldValue: function (fieldKey, $container) {
            if (fieldKey === 'cart_item_count') {
                return String(gvn_checkout_params.cart_item_count || 0);
            }
            if (fieldKey === 'payment_method') {
                var $payment = $container.closest('form').find('input[name="payment_method"]:checked');
                if (!$payment.length) {
                    $payment = $('input[name="payment_method"]:checked');
                }
                return $payment.length ? ($payment.val() || '') : '';
            }

            // Com chaves duplicadas (mesmo destino, exibição alternada via condição),
            // a leitura prefere a ocorrência visível; a oculta está desabilitada e vazia.
            var $wrapper = $container.find('.gvn-field[data-field-key="' + fieldKey + '"]:not(.gvn-field--conditional-hidden)');
            if (!$wrapper.length) {
                $wrapper = $container.find('.gvn-field[data-field-key="' + fieldKey + '"]');
            }
            if (!$wrapper.length) {
                var $externalInput = $('input[name="' + fieldKey + '"], select[name="' + fieldKey + '"], textarea[name="' + fieldKey + '"]').first();
                return $externalInput.length ? ($externalInput.val() || '') : '';
            }

            var $input = $wrapper.find('input, select, textarea').first();
            if (!$input.length) return '';

            if ($input.is(':radio')) {
                return $wrapper.find('input:radio:checked:not(:disabled)').val() || '';
            }

            if ($input.is(':checkbox')) {
                return $input.is(':checked') ? $input.val() : '';
            }

            return $input.val() || '';
        },

        showConditionalField: function ($field) {
            if ($field.hasClass('gvn-field--conditional-hidden')) {
                $field.removeClass('gvn-field--conditional-hidden');
                $field.slideDown(200);

                // Reabilita o envio e restaura o required se configurado.
                var $shownInput = $field.find('input, select, textarea');
                $shownInput.prop('disabled', false);
                $shownInput.filter('.gvn-quantity').prop('required', true);
                if ($field.data('required') === 1 || $field.data('required') === '1') {
                    $shownInput.prop('required', true);
                }
            }
        },

        hideConditionalField: function ($field) {
            if (!$field.hasClass('gvn-field--conditional-hidden')) {
                $field.addClass('gvn-field--conditional-hidden');
                $field.slideUp(200);

                // Desabilita para não ser enviado no submit (suporte a chaves
                // duplicadas: só a ocorrência visível chega ao servidor),
                // remove o required e limpa o valor residual.
                var $input = $field.find('input, select, textarea');
                $input.prop('required', false).prop('disabled', true);
                if ($input.is(':checkbox') || $input.is(':radio')) {
                    $input.prop('checked', false);
                } else {
                    $input.not('.gvn-quantity').val('');
                }
                $input.trigger('change');
            }
        },

        /* ============================
           Dependências de Tipo de Pessoa
           (Campos Padrão com depends_on)
           ============================ */

        bindPersonTypeDependencies: function () {
            var self = this;
            var $container = $('.gvn-fields-dynamic');
            if (!$container.length) return;

            var $dependentFields = $container.find('.gvn-field[data-depends-on-field]');
            if (!$dependentFields.length) return;

            // Coleta todos os campos trigger únicos
            var triggerFields = {};
            $dependentFields.each(function () {
                var triggerKey = $(this).data('depends-on-field');
                if (!triggerFields[triggerKey]) {
                    triggerFields[triggerKey] = [];
                }
                triggerFields[triggerKey].push($(this));
            });

            // Para cada campo trigger, escuta mudanças
            $.each(triggerFields, function (triggerKey) {
                var $triggerWrapper = $container.find('.gvn-field[data-field-key="' + triggerKey + '"]');
                if (!$triggerWrapper.length) return;

                var $triggerInput = $triggerWrapper.find('select, input').first();
                if (!$triggerInput.length) return;

                $triggerInput.on('change input', function () {
                    self.evaluatePersonTypeDeps($container, triggerKey, $(this).val());
                });

                // Avaliar no carregamento inicial
                self.evaluatePersonTypeDeps($container, triggerKey, $triggerInput.val());
            });
        },

        evaluatePersonTypeDeps: function ($container, triggerKey, triggerValue) {
            var $dependents = $container.find('.gvn-field[data-depends-on-field="' + triggerKey + '"]');

            $dependents.each(function () {
                var $field = $(this);
                var requiredValue = $field.data('depends-on-value');
                var origRequired = $field.data('orig-required') === 1 || $field.data('orig-required') === '1';
                var $input = $field.find('input, select, textarea').first();

                if (String(triggerValue) === String(requiredValue)) {
                    // Mostrar
                    $field.slideDown(200);
                    $input.prop('disabled', false);
                    if (origRequired) {
                        $input.prop('required', true);
                    }
                } else {
                    // Ocultar (desabilita para não ser enviado no submit)
                    $field.slideUp(200);
                    $input.prop('required', false).prop('disabled', true).val('');
                }
            });
        },

        /* ============================
           Máscaras de Input (dinâmicas)
           ============================ */

        bindMasks: function () {
            var masks = {
                cpf: function (val) {
                    val = val.replace(/\D/g, '').substring(0, 11);
                    if (val.length > 9) return val.replace(/(\d{3})(\d{3})(\d{3})(\d{1,2})/, '$1.$2.$3-$4');
                    if (val.length > 6) return val.replace(/(\d{3})(\d{3})(\d{1,3})/, '$1.$2.$3');
                    if (val.length > 3) return val.replace(/(\d{3})(\d{1,3})/, '$1.$2');
                    return val;
                },
                cnpj: function (val) {
                    val = val.toUpperCase().replace(/[^A-Z0-9]/g, '').substring(0, 14);
                    // Only the first 12 positions may contain letters; check digits stay numeric.
                    val = val.substring(0, 12) + val.substring(12).replace(/\D/g, '');
                    if (val.length > 12) return val.replace(/([A-Z0-9]{2})([A-Z0-9]{3})([A-Z0-9]{3})([A-Z0-9]{4})(\d{1,2})/, '$1.$2.$3/$4-$5');
                    if (val.length > 8) return val.replace(/([A-Z0-9]{2})([A-Z0-9]{3})([A-Z0-9]{3})([A-Z0-9]{1,4})/, '$1.$2.$3/$4');
                    if (val.length > 5) return val.replace(/([A-Z0-9]{2})([A-Z0-9]{3})([A-Z0-9]{1,3})/, '$1.$2.$3');
                    if (val.length > 2) return val.replace(/([A-Z0-9]{2})([A-Z0-9]{1,3})/, '$1.$2');
                    return val;
                },
                phone: function (val) {
                    val = val.replace(/\D/g, '').substring(0, 11);
                    if (val.length > 10) return val.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
                    if (val.length > 6) return val.replace(/(\d{2})(\d{4})(\d{1,4})/, '($1) $2-$3');
                    if (val.length > 2) return val.replace(/(\d{2})(\d{1,5})/, '($1) $2');
                    return val;
                },
                cep: function (val) {
                    val = val.replace(/\D/g, '').substring(0, 8);
                    if (val.length > 5) return val.replace(/(\d{5})(\d{1,3})/, '$1-$2');
                    return val;
                },
                date: function (val) {
                    val = val.replace(/\D/g, '').substring(0, 8);
                    if (val.length > 4) return val.replace(/(\d{2})(\d{2})(\d{1,4})/, '$1/$2/$3');
                    if (val.length > 2) return val.replace(/(\d{2})(\d{1,2})/, '$1/$2');
                    return val;
                },
                rg: function (val) {
                    // RG pode terminar em X (dígito verificador). Preserva o X final.
                    var hasX = /x/i.test(val);
                    val = val.replace(/\D/g, '').substring(0, hasX ? 8 : 9);
                    if (hasX && val.length === 8) return val.replace(/(\d{2})(\d{3})(\d{3})/, '$1.$2.$3') + '-X';
                    if (val.length > 8) return val.replace(/(\d{2})(\d{3})(\d{3})(\d{1})/, '$1.$2.$3-$4');
                    if (val.length > 5) return val.replace(/(\d{2})(\d{3})(\d{1,3})/, '$1.$2.$3');
                    if (val.length > 2) return val.replace(/(\d{2})(\d{1,3})/, '$1.$2');
                    return val;
                }
            };

            $(document).on('input', '.gvn-field[data-mask] input, .gvn-field[data-mask] textarea, #gvn-participants input[data-participant-field="cpf"]', function () {
                var maskType = this.dataset.participantField === 'cpf' ? 'cpf' : $(this).closest('.gvn-field').data('mask');
                if (maskType && masks[maskType]) {
                    $(this).val(masks[maskType]($(this).val()));
                }
            });
        },

        /* ============================
           ViaCEP - Preenchimento automático
           (v1.13.0 — proxy server-side,
            normalização, lock e consistência)
           ============================ */

        _lastCep: '',
        _cepRetries: 0,
        _maxRetries: 1,
        _addressLockedFields: [],
        _cepEnsureResolved: false,

        bindViaCEP: function () {
            var self = this;

            $(document).on('input', '.gvn-field[data-mask="cep"] input, #billing_postcode', function () {
                var raw = $(this).val().replace(/\D/g, '');

                if (raw.length === 8 && raw !== self._lastCep) {
                    self._lastCep = raw;
                    self._cepRetries = 0;
                    self.fetchCEP(raw, $(this));
                }

                // Limpar locks se CEP foi apagado ou alterado para menos de 8 dígitos.
                if (raw.length < 8) {
                    self.unlockAddressFields();
                    // Permite reconsultar o mesmo CEP após apagar.
                    self._lastCep = '';
                }
            });

            // Permitir desbloquear campos clicando no ícone de edição
            $(document).on('click', '.gvn-field__unlock-btn', function (e) {
                e.preventDefault();
                var fieldKey = $(this).closest('.gvn-field').data('field-key');
                self.unlockField(fieldKey);
            });
        },

        /**
         * Consulta CEP via proxy server-side (com cache no backend).
         * `onDone`, quando informado, roda uma única vez ao final da última
         * tentativa (sucesso ou falha) — usado pela garantia de submit.
         */
        fetchCEP: function (cep, $input, onDone) {
            var self = this;
            var $field = $input.closest('.gvn-field');

            $field.addClass('gvn-field--loading');
            self.removeViaCEPMessage($field);

            $.ajax({
                url: gvn_checkout_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'gvn_cep_lookup',
                    nonce: gvn_checkout_params.nonce,
                    cep: cep
                },
                timeout: 12000,
                success: function (response) {
                    if (response.success) {
                        self.fillAddressFromCEP(response.data, $field);
                    } else {
                        var msg = response.data && response.data.message ? response.data.message : 'CEP não encontrado.';
                        self.showViaCEPMessage($field, msg, 'error');
                    }
                    if (onDone) onDone(!!response.success);
                },
                error: function () {
                    // Retry uma vez em caso de falha de rede
                    if (self._cepRetries < self._maxRetries) {
                        self._cepRetries++;
                        setTimeout(function () {
                            self.fetchCEP(cep, $input, onDone);
                        }, 1500);
                        return;
                    }
                    self.showViaCEPMessage($field, 'Erro ao consultar o CEP. Tente novamente.', 'error');
                    if (onDone) onDone(false);
                },
                complete: function () {
                    $field.removeClass('gvn-field--loading');
                }
            });
        },

        /**
         * Preenche os campos de endereço com dados normalizados do servidor.
         */
        fillAddressFromCEP: function (data, $cepField) {
            var self = this;

            var mapping = {
                'billing_address_1':    data.logradouro || '',
                'billing_neighborhood': data.bairro || '',
                'billing_city':         data.cidade || '',
                'billing_state':        data.uf || ''
            };

            var filled = 0;
            var fieldsToLock = [];

            $.each(mapping, function (fieldKey, value) {
                if (value && self.setCheckoutFieldValue(fieldKey, value)) {
                    filled++;
                    fieldsToLock.push(fieldKey);
                }
            });

            // Lock campos preenchidos automaticamente (UF, cidade, bairro)
            var lockableFields = ['billing_city', 'billing_state', 'billing_neighborhood'];
            for (var i = 0; i < lockableFields.length; i++) {
                if (fieldsToLock.indexOf(lockableFields[i]) !== -1) {
                    self.lockField(lockableFields[i]);
                }
            }

            if (filled > 0) {
                // Mensagem de sucesso
                var successMsg = 'Endereço preenchido automaticamente.';

                // Alerta de inconsistência CEP ↔ UF
                if (data.consistente === false && data.uf_esperada) {
                    successMsg += ' ⚠ A UF retornada (' + data.uf + ') difere da esperada (' + data.uf_esperada + ') para este CEP.';
                    self.showViaCEPMessage($cepField, successMsg, 'warning');
                } else {
                    self.showViaCEPMessage($cepField, successMsg, 'success');
                }

                // Foco no campo "número" se existir
                self.focusFieldAfterCEP();
            }
        },

        /**
         * Foca no campo billing_number após preenchimento automático.
         */
        focusFieldAfterCEP: function () {
            var focusTargets = ['billing_number', 'billing_address_2'];
            for (var i = 0; i < focusTargets.length; i++) {
                var $wrapper = $('.gvn-fields-dynamic .gvn-field[data-field-key="' + focusTargets[i] + '"]');
                if ($wrapper.length && $wrapper.is(':visible')) {
                    var $input = $wrapper.find('input, textarea').first();
                    if ($input.length) {
                        setTimeout(function () { $input.focus(); }, 300);
                        return;
                    }
                }
            }
        },

        /**
         * Trava um campo de endereço preenchido via CEP (readonly + botão de unlock).
         */
        lockField: function (fieldKey) {
            var $wrapper = $('.gvn-fields-dynamic .gvn-field[data-field-key="' + fieldKey + '"]');
            if (!$wrapper.length) return;

            var $input = $wrapper.find('input, select, textarea').first();
            if (!$input.length) return;

            $input.prop('readonly', true);
            $wrapper.addClass('gvn-field--cep-locked');

            // Adicionar botão de destravamento se ainda não existir
            if (!$wrapper.find('.gvn-field__unlock-btn').length) {
                var $btn = $('<button type="button" class="gvn-field__unlock-btn" title="Editar manualmente">✎</button>');
                $wrapper.find('.gvn-field__label').append($btn);
            }

            if (this._addressLockedFields.indexOf(fieldKey) === -1) {
                this._addressLockedFields.push(fieldKey);
            }
        },

        /**
         * Destrava um campo específico.
         */
        unlockField: function (fieldKey) {
            var $wrapper = $('.gvn-fields-dynamic .gvn-field[data-field-key="' + fieldKey + '"]');
            if (!$wrapper.length) return;

            var $input = $wrapper.find('input, select, textarea').first();
            $input.prop('readonly', false);
            $wrapper.removeClass('gvn-field--cep-locked');
            $wrapper.find('.gvn-field__unlock-btn').remove();

            var idx = this._addressLockedFields.indexOf(fieldKey);
            if (idx !== -1) {
                this._addressLockedFields.splice(idx, 1);
            }
        },

        /**
         * Destrava todos os campos de endereço.
         */
        unlockAddressFields: function () {
            var self = this;
            var fields = self._addressLockedFields.slice();
            for (var i = 0; i < fields.length; i++) {
                self.unlockField(fields[i]);
            }
        },

        /**
         * Define o valor de um campo do checkout (visível ou hidden).
         * Retorna true se o campo foi encontrado e preenchido.
         */
        setCheckoutFieldValue: function (fieldKey, value) {
            // Tentar campo dinâmico (renderizado pelo template)
            var $wrapper = $('.gvn-fields-dynamic .gvn-field[data-field-key="' + fieldKey + '"]');
            if ($wrapper.length) {
                var $input = $wrapper.find('input, select, textarea').first();
                if ($input.length) {
                    if ($input.is(':radio')) {
                        $wrapper.find('input:radio').each(function () {
                            $(this).prop('checked', String(this.value) === String(value));
                        }).trigger('change');
                        return true;
                    }
                    // Destravar temporariamente se estiver locked
                    var wasReadonly = $input.prop('readonly');
                    if (wasReadonly) $input.prop('readonly', false);
                    $input.val(value).trigger('change');
                    if (wasReadonly) $input.prop('readonly', true);
                    return true;
                }
            }

            // Tentar campo hidden ou nativo do WooCommerce
            var $hidden = $('input[name="' + fieldKey + '"]');
            if ($hidden.length) {
                $hidden.val(value).trigger('change');
                return true;
            }

            // Tentar por ID
            var $byId = $('#' + fieldKey);
            if ($byId.length) {
                $byId.val(value).trigger('change');
                return true;
            }

            return false;
        },

        showViaCEPMessage: function ($field, message, type) {
            this.removeViaCEPMessage($field);
            var cssClass = 'gvn-viacep-msg--success';
            if (type === 'error') cssClass = 'gvn-viacep-msg--error';
            if (type === 'warning') cssClass = 'gvn-viacep-msg--warning';

            // Cria o container e injeta a mensagem como texto (não HTML) para evitar XSS.
            var $msg = $('<div class="gvn-viacep-msg ' + cssClass + '"></div>').hide();
            $msg.text(message);
            $field.append($msg);
            $msg.slideDown(150);

            if (type === 'success') {
                setTimeout(function () {
                    $msg.slideUp(150, function () { $(this).remove(); });
                }, 4000);
            }
            if (type === 'warning') {
                setTimeout(function () {
                    $msg.slideUp(150, function () { $(this).remove(); });
                }, 8000);
            }
        },

        removeViaCEPMessage: function ($field) {
            $field.find('.gvn-viacep-msg').remove();
        },

        /* ============================
           CEP: garantia de endereço no submit
           ============================ */

        /**
         * Garante a consulta ViaCEP antes do POST do checkout.
         *
         * O preenchimento automático só dispara no evento `input` do CEP.
         * Quando o CEP chega sem digitação (autofill do navegador, restauração
         * de dados, scripts de gateway), rua e UF permanecem vazios e o gateway
         * rejeita o pedido com erro genérico. Esta captura de submit consulta o
         * CEP uma única vez e só então deixa o pedido seguir.
         */
        bindCEPEnsure: function () {
            var self = this;
            this._bindCEPEnsureForm();
            $(document.body).on('updated_checkout', function () {
                self._bindCEPEnsureForm();
            });
        },

        /**
         * Vincula o listener de submit ao formulário atual (idempotente).
         * Registrado após o bindSteps para que a validação de etapas tenha
         * prioridade e o submit inválido não dispare consulta desnecessária.
         */
        _bindCEPEnsureForm: function () {
            var self = this;
            var form = document.querySelector('form[name=checkout]');
            if (!form || form.gvnCepEnsureBound) {
                return;
            }
            form.gvnCepEnsureBound = true;

            form.addEventListener('submit', function (event) {
                if (self._cepEnsureResolved || !self.addressNeedsCEPPrefill()) {
                    return;
                }

                event.preventDefault();
                event.stopImmediatePropagation();
                self._cepEnsureResolved = true;

                var $cep = $(form).find('#billing_postcode, .gvn-field[data-mask="cep"] input').first();
                var cep = ($cep.val() || '').replace(/\D/g, '');
                self._cepRetries = 0;
                self.fetchCEP(cep, $cep, function () {
                    // Reenvia o submit real: validação de etapas e o handler do
                    // WooCommerce rodam com o endereço completo. O guard acima
                    // deixa esta segunda passada seguir direto — mesmo quando a
                    // consulta falha, o servidor devolve mensagem clara.
                    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                    self._cepEnsureResolved = false;
                });
            }, true);
        },

        /**
         * Verifica se há CEP válido (8 dígitos, país BR) sem o endereço
         * completo: rua ou UF vazios em campos presentes no formulário.
         */
        addressNeedsCEPPrefill: function () {
            var $form = $('form[name=checkout]');
            if (!$form.length) {
                return false;
            }

            var $cep = $form.find('#billing_postcode, .gvn-field[data-mask="cep"] input').first();
            if (!$cep.length) {
                return false;
            }

            var cep = ($cep.val() || '').replace(/\D/g, '');
            if (cep.length !== 8) {
                return false;
            }

            var $country = $form.find('select[name="billing_country"], input[name="billing_country"]').first();
            if ($country.length && String($country.val() || '').trim().toUpperCase() !== 'BR') {
                return false;
            }

            var need = false;
            var $address = $form.find('[name="billing_address_1"]').first();
            var $state = $form.find('[name="billing_state"]').first();

            if ($address.length && String($address.val() || '').trim() === '') {
                need = true;
            }
            if ($state.length && String($state.val() || '').trim() === '') {
                need = true;
            }

            return need;
        }
    };

    $(document).ready(function () {
        GVNCheckout.init();
    });

    $(document.body).on('updated_checkout', function () {
        GVNCheckout.showFirstGatewayFields();
        GVNCheckout.refreshConditionalFields();
    });

})(jQuery);
