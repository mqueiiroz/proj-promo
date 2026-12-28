<?php
declare(strict_types=1);

require __DIR__ . '/banco.php';
require __DIR__ . '/autenticacao.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/produto-url.php';

ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$permitidos = match ($caminho) {
    '/painel' => in_array($_GET['secao'] ?? '', ['cupons', 'vinculos'], true) ? ['GET', 'POST'] : ['GET'],
    '/login', '/criar-conta', '/conta' => ['GET', 'POST'],
    '/logout' => ['POST'],
    default => ['GET'],
};
if (!in_array($metodo, $permitidos, true)) {
    http_response_code(405);
    header('Allow: ' . implode(', ', $permitidos));
    return;
}

$mensagem = '';
$conta = null;
$papel = null;
try {
    iniciarSessaoPainel();
    if (isset($_SESSION['usuario_id'])) {
        $conta = dadosConta((string) $_SESSION['usuario_id']);
        $papel = $conta['PAPEL'] ?? null;
        if ($conta === null) {
            $_SESSION = [];
        }
    }
    if ($metodo === 'POST' && !tokenPainelValido()) {
        http_response_code(403);
        $mensagem = 'Sessão do formulário expirada. Recarregue a página e tente novamente.';
    } elseif ($caminho === '/logout') {
        encerrarSessaoConta();
        header('Location: /login', true, 303);
        return;
    } elseif (in_array($caminho, ['/painel', '/conta'], true) && !isset($_SESSION['usuario_id'])) {
        header('Location: /login', true, 303);
        return;
    } elseif ($caminho === '/conta' && $metodo === 'POST') {
        $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
        if (($_POST['confirmar_exclusao'] ?? null) !== 'sim') {
            http_response_code(422);
            $mensagem = 'Confirme a exclusão para continuar.';
        } elseif (!registrarTentativaPainel()) {
            http_response_code(429);
            header('Retry-After: 300');
            $mensagem = 'Muitas tentativas. Aguarde alguns minutos e tente novamente.';
        } elseif (!excluirConta((string) $_SESSION['usuario_id'], $senha)) {
            http_response_code(403);
            $mensagem = 'Não foi possível excluir a conta. Confira sua senha e tente novamente.';
        } else {
            encerrarSessaoConta();
            header('Location: /login?conta=excluida', true, 303);
            return;
        }
    } elseif ($caminho === '/painel' && $papel !== 'administrador') {
        http_response_code(403);
        abrirPagina('Acesso restrito', $caminho, autenticado: true);
        echo '<h1>Acesso restrito</h1><p>O painel é exclusivo de administradores.</p><a href="/conta">Minha conta</a>';
        fecharPagina();
        return;
    } elseif ($caminho === '/criar-conta') {
        if ($papel !== null) {
            header('Location: /', true, 303);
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
            } elseif (($novoUsuario = criarContaVisitante($email, $senha)) === null) {
                http_response_code(409);
                $mensagem = 'Não foi possível criar a conta com esse e-mail. Se já tiver uma conta, entre.';
            } else {
                iniciarContaAutenticada($novoUsuario);
                header('Location: /', true, 303);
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
                    $papel = $usuario['PAPEL'];
                    iniciarContaAutenticada((string) $usuario['ID']);
                } else {
                    http_response_code(401);
                    $mensagem = 'E-mail ou senha inválidos.';
                }
            }
        }
        if (isset($_SESSION['usuario_id'])) {
            header('Location: ' . ($papel === 'administrador' ? '/painel' : '/'), true, 303);
            return;
        }
    }
    $autenticado = isset($_SESSION['usuario_id']);
    $csrf = tokenPainel();
} catch (Throwable $erro) {
    error_log(sprintf('Falha no painel (%s): %s em %s:%d, código %s',
        $caminho, get_class($erro), basename($erro->getFile()), $erro->getLine(), $erro->getCode()));
    http_response_code(503);
    echo 'O painel está temporariamente indisponível.';
    return;
}
$mostrarPainel = $papel === 'administrador' && $caminho === '/painel';
$secao = $mostrarPainel ? ($_GET['secao'] ?? '') : '';
$mostrarProdutos = $secao === 'produtos';
$mostrarMetricas = $secao === 'metricas';
$mostrarCupons = $secao === 'cupons';
$mostrarVinculos = $secao === 'vinculos';
$tituloPainel = match ($secao) {
    'vinculos' => 'Vínculos entre ofertas',
    'cupons' => 'Cupons',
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
        if ($mostrarVinculos) {
            require_once __DIR__ . '/vinculos.php';
            try {
                if ($metodo === 'POST' && $mensagem === '') {
                    alterarVinculo($banco, $_POST);
                    header('Location: /painel?secao=vinculos&resultado=' . $_POST['acao'], true, 303);
                    return;
                }
                $vinculos = consultarVinculos($banco, $_GET);
            } catch (InvalidArgumentException $erro) {
                http_response_code(422);
                $mensagem = $erro->getMessage();
                $vinculos = consultarVinculos($banco, []);
            }
        } elseif ($mostrarCupons) {
            require __DIR__ . '/cupons.php';
            $lojas = lojasCupom($banco);
            $categorias = array_keys(CATEGORIAS_CUPOM);
            $categorias = array_diff($categorias, ['GERAL']);
            if ($metodo === 'POST' && $mensagem === '') {
                try {
                    salvarCupom($banco, $_POST, $lojas, $categorias);
                    header('Location: /painel?secao=cupons&salvo=1', true, 303);
                    return;
                } catch (InvalidArgumentException $erro) {
                    http_response_code(422);
                    $mensagem = $erro->getMessage();
                }
            }
            $cupons = listarCupons($banco, true);
        } elseif ($mostrarProdutos) {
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
    <?php if ($autenticado): ?>
        <div class="painel-topo">
            <div>
                <h1><?= $mostrarPainel ? $tituloPainel : 'Minha conta' ?></h1>
                <?php if ($mostrarPainel && !$mostrarProdutos && !$mostrarMetricas && !$mostrarCupons): ?><p>Acompanhe as consultas ao feed e a última importação de cada produto.</p><?php endif; ?>
            </div>
            <form action="/logout" method="post">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <button class="home-botao" type="submit">Sair</button>
            </form>
        </div>
        <?php if ($caminho === '/conta' && $conta !== null): ?>
            <section class="painel-claro">
                <h2>Dados da conta</h2>
                <dl class="dados-conta">
                    <dt>E-mail cadastrado</dt>
                    <dd><?= htmlspecialchars($conta['EMAIL'], ENT_QUOTES, 'UTF-8') ?></dd>
                    <dt>Data de cadastro</dt>
                    <dd><?= (new DateTimeImmutable($conta['CRIADO_EM']))->format('d/m/Y') ?></dd>
                </dl>
                <?php if ($papel === 'administrador'): ?><p><a href="/painel">Abrir painel administrativo</a></p><?php endif; ?>
            </section>
            <section class="painel-claro">
                <h2>Favoritos e alertas</h2>
                <p>Favoritos e preços-alvo ficam salvos neste navegador. <a href="/favoritos">Ver favoritos</a></p>
            </section>
            <section class="painel-claro">
                <h2>Privacidade</h2>
                <p><a href="/privacidade">Consultar a política de privacidade</a></p>
                <details class="privacidade-conta"<?= $metodo === 'POST' ? ' open' : '' ?>>
                    <summary>Excluir conta</summary>
                    <p>A exclusão remove os dados da conta do banco ativo e encerra o acesso. Para apagar também os favoritos locais, remova-os na tela de favoritos ou limpe os dados do site no navegador.</p>
                    <form class="formulario-painel excluir-conta" action="/conta" method="post">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <label for="excluir-senha">Senha atual</label>
                        <input id="excluir-senha" name="senha" type="password" autocomplete="current-password" maxlength="1024" required>
                        <label class="confirmar-exclusao"><input type="checkbox" name="confirmar_exclusao" value="sim" required> Confirmo a exclusão definitiva da minha conta.</label>
                        <button class="home-botao" type="submit">Excluir minha conta</button>
                    </form>
                </details>
            </section>
        <?php endif; ?>
        <?php if ($mostrarPainel): ?>
            <div class="painel-grade">
            <nav class="painel-secoes" aria-label="Seções do painel">
                <a class="acao-secundaria" href="/painel"<?= !$mostrarProdutos && !$mostrarMetricas && !$mostrarCupons && !$mostrarVinculos ? ' aria-current="page"' : '' ?>>Gestão de ofertas</a>
                <a class="acao-secundaria" href="/painel?secao=vinculos"<?= $mostrarVinculos ? ' aria-current="page"' : '' ?>>Vínculos</a>
                <a class="acao-secundaria" href="/painel?secao=cupons"<?= $mostrarCupons ? ' aria-current="page"' : '' ?>>Cupons</a>
                <a class="acao-secundaria" href="/painel?secao=produtos"<?= $mostrarProdutos ? ' aria-current="page"' : '' ?>>Produtos</a>
                <a class="acao-secundaria" href="/painel?secao=metricas"<?= $mostrarMetricas ? ' aria-current="page"' : '' ?>>Métricas</a>
            </nav>
            <div class="painel-conteudo">
            <?php require __DIR__ . match (true) {
                $mostrarVinculos => '/vinculos-painel.php',
                $mostrarCupons => '/cupons-painel.php',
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
        <?php if ($caminho === '/login' && $metodo === 'GET' && ($_GET['conta'] ?? null) === 'excluida'): ?>
            <p role="status">Sua conta foi excluída.</p>
        <?php endif; ?>
        <form class="formulario-painel" action="<?= $criandoConta ? '/criar-conta' : '/login' ?>" method="post">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" autocomplete="username" maxlength="200" required>
            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" autocomplete="<?= $criandoConta ? 'new-password' : 'current-password' ?>" maxlength="1024" <?= $criandoConta ? 'minlength="8"' : '' ?> required>
            <button class="home-botao" type="submit"><?= $criandoConta ? 'Criar conta' : 'Entrar' ?></button>
        </form>
        <?php if ($criandoConta): ?><p><a class="acao-secundaria" href="/privacidade">Política de privacidade</a></p><?php endif; ?>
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
