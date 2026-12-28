const { test } = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

const agora = '2026-05-01 12:00:00';
const cupons = ['GPU', 'SSD'].map((categoria, i) => ({
    ID: String(i + 1), LOJA: 'Loja', CATEGORIAS: [categoria], ROTULOS: [categoria],
    CODIGO: 'CUPOM' + i, DESCRICAO: categoria, CONDICOES: '', VALOR: 10,
    FIM: i ? '2026-05-05 12:00:00' : '2026-05-01 12:01:00', CONFERENCIA: agora,
    URL_DESTINO: 'https://loja.invalid/'
}));

async function abrir(t, { falhar = false, produto = false } = {}) {
    const browser = await chromium.launch({ channel: process.env.PW_CHANNEL || undefined });
    t.after(() => browser.close());
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    page.setDefaultTimeout(5000);
    const erros = [];
    page.on('pageerror', erro => erros.push(erro.message));
    t.after(() => assert.deepEqual(erros, []));
    await page.clock.install();
    const filtros = '<select id="cupom-loja"></select><select id="cupom-validade"></select><select id="cupom-categoria"></select>';
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin !== 'https://radar.invalid') return route.abort();
        if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body:
            '<main><a href="/">Voltar</a>' + (produto ? '' : filtros) +
            '<section id="cupons" ' + (produto ? 'data-produto="123"' : '') + '></section></main>' });
        if (url.pathname !== '/api/cupons') return route.abort();
        if (falhar) {
            falhar = false;
            return route.fulfill({ status: 503 });
        }
        return route.fulfill({ json: { agora, cupons } });
    });
    await page.goto('https://radar.invalid/');
    await page.addScriptTag({ path: path.resolve(__dirname, '../../web/cupons.js') });
    await page.locator('#cupons[aria-busy="false"]').waitFor();
    return page;
}

test('erro mantém filtros bloqueados e nova tentativa devolve foco e filtragem', async t => {
    const page = await abrir(t, { falhar: true });
    const categoria = page.locator('#cupom-categoria');
    assert.equal(await categoria.isDisabled(), true);
    await categoria.dispatchEvent('change');
    await page.getByRole('alert').waitFor();
    await page.getByRole('button', { name: 'Tentar novamente' }).click();
    await page.locator('article').first().waitFor();
    assert.equal(await page.locator(':focus').textContent(), 'Copiar cupom');
    await categoria.selectOption('SSD');
    assert.deepEqual(await page.locator('code').allTextContents(), ['CUPOM1']);
});

test('expiração do cartão vizinho preserva o foco', async t => {
    const page = await abrir(t);
    const link = page.locator('article a').last();
    await link.focus();
    await page.clock.fastForward(61000);
    assert.deepEqual(await page.locator('code').allTextContents(), ['CUPOM1']);
    assert.ok(await link.evaluate(el => el === document.activeElement));
});

test('expiração do cartão em foco transfere a ação e depois retorna ao produto', async t => {
    const page = await abrir(t, { produto: true });
    await page.locator('button').first().focus();
    await page.clock.fastForward(61000);
    assert.equal(await page.locator(':focus').textContent(), 'Copiar cupom');
    await page.clock.fastForward(5 * 86400000);
    assert.equal(await page.locator('#cupons').isHidden(), true);
    assert.equal(await page.locator(':focus').textContent(), 'Voltar');
});
