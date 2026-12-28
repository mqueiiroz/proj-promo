<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/banco.php';

function aplicarSql(PDO $banco, string $nome): void
{
    $sql = @file_get_contents(dirname(__DIR__) . '/docs/' . $nome);
    if ($sql === false || trim($sql) === '') {
        throw new RuntimeException('Arquivo SQL ausente ou vazio.');
    }
    $banco->exec($sql);
}

$etapa = 'conexao';
try {
    $banco = conectarBanco();
    $etapa = 'bloqueio';
    $banco->beginTransaction();
    $banco->exec("SELECT pg_advisory_xact_lock(hashtext('radar_hardware_metricas_diarias'))");
    $etapa = 'metricas';
    $existe = $banco->query("SELECT to_regclass('metricas_diarias') IS NOT NULL")->fetchColumn();
    if (!$existe) {
        aplicarSql($banco, '05_criar_metricas_diarias.sql');
    }
    $etapa = 'cupons';
    aplicarSql($banco, '14_cupons_postgresql.sql');
    $etapa = 'cupons_awin';
    aplicarSql($banco, '16_cupons_awin_postgresql.sql');
    $etapa = 'comparacao';
    aplicarSql($banco, '17_comparacao_postgresql.sql');
    $etapa = 'promocoes';
    aplicarSql($banco, '04_atualizar_view_promocoes.sql');
    $etapa = 'indices_log';
    aplicarSql($banco, '19_indices_log_coleta_postgresql.sql');
    $etapa = 'commit';
    $banco->commit();
    $etapa = 'contas';
    aplicarSql($banco, '06_preparar_contas_publicas_postgresql.sql');
    echo "Migrações do PostgreSQL concluídas.\n";
} catch (Throwable $erro) {
    // A mensagem original pode incluir SQL, endereços de conexão e dados de usuários.
    $codigo = (string) $erro->getCode();
    $estado = $erro instanceof PDOException && preg_match('/^[A-Z0-9]{5}$/D', $codigo) ? $codigo : 'indisponivel';
    fprintf(STDERR, "Falha de migração etapa=%s tipo=%s sqlstate=%s\n", $etapa, get_class($erro), $estado);
    exit(1);
}
