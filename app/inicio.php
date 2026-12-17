<?php
declare(strict_types=1);

require __DIR__ . '/layout.php';
abrirPagina('Ofertas de hardware', '/', ['/app.js', '/favoritos.js', '/explorar.js', '/metricas.js'], $autenticado);
?>
    <div class="radar-status" aria-live="polite">
        <div class="resumo"><strong class="indicador-radar">Radar de ofertas</strong><span id="radar-total"></span></div>
        <div class="resumo"><strong>Última verificação</strong><span id="radar-verificacao"></span></div>
        <div class="resumo"><strong>Última atualização dos dados</strong><span id="radar-atualizacao"></span></div>
    </div>
    <section class="home-destaque">
        <div>
            <svg class="radar-hero" width="72" height="72" viewBox="0 0 40 40" aria-hidden="true"
                 fill="none" stroke="#22C55E" stroke-width="1.5">
                <circle cx="20" cy="20" r="18" opacity=".5"/>
                <circle cx="20" cy="20" r="12"/>
                <circle cx="20" cy="20" r="6"/>
                <circle class="radar-ponto" cx="20" cy="10" r="2.5" fill="#22C55E" stroke="none"/>
                <line class="radar-agulha" x1="20" y1="20" x2="20" y2="2" stroke-width="3" stroke-linecap="round"/>
            </svg>
            <p class="rotulo">Inteligência de preços</p>
            <h1>Seu próximo upgrade <em>começa com o preço certo.</em></h1>
            <p>Compare lojas, acompanhe o histórico e descubra boas ofertas.</p>
            <div class="acoes"><a class="home-botao" href="/explorar">Explorar ofertas</a></div>
        </div>
        <aside id="destaque" class="destaque-oferta" aria-label="Oferta em destaque" hidden></aside>
    </section>
    <section class="categorias-inicio" aria-labelledby="titulo-categorias">
        <h2 id="titulo-categorias">Explore por categoria</h2>
        <div class="categorias-rapidas"></div>
    </section>
    <section id="ofertas" aria-labelledby="titulo-ofertas">
        <div class="home-ofertas-topo">
            <h2 id="titulo-ofertas">Ofertas em alta</h2><a class="link-ver-todas" href="/explorar">Ver todas →</a>
            <div class="filtros">
                <label for="busca" class="sr-only">Buscar por produto ou modelo</label>
                <input id="busca" type="search" placeholder="Buscar por produto ou modelo…">
                <label for="categoria" class="sr-only">Categoria</label>
                <select id="categoria">
                    <option value="">Todas as categorias</option>
                    <option value="GPU">Placas de vídeo</option>
                    <option value="SSD">SSDs</option>
                    <option value="RAM">Memórias RAM</option>
                    <option value="CPU">Processadores</option>
                    <option value="FONTE">Fontes de alimentação</option>
                    <option value="COOLER">Air coolers</option>
                    <option value="WATER_COOLER">Water coolers</option>
                    <option value="GABINETE">Gabinetes</option>
                    <option value="HD">HDs</option>
                    <option value="PLACA_MAE">Placas-mãe</option>
                </select>
                <label for="ordem" class="sr-only">Ordenar ofertas</label>
                <select id="ordem">
                    <option value="">Maior desconto</option>
                    <option value="menor">Menor preço</option>
                    <option value="maior">Maior preço</option>
                </select>
            </div>
        </div>
        <p id="total-ofertas" class="sr-only" aria-live="polite"></p>
        <div id="estado" class="mensagem" role="status" aria-live="polite">Carregando ofertas…</div>
        <div id="produtos" class="produtos"></div>
        <button id="mais-ofertas" class="botao-secundario mais-ofertas" type="button" hidden>Mostrar mais ofertas</button>
    </section>
    <section id="movimentacoes" hidden><h2>Detectadas recentemente</h2><div id="movimentacoes-lista" class="resumos"></div></section>
    <p class="aviso-preco">O preço pode ter mudado na loja.</p>
    <noscript><p>Ative o JavaScript para carregar os produtos.</p></noscript>
<?php fecharPagina(); ?>
