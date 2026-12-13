# AGENTS.md — GVN Checkout for WooCommerce

## Projeto
Plugin de checkout customizado (shortcode `[gvn-checkout]`), PHP 7.4+, WooCommerce 7+.
Layout clássico canônico em `templates/checkout-template.php` — não mudar visual/comportamento dele sem motivo forte (há testes travando hooks e output).

## Versão
- Toda alteração funcional deve incrementar versão patch em `gvn-checkout.php`: cabeçalho `Version` e constante `GVN_CHECKOUT_VERSION` devem ficar iguais.

## Commit e push
- Após qualquer alteração no plugin, lembrar o usuário de fazer commit e push.
- Só executar commit e push quando o usuário autorizar; o lembrete não é autorização automática.

## ZIP obrigatório após alterações
- Após qualquer alteração neste repositório, gere o ZIP atualizado em `dist/` antes de encerrar a tarefa.
- No Windows, execute `powershell -ExecutionPolicy Bypass -File scripts/build-zip.ps1`.
- Confirme que `dist/gvn-checkout-{GVN_CHECKOUT_VERSION}.zip` foi gerado com a versão atual e informe o caminho ao usuário.
- Não considere a tarefa concluída sem o ZIP atualizado. Se o build falhar, informe o impedimento explicitamente.

## Layouts de checkout (seletor)
- Registro central: `src/Layouts/LayoutRegistry.php` (slugs `classic`, `split`).
- Novo layout = copiar `templates/checkout/layout-split.php` para `templates/checkout/layout-{slug}.php` + registrar (nativo ou via filtro `gvn_checkout_layouts`) + CSS/JS em `assets/`. Guia completo em `docs/adding-checkout-layout.md`.
- Contrato inegociável do template: `form[name=checkout]`, nonce, 15 hooks na ordem do clássico, `payment_method` + `payment_fields()`, IDs `#gvn-order-items`, `#gvn-order-totals`, `#payment`, `#place_order`, `#gvn-coupon-*`, `#gvn-bump-checkbox`, `#customer_details`.
- CSS do layout sempre escopado sob `.gvn-layout-{slug}`, sem CDN. Dívida consciente: blocos duplicados entre layouts; extrair `templates/checkout/partials/` ao criar o 3º.

## QA (via WSL — shell padrão é PowerShell sem PHP)
- `wsl bash -c 'cd <wsl-path> && php vendor/bin/phpunit --testsuite unit'`
- `php vendor/bin/phpstan analyse`, `bash scripts/syntax-check.sh`
- Após criar/mover classes PHP: `~/.local/bin/composer dump-autoload` antes do phpunit.
- phpcs está vermelho no repo inteiro (pré-existente); seguir o estilo local (4 espaços), não reformatar.
- Build de release no Windows: `powershell -ExecutionPolicy Bypass -File scripts/build-zip.ps1` (equivale ao `build-zip.sh`).

## Docs do repo
- `docs/adding-checkout-layout.md` — como criar layouts.
- `docs/adr/` — decisões de arquitetura; `docs/plans/` — planos.

## Regressão de contêineres CSS
- `wsl bash -c 'cd <wsl-path> && "/mnt/c/Program Files/nodejs/node.exe" --test tests/checkout-containers.test.cjs tests/checkout-steps.test.cjs'` valida geometria, isolamento e etapas. Os testes de contêineres exigem `GVN_PLAYWRIGHT_PATH` apontando para um módulo Playwright já instalado; `GVN_CHROMIUM_PATH` pode indicar o executável Chromium disponível. Sem Playwright informado, esses testes são explicitamente ignorados.
- No WSL deste ambiente, Node está disponível via `/mnt/c/Program\ Files/nodejs/node.exe`. Os testes estruturais não substituem homologação com temas e gateways reais.
