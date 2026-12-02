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
const tamanhoPagina = 24;
let requisicaoAtual;
let categoriaEmCarga;
let ofertasExploracao = [];
let resultadoExploracao = [];
let ofertasExibidas = 0;
let esperaBusca;
let lojaAplicada = "";
let faixaAplicada = "";
let categoriaAplicada = filtroCategoria.value;

function textoParaBusca(texto) {
    return texto.normalize("NFD").replace(/\p{Diacritic}/gu, "").toLocaleLowerCase("pt-BR");
}

function exibirProximoLote(moverFoco = false) {
    const cards = resultadoExploracao.slice(ofertasExibidas, ofertasExibidas + tamanhoPagina)
        .map(produto => criarCard(produto));
    gradeOfertas.append(...cards);
    ofertasExibidas += cards.length;
    maisOfertas.hidden = ofertasExibidas >= resultadoExploracao.length;
    if (moverFoco) cards[0]?.querySelector("h2")?.querySelector(".link-detalhes")?.focus();
}

function mostrarExploracao() {
    clearTimeout(esperaBusca);
    const busca = textoParaBusca(buscaOfertas.value.trim());
    const teto = faixaAplicada ? Number(faixaAplicada) : Infinity;
    const lista = ofertasExploracao.filter(produto =>
        produto.nomeBusca.includes(busca)
        && (!lojaAplicada || produto.loja === lojaAplicada)
        && Number(produto.preco) <= teto
    );
    if (filtroOrdem.value) {
        const direcao = filtroOrdem.value === "menor" ? 1 : -1;
        lista.sort((a, b) => direcao * (Number(a.preco) - Number(b.preco)));
    }
    document.getElementById("total-ofertas").textContent = lista.length === 1 ? "1 oferta" : `${lista.length} ofertas`;
    const quedas = document.getElementById("total-quedas");
    if (quedas) {
        const total = lista.filter(produto => produto.origem_referencia === "historico").length;
        quedas.textContent = total ? `${total} com queda recente` : "";
    }
    const destaquesDaHome = radarTotal && !busca && !categoriaAplicada && !filtroOrdem.value;
    resultadoExploracao = destaquesDaHome ? lista.slice(0, 4) : lista;
    ofertasExibidas = 0;
    gradeOfertas.replaceChildren();
    exibirProximoLote();
    if (lista.length === 0 && ofertasExploracao.length > 0) {
        gradeOfertas.append(elemento("p", "grade-mensagem", "Nenhuma oferta corresponde aos filtros."));
    }
}

function atualizarExploracao(produtos) {
    ofertasExploracao = produtos.map(produto => ({ ...produto, nomeBusca: textoParaBusca(produto.nome) }));
    if (radarTotal) {
        radarTotal.textContent = `${produtos.length} ofertas monitoradas`;
        const recentes = produtos.filter(produto => formatoDataAtualizacao.test(produto.visto_em))
            .sort((a, b) => b.visto_em.localeCompare(a.visto_em));
        document.getElementById("radar-atualizacao").textContent =
            recentes.length ? criarDataAtualizacao(recentes[0]).textContent : "";
        const movimentos = recentes.filter(produto => produto.origem_referencia === "historico" && produto.desconto_pct > 0)
            .slice(0, 3).map(produto => {
                const bloco = elemento("article", "resumo", "");
                bloco.append(elemento("p", "rotulo", `↓ ${produto.desconto_pct}% · Queda detectada`),
                    elemento("h3", "", produto.nome), criarDataAtualizacao(produto));
                return bloco;
            });
        document.getElementById("movimentacoes-lista").replaceChildren(...movimentos);
        document.getElementById("movimentacoes").hidden = !movimentos.length;
    }
    if (filtroLoja && produtos.length) {
        const selecionada = lojaAplicada;
        const lojas = [...new Set(produtos.map(produto => produto.loja))].sort();
        if (selecionada && !lojas.includes(selecionada)) lojas.push(selecionada);
        filtroLoja.replaceChildren(...["", ...lojas].map(nome => {
            const opcao = elemento("option", "", nome || "Loja");
            opcao.value = nome;
            return opcao;
        }));
        filtroLoja.value = selecionada;
    }
    mostrarExploracao();
}

buscaOfertas.addEventListener("input", () => {
    clearTimeout(esperaBusca);
    esperaBusca = setTimeout(mostrarExploracao, 180);
});
filtroOrdem.addEventListener("change", mostrarExploracao);
maisOfertas.addEventListener("click", () => exibirProximoLote(true));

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

function criarSkeletonOferta() {
    const skeleton = elemento("div", "skeleton-oferta", "");
    skeleton.setAttribute("aria-hidden", "true");
    return skeleton;
}

async function carregarProdutos(categoria = "") {
    if (requisicaoAtual && categoriaEmCarga === categoria) return;
    requisicaoAtual?.abort();
    const requisicao = new AbortController();
    requisicaoAtual = requisicao;
    categoriaEmCarga = categoria;
    gradeOfertas.replaceChildren();
    gradeOfertas.setAttribute("aria-busy", "true");
    estadoOfertas.hidden = false;
    estadoOfertas.setAttribute("role", "status");
    estadoOfertas.replaceChildren(elemento("h2", "", "Carregando ofertas…"));
    estadoOfertas.append(criarSkeletonOferta());
    if (destaque?.hasChildNodes?.() === false) {
        destaque.hidden = false;
        destaque.setAttribute("aria-busy", "true");
        destaque.append(criarSkeletonOferta());
    }
    try {
        const url = "/api/produtos.php" + (categoria ? `?categoria=${encodeURIComponent(categoria)}` : "");
        const resposta = await fetch(url, {
            headers: { Accept: "application/json" },
            signal: AbortSignal.any([requisicao.signal, AbortSignal.timeout(15000)]),
        });
        if (!resposta.ok) throw new Error("Falha na API");
        const dados = await resposta.json();
        if (!Array.isArray(dados.produtos)) throw new Error("Resposta inválida");
        if (requisicao.signal.aborted) return;
        renderizarDestaque(dados.produtos[0]);
        atualizarExploracao(dados.produtos);
        if (dados.produtos.length === 0) {
            estadoOfertas.replaceChildren(
                elemento("h2", "", "Nenhuma oferta disponível"),
                elemento("p", "", categoria
                    ? "Selecione outra categoria para conferir mais ofertas."
                    : "As ofertas aparecerão após a coleta identificar produtos com desconto.")
            );
        } else {
            estadoOfertas.hidden = true;
        }
    } catch {
        if (requisicao.signal.aborted) return;
        renderizarDestaque();
        atualizarExploracao([]);
        estadoOfertas.setAttribute("role", "alert");
        estadoOfertas.replaceChildren(
            elemento("h2", "", "Não foi possível carregar os produtos"),
            elemento("p", "", "Tente novamente mais tarde.")
        );
        const tentar = elemento("button", "botao-secundario", "Tentar novamente");
        tentar.type = "button";
        tentar.addEventListener("click", async () => {
            await carregarProdutos(categoria);
            const destino = estadoOfertas.hidden ? gradeOfertas.querySelector(".link-detalhes") : estadoOfertas;
            destino?.focus?.();
        });
        estadoOfertas.tabIndex = -1;
        estadoOfertas.append(tentar);
    } finally {
        if (requisicaoAtual === requisicao) {
            requisicaoAtual = undefined;
            gradeOfertas.removeAttribute?.("aria-busy");
            destaque?.removeAttribute?.("aria-busy");
        }
    }
}

function aplicarFiltrosSelecionados() {
    lojaAplicada = filtroLoja?.value ?? "";
    faixaAplicada = filtroFaixa?.value ?? "";
    if (categoriaAplicada === filtroCategoria.value) {
        mostrarExploracao();
        return;
    }
    categoriaAplicada = filtroCategoria.value;
    ofertasExploracao = [];
    mostrarExploracao();
    sincronizarCategorias();
    return carregarProdutos(categoriaAplicada);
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
carregarProdutos(filtroCategoria.value);
