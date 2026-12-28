from types import SimpleNamespace
import sqlite3

import pytest

from scraper import awin
from test_ct01 import carregar_esquema
from test_ct01 import postgres_ct01
from test_ct03 import feed_awin
from dataclasses import replace
from decimal import Decimal


def test_reconciliar_estoque_postgres(postgres_ct01):
    engine, _ = postgres_ct01
    if engine is None:
        pytest.skip("Requer PostgreSQL isolado.")
    itens, afiliado = awin.interpretar_feed(feed_awin("100.00"))
    categoria, item = next(iter(itens))
    lote = [(categoria, replace(item, codigo_loja=str(i), url=f"https://www.kabum.com.br/produto/{i}"))
            for i in range(100, 110)]
    for versao, dados, quantidade in [(1, lote, 10), (2, lote[1:], 10), (2, lote[1:], 10),
                                       (3, lote[1:], 9), (4, lote, 10)]:
        awin.importar(engine, dados, afiliado, str(versao) * 64)
        with engine.connect() as db:
            assert db.exec_driver_sql("SELECT SUM(disponivel) FROM produto").scalar() == quantidade


def test_ausencia_precisa_de_duas_versoes_e_rejeita_feed_parcial():
    codigos = set(range(20))
    parcial = codigos - {1, 2}
    pendentes, baixas, anomalia = awin.reconciliar(parcial, codigos, set())
    assert pendentes == {1, 2} and not baixas and not anomalia
    assert awin.reconciliar(parcial | {1}, parcial, pendentes) == (set(), {2}, False)
    assert awin.reconciliar({1}, codigos, {100}) == (codigos - {1}, set(), True)


@pytest.mark.parametrize("etapa", ["cupons", "alertas"])
def test_falha_parcial_apos_gravar_feed(monkeypatch, etapa):
    avisos = []
    monkeypatch.setattr(awin, "criar_engine", lambda: SimpleNamespace(dispose=lambda: None))
    monkeypatch.setattr(awin, "ler_feed", lambda _: b"csv")
    monkeypatch.setattr(awin, "interpretar_feed", lambda _: ([], "1"))
    monkeypatch.setattr(awin, "importar", lambda *_: 1)
    monkeypatch.setattr(awin, "_enviar_pendencias", lambda _: etapa != "alertas")
    monkeypatch.setattr(awin, "executar_cupons", lambda *_: etapa != "cupons")
    monkeypatch.setattr(awin, "enviar_alerta_coleta", avisos.append)
    assert awin.main([]) == 2
    assert len(avisos) == 1 and etapa in avisos[0]


def test_preco_estavel_com_e_sem_continuidade(tmp_path):
    caminho = tmp_path / "precos.sqlite"
    carregar_esquema(caminho)
    with sqlite3.connect(caminho) as banco:
        banco.execute("""INSERT INTO produto(id,loja_id,codigo_loja,nome,categoria,url_original,preco_atual)
                         VALUES(1,1,'1','GPU','GPU','https://www.kabum.com.br',80)""")
        banco.execute("""INSERT INTO historico_preco(produto_id,preco,coletado_em)
                         VALUES(1,100,'2026-01-01 00:00:00'),(1,80,'2026-01-11 00:00:00')""")
        consulta = "SELECT preco_referencia FROM v_promocoes_ativas"
        assert banco.execute(consulta).fetchall() == []
        banco.execute("""INSERT INTO log_coleta(loja_id,tipo,criado_em)
                         VALUES(1,'COLETA_OK','2026-01-10 00:00:00')""")
        assert banco.execute(consulta).fetchall() == []
        banco.execute("UPDATE log_coleta SET produto_id=1")
        assert banco.execute(consulta).fetchall() == [(100,)]
        banco.execute("""INSERT INTO log_coleta(loja_id,produto_id,tipo,criado_em)
                         VALUES(1,1,'ESGOTADO','2026-01-07 00:00:00')""")
        assert banco.execute(consulta).fetchall() == []

def test_legado_parcial_retorno_e_metricas(postgres_ct01):
    engine, _ = postgres_ct01
    if engine is None:
        pytest.skip("Requer PostgreSQL isolado.")
    itens, afiliado = awin.interpretar_feed(feed_awin("100.00"))
    categoria, item = next(iter(itens))
    lote = [(categoria, replace(item, codigo_loja=str(i), url=f"https://www.kabum.com.br/produto/{i}"))
            for i in range(100, 111)]
    awin.importar(engine, lote, afiliado, "1"*64)
    with engine.begin() as db:
        db.exec_driver_sql("DROP TABLE presenca_feed_awin, metricas_feed_awin")
        # Outro canal da loja, não atribuído à Awin.
        db.exec_driver_sql("UPDATE produto SET atualizado_em=LOCALTIMESTAMP WHERE codigo_loja='110'")
    parcial = [(c, replace(i, preco=Decimal("90"))) for c, i in lote[2:10]]
    for v in ("2", "2", "3"):
        resultado = {}
        awin.importar(engine, parcial, afiliado, v*64, resultado)
        assert resultado["parcial"]
        with engine.connect() as db:
            assert db.exec_driver_sql("SELECT SUM(disponivel) FROM produto").scalar() == 11
            assert db.exec_driver_sql("SELECT COUNT(*) FROM produto WHERE preco_atual=90").scalar() == 8
            assert db.exec_driver_sql("SELECT total, ausentes, desativados, parcial FROM metricas_feed_awin").one() == (8,2,0,True)
    for v in ("4", "5"):
        awin.importar(engine, lote[1:10], afiliado, v*64)
    with engine.connect() as db:
        assert db.exec_driver_sql("SELECT codigo_loja FROM produto WHERE disponivel=0").scalars().all() == ["100"]
        assert db.exec_driver_sql("""SELECT parcial, desativados, ultima_completa_em IS NOT NULL,
            ultima_anomalia_em IS NOT NULL FROM metricas_feed_awin""").one() == (False,1,True,True)


def test_parciais_com_itens_temporarios_preservam_referencia(postgres_ct01):
    engine, _ = postgres_ct01
    if engine is None:
        pytest.skip("Requer PostgreSQL isolado.")
    itens, afiliado = awin.interpretar_feed(feed_awin("100.00"))
    categoria, item = next(iter(itens))
    lote = [(categoria, replace(item, codigo_loja=str(i), url=f"https://www.kabum.com.br/produto/{i}"))
            for i in range(100, 114)]
    original = lote[:10]
    for v, dados, parcial, ativos in [
        (1, original, False, 10), (2, lote[2:12], True, 12), (3, lote[4:], True, 14),
        (4, original, False, 14), (5, original, False, 10),
    ]:
        resultado = {}
        awin.importar(engine, dados, afiliado, str(v)*64, resultado)
        assert resultado["parcial"] is parcial
        with engine.connect() as db:
            assert db.exec_driver_sql("SELECT codigos FROM presenca_feed_awin").scalar() == [
                item.codigo_loja for _, item in original]
            assert db.exec_driver_sql("SELECT SUM(disponivel) FROM produto").scalar() == ativos


def test_confirmacao_de_preco_antes_da_queda_postgres(postgres_ct01, monkeypatch):
    engine, _ = postgres_ct01
    if engine is None:
        pytest.skip("Requer PostgreSQL isolado.")
    for versao, preco in enumerate(["100", "100", "80"], 1):
        itens, afiliado = awin.interpretar_feed(feed_awin(preco))
        awin.importar(engine, itens, afiliado, str(versao)*64)
        if versao == 1:
            with engine.begin() as db:
                db.exec_driver_sql("UPDATE historico_preco SET coletado_em=coletado_em - INTERVAL '10 DAYS'")
    with engine.connect() as db:
        assert db.exec_driver_sql("SELECT preco_referencia FROM v_promocoes_ativas").scalar() == 100
        assert db.exec_driver_sql("SELECT COUNT(*) FROM log_coleta WHERE tipo='COLETA_OK' AND produto_id IS NOT NULL").scalar() == 1
    monkeypatch.setattr(awin, "criar_engine", lambda: engine)
    awin.registrar_falha_feed()
    with engine.connect() as db:
        assert db.exec_driver_sql("SELECT COUNT(*) FROM log_coleta WHERE tipo='COLETA_FALHA'").scalar() == 1
