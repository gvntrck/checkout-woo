const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const test = require('node:test');

const root = path.join(__dirname, '..');
const fixture = (layout, count = 1, courses = '') => execFileSync(process.platform === 'win32' ? 'wsl' : 'php',
    [...(process.platform === 'win32' ? ['php'] : []), 'tests/fixtures/quantity.php', layout, String(count), courses],
    { cwd: root, encoding: 'utf8' });

test('quantity changes request checkout refresh; totals and participants stay in sync in both layouts', {
    skip: !process.env.GVN_PLAYWRIGHT_PATH && 'Defina GVN_PLAYWRIGHT_PATH para usar Playwright já instalado.'
}, async () => {
    const { chromium } = require(process.env.GVN_PLAYWRIGHT_PATH);
    const browser = await chromium.launch({ headless: true, executablePath: process.env.GVN_CHROMIUM_PATH });
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const styles = ['gvn-checkout.css', 'gvn-checkout-layout-split.css', 'gvn-participants.css']
            .map(file => fs.readFileSync(path.join(root, 'assets/css', file), 'utf8')).join('\n');
        for (const layout of ['classic', 'split']) {
            await page.setContent(`<style>${styles}</style>${fixture(layout, 1, 'two-courses')}`);
            await page.addScriptTag({ path: path.join(root, 'vendor/phpunit/php-code-coverage/src/Report/Html/Renderer/Template/js/jquery.min.js') });
            await page.evaluate(() => {
                window.gvn_checkout_params = {};
                window.quantityUpdates = 0;
                jQuery(document.body).on('update_checkout', () => window.quantityUpdates++);
            });
            await page.addScriptTag({ path: path.join(root, 'assets/js/gvn-checkout.js') });
            await page.addScriptTag({ path: path.join(root, 'assets/js/gvn-participants.js') });
            await page.waitForFunction(() => window.jQuery && jQuery.isReady);
            const inputs = page.locator('.gvn-quantity');
            const input = inputs.first();
            assert.equal(await input.inputValue(), '1');
            await input.fill('3');
            await input.evaluate(node => node.blur());
            assert.equal(await page.evaluate(() => window.quantityUpdates), 1);
            await inputs.last().fill('0');
            await inputs.last().evaluate(node => node.blur());
            assert.equal(await page.evaluate(() => window.quantityUpdates), 2);
            const refreshed = fixture(layout, 3);
            await page.evaluate(html => {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                for (const selector of ['#gvn-quantity-state', '#gvn-order-items', '#gvn-order-totals', '#gvn-split-headline-total', '#gvn-participants', '#gvn-participants-intent']) {
                    const current = document.querySelector(selector);
                    if (current) current.replaceWith(doc.querySelector(selector));
                }
                jQuery(document.body).trigger('updated_checkout');
            }, refreshed);
            assert.equal(await inputs.count(), 1);
            assert.equal(await page.locator('.gvn-quantity-row label').count(), 1);
            assert.equal(await input.getAttribute('min'), '1');
            assert.equal(await input.inputValue(), '3');
            assert.equal(await page.locator('.gvn-participants__person').count(), 3);
            assert.match(await page.locator('#gvn-order-items').innerText(), /× 3/);
            assert.match(await page.locator('#gvn-order-totals').innerText(), /297,00/);
            if (layout === 'split') {
                assert.match(await page.locator('#gvn-split-headline-total').innerText(), /297,00/);
            }
            // A rejected server update restores the accepted quantity, not a misleading total.
            await input.fill('5');
            await input.dispatchEvent('change');
            await page.evaluate(() => jQuery(document.body).trigger('updated_checkout'));
            assert.equal(await input.inputValue(), '3');
            // An edit typed after the request started must not be overwritten.
            await input.fill('4');
            await input.dispatchEvent('change');
            await input.fill('6');
            await page.evaluate(() => jQuery(document.body).trigger('updated_checkout'));
            assert.equal(await input.inputValue(), '6');
            await input.fill('0');
            const before = await page.evaluate(() => window.quantityUpdates);
            await input.dispatchEvent('change');
            assert.equal(await page.evaluate(() => window.quantityUpdates), before);
            assert.equal(await input.inputValue(), '3');
            assert.match(await page.locator('.gvn-quantity-row [role="status"]').innerText(), /Mantenha pelo menos um curso/);
            for (const width of [320, 390, 768, 1280]) {
                await page.setViewportSize({ width, height: 1000 });
                assert.equal(await input.evaluate(node => {
                    const box = node.getBoundingClientRect();
                    return box.left >= 0 && box.right <= innerWidth + 1;
                }), true, `${layout} at ${width}px`);
            }
            if (process.env.GVN_QUANTITY_SCREENSHOT_DIR) {
                await page.screenshot({ path: path.join(process.env.GVN_QUANTITY_SCREENSHOT_DIR, `quantity-${layout}.png`), fullPage: true });
            }
        }
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});
