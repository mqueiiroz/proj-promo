"""Verifica a implantação independente do painel e do coletor."""
import pytest

from test_ct01 import aplicacao, entrar_no_painel, postgres_ct01


def test_painel_antes_e_depois_do_primeiro_lote(aplicacao):
    app = aplicacao
    if app.engine_postgres is None:
        pytest.skip("Indicadores Awin exigem PostgreSQL.")
    entrar_no_painel(app)
    assert app.requisitar("/painel").status == 200
    with app.engine_postgres.begin() as banco:
        banco.exec_driver_sql("""CREATE TABLE metricas_feed_awin AS SELECT
            1 AS loja_id, 89 AS total, 11 AS ausentes, 0 AS desativados,
            357 AS duracao_ms, TRUE AS parcial, LOCALTIMESTAMP AS atualizado_em,
            LOCALTIMESTAMP AS ultima_anomalia_em, NULL::timestamp AS ultima_completa_em""")
        banco.exec_driver_sql("CREATE TABLE notificacao_enviada AS SELECT 'PENDENTE' AS status")
    resposta = app.requisitar("/painel")
    assert resposta.status == 200
    assert "Feed parcial" in resposta.texto and "Ausentes 11" in resposta.texto
    assert "Desativados 0" in resposta.texto and "357 ms" in resposta.texto
    assert "Alertas pendentes <strong>1</strong>" in resposta.texto
    assert "Indicadores temporariamente indisponíveis" not in resposta.texto
