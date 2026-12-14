"use strict";

const chaveFavoritos = "radar-hardware-favoritos";
const idFavoritoValido = id => /^[1-9][0-9]{0,37}$/.test(id);

function lerFavoritos() {
    const dados = JSON.parse(localStorage.getItem(chaveFavoritos) || "{}");
    return Object.fromEntries(Object.entries(dados || {}).filter(([id, alvo]) =>
        idFavoritoValido(id) && (alvo === null || (Number.isFinite(alvo) && alvo > 0))
    ).slice(0, 30));
}

function alterarFavorito(id, alvo) {
    if (!idFavoritoValido(id)) throw new Error("Produto inválido.");
    const favoritos = lerFavoritos();
    if (alvo === undefined) {
        delete favoritos[id];
    } else {
        if (!Object.hasOwn(favoritos, id) && Object.keys(favoritos).length >= 30) {
            throw new Error("Você pode salvar até 30 favoritos.");
        }
        favoritos[id] = alvo;
    }
    localStorage.setItem(chaveFavoritos, JSON.stringify(favoritos));
}

let consultaFavoritosConta;
let ultimaAlteracaoFavoritos = Promise.resolve();

function consultarFavoritosConta() {
    consultaFavoritosConta ??= fetch("/api/favoritos", {
        signal: AbortSignal.timeout(15000),
    }).then(async resposta => {
        if (!resposta.ok) throw new Error("N?o foi poss?vel acessar os favoritos.");
        const dados = await resposta.json();
        if (dados.autenticado === false) return null;
        if (dados.autenticado !== true || !Array.isArray(dados.ids) || typeof dados.csrf !== "string") {
            throw new Error("N?o foi poss?vel acessar os favoritos.");
        }
        return { ids: new Set(dados.ids), csrf: dados.csrf };
    }).catch(erro => {
        consultaFavoritosConta = null;
        throw erro;
    });
    return consultaFavoritosConta;
}

function atualizarFavoritosConta(conta, acao, ids) {
    const alteracao = ultimaAlteracaoFavoritos.then(() => enviarFavoritosConta(conta, acao, ids));
    ultimaAlteracaoFavoritos = alteracao.catch(() => {});
    return alteracao;
}

async function enviarFavoritosConta(conta, acao, ids) {
    const corpo = new URLSearchParams({ csrf: conta.csrf, acao });
    ids.forEach(id => corpo.append("produtos[]", id));
    const resposta = await fetch("/api/favoritos", {
        method: "POST", body: corpo, signal: AbortSignal.timeout(15000),
    });
    const dados = await resposta.json();
    if (!resposta.ok) throw new Error(dados.erro || "Entre novamente para atualizar seus favoritos.");
    conta.ids = new Set(dados.ids);

    return dados;
}

function oferecerImportacao(conta, lista) {
    const area = document.getElementById("importar-favoritos");
    area.replaceChildren();
    if (!conta) return;
    let ids;
    try {
        ids = Object.keys(lerFavoritos()).filter(id => !conta.ids.has(id));
    } catch {
        return;
    }
    if (!ids.length) return;
    const botao = elemento("button", "acao-secundaria", "Importar favoritos deste navegador");
    const estado = elemento("p", "", "");
    estado.setAttribute("role", "status");
    botao.type = "button";
    botao.addEventListener("click", async () => {
        botao.disabled = true;
        try {
            const { ignorados } = await atualizarFavoritosConta(conta, "importar", ids);
            await carregarFavoritos(lista, false);
            estado.textContent = ignorados
                ? "Alguns produtos n?o puderam ser importados por indisponibilidade ou pelo limite de 30 favoritos."
                : "Favoritos importados para sua conta.";
        } catch {
            estado.textContent = "N?o foi poss?vel importar os favoritos.";
            botao.disabled = false;
        }
    });
    area.append(botao, estado);
}

function criarControleFavorito(id, compacto = false) {
    const grupo = elemento("div", compacto ? "controle-favorito favorito-compacto" : "controle-favorito", "");
    const botao = elemento("button", compacto ? "botao-secundario" : "home-botao", "Salvar nos favoritos");
    botao.type = "button";
    const estado = elemento("span", "", "");
    estado.setAttribute("role", "status");
    const atualizar = salvo => {
        botao.textContent = compacto ? (salvo ? "Favoritado" : "Favoritar")
            : (salvo ? "Remover dos favoritos" : "Salvar nos favoritos");
        botao.setAttribute("aria-pressed", String(salvo));
    };
    let conta;
    const lerEstado = () => conta ? conta.ids.has(String(id)) : Object.hasOwn(lerFavoritos(), id);
    botao.disabled = true;
    consultarFavoritosConta().then(dados => {
        conta = dados;
        atualizar(lerEstado());
        botao.disabled = false;
    }).catch(() => {
        estado.textContent = "N?o foi poss?vel carregar o favorito.";
        botao.disabled = false;
    });
    botao.addEventListener("click", async () => {
        botao.disabled = true;
        try {
            conta = await consultarFavoritosConta();
            const salvo = lerEstado();
            if (conta) {
                await atualizarFavoritosConta(conta, salvo ? "remover" : "salvar", [id]);
            } else {
                alterarFavorito(id, salvo ? undefined : null);
            }
            atualizar(!salvo);
            estado.textContent = salvo ? "Favorito removido."
                : (conta ? "Produto salvo na sua conta." : "Produto salvo neste navegador.");
        } catch (erro) {
            estado.textContent = erro.message || "N?o foi poss?vel atualizar os favoritos.";
        } finally {
            botao.disabled = false;
        }
    });
    grupo.append(botao, estado);
    return grupo;
}

async function carregarFavoritos(lista, mostrarImportacao = true) {
    const estado = document.getElementById("estado-favoritos");
    exibirEstadoComponente(estado, "carregando", "Carregando favoritos…");
    lista.replaceChildren();
    const tentar = botaoTentarNovamente(async () => {
        await carregarFavoritos(lista);
        const destino = estado.hidden ? document.querySelector("main") : estado;
        destino?.focus();
    });
    try {
        const conta = await consultarFavoritosConta();
        if (mostrarImportacao) oferecerImportacao(conta, lista);
        const favoritos = conta ? Array.from(conta.ids, id => [id, undefined]) : Object.entries(lerFavoritos());
        if (!favoritos.length) {
            exibirEstadoComponente(estado, "vazio", "Nenhum favorito salvo",
                "Abra os detalhes de uma oferta para salvar o produto.", linkExplorarOfertas());
            return;
        }
        let houveFalha = false;
        const linhas = await Promise.all(favoritos.map(async ([id, alvo]) => {
            let produto = null;
            try {
                const resposta = await fetch(`/api/produto.php?id=${id}`, {
                    signal: AbortSignal.timeout(15000),
                });
                if (resposta.ok) {
                    const dados = await resposta.json();
                    if (typeof dados.produto?.nome !== "string") throw new Error("Oferta inválida.");
                    produto = { ...dados.produto, id };
                } else if (resposta.status !== 404) {
                    throw new Error("Oferta indisponível.");
                }
            } catch {
                houveFalha = true;
            }
            return criarLinhaFavorito(id, alvo, produto, conta);
        }));
        lista.replaceChildren(...linhas);
        if (houveFalha) {
            exibirEstadoComponente(estado, "erro", "Algumas ofertas favoritas não puderam ser atualizadas",
                conta ? "Seus favoritos continuam salvos na conta." : "Seus favoritos continuam salvos neste navegador.", tentar);
        } else {
            estado.hidden = true;
        }
    } catch {
        exibirEstadoComponente(estado, "erro", "Não foi possível acessar os favoritos neste navegador",
            "", tentar);
    }
}

function criarFormularioAlerta(id, produto, alvo) {
    if (alvo === undefined) {
        try {
            alvo = lerFavoritos()[id] ?? null;
        } catch {
            return elemento("p", "", "O armazenamento deste navegador está indisponível.");
        }
    }
    const estado = elemento("p", "", "");
    estado.setAttribute("role", "status");
    const formulario = elemento("form", "favorito-form", "");
    const rotulo = elemento("label", "sr-only", "Preço-alvo em reais");
    rotulo.htmlFor = `alvo-${id}`;
    const campo = elemento("input", "", "");
    Object.assign(campo, { id: `alvo-${id}`, type: "number", min: "0.01", step: "0.01", required: true, value: alvo ?? "" });
    campo.placeholder = "Preço-alvo em reais";
    const salvar = elemento("button", "home-botao", "Salvar pre?o-alvo neste navegador");
    salvar.type = "submit";
    const mostrarAlvo = valor => {
        estado.textContent = valor === null ? "" : `Preço-alvo salvo: ${formatoPreco.format(valor)}`;
        if (valor !== null && produto?.disponivel && produto.preco != null && Number(produto.preco) <= valor) {
            estado.textContent += " · Preço atingido";
        }
    };
    mostrarAlvo(alvo);
    formulario.addEventListener("submit", evento => {
        evento.preventDefault();
        const valor = Number(campo.value);
        if (!Number.isFinite(valor) || valor <= 0) return;
        try {
            alterarFavorito(id, valor);
            mostrarAlvo(valor);
        } catch {
            estado.textContent = "Não foi possível salvar o alerta.";
        }
    });
    formulario.append(rotulo, campo, salvar);
    const grupo = elemento("div", "alerta-formulario", "");
    grupo.append(formulario, estado);
    return grupo;
}

function criarLinhaFavorito(id, alvo, produto, conta) {
    const linha = elemento("article", "favorito-linha", "");
    const card = produto ? criarCard(produto) : elemento("div", "painel-claro", `Produto ${id} temporariamente indisponível.`);
    const painel = elemento("section", "painel-claro", "");
    const titulo = elemento("h2", "", "Alerta de preço");
    const estado = elemento("p", "", "");
    estado.setAttribute("role", "status");
    const remover = elemento("button", "acao-secundaria", "Remover favorito");
    remover.type = "button";
    remover.addEventListener("click", async () => {
        remover.disabled = true;
        try {
            if (conta) {
                await atualizarFavoritosConta(conta, "remover", [id]);
            } else {
                alterarFavorito(id, undefined);
            }
            const lista = linha.parentElement;
            linha.remove();
            if (!lista.children.length) {
                carregarFavoritos(lista);
                document.getElementById("estado-favoritos").focus();
            } else {
                lista.querySelector("button")?.focus();
            }
        } catch {
            estado.textContent = "Não foi possível remover o favorito.";
        }
    });
    painel.append(titulo, elemento("p", "", "Confira aqui se a última coleta atingiu seu preço-alvo."),
        criarFormularioAlerta(id, produto, alvo), remover, estado);
    linha.append(card, painel);
    return linha;
}

const listaFavoritos = document.getElementById("favoritos-lista");
if (listaFavoritos) carregarFavoritos(listaFavoritos);
