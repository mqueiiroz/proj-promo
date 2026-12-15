"use strict";

function iniciarMontador(raiz) {
    const categorias = ["CPU", "PLACA_MAE", "RAM", "GPU", "SSD", "FONTE", "GABINETE"];
    const publica = raiz.dataset.token !== "";
    const chaveLocal = "radar-hardware-montagem";
    const campo = id => raiz.querySelector(`#montagem-${id}`);
    const nome = campo("nome");
    const lista = campo("pecas");
    const feedback = campo("feedback");
    const dialogo = campo("seletor");
    const busca = campo("busca");
    const botaoSalvar = campo("salvar");
    const botaoExcluir = campo("excluir");
    const botaoRascunho = campo("rascunho");
    const botoesCategoria = new Map();
    let montagem = { id: null, nome: "", itens: {} };
    let sessao = { autenticado: false, montagens: [], csrf: "" };
    let consultadoEm = null;
    let ocupado = false;
    let categoriaEmEdicao;
    let buscaAtual;
    let esperaBusca;

    const pecasAtuais = () => categorias.map(categoria => montagem.itens[categoria]).filter(Boolean);
    const nomeAtual = () => (nome?.value ?? montagem.nome).trim() || "Meu PC";
    const informar = mensagem => { feedback.textContent = mensagem; };

    function botao(texto, classe, agir) {
        const controle = elemento("button", classe, texto);
        controle.type = "button";
        controle.addEventListener("click", agir);
        return controle;
    }

    async function api(parametros, opcoes = {}) {
        const consulta = parametros ? `?${parametros}` : "";
        const resposta = await fetch(`/api/montagens${consulta}`, {
            ...opcoes, signal: opcoes.signal ?? AbortSignal.timeout(15000),
        });
        if (resposta.status === 429) throw new Error("Muitas solicitações. Aguarde um momento e tente novamente.");
        const dados = await resposta.json();
        if (!resposta.ok) throw new Error(dados.erro ?? "Não foi possível carregar a montagem.");
        return dados;
    }

    function lerRascunho() {
        try {
            const salvo = JSON.parse(localStorage.getItem(chaveLocal) ?? "{}");
            const itens = {};
            for (const categoria of categorias) {
                const peca = salvo.itens?.[categoria];
                if (peca && (peca.id === null || /^[1-9][0-9]{0,37}$/.test(peca.id)) && typeof peca.nome === "string") {
                    itens[categoria] = { id: peca.id, categoria, nome: peca.nome.slice(0, 300), disponivel: null };
                }
            }
            return { id: null, nome: typeof salvo.nome === "string" ? salvo.nome.slice(0, 100) : "", itens };
        } catch {
            return { id: null, nome: "", itens: {} };
        }
    }

    function salvarRascunho() {
        try {
            const itens = Object.fromEntries(pecasAtuais().map(peca => [peca.categoria, { id: peca.id, nome: peca.nome }]));
            localStorage.setItem(chaveLocal, JSON.stringify({ nome: nome.value, itens }));
            return true;
        } catch {
            informar("O armazenamento do navegador está indisponível. Exporte a montagem ou compartilhe o link.");
            return false;
        }
    }

    function atualizarControles() {
        const temPecas = pecasAtuais().length > 0;
        campo("png").disabled = campo("pdf").disabled = campo("atualizar").disabled = ocupado || !temPecas;
        if (publica) return;
        nome.disabled = ocupado;
        botaoRascunho.hidden = !(sessao.autenticado && montagem.id && Object.keys(lerRascunho().itens).length);
        botaoRascunho.disabled = ocupado;
        botaoSalvar.hidden = !sessao.autenticado;
        botaoSalvar.disabled = ocupado || !temPecas;
        botaoExcluir.hidden = !(sessao.autenticado && montagem.id);
        botaoExcluir.disabled = ocupado;
        campo("compartilhar").disabled = ocupado || !temPecas;
        for (const controle of lista.querySelectorAll("button")) {
            controle.disabled = ocupado;
        }
    }

    function criarEdicaoPeca(categoria, preenchida) {
        const acoes = elemento("div", "montagem-peca-acoes", "");
        const acao = preenchida ? "Trocar" : "Escolher";
        const escolher = botao(acao, "botao-secundario", () => abrirSeletor(categoria));
        escolher.setAttribute("aria-label", `${acao} ${nomesCategorias[categoria]}`);
        botoesCategoria.set(categoria, escolher);
        acoes.append(escolher);
        if (preenchida) {
            const remover = botao("Remover", "acao-secundaria montagem-peca-remover", () => {
                delete montagem.itens[categoria];
                registrarEdicao();
                renderizar();
                botoesCategoria.get(categoria).focus();
            });
            remover.setAttribute("aria-label", `Remover ${nomesCategorias[categoria]}`);
            acoes.append(remover);
        }
        return acoes;
    }

    function criarPecaMontagem(categoria, peca) {
        const linha = elemento("li", "painel-claro montagem-peca", "");
        const rotulo = elemento("h2", "montagem-categoria", nomesCategorias[categoria]);
        if (!peca) {
            linha.classList.add("montagem-peca-vazia");
            linha.append(rotulo, criarEdicaoPeca(categoria, false));
            return linha;
        }

        const foto = criarFotoProduto(peca);
        foto.classList.add("montagem-peca-foto");
        const descricao = elemento("div", "montagem-peca-descricao", "");
        const detalhes = peca.url_detalhes && caminhoDetalhes(peca);
        const titulo = elemento(detalhes ? "a" : "p", "montagem-peca-nome", peca.nome);
        if (detalhes) titulo.href = detalhes;
        descricao.append(rotulo, titulo);
        if (peca.loja) descricao.append(elemento("p", "montagem-peca-loja", peca.loja));

        const centavos = centavosPecaMontagem(peca);
        const estado = peca.disponivel === null ? "Preço não consultado" : "Indisponível";
        const preco = elemento("p", "montagem-peca-valor", centavos ? formatoPreco.format(centavos / 100) : estado);
        preco.classList.toggle("montagem-peca-sem-preco", !centavos);
        const corpo = elemento("div", "montagem-peca-corpo", "");
        corpo.append(foto, descricao, preco);
        linha.append(corpo);

        const rodape = elemento("div", "montagem-peca-rodape", "");
        if (peca.disponivel) {
            adicionarLinkDaLoja(rodape, peca, "Ver na loja", "botao-secundario montagem-peca-link");
        }
        if (!publica) rodape.append(criarEdicaoPeca(categoria, true));
        if (rodape.firstElementChild) linha.append(rodape);
        return linha;
    }

    function renderizar() {
        botoesCategoria.clear();
        const linhas = [];
        for (const categoria of categorias) {
            const peca = montagem.itens[categoria];
            if (!publica || peca) linhas.push(criarPecaMontagem(categoria, peca));
        }
        const pecas = pecasAtuais();
        const contadas = pecas.filter(peca => centavosPecaMontagem(peca) > 0).length;
        lista.replaceChildren(...linhas);
        campo("total").textContent = formatoPreco.format(totalMontagem(pecas) / 100);
        campo("contagem").textContent = contadas === 1 ? "1 peça na soma" : `${contadas} peças na soma`;
        campo("data").textContent = consultadoEm ? `Consulta em ${dataConsultaMontagem(consultadoEm)}` : "";
        atualizarControles();
    }

    function registrarEdicao() {
        campo("link-area").hidden = true;
        campo("link").value = "";
        if (sessao.autenticado) {
            informar("Alterações prontas para salvar na conta.");
        } else if (salvarRascunho()) {
            informar("Rascunho salvo neste navegador.");
        }
    }

    async function atualizarPrecos() {
        const consulta = new URLSearchParams({ acao: "pecas" });
        for (const peca of pecasAtuais()) {
            if (peca.id) consulta.append("ids[]", peca.id);
        }
        const dados = await api(consulta);
        for (const peca of pecasAtuais()) {
            const atual = dados.pecas[peca.id];
            if (atual?.categoria === peca.categoria) {
                montagem.itens[peca.categoria] = atual;
            } else {
                montagem.itens[peca.categoria] = {
                    id: null, nome: peca.nome, categoria: peca.categoria, disponivel: false,
                };
            }
        }
        consultadoEm = dados.consultado_em;
        renderizar();
    }

    function abrirMontagem(dados, consulta = null) {
        montagem = dados;
        consultadoEm = consulta;
        if (publica) {
            campo("titulo").textContent = montagem.nome;
        } else {
            nome.value = montagem.nome;
            campo("link-area").hidden = true;
            campo("link").value = "";
        }
        renderizar();
    }

    async function executar(acao) {
        if (ocupado) return;
        ocupado = true;
        atualizarControles();
        informar("");
        try {
            await acao();
        } catch (erro) {
            informar(erro.message || "Não foi possível concluir a solicitação.");
        } finally {
            ocupado = false;
            atualizarControles();
        }
    }

    async function iniciar() {
        const estado = campo("estado");
        estado.textContent = "Carregando montagem…";
        estado.hidden = false;
        try {
            if (publica) {
                const dados = await api(new URLSearchParams({ acao: "publica", token: raiz.dataset.token }));
                abrirMontagem(dados.montagem, dados.consultado_em);
            } else {
                let aviso = "";
                try {
                    sessao = await api(null);
                } catch {
                    aviso = "Não foi possível consultar sua conta. Seu rascunho está disponível no navegador.";
                }
                const primeira = sessao.montagens[0];
                if (primeira) {
                    const dados = await api(new URLSearchParams({ acao: "conta", id: primeira.id }));
                    abrirMontagem(dados.montagem, dados.consultado_em);
                } else {
                    abrirMontagem(lerRascunho());
                    if (pecasAtuais().length) {
                        try {
                            await atualizarPrecos();
                        } catch {
                            aviso = "Não foi possível consultar os preços do rascunho. Use Atualizar preços para tentar novamente.";
                        }
                    }
                }
                informar(aviso);
            }
            campo("conteudo").hidden = false;
            estado.hidden = true;
        } catch (erro) {
            exibirEstadoComponente(estado, "erro", erro.message, "", botaoTentarNovamente(iniciar));
        }
    }

    function cancelarBusca() {
        clearTimeout(esperaBusca);
        buscaAtual?.abort();
    }

    async function carregarResultados() {
        cancelarBusca();
        const pedido = new AbortController();
        buscaAtual = pedido;
        const estado = campo("resultados-estado");
        const resultados = campo("resultados");
        estado.textContent = "Buscando peças…";
        resultados.replaceChildren();
        try {
            const parametros = new URLSearchParams({ acao: "catalogo", categoria: categoriaEmEdicao, busca: busca.value.trim() });
            const { pecas, consultado_em: data } = await api(parametros, { signal: pedido.signal });
            if (pedido.signal.aborted) return;
            estado.textContent = pecas.length ? "" : "Nenhuma peça encontrada para esta busca.";
            resultados.replaceChildren(...pecas.map(peca => {
                const linha = elemento("li", "montagem-resultado", "");
                const detalhes = elemento("div", "", "");
                detalhes.append(elemento("strong", "", peca.nome), elemento("span", "montagem-peca-preco",
                    `${peca.loja} · ${formatoPreco.format(centavosPecaMontagem(peca) / 100)}`));
                linha.append(detalhes, botao("Adicionar", "home-botao", () => {
                    montagem.itens[peca.categoria] = peca;
                    consultadoEm = data;
                    dialogo.close();
                    registrarEdicao();
                    renderizar();
                    botoesCategoria.get(peca.categoria).focus();
                }));
                return linha;
            }));
        } catch (erro) {
            if (!pedido.signal.aborted) {
                estado.replaceChildren(elemento("p", "", erro.message), botaoTentarNovamente(carregarResultados));
            }
        }
    }

    function abrirSeletor(categoria) {
        categoriaEmEdicao = categoria;
        campo("seletor-titulo").textContent = `Escolher ${nomesCategorias[categoria].toLowerCase()}`;
        busca.value = "";
        dialogo.showModal();
        busca.focus();
        carregarResultados();
    }

    async function postar(acao) {
        if (!sessao.csrf) sessao = await api(null);
        const itens = Object.fromEntries(pecasAtuais().map(peca => [peca.categoria, peca.id]));
        const body = new URLSearchParams({ acao, csrf: sessao.csrf, nome: nomeAtual(), itens: JSON.stringify(itens) });
        if (montagem.id) body.set("id", montagem.id);
        return api(null, { method: "POST", body });
    }

    if (!publica) {
        nome.addEventListener("input", registrarEdicao);
        dialogo.addEventListener("close", cancelarBusca);
        campo("fechar").addEventListener("click", () => dialogo.close());
        busca.addEventListener("input", () => {
            cancelarBusca();
            campo("resultados").replaceChildren();
            esperaBusca = setTimeout(carregarResultados, 300);
        });
        botaoRascunho.addEventListener("click", () => {
            if (!window.confirm("Usar as peças do rascunho nesta montagem? A mudança será gravada quando você salvar.")) return;
            executar(async () => {
                const rascunho = lerRascunho();
                if (!Object.keys(rascunho.itens).length) throw new Error("O navegador não tem um rascunho com peças.");
                abrirMontagem({ ...rascunho, id: montagem.id });
                await atualizarPrecos();
                registrarEdicao();
            });
        });
        botaoSalvar.addEventListener("click", () => executar(async () => {
            const dados = await postar("salvar");
            sessao.montagens = dados.montagens;
            abrirMontagem(dados.montagem, dados.consultado_em);
            informar("Montagem salva na sua conta.");
        }));
        botaoExcluir.addEventListener("click", () => {
            if (!window.confirm("Excluir esta montagem da sua conta?")) return;
            executar(async () => {
                const dados = await postar("excluir");
                sessao.montagens = dados.montagens;
                abrirMontagem({ id: null, nome: "", itens: {} });
                informar("Montagem excluída da sua conta.");
            });
        });
        campo("compartilhar").addEventListener("click", () => executar(async () => {
            const input = campo("link");
            if (!input.value) {
                const dados = await postar("compartilhar");
                input.value = new URL(`/montar-pc/${dados.token}`, window.location.origin).href;
            }
            campo("link-area").hidden = false;
            try {
                await navigator.clipboard.writeText(input.value);
                informar("Link público copiado.");
            } catch {
                input.select();
                input.focus();
                informar("Copie o link público acima.");
            }
        }));
    }
    campo("atualizar").addEventListener("click", () => executar(async () => {
        await atualizarPrecos();
        informar("Preços atualizados.");
    }));
    for (const formato of ["png", "pdf"]) {
        campo(formato).addEventListener("click", () => executar(async () => {
            await atualizarPrecos();
            await baixarExportacaoMontagem(formato, nomeAtual(), pecasAtuais(), consultadoEm);
            informar(`Arquivo ${formato.toUpperCase()} gerado.`);
        }));
    }
    iniciar();
}

const raizMontagem = document.getElementById("montagem");
if (raizMontagem) iniciarMontador(raizMontagem);
