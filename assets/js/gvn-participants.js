/* global jQuery */
(function ($) {
    'use strict';
    // In-memory drafts only: do not persist participants' CPF/e-mail in browser storage.
    var drafts = {};

    function remember() {
        $('#gvn-participants input, #gvn-participants-intent input:checked').each(function () {
            if (this.name && this.type !== 'hidden') {
                drafts[this.name] = this.type === 'checkbox' ? (this.checked ? '1' : '0') : this.value;
            }
        });
    }

    function sync() {
        // CPF de cobrança disponível para herdar na primeira vaga: o campo
        // existe e não está oculto pelo tipo de pessoa (compra com CNPJ
        // desabilita o CPF do comprador).
        var $buyerCpf = $('#billing_cpf');
        var buyerHasCpf = $buyerCpf.length > 0 && !$buyerCpf.prop('disabled');

        $('#gvn-participants .gvn-participants__course').each(function () {
            var $course = $(this);
            var $intent = $('#gvn-participants-intent .gvn-participants__intent').filter(function () {
                return this.dataset.course === $course[0].dataset.course;
            });
            // Also accept an already-open 1.16.31 page during an update.
            var buyer = $intent.length ? $intent.find('input:checked').val() === '1' : $course.find('.gvn-participants__buyer').prop('checked') === true;
            var $first = $course.find('.gvn-participants__person').first();
            // Comprador sem CPF de cobrança (pessoa jurídica): apenas o CPF do
            // participante continua visível e habilitado na primeira vaga.
            var cpfNeeded = buyer && !buyerHasCpf;

            $first.find('.gvn-participants__buyer-note').prop('hidden', !buyer || cpfNeeded);
            $first.find('.gvn-participants__buyer-cnpj-note').prop('hidden', !cpfNeeded);
            $first.find('.gvn-participants__fields').prop('hidden', buyer && !cpfNeeded);
            $first.find('input').each(function () {
                var isCpf = this.dataset.participantField === 'cpf';
                var enabled = !buyer || (cpfNeeded && isCpf);
                $(this).prop('disabled', !enabled);
                $(this).prop('required', enabled && this.dataset.participantRequired === '1');
                $(this).closest('p').prop('hidden', buyer && !(cpfNeeded && isCpf));
            });
        });
    }

    $(function () {
        sync();
        remember();
        // billing_persontype/billing_cpf afetam a disponibilidade do CPF de
        // cobrança herdado pela primeira vaga (PF × PJ).
        $(document.body).on('input change', '#gvn-participants input, #gvn-participants-intent input, #billing_persontype, #billing_cpf', function () {
            remember();
            sync();
        });
        $(document.body).on('updated_checkout', function () {
            $('#gvn-participants input, #gvn-participants-intent input').each(function () {
                if (Object.prototype.hasOwnProperty.call(drafts, this.name)) {
                    if (this.type === 'radio') this.checked = drafts[this.name] === this.value;
                    else if (this.type === 'checkbox') this.checked = drafts[this.name] === '1';
                    else this.value = drafts[this.name];
                }
            });
            sync();
        });
        // Prevent hidden/disabled first-vacancy fields from interfering with native form validation.
        $(document.body).on('checkout_error', sync);
    });
})(jQuery);
