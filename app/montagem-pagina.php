<?php
declare(strict_types=1);

require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/montagens.php';

$publica = $tokenMontagem !== '';
abrirPagina($publica ? 'Montagem compartilhada' : 'Montar PC', '/montar-pc',
    ['/app.js', '/montagem-exportar.js', '/montagem.js', '/metricas.js'], $autenticado);
?>
<div id="montagem" data-token="<?= $tokenMontagem ?>">
    <header class="montagem-topo">
        <h1 id="montagem-titulo"><?= $publica ? 'Montagem compartilhada' : 'Montar PC' ?></h1>
        <?php if ($publica): ?>
            <a class="botao-secundario" href="/montar-pc">Montar meu PC</a>
        <?php endif; ?>
    </header>
    <div id="montagem-estado" class="mensagem" role="status">Carregando montagem…</div>
    <div id="montagem-conteudo" hidden>
        <?php if (!$publica): ?>
            <div class="montagem-controles">
                <label class="montagem-campo">
                    Nome da montagem
                    <input id="montagem-nome" maxlength="100" autocomplete="off" placeholder="Meu PC">
                </label>
                <button id="montagem-rascunho" class="botao-secundario" type="button" hidden>Usar rascunho do navegador</button>
            </div>
        <?php endif; ?>
        <div class="montagem-grade">
            <ul id="montagem-pecas" class="montagem-pecas" aria-label="Peças da montagem"></ul>
            <aside class="painel-claro montagem-resumo" aria-labelledby="montagem-resumo-titulo">
                <h2 id="montagem-resumo-titulo">Resumo</h2>
                <p class="montagem-total" id="montagem-total" aria-live="polite">R$ 0,00</p>
                <p id="montagem-contagem"></p>
                <p>Valor sem frete. Cada compra é feita diretamente na loja.</p>
                <p>Confira a compatibilidade e as dimensões das peças antes de comprar.</p>
                <p id="montagem-data" class="data-atualizacao"></p>
                <div class="montagem-acoes">
                    <?php if (!$publica): ?>
                        <button id="montagem-salvar" class="home-botao" type="button" hidden>Salvar na conta</button>
                        <button id="montagem-compartilhar" class="botao-secundario" type="button">Compartilhar</button>
                    <?php endif; ?>
                    <button id="montagem-png" class="botao-secundario" type="button">Baixar PNG</button>
                    <button id="montagem-pdf" class="botao-secundario" type="button">Baixar PDF</button>
                    <button id="montagem-atualizar" class="acao-secundaria" type="button">Atualizar preços</button>
                    <?php if (!$publica): ?>
                        <button id="montagem-excluir" class="acao-secundaria" type="button" hidden>Excluir montagem</button>
                    <?php endif; ?>
                </div>
                <?php if (!$publica): ?>
                    <label id="montagem-link-area" class="montagem-campo" hidden>
                        Link público
                        <input id="montagem-link" type="url" readonly>
                    </label>
                <?php endif; ?>
                <p id="montagem-feedback" class="data-atualizacao" role="status"></p>
            </aside>
        </div>
    </div>
    <?php if (!$publica): ?>
        <dialog id="montagem-seletor" class="painel-claro montagem-seletor" aria-labelledby="montagem-seletor-titulo">
            <div class="montagem-seletor-topo">
                <h2 id="montagem-seletor-titulo">Escolher peça</h2>
                <button type="button" id="montagem-fechar" class="botao-secundario">Fechar</button>
            </div>
            <label class="montagem-campo">
                Buscar peça
                <input id="montagem-busca" type="search" maxlength="80" autocomplete="off">
            </label>
            <div id="montagem-resultados-estado" role="status"></div>
            <ul id="montagem-resultados" class="montagem-resultados"></ul>
        </dialog>
    <?php endif; ?>
</div>
<?php fecharPagina(); ?>
