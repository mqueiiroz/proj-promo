<?php
declare(strict_types=1);

require_once __DIR__ . '/comparacao-produtos.php';

function idVinculo(PDO $db, mixed $id): string
{
    $oracle = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'oci';
    if (!is_string($id) || !preg_match('/^[1-9]\d{0,37}$/D', $id)
        || (!$oracle && (strlen($id) > 19 || (strlen($id) === 19 && strcmp($id, '9223372036854775807') > 0)))) {
        throw new InvalidArgumentException('Selecione dois produtos válidos.');
    }
    return $id;
}

function parVinculo(PDO $db, array $dados, bool $bloquear = false): array
{
    $a = idVinculo($db, $dados['produto_a'] ?? null);
    $b = idVinculo($db, $dados['produto_b'] ?? null);
    $sql = 'SELECT p.ID, p.NOME, p.CATEGORIA, p.LOJA_ID, l.NOME AS LOJA, p.CODIGO_LOJA,
                   p.PRECO_ATUAL, p.EAN, p.FABRICANTE, p.MPN
              FROM PRODUTO p JOIN LOJA l ON l.ID=p.LOJA_ID
             WHERE p.ID IN (:a, :b) ORDER BY p.ID';
    if ($bloquear) $sql .= match ($db->getAttribute(PDO::ATTR_DRIVER_NAME)) {
        'pgsql' => ' FOR UPDATE OF p',
        'oci' => ' FOR UPDATE OF p.ID',
        default => '',
    };
    $consulta = $db->prepare($sql);
    $consulta->execute(['a'=>$a, 'b'=>$b]);
    $par = $consulta->fetchAll();
    if (count($par) !== 2) throw new InvalidArgumentException('Escolha dois produtos distintos cadastrados.');
    return $par;
}

function validarParVinculo(array $par): void
{
    [$a, $b] = $par;
    if ((string)$a['LOJA_ID'] === (string)$b['LOJA_ID']) {
        throw new InvalidArgumentException('Escolha produtos de lojas diferentes.');
    }
    if (!$a['CATEGORIA'] || $a['CATEGORIA'] !== $b['CATEGORIA'] || conflitoIdentidades($a, $b)) {
        throw new InvalidArgumentException('Produtos com categoria, capacidade ou identificação incompatíveis.');
    }
}

function alterarVinculo(PDO $db, array $dados): void
{
    $acao = $dados['acao'] ?? '';
    if (!in_array($acao, ['confirmar', 'desfazer'], true)) throw new InvalidArgumentException('Ação inválida.');
    $db->beginTransaction();
    try {
        $par = parVinculo($db, $dados, true);
        $params = ['a'=>$par[0]['ID'], 'b'=>$par[1]['ID']];
        $condicao = ' WHERE PRODUTO_A=:a AND PRODUTO_B=:b';
        if ($acao === 'confirmar') {
            validarParVinculo($par);
            $existe = $db->prepare('SELECT 1 FROM VINCULO_OFERTA'.$condicao);
            $existe->execute($params);
            if ($existe->fetchColumn()) throw new InvalidArgumentException('Vínculo já cadastrado.');
            $sql = 'INSERT INTO VINCULO_OFERTA (PRODUTO_A, PRODUTO_B) VALUES (:a, :b)';
        } else {
            // Permite desfazer inclusive após alterações no catálogo.
            $sql = 'DELETE FROM VINCULO_OFERTA'.$condicao;
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        if (!$stmt->rowCount()) throw new InvalidArgumentException('Vínculo não encontrado.');
        $db->commit();
    } catch (Throwable $erro) {
        if ($db->inTransaction()) $db->rollBack();
        throw $erro;
    }
}

function consultarVinculos(PDO $db, array $dados): array
{
    $lojas = $db->query('SELECT ID, NOME FROM LOJA ORDER BY NOME, ID')->fetchAll();
    $sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $pagina = max(1, min(100000, (int)filter_var($dados['pagina'] ?? 1, FILTER_VALIDATE_INT)));
    $inicio = ($pagina - 1) * 20;
    $lista = $db->query('SELECT v.PRODUTO_A, v.PRODUTO_B, a.NOME AS NOME_A, b.NOME AS NOME_B,
                              la.NOME AS LOJA_A, lb.NOME AS LOJA_B FROM VINCULO_OFERTA v
        JOIN PRODUTO a ON a.ID=v.PRODUTO_A JOIN PRODUTO b ON b.ID=v.PRODUTO_B
        JOIN LOJA la ON la.ID=a.LOJA_ID JOIN LOJA lb ON lb.ID=b.LOJA_ID
        ORDER BY v.PRODUTO_A, v.PRODUTO_B '.($sqlite ? "LIMIT 21 OFFSET $inicio" : "OFFSET $inicio ROWS FETCH NEXT 21 ROWS ONLY"))->fetchAll();
    $par = $buscas = [];
    if (isset($dados['produto_a']) || isset($dados['produto_b'])) {
        $par = parVinculo($db, $dados);
        validarParVinculo($par);
    } elseif (isset($dados['loja_a']) || isset($dados['loja_b'])) {
        $a = idVinculo($db, $dados['loja_a'] ?? null);
        $b = idVinculo($db, $dados['loja_b'] ?? null);
        if ($a === $b) throw new InvalidArgumentException('Escolha lojas diferentes.');
        foreach (['a'=>$a, 'b'=>$b] as $lado=>$loja) {
            $termo = $dados['busca_'.$lado] ?? '';
            if (!is_string($termo) || strlen($termo) > 400) throw new InvalidArgumentException('Busca inválida.');
            $texto = '%'.strtr(trim($termo), ['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $consulta = $db->prepare("SELECT ID, NOME, CODIGO_LOJA, CATEGORIA FROM PRODUTO
                WHERE LOJA_ID=:loja AND (UPPER(NOME) LIKE UPPER(:nome) ESCAPE '!' OR CODIGO_LOJA=:codigo)
                ORDER BY CASE WHEN CODIGO_LOJA=:exato THEN 0 ELSE 1 END, NOME, ID ".($sqlite ? 'LIMIT 30' : 'FETCH FIRST 30 ROWS ONLY'));
            $consulta->execute(['loja'=>$loja, 'nome'=>$texto, 'codigo'=>trim($termo), 'exato'=>trim($termo)]);
            $buscas[$lado] = $consulta->fetchAll();
        }
    }
    return compact('lojas','lista','pagina','par','buscas');
}
