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
        if (!resposta.ok) throw new Error("Não foi possível acessar os favoritos.");
        const dados = await resposta.json();
        if (dados.autenticado === false) return null;
        if (dados.autenticado !== true || !Array.isArray(dados.ids) || typeof dados.csrf !== "string") {
            throw new Error("Não foi possível acessar os favoritos.");
        }
        return {
            ids: new Set(dados.ids), csrf: dados.csrf,
            alertas: dados.alertas || {}, emailConfirmado: dados.email_confirmado === true,
        };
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

async function postarAcaoFavoritos(corpo) {
    const resposta = await fetch("/api/favoritos", {
        method: "POST", body: corpo, signal: AbortSignal.timeout(15000),
    });
    const dados = await resposta.json();
    if (!resposta.ok) throw new Error(dados.erro || "Entre novamente para continuar.");
    return dados;
}

async function enviarFavoritosConta(conta, acao, ids) {
    const corpo = new URLSearchParams({ csrf: conta.csrf, acao });
    ids.forEach(id => corpo.append("produtos[]", id));
    const dados = await postarAcaoFavoritos(corpo);
    conta.ids = new Set(dados.ids);
    if (dados.alerta_desativado && conta.alertas[dados.alerta_desativado]) {
        conta.alertas[dados.alerta_desativado].ativo = false;
    }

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
                ? "Alguns produtos não puderam ser importados por indisponibilidade ou pelo limite de 30 favoritos."
                : "Favoritos importados para sua conta.";
        } catch {
            estado.textContent = "Não foi possível importar os favoritos.";
            botao.disabled = false;
        }
    });
    area.append(botao, estado);
}

function oferecerConfirmacaoEmail(conta) {
    const area = document.getElementById("email-alertas");
    if (!area) return;
    area.replaceChildren();
    if (!conta || conta.emailConfirmado) return;

    const botao = elemento("button", "acao-secundaria", "Confirmar e-mail para receber alertas");
    botao.type = "button";
    const estado = elemento("p", "", "");
    estado.setAttribute("role", "status");
    botao.addEventListener("click", async () => {
        botao.disabled = true;
        try {
            const dados = await postarAcaoFavoritos(new URLSearchParams({
                csrf: conta.csrf, acao: "solicitar_confirmacao",
            }));
            if (dados.email_confirmado) {
                conta.emailConfirmado = true;
                botao.hidden = true;
            }
            estado.textContent = dados.mensagem;
        } catch (erro) {
            estado.textContent = erro.message || "Não foi possível solicitar a confirmação de e-mail.";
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
        estado.textContent = "Não foi possível carregar o favorito.";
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
            estado.textContent = erro.message || "Não foi possível atualizar os favoritos.";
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
        oferecerConfirmacaoEmail(conta);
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

function criarFormularioAlertaLocal(id, produto, alvo) {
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
    const salvar = elemento("button", "home-botao", "Salvar preço-alvo neste navegador");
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

function criarFormularioAlerta(id, produto, alvo, conta) {
    const grupo = elemento("div", "alerta-formulario", "");
    const estado = elemento("p", "", "Carregando configuração do alerta…");
    estado.setAttribute("role", "status");
    grupo.append(estado);
    const carregar = async () => {
        try {
            const dados = conta ?? await consultarFavoritosConta();
            grupo.replaceChildren(dados ? criarFormularioAlertaConta(id, dados)
                : criarFormularioAlertaLocal(id, produto, alvo));
        } catch {
            estado.textContent = "Não foi possível carregar a configuração do alerta.";
        }
    };
    carregar();
    return grupo;
}

function criarFormularioAlertaConta(id, conta) {
    const formulario = elemento("form", "favorito-form favorito-form-conta", "");
    const campos = elemento("div", "alerta-campos", "");
    const rotuloTipo = elemento("label", "alerta-campo", "Regra do alerta");
    const tipo = elemento("select", "", "");
    const porAlvo = elemento("option", "", "Preço-alvo");
    porAlvo.value = "PRECO_ALVO";
    const qualquerQueda = elemento("option", "", "Qualquer queda");
    qualquerQueda.value = "QUALQUER_QUEDA";
    tipo.append(porAlvo, qualquerQueda);
    rotuloTipo.append(tipo);

    const rotuloAlvo = elemento("label", "alerta-campo", "Preço-alvo (R$)");
    const alvo = elemento("input", "", "");
    Object.assign(alvo, { type: "number", min: "0.01", max: "99999999.99", step: "0.01" });
    rotuloAlvo.append(alvo);
    const consentimento = elemento("input", "", "");
    Object.assign(consentimento, { type: "checkbox", required: true });
    const rotuloConsentimento = elemento("label", "alerta-consentimento", "");
    rotuloConsentimento.append(consentimento, elemento("span", "", "Aceito receber e-mails sobre este alerta de preço."));

    const salvar = elemento("button", "home-botao", "Salvar alerta");
    salvar.type = "submit";
    const desativar = elemento("button", "acao-secundaria", "Desativar alerta");
    desativar.type = "button";
    const acoes = elemento("div", "alerta-acoes", "");
    acoes.append(salvar, desativar);
    const feedback = elemento("p", "", "");
    feedback.setAttribute("role", "status");
    const atualizarAlvo = () => {
        const porPreco = tipo.value === "PRECO_ALVO";
        rotuloAlvo.hidden = !porPreco;
        alvo.disabled = !porPreco;
        alvo.required = porPreco;
    };
    const mostrar = alerta => {
        tipo.value = alerta?.tipo ?? "PRECO_ALVO";
        alvo.value = alerta?.preco_alvo ?? "";
        consentimento.checked = alerta?.ativo === true;
        desativar.hidden = alerta?.ativo !== true;
        atualizarAlvo();
    };
    mostrar(conta.alertas[id]);
    tipo.addEventListener("change", atualizarAlvo);

    const enviar = async acao => {
        salvar.disabled = desativar.disabled = true;
        const corpo = new URLSearchParams({ csrf: conta.csrf, acao, produto: id });
        if (acao === "salvar_alerta") {
            corpo.set("tipo", tipo.value);
            if (!alvo.disabled) corpo.set("preco_alvo", alvo.value);
            corpo.set("consentimento", consentimento.checked ? "1" : "0");
        }
        try {
            const dados = await postarAcaoFavoritos(corpo);
            conta.alertas[id] = dados.alerta;
            mostrar(dados.alerta);
            feedback.textContent = acao === "salvar_alerta" ? "Alerta salvo na sua conta." : "Alerta desativado.";
        } catch (erro) {
            feedback.textContent = erro.message || "Não foi possível atualizar o alerta.";
        } finally {
            salvar.disabled = desativar.disabled = false;
        }
    };
    formulario.addEventListener("submit", evento => {
        evento.preventDefault();
        enviar("salvar_alerta");
    });
    desativar.addEventListener("click", () => enviar("desativar_alerta"));
    if (!conta.ids.has(String(id))) {
        formulario.append(elemento("p", "", "Para ativar um alerta, salve o produto nos favoritos."));
    }
    campos.append(rotuloTipo, rotuloAlvo);
    formulario.append(campos, rotuloConsentimento, acoes, feedback);
    if (!conta.emailConfirmado && !document.getElementById("email-alertas")) {
        const link = elemento("a", "acao-secundaria", "Confirme seu e-mail para receber alertas");
        link.href = "/favoritos#email-alertas";
        formulario.append(link);
    }
    return formulario;
}

function criarLinhaFavorito(id, alvo, produto, conta) {
    const linha = elemento("article", "favorito-linha", "");
    const card = produto ? criarCard(produto) : elemento("div", "painel-claro", `Produto ${id} temporariamente indisponível.`);
    const painel = elemento("section", "painel-claro favorito-painel", "");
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
            remover.disabled = false;
        }
    });
    const rodape = elemento("div", "favorito-rodape", "");
    rodape.append(remover, estado);
    painel.append(titulo, criarFormularioAlerta(id, produto, alvo, conta), rodape);
    linha.append(card, painel);
    return linha;
}

const listaFavoritos = document.getElementById("favoritos-lista");
if (listaFavoritos) carregarFavoritos(listaFavoritos);
