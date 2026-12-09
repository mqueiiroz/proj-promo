<?php
declare(strict_types=1);

require __DIR__ . '/layout.php';
require __DIR__ . '/autenticacao.php';
require_once __DIR__ . '/banco.php';

header('Vary: Cookie', false);
$autenticado = false;
if (isset($_COOKIE[COOKIE_CONTA])) {
    header('Cache-Control: private, no-store');
    try {
        iniciarSessaoPainel();
        if (isset($_SESSION['usuario_id'])) {
            $autenticado = dadosConta((string) $_SESSION['usuario_id']) !== null;
            if ($autenticado) {
                $_SESSION['ultima_atividade'] = time();
            } else {
                encerrarSessaoConta();
            }
        }
    } catch (RuntimeException) {
        // Mantém o catálogo acessível se a sessão ou o banco estiver indisponível.
    } finally {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
abrirPagina('Ofertas de hardware', '/', ['/app.js', '/favoritos.js', '/explorar.js', '/metricas.js'], $autenticado);
?>
    <div class="radar-status" aria-live="polite">
        <div class="resumo"><strong class="indicador-radar">Radar de ofertas</strong><span id="radar-total"></span></div>
        <div class="resumo"><strong>Última atualização</strong><span id="radar-atualizacao"></span></div>
    </div>
    <section class="home-destaque">
        <div>
            <img class="radar-hero" src="/radar.svg" width="72" height="72" alt="">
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
