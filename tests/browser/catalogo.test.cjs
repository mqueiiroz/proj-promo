const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');

const raiz = path.resolve(__dirname, '../..');
const itens = ['GPU', 'SSD'].map((categoria, i) => ({
    id: String(i+1), nome: categoria + ' Teste', loja: 'Kabum', categoria,
    preco_atual: '800.00', preco_original: '1000.00', desconto_pct: 20,
    preco_referencia: '1000.00', origem_referencia: 'loja', disponivel: true,
    url: 'https://www.kabum.com.br/produto/' + (i+1), url_detalhes: '/produto/' + (i+1) + '/teste',
    visto_em: '2026-01-01 12:00:00', precos_recentes: [1000, 800],
}));

function renderizar(caminho) {
    const script = `
        $caminho = $argv[1];
        $autenticado = false;
        $nomeProduto = "GPU Teste";
        $idProduto = "1";
        $tokenMontagem = "";
        $produtoMeta = $caminho === "/produto" ? [
            "id"=>"1", "url"=>"/produto/1/teste", "loja"=>"Kabum", "nome"=>$nomeProduto,
            "preco"=>"800.00", "disponivel"=>true, "imagem"=>null
        ] : null;
        $_SERVER["REQUEST_URI"] = $caminho;
        require $caminho === "/montar-pc" ? "app/montagem-pagina.php" : "app/paginas.php";
    `;
    return execFileSync('php', ['-r', script, caminho], { cwd: raiz, encoding: 'utf8' });
}

test('catálogo, favoritos e histórico em celular e desktop', async t => {
    const browser = await chromium.launch({channel: process.env.PW_CHANNEL || undefined});
    t.after(() => browser.close());
    const paginas = new Map(['/explorar', '/favoritos', '/produto', '/montar-pc'].map(p => [p, renderizar(p)]));
    for (const width of [390, 1440]) await t.test(String(width), async t => {
        const page = await browser.newPage({ viewport: {width, height: 900} });
        t.after(() => page.close());
        page.setDefaultTimeout(7000);
        const erros = [], lotes = [];
        page.on('pageerror', e => erros.push(e.message));
        await page.route('**/*', route => {
            const {origin, pathname: p, searchParams: q} = new URL(route.request().url());
            if (origin !== 'https://radar.invalid') return route.abort();
            const pagina = paginas.get(p === '/produto/1/teste' ? '/produto' : p);
            if (pagina) return route.fulfill({contentType:'text/html; charset=utf-8', body:pagina});
            if (/^\/(?:vendor\/|fonts\/)?[\w.-]+\.(js|css|woff2|svg|png)$/.test(p))
                return route.fulfill({path:path.join(raiz, 'web', p)});
            const json = dados => route.fulfill({json:dados});
            if (p === '/api/produtos.php') {
                const produtos = itens.filter(item => (!q.get('categoria') || item.categoria === q.get('categoria'))
                    && item.nome.toLowerCase().includes((q.get('busca') || '').toLowerCase()));
                return json({produtos, total:produtos.length, lojas:['Kabum']});
            }
            if (p === '/api/favoritos') return json({autenticado:false});
            if (p === '/api/montagens') return json({
                autenticado:false, montagens:[], consultado_em:'2026-01-02T12:00:00Z',
                pecas:[{...itens[0], categoria:q.get('categoria'), nome:'Peça teste', preco:'800.00'}]
            });
            if (p === '/api/cupons') return json({agora:'2026-01-01 12:00:00', cupons:[]});
            if (p === '/api/produto.php' && q.has('ids')) {
                lotes.push(q.get('ids'));
                return json({produtos:itens.filter(item => q.get('ids').split(',').includes(item.id))});
            }
            if (p === '/api/produto.php' && q.get('id') === '1') return json({
                produto:itens[0], historico:[{preco:1000,data:'2026-01-01 12:00:00'}, {preco:800,data:'2026-01-02 12:00:00'}]
            });
            return route.fulfill({status:204});
        });
        const ir = rota => page.goto('https://radar.invalid' + rota);
        await ir('/explorar');
        await page.locator('#produtos .controle-favorito button').nth(1).waitFor();
        await page.fill('#busca', 'SSD');
        await page.locator('#produtos h2').filter({hasText:'GPU Teste'}).waitFor({state:'detached'});
        await page.locator('#produtos h2').filter({hasText:'SSD Teste'}).waitFor();
        await page.fill('#busca', '');
        await page.selectOption('#categoria', 'GPU');
        if (await page.locator('#aplicar-filtros').count()) await page.click('#aplicar-filtros');
        await page.locator('#produtos h2').filter({hasText:'GPU Teste'}).waitFor();
        assert.equal(await page.locator('#produtos h2').count(), 1);
        await page.click('#produtos .controle-favorito button');
        await page.locator('#produtos button[aria-pressed=true]').waitFor();
        await ir('/favoritos');
        await page.locator('#favoritos-lista').getByText('GPU Teste', {exact:true}).first().waitFor();
        assert.deepEqual(lotes, ['1']);
        await ir('/produto/1/teste');
        await page.locator('#historico').waitFor();
        assert.match(await page.locator('#estatisticas-historico').innerText(), /800/);
        await ir('/montar-pc');
        await page.getByRole('button', {name:/^Escolher /}).first().click();
        await page.click('.montagem-resultado button');
        await page.locator('.montagem-peca-nome', {hasText:'Peça teste'}).waitFor();
        assert.match(await page.locator('.montagem-peca-valor').first().innerText(), /800/);
        await page.click('.montagem-peca-remover');
        await page.locator('.montagem-peca-nome').waitFor({state:'detached'});
        assert.deepEqual(erros, []);
    });
});
