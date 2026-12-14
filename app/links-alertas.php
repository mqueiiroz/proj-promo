<?php
declare(strict_types=1);

require_once __DIR__ . '/banco.php';
require_once __DIR__ . '/autenticacao.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/alertas-preco.php';

function confirmarEmailAlerta(PDO $banco, string $token): bool
{
    $consulta = $banco->prepare(
        'UPDATE USUARIO SET EMAIL_CONFIRMADO_EM = CURRENT_TIMESTAMP,
                            EMAIL_CONFIRMACAO_HASH = NULL, EMAIL_CONFIRMACAO_EXPIRA_EM = NULL
         WHERE EMAIL_CONFIRMACAO_HASH = :resumo AND EMAIL_CONFIRMACAO_EXPIRA_EM > CURRENT_TIMESTAMP
           AND EMAIL_CONFIRMADO_EM IS NULL'
    );
    $consulta->execute(['resumo' => hash('sha256', $token)]);
    return $consulta->rowCount() === 1;
}

function cancelarAlertaPeloLink(PDO $banco, string $token): bool
{
    $banco->beginTransaction();
    try {
        $consulta = $banco->prepare(
            'SELECT USUARIO_ID, PRODUTO_ID FROM ALERTA_PRECO WHERE TOKEN_CANCELAMENTO = :token FOR UPDATE'
        );
        $consulta->execute(['token' => $token]);
        $alerta = $consulta->fetch();
        if ($alerta !== false) {
            desativarAlertaPreco($banco, (string) $alerta['USUARIO_ID'], (string) $alerta['PRODUTO_ID']);
        }
        $banco->commit();
        return $alerta !== false;
    } catch (Throwable $erro) {
        $banco->rollBack();
        throw $erro;
    }
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    return;
}
$cancelar = $caminho === '/alertas/cancelar';
$titulo = $cancelar ? 'Cancelar alerta de preço' : 'Confirmar e-mail';
$token = ($metodo === 'POST' ? $_POST : $_GET)['token'] ?? null;
$mensagem = null;
if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/', $token)) {
    http_response_code(404);
    $mensagem = 'Este link é inválido ou expirou.';
} elseif ($metodo === 'POST') {
    try {
        $banco = conectarBanco();
        $sucesso = $cancelar ? cancelarAlertaPeloLink($banco, $token) : confirmarEmailAlerta($banco, $token);
        if (!$sucesso) {
            http_response_code(404);
            $mensagem = 'Este link é inválido ou expirou.';
        } else {
            $mensagem = $cancelar ? 'Seu alerta foi desativado.' : 'Seu e-mail foi confirmado.';
        }
    } catch (Throwable) {
        http_response_code(503);
        $mensagem = 'Não foi possível concluir a solicitação. Abra o link e tente novamente.';
    }
}
abrirPagina($titulo, $caminho, autenticado: sessaoAtivaNaNavegacao($banco ?? null));
abrirCartaoConta();
?>
<h1><?= $titulo ?></h1>
<?php if ($mensagem !== null): ?>
    <p role="status"><?= $mensagem ?></p>
    <a class="acao-secundaria" href="/favoritos">Ver favoritos e alertas</a>
<?php else: ?>
    <p><?= $cancelar ? 'Confirme para desativar o alerta deste produto.' : 'Confirme o endereço da sua conta para receber alertas de preço.' ?></p>
    <form class="formulario-painel" action="<?= $caminho ?>" method="post">
        <input type="hidden" name="token" value="<?= $token ?>">
        <button type="submit" class="home-botao"><?= $titulo ?></button>
    </form>
<?php endif; ?>
<?php fecharCartaoConta(); fecharPagina(); ?>
