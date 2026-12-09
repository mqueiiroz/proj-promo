<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/banco.php';

try {
    $banco = conectarBanco();
    $banco->beginTransaction();
    $banco->exec("SELECT pg_advisory_xact_lock(hashtext('radar_hardware_metricas_diarias'))");
    $existe = $banco->query("SELECT to_regclass('metricas_diarias') IS NOT NULL")->fetchColumn();
    if (!$existe) {
        $sql = file_get_contents(dirname(__DIR__) . '/docs/05_criar_metricas_diarias.sql');
        if ($sql === false) {
            throw new RuntimeException('Migração de métricas indisponível.');
        }
        $banco->exec($sql);
    }
    $banco->commit();
    $sqlContas = file_get_contents(dirname(__DIR__) . '/docs/06_preparar_contas_publicas_postgresql.sql');
    if ($sqlContas === false) {
        throw new RuntimeException('Migração de contas indisponível.');
    }
    $banco->exec($sqlContas);
    echo "Tabela de métricas pronta.\n";
} catch (Throwable) {
    fwrite(STDERR, "Falha ao preparar a tabela de métricas no PostgreSQL.\n");
    exit(1);
}
