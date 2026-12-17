<?php
declare(strict_types=1);

require_once __DIR__.'/banco.php';
require_once __DIR__.'/cupons.php';
require_once __DIR__.'/limite-publico.php';
header('Content-Type: application/json; charset=UTF-8');
ini_set('display_errors', '0');
if (!limitarRequisicoesPublicas('api', 120)) return;
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($metodo === 'GET') {
        $produto = $_GET['produto'] ?? null;
        if ($produto !== null && (!is_string($produto) || !preg_match('/^[1-9]\d{0,37}$/D', $produto))) {
            http_response_code(400);
            return;
        }
        $cupons = listarCupons(conectarBanco(), false, $produto);
        echo json_encode(['cupons'=>$cupons, 'agora'=>agoraCupom()], JSON_THROW_ON_ERROR);
        return;
    }
    if ($metodo !== 'POST') {
        header('Allow: GET, POST');
        http_response_code(405);
        return;
    }
    if (($_SERVER['HTTP_X_RADAR'] ?? '') !== 'cupons' || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin') {
        http_response_code(403);
        return;
    }
    $id = $_POST['id'] ?? null;
    $tipo = $_POST['tipo'] ?? null;
    if (!is_string($id) || !preg_match('/^[1-9]\d{0,17}$/D', $id) || !in_array($tipo, ['copiar','loja'], true)) {
        http_response_code(400);
        return;
    }
    $db = conectarBanco();
    $st = $db->prepare('INSERT INTO CLIQUE_CUPOM (CUPOM_ID,TIPO,CRIADO_EM)
        SELECT c.ID, :tipo, '.dataSqlCupom($db,'agora').' FROM CUPOM c JOIN LOJA l ON l.ID=c.LOJA_ID
        WHERE c.ID=:id AND l.ATIVA=1 AND c.ATIVO=1 AND c.VALIDO_DE <= '.dataSqlCupom($db,'inicio')
        .' AND c.VALIDO_ATE > '.dataSqlCupom($db,'fim').disponibilidadeCupom($db));
    $agora = agoraCupom();
    $st->execute(['id'=>$id,'tipo'=>$tipo,'agora'=>$agora,'inicio'=>$agora,'fim'=>$agora]);
    http_response_code($st->rowCount() ? 204 : 404);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['erro'=>'Cupons indisponíveis no momento.']);
}
