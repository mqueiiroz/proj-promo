<?php
declare(strict_types=1);

function diaMetricas(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone('America/Manaus'));
}

function registrarMetricaHttp(): void
{
    ini_set('display_errors', '0');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        return;
    }
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin') {
        http_response_code(403);
        return;
    }
    $coluna = match ($_POST['evento'] ?? null) {
        'visita' => 'VISITAS',
        'clique_loja' => 'CLIQUES',
        default => null,
    };
    if ($coluna === null) {
        http_response_code(400);
        return;
    }

    require_once __DIR__ . '/limite-publico.php';
    if (!limitarRequisicoesPublicas('metricas', 60)) {
        return;
    }

    require_once __DIR__ . '/banco.php';
    try {
        $consulta = conectarBanco()->prepare(
            "INSERT INTO METRICAS_DIARIAS (DIA, {$coluna}) VALUES (:dia, 1)
             ON CONFLICT (DIA) DO UPDATE SET {$coluna} = METRICAS_DIARIAS.{$coluna} + 1"
        );
        $consulta->execute(['dia' => diaMetricas()->format('Y-m-d')]);
        http_response_code(204);
    } catch (Throwable) {
        http_response_code(503);
    }
}

function consultarMetricas(PDO $banco): array
{
    $consulta = $banco->prepare(
        'SELECT DIA, VISITAS, CLIQUES FROM METRICAS_DIARIAS WHERE DIA >= :inicio ORDER BY DIA DESC'
    );
    $consulta->execute(['inicio' => diaMetricas()->modify('-29 days')->format('Y-m-d')]);
    return $consulta->fetchAll();
}
