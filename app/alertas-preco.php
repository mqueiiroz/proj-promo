<?php
declare(strict_types=1);

function consultarAlertasPreco(PDO $banco, string $usuario): array
{
    $consulta = $banco->prepare(
        'SELECT PRODUTO_ID, TIPO, PRECO_ALVO, ATIVO FROM ALERTA_PRECO WHERE USUARIO_ID = :usuario'
    );
    $consulta->execute(['usuario' => $usuario]);
    $alertas = [];
    foreach ($consulta as $linha) {
        $alertas[(string) $linha['PRODUTO_ID']] = [
            'tipo' => $linha['TIPO'],
            'preco_alvo' => $linha['PRECO_ALVO'] === null ? null : (string) $linha['PRECO_ALVO'],
            'ativo' => (int) $linha['ATIVO'] === 1,
        ];
    }
    return $alertas;
}

function cancelarNotificacoesPendentes(PDO $banco, array $chaves): void
{
    $comando = $banco->prepare(
        "UPDATE NOTIFICACAO_ENVIADA SET STATUS = 'CANCELADA'
         WHERE STATUS = 'PENDENTE' AND ALERTA_ID IN (
             SELECT ID FROM ALERTA_PRECO
             WHERE USUARIO_ID = :usuario AND PRODUTO_ID = CAST(:produto AS DECIMAL(38, 0))
         )"
    );
    $comando->execute($chaves);
}

function desativarAlertaPreco(PDO $banco, string $usuario, string $produto): void
{
    $chaves = ['usuario' => $usuario, 'produto' => $produto];
    $comando = $banco->prepare(
        'UPDATE ALERTA_PRECO SET ATIVO = 0
         WHERE USUARIO_ID = :usuario AND PRODUTO_ID = CAST(:produto AS DECIMAL(38, 0)) AND ATIVO = 1'
    );
    $comando->execute($chaves);
    cancelarNotificacoesPendentes($banco, $chaves);
}

function solicitarConfirmacaoEmail(PDO $banco, string $usuario): bool
{
    $comando = $banco->prepare(
        "UPDATE USUARIO SET EMAIL_CONFIRMACAO_SOLICITADA_EM = CURRENT_TIMESTAMP,
                            EMAIL_CONFIRMACAO_HASH = NULL, EMAIL_CONFIRMACAO_EXPIRA_EM = NULL
         WHERE ID = :usuario AND EMAIL_CONFIRMADO_EM IS NULL
           AND (EMAIL_CONFIRMACAO_SOLICITADA_EM IS NULL
                OR EMAIL_CONFIRMACAO_SOLICITADA_EM <= CURRENT_TIMESTAMP - INTERVAL '30' MINUTE)"
    );
    $comando->execute(['usuario' => $usuario]);
    return $comando->rowCount() === 1;
}

function atenderAlteracaoAlerta(string $usuario, string $acao): void
{
    $produto = $_POST['produto'] ?? null;
    if (!is_string($produto) || !preg_match('/\A[1-9][0-9]{0,37}\z/', $produto)) {
        responderFavoritos(400, ['erro' => 'Produto inválido.']);
        return;
    }

    $salvar = $acao === 'salvar_alerta';
    $tipo = $_POST['tipo'] ?? null;
    $alvo = $_POST['preco_alvo'] ?? null;
    if ($salvar && (
        !in_array($tipo, ['PRECO_ALVO', 'QUALQUER_QUEDA'], true)
        || ($_POST['consentimento'] ?? null) !== '1'
        || ($tipo === 'PRECO_ALVO' && (!is_string($alvo)
            || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $alvo) || (float) $alvo <= 0))
    )) {
        responderFavoritos(422, ['erro' => 'Confira a regra, o preço-alvo e o consentimento do alerta.']);
        return;
    }

    $banco = conectarBanco();
    $banco->beginTransaction();
    try {
        $trava = $banco->prepare('SELECT ID FROM USUARIO WHERE ID = :usuario FOR UPDATE');
        $trava->execute(['usuario' => $usuario]);
        if ($trava->fetchColumn() === false) {
            $banco->rollBack();
            responderFavoritos(401, ['erro' => 'Entre novamente para atualizar seus alertas.']);
            return;
        }

        if ($salvar) {
            $chaves = ['usuario' => $usuario, 'produto' => $produto];
            $favorito = $banco->prepare(
                'SELECT 1 FROM FAVORITO WHERE USUARIO_ID = :usuario
                 AND PRODUTO_ID = CAST(:produto AS DECIMAL(38, 0))'
            );
            $favorito->execute($chaves);
            if ($favorito->fetchColumn() === false) {
                $banco->rollBack();
                responderFavoritos(409, ['erro' => 'Salve o produto nos favoritos antes de ativar o alerta.']);
                return;
            }
            $antes = consultarAlertasPreco($banco, $usuario)[$produto] ?? null;
            $alvo = $tipo === 'PRECO_ALVO' ? $alvo : null;
            $dados = $chaves + ['tipo' => $tipo, 'alvo' => $alvo];
            if ($antes === null) {
                $comando = $banco->prepare(
                    'INSERT INTO ALERTA_PRECO (USUARIO_ID, PRODUTO_ID, TIPO, PRECO_ALVO, ATIVO, CONSENTIMENTO_EM)
                     VALUES (:usuario, CAST(:produto AS DECIMAL(38, 0)), :tipo, CAST(:alvo AS DECIMAL(10, 2)), 1, CURRENT_TIMESTAMP)'
                );
                $comando->execute($dados);
            } elseif (!$antes['ativo'] || $antes['tipo'] !== $tipo || (float) $antes['preco_alvo'] !== (float) $alvo) {
                $comando = $banco->prepare(
                    'UPDATE ALERTA_PRECO SET TIPO = :tipo, PRECO_ALVO = CAST(:alvo AS DECIMAL(10, 2)),
                         ATIVO = 1, CONSENTIMENTO_EM = CURRENT_TIMESTAMP
                     WHERE USUARIO_ID = :usuario AND PRODUTO_ID = CAST(:produto AS DECIMAL(38, 0))'
                );
                $comando->execute($dados);
                cancelarNotificacoesPendentes($banco, $chaves);
            }
        } else {
            desativarAlertaPreco($banco, $usuario, $produto);
        }
        $alerta = consultarAlertasPreco($banco, $usuario)[$produto] ?? null;
        $banco->commit();
        responderFavoritos(200, ['alerta' => $alerta]);
    } catch (Throwable $erro) {
        if ($banco->inTransaction()) {
            $banco->rollBack();
        }
        throw $erro;
    }
}
