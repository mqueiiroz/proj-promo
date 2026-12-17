(() => {
    const painel = document.getElementById('cupons');
    const produto = painel.dataset.produto;
    const loja = document.getElementById('cupom-loja');
    const validade = document.getElementById('cupom-validade');
    const reais = new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'});
    const horario = valor => Date.parse(valor.replace(' ', 'T') + '-04:00');
    const data = valor => valor.slice(0, 10).split('-').reverse().join('/') + ' às ' + valor.slice(11, 16);
    let cupons = [];
    let diferenca = 0;
    let timer;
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
        const regras = [c.CATEGORIA, Number(c.PRECO_MINIMO) > 0 && 'A partir de ' + reais.format(c.PRECO_MINIMO), c.CONDICOES];
        artigo.append(criar('strong', c.VALOR == null ? 'Cupom da loja' : desconto + ' de desconto', 'desconto-cupom'),
            criar('h3', c.DESCRICAO), criar('p', regras.filter(Boolean).join(' · ')),
            criar('p', 'Sujeito a disponibilidade do lote de cupons.'),
            criar('small', 'Válido até ' + data(c.FIM) + ' (Manaus)'),
            criar('small', 'Conferido em ' + data(c.CONFERENCIA) + ' (Manaus)'),
            criar('code', c.CODIGO));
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

    function exibir() {
        clearTimeout(timer);
        const instante = agora();
        const limite = Number(validade?.value || 0) * 86400000;
        const ativos = cupons.filter(c => horario(c.FIM) > instante);
        const grupos = new Map();
        for (const c of ativos) {
            if (loja?.value && loja.value !== c.LOJA) continue;
            if (limite && horario(c.FIM) > instante + limite) continue;
            if (!grupos.has(c.LOJA)) grupos.set(c.LOJA, []);
            grupos.get(c.LOJA).push(c);
        }
        painel.replaceChildren();
        painel.hidden = Boolean(produto && !grupos.size);
        for (const [nome, lista] of grupos) {
            const grade = criar('div', '', 'grade-cupons');
            grade.append(...lista.map(cartao));
            painel.append(criar('h2', produto ? 'Cupons para este produto · ' + nome : nome), grade);
        }
        if (!produto && !grupos.size) {
            painel.append(criar('p', ativos.length ? 'Nenhum cupom para esses filtros. Tente outra loja ou validade.'
                : 'Nenhum cupom ativo no momento. Confira as ofertas enquanto isso.', 'mensagem'));
        }
        if (ativos.length) {
            const duracoes = ativos.map(c => horario(c.FIM) - instante);
            const proximo = Math.min(...duracoes.map(ms => limite && ms > limite ? ms - limite : ms));
            timer = setTimeout(exibir, Math.min(proximo + 1, 2147483647));
        }
    }

    async function carregar() {
        try {
            const resposta = await fetch('/api/cupons' + (produto ? '?produto=' + encodeURIComponent(produto) : ''),
                {signal: AbortSignal.timeout(12000)});
            if (!resposta.ok) throw new Error();
            const dados = await resposta.json();
            diferenca = horario(dados.agora) - Date.now();
            cupons = dados.cupons;
            if (loja) {
                const anterior = loja.value;
                loja.replaceChildren(new Option('Todas as lojas', ''));
                for (const nome of new Set(cupons.map(c => c.LOJA))) loja.add(new Option(nome, nome));
                loja.value = anterior;
                if (loja.selectedIndex < 0) loja.selectedIndex = 0;
            }
            exibir();
        } catch {
            if (produto) return;
            const tentar = criar('button', 'Tentar novamente', 'botao-secundario');
            tentar.addEventListener('click', carregar);
            painel.replaceChildren(criar('p', 'Não foi possível consultar os cupons.'), tentar);
        }
    }
    loja?.addEventListener('change', exibir);
    validade?.addEventListener('change', exibir);
    window.addEventListener('pageshow', evento => { if (evento.persisted) carregar(); });
    carregar();
})();
