<?php
declare(strict_types=1);

require __DIR__ . '/banco.php';
require __DIR__ . '/autenticacao.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/produto-url.php';

ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$permitidos = match ($caminho) {
    '/login', '/criar-conta' => ['GET', 'POST'],
    '/logout' => ['POST'],
    default => ['GET'],
};
if (!in_array($metodo, $permitidos, true)) {
    http_response_code(405);
    header('Allow: ' . implode(', ', $permitidos));
    return;
}

$mensagem = '';
$papel = null;
try {
    iniciarSessaoPainel();
    if (isset($_SESSION['usuario_id'])) {
        $papel = papelConta((string) $_SESSION['usuario_id']);
        if ($papel === null) {
            $_SESSION = [];
        }
    }
    if ($metodo === 'POST' && !tokenPainelValido()) {
        http_response_code(403);
        $mensagem = 'Sessão do formulário expirada. Recarregue a página e tente novamente.';
    } elseif ($caminho === '/logout') {
        $_SESSION = [];
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600, 'path' => $cookie['path'],
            'secure' => $cookie['secure'], 'httponly' => true, 'samesite' => 'Strict',
        ]);
        session_destroy();
        header('Location: /login', true, 303);
        return;
    } elseif (in_array($caminho, ['/painel', '/conta'], true) && !isset($_SESSION['usuario_id'])) {
        header('Location: /login', true, 303);
        return;
    } elseif ($caminho === '/painel' && $papel !== 'administrador') {
        http_response_code(403);
        abrirPagina('Acesso restrito', $caminho);
        echo '<h1>Acesso restrito</h1><p>O painel é exclusivo de administradores.</p><a href="/conta">Minha conta</a>';
        fecharPagina();
        return;
    } elseif ($caminho === '/criar-conta') {
        if ($papel !== null) {
            header('Location: /conta', true, 303);
            return;
        }
        if ($metodo === 'POST') {
            $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
            $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
            if (!registrarTentativaPainel()) {
                http_response_code(429);
                header('Retry-After: 300');
                $mensagem = 'Muitas tentativas. Aguarde alguns minutos e tente novamente.';
            } elseif (!emailPainelValido($email) || strlen($senha) > 1024 || str_contains($senha, "\0")
                || preg_match('/\A.{8,}\z/us', $senha) !== 1) {
                http_response_code(422);
                $mensagem = 'Informe um e-mail válido e uma senha de pelo menos 8 caracteres.';
            } elseif (!criarContaVisitante($email, $senha)) {
                http_response_code(409);
                $mensagem = 'Não foi possível criar a conta com esse e-mail. Se já tiver uma conta, entre.';
            } else {
                $_SESSION['cadastro_concluido'] = true;
                header('Location: /login', true, 303);
                return;
            }
        }
    } elseif ($caminho === '/login') {
        if (!isset($_SESSION['usuario_id']) && $metodo === 'POST') {
            if (!registrarTentativaPainel()) {
                http_response_code(429);
                header('Retry-After: 300');
                $mensagem = 'Muitas tentativas. Aguarde alguns minutos e tente novamente.';
            } else {
                $email = $_POST['email'] ?? '';
                $senha = $_POST['senha'] ?? '';
                $usuario = autenticarConta(is_string($email) ? strtolower(trim($email)) : '', is_string($senha) ? $senha : '');
                if ($usuario !== null) {
                    if (!session_regenerate_id(true)) {
                        throw new RuntimeException('Sessão indisponível.');
                    }
                    $papel = $usuario['PAPEL'];
                    $_SESSION = ['usuario_id' => (string) $usuario['ID'], 'ultima_atividade' => time()];
                } else {
                    http_response_code(401);
                    $mensagem = 'E-mail ou senha inválidos.';
                }
            }
        }
        if (isset($_SESSION['usuario_id'])) {
            header('Location: ' . ($papel === 'administrador' ? '/painel' : '/conta'), true, 303);
            return;
        }
    }
    $autenticado = isset($_SESSION['usuario_id']);
    if ($autenticado) {
        $_SESSION['ultima_atividade'] = time();
    }
    $csrf = tokenPainel();
    $cadastroConcluido = $caminho === '/login' && $metodo === 'GET' && !empty($_SESSION['cadastro_concluido']);
    if ($cadastroConcluido) {
        unset($_SESSION['cadastro_concluido']);
    }
} catch (Throwable $erro) {
    http_response_code(503);
    echo 'O painel está temporariamente indisponível.';
    return;
}
$mostrarPainel = $papel === 'administrador' && $caminho === '/painel';
$secao = $mostrarPainel ? ($_GET['secao'] ?? '') : '';
$mostrarProdutos = $secao === 'produtos';
$mostrarMetricas = $secao === 'metricas';
$tituloPainel = match ($secao) {
    'produtos' => 'Produtos',
    'metricas' => 'Métricas do site',
    default => 'Gestão de ofertas',
};
session_write_close();
$monitoramento = null;
$catalogo = null;
$metricas = null;
if ($mostrarPainel) {
    require __DIR__ . '/monitoramento.php';
    $falhaLocal = lerFalhaLocalColeta();
    $paginaEventos = filter_input(INPUT_GET, 'eventos', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, 20)],
    ]) ?: 1;
    try {
        $banco = conectarBanco();
        if ($mostrarProdutos) {
            $catalogo = consultarCatalogoPainel($banco);
        } elseif ($mostrarMetricas) {
            require __DIR__ . '/metricas.php';
            $metricas = consultarMetricas($banco);
        } else {
            $monitoramento = consultarMonitoramento($banco, $paginaEventos);
        }
    } catch (Throwable $erro) {
        http_response_code(503);
    }
}
abrirPagina(match (true) {
    $mostrarPainel => 'Painel administrativo',
    $autenticado => 'Minha conta',
    $caminho === '/criar-conta' => 'Criar conta',
    default => 'Entrar',
}, $caminho, [], $autenticado);
?>
    <?php if ($mensagem !== ''): ?>
        <p role="alert"><?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <?php if ($cadastroConcluido): ?><p role="status">Conta criada. Entre com seu e-mail e senha.</p><?php endif; ?>
    <?php if ($autenticado): ?>
        <div class="painel-topo">
            <div>
                <h1><?= $mostrarPainel ? $tituloPainel : 'Minha conta' ?></h1>
                <?php if ($mostrarPainel && !$mostrarProdutos && !$mostrarMetricas): ?><p>Acompanhe as consultas ao feed e a última importação de cada produto.</p><?php endif; ?>
                <?php if (!$mostrarPainel): ?><a href="/favoritos">Favoritos e alertas</a><?php endif; ?>
                <?php if (!$mostrarPainel && $papel === 'administrador'): ?><a href="/painel">Painel administrativo</a><?php endif; ?>
            </div>
            <form action="/logout" method="post">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <button class="home-botao" type="submit">Sair</button>
            </form>
        </div>
        <?php if ($mostrarPainel): ?>
            <div class="painel-grade">
            <nav class="painel-secoes" aria-label="Seções do painel">
                <a class="acao-secundaria" href="/painel"<?= !$mostrarProdutos && !$mostrarMetricas ? ' aria-current="page"' : '' ?>>Gestão de ofertas</a>
                <a class="acao-secundaria" href="/painel?secao=produtos"<?= $mostrarProdutos ? ' aria-current="page"' : '' ?>>Produtos</a>
                <a class="acao-secundaria" href="/painel?secao=metricas"<?= $mostrarMetricas ? ' aria-current="page"' : '' ?>>Métricas</a>
            </nav>
            <div class="painel-conteudo">
            <?php require __DIR__ . match (true) {
                $mostrarProdutos => '/produtos-painel.php',
                $mostrarMetricas => '/metricas-painel.php',
                default => '/monitoramento-painel.php',
            }; ?>
            </div>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <?php abrirCartaoConta(); ?>
        <?php $criandoConta = $caminho === '/criar-conta'; ?>
        <h1><?= $criandoConta ? 'Criar conta' : 'Entrar' ?></h1>
        <form class="formulario-painel" action="<?= $criandoConta ? '/criar-conta' : '/login' ?>" method="post">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" autocomplete="username" maxlength="200" required>
            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" autocomplete="<?= $criandoConta ? 'new-password' : 'current-password' ?>" maxlength="1024" <?= $criandoConta ? 'minlength="8"' : '' ?> required>
            <button class="home-botao" type="submit"><?= $criandoConta ? 'Criar conta' : 'Entrar' ?></button>
        </form>
        <nav class="conta-links" aria-label="Opções da conta">
            <?php if ($criandoConta): ?>
                <a class="acao-secundaria" href="/login">Já tenho conta</a>
            <?php else: ?>
                <a class="acao-secundaria" href="/criar-conta">Criar conta</a>
                <a class="acao-secundaria" href="/recuperar-senha">Esqueci minha senha</a>
            <?php endif; ?>
        </nav>
        <?php fecharCartaoConta(); ?>
    <?php endif; ?>
<?php fecharPagina(); ?>
