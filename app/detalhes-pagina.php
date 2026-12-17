<?php if ($caminho === '/comparacao'): ?>
    <div class="cabecalho-pagina">
        <p class="rotulo">Comparador</p>
        <h1>Compare antes de comprar</h1>
        <p>Consulte as ofertas monitoradas para este produto.</p>
    </div>
    <div id="estado-produto" class="mensagem" role="status">Carregando produto…</div>
    <div id="comparacao-produto"></div>
<?php else: ?>
    <div id="detalhes" class="detalhes">
        <div class="produto-titulo cabecalho-pagina">
            <p class="rotulo">Ofertas</p>
            <h1><?= htmlspecialchars($nomeProduto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
            <p class="produto-loja"><?= htmlspecialchars($produtoMeta['loja'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        </div>
    </div>
    <div id="estado-produto" class="mensagem" role="status">Carregando produto…</div>
    <div id="cupons" data-produto="<?= htmlspecialchars((string)$idProduto, ENT_QUOTES, 'UTF-8') ?>" hidden></div>
    <section id="historico" class="historico painel-claro" hidden>
        <div class="historico-topo">
            <h2>Histórico de preços</h2>
            <div id="periodos" class="acoes" role="group" aria-label="Período do histórico" hidden>
                <button class="botao-secundario" type="button" data-dias="30">30 dias</button>
                <button class="botao-secundario" type="button" data-dias="90">90 dias</button>
                <button class="botao-secundario" type="button" data-dias="180">180 dias</button>
            </div>
        </div>
        <p id="estado-historico" role="status" hidden></p>
        <div id="grafico" class="grafico" hidden>
            <canvas id="grafico-precos" role="img" aria-label="Evolução dos preços registrados" aria-describedby="estatisticas-historico">Consulte os valores e as datas na tabela de registros.</canvas>
        </div>
        <p id="estatisticas-historico" aria-live="polite"></p>
        <details id="registros" hidden>
            <summary>Ver registros de preço</summary>
            <table aria-label="Registros de preço">
                <thead><tr><th scope="col">Data e hora</th><th scope="col">Preço</th></tr></thead>
                <tbody id="precos-registrados"></tbody>
            </table>
        </details>
    </section>
    <div class="resumos resumos-produto">
        <article class="resumo" id="menor-preco" hidden></article>
        <article class="resumo" id="variacao-preco" hidden></article>
        <section class="resumo" id="preco-alvo" hidden></section>
    </div>
<?php endif; ?>
<noscript><p>Ative o JavaScript para carregar os dados do produto.</p></noscript>
