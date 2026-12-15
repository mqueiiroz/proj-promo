<?php
declare(strict_types=1);

require_once __DIR__ . '/autenticacao.php';
require_once __DIR__ . '/banco.php';
require_once __DIR__ . '/alertas-preco.php';

function responderFavoritos(int $status, array $dados): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($dados, JSON_THROW_ON_ERROR);
}

function consultarIdsFavoritos(PDO $banco, string $usuario): array
{
    $consulta = $banco->prepare('SELECT PRODUTO_ID FROM FAVORITO WHERE USUARIO_ID = :usuario ORDER BY CRIADO_EM DESC, PRODUTO_ID DESC');
    $consulta->execute(['usuario' => $usuario]);
    return array_map('strval', $consulta->fetchAll(PDO::FETCH_COLUMN));
}

function consultarConfirmacaoFavoritos(PDO $banco, string $usuario): ?bool
{
    $consulta = $banco->prepare(
        'SELECT CASE WHEN EMAIL_CONFIRMADO_EM IS NULL THEN 0 ELSE 1 END FROM USUARIO WHERE ID = :usuario'
    );
    $consulta->execute(['usuario' => $usuario]);
    $confirmado = $consulta->fetchColumn();
    return $confirmado === false ? null : (int) $confirmado === 1;
}

function alterarFavoritosConta(PDO $banco, string $usuario, string $acao, array $ids): array
{
    $banco->beginTransaction();
    try {
        $trava = $banco->prepare('SELECT ID FROM USUARIO WHERE ID = :usuario FOR UPDATE');
        $trava->execute(['usuario' => $usuario]);
        if ($trava->fetchColumn() === false) {
            $banco->rollBack();
            return ['status' => 401, 'erro' => 'Entre novamente para atualizar seus favoritos.'];
        }
        $atuais = consultarIdsFavoritos($banco, $usuario);
        $ignorados = 0;
        if ($acao === 'remover') {
            $comando = $banco->prepare('DELETE FROM FAVORITO WHERE USUARIO_ID = :usuario AND PRODUTO_ID = CAST(:produto AS DECIMAL(38, 0))');
            $comando->execute(['usuario' => $usuario, 'produto' => $ids[0]]);
            desativarAlertaPreco($banco, $usuario, $ids[0]);
        } else {
            $comando = $banco->prepare(
                'INSERT INTO FAVORITO (USUARIO_ID, PRODUTO_ID)
                 SELECT CAST(:usuario AS DECIMAL(38, 0)), ID FROM PRODUTO WHERE ID = CAST(:produto AS DECIMAL(38, 0))'
            );
            foreach (array_diff($ids, $atuais) as $id) {
                if (count($atuais) >= 30) {
                    if ($acao === 'salvar') {
                        $banco->rollBack();
                        return ['status' => 409, 'erro' => 'Você pode salvar até 30 favoritos.'];
                    }
                    $ignorados++;
                    continue;
                }
                $comando->execute(['usuario' => $usuario, 'produto' => $id]);
                if ($comando->rowCount() === 0) {
                    if ($acao === 'salvar') {
                        $banco->rollBack();
                        return ['status' => 404, 'erro' => 'Produto indisponível.'];
                    }
                    $ignorados++;
                } else {
                    $atuais[] = $id;
                }
            }
        }
        $resultado = consultarIdsFavoritos($banco, $usuario);
        $banco->commit();
        return ['status' => 200, 'ids' => $resultado, 'ignorados' => $ignorados];
    } catch (Throwable $erro) {
        if ($banco->inTransaction()) {
            $banco->rollBack();
        }
        throw $erro;
    }
}

function atenderFavoritos(): void
{
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($metodo, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        responderFavoritos(405, ['erro' => 'Método inválido.']);
        return;
    }
    try {
        if (isset($_COOKIE[COOKIE_CONTA])) {
            iniciarSessaoPainel();
        }
        $usuario = $_SESSION['usuario_id'] ?? null;
        if (!is_string($usuario)) {
            responderFavoritos($metodo === 'GET' ? 200 : 401, ['autenticado' => false]);
            return;
        }
        if ($metodo === 'GET') {
            $token = tokenPainel();
            session_write_close();
            $banco = conectarBanco();
            $confirmado = consultarConfirmacaoFavoritos($banco, $usuario);
            if ($confirmado === null) {
                responderFavoritos(200, ['autenticado' => false]);
                return;
            }
            responderFavoritos(200, ['autenticado' => true, 'csrf' => $token,
                'ids' => consultarIdsFavoritos($banco, $usuario),
                'alertas' => (object) consultarAlertasPreco($banco, $usuario),
                'email_confirmado' => $confirmado]);
            return;
        }
        if (!tokenPainelValido()) {
            responderFavoritos(403, ['erro' => 'Atualize a página para continuar.']);
            return;
        }
        session_write_close();
        $acao = $_POST['acao'] ?? null;
        if ($acao === 'solicitar_confirmacao') {
            $banco = conectarBanco();
            if (solicitarConfirmacaoEmail($banco, $usuario)) {
                responderFavoritos(200, ['mensagem' => 'Pedido registrado. A próxima coleta enviará o link de confirmação.']);
                return;
            }
            $confirmado = consultarConfirmacaoFavoritos($banco, $usuario);
            match ($confirmado) {
                true => responderFavoritos(200, ['email_confirmado' => true, 'mensagem' => 'Seu e-mail está confirmado.']),
                false => responderFavoritos(409, ['erro' => 'Já existe um pedido recente. Confira sua caixa de entrada.']),
                null => responderFavoritos(401, ['erro' => 'Entre novamente para confirmar seu e-mail.']),
            };
            return;
        }
        $ids = $_POST['produtos'] ?? null;
        if (in_array($acao, ['salvar_alerta', 'desativar_alerta'], true)) {
            atenderAlteracaoAlerta($usuario, $acao);
            return;
        }
        if (!in_array($acao, ['salvar', 'remover', 'importar'], true) || !is_array($ids)
            || !array_is_list($ids) || count($ids) < 1 || count($ids) > ($acao === 'importar' ? 30 : 1)) {
            responderFavoritos(400, ['erro' => 'Solicitação inválida.']);
            return;
        }
        foreach ($ids as $id) {
            if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,37}\z/', $id)) {
                responderFavoritos(400, ['erro' => 'Produto inválido.']);
                return;
            }
        }
        $resultado = alterarFavoritosConta(conectarBanco(), $usuario, $acao, array_unique($ids));
        $status = $resultado['status'];
        unset($resultado['status']);
        if ($status === 200 && $acao === 'remover') {
            $resultado['alerta_desativado'] = $ids[0];
        }
        responderFavoritos($status, $resultado);
    } catch (Throwable) {
        responderFavoritos(503, ['erro' => 'Não foi possível acessar os favoritos. Tente novamente.']);
    }
}

atenderFavoritos();
