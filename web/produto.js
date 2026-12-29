"use strict";

// O Oracle devolve a data local gravada, sem fuso. UTC preserva esse horário
// na escala do gráfico e na formatação, independentemente do fuso do navegador.
const formatoDataColeta = new Intl.DateTimeFormat("pt-BR", {
    dateStyle: "short", timeStyle: "medium", timeZone: "UTC",
});
const formatoDiaColeta = new Intl.DateTimeFormat("pt-BR", { timeZone: "UTC" });
const formatoVariacaoPreco = new Intl.NumberFormat("pt-BR", {
    style: "percent", maximumFractionDigits: 1, signDisplay: "exceptZero",
});
const meioDiaMs = 12 * 60 * 60 * 1000;

let graficoHistorico;
let carregamentoChart;
let versaoHistorico = 0;

function instanteColeta(registro) {
    return Date.parse(registro.data.replace(" ", "T") + "Z");
}

function carregarChart() {
    if (!carregamentoChart) {
        carregamentoChart = new Promise((resolver, rejeitar) => {
            const script = document.createElement("script");
            script.src = "/vendor/chart.umd.min.js";
            script.addEventListener("load", resolver, { once: true });
            script.addEventListener("error", () => {
                script.remove();
                carregamentoChart = undefined;
                rejeitar(new Error("Gráfico indisponível"));
            }, { once: true });
            document.head.append(script);
        });
    }
    return carregamentoChart;
}

async function exibirHistorico(historico, dias) {
    const versao = ++versaoHistorico;
    const secao = document.getElementById("historico");
    const mensagem = document.getElementById("estado-historico");
    const grafico = document.getElementById("grafico");
    const registros = document.getElementById("registros");
    const tabela = document.getElementById("precos-registrados");
    secao.hidden = false;
    mensagem.hidden = true;
    grafico.hidden = true;
    registros.hidden = true;
    tabela.replaceChildren();
    graficoHistorico?.destroy();
    graficoHistorico = null;
    const estatisticas = document.getElementById("estatisticas-historico");
    const menorPreco = document.getElementById("menor-preco");
    const variacaoPreco = document.getElementById("variacao-preco");
    if (estatisticas) estatisticas.textContent = "";
    if (menorPreco) menorPreco.hidden = true;
    if (variacaoPreco) variacaoPreco.hidden = true;
    if (historico.length === 0) {
        mensagem.textContent = dias ? "Nenhum preço registrado neste período."
            : "Ainda não há preços registrados para este produto.";
        mensagem.hidden = false;
        return;
    }

    const pontos = historico.map(registro => ({
        x: instanteColeta(registro),
        y: Number(registro.preco),
    }));
    if (estatisticas && menorPreco && variacaoPreco) {
        const valores = pontos.map(ponto => ponto.y);
        const minimo = valores.reduce((menor, valor) => Math.min(menor, valor), Infinity);
        const maximo = valores.reduce((maior, valor) => Math.max(maior, valor), -Infinity);
        const media = valores.reduce((total, valor) => total + valor, 0) / valores.length;
        const primeiro = valores[0];
        const variacao = primeiro > 0 ? (valores.at(-1) - primeiro) / primeiro : 0;
        estatisticas.textContent = `Mínimo ${formatoPreco.format(minimo)} · Média ${formatoPreco.format(media)} · Máximo ${formatoPreco.format(maximo)}`;
        preencherResumo(menorPreco, "Menor preço", formatoPreco.format(minimo));
        preencherResumo(variacaoPreco, "Variação no período", valores.length > 1 && primeiro > 0
            ? formatoVariacaoPreco.format(variacao)
            : "Dados insuficientes");
    }
    const linhas = document.createDocumentFragment();
    for (const ponto of pontos) {
        const linha = document.createElement("tr");
        linha.append(
            elemento("td", "", formatoDataColeta.format(ponto.x)),
            elemento("td", "", formatoPreco.format(ponto.y)),
        );
        linhas.append(linha);
    }
    tabela.append(linhas);
    registros.hidden = false;

    const instanteUnico = pontos[0].x === pontos[pontos.length - 1].x;
    try {
        if (typeof Chart !== "function") await carregarChart();
        if (versao !== versaoHistorico) return;
        grafico.hidden = false;
        graficoHistorico = new Chart(document.getElementById("grafico-precos"), {
            type: "line",
            data: {
                datasets: [{
                    label: "Preço registrado",
                    data: pontos,
                    borderColor: () => corGrafico("--acento", "#22c55e"),
                    backgroundColor: () => corGrafico("--acento", "#22c55e"),
                    pointRadius: pontos.length === 1 ? 5 : pontos.length > 60 ? 0 : 3,
                    pointHitRadius: 8,
                }],
            },
            options: {
                maintainAspectRatio: false,
                animation: false,
                color: () => corGrafico("--texto", "#f8fafc"),
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: {
                        title: itens => formatoDataColeta.format(itens[0].parsed.x),
                        label: item => formatoPreco.format(item.parsed.y),
                    } },
                },
                scales: {
                    x: {
                        type: "linear",
                        grid: { display: false },
                        ...(instanteUnico ? {
                            min: pontos[0].x - meioDiaMs,
                            max: pontos[0].x + meioDiaMs,
                        } : {}),
                        grace: "5%",
                        ticks: {
                            color: () => corGrafico("--texto-suave", "#94a3b8"),
                            maxTicksLimit: 5,
                            callback: valor => formatoDiaColeta.format(valor),
                        },
                    },
                    y: {
                        grid: { color: () => corGrafico("--borda", "#263244") },
                        ticks: {
                            color: () => corGrafico("--texto-suave", "#94a3b8"),
                            callback: valor => formatoPreco.format(valor),
                        },
                    },
                },
            },
        });
    } catch {
        if (versao !== versaoHistorico) return;
        grafico.hidden = true;
        mensagem.textContent = "O gráfico está indisponível. Consulte os preços na tabela.";
        mensagem.hidden = false;
        registros.open = true;
    }
}

function corGrafico(token, padrao) {
    return getComputedStyle(document.documentElement).getPropertyValue(token).trim() || padrao;
}

document.addEventListener("tema-alterado", () => graficoHistorico?.update("none"));

function preencherResumo(bloco, rotulo, valor) {
    bloco.replaceChildren(elemento("p", "rotulo", rotulo), elemento("strong", "valor-resumo", valor));
    bloco.hidden = false;
}

function renderizarComparacao(area, produto, id, ofertas) {
    const cabecalho = elemento("section", "painel-claro", "");
    cabecalho.append(elemento("h2", "", produto.nome),
        elemento("p", "", ofertas.length === 1 ? "1 oferta registrada" : `${ofertas.length} ofertas registradas`));
    const diferenca = ofertas.length > 1
        ? Number(ofertas.at(-1).preco) - Number(ofertas[0].preco) : null;
    const resumos = elemento("div", "resumos resumos-comparacao", "");
    for (const [rotulo, valor] of [
        ["Menor preço registrado", ofertas[0]?.loja ?? "Sem oferta registrada"],
        ["Diferença entre lojas", diferenca === null ? "Aguardando outra loja" : formatoPreco.format(diferenca)],
        ["Lojas com ofertas", String(ofertas.length)],
    ]) {
        const resumo = elemento("article", "resumo", "");
        preencherResumo(resumo, rotulo, valor);
        resumos.append(resumo);
    }
    const painel = elemento("section", "painel-claro", "");
    painel.append(elemento("h2", "", "Ofertas por loja"));
    const listaLojas = elemento("ul", "comparacao-lista", "");
    for (const oferta of ofertas) {
        const menor = Number(oferta.preco) === Number(ofertas[0].preco);
        const linha = elemento("li", menor ? "comparacao-loja melhor-oferta" : "comparacao-loja", "");
        linha.append(elemento("strong", "", oferta.loja),
            elemento("strong", "valor-resumo", formatoPreco.format(Number(oferta.preco))),
            elemento("span", "rotulo", menor ? "Menor preço registrado" : "Preço registrado"));
        if (oferta.loja?.trim().toLowerCase() === "pichau") linha.append(criarDataAtualizacao(oferta));
        adicionarLinkDaLoja(linha, oferta, `Ver oferta na ${oferta.loja}`, "home-botao");
        listaLojas.append(linha);
    }
    painel.append(ofertas.length ? listaLojas : elemento("p", "", "Nenhuma loja monitorada tem uma oferta disponível."));
    painel.append(elemento("p", "aviso-preco", "O preço pode ter mudado na loja."));
    area.append(cabecalho, resumos, painel);
    if (diferenca !== null) {
        const economia = elemento("section", "resumo comparacao-economia", "");
        preencherResumo(economia, "Economia potencial", formatoPreco.format(diferenca));
        area.append(economia);
    }
    const detalhes = elemento("a", "botao-secundario", "Ver histórico do produto");
    detalhes.href = caminhoDetalhes({ ...produto, id }) + "#historico";
    area.append(detalhes);
}

function organizarDetalhes(card, produto, id, ofertas, seloPreco = null) {
    const alerta = document.getElementById("preco-alvo");
    const detalhes = document.getElementById("detalhes");
    const titulo = detalhes.querySelector(".produto-titulo");
    const categoria = nomesCategorias[produto.categoria] || produto.categoria;
    if (titulo) {
        titulo.querySelector(".rotulo").textContent = `Ofertas / ${categoria}`;
        const nome = titulo.querySelector("h1");
        if (nome.textContent !== produto.nome) nome.textContent = produto.nome;
        card.querySelector("h1").remove();
        const loja = titulo.querySelector(".produto-loja");
        if (loja.textContent !== produto.loja) loja.textContent = produto.loja;
    } else {
        const cabecalho = elemento("div", "produto-titulo cabecalho-pagina", "");
        cabecalho.append(elemento("p", "rotulo", `Ofertas / ${categoria}`), card.querySelector("h1"),
            elemento("p", "", produto.loja));
        detalhes.append(cabecalho);
    }

    const ilustracao = elemento("div", "painel-claro produto-ilustracao", "");
    ilustracao.append(criarFotoProduto(produto, "eager"), elemento("h2", "", categoria));

    card.className = "painel-claro produto-compra";
    card.querySelector(".categoria").textContent = produto.disponivel && produto.preco != null
        ? "Preço nesta loja" : "Preço registrado";
    if (seloPreco && seloPreco.nivel === "bom_preco" && Number.isFinite(Number(seloPreco.media))) {
        const selo = elemento(
            "p",
            "selo-bom-preco",
            `↓ ${seloPreco.rotulo} · ${seloPreco.economia_pct}% abaixo da média de ${seloPreco.janela_dias} dias (${formatoPreco.format(Number(seloPreco.media))})`
        );
        card.querySelector(".preco")?.after(selo);
    }
    const acoes = elemento("div", "acoes", "");
    const loja = card.querySelector(".oferta-loja-link");
    if (loja) {
        loja.textContent = "Ir para loja";
        loja.append(elemento("span", "sr-only", " (abre em nova aba)"));
        acoes.append(loja);
    }
    const linkAlerta = elemento("a", "botao-secundario", "Criar alerta");
    linkAlerta.href = "#preco-alvo";
    const formularioAlerta = criarFormularioAlerta(id, produto);
    const dialogo = elemento("dialog", "painel-claro dialogo-alerta", "");
    if (typeof dialogo.showModal === "function") {
        const cabecalho = elemento("h2", "", "Criar alerta");
        cabecalho.id = "titulo-dialogo-alerta";
        dialogo.setAttribute("aria-labelledby", cabecalho.id);
        const fechar = elemento("button", "botao-secundario", "Fechar");
        fechar.type = "button";
        const restaurarFormulario = () => {
            if (dialogo.open || formularioAlerta.parentElement !== dialogo) return;
            alerta.append(formularioAlerta);
            linkAlerta.focus();
        };
        const fecharDialogo = () => {
            dialogo.close();
            restaurarFormulario();
        };
        fechar.addEventListener("click", fecharDialogo);
        dialogo.append(cabecalho, elemento("p", "", "Defina o preço que deseja pagar."), fechar);
        alerta.after(dialogo);
        linkAlerta.setAttribute("aria-haspopup", "dialog");
        linkAlerta.addEventListener("click", evento => {
            evento.preventDefault();
            dialogo.insertBefore(formularioAlerta, fechar);
            dialogo.showModal();
        });
        dialogo.addEventListener("cancel", evento => {
            evento.preventDefault();
            fecharDialogo();
        });
        dialogo.addEventListener("close", restaurarFormulario);
    }
    if (ofertas.length > 1) {
        const comparar = elemento("a", "botao-secundario", "Comparar lojas");
        comparar.href = caminhoDetalhes({ ...produto, id }).replace(/^\/produto/, "/comparador");
        acoes.append(comparar);
    }
    acoes.append(linkAlerta, criarControleFavorito(id));
    card.append(acoes, elemento("p", "aviso-preco", "O preço pode ter mudado na loja."));

    const grade = elemento("div", "produto-grade", "");
    grade.append(ilustracao, card);
    detalhes.append(grade);

    alerta.append(elemento("h2", "rotulo", "Preço-alvo"), formularioAlerta);
    alerta.hidden = false;
}

function iniciarHistorico(historico) {
    const controles = document.getElementById("periodos");
    if (!controles || !historico.length) {
        exibirHistorico(historico);
        return;
    }

    controles.hidden = false;
    const botoes = Array.from(controles.querySelectorAll("button"));
    const mostrarPeriodo = dias => {
        const agoraManaus = Date.now() - 4 * 60 * 60 * 1000;
        const inicio = agoraManaus - dias * 24 * 60 * 60 * 1000;
        const registros = historico.filter(registro => instanteColeta(registro) >= inicio);
        for (const botao of botoes) botao.setAttribute("aria-pressed", String(Number(botao.dataset.dias) === dias));
        exibirHistorico(registros, dias);
    };
    for (const botao of botoes) botao.addEventListener("click", () => mostrarPeriodo(Number(botao.dataset.dias)));
    exibirHistorico(historico);
}

async function carregarProduto() {
    const estado = document.getElementById("estado-produto");
    const caminho = new URL(window.location.href).pathname;
    const id = caminho.match(/^\/(?:produto|comparador)\/([1-9][0-9]{0,37})\/[a-z0-9-]+$/)?.[1];
    if (!/^[1-9][0-9]{0,37}$/.test(id)) {
        exibirEstadoComponente(estado, "vazio", "Selecione uma oferta", "", linkExplorarOfertas());
        return;
    }

    exibirEstadoComponente(estado, "carregando", "Carregando produto…");
    try {
        const comparacao = document.getElementById("comparacao-produto");
        const resposta = await fetch(`/api/produto.php?id=${id}&comparar=1`, {
            headers: { Accept: "application/json" },
            signal: AbortSignal.timeout(15000),
        });
        if (resposta.status === 404) {
            exibirEstadoComponente(estado, "vazio", "Produto não encontrado", "", linkExplorarOfertas());
            return;
        }
        if (!resposta.ok) throw new Error("Falha na API");
        const { produto, historico, ofertas = [], selo_preco: seloPreco = null } = await resposta.json();
        if (comparacao) {
            renderizarComparacao(comparacao, produto, id, ofertas);
        } else {
            const card = criarCard(produto, "h1");
            organizarDetalhes(card, produto, id, ofertas, seloPreco);
            iniciarHistorico(historico);
            if (window.location.hash === "#historico") document.getElementById("historico").scrollIntoView();
        }
        document.title = `${produto.nome} | Radar Hardware`;
        estado.hidden = true;
    } catch {
        const tentar = botaoTentarNovamente(async () => {
            await carregarProduto();
            const destino = estado.hidden ? document.querySelector("main") : estado;
            destino?.focus();
        });
        exibirEstadoComponente(estado, "erro", "Não foi possível carregar o produto",
            "Verifique sua conexão e tente novamente.", tentar);
    }
}

carregarProduto();
