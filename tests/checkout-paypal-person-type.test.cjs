const assert = require('node:assert/strict');
const path = require('node:path');
const test = require('node:test');

test('PayPal receives the numeric person type without changing the GVN field', {
    skip: !process.env.GVN_PLAYWRIGHT_PATH && 'Defina GVN_PLAYWRIGHT_PATH para usar Playwright já instalado.'
}, async () => {
    const { chromium } = require(process.env.GVN_PLAYWRIGHT_PATH);
    const browser = await chromium.launch({ headless: true, executablePath: process.env.GVN_CHROMIUM_PATH });
    const root = path.join(__dirname, '..');
    try {
        const page = await browser.newPage();
        await page.setContent(`
            <form class="woocommerce-checkout">
                <div class="gvn-fields-dynamic">
                    <select name="billing_persontype">
                        <option value=""></option>
                        <option value="pf" selected>Pessoa Física</option>
                        <option value="pj">Pessoa Jurídica</option>
                        <option value="2">Pessoa Jurídica (numérico)</option>
                    </select>
                </div>
            </form>
            <script>window.wc_bcdc_brasil_data = { checkout_field_mapping: { person_type: 'billing_persontype' } };</script>
        `);
        await page.addScriptTag({ path: path.join(root, 'vendor/phpunit/php-code-coverage/src/Report/Html/Renderer/Template/js/jquery.min.js') });
        await page.addScriptTag({ path: path.join(root, 'assets/js/gvn-checkout.js') });
        await page.waitForFunction(() => document.querySelector('[name="gvn_paypal_person_type"]'));

        const getValues = () => page.evaluate(() => {
            const form = document.querySelector('form.woocommerce-checkout');
            const mapping = window.wc_bcdc_brasil_data.checkout_field_mapping;
            const fields = new FormData(form);
            return [fields.get('billing_persontype'), fields.get(mapping.person_type)];
        });
        assert.deepEqual(await getValues(), ['pf', '1']);

        for (const [value, expected] of [['pj', '2'], ['2', '2'], ['', '']]) {
            await page.evaluate(value => {
                window.jQuery('[name="billing_persontype"]').val(value).trigger('change');
            }, value);
            assert.deepEqual(await getValues(), [value, expected]);
        }

        await page.evaluate(() => {
            window.jQuery('[name="billing_persontype"]').val('pf');
            window.jQuery(document.body).trigger('updated_checkout');
        });
        assert.deepEqual(await getValues(), ['pf', '1']);
    } finally {
        await browser.close();
    }
});
