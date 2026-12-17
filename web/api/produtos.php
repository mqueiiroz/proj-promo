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

try {
    $banco = conectarBanco();
    $driver = $banco->getAttribute(PDO::ATTR_DRIVER_NAME);
    $agregarPrecos = match ($driver) {
        'oci' => 'JSON_ARRAYAGG(ultimos.PRECO ORDER BY ultimos.COLETADO_EM DESC, ultimos.ID DESC)',
        'sqlite' => 'json_group_array(ultimos.PRECO)',
        default => 'json_agg(ultimos.PRECO ORDER BY ultimos.COLETADO_EM DESC, ultimos.ID DESC)',
    };
    $limiteHistorico = $driver === 'sqlite' ? 'LIMIT 12' : 'FETCH FIRST 12 ROWS ONLY';
    $consulta = $banco->prepare(
        'SELECT v.ID, v.NOME, v.LOJA, v.CATEGORIA, v.PRECO_ATUAL, v.PRECO_ORIGINAL, v.DESCONTO_PCT, v.PRECO_REFERENCIA, v.ORIGEM_REFERENCIA, '
        . "p.URL_ORIGINAL, v.URL_AFILIADO, p.IMAGEM_URL, TO_CHAR(p.VISTO_EM, 'YYYY-MM-DD HH24:MI:SS') AS VISTO_EM, "
        . "(SELECT {$agregarPrecos} FROM (
                SELECT h.PRECO, h.COLETADO_EM, h.ID FROM HISTORICO_PRECO h WHERE h.PRODUTO_ID = p.ID
                ORDER BY h.COLETADO_EM DESC, h.ID DESC {$limiteHistorico}
            ) ultimos) AS PRECOS_RECENTES "
        . 'FROM V_PROMOCOES_ATIVAS v JOIN PRODUTO p ON p.ID = v.ID '
        . 'JOIN LOJA l ON l.ID = p.LOJA_ID WHERE l.ATIVA = 1 '
        . ($categoria === '' ? '' : 'AND v.CATEGORIA = :categoria ')
        . 'ORDER BY v.DESCONTO_PCT DESC, p.ATUALIZADO_EM DESC, p.ID DESC'
    );
    $consulta->execute($categoria === '' ? [] : ['categoria' => $categoria]);
    $produtos = [];
    foreach ($consulta as $linha) {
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
    responderApiPublica(['produtos' => $produtos, 'ultima_verificacao' => $verificacao ?: null]);
} catch (Throwable $erro) {
    http_response_code(503);
    echo json_encode(['erro' => 'Não foi possível carregar os produtos. Tente novamente mais tarde.'], JSON_UNESCAPED_UNICODE);
}
