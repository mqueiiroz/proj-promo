"""CT-01 e passos locais de CT-02 com o importador privado e o site real via CGI."""
import json
import re
from decimal import Decimal

import pytest
from scraper.pichau import importar
from test_ct01 import aplicacao, coletar_fixture, entrar_no_painel, postgres_ct01


def test_pichau_da_importacao_ao_comparador(aplicacao):
    app = aplicacao
    engine = app.engine_postgres
    if engine is None:
        pytest.skip("Integração do coletor com o site usa PostgreSQL descartável.")
    produto = dict(codigo="s14", nome="SSD Pichau S14 1TB", categoria="SSD",
                   preco="2399.00", disponivel=True, url="https://www.pichau.com.br/ssd-s14",
                   imagem_url="https://media.pichau.com.br/ssd-s14.jpg",
                   ean="7894900011517", fabricante="Kingston", mpn="S14-1TB")
    avisos = []

    def carregar(**valores):
        importar(engine, json.dumps([produto | valores]).encode(), alertar=avisos.append)

    carregar()
    carregar()
    carregar(preco="1899.00")
    pid, = app.consultar("SELECT id FROM produto WHERE codigo_loja='s14'")[0]
    assert app.consultar("SELECT preco FROM historico_preco ORDER BY id") == [(2399,), (1899,)]
    coletar_fixture(app, 2070)
    with engine.begin() as banco:
        banco.exec_driver_sql("UPDATE produto SET ean='7894900011517' WHERE codigo_loja='621162'")
    ofertas = app.requisitar("/api/produtos.php?page=1").json()["produtos"]
    item = next(o for o in ofertas if o["loja"] == "Pichau")
    assert item["desconto_pct"] == 21 and item["url"] == produto["url"]
    pagina = app.requisitar(item["url_detalhes"])
    assert pagina.status == 200 and produto["imagem_url"] in pagina.texto
    assert item["url_detalhes"] in app.requisitar("/sitemap.xml").texto
    assert app.requisitar("/robots.txt").status == 200
    rota = f"/api/produto.php?id={pid}&comparar=1"
    detalhe = app.requisitar(rota).json()
    app.renderizar({"produtos": [item]}, {"id": str(pid), "preco": 1899, "url": produto["url"]}, detalhe)
    assert [Decimal(p["preco"]) for p in detalhe["historico"]] == [2399, 1899]
    assert [o["loja"] for o in detalhe["ofertas"]] == ["Pichau", "Kabum"]
    assert all(o.get("visto_em") for o in detalhe["ofertas"])
    with pytest.raises(ValueError):
        carregar(preco="invalido")
    assert avisos and app.requisitar(rota).json() == detalhe
    assert app.requisitar("/painel").status == 303
    entrar_no_painel(app)
    painel = app.requisitar("/painel")
    assert painel.status == 200 and re.search(r"Falha na coleta de Pichau", painel.texto)
    carregar(disponivel=False, preco="1899.00")
    assert all(o["loja"] != "Pichau" for o in app.requisitar("/api/produtos.php?page=1").json()["produtos"])
    assert len(app.requisitar(rota).json()["historico"]) == 2


def test_vinculo_pelo_painel(aplicacao):
    app = aplicacao
    if app.engine_postgres is None:
        pytest.skip("Integração do painel com PostgreSQL.")
    with app.engine_postgres.begin() as db:
        db.exec_driver_sql("""INSERT INTO produto(loja_id,codigo_loja,nome,categoria,url_original,preco_atual,mpn,fabricante)
            SELECT id,'manual','SSD 1TB','SSD',url_base,100,'N/A','Fabricante' FROM loja
            WHERE nome IN ('Kabum','Pichau')""")
    a,b = [str(x[0]) for x in app.consultar("SELECT id FROM produto ORDER BY id")]
    painel = "/painel?secao=vinculos"
    comparar = f"/api/produto.php?id={a}&comparar=1"
    assert len(app.requisitar(comparar).json()['ofertas']) == 1
    assert app.requisitar(painel).status == 303
    entrar_no_painel(app)
    previa = app.requisitar(painel + f"&produto_a={a}&produto_b={b}")
    assert previa.status == 200 and 'Confirmar vínculo' in previa.texto
    dados = dict(produto_a=a, produto_b=b, acao="confirmar")
    assert app.requisitar(painel, dados).status == 403
    dados["csrf"] = re.search(r'name="csrf" value="([0-9a-f]{64})"', previa.texto)[1]
    assert app.requisitar(painel, dados).status == 303
    assert len(app.requisitar(comparar).json()['ofertas']) == 2
    assert app.requisitar(painel, dados | {"acao":"desfazer"}).status == 303
    assert len(app.requisitar(comparar).json()['ofertas']) == 1
