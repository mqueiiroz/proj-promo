<?php
declare(strict_types=1);

require_once __DIR__ . '/produto-url.php';

const CATEGORIAS_MONTAGEM = [
    'CPU' => 'Processador',
    'PLACA_MAE' => 'Placa-mãe',
    'RAM' => 'Memória RAM',
    'GPU' => 'Placa de vídeo',
    'SSD' => 'SSD',
    'FONTE' => 'Fonte de alimentação',
    'GABINETE' => 'Gabinete',
];

const CAMPOS_PECA_MONTAGEM = 'p.ID AS PRODUTO_ID, p.NOME, p.CATEGORIA, p.PRECO_ATUAL, p.DISPONIVEL,
    p.URL_ORIGINAL, p.URL_AFILIADO, p.IMAGEM_URL, l.NOME AS LOJA, l.ATIVA';

function idMontagemValido(mixed $id): bool
{
    return is_string($id) && preg_match('/\A[0-9a-f]{32}\z/', $id) === 1;
}

function idPecaMontagemValido(mixed $id): bool
{
    return is_string($id) && preg_match('/\A[1-9][0-9]{0,37}\z/', $id) === 1;
}

function dadosPecaMontagem(array $linha): array
{
    $id = $linha['PRODUTO_ID'] === null ? null : (string) $linha['PRODUTO_ID'];
    $disponivel = (int) $linha['ATIVA'] === 1 && (int) $linha['DISPONIVEL'] === 1
        && $linha['PRECO_ATUAL'] !== null && (float) $linha['PRECO_ATUAL'] > 0;
    return [
        'id' => $id,
        'nome' => $linha['NOME'],
        'categoria' => $linha['CATEGORIA'],
        'loja' => $linha['LOJA'],
        'preco' => $disponivel ? (string) $linha['PRECO_ATUAL'] : null,
        'disponivel' => $disponivel,
        'url' => $disponivel ? $linha['URL_ORIGINAL'] : null,
        'url_afiliado' => $disponivel ? $linha['URL_AFILIADO'] : null,
        'imagem_url' => $linha['IMAGEM_URL'],
        'url_detalhes' => $id !== null && (int) $linha['ATIVA'] === 1 ? urlProduto($id, $linha['NOME']) : null,
    ];
}

function buscarPecasMontagem(PDO $banco, string $categoria, array $termos): array
{
    $filtros = ['p.CATEGORIA = :categoria', 'l.ATIVA = 1', 'p.DISPONIVEL = 1', 'p.PRECO_ATUAL > 0'];
    $parametros = ['categoria' => $categoria];
    foreach ($termos as $indice => $termo) {
        $chave = 'termo' . $indice;
        $filtros[] = "LOWER(p.NOME) LIKE LOWER(:$chave) ESCAPE '!'";
        $parametros[$chave] = '%' . strtr($termo, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
    $consulta = $banco->prepare(
        'SELECT ' . CAMPOS_PECA_MONTAGEM . ' FROM PRODUTO p JOIN LOJA l ON l.ID = p.LOJA_ID WHERE '
        . implode(' AND ', $filtros) . ' ORDER BY p.PRECO_ATUAL, p.ID FETCH FIRST 30 ROWS ONLY'
    );
    $consulta->execute($parametros);
    return array_map('dadosPecaMontagem', $consulta->fetchAll());
}

function consultarPecasMontagem(PDO $banco, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $marcadores = implode(', ', array_fill(0, count($ids), 'CAST(? AS DECIMAL(38, 0))'));
    $consulta = $banco->prepare(
        'SELECT ' . CAMPOS_PECA_MONTAGEM . ' FROM PRODUTO p JOIN LOJA l ON l.ID = p.LOJA_ID
         WHERE p.ID IN (' . $marcadores . ')'
    );
    $consulta->execute(array_values($ids));
    return array_column(array_map('dadosPecaMontagem', $consulta->fetchAll()), null, 'id');
}

function listarMontagensConta(PDO $banco, string $usuario): array
{
    $consulta = $banco->prepare(
        'SELECT ID, NOME FROM MONTAGEM WHERE USUARIO_ID = :usuario AND TOKEN_PUBLICO IS NULL
         ORDER BY ATUALIZADO_EM DESC, ID'
    );
    $consulta->execute(['usuario' => $usuario]);
    return array_map(static fn (array $linha): array => ['id' => $linha['ID'], 'nome' => $linha['NOME']], $consulta->fetchAll());
}

function consultarMontagem(PDO $banco, string $chave, ?string $usuario = null): ?array
{
    $filtro = $usuario === null ? 'm.TOKEN_PUBLICO = :chave' :
        'm.ID = :chave AND m.USUARIO_ID = :usuario AND m.TOKEN_PUBLICO IS NULL';
    $consulta = $banco->prepare(
        'SELECT m.ID, m.NOME AS MONTAGEM_NOME, ' . CAMPOS_PECA_MONTAGEM . ',
                i.CATEGORIA AS CATEGORIA_ITEM, i.NOME_PRODUTO
         FROM MONTAGEM m LEFT JOIN MONTAGEM_ITEM i ON i.MONTAGEM_ID = m.ID
         LEFT JOIN PRODUTO p ON p.ID = i.PRODUTO_ID LEFT JOIN LOJA l ON l.ID = p.LOJA_ID
         WHERE ' . $filtro
    );
    $parametros = ['chave' => $chave];
    if ($usuario !== null) {
        $parametros['usuario'] = $usuario;
    }
    $consulta->execute($parametros);
    $linhas = $consulta->fetchAll();
    if (!$linhas) {
        return null;
    }
    $itens = [];
    foreach ($linhas as $linha) {
        $categoria = $linha['CATEGORIA_ITEM'];
        if ($categoria !== null) {
            $linha['CATEGORIA'] = $categoria;
            $linha['NOME'] ??= $linha['NOME_PRODUTO'];
            $itens[$categoria] = dadosPecaMontagem($linha);
        }
    }
    return [
        'id' => $usuario === null ? null : $linhas[0]['ID'],
        'nome' => $linhas[0]['MONTAGEM_NOME'],
        'itens' => (object) $itens,
    ];
}

function salvarMontagem(PDO $banco, ?string $usuario, ?string $id, string $nome, array $itens, bool $publicar): array
{
    $banco->beginTransaction();
    try {
        $token = $publicar ? bin2hex(random_bytes(16)) : null;
        if ($usuario !== null && !$publicar) {
            $trava = $banco->prepare('SELECT ID FROM USUARIO WHERE ID = :id FOR UPDATE');
            $trava->execute(['id' => $usuario]);
            if ($trava->fetchColumn() === false) {
                throw new DomainException('Entre novamente para salvar a montagem.', 401);
            }
        }
        $anteriores = [];
        if ($id === null) {
            if (!$publicar && listarMontagensConta($banco, $usuario)) {
                throw new DomainException('Sua conta já tem uma montagem. Recarregue a página para editá-la.', 409);
            }
            $id = bin2hex(random_bytes(16));
            $consulta = $banco->prepare(
                'INSERT INTO MONTAGEM (ID, USUARIO_ID, NOME, TOKEN_PUBLICO) VALUES (:id, :usuario, :nome, :token)'
            );
            $consulta->execute(['id' => $id, 'usuario' => $usuario, 'nome' => $nome, 'token' => $token]);
        } else {
            $anterior = consultarMontagem($banco, $id, $usuario);
            if ($anterior === null) {
                throw new DomainException('Montagem não encontrada.', 404);
            }
            $anteriores = (array) $anterior['itens'];
            $consulta = $banco->prepare('UPDATE MONTAGEM SET NOME = :nome, ATUALIZADO_EM = CURRENT_TIMESTAMP WHERE ID = :id');
            $consulta->execute(['id' => $id, 'nome' => $nome]);
            if ($consulta->rowCount() !== 1) {
                throw new DomainException('Montagem não encontrada.', 404);
            }
            $consulta = $banco->prepare('DELETE FROM MONTAGEM_ITEM WHERE MONTAGEM_ID = :id');
            $consulta->execute(['id' => $id]);
        }
        $pecas = consultarPecasMontagem($banco, array_filter($itens, static fn ($id) => $id !== null));
        $inserir = $banco->prepare(
            'INSERT INTO MONTAGEM_ITEM (MONTAGEM_ID, CATEGORIA, PRODUTO_ID, NOME_PRODUTO)
             VALUES (:id, :categoria, :produto, :nome)'
        );
        foreach ($itens as $categoria => $produto) {
            $peca = $pecas[$produto] ?? null;
            if ($produto !== null && ($peca === null || $peca['categoria'] !== $categoria)) {
                throw new DomainException('Uma das peças saiu do catálogo ou mudou de categoria. Confira a seleção.', 422);
            }
            $inserir->execute([
                'id' => $id, 'categoria' => $categoria, 'produto' => $produto,
                'nome' => $peca['nome'] ?? $anteriores[$categoria]['nome'] ?? 'Peça removida do catálogo',
            ]);
        }
        $montagem = $publicar ? null : consultarMontagem($banco, $id, $usuario);
        $banco->commit();
        return $publicar ? ['token' => $token] : ['montagem' => $montagem];
    } catch (Throwable $erro) {
        $banco->rollBack();
        throw $erro;
    }
}
