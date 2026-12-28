<?php
declare(strict_types=1);

// O código da loja só é único dentro dela. Para comparar lojas diferentes,
// usamos identificadores explicitamente rotulados no título do produto.
function gtinComparavel(string $codigo): bool
{
    if (!preg_match('/^\d+$/D', $codigo) || !in_array(strlen($codigo), [8, 12, 13, 14], true) || preg_match('/^(\d)\1+$/D', $codigo)) {
        return false;
    }
    $soma = 0;
    foreach (str_split(strrev($codigo)) as $i => $digito) {
        $soma += (int)$digito * ($i % 2 ? 3 : 1);
    }
    return $soma % 10 === 0;
}

function identidadeComparavel(array $produto): array
{
    $nome = strtoupper($produto['NOME']);
    $ean = trim((string)($produto['EAN'] ?? ''));
    $mpn = strtoupper(trim((string)($produto['MPN'] ?? '')));
    $marca = strtoupper(trim((string)($produto['FABRICANTE'] ?? '')));
    // Títulos legados são úteis apenas com um código explicitamente rotulado.
    preg_match_all('/\b(?:EAN|GTIN|UPC)(?:-?(?:8|12|13|14))?\s*[:#-]?\s*(\d+)\b/', $nome, $codigos);
    preg_match_all('~\b(?:MPN|P/N|PART NUMBER)\s*[:#-]?\s*([A-Z0-9][A-Z0-9/._-]{5,48}[A-Z0-9])(?=$|[\s,;)\]])~', $nome, $partes);
    $invalido = count(array_unique($codigos[1])) > 1 || count(array_unique($partes[1])) > 1
        || ($ean !== '' && isset($codigos[1][0]) && $ean !== $codigos[1][0])
        || ($mpn !== '' && isset($partes[1][0]) && $mpn !== $partes[1][0]);
    if ($ean === '') $ean = $codigos[1][0] ?? '';
    if ($mpn === '') $mpn = $partes[1][0] ?? '';
    $ausente = '~\A(?:-|N/A|NA|NONE|NULL|UNKNOWN|SEM INFORMA[ÇC][ÃA]O|N[ÃA]O INFORMAD[OA]|GEN[ÉE]RICO)\z~iu';
    if (preg_match($ausente, $mpn)) $mpn = '';
    if (preg_match($ausente, $marca)) $marca = '';
    if ($marca === '') {
        preg_match_all('/\b(?:KINGSTON|CORSAIR|SAMSUNG|CRUCIAL|XPG|ADATA|SEAGATE|WESTERN DIGITAL|SANDISK|ASUS|ASROCK|MSI|GIGABYTE|ZOTAC|GALAX|COOLER MASTER|HYPERX|LOGITECH|RAZER|AMD|INTEL)\b/', $nome, $marcas);
        if (count(array_unique($marcas[0])) === 1) $marca = $marcas[0][0];
    }
    preg_match_all('/\b(\d+(?:[.,]\d+)?)\s*(GB|TB|W)\b/', $nome, $capacidades, PREG_SET_ORDER);
    $tamanhos = [];
    foreach ($capacidades as $item) {
        $numero = explode('.', str_replace(',', '.', $item[1]));
        $fracao = rtrim($numero[1] ?? '', '0');
        $valor = (ltrim($numero[0], '0') ?: '0') . ($fracao === '' ? '' : '.' . $fracao);
        $tamanhos[$valor . $item[2]] = true;
    }
    ksort($tamanhos);
    return [
        'ean' => $ean, 'mpn' => $mpn, 'marca' => $marca, 'categoria' => $produto['CATEGORIA'],
        'capacidades' => implode(',', array_keys($tamanhos)),
        'invalido' => $invalido || ($ean !== '' && !gtinComparavel($ean))
            || preg_match('/\b(?:kit|combo|bundle|compatível com|compativel com|recondicionado|usado|open box)\b/iu', $nome),
    ];
}

function conflitoIdentidades(array $a, array $b): bool
{
    return identidadesIncompativeis(identidadeComparavel($a), identidadeComparavel($b));
}

function identidadesIncompativeis(array $a, array $b): bool
{
    if ($a['invalido'] || $b['invalido']) return true;
    foreach (['categoria', 'ean', 'mpn', 'marca', 'capacidades'] as $campo) {
        if ($a[$campo] !== '' && $b[$campo] !== '' && $a[$campo] !== $b[$campo]) return true;
    }
    return false;
}

function compararOfertasProduto(PDO $banco, string $id, array $produto): array
{
    $origem = identidadeComparavel($produto);
    $params = ['categoria' => $origem['categoria'], 'a' => $id, 'b' => $id, 'id' => $id];
    $condicoes = ['p.ID = :id', 'manual.ID IS NOT NULL'];
    if (!$origem['invalido']) {
        foreach (['ean' => 'p.EAN', 'mpn' => 'UPPER(TRIM(p.MPN))'] as $chave => $campo) {
            $valor = $origem[$chave];
            if ($valor === '' || ($chave === 'mpn' && $origem['marca'] === '')) continue;
            $condicoes[] = "$campo = :$chave OR UPPER(p.NOME) LIKE :nome_$chave ESCAPE '!'";
            $params[$chave] = $valor;
            $params['nome_' . $chave] = '%' . strtr($valor, ['!' => '!!', '_' => '!_', '%' => '!%']) . '%';
        }
    }
    $condicao = implode(' OR ', $condicoes);
    $consulta = $banco->prepare(
        "SELECT p.ID, p.NOME, p.CATEGORIA, p.EAN, p.FABRICANTE, p.MPN, manual.ID AS VINCULO,
                l.NOME AS LOJA, p.PRECO_ATUAL, p.URL_ORIGINAL, p.URL_AFILIADO,
                TO_CHAR(p.VISTO_EM, 'YYYY-MM-DD HH24:MI:SS') AS VISTO_EM
         FROM PRODUTO p JOIN LOJA l ON l.ID = p.LOJA_ID
         LEFT JOIN (
             SELECT PRODUTO_B AS ID FROM VINCULO_OFERTA WHERE PRODUTO_A = :a
             UNION ALL
             SELECT PRODUTO_A AS ID FROM VINCULO_OFERTA WHERE PRODUTO_B = :b
         ) manual ON manual.ID = p.ID
         WHERE l.ATIVA = 1 AND p.DISPONIVEL = 1 AND p.PRECO_ATUAL > 0
           AND p.CATEGORIA = :categoria AND ($condicao)
         ORDER BY p.PRECO_ATUAL, p.ID"
    );
    $consulta->execute($params);
    $ofertas = [];
    foreach ($consulta as $linha) {
        $loja = $linha['LOJA'];
        if ((string)$linha['ID'] !== $id) {
            if ($loja === $produto['LOJA']) continue;
            $outra = identidadeComparavel($linha);
            if (identidadesIncompativeis($origem, $outra)) continue;
            $ean = $origem['ean'] !== '' && $origem['ean'] === $outra['ean'];
            $mpn = $origem['mpn'] !== '' && $origem['mpn'] === $outra['mpn']
                && $origem['marca'] !== '' && $origem['marca'] === $outra['marca'];
            if (!$ean && !$mpn && $linha['VINCULO'] === null) continue;
        }
        $ofertas[$loja] ??= [
            'loja' => $loja, 'preco' => (string)$linha['PRECO_ATUAL'],
            'url' => $linha['URL_ORIGINAL'], 'url_afiliado' => $linha['URL_AFILIADO'],
            'visto_em' => $linha['VISTO_EM'],
        ];
    }
    return array_values($ofertas);
}
