const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');

const codigo = fs.readFileSync(path.join(__dirname, '../web/app.js'), 'utf8');
const codigoExplorar = fs.readFileSync(path.join(__dirname, '../web/explorar.js'), 'utf8');
const codigoProduto = fs.readFileSync(path.join(__dirname, '../web/produto.js'), 'utf8');
const codigoFavoritos = fs.readFileSync(path.join(__dirname, '../web/favoritos.js'), 'utf8');
const codigoTema = fs.readFileSync(path.join(__dirname, '../web/tema.js'), 'utf8');

// DOM mínimo para testar o comportamento do frontend sem dependências externas.
function node(tag = '') {
    return {
        tag, children: [], hidden: false, textContent: '',
        prepend(...items) { this.children.unshift(...items); },
        append(...items) {
            for (const item of items) {
                if (item.parent) item.parent.children = item.parent.children.filter(filho => filho !== item);
                item.parent = this;
                this.children.push(item);
            }
        },
        after(...items) {
            if (!this.parent) return;
            const indice = this.parent.children.indexOf(this);
            for (const item of items) {
                if (item.parent) item.parent.children = item.parent.children.filter(filho => filho !== item);
                item.parent = this.parent;
            }
            this.parent.children.splice(indice + 1, 0, ...items);
        },
        querySelector(seletor) {
            return this.children.find(item => seletor.startsWith('.')
                ? item.className?.split(' ').includes(seletor.slice(1)) : item.tag === seletor) ?? null;
        },
        replaceChildren(...items) { this.children = items; },
        setAttribute(key, value) { this[key] = value; },
        addEventListener(evento, callback) { this[evento] = callback; },
        focus() { this.focado = true; },
        remove() { this.parent.children = this.parent.children.filter(item => item !== this); },
    };
}

test('alterna o tema e restaura a preferência em outra página', () => {
    const dados = new Map();
    const localStorage = {
        getItem: chave => dados.get(chave),
        setItem: (chave, valor) => dados.set(chave, valor),
    };
    function abrirPagina() {
        const botao = node('button');
        botao.hidden = true;
        const documento = new EventTarget();
        documento.documentElement = { dataset: {} };
        documento.getElementById = () => botao;
        vm.runInNewContext(codigoTema, { document: documento, window: new EventTarget(), localStorage, Event });
        documento.dispatchEvent(new Event('DOMContentLoaded'));
        return { tema: documento.documentElement.dataset, botao };
    }
    const primeira = abrirPagina();
    assert.equal(primeira.tema.tema, 'escuro');
    assert.equal(primeira.botao.hidden, false);
    primeira.botao.click();
    assert.equal(primeira.tema.tema, 'claro');
    assert.equal(primeira.botao['aria-pressed'], 'true');
    const segunda = abrirPagina();
    assert.equal(segunda.tema.tema, 'claro');
    segunda.botao.click();
    assert.equal(segunda.tema.tema, 'escuro');
    assert.equal(segunda.botao['aria-pressed'], 'false');
});

async function executar(resposta, falha = false, consultar, radar = {}) {
    const estado = node();
    const produtos = node();
    const destaque = node();
    const busca = { value: '', addEventListener(_evento, callback) { this.alterar = callback; } };
    const ordem = { ...busca };
    const total = node();
    const maisOfertas = node('button');
    const categoria = {
        value: '',
        addEventListener(evento, callback) {
            assert.equal(evento, 'change');
            this.alterar = callback;
        },
    };
    const contexto = vm.createContext({
        URL, URLSearchParams, Intl, AbortSignal, AbortController, setTimeout, clearTimeout,
        document: { createElement: node, getElementById: id => ({ ...radar, estado, produtos, categoria, destaque, busca, ordem, 'total-ofertas': total, 'mais-ofertas': maisOfertas })[id] },
        fetch: async (url, opcoes) => {
            if (consultar) return consultar(url, opcoes);
            assert.equal(url, '/api/produtos.php?page=1' + (radar['radar-total'] ? '&home=1' : ''));
            if (falha) throw new Error('Falha de rede');
            return { ok: true, json: async () => resposta };
        },
    });
    vm.runInContext(codigo, contexto);
    vm.runInContext(codigoExplorar, contexto);
    await new Promise(resolve => setImmediate(resolve));
    return { estado, produtos, categoria, destaque, contexto, busca, ordem, total, maisOfertas };
}

test('radar separa a verificação da atualização das ofertas', async () => {
    const radar = Object.fromEntries(['radar-total', 'radar-verificacao', 'radar-atualizacao',
        'movimentacoes-lista', 'movimentacoes'].map(id => [id, node()]));
    const dados = { atualizacao: '2026-12-17 06:31:03', ultima_verificacao: '2026-12-17 09:01:23',
        produtos: [{ id: '1', nome: 'SSD', preco: '100', visto_em: '2026-12-17 06:31:03' }] };
    await executar(dados, false, undefined, radar);
    assert.equal(radar['radar-verificacao'].textContent, '17/12/2026 às 09h01 (Manaus)');
    assert.equal(radar['radar-atualizacao'].textContent, '17/12/2026 às 06h31 (Manaus)');
    await executar({ produtos: [] }, false, undefined, radar);
    assert.equal(radar['radar-verificacao'].textContent, 'Indisponível');
    assert.equal(radar['radar-atualizacao'].textContent, 'Indisponível');
});

test('carrega ofertas em lotes e reinicia a lista após a busca com debounce', async () => {
    const lista = Array.from({ length: 27 }, (_, i) => ({ id: `${i + 1}`, nome: `SSD ${i + 1}`, preco: '100' }));
    const requisicoes = [];
    const { produtos, maisOfertas, busca, total } = await executar(null, false, url => {
        requisicoes.push(url);
        const params = new URL(url, 'https://localhost').searchParams;
        const inicio = (Number(params.get('page')) - 1) * 24;
        const itens = lista.filter(p => p.nome.includes(params.get('busca') || ''));
        return { ok: true, json: async () => ({ total: itens.length, produtos: itens.slice(inicio, inicio + 24) }) };
    });
    assert.equal(produtos.children.length, 24);
    assert.equal(maisOfertas.hidden, false);
    const primeiroCard = produtos.children[0];
    await maisOfertas.click();
    assert.equal(produtos.children.length, 27);
    assert.equal(produtos.children[0], primeiroCard);
    assert.equal(produtos.children[24].querySelector('h2').children[0].focado, true);
    assert.equal(maisOfertas.hidden, true);
    busca.value = 'SSD 2';
    busca.alterar();
    assert.equal(produtos.children.length, 27);
    await new Promise(resolve => setTimeout(resolve, 220));
    assert.deepEqual(requisicoes, ['/api/produtos.php?page=1', '/api/produtos.php?page=2', '/api/produtos.php?page=1&busca=SSD+2']);
    assert.equal(total.textContent, '9 ofertas');
    assert.equal(produtos.children.length, 9);
});

test('tentar novamente na página 2 durante o debounce não mistura catálogos', async () => {
    const urls = [];
    const { produtos, busca, estado, maisOfertas } = await executar(null, false, url => {
        urls.push(url);
        if (url.includes('page=2')) throw new Error('sem rede');
        const novo = url.includes('busca=SSD');
        return { ok: true, json: async () => ({
            total: novo ? 1 : 2, produtos: [{ nome: novo ? 'SSD' : 'CPU', preco: '100' }],
        }) };
    });
    await maisOfertas.click();
    const repetir = estado.querySelector('button');
    assert.ok(repetir);
    busca.value = 'SSD';
    busca.alterar();
    await repetir.click();
    await new Promise(resolve => setTimeout(resolve, 220));
    assert.deepEqual(urls, ['/api/produtos.php?page=1', '/api/produtos.php?page=2', '/api/produtos.php?page=1&busca=SSD']);
    assert.equal(produtos.children.length, 1);
    assert.equal(produtos.children[0].querySelector('h2').textContent, 'SSD');
});

test('envia busca e ordenação juntas ao servidor', async () => {
    const { produtos, busca, ordem, total } = await executar(null, false, url => {
        if (url === '/api/produtos.php?page=1') return { ok: true, json: async () => ({ produtos: [] }) };
        assert.equal(url, '/api/produtos.php?page=1&busca=memoria&ordem=menor');
        return { ok: true, json: async () => ({ produtos: [
            { nome: 'Memória RAM B', preco: '100' },
            { nome: 'Memória RAM A', preco: '200' },
        ] }) };
    });
    busca.value = 'memoria';
    busca.alterar();
    ordem.value = 'menor';
    await ordem.alterar();
    assert.deepEqual(Array.from(produtos.children, card => card.querySelector('h2').textContent),
        ['Memória RAM B', 'Memória RAM A']);
    assert.equal(total.textContent, '2 ofertas');
});

test('renderiza produto como texto e mantém os centavos', async () => {
    const { estado, produtos, contexto } = await executar({ produtos: [{
        nome: '<script>alert(1)</script>', loja: 'Kabum', categoria: 'SSD',
        preco: '1149.99', disponivel: true, url: 'https://www.kabum.com.br/produto/621162',
    }] });
    assert.equal(estado.hidden, true);
    const card = produtos.children[0];
    assert.equal(card.querySelector('h2').textContent, '<script>alert(1)</script>');
    assert.match(card.querySelector('.preco').textContent, /1\.149,99/);
    assert.equal(card.querySelector('.data-atualizacao').textContent, 'Data de atualização indisponível');
    assert.equal(card.querySelector('.acoes-oferta').querySelector('.oferta-loja-link').rel, 'noopener noreferrer');
    assert.equal(vm.runInContext("linkSeguro('javascript:alert(1)')", contexto), null);
});

test('mostra estado vazio quando a API retorna lista vazia', async () => {
    const { estado, produtos } = await executar({ produtos: [] });
    assert.equal(estado.hidden, false);
    assert.equal(estado.children[0].textContent, 'Nenhuma oferta disponível');
    assert.equal(produtos.children.length, 0);
});

test('favoritos consulta um lote e preserva a ordem, inclusive com produto ausente', async () => {
    const { contexto } = await executar({ produtos: [] });
    const chamadas = [];
    const lista = node();
    const estado = node();
    contexto.document.getElementById = id => ({
        'estado-favoritos': estado, 'favoritos-lista': lista, 'importar-favoritos': node(),
    })[id];
    contexto.localStorage = { getItem: () => '{"1":null,"2":null,"3":null}' };
    contexto.fetch = async url => {
        chamadas.push(url);
        const dados = url === '/api/favoritos' ? { autenticado: false } : {
            produtos: [{ id: '3', nome: 'SSD', loja: 'Pichau', visto_em: '2026-12-24 09:30:00' }, { id: '1', nome: 'CPU' }],
        };
        return { ok: true, json: async () => dados };
    };
    vm.runInContext(codigoFavoritos, contexto);
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(chamadas, ['/api/favoritos', '/api/produto.php?ids=1,2,3']);
    assert.equal(estado.hidden, true);
    assert.equal(lista.children[0].children[0].querySelector('h2').children[0].textContent, 'CPU');
    assert.match(lista.children[1].children[0].textContent, /Produto 2 temporariamente indisponível/);
    assert.equal(lista.children[2].children[0].querySelector('h2').children[0].textContent, 'SSD');
    assert.match(lista.children[2].children[0].querySelector('.data-atualizacao').textContent,
        /24\/12\/2026 às 09h30.*Confirme o preço e o estoque na Pichau/);
});

test('o card alterna favoritos no mesmo armazenamento da página de detalhes', async () => {
    const { contexto } = await executar({ produtos: [] });
    let dado = '{}';
    contexto.fetch = async url => {
        assert.equal(url, '/api/favoritos');
        return { ok: true, json: async () => ({ autenticado: false }) };
    };
    contexto.localStorage = {
        getItem: () => dado,
        setItem: (_, valor) => { dado = valor; },
    };
    vm.runInContext(codigoFavoritos, contexto);
    const card = vm.runInContext("criarCard({ id: '123', nome: 'SSD', preco: '100' })", contexto);
    const controle = card.querySelector('.acoes-oferta').querySelector('.favorito-compacto');
    const botao = controle.querySelector('button');
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(botao['aria-pressed'], 'false');
    botao.click();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(botao['aria-pressed'], 'true');
    assert.deepEqual(JSON.parse(dado), { 123: null });
    botao.click();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(botao['aria-pressed'], 'false');
    assert.deepEqual(JSON.parse(dado), {});
});

test('favorita e desfavorita na conta sem alterar os dados do navegador', async () => {
    const { contexto } = await executar({ produtos: [] });
    const operacoes = [];
    contexto.URLSearchParams = URLSearchParams;
    contexto.localStorage = {
        getItem: () => '{"123":80}',
        setItem: () => assert.fail('A conta n?o deve sobrescrever o favorito local'),
    };
    contexto.fetch = async (url, opcoes) => {
        assert.equal(url, '/api/favoritos');
        if (!opcoes.method) {
            return { ok: true, json: async () => ({ autenticado: true, csrf: 'token', ids: [] }) };
        }
        assert.equal(opcoes.method, 'POST');
        assert.equal(opcoes.body.get('csrf'), 'token');
        assert.deepEqual(opcoes.body.getAll('produtos[]'), ['123']);
        const acao = opcoes.body.get('acao');
        operacoes.push(acao);
        return { ok: true, json: async () => ({ ids: acao === 'salvar' ? ['123'] : [] }) };
    };
    vm.runInContext(codigoFavoritos, contexto);
    const controle = vm.runInContext("criarControleFavorito('123')", contexto);
    const botao = controle.querySelector('button');
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(botao['aria-pressed'], 'false');
    botao.click();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(botao['aria-pressed'], 'true');
    botao.click();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(botao['aria-pressed'], 'false');
    assert.deepEqual(operacoes, ['salvar', 'remover']);
});

test('filtra pela API, descarta resposta atrasada e exibe preço original e desconto', async () => {
    const pendentes = new Map();
    const { categoria, estado, produtos } = await executar(null, false, (url, { signal }) => {
        if (url === '/api/produtos.php?page=1') return { ok: true, json: async () => ({ produtos: [] }) };
        return new Promise(resolve => pendentes.set(url, { resolve, signal }));
    });
    categoria.value = 'GPU';
    const gpu = categoria.alterar();
    categoria.value = 'SSD';
    const ssd = categoria.alterar();
    const anterior = pendentes.get('/api/produtos.php?page=1&categoria=GPU');
    assert.equal(anterior.signal.aborted, true);
    pendentes.get('/api/produtos.php?page=1&categoria=SSD').resolve({
        ok: true,
        json: async () => ({ produtos: [{
            nome: 'SSD de teste', loja: 'Kabum', categoria: 'SSD', preco: '100.00',
            preco_original: '125.00', desconto_pct: 20, disponivel: true,
        }] }),
    });
    await ssd;
    anterior.resolve({ ok: true, json: async () => ({ produtos: [] }) });
    await gpu;
    assert.equal(estado.hidden, true);
    const comparacao = produtos.children[0].children.find(item => item.className === 'comparacao');
    assert.equal(comparacao.children[0].tag, 'del');
    assert.match(comparacao.children[0].textContent, /125,00/);
    assert.equal(produtos.children[0].querySelector('.desconto').textContent, '↓ 20% · Desconto da oferta');
});

test('mostra mensagem genérica quando a requisição falha', async () => {
    const { estado, produtos } = await executar(null, true);
    assert.equal(estado.role, 'alert');
    assert.equal(estado.children[0].textContent, 'Não foi possível carregar os produtos');
    assert.equal(produtos.children.length, 0);
});

test('usa deeplink Awin válido do mesmo produto e mantém o atributo de link patrocinado', async () => {
    const original = 'https://www.kabum.com.br/produto/621162';
    const afiliado = 'https://www.awin1.com/cread.php?' + new URLSearchParams({
        awinmid: '17729', awinaffid: '0', ued: original,
    });
    const { produtos } = await executar({ produtos: [{
        nome: 'SSD de teste', loja: 'Kabum', categoria: 'SSD', preco: '100.00',
        disponivel: true, url: original, url_afiliado: afiliado,
    }] });
    const link = produtos.children[0].querySelector('.acoes-oferta').querySelector('.oferta-loja-link');
    assert.equal(link.href, afiliado);
    assert.equal(link.rel, 'sponsored noopener noreferrer');
    assert.equal(produtos.children[0].children.some(item => /comissão/i.test(item.textContent)), false);
    assert.equal(produtos.children[0].children.some(item => item.className === 'estoque'), false);
});

test('links de afiliado inválidos usam a URL original segura', async () => {
    const original = 'https://www.kabum.com.br/produto/621162';
    const base = 'https://www.awin1.com/cread.php?awinmid=17729&awinaffid=0&ued=';
    for (const afiliado of [null, 'javascript:alert(1)',
        base + encodeURIComponent('https://example.com/produto/621162'),
        base + encodeURIComponent('https://www.kabum.com.br/produto/999'),
        base.replace('17729', '999') + encodeURIComponent(original),
        base + encodeURIComponent(original) + '&awinaffid=123',
        base.replace('www.awin1.com', 'www.awin1.com.evil.example') + encodeURIComponent(original),
    ]) {
        const { produtos } = await executar({ produtos: [{
            nome: 'SSD', loja: 'Kabum', categoria: 'SSD', preco: '100.00',
            disponivel: true, url: original, url_afiliado: afiliado,
        }] });
        assert.equal(produtos.children[0].querySelector('.acoes-oferta').querySelector('.oferta-loja-link').href, original);
    }
});

test('o título do card abre a página do produto', async () => {
    const { produtos } = await executar({ produtos: [{
        id: '42', nome: 'GPU de teste', loja: 'Kabum', categoria: 'GPU',
        url_detalhes: '/produto/42/gpu-de-teste',
        preco: '200.00', disponivel: true,
    }] });
    assert.equal(produtos.children[0].querySelector('h2').children[0].href, '/produto/42/gpu-de-teste');
});

test('exibe a foto da KaBuM e volta ao ícone quando a imagem falha ou vem de outro domínio', async () => {
    const url = 'https://images.kabum.com.br/produtos/fotos/42/ssd.jpg';
    const { produtos } = await executar({ produtos: [
        { nome: 'SSD', preco: '200', imagem_url: url },
        { nome: 'GPU', preco: '500', imagem_url: 'https://example.test/gpu.jpg' },
    ] });
    const [oferta, outraOferta] = produtos.children;
    const moldura = oferta.querySelector('.foto-produto');
    const foto = moldura.querySelector('img');
    assert.equal(foto.src, url);
    assert.equal(foto.loading, 'lazy');
    assert.equal(foto.decoding, 'async');
    assert.equal(foto.alt, '');
    assert.equal(outraOferta.querySelector('.foto-produto').children.length, 0);
    foto.error();
    assert.equal(moldura.children.length, 0);
});

test('o card Pichau usa o destino direto e somente fotos do CDN da loja', async () => {
    const url = 'https://www.pichau.com.br/ssd-teste';
    const foto = 'https://media.pichau.com.br/ssd.jpg';
    const oferta = { nome: 'SSD', loja: 'Pichau', preco: '100', url, imagem_url: foto,
        url_afiliado: 'https://www.awin1.com/cread.php?awinmid=17729&awinaffid=123&ued=' + encodeURIComponent('https://www.kabum.com.br/produto/1') };
    const { produtos } = await executar({ produtos: [
        { ...oferta, visto_em: '2026-12-24 09:30:00' }, { ...oferta, imagem_url: 'https://images.kabum.com.br/ssd.jpg' },
    ] });
    const [primeiro, segundo] = produtos.children;
    const link = primeiro.querySelector('.acoes-oferta').querySelector('.oferta-loja-link');
    assert.equal(link.href, url);
    assert.equal(link.rel, 'noopener noreferrer');
    assert.equal(primeiro.querySelector('.foto-produto').querySelector('img').src, foto);
    assert.match(primeiro.querySelector('.data-atualizacao').textContent, /24\/12\/2026 às 09h30 \(Manaus\).*Confirme o preço e o estoque na Pichau/);
    assert.match(segundo.querySelector('.data-atualizacao').textContent, /Data do último registro indisponível/);
    assert.equal(segundo.querySelector('.foto-produto').querySelector('img'), null);
});

test('converte a imagem HTTP do feed da Awin para o CDN HTTPS permitido', async () => {
    const caminho = '/produtos/fotos/42/ssd.jpg';
    const { produtos } = await executar({ produtos: [
        { nome: 'SSD', preco: '200', imagem_url: 'http://images5.kabum.com.br' + caminho },
        { nome: 'GPU', preco: '500', imagem_url: 'http://images5.kabum.com.br.example.test' + caminho },
        { nome: 'RAM', preco: '100', imagem_url: 'http://images5.kabum.com.br:8080' + caminho },
    ] });
    const fotos = produtos.children.map(card => card.querySelector('.foto-produto').querySelector('img'));
    assert.equal(fotos[0].src, 'https://images.kabum.com.br' + caminho);
    assert.equal(fotos[1], null);
    assert.equal(fotos[2], null);
});

test('o destaque usa a primeira oferta da API com os links reais de detalhes e loja', async () => {
    const url = 'https://www.kabum.com.br/produto/42';
    const oferta = { id: '42', nome: 'SSD de teste', categoria: 'SSD', preco: '250.15', url,
        url_detalhes: '/produto/42/ssd-de-teste', visto_em: '2026-11-27 00:30:40' };
    const { destaque, produtos } = await executar({ produtos: [
        oferta, { ...oferta, id: '43', nome: 'Segunda oferta' },
    ] });
    const [texto] = destaque.children;
    assert.equal(destaque.hidden, false);
    assert.equal(texto.children[1].textContent, oferta.nome);
    assert.match(texto.children[2].textContent, /250,15/);
    assert.equal(texto.children[3].textContent, 'Última atualização: 27/11/2026 às 00h30 (Manaus)');
    const acoes = texto.children.find(item => item.className === 'home-destaque-acoes');
    assert.equal(acoes.children[0].href, '/produto/42/ssd-de-teste');
    assert.equal(acoes.children[1].href, url);
    assert.equal(produtos.children.length, 2);
});

async function executarDetalhe(historico, falhaChart = false, ofertas = [], falharPrimeiraConsulta = false, seloPreco = null) {
    const ids = [
        'estado-produto', 'detalhes', 'historico', 'estado-historico',
        'precos-registrados', 'registros', 'grafico', 'grafico-precos', 'preco-alvo',
        'estatisticas-historico', 'menor-preco', 'variacao-preco',
    ];
    const elementos = Object.fromEntries(ids.map(id => [id, { ...node(), hidden: id !== 'estado-produto' }]));
    const principal = node('main');
    const graficos = [];
    const scripts = [];
    const cabecalho = node('head');
    if (falhaChart) {
        cabecalho.append = script => {
            scripts.push(script.src);
            script.parent = cabecalho;
            cabecalho.children.push(script);
            queueMicrotask(() => script.error());
        };
    }
    const contexto = vm.createContext({
        URL, Intl, AbortSignal,
        criarControleFavorito: () => node('button'),
        criarFormularioAlerta: () => node('form'),
        window: { location: { href: 'http://localhost/produto/42/ssd-de-teste' } },
        document: {
            head: cabecalho,
            addEventListener() {},
            querySelector: seletor => seletor === 'main' ? principal : null,
            getElementById: id => elementos[id],
            createElement: node,
            createDocumentFragment: () => node(),
        },
        fetch: async url => {
            assert.equal(url, '/api/produto.php?id=42&comparar=1');
            if (falharPrimeiraConsulta) {
                falharPrimeiraConsulta = false;
                return { ok: false, status: 503 };
            }
            return { ok: true, json: async () => ({
                produto: {
                    nome: 'GPU de teste', loja: 'Kabum', categoria: 'GPU', preco: '200.05',
                    disponivel: true, url: 'https://www.kabum.com.br/produto/42',
                },
                historico, ofertas, selo_preco: seloPreco,
            }) };
        },
        Chart: falhaChart ? undefined : class {
            constructor(canvas, configuracao) { graficos.push({ canvas, configuracao }); }
        },
    });
    vm.runInContext(codigo, contexto);
    await vm.runInContext(codigoProduto, contexto);
    return { elementos, graficos, scripts, principal };
}

test('repete a consulta do produto e devolve o foco ao conteúdo', async () => {
    const { elementos, principal } = await executarDetalhe([], false, [], true);
    const estado = elementos['estado-produto'];
    assert.equal(estado.role, 'alert');
    assert.equal(estado.children[0].textContent, 'Não foi possível carregar o produto');
    await estado.querySelector('button').click();
    assert.equal(estado.hidden, true);
    assert.equal(principal.focado, true);
});

test('exibe selo de bom preço quando a API retorna o indicador', async () => {
    const selo = { nivel: 'bom_preco', rotulo: 'Bom preço', janela_dias: 30, media: '250.00', economia_pct: 20, amostras: 4 };
    const { elementos } = await executarDetalhe([], false, [], false, selo);
    const compra = elementos.detalhes.children[1].children[1];
    assert.match(compra.querySelector('.selo-bom-preco').textContent, /Bom preço.*20% abaixo da média de 30 dias.*250,00/);
    const semSelo = await executarDetalhe([], false, [], false, null);
    assert.equal(semSelo.elementos.detalhes.children[1].children[1].querySelector('.selo-bom-preco'), null);
});

test('oferece comparação nos detalhes quando há mais de uma loja', async () => {
    for (const ofertas of [[{ loja: 'Kabum' }], [{ loja: 'Kabum' }, { loja: 'Terabyte' }]]) {
        const { elementos } = await executarDetalhe([], false, ofertas);
        const acoes = elementos.detalhes.children[1].children[1].querySelector('.acoes');
        const comparar = acoes.children.find(item => item.textContent === 'Comparar lojas');
        assert.equal(comparar?.href, ofertas.length > 1 ? '/comparador/42' : undefined);
    }
});

test('comparação exibe data do último registro para ofertas da Pichau', async () => {
    const area = node('div');
    const contexto = vm.createContext({
        URL, Intl, AbortSignal,
        window: { location: { href: 'http://localhost/comparador/42/ssd-de-teste' } },
        document: {
            addEventListener() {},
            querySelector: () => null,
            getElementById: id => id === 'comparacao-produto' ? area : { ...node(), hidden: id !== 'estado-produto' },
            createElement: node,
        },
        fetch: async () => ({ ok: true, json: async () => ({
            produto: { nome: 'SSD', loja: 'Kabum', categoria: 'SSD', preco: '200.00', disponivel: true,
                url: 'https://www.kabum.com.br/produto/42' },
            historico: [],
            ofertas: [
                { loja: 'Pichau', preco: '180.00', url: 'https://www.pichau.com.br/ssd-teste',
                    url_afiliado: null, visto_em: '2026-12-24 09:30:00' },
                { loja: 'Kabum', preco: '200.00', url: 'https://www.kabum.com.br/produto/42',
                    url_afiliado: null, visto_em: '2026-12-24 10:00:00' },
            ],
        }) }),
    });
    vm.runInContext(codigo, contexto);
    await vm.runInContext(codigoProduto, contexto);
    const lista = area.children.find(item => item.tag === 'section' && item.querySelector('.comparacao-lista'))
        .querySelector('.comparacao-lista');
    const [pichau, kabum] = lista.children;
    assert.equal(pichau.querySelector('.rotulo').textContent, 'Menor preço registrado');
    assert.match(pichau.querySelector('.data-atualizacao').textContent, /24\/12\/2026 às 09h30 \(Manaus\).*Confirme o preço e o estoque na Pichau/);
    assert.equal(kabum.querySelector('.rotulo').textContent, 'Preço registrado');
    assert.equal(kabum.querySelector('.data-atualizacao'), null);
});

test('preenche o gráfico e a tabela com os preços registrados e mantém o link da loja', async () => {
    const { elementos, graficos } = await executarDetalhe([
        { data: '2026-11-16 08:00:00', preco: '225.99' },
        { data: '2026-11-18 09:00:00', preco: '200.05' },
    ]);
    const [titulo, grade] = elementos.detalhes.children;
    assert.equal(titulo.children[1].tag, 'h1');
    const acoes = grade.children[1].querySelector('.acoes');
    assert.equal(grade.children[1].querySelector('.categoria').textContent, 'Preço nesta loja');
    assert.equal(acoes.children[0].href, 'https://www.kabum.com.br/produto/42');
    assert.match(elementos['estatisticas-historico'].textContent, /200,05/);
    const pontos = graficos[0].configuracao.data.datasets[0].data;
    assert.equal(pontos[0].x, Date.UTC(2026, 10, 16, 8));
    assert.equal(pontos[0].y, 225.99);
    assert.equal(pontos[1].y, 200.05);
    assert.equal(elementos.registros.hidden, false);
    assert.match(elementos['precos-registrados'].children[0].children[1].children[1].textContent, /200,05/);
});

test('exibe mensagem quando o produto não tem histórico', async () => {
    const { elementos, graficos, scripts } = await executarDetalhe([], true);
    assert.equal(graficos.length, 0);
    assert.equal(scripts.length, 0);
    assert.equal(elementos.grafico.hidden, true);
    assert.match(elementos['estado-historico'].textContent, /não há preços registrados/);
});

test('carrega Chart.js sob demanda e abre a tabela quando o script falha', async () => {
    const { elementos, scripts } = await executarDetalhe([{ data: '2026-11-16 08:00:00', preco: '225.99' }], true);
    assert.deepEqual(scripts, ['/vendor/chart.umd.min.js']);
    assert.equal(elementos.grafico.hidden, true);
    assert.equal(elementos.registros.open, true);
    assert.match(elementos['estado-historico'].textContent, /Consulte os preços na tabela/);
});
