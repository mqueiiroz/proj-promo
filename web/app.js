"use strict";

const formatoPreco = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
const formatoDataAtualizacao = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):\d{2}$/;

function elemento(tag, classe, texto) {
    const node = document.createElement(tag);
    node.className = classe;
    node.textContent = texto;
    return node;
}

function criarSkeletonOferta() {
    const skeleton = elemento("div", "skeleton-oferta", "");
    skeleton.setAttribute("aria-hidden", "true");
    return skeleton;
}

function exibirEstadoComponente(estado, tipo, titulo, descricao = "", acao = null) {
    estado.hidden = false;
    estado.tabIndex = -1;
    estado.setAttribute("data-estado", tipo);
    estado.setAttribute("role", tipo === "erro" ? "alert" : "status");
    estado.replaceChildren(elemento("p", "estado-titulo", titulo));
    if (descricao) estado.append(elemento("p", "", descricao));
    if (tipo === "carregando") estado.append(criarSkeletonOferta());
    if (acao) estado.append(acao);
}

function botaoTentarNovamente(tentar) {
    const botao = elemento("button", "botao-secundario", "Tentar novamente");
    botao.type = "button";
    botao.addEventListener("click", tentar);
    return botao;
}

function linkExplorarOfertas() {
    const link = elemento("a", "botao-secundario", "Explorar ofertas");
    link.href = "/explorar";
    return link;
}

function formatarDataRadar(valor) {
    const data = formatoDataAtualizacao.exec(valor);
    if (!data) return null;
    const [, ano, mes, dia, hora, minuto] = data;
    return `${dia}/${mes}/${ano} às ${hora}h${minuto} (Manaus)`;
}

function criarDataAtualizacao(produto) {
    const data = formatarDataRadar(produto.visto_em);
    if (produto.loja?.trim().toLowerCase() === "pichau") {
        const registro = data ? `Último registro em ${data}.` : "Data do último registro indisponível.";
        return elemento("p", "data-atualizacao", `${registro} Confirme o preço e o estoque na Pichau.`);
    }
    return elemento("p", "data-atualizacao",
        data ? `Última atualização: ${data}` : "Data de atualização indisponível");
}

function linkSeguro(valor) {
    try {
        const url = new URL(valor);
        return url.protocol === "https:" && !url.username && !url.password
            && url.host === "www.kabum.com.br" && !url.search && !url.hash
            && /^\/produto\/[0-9]+(?:\/[^/?#]+)?\/?$/.test(url.pathname)
            ? url.href : null;
    } catch {
        return null;
    }
}

function linkAfiliadoSeguro(valor, urlOriginal) {
    try {
        const url = new URL(valor);
        const destino = linkSeguro(url.searchParams.get("ued"));
        const original = linkSeguro(urlOriginal);
        return url.protocol === "https:" && url.host === "www.awin1.com"
            && !url.username && !url.password && !url.hash && url.pathname === "/cread.php"
            && [...url.searchParams].length === 3
            && ["awinmid", "awinaffid", "ued"].every(chave => url.searchParams.getAll(chave).length === 1)
            && url.searchParams.get("awinmid") === "17729"
            && /^(?:0|[1-9][0-9]{0,19})$/.test(url.searchParams.get("awinaffid"))
            && destino !== null && destino === original ? url.href : null;
    } catch {
        return null;
    }
}

function linkTerabyteSeguro(valor) {
    try {
        const url = new URL(valor);
        return url.protocol === "https:" && !url.username && !url.password
            && ["www.terabyteshop.com.br", "terabyteshop.com.br"].includes(url.host)
            && !url.search && !url.hash && /^\/produto\/\d+(?:\/[^/]+)?\/?$/.test(url.pathname)
            ? url.href : null;
    } catch {
        return null;
    }
}

function linkPichauSeguro(valor) {
    try {
        const url = new URL(valor);
        return url.protocol === "https:" && url.host === "www.pichau.com.br"
            && !url.username && !url.password && !url.search && !url.hash
            && /^\/[a-z0-9_-]+\/?$/i.test(url.pathname) ? url.href : null;
    } catch {
        return null;
    }
}

function adicionarLinkDaLoja(destino, produto, texto, classe = "") {
    const pichau = produto.loja?.trim().toLowerCase() === "pichau";
    const afiliado = pichau ? null : linkAfiliadoSeguro(produto.url_afiliado, produto.url);
    const url = pichau ? linkPichauSeguro(produto.url)
        : afiliado || linkSeguro(produto.url) || (produto.loja === "Terabyte" ? linkTerabyteSeguro(produto.url) : null);
    if (!url) return;

    const link = elemento("a", classe, texto);
    link.href = url;
    link.target = "_blank";
    link.rel = afiliado ? "sponsored noopener noreferrer" : "noopener noreferrer";
    link.setAttribute("data-metrica-loja", "");
    link.append(elemento("span", "sr-only", " (abre em nova aba)"));
    destino.append(link);
}

const nomesCategorias = { CPU: "Processador", GPU: "Placa de vídeo", SSD: "SSD", RAM: "Memória RAM",
    FONTE: "Fonte de alimentação", COOLER: "Air cooler", WATER_COOLER: "Water cooler", GABINETE: "Gabinete", HD: "HD", PLACA_MAE: "Placa-mãe" };

function caminhoDetalhes(produto) {
    if (!/^[1-9][0-9]{0,37}$/.test(produto.id)) return null;
    const base = `/produto/${produto.id}`;
    const caminho = produto.url_detalhes;
    return typeof caminho === "string" && caminho.startsWith(base + "/")
        && /^[a-z0-9-]+$/.test(caminho.slice(base.length + 1)) ? caminho : base;
}

function criarMiniHistorico(precos) {
    if (!Array.isArray(precos) || precos.length < 2) return null;
    const valores = precos.map(Number);
    if (!valores.every(Number.isFinite)) return null;

    const grafico = elemento("canvas", "mini-historico", "");
    grafico.width = 300;
    grafico.height = 40;
    grafico.setAttribute("role", "img");
    grafico.setAttribute("aria-label", `Últimos ${valores.length} registros: de ${formatoPreco.format(valores[0])} a ${formatoPreco.format(valores.at(-1))}`);
    const desenho = grafico.getContext?.("2d");
    if (!desenho) return null;
    desenho.strokeStyle = "#263244";
    for (const y of [7, 20, 33]) {
        desenho.beginPath();
        desenho.moveTo(0, y);
        desenho.lineTo(300, y);
        desenho.stroke();
    }
    const minimo = Math.min(...valores);
    const amplitude = Math.max(...valores) - minimo;
    desenho.strokeStyle = "#168447";
    desenho.lineWidth = 2;
    desenho.beginPath();
    valores.forEach((valor, indice) => {
        const x = 300 * indice / (valores.length - 1);
        const y = amplitude ? 35 - 30 * (valor - minimo) / amplitude : 20;
        if (indice === 0) desenho.moveTo(x, y);
        else desenho.lineTo(x, y);
    });
    desenho.stroke();
    return grafico;
}

function criarFotoProduto(produto, carregamento = "lazy") {
    const moldura = elemento("div", "foto-produto", "");
    let url;
    try {
        url = new URL(produto.imagem_url);
    } catch {
        return moldura;
    }
    const pichau = produto.loja?.trim().toLowerCase() === "pichau";
    const origemValida = pichau
        ? url.hostname === "media.pichau.com.br" && url.protocol === "https:"
        : /^images[0-9]?\.kabum\.com\.br$/.test(url.hostname) && ["http:", "https:"].includes(url.protocol);
    if (!origemValida || url.port || url.username || url.password) {
        return moldura;
    }
    // O feed da Awin usa hosts numerados que também servem pelo CDN HTTPS principal.
    url.protocol = "https:";
    if (!pichau) url.hostname = "images.kabum.com.br";

    const foto = elemento("img", "", "");
    foto.alt = carregamento === "eager" ? produto.nome : "";
    foto.loading = carregamento;
    if (carregamento === "eager") foto.fetchPriority = "high";
    foto.decoding = "async";
    foto.referrerPolicy = "no-referrer";
    foto.addEventListener("error", () => foto.remove(), { once: true });
    foto.src = url.href;
    moldura.append(foto);
    return moldura;
}

function criarCard(produto, titulo = "h2") {
    const card = elemento("article", "produto", "");
    const preco = produto.preco === null ? null : Number(produto.preco);
    const nome = elemento(titulo, "", produto.nome);
    const caminho = caminhoDetalhes(produto);
    const oferta = titulo === "h2";
    if (oferta && caminho) {
        const detalhes = elemento("a", "link-detalhes", produto.nome);
        detalhes.href = caminho;
        nome.textContent = "";
        nome.append(detalhes);
    }
    const categoria = nomesCategorias[produto.categoria] || produto.categoria;
    card.append(
        nome,
        elemento("p", "categoria", [categoria, produto.loja].filter(Boolean).join(" · ")),
        elemento("p", "preco", preco !== null && Number.isFinite(preco)
            ? formatoPreco.format(preco) : "Preço não informado"),
    );
    if (produto.disponivel === false) {
        card.append(elemento("p", "estoque", "Indisponível na última coleta"));
    }
    const referencia = Number(produto.preco_referencia === undefined ? produto.preco_original : produto.preco_referencia);
    if (Number.isFinite(referencia) && preco > 0 && referencia > preco) {
        const historico = produto.origem_referencia === "historico";
        const rotulo = historico ? (oferta ? "Menor preço nos 7 dias anteriores: " : "Queda de preço · Menor preço nos 7 dias anteriores: ")
            : produto.origem_referencia === "loja" && !oferta ? "Promoção da loja · De " : "De ";
        const comparacao = elemento("p", "comparacao", rotulo);
        comparacao.append(elemento(historico ? "span" : "del", "", formatoPreco.format(referencia)));
        if (Number.isInteger(produto.desconto_pct) && produto.desconto_pct > 0) {
            const desconto = elemento("span", "desconto", oferta
                ? `↓ ${produto.desconto_pct}% · ${historico ? "Queda de preço" : "Desconto da oferta"}`
                : `−${produto.desconto_pct}%`);
            if (oferta) card.prepend(desconto);
            else comparacao.append(desconto);
        }
        card.append(comparacao);
    }
    card.append(criarDataAtualizacao(produto));
    if (oferta) {
        card.prepend(criarFotoProduto(produto));
        const historico = criarMiniHistorico(produto.precos_recentes);
        if (historico) card.append(historico);
        const acoes = elemento("div", "acoes-oferta", "");
        adicionarLinkDaLoja(acoes, produto, "Ver oferta", "home-botao oferta-loja-link");
        if (caminho && typeof criarControleFavorito === "function" && !document.getElementById("favoritos-lista")) {
            acoes.append(criarControleFavorito(produto.id, true));
        }
        if (acoes.children.length) card.append(acoes);
    } else {
        adicionarLinkDaLoja(card, produto, "Ver na loja ↗", "home-botao oferta-loja-link");
    }
    return card;
}
