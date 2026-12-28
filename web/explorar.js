"use strict";

const filtroCategoria = document.getElementById("categoria");
const buscaOfertas = document.getElementById("busca");
const filtroLoja = document.getElementById("filtro-loja");
const filtroFaixa = document.getElementById("faixa");
const filtroOrdem = document.getElementById("ordem");
const aplicarFiltros = document.getElementById("aplicar-filtros");
const gradeOfertas = document.getElementById("produtos");
const maisOfertas = document.getElementById("mais-ofertas");
const estadoOfertas = document.getElementById("estado");
const destaque = document.getElementById("destaque");
const radarTotal = document.getElementById("radar-total");
let requisicaoAtual;
let urlEmCarga;
let paginaExibida = 0;
let esperaBusca;
let lojaAplicada = "";
let faixaAplicada = "";
let categoriaAplicada = filtroCategoria.value;

function mostrarPagina(dados, pagina, home) {
    const total = dados.total ?? dados.produtos.length;
    const cards = dados.produtos.map(produto => criarCard(produto));
    document.getElementById("total-ofertas").textContent = total === 1 ? "1 oferta" : `${total} ofertas`;
    const quedas = document.getElementById("total-quedas");
    if (quedas) quedas.textContent = dados.quedas ? `${dados.quedas} com queda recente` : "";
    if (pagina === 1) {
        gradeOfertas.replaceChildren(...cards);
        renderizarDestaque(dados.produtos[0]);
    } else {
        gradeOfertas.append(...cards);
        cards[0]?.querySelector("h2")?.querySelector(".link-detalhes")?.focus();
    }
    paginaExibida = pagina;
    maisOfertas.hidden = home || gradeOfertas.children.length >= total || !cards.length;
    if (home) {
        radarTotal.textContent = `${total} ofertas monitoradas`;
        document.getElementById("radar-verificacao").textContent =
            formatarDataRadar(dados.ultima_verificacao) ?? "Indisponível";
        document.getElementById("radar-atualizacao").textContent =
            formatarDataRadar(dados.atualizacao) ?? "Indisponível";
        const movimentos = (dados.movimentos ?? []).map(produto => {
            const bloco = elemento("article", "resumo", "");
            bloco.append(elemento("p", "rotulo", `↓ ${produto.desconto_pct}% · Queda detectada`),
                elemento("h3", "", produto.nome), elemento("p", "data-atualizacao",
                    formatarDataRadar(produto.queda_em) ?? "Data da queda indisponível"));
            return bloco;
        });
        document.getElementById("movimentacoes-lista").replaceChildren(...movimentos);
        document.getElementById("movimentacoes").hidden = !movimentos.length;
    }
    if (filtroLoja && dados.lojas) {
        const selecionada = filtroLoja.value;
        const lojas = [...dados.lojas];
        // Um filtro aplicado precisa continuar visível para poder ser removido.
        if (selecionada && !lojas.includes(selecionada)) lojas.push(selecionada);
        filtroLoja.replaceChildren(...["", ...lojas].map(nome => {
            const opcao = elemento("option", "", nome || "Loja");
            opcao.value = nome;
            if (nome && !dados.lojas.includes(nome)) opcao.textContent = `${nome} (sem ofertas)`;
            return opcao;
        }));
        filtroLoja.value = selecionada;
    }
}

buscaOfertas.addEventListener("input", () => {
    clearTimeout(esperaBusca);
    // O clique de repetição de uma página antiga não pode cancelar a busca nova.
    urlEmCarga = undefined;
    requisicaoAtual?.abort();
    requisicaoAtual = undefined;
    estadoOfertas.hidden = true;
    maisOfertas.disabled = true;
    esperaBusca = setTimeout(() => carregarProdutos(), 180);
});
filtroOrdem.addEventListener("change", () => carregarProdutos());
maisOfertas.addEventListener("click", () => carregarProdutos(paginaExibida + 1));

function renderizarDestaque(produto) {
    if (!destaque) return;
    destaque.replaceChildren();
    destaque.hidden = !produto;
    if (!produto) return;

    const conteudo = elemento("div", "home-destaque-texto", "");
    conteudo.append(
        elemento("p", "home-destaque-categoria", "Destaque do radar"),
        elemento("h2", "", produto.nome),
        elemento("p", "home-destaque-preco", produto.preco == null
            ? "Preço não informado" : formatoPreco.format(Number(produto.preco))),
        criarDataAtualizacao(produto),
    );
    const historico = criarMiniHistorico(produto.precos_recentes);
    if (historico) conteudo.append(historico);
    const acoes = elemento("div", "home-destaque-acoes", "");
    const caminho = caminhoDetalhes(produto);
    if (caminho) {
        const detalhes = elemento("a", "home-botao", "Ver detalhes →");
        detalhes.href = caminho;
        acoes.append(detalhes);
    }
    adicionarLinkDaLoja(acoes, produto, "Ver na loja ↗", "home-destaque-loja");
    conteudo.append(acoes);

    destaque.append(conteudo);
}

async function carregarProdutos(pagina = 1) {
    clearTimeout(esperaBusca);
    const busca = buscaOfertas.value.trim();
    const home = Boolean(radarTotal && !busca && !categoriaAplicada && !filtroOrdem.value);
    const params = new URLSearchParams({ page: pagina });
    if (home) params.set("home", "1");
    for (const [campo, valor] of Object.entries({
        categoria: categoriaAplicada, busca, loja: lojaAplicada, faixa: faixaAplicada, ordem: filtroOrdem.value,
    })) {
        if (valor) params.set(campo, valor);
    }
    const url = `/api/produtos.php?${params}`;
    if (requisicaoAtual && urlEmCarga === url) return;
    requisicaoAtual?.abort();
    const requisicao = new AbortController();
    requisicaoAtual = requisicao;
    urlEmCarga = url;
    if (pagina === 1) {
        gradeOfertas.replaceChildren();
        maisOfertas.hidden = true;
    }
    maisOfertas.disabled = true;
    gradeOfertas.setAttribute("aria-busy", "true");
    exibirEstadoComponente(estadoOfertas, "carregando", "Carregando ofertas…");
    if (destaque?.hasChildNodes?.() === false) {
        destaque.hidden = false;
        destaque.setAttribute("aria-busy", "true");
        destaque.append(criarSkeletonOferta());
    }
    try {
        const resposta = await fetch(url, {
            headers: { Accept: "application/json" },
            signal: AbortSignal.any([requisicao.signal, AbortSignal.timeout(15000)]),
        });
        if (!resposta.ok) throw new Error("Falha na API");
        const dados = await resposta.json();
        if (!Array.isArray(dados.produtos)) throw new Error("Resposta inválida");
        if (requisicao.signal.aborted) return;
        mostrarPagina(dados, pagina, home);
        if (dados.produtos.length === 0 && pagina === 1) {
            exibirEstadoComponente(estadoOfertas, "vazio", "Nenhuma oferta disponível",
                busca || lojaAplicada || faixaAplicada ? "Nenhuma oferta corresponde aos filtros." : categoriaAplicada
                    ? "Selecione outra categoria para conferir mais ofertas."
                    : "As ofertas aparecerão após a coleta identificar produtos com desconto."
            );
        } else {
            estadoOfertas.hidden = true;
        }
    } catch {
        if (requisicao.signal.aborted) return;
        if (pagina === 1) mostrarPagina({ produtos: [] }, 1, home);
        const tentar = botaoTentarNovamente(async () => {
            if (urlEmCarga !== url) return;
            await carregarProdutos(pagina);
            if (urlEmCarga !== url) return;
            if (pagina > 1 && estadoOfertas.hidden) return;
            const destino = estadoOfertas.hidden ? gradeOfertas.querySelector(".link-detalhes") : estadoOfertas;
            destino?.focus?.();
        });
        exibirEstadoComponente(estadoOfertas, "erro", "Não foi possível carregar os produtos",
            "Verifique sua conexão e tente novamente.", tentar);
    } finally {
        if (requisicaoAtual === requisicao) {
            requisicaoAtual = undefined;
            maisOfertas.disabled = false;
            gradeOfertas.removeAttribute?.("aria-busy");
            destaque?.removeAttribute?.("aria-busy");
        }
    }
}

function aplicarFiltrosSelecionados() {
    lojaAplicada = filtroLoja?.value ?? "";
    faixaAplicada = filtroFaixa?.value ?? "";
    categoriaAplicada = filtroCategoria.value;
    sincronizarCategorias();
    return carregarProdutos();
}

if (aplicarFiltros) {
    aplicarFiltros.addEventListener("click", aplicarFiltrosSelecionados);
} else {
    filtroCategoria.addEventListener("change", aplicarFiltrosSelecionados);
}
const atalhosCategorias = document.querySelector?.(".categorias-rapidas");
const botoesCategorias = [];
if (atalhosCategorias) {
    for (const [valor, nome] of [["", "Todos"], ["CPU", "Processadores"], ["GPU", "Placas de vídeo"],
        ["RAM", "Memórias"], ["SSD", "SSDs"], ["HD", "HDs"]]) {
        const botao = elemento("button", "botao-secundario", nome);
        botao.type = "button";
        botao.addEventListener("click", () => {
            filtroCategoria.value = valor;
            aplicarFiltrosSelecionados();
        });
        botoesCategorias.push([valor, botao]);
        atalhosCategorias.append(botao);
    }
}

function sincronizarCategorias() {
    for (const [valor, botao] of botoesCategorias) {
        botao.setAttribute("aria-pressed", String(categoriaAplicada === valor));
    }
}

sincronizarCategorias();
carregarProdutos();
