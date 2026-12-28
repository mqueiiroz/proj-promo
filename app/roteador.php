<?php
declare(strict_types=1);

// Roteador do servidor local: php -S 127.0.0.1:8080 -t web app/roteador.php
$caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if ($caminho === '/api/cupons') {
    require __DIR__ . '/cupons-api.php';
    return true;
}

if ($caminho === '/api/favoritos') {
    require __DIR__ . '/favoritos.php';
    return true;
}

if ($caminho === '/api/montagens') {
    require __DIR__ . '/montagens-api.php';
    return true;
}

if ($caminho === '/montar-pc' || preg_match('~\A/montar-pc/([0-9a-f]{32})\z~', $caminho ?? '', $partesMontagem)) {
    require_once __DIR__ . '/limite-publico.php';
    if (!limitarRequisicoesPublicas('paginas', 60)) {
        return true;
    }
    header('Content-Type: text/html; charset=UTF-8');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self' https://images.kabum.com.br https://media.pichau.com.br; connect-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
    require_once __DIR__ . '/autenticacao.php';
    $autenticado = sessaoAtivaNaNavegacao();
    $tokenMontagem = $partesMontagem[1] ?? '';
    if ($tokenMontagem !== '') {
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
    }
    require __DIR__ . '/montagem-pagina.php';
    return true;
}

if (in_array($caminho, ['/alertas/cancelar', '/alertas/confirmar-email'], true)) {
    require __DIR__ . '/links-alertas.php';
    return true;
}

if ($caminho === '/api/metricas') {
    require __DIR__ . '/metricas.php';
    registrarMetricaHttp();
    return true;
}

if ($caminho === '/robots.txt' || $caminho === '/sitemap.xml') {
    require __DIR__ . '/rastreamento.php';
    return true;
}

if (in_array($caminho, ['/login', '/painel', '/logout', '/criar-conta', '/conta'], true)) {
    require __DIR__ . '/painel.php';
    return true;
}

$idProduto = null;
if ($caminho === '/produto.html') {
    $idProduto = $_GET['id'] ?? null;
} elseif (preg_match('~\A/(?:produto|comparador)/([1-9][0-9]{0,37})(?:/[^/]+)?/?\z~', $caminho ?? '', $partes)) {
    $idProduto = $partes[1];
}
$categoriaMeta = null;
if (preg_match('~\A/categoria/([a-z0-9-]+)(/?)\z~', $caminho ?? '', $partesCategoria)) {
    require_once __DIR__ . '/limite-publico.php';
    if (!limitarRequisicoesPublicas('paginas', 60)) {
        return true;
    }
    require_once __DIR__ . '/categorias.php';
    $categoriaEncontrada = categoriaPorSlug($partesCategoria[1]);
    if ($categoriaEncontrada !== null) {
        if ($partesCategoria[2] === '/') {
            header('Location: /categoria/' . $categoriaEncontrada['slug'], true, 301);
            return true;
        }
        $categoriaMeta = $categoriaEncontrada;
        $caminho = '/categoria';
    }
}

$home = in_array($caminho, ['/', '/index.html'], true);
if ($home || in_array($caminho, ['/cupons', '/explorar', '/comparador', '/produto.html'], true) || $idProduto !== null) {
    require_once __DIR__ . '/limite-publico.php';
    if (!limitarRequisicoesPublicas('paginas', 60)) {
        return true;
    }
}

if (is_string($idProduto) && preg_match('/\A[1-9][0-9]{0,37}\z/', $idProduto)) {
    ini_set('display_errors', '0');
    require __DIR__ . '/banco.php';
    require __DIR__ . '/produto-url.php';
    try {
        $banco = conectarBanco();
        $consulta = $banco->prepare(
            'SELECT p.NOME, p.IMAGEM_URL, p.PRECO_ATUAL, p.DISPONIVEL, l.NOME AS LOJA_NOME
             FROM PRODUTO p JOIN LOJA l ON l.ID = p.LOJA_ID
             WHERE p.ID = CAST(:id AS DECIMAL(38, 0)) AND l.ATIVA = 1'
        );
        $consulta->execute(['id' => $idProduto]);
        $produto = $consulta->fetch();
    } catch (Throwable) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Não foi possível carregar o produto. Tente novamente mais tarde.';
        return true;
    }
    if ($produto !== false) {
        $nomeProduto = $produto['NOME'];
        $comparador = str_starts_with($caminho, '/comparador/');
        $urlProduto = urlProduto($idProduto, $nomeProduto);
        if ($comparador) {
            $urlProduto = '/comparador' . substr($urlProduto, strlen('/produto'));
        }
        if ($caminho !== $urlProduto) {
            header('Location: ' . $urlProduto, true, 302);
            return true;
        }
        $produtoMeta = [
            'id' => $idProduto,
            'nome' => $nomeProduto,
            'loja' => $produto['LOJA_NOME'],
            'url' => $urlProduto,
            'imagem' => $produto['IMAGEM_URL'],
            'preco' => $produto['PRECO_ATUAL'] === null ? null : (string) $produto['PRECO_ATUAL'],
            'disponivel' => (int) $produto['DISPONIVEL'] === 1,
        ];
        $caminho = $comparador ? '/comparacao' : '/produto';
    }
}

if ($home || isset($urlProduto) || $categoriaMeta !== null || in_array($caminho, ['/cupons', '/explorar', '/comparador', '/favoritos', '/sobre', '/privacidade', '/recuperar-senha'], true)) {
    header('Content-Type: text/html; charset=UTF-8');
    $cacheSegundos = match ($caminho) {
        '/', '/index.html', '/explorar', '/categoria', '/comparador', '/produto', '/comparacao' => 300,
        '/sobre', '/privacidade' => 3600,
        default => null,
    };
    if ($cacheSegundos !== null && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
        header("Cache-Control: public, max-age={$cacheSegundos}, must-revalidate");
    }
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self' https://images.kabum.com.br https://media.pichau.com.br; connect-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'");
    require_once __DIR__ . '/autenticacao.php';
    $autenticado = sessaoAtivaNaNavegacao($banco ?? null);
    require __DIR__ . ($home ? '/inicio.php' : '/paginas.php');
    return true;
}

if ($caminho === '/api/produtos') {
    require dirname(__DIR__) . '/web/api/produtos.php';
    return true;
}

if (in_array($caminho, [
    '/app.js', '/tema.js', '/style.css', '/home.css', '/compartilhar.png', '/radar.svg', '/hardware.svg', '/api/produtos.php', '/api/produto.php',
    '/produto.js', '/explorar.js', '/favoritos.js', '/metricas.js', '/paginas.css', '/vendor/chart.umd.min.js', '/fonts/InterVariable.woff2',
    '/montagem.js', '/montagem-exportar.js', '/cupons.js',
], true)) {
    return false; // O servidor entrega o arquivo estático ou executa o endpoint PHP.
}

http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Página não encontrada';
return true;
