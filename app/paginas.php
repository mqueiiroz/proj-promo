<?php
declare(strict_types=1);

require __DIR__ . '/layout.php';
require_once __DIR__ . '/categorias.php';
$categoriasSeo = categoriasCatalogo();
$categoriaAtual = $categoriaMeta ?? null;
$titulos = [
    '/cupons' => 'Cupons de desconto',
    '/explorar' => 'Explorar ofertas', '/favoritos' => 'Favoritos e alertas',
    '/categoria' => $categoriaAtual !== null ? 'Ofertas de ' . $categoriaAtual['titulo'] : 'Categorias',
    '/sobre' => 'Como funciona', '/privacidade' => 'Política de privacidade',
    '/recuperar-senha' => 'Recuperar senha',
    '/comparador' => 'Comparador', '/comparacao' => 'Comparador de preços',
    '/produto' => $nomeProduto ?? 'Detalhes do produto',
];
$scripts = match ($caminho) {
    '/cupons' => ['/cupons.js', '/metricas.js'],
    '/explorar', '/comparador', '/categoria' => ['/app.js', '/favoritos.js', '/explorar.js', '/metricas.js'],
    '/favoritos' => ['/app.js', '/favoritos.js', '/metricas.js'],
    '/produto' => ['/app.js', '/favoritos.js', '/produto.js', '/cupons.js', '/metricas.js'],
    '/comparacao' => ['/app.js', '/produto.js', '/metricas.js'],
    '/sobre', '/privacidade' => ['/metricas.js'],
    default => [],
};
abrirPagina($titulos[$caminho], $caminho, $scripts, $autenticado, $produtoMeta ?? null, $categoriaAtual);
?>
<?php if ($caminho === '/cupons'): ?>
    <div class="cabecalho-pagina">
        <p class="rotulo">Cupons</p>
        <h1>Cupons de desconto</h1>
        <p>Copie o código e aplique no carrinho da loja. Horários de Manaus.</p>
    </div>
    <div class="painel-claro filtros-cupons">
        <label>Categoria<select id="cupom-categoria"><option value="">Todas as categorias</option></select></label>
        <label>Loja<select id="cupom-loja"><option value="">Todas as lojas</option></select></label>
        <label>Validade<select id="cupom-validade"><option value="">Todos os ativos</option>
            <option value="1">Vencem em até 24 horas</option><option value="7">Vencem em até 7 dias</option>
        </select></label>
    </div>
    <div id="cupons"><p role="status">Carregando cupons…</p></div>
    <noscript>Ative o JavaScript para consultar os cupons.</noscript>
<?php elseif (in_array($caminho, ['/explorar', '/comparador', '/categoria'], true)): ?>
    <?php
    $comparadorCatalogo = $caminho === '/comparador';
    $historicoCatalogo = ($_GET['modo'] ?? '') === 'historico';
    $codigoSelecionado = $categoriaAtual['codigo'] ?? '';
    ?>
    <div class="cabecalho-pagina">
        <p class="rotulo"><?= $categoriaAtual !== null ? 'Categoria' : ($comparadorCatalogo ? 'Comparador' : ($historicoCatalogo ? 'Histórico' : 'Catálogo')) ?></p>
        <h1><?= $categoriaAtual !== null ? htmlspecialchars($categoriaAtual['titulo'] . ' em oferta', ENT_QUOTES, 'UTF-8') : ($comparadorCatalogo ? 'Compare antes de comprar' : ($historicoCatalogo ? 'Histórico de preços' : 'Encontre seu próximo upgrade')) ?></h1>
        <p><?= $categoriaAtual !== null ? htmlspecialchars($categoriaAtual['resumo'], ENT_QUOTES, 'UTF-8') : ($comparadorCatalogo || $historicoCatalogo ? 'Selecione um produto para continuar.' : 'Filtre por categoria, loja e preço.') ?></p>
    </div>
    <nav class="categorias-seo" aria-label="Páginas por categoria">
        <a class="botao-secundario" href="/explorar"<?= $categoriaAtual === null ? ' aria-current="page"' : '' ?>>Todas</a>
        <?php foreach ($categoriasSeo as $itemCategoria): ?>
            <a class="botao-secundario" href="/categoria/<?= htmlspecialchars($itemCategoria['slug'], ENT_QUOTES, 'UTF-8') ?>"<?= $codigoSelecionado === $itemCategoria['codigo'] ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($itemCategoria['titulo'], ENT_QUOTES, 'UTF-8') ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="catalogo-grade">
    <aside class="explorar-filtros painel-claro">
        <h2>Filtros</h2>
        <label class="sr-only" for="busca">Buscar por produto ou modelo</label>
        <input id="busca" type="search" placeholder="Buscar por produto ou modelo…">
        <div class="explorar-seletores">
            <label for="categoria">Categoria</label>
            <select id="categoria"><option value="">Categoria</option><?php foreach ($categoriasSeo as $itemCategoria): ?><option value="<?= htmlspecialchars($itemCategoria['codigo'], ENT_QUOTES, 'UTF-8') ?>"<?= $codigoSelecionado === $itemCategoria['codigo'] ? ' selected' : '' ?>><?= htmlspecialchars($itemCategoria['titulo'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select>
            <label for="filtro-loja">Loja</label>
            <select id="filtro-loja"><option value="">Loja</option></select>
            <label for="faixa">Faixa de preço</label>
            <select id="faixa"><option value="">Faixa de preço</option><option value="500">Até R$ 500</option><option value="1000">Até R$ 1.000</option><option value="2000">Até R$ 2.000</option></select>
        </div>
        <button id="aplicar-filtros" class="home-botao" type="button">Aplicar filtros</button>
    </aside>
    <div class="catalogo-resultados">
        <div class="catalogo-topo">
            <div class="catalogo-contagem"><h2 id="total-ofertas" aria-live="polite">Ofertas</h2><span id="total-quedas"></span></div>
            <label for="ordem">Ordenar por</label>
            <select id="ordem"><option value="">Melhor oportunidade</option><option value="menor">Menor preço</option><option value="maior">Maior preço</option></select>
        </div>
        <div id="estado" class="mensagem" role="status">Carregando ofertas…</div>
        <div id="produtos" class="produtos"></div>
        <button id="mais-ofertas" class="botao-secundario mais-ofertas" type="button" hidden>Mostrar mais ofertas</button>
    </div>
    </div>
    <section class="painel-claro catalogo-alerta">
        <h2>Não encontrou o preço ideal?</h2>
        <p>Abra uma oferta para definir um preço-alvo ou gerencie seus alertas.</p>
        <a class="home-botao" href="/favoritos">Ver alertas de preço</a>
    </section>
    <p class="aviso-preco">O preço pode ter mudado na loja.</p>
<?php elseif ($caminho === '/favoritos'): ?>
    <h1>Favoritos e alertas</h1>
    <p class="aviso-preco">O preço pode ter mudado na loja.</p>
    <div id="email-alertas"></div>
    <div id="estado-favoritos" class="mensagem" role="status">Carregando favoritos…</div>
    <div id="importar-favoritos"></div>
    <div id="favoritos-lista"></div>
<?php elseif ($caminho === '/sobre'): ?>
    <h1>Como funciona</h1>
    <section class="painel-claro">
        <h2>Como as ofertas aparecem</h2>
        <p>O Radar Hardware reúne ofertas de hardware e acompanha o histórico de preços. Ao clicar em “Ver na loja”, você pode conferir o preço e o estoque no site da loja responsável pela venda.</p>
    </section>
    <section class="painel-claro">
        <h2>Como ler o histórico</h2>
        <p>O gráfico mostra os preços registrados pelo Radar Hardware ao longo do tempo. Consulte a tabela abaixo dele para ver os valores e os horários dos registros. Preço e estoque podem mudar entre a coleta e a sua visita.</p>
    </section>
    <section class="painel-claro">
        <h2>Links de afiliado</h2>
        <p>Alguns links do Radar Hardware são links de afiliado. Se você comprar por um deles, podemos receber uma comissão.</p>
    </section>
<?php elseif ($caminho === '/privacidade'): ?>
    <h1>Política de privacidade</h1>
    <section class="painel-claro">
        <h2>Dados da conta</h2>
        <p>Para criar e manter sua conta, o Radar Hardware armazena o e-mail, o hash da senha, a data de cadastro e o papel da conta. Usamos esses dados para autenticar o acesso e aplicar as permissões da conta. A confirmação do endereço é exigida para receber alertas por e-mail.</p>
        <p>O site usa um cookie de sessão para manter o login. Para limitar tentativas repetidas de autenticação, o site registra temporariamente um identificador calculado a partir do endereço IP da conexão.</p>
    </section>
    <section class="painel-claro">
        <h2>Exclusão da conta e cópias de segurança</h2>
        <p>As montagens salvas na conta guardam o nome e os itens selecionados. O rascunho de visitante fica no navegador. Quem recebe um link de compartilhamento pode consultar o nome, os itens e os preços atuais da montagem.</p>
        <p>Para excluir sua conta, abra <a href="/conta">Minha conta</a>, escolha <strong>Excluir conta</strong> e confirme com sua senha. A exclusão remove o cadastro e as montagens vinculadas à conta do banco ativo e encerra o acesso à conta.</p>
        <p>Cópias de segurança anteriores à exclusão podem conter o cadastro até que essas cópias sejam removidas. Os backups servem à recuperação do serviço. Favoritos e preços-alvo salvos no navegador podem ser removidos na tela de favoritos ou nas configurações do navegador.</p>
    </section>
    <section class="painel-claro">
        <h2>Preferências de alerta</h2>
        <p>Ao entrar na sua conta, você pode salvar favoritos e regras de alerta. Quando você autoriza o envio e confirma seu endereço, o Radar Hardware usa o provedor de e-mail para enviar os alertas que você configurou. Você pode desativar cada alerta em Favoritos ou pelo link no e-mail.</p>
        <p>Favoritos e preços-alvo registrados neste navegador podem ser removidos na tela de favoritos ou nas configurações do navegador.</p>
    </section>
    <section class="painel-claro">
        <h2>Métricas de visita</h2>
        <p>O Radar Hardware conta visitas às páginas públicas e cliques em “Ver na loja” para acompanhar o uso do site. As métricas são armazenadas como totais por dia, sem cookies de análise nem identificadores de visitantes.</p>
    </section>
    <section class="painel-claro">
        <h2>Links de afiliado e sites externos</h2>
        <p>Ao seguir um link de afiliado, a Awin e a loja de destino podem registrar o clique e associá-lo a uma compra para atribuir a comissão. O tratamento de dados nesses sites segue as respectivas políticas de privacidade.</p>
    </section>
    <section class="painel-claro">
        <h2>Contato sobre privacidade</h2>
        <p>Para tirar dúvidas ou enviar uma solicitação sobre seus dados pessoais, escreva para <a href="mailto:matheus_queiroz_guerreiro@hotmail.com">matheus_queiroz_guerreiro@hotmail.com</a>.</p>
    </section>
<?php elseif (in_array($caminho, ['/produto', '/comparacao'], true)): ?>
    <?php require __DIR__ . '/detalhes-pagina.php'; ?>
<?php else: ?>
    <?php abrirCartaoConta(); ?>
        <h1><?= $titulos[$caminho] ?></h1>
        <p>A recuperação por e-mail ainda está indisponível. Para recuperar o acesso administrativo, fale com o responsável pelo projeto.</p>
        <p><a class="acao-secundaria" href="/login">← Voltar para entrar</a></p>
    <?php fecharCartaoConta(); ?>
<?php endif; ?>
<?php fecharPagina(); ?>
