// Run: node --test tests/checkout-cep-ensure.test.cjs
//
// Garantia de endereço completo no submit: quando o CEP chega sem digitação
// (autofill, restauração, scripts de gateway), rua/UF ficam vazios e o pedido
// ia parar no gateway com erro genérico. O listener de submit captura, consulta
// o ViaCEP uma única vez e só então deixa o POST seguir.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');

const source = fs.readFileSync(path.join(__dirname, '../assets/js/gvn-checkout.js'), 'utf8');

// Extrai um método completo (`nome: function () { ... }`) do arquivo de
// produção, contando chaves balanceadas.
function extractMethod(name) {
    const start = source.indexOf(name + ': function');
    assert.notStrictEqual(start, -1, 'Método ausente em gvn-checkout.js: ' + name);
    let depth = 0;
    let i = source.indexOf('{', start);
    for (; i < source.length; i++) {
        if (source[i] === '{') depth++;
        else if (source[i] === '}') {
            depth--;
            if (depth === 0) return source.slice(start, i + 1);
        }
    }
    assert.fail('Chaves desbalanceadas ao extrair: ' + name);
}

const METHOD_NAMES = ['bindCEPEnsure', '_bindCEPEnsureForm', 'addressNeedsCEPPrefill'];

// Dublê mínimo de DOM/jQuery para os métodos extraídos.
// `null` em um campo significa "input ausente no formulário".
function harness({ cep = '89295-121', country = 'BR', address1 = '', state = '' } = {}) {
    const field = (value) => (value === null ? null : { val: value });
    const cepInput = field(cep);
    const countryInput = field(country);
    const addressInput = field(address1);
    const stateInput = field(state);

    const bySelector = {
        '#billing_postcode, .gvn-field[data-mask="cep"] input': cepInput,
        'select[name="billing_country"], input[name="billing_country"]': countryInput,
        '[name="billing_address_1"]': addressInput,
        '[name="billing_state"]': stateInput
    };

    const form = {
        gvnCepEnsureBound: false,
        listeners: [],
        redispatches: [],
        addEventListener(type, handler) { this.listeners.push(handler); },
        dispatchEvent(event) {
            this.redispatches.push(event);
            this.listeners.forEach((handler) => handler(event));
            return true;
        },
        fire(event) { this.listeners.forEach((handler) => handler(event)); }
    };

    const body = {
        events: {},
        on(event, handler) { this.events[event] = handler; return this; }
    };

    class Query {
        constructor(items) { this.items = Array.isArray(items) ? items : [items]; }
        get length() { return this.items.filter(Boolean).length; }
        first() { return new Query(this.items[0]); }
        val() { const item = this.items[0]; return item ? item.val : undefined; }
        find(selector) { return new Query(bySelector[selector]); }
        on(event, handler) { body.events[event] = handler; return this; }
    }

    function $(value) {
        if (value === 'form[name=checkout]' || value === form) return new Query(form);
        if (value === body) return new Query(body);
        return new Query([]);
    }

    const fetchCalls = [];
    const self = {
        _cepEnsureResolved: false,
        _cepRetries: 0,
        fetchCEP(cepValue, $input, onDone) { fetchCalls.push({ cep: cepValue, onDone }); }
    };

    const sandbox = {
        $,
        document: { querySelector: () => form, body },
        Event: class Event {
            constructor(type, init) {
                this.type = type;
                this.defaultPrevented = false;
                Object.assign(this, init || {});
            }
        }
    };

    const methods = vm.runInNewContext(
        '({' + METHOD_NAMES.map(extractMethod).join(',') + '})',
        sandbox
    );
    Object.assign(self, methods);
    self.bindCEPEnsure();

    const submitEvent = () => ({
        type: 'submit',
        defaultPrevented: false,
        stopped: false,
        preventDefault() { this.defaultPrevented = true; },
        stopImmediatePropagation() { this.stopped = true; }
    });

    return {
        form, body, self, fetchCalls, submitEvent,
        fields: { cep: cepInput, country: countryInput, address1: addressInput, state: stateInput }
    };
}

test('submit com CEP e endereço incompleto consulta ViaCEP antes de prosseguir', () => {
    const h = harness({ cep: '89295-121', country: 'BR', address1: '', state: '' });
    const event = h.submitEvent();
    h.form.fire(event);

    assert.ok(event.defaultPrevented, 'submit deve ser interceptado');
    assert.ok(event.stopped, 'propagação deve parar antes do handler do WooCommerce');
    assert.equal(h.fetchCalls.length, 1);
    assert.equal(h.fetchCalls[0].cep, '89295121', 'CEP enviado à consulta sem máscara');

    // Consulta resolvendo: ViaCEP preenche rua e UF.
    h.fields.address1.val = 'Rua do Seminário';
    h.fields.state.val = 'SC';
    h.fetchCalls[0].onDone(true);

    assert.equal(h.form.redispatches.length, 1, 'submit deve ser reenviado após a consulta');
    assert.equal(h.form.redispatches[0].type, 'submit');
    assert.equal(h.form.redispatches[0].defaultPrevented, false, 'reenvio não pode ser interceptado de novo');
    assert.equal(h.self._cepEnsureResolved, false, 'guard deve ser resetado para a próxima submissão');
});

test('endereço completo com CEP válido passa direto pelo submit', () => {
    const h = harness({ cep: '89295-121', country: 'BR', address1: 'Rua do Seminário', state: 'SC' });
    const event = h.submitEvent();
    h.form.fire(event);

    assert.equal(event.defaultPrevented, false);
    assert.equal(h.fetchCalls.length, 0, 'nenhuma consulta quando nada falta');
    assert.equal(h.form.redispatches.length, 0);
});

test('CEP incompleto não dispara consulta no submit', () => {
    const h = harness({ cep: '8929', country: 'BR', address1: '', state: '' });
    const event = h.submitEvent();
    h.form.fire(event);

    assert.equal(event.defaultPrevented, false);
    assert.equal(h.fetchCalls.length, 0);
});

test('país fora do BR não dispara consulta de CEP', () => {
    const h = harness({ cep: '89295-121', country: 'US', address1: '', state: '' });
    const event = h.submitEvent();
    h.form.fire(event);

    assert.equal(event.defaultPrevented, false);
    assert.equal(h.fetchCalls.length, 0);
});

test('sem inputs de rua/UF no formulário não há o que preencher', () => {
    const h = harness({ cep: '89295-121', country: 'BR', address1: null, state: null });
    const event = h.submitEvent();
    h.form.fire(event);

    assert.equal(event.defaultPrevented, false);
    assert.equal(h.fetchCalls.length, 0);
});

test('falha da consulta reenvia o submit sem entrar em loop', () => {
    const h = harness({ cep: '89295-121', country: 'BR', address1: '', state: '' });
    const event = h.submitEvent();
    h.form.fire(event);
    assert.equal(h.fetchCalls.length, 1);

    // Consulta falhou: rua/UF continuam vazios e o pedido segue para o
    // servidor, que devolve mensagem clara em vez do erro genérico.
    h.fetchCalls[0].onDone(false);

    assert.equal(h.form.redispatches.length, 1, 'submit deve ser reenviado mesmo com a falha');
    assert.equal(h.form.redispatches[0].defaultPrevented, false, 'reenvio não pode gerar nova interceptação');
    assert.equal(h.fetchCalls.length, 1, 'nenhuma segunda consulta no mesmo submit');
    assert.equal(h.self._cepEnsureResolved, false, 'guard resetado após o reenvio');
});

test('rebind em updated_checkout é idempotente', () => {
    const h = harness({ cep: '89295-121', country: 'BR', address1: '', state: '' });
    h.body.events.updated_checkout();
    h.self.bindCEPEnsure();
    h.body.events.updated_checkout();

    assert.equal(h.form.listeners.length, 1, 'apenas um listener de submit no formulário');

    const event = h.submitEvent();
    h.form.fire(event);
    assert.equal(h.fetchCalls.length, 1, 'listener único mantém o comportamento esperado');
});
