(() => {
    const painel = document.getElementById('cupons');
    const produto = painel.dataset.produto;
    const loja = document.getElementById('cupom-loja');
    const categoria = document.getElementById('cupom-categoria');
    const validade = document.getElementById('cupom-validade');
    const reais = new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'});
    const horario = valor => Date.parse(valor.replace(' ', 'T') + '-04:00');
    const data = valor => valor.slice(0, 10).split('-').reverse().join('/') + ' às ' + valor.slice(11, 16);
    let cupons = [];
    let diferenca = 0;
    let timer;
    let estado = 'inicial';
    const filtros = [loja, categoria, validade].filter(Boolean);
    const secoes = new Map();
    const cartoes = new WeakMap();
    const aviso = criar('p', '', 'mensagem');
    aviso.setAttribute('role', 'status');
    const agora = () => Date.now() + diferenca;

    function criar(tag, texto, classe) {
        const el = document.createElement(tag);
        if (texto) el.textContent = texto;
        if (classe) el.className = classe;
        return el;
    }

    function registrar(id, tipo) {
        fetch('/api/cupons', {
            method: 'POST', keepalive: true, headers: {'X-Radar': 'cupons'},
            body: new URLSearchParams({id, tipo})
        }).catch(() => {});
    }

    function cartao(c) {
        const artigo = criar('article', '', 'painel-claro cartao-cupom');
        const desconto = c.TIPO_DESCONTO === 'valor' ? reais.format(c.VALOR)
            : Number(c.VALOR).toLocaleString('pt-BR') + '%';
        const regras = [Number(c.PRECO_MINIMO) > 0 && 'A partir de ' + reais.format(c.PRECO_MINIMO),
            c.CONDICOES.startsWith(c.DESCRICAO) ? c.CONDICOES.slice(c.DESCRICAO.length).replace(/^[ ·.]+/, '') : c.CONDICOES];
        artigo.append(criar('small', c.ROTULOS.join(' · '), 'categorias-cupom'));
        artigo.append(criar('strong', c.VALOR == null ? 'Cupom da loja' : desconto + ' de desconto', 'desconto-cupom'),
            criar('h3', c.DESCRICAO), criar('p', regras.filter(Boolean).join(' · ')),
            criar('p', 'Sujeito a disponibilidade do lote de cupons.'),
            criar('small', 'Válido até ' + data(c.FIM) + ' (Manaus)'),
            criar('small', 'Conferido em ' + data(c.CONFERENCIA) + ' (Manaus)'));
        if (c.ESTIMATIVA) {
            const {preco, economia, total} = c.ESTIMATIVA;
            const resumo = criar('div', '', 'estimativa-cupom');
            resumo.append(criar('span', 'Preço atual ' + reais.format(preco)),
                criar('span', 'Economia possível de ' + reais.format(economia)),
                criar('strong', 'Preço estimado ' + reais.format(total)),
                criar('small', 'Sem frete. Confirme a aplicação do cupom e a forma de pagamento no carrinho.'));
            artigo.append(resumo);
        }
        artigo.append(criar('code', c.CODIGO));
        const copiar = criar('button', 'Copiar cupom', 'home-botao');
        const mensagem = criar('span');
        mensagem.setAttribute('role', 'status');
        copiar.addEventListener('click', async () => {
            if (horario(c.FIM) <= agora()) return exibir();
            try {
                await navigator.clipboard.writeText(c.CODIGO);
                mensagem.textContent = 'Código copiado!';
                registrar(c.ID, 'copiar');
            } catch {
                mensagem.textContent = 'Selecione o código acima e copie manualmente.';
            }
        });
        const abrir = criar('a', 'Ir para a loja', 'botao-secundario');
        abrir.href = c.URL_DESTINO;
        abrir.rel = 'sponsored noopener noreferrer';
        abrir.target = '_blank';
        abrir.addEventListener('click', evento => {
            if (horario(c.FIM) <= agora()) {
                evento.preventDefault();
                return exibir();
            }
            registrar(c.ID, 'loja');
        });
        const acoes = criar('div', '', 'acoes-cupom');
        acoes.append(copiar, abrir);
        artigo.append(acoes, mensagem);
        return artigo;
    }

    function sincronizar(pai, elementos) {
        const manter = new Set(elementos);
        for (const filho of [...pai.children]) if (!manter.has(filho)) filho.remove();
        elementos.forEach((el, i) => {
            if (!pai.children[i]) pai.append(el);
            else if (pai.children[i] !== el) pai.insertBefore(el, pai.children[i]);
        });
    }

    function exibir() {
        if (estado !== 'pronto') return;
        const foco = document.activeElement;
        const recuperar = painel.contains(foco);
        clearTimeout(timer);
        const instante = agora();
        const limite = Number(validade?.value || 0) * 86400000;
        const ativos = cupons.filter(c => horario(c.FIM) > instante);
        const grupos = new Map();
        for (const c of ativos) {
            if (loja?.value && loja.value !== c.LOJA) continue;
            if (categoria?.value && !c.CATEGORIAS.includes(categoria.value) && !c.CATEGORIAS.includes('GERAL')) continue;
            if (limite && horario(c.FIM) > instante + limite) continue;
            if (!grupos.has(c.LOJA)) grupos.set(c.LOJA, []);
            grupos.get(c.LOJA).push(c);
        }
        const elementos = [];
        painel.hidden = Boolean(produto && !grupos.size);
        for (const [nome, lista] of grupos) {
            if (!secoes.has(nome)) secoes.set(nome, [
                criar('h2', produto ? 'Cupons que podem se aplicar · ' + nome : nome),
                criar('div', '', 'grade-cupons')
            ]);
            const [titulo, grade] = secoes.get(nome);
            sincronizar(grade, lista.map(c => {
                if (!cartoes.has(c)) cartoes.set(c, cartao(c));
                return cartoes.get(c);
            }));
            elementos.push(titulo, grade);
        }
        if (!produto && !grupos.size) {
            aviso.textContent = ativos.length ? 'Nenhum cupom para esses filtros. Tente outra categoria, loja ou validade.'
                : 'Nenhum cupom ativo no momento. Confira as ofertas enquanto isso.';
            elementos.push(aviso);
        }
        sincronizar(painel, elementos);
        if (recuperar && document.activeElement !== foco) {
            (painel.querySelector('button') || loja || document.querySelector('main a[href]'))?.focus();
        }
        if (ativos.length) {
            const duracoes = ativos.map(c => horario(c.FIM) - instante);
            const proximo = Math.min(...duracoes.map(ms => limite && ms > limite ? ms - limite : ms));
            timer = setTimeout(exibir, Math.min(proximo + 1, 2147483647));
        }
    }

    async function carregar() {
        if (estado === 'carregando') return;
        estado = 'carregando';
        clearTimeout(timer);
        for (const filtro of filtros) filtro.disabled = true;
        painel.setAttribute('aria-busy', 'true');
        try {
            const resposta = await fetch('/api/cupons' + (produto ? '?produto=' + encodeURIComponent(produto) : ''),
                {signal: AbortSignal.timeout(12000)});
            if (!resposta.ok) throw new Error();
            const dados = await resposta.json();
            diferenca = horario(dados.agora) - Date.now();
            cupons = dados.cupons;
            if (categoria) {
                const anterior = categoria.value;
                const nomes = new Map();
                for (const c of cupons) c.CATEGORIAS.forEach((id, i) => nomes.set(id, c.ROTULOS[i]));
                categoria.replaceChildren(new Option('Todas as categorias', ''));
                for (const [id, nome] of [...nomes].sort((a,b) => a[1].localeCompare(b[1], 'pt-BR'))) {
                    categoria.add(new Option(nome, id));
                }
                categoria.value = nomes.has(anterior) ? anterior : '';
            }
            if (loja) {
                const anterior = loja.value;
                loja.replaceChildren(new Option('Todas as lojas', ''));
                for (const nome of new Set(cupons.map(c => c.LOJA))) loja.add(new Option(nome, nome));
                loja.value = anterior;
                if (loja.selectedIndex < 0) loja.selectedIndex = 0;
            }
            estado = 'pronto';
            for (const filtro of filtros) filtro.disabled = false;
            exibir();
        } catch {
            estado = 'erro';
            cupons = [];
            for (const filtro of filtros) filtro.disabled = true;
            if (produto) {
                if (painel.contains(document.activeElement)) document.querySelector('main a[href]')?.focus();
                painel.hidden = true;
                painel.replaceChildren();
                return;
            }
            const recuperar = painel.contains(document.activeElement);
            const tentar = criar('button', 'Tentar novamente', 'botao-secundario');
            tentar.addEventListener('click', carregar);
            const erro = criar('p', 'Não foi possível consultar os cupons.');
            erro.setAttribute('role', 'alert');
            painel.replaceChildren(erro, tentar);
            if (recuperar) tentar.focus();
        } finally {
            painel.setAttribute('aria-busy', 'false');
        }
    }
    loja?.addEventListener('change', exibir);
    categoria?.addEventListener('change', exibir);
    validade?.addEventListener('change', exibir);
    window.addEventListener('pageshow', evento => { if (evento.persisted) carregar(); });
    carregar();
})();
