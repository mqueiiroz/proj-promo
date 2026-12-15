<?php
declare(strict_types=1);

require_once __DIR__ . '/autenticacao.php';
require_once __DIR__ . '/banco.php';
require_once __DIR__ . '/limite-publico.php';
require_once __DIR__ . '/montagens.php';

function responderMontagens(int $status, array $dados): void
{
    http_response_code($status);
    $dados['consultado_em'] = (new DateTimeImmutable('now', new DateTimeZone('America/Manaus')))->format(DATE_ATOM);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function responderLeituraMontagens(?string $usuario): void
{
    $acao = $_GET['acao'] ?? 'sessao';
    if ($acao === 'sessao') {
        iniciarSessaoPainel();
        $usuario = $_SESSION['usuario_id'] ?? null;
        $csrf = tokenPainel();
        session_write_close();
        responderMontagens(200, [
            'csrf' => $csrf, 'autenticado' => $usuario !== null,
            'montagens' => $usuario === null ? [] : listarMontagensConta(conectarBanco(), $usuario),
        ]);
        return;
    }
    if ($acao === 'catalogo') {
        $categoria = $_GET['categoria'] ?? null;
        $busca = $_GET['busca'] ?? '';
        if (!is_string($categoria) || !isset(CATEGORIAS_MONTAGEM[$categoria])
            || !is_string($busca) || strlen($busca) > 240) {
            throw new DomainException('Categoria ou busca inválida.', 400);
        }
        $termos = preg_split('/\s+/', trim($busca), -1, PREG_SPLIT_NO_EMPTY);
        responderMontagens(200, ['pecas' => buscarPecasMontagem(conectarBanco(), $categoria, $termos)]);
        return;
    }
    if ($acao === 'pecas') {
        $ids = $_GET['ids'] ?? [];
        if (!is_array($ids) || !array_is_list($ids) || count($ids) > count(CATEGORIAS_MONTAGEM)
            || array_filter($ids, 'idPecaMontagemValido') !== $ids) {
            throw new DomainException('Seleção de peças inválida.', 400);
        }
        responderMontagens(200, ['pecas' => (object) consultarPecasMontagem(conectarBanco(), array_unique($ids))]);
        return;
    }
    if (in_array($acao, ['publica', 'conta'], true)) {
        $privada = $acao === 'conta';
        if ($privada && $usuario === null) {
            throw new DomainException('Entre para acessar suas montagens.', 401);
        }
        $chave = $_GET[$privada ? 'id' : 'token'] ?? null;
        $montagem = idMontagemValido($chave)
            ? consultarMontagem(conectarBanco(), $chave, $privada ? $usuario : null) : null;
        if ($montagem === null) {
            throw new DomainException('Montagem não encontrada.', 404);
        }
        responderMontagens(200, ['montagem' => $montagem]);
        return;
    }
    throw new DomainException('Solicitação inválida.', 400);
}

function gravarRequisicaoMontagem(?string $usuario): void
{
    $acao = $_POST['acao'] ?? null;
    $id = $_POST['id'] ?? null;
    if (!in_array($acao, ['salvar', 'compartilhar', 'excluir'], true) || ($id !== null && !idMontagemValido($id))) {
        throw new DomainException('Solicitação inválida.', 400);
    }
    $publicar = $acao === 'compartilhar';
    if (!$publicar && $usuario === null) {
        throw new DomainException('Entre para atualizar suas montagens.', 401);
    }
    if ($acao === 'excluir') {
        $banco = conectarBanco();
        $consulta = $banco->prepare('DELETE FROM MONTAGEM WHERE ID = :id AND USUARIO_ID = :usuario AND TOKEN_PUBLICO IS NULL');
        $consulta->execute(['id' => $id, 'usuario' => $usuario]);
        if ($consulta->rowCount() !== 1) {
            throw new DomainException('Montagem não encontrada.', 404);
        }
        responderMontagens(200, ['excluida' => true, 'montagens' => listarMontagensConta($banco, $usuario)]);
        return;
    }

    $nome = $_POST['nome'] ?? '';
    $nome = is_string($nome) ? trim($nome) : '';
    $selecao = $_POST['itens'] ?? '';
    $itens = is_string($selecao) ? json_decode($selecao, true, 5) : null;
    if (preg_match('/\A[^\p{C}]{1,100}\z/u', $nome) !== 1 || !is_array($itens) || !$itens
        || array_diff_key($itens, CATEGORIAS_MONTAGEM)) {
        throw new DomainException('Informe um nome e selecione pelo menos uma peça.', 422);
    }
    foreach ($itens as $produto) {
        if ($produto !== null && !idPecaMontagemValido($produto)) {
            throw new DomainException('Seleção de peças inválida.', 422);
        }
    }
    $banco = conectarBanco();
    $dados = salvarMontagem($banco, $usuario, $publicar ? null : $id, $nome, $itens, $publicar);
    if (!$publicar) {
        $dados['montagens'] = listarMontagensConta($banco, $usuario);
    }
    responderMontagens(200, $dados);
}

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    responderMontagens(405, ['erro' => 'Método não permitido.']);
    return;
}
if (!limitarRequisicoesPublicas($metodo === 'GET' ? 'montagens-leitura' : 'montagens-gravacao', $metodo === 'GET' ? 120 : 20)) {
    return;
}

try {
    $usuario = null;
    if (($metodo === 'POST' || ($_GET['acao'] ?? '') === 'conta') && isset($_COOKIE[COOKIE_CONTA])) {
        iniciarSessaoPainel();
        $usuario = $_SESSION['usuario_id'] ?? null;
    }
    if ($metodo === 'GET') {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        responderLeituraMontagens($usuario);
    } elseif (session_status() !== PHP_SESSION_ACTIVE || !tokenPainelValido()) {
        responderMontagens(403, ['erro' => 'Atualize a página para continuar.']);
    } else {
        session_write_close();
        gravarRequisicaoMontagem($usuario);
    }
} catch (DomainException $erro) {
    responderMontagens($erro->getCode(), ['erro' => $erro->getMessage()]);
} catch (Throwable $erro) {
    error_log(sprintf('Falha nas montagens (%s, %s:%d)', get_class($erro), basename($erro->getFile()), $erro->getLine()));
    responderMontagens(503, ['erro' => 'Não foi possível acessar as montagens. Tente novamente.']);
}
