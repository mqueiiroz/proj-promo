<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/api.php';
require_once dirname(__DIR__, 2) . '/app/produto-url.php';
if (!prepararApiGet()) {
    return;
}
require dirname(__DIR__, 2) . '/app/banco.php';
$categoria = $_GET['categoria'] ?? '';
if (!in_array($categoria, ['', 'GPU', 'SSD', 'RAM', 'CPU', 'FONTE', 'COOLER', 'WATER_COOLER', 'GABINETE', 'HD', 'PLACA_MAE'], true)) {
    http_response_code(400);
    echo json_encode(['erro' => 'Categoria inválida.'], JSON_UNESCAPED_UNICODE);
    return;
}

// Sem paginação explícita, mantenha o contrato original da API pública.
$paginado = isset($_GET['page']) || isset($_GET['limit']);
$pagina = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
$home = $paginado && ($_GET['home'] ?? '') === '1';
$limite = filter_var($_GET['limit'] ?? ($home ? 4 : 24), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
$loja = $_GET['loja'] ?? '';
$busca = $_GET['busca'] ?? '';
$faixa = $_GET['faixa'] ?? '';
$ordem = $_GET['ordem'] ?? '';
if (!$pagina || !$limite || !is_string($busca) || !preg_match('/^.{0,300}$/usD', $busca)
    || !is_string($loja) || !preg_match('/^.{0,60}$/usD', $loja)
    || !is_string($faixa) || !preg_match('/^(?:[1-9][0-9]{0,7}(?:\.[0-9]{1,2})?)?$/D', $faixa)
    || !in_array($ordem, ['', 'menor', 'maior'], true)) {
    http_response_code(400);
    echo json_encode(['erro' => 'Filtros inválidos.'], JSON_UNESCAPED_UNICODE);
    return;
}

try {
    $banco = conectarBanco();
    $driver = $banco->getAttribute(PDO::ATTR_DRIVER_NAME);
    $agregarPrecos = match ($driver) {
        'oci' => 'JSON_ARRAYAGG(ultimos.PRECO ORDER BY ultimos.COLETADO_EM DESC, ultimos.ID DESC)',
        'sqlite' => 'json_group_array(ultimos.PRECO)',
        default => 'json_agg(ultimos.PRECO ORDER BY ultimos.COLETADO_EM DESC, ultimos.ID DESC)',
    };
    $limiteHistorico = $driver === 'sqlite' ? 'LIMIT 12' : 'FETCH FIRST 12 ROWS ONLY';
    $filtros = '';
    $params = [];
    foreach (['categoria' => $categoria, 'faixa' => $faixa] as $campo => $valor) {
        if ($valor === '') continue;
        $filtros .= $campo === 'faixa' ? ' AND v.PRECO_ATUAL <= :faixa' : " AND v.$campo = :$campo";
        $params[$campo] = $valor;
    }
    if (trim($busca) !== '') {
        // TRANSLATE evita exigir extensão unaccent no PostgreSQL.
        $acentos = 'áàâãäéèêëíìîïóòôõöúùûüçñÁÀÂÃÄÉÈÊËÍÌÎÏÓÒÔÕÖÚÙÛÜÇÑ';
        $simples = 'aaaaaeeeeiiiiooooouuuucnaaaaaeeeeiiiiooooouuuucn';
        if ($driver === 'sqlite') {
            $banco->sqliteCreateFunction('TRANSLATE', static fn($texto, $de, $para) =>
                strtr($texto, array_combine(preg_split('//u', $de, -1, PREG_SPLIT_NO_EMPTY), str_split($para))), 3);
        }
        $normalizar = static fn($campo) => "LOWER(TRANSLATE($campo, '$acentos', '$simples'))";
        $filtros .= ' AND ' . $normalizar('v.NOME') . ' LIKE ' . $normalizar(':busca') . " ESCAPE '!'";
        $params['busca'] = '%' . strtr(trim($busca), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
    // A lista de lojas respeita os demais filtros, permitindo trocar de loja sem limpar a busca.
    $filtrosLojas = $filtros;
    $paramsLojas = $params;
    if ($loja !== '') {
        $filtros .= ' AND v.LOJA = :loja';
        $params['loja'] = $loja;
    }
    $ordenacao = match ($ordem) {
        'menor' => 'PRECO_ATUAL ASC, ',
        'maior' => 'PRECO_ATUAL DESC, ',
        default => '',
    } . 'DESCONTO_PCT DESC, ATUALIZADO_EM DESC, ID DESC';
    $origem = ' FROM V_PROMOCOES_ATIVAS v JOIN PRODUTO p ON p.ID = v.ID '
        . 'JOIN LOJA l ON l.ID = p.LOJA_ID WHERE l.ATIVA = 1 ';
    $paginacao = '';
    $totais = '';
    if ($paginado) {
        $offset = ($pagina - 1) * $limite;
        $paginacao = $driver === 'sqlite' ? "LIMIT $limite OFFSET $offset" : "OFFSET $offset ROWS FETCH NEXT $limite ROWS ONLY";
        $totais = ", COUNT(*) OVER () AS TOTAL, SUM(CASE WHEN v.ORIGEM_REFERENCIA='historico' THEN 1 ELSE 0 END) OVER () AS QUEDAS,
            TO_CHAR(MAX(p.VISTO_EM) OVER (), 'YYYY-MM-DD HH24:MI:SS') AS ATUALIZACAO";
    }
    // A subconsulta limita primeiro os produtos, antes de agregar seus históricos.
    $consulta = $banco->prepare(
        "SELECT pagina.*, (SELECT {$agregarPrecos} FROM (
                SELECT h.PRECO, h.COLETADO_EM, h.ID FROM HISTORICO_PRECO h WHERE h.PRODUTO_ID = pagina.ID
                ORDER BY h.COLETADO_EM DESC, h.ID DESC {$limiteHistorico}
            ) ultimos) AS PRECOS_RECENTES
         FROM (
            SELECT v.ID AS ID, v.NOME, v.LOJA, v.CATEGORIA, v.PRECO_ATUAL AS PRECO_ATUAL, v.PRECO_ORIGINAL,
                   v.DESCONTO_PCT, v.PRECO_REFERENCIA, v.ORIGEM_REFERENCIA, p.ATUALIZADO_EM,
                   p.URL_ORIGINAL, v.URL_AFILIADO, p.IMAGEM_URL, TO_CHAR(p.VISTO_EM, 'YYYY-MM-DD HH24:MI:SS') AS VISTO_EM
                   $totais $origem $filtros ORDER BY $ordenacao $paginacao
         ) pagina ORDER BY $ordenacao"
    );
    $consulta->execute($params);
    $produtos = [];
    $meta = [];
    foreach ($consulta as $linha) {
        if ($paginado && !$meta) {
            $meta = ['total' => (int)$linha['TOTAL'], 'quedas' => (int)$linha['QUEDAS'], 'atualizacao' => $linha['ATUALIZACAO']];
        }
        $produtos[] = [
            'id' => (string) $linha['ID'],
            'url_detalhes' => urlProduto((string) $linha['ID'], $linha['NOME']),
            'nome' => $linha['NOME'], 'loja' => $linha['LOJA'], 'categoria' => $linha['CATEGORIA'],
            // Texto decimal preserva os centavos no transporte JSON.
            'preco' => $linha['PRECO_ATUAL'] === null ? null : (string) $linha['PRECO_ATUAL'],
            'preco_original' => $linha['PRECO_ORIGINAL'] === null ? null : (string) $linha['PRECO_ORIGINAL'],
            'preco_referencia' => (string) $linha['PRECO_REFERENCIA'],
            'origem_referencia' => $linha['ORIGEM_REFERENCIA'],
            'desconto_pct' => (int) $linha['DESCONTO_PCT'],
            'disponivel' => true, 'url' => $linha['URL_ORIGINAL'],
            'url_afiliado' => $linha['URL_AFILIADO'],
            'visto_em' => $linha['VISTO_EM'], 'imagem_url' => $linha['IMAGEM_URL'],
            'precos_recentes' => array_reverse(json_decode($linha['PRECOS_RECENTES'] ?? '[]', true)),
        ];
    }
    $verificacao = $banco->query(
        "SELECT TO_CHAR(MAX(c.CRIADO_EM), 'YYYY-MM-DD HH24:MI:SS')
         FROM LOG_COLETA c JOIN LOJA l ON l.ID = c.LOJA_ID
         WHERE l.ATIVA = 1 AND c.TIPO = 'COLETA_OK'"
    )->fetchColumn();
    if ($paginado) {
        // Uma página além do fim não tem linhas para carregar as contagens de janela.
        if (!$meta && $pagina > 1) {
            $contagem = $banco->prepare(
                "SELECT COUNT(*) AS TOTAL, COUNT(CASE WHEN v.ORIGEM_REFERENCIA='historico' THEN 1 END) AS QUEDAS,
                        TO_CHAR(MAX(p.VISTO_EM), 'YYYY-MM-DD HH24:MI:SS') AS ATUALIZACAO $origem $filtros"
            );
            $contagem->execute($params);
            $linha = $contagem->fetch();
            $meta = ['total' => (int)$linha['TOTAL'], 'quedas' => (int)$linha['QUEDAS'], 'atualizacao' => $linha['ATUALIZACAO']];
        }
        $meta += ['total' => 0, 'quedas' => 0, 'atualizacao' => null];
        if ($home) {
            $limiteMovimentos = $driver === 'sqlite' ? 'LIMIT 3' : 'FETCH FIRST 3 ROWS ONLY';
            $movimentos = $banco->query("SELECT v.NOME, v.DESCONTO_PCT, TO_CHAR(p.VISTO_EM, 'YYYY-MM-DD HH24:MI:SS') AS VISTO_EM,
                    TO_CHAR(v.PROMOCAO_DESDE, 'YYYY-MM-DD HH24:MI:SS') AS QUEDA_EM
                $origem AND v.ORIGEM_REFERENCIA = 'historico' AND v.DESCONTO_PCT > 0 AND v.PROMOCAO_DESDE IS NOT NULL
                ORDER BY v.PROMOCAO_DESDE DESC, p.ID DESC $limiteMovimentos");
            $meta['movimentos'] = [];
            foreach ($movimentos as $item) {
                $meta['movimentos'][] = ['nome' => $item['NOME'], 'desconto_pct' => (int)$item['DESCONTO_PCT'],
                    'visto_em' => $item['VISTO_EM'], 'queda_em' => $item['QUEDA_EM']];
            }
        } elseif ($pagina === 1) {
            $lojas = $banco->prepare("SELECT DISTINCT v.LOJA $origem $filtrosLojas ORDER BY v.LOJA");
            $lojas->execute($paramsLojas);
            $meta['lojas'] = $lojas->fetchAll(PDO::FETCH_COLUMN);
        }
    }
    responderApiPublica(['produtos' => $produtos, 'ultima_verificacao' => $verificacao ?: null] + $meta);
} catch (Throwable $erro) {
    http_response_code(503);
    echo json_encode(['erro' => 'Não foi possível carregar os produtos. Tente novamente mais tarde.'], JSON_UNESCAPED_UNICODE);
}
