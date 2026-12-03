const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const css = fs.readFileSync(path.join(__dirname, '../assets/css/gvn-checkout.css'), 'utf8');
const splitCss = fs.readFileSync(path.join(__dirname, '../assets/css/gvn-checkout-layout-split.css'), 'utf8');
// Classic WooCommerce notice geometry: the icon is absolutely positioned.
const wooCss = `
    .woocommerce-message, .woocommerce-error, .woocommerce-info {
        padding: 1em 2em 1em 3.5em; position: relative; list-style: none outside;
    }
    .woocommerce-message::before, .woocommerce-error::before, .woocommerce-info::before {
        content: ""; display: inline-block; position: absolute;
        top: 1em; left: 1.5em; width: 1em; height: 1em; background: currentColor;
    }
    .woocommerce-error li { list-style: none; padding-left: 0; margin-left: 0; }
`;

test('ícones dos avisos não sobrepõem o texto', {
    skip: !process.env.GVN_PLAYWRIGHT_PATH && 'Defina GVN_PLAYWRIGHT_PATH para usar Playwright já instalado.',
}, async () => {
    const { chromium } = require(process.env.GVN_PLAYWRIGHT_PATH);
    const browser = await chromium.launch({ headless: true, executablePath: process.env.GVN_CHROMIUM_PATH });
    try {
        const page = await browser.newPage();
        for (const layout of ['classic', 'split']) {
            for (const width of [320, 548, 1440]) {
                for (const scale of [1, 1.3]) {
                    await page.setViewportSize({ width, height: 900 });
                    await page.setContent(`<style>${wooCss}\n${css}\n${layout === 'split' ? splitCss : ''}</style>
                        <div class="gvn-checkout gvn-layout-${layout}" style="--gvn-font-scale:${scale}">
                            <div class="woocommerce-message" role="alert">Código de cupom aplicado com sucesso.</div>
                            <div class="woocommerce-info">Informe seus dados para continuar com a inscrição e concluir seu pedido.</div>
                            <ul class="woocommerce-error" role="alert"><li>Confira os campos obrigatórios para continuar com a inscrição.</li></ul>
                        </div>`);
                    const notices = await page.locator('.woocommerce-message, .woocommerce-info, .woocommerce-error').evaluateAll(nodes => nodes.map(node => {
                        const style = getComputedStyle(node);
                        const icon = getComputedStyle(node, '::before');
                        const range = document.createRange();
                        range.selectNodeContents(node.querySelector('li') || node);
                        const origin = node.getBoundingClientRect().left + parseFloat(style.borderLeftWidth);
                        return {
                            type: node.className,
                            iconRight: origin + parseFloat(icon.left) + parseFloat(icon.width),
                            textLeft: Math.min(...Array.from(range.getClientRects(), rect => rect.left)),
                        };
                    }));
                    for (const notice of notices) {
                        assert.ok(notice.textLeft >= notice.iconRight + 8,
                            `${layout} ${width}px escala ${scale}: ${notice.type} precisa separar ícone e texto (${JSON.stringify(notice)})`);
                    }
                }
            }
        }
    } finally {
        await browser.close();
    }
});
