"use strict";

function centavosPecaMontagem(peca) {
    const partes = /^(\d{1,8})(?:\.(\d{1,2}))?$/.exec(peca.preco ?? "");
    if (!peca.disponivel || !partes) return 0;
    return Number(partes[1]) * 100 + Number((partes[2] ?? "").padEnd(2, "0"));
}

function totalMontagem(pecas) {
    return pecas.reduce((acumulado, peca) => acumulado + centavosPecaMontagem(peca), 0);
}

function dataConsultaMontagem(data) {
    return new Intl.DateTimeFormat("pt-BR", {
        timeZone: "America/Manaus", dateStyle: "short", timeStyle: "short",
    }).format(new Date(data)) + " (Manaus)";
}

function linhasExportacaoMontagem(ctx, texto, largura) {
    const linhas = [];
    let linha = "";
    for (const palavra of texto.split(/\s+/)) {
        const unida = linha ? `${linha} ${palavra}` : palavra;
        if (ctx.measureText(unida).width <= largura) {
            linha = unida;
            continue;
        }
        if (linha) linhas.push(linha);
        linha = "";
        for (const caractere of palavra) {
            if (linha && ctx.measureText(linha + caractere).width > largura) {
                linhas.push(linha);
                linha = "";
            }
            linha += caractere;
        }
    }
    if (linha) linhas.push(linha);
    return linhas;
}

function desenharExportacaoMontagem(nome, pecas, data) {
    const canvas = document.createElement("canvas");
    const ctx = canvas.getContext("2d");
    const largura = 1080;
    const margem = 56;
    const fonte = "system-ui, sans-serif";
    ctx.font = `bold 44px ${fonte}`;
    const titulo = linhasExportacaoMontagem(ctx, nome, largura - 2 * margem);
    ctx.font = `bold 27px ${fonte}`;
    const linhas = pecas.map(peca => ({
        peca, nome: linhasExportacaoMontagem(ctx, peca.nome, 690),
    }));
    const altura = 325 + titulo.length * 55
        + linhas.reduce((soma, linha) => soma + linha.nome.length * 35 + 86, 0);
    canvas.width = largura;
    canvas.height = altura;

    function texto(valor, x, y, tamanho, cor, negrito = false, alinhamento = "left") {
        ctx.fillStyle = cor;
        ctx.font = `${negrito ? "bold " : ""}${tamanho}px ${fonte}`;
        ctx.textAlign = alinhamento;
        ctx.fillText(valor, x, y);
    }

    ctx.fillStyle = "#ffffff";
    ctx.fillRect(0, 0, largura, altura);
    ctx.fillStyle = "#166534";
    ctx.fillRect(0, 0, largura, 10);
    texto("Radar Hardware", margem, 62, 25, "#166534", true);
    let y = 125;
    for (const linha of titulo) {
        texto(linha, margem, y, 44, "#0f172a", true);
        y += 55;
    }
    texto(`Preços consultados em ${dataConsultaMontagem(data)}`, margem, y - 10, 23, "#475569");
    y += 30;

    for (const { peca, nome: linhasNome } of linhas) {
        ctx.fillStyle = "#e2e8f0";
        ctx.fillRect(margem, y, largura - 2 * margem, 2);
        texto(nomesCategorias[peca.categoria], margem, y + 32, 22, "#475569");
        const centavos = centavosPecaMontagem(peca);
        texto(centavos ? formatoPreco.format(centavos / 100) : "Indisponível",
            largura - margem, y + 62, 27, centavos ? "#166534" : "#475569", true, "right");
        y += 65;
        for (const linha of linhasNome) {
            texto(linha, margem, y, 27, "#0f172a", true);
            y += 35;
        }
        texto(peca.loja ?? "Loja indisponível", margem, y - 2, 22, "#475569");
        y += 21;
    }

    ctx.fillStyle = "#ecfdf5";
    ctx.fillRect(margem - 16, y + 12, largura - 2 * margem + 32, 82);
    texto("Total sem frete", margem, y + 64, 31, "#0f172a", true);
    texto(formatoPreco.format(totalMontagem(pecas) / 100), largura - margem, y + 64, 35, "#166534", true, "right");
    texto("Cada compra é feita diretamente na loja.", margem, y + 134, 22, "#475569");
    return canvas;
}

async function pdfDaMontagem(imagem, largura, altura) {
    // O PDF encaixa a mesma imagem em uma página A4, preservando a proporção.
    const jpeg = new Uint8Array(await imagem.arrayBuffer());
    const escala = Math.min(547 / largura, 794 / altura);
    const w = largura * escala;
    const h = altura * escala;
    const conteudo = `q\n${w.toFixed(3)} 0 0 ${h.toFixed(3)} ${((595 - w) / 2).toFixed(3)} ${(818 - h).toFixed(3)} cm\n/Lista Do\nQ\n`;
    const partes = ["%PDF-1.4\n"];
    const offsets = [];
    let posicao = partes[0].length;
    const objetos = [
        ["<< /Type /Catalog /Pages 2 0 R >>"],
        ["<< /Type /Pages /Count 1 /Kids [3 0 R] >>"],
        ["<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /XObject << /Lista 4 0 R >> >> /Contents 5 0 R >>"],
        [`<< /Type /XObject /Subtype /Image /Width ${largura} /Height ${altura} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>\nstream\n`, jpeg, "\nendstream"],
        [`<< /Length ${conteudo.length} >>\nstream\n${conteudo}endstream`],
    ];
    for (const [indice, objeto] of objetos.entries()) {
        offsets.push(posicao);
        for (const parte of [`${indice + 1} 0 obj\n`, ...objeto, "\nendobj\n"]) {
            partes.push(parte);
            posicao += parte.length;
        }
    }
    const tabela = offsets.map(offset => `${String(offset).padStart(10, "0")} 00000 n \n`).join("");
    partes.push(`xref\n0 6\n0000000000 65535 f \n${tabela}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${posicao}\n%%EOF\n`);
    return new Blob(partes, { type: "application/pdf" });
}

async function baixarExportacaoMontagem(formato, nome, pecas, data) {
    const canvas = desenharExportacaoMontagem(nome, pecas, data);
    const mime = formato === "pdf" ? "image/jpeg" : "image/png";
    const imagem = await new Promise(resolve => canvas.toBlob(resolve, mime, 0.94));
    if (!imagem) throw new Error("Não foi possível gerar o arquivo.");
    const arquivo = formato === "pdf" ? await pdfDaMontagem(imagem, canvas.width, canvas.height) : imagem;
    const url = URL.createObjectURL(arquivo);
    const link = document.createElement("a");
    link.href = url;
    const base = nome.normalize("NFD").replace(/\p{Diacritic}/gu, "").toLowerCase()
        .replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "").slice(0, 75);
    link.download = `${base || "montagem-radar"}.${formato}`;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
