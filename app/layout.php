<?php
declare(strict_types=1);

require_once __DIR__ . '/metadados.php';

function urlAsset(string $caminho): string
{
    $arquivo = dirname(__DIR__) . '/web' . $caminho;
    $hash = is_file($arquivo) ? hash_file('sha256', $arquivo) : false;
    return $hash === false ? $caminho : $caminho . '?v=' . substr($hash, 0, 12);
}

function abrirPagina(string $titulo, string $pagina, array $scripts = [], bool $autenticado = false, ?array $produtoMeta = null, ?array $categoriaMeta = null): void
{
    $inicio = $pagina === '/';
    $estilos = $inicio ? ['/style.css', '/home.css'] : ['/style.css', '/home.css', '/paginas.css'];
    $links = ['/' => 'Início', '/explorar' => 'Ofertas', '/cupons' => 'Cupons', '/montar-pc' => 'Montar PC', '/favoritos' => 'Favoritos'];
    $paginaAtiva = match ($pagina) {
        '/produto', '/comparador', '/comparacao', '/categoria' => '/explorar',
        default => $pagina,
    };
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?> | Radar Hardware</title>
    <link rel="icon" type="image/svg+xml" sizes="any" href="<?= htmlspecialchars(urlAsset('/radar.svg'), ENT_QUOTES, 'UTF-8') ?>">
    <?php imprimirMetadados($titulo, $pagina, $produtoMeta, $categoriaMeta); ?>
    <?php if ($inicio): ?>
        <link rel="preload" href="/api/produtos.php?page=1&amp;home=1" as="fetch" crossorigin>
    <?php elseif (isset($produtoMeta['id'])): ?>
        <link rel="preload" href="/api/produto.php?id=<?= htmlspecialchars($produtoMeta['id'], ENT_QUOTES, 'UTF-8') ?>&amp;comparar=1" as="fetch" crossorigin>
    <?php endif; ?>
    <script src="<?= htmlspecialchars(urlAsset('/tema.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php foreach ($estilos as $estilo): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars(urlAsset($estilo), ENT_QUOTES, 'UTF-8') ?>">
    <?php endforeach; ?>
    <?php foreach ($scripts as $script): ?>
        <script src="<?= htmlspecialchars(urlAsset($script), ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php endforeach; ?>
</head>
<body class="<?= $inicio ? 'home radar inicio' : 'home paginas radar' ?>">
<a class="pular-conteudo" href="#conteudo-principal">Pular para o conteúdo</a>
<header class="home-topo">
    <div class="home-largura home-barra">
        <a class="home-marca" href="/"><img src="/radar.svg" width="40" height="40" alt=""><strong>Radar Hardware</strong></a>
        <nav aria-label="Navegação principal">
            <?php foreach ($links as $url => $texto): ?>
                <a href="<?= $url ?>"<?= $paginaAtiva === $url ? ' aria-current="page"' : '' ?>><?= $texto ?></a>
            <?php endforeach; ?>
        </nav>
        <a class="botao-secundario topo-busca" href="/explorar#busca">Buscar hardware…</a>
        <a class="home-botao home-entrar" href="<?= $autenticado ? '/conta' : '/login' ?>"><?= $autenticado ? 'Minha conta' : 'Entrar' ?></a>
        <button class="botao-secundario" id="alternar-tema" type="button" aria-label="Tema claro" aria-pressed="false" hidden>
            <span class="icone-tema-sol" aria-hidden="true">☀︎</span>
            <span class="icone-tema-lua" aria-hidden="true">☾</span>
        </button>
    </div>
</header>
<main class="home-largura" id="conteudo-principal" tabindex="-1">
    <?php
}

function fecharPagina(): void
{
    ?>
</main>
<footer class="home-largura home-rodape">
    <span>Radar Hardware</span>
    <nav aria-label="Informações"><a href="/sobre">Como funciona</a><a href="/privacidade">Política de privacidade</a></nav>
</footer>
</body>
</html>
    <?php
}

function abrirCartaoConta(): void
{
    ?>
<div class="conta-grade">
    <aside class="painel-claro conta-marca">
        <img src="/radar.svg" width="72" height="72" alt="" loading="lazy" decoding="async">
        <p class="rotulo">Radar Hardware</p>
        <p class="conta-chamada">Compre no momento certo.</p>
    </aside>
    <section class="cartao-conta">
    <?php
}

function fecharCartaoConta(): void
{
    ?>
    </section>
</div>
    <?php
}
