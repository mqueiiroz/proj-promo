"""CT-04 do PRD MVP 3 com catálogo e montagens em PostgreSQL descartável."""

from decimal import Decimal
import json
import re

import pytest

from scraper import awin
from scraper.modelos import Produto
from test_ct01 import AplicacaoCt01, RAIZ, postgres_ct01


def test_ct04_mostra_os_mesmos_itens_no_link_com_precos_e_estoque_atuais(tmp_path, postgres_ct01):
    engine, ambiente = postgres_ct01
    if engine is None:
        pytest.skip("Configure CT01_POSTGRES_PASSWORD para executar o CT-04 no PostgreSQL local.")
    for migracao in ("06_preparar_contas_publicas_postgresql.sql", "12_criar_montagens_postgresql.sql"):
        sql = (RAIZ / "docs" / migracao).read_text(encoding="utf-8")
        with engine.begin() as banco:
            banco.exec_driver_sql(sql.split("BEGIN;", 1)[1].rsplit("COMMIT;", 1)[0])
    app = AplicacaoCt01(tmp_path, engine, ambiente)
    api = "/api/montagens"
    precos = {"CPU": "120.35", "PLACA_MAE": "201.49", "RAM": "81.07", "SSD": "69.99"}

    def importar(versao, indisponivel=None):
        produtos = [
            (categoria, Produto(str(codigo), f"Peça CT-04 {categoria}", Decimal(preco), categoria != indisponivel,
                                f"https://www.kabum.com.br/produto/{codigo}"))
            for codigo, (categoria, preco) in enumerate(precos.items(), start=7000)
        ]
        assert awin.importar(engine, produtos, "123456", str(versao).zfill(64)) == len(precos)

    def resumo(montagem):
        return sum((Decimal(peca["preco"]) for peca in montagem["itens"].values() if peca["disponivel"]), Decimal(0))

    importar(1)
    pagina = app.requisitar("/montar-pc")
    assert pagina.status == 200 and "Montagens prontas" not in pagina.texto
    sessao = app.requisitar(api).json()
    assert sessao["autenticado"] is False
    itens = {}
    for categoria in precos:
        catalogo = app.requisitar(f"{api}?acao=catalogo&categoria={categoria}&busca=CT-04").json()["pecas"]
        peca, = catalogo
        assert peca["url_afiliado"].startswith("https://www.awin1.com/cread.php?")
        itens[categoria] = peca["id"]
    selecao = {"nome": "Meu PC CT-04", "itens": json.dumps(itens)}
    assert app.requisitar(api, {"acao": "salvar", "csrf": sessao["csrf"], **selecao}).status == 401
    assert app.requisitar(api, {"acao": "compartilhar", **selecao}).status == 403
    compartilhamento = app.requisitar(api, {"acao": "compartilhar", "csrf": sessao["csrf"], **selecao})
    assert compartilhamento.status == 200
    token = compartilhamento.json()["token"]
    assert re.fullmatch(r"[0-9a-f]{32}", token)

    pasta_visitante = tmp_path / "visitante"
    pasta_visitante.mkdir()
    outro_navegador = AplicacaoCt01(pasta_visitante, engine, ambiente)
    assert outro_navegador.requisitar(f"/montar-pc/{token}").status == 200

    def ler_link():
        resposta = outro_navegador.requisitar(f"{api}?acao=publica&token={token}")
        assert resposta.status == 200
        return resposta.json()["montagem"]

    inicial = ler_link()
    assert inicial["nome"] == selecao["nome"] and resumo(inicial) == Decimal("472.90")
    assert {categoria: peca["id"] for categoria, peca in inicial["itens"].items()} == itens
    precos["RAM"] = "71.07"
    importar(2)
    assert resumo(ler_link()) == Decimal("462.90")
    importar(3, indisponivel="SSD")
    atual = ler_link()
    assert atual["itens"]["SSD"]["disponivel"] is False and atual["itens"]["SSD"]["preco"] is None
    assert {categoria: peca["id"] for categoria, peca in atual["itens"].items()} == itens
    assert resumo(atual) == Decimal("392.91")

    cadastro = app.requisitar("/criar-conta")
    csrf = re.search(r'name="csrf" value="([0-9a-f]{64})"', cadastro.texto)[1]
    assert app.requisitar("/criar-conta", {"csrf": csrf, "email": "ct04@example.invalid",
                                          "senha": "senha-descartavel-CT04"}).status == 303
    sessao = app.requisitar(api).json()
    assert sessao["autenticado"] is True and sessao["montagens"] == []
    resposta = app.requisitar(api, {"acao": "salvar", "csrf": sessao["csrf"], **selecao})
    assert resposta.status == 200
    salva = resposta.json()["montagem"]
    id_conta = salva["id"]
    assert resumo(salva) == Decimal("392.91")
    assert app.requisitar(api).json()["montagens"] == [{"id": id_conta, "nome": selecao["nome"]}]
    assert app.requisitar(api, {"acao": "salvar", "csrf": sessao["csrf"], **selecao}).status == 409
    assert app.requisitar(f"{api}?acao=conta&id={id_conta}").json()["montagem"] == salva
    edicao = {"acao": "salvar", "csrf": sessao["csrf"], "id": id_conta, "nome": "PC editado"}
    assert app.requisitar(api, {**edicao, "itens": json.dumps({"CPU": itens["SSD"]})}).status == 422
    assert app.requisitar(f"{api}?acao=conta&id={id_conta}").json()["montagem"] == salva
    resposta = app.requisitar(api, {**edicao, "itens": json.dumps({"CPU": itens["CPU"]})})
    assert resposta.json()["montagem"]["nome"] == "PC editado"
    assert list(resposta.json()["montagem"]["itens"]) == ["CPU"]

    cookie = app.cookie
    app.cookie = ""
    assert app.requisitar(f"{api}?acao=conta&id={id_conta}").status == 401
    assert app.requisitar(f"{api}?acao=publica&token={id_conta}").status == 404
    compartilhada = app.requisitar(f"/montar-pc/{token}")
    assert compartilhada.cabecalhos["Referrer-Policy"] == "no-referrer"
    assert "noindex" in compartilhada.cabecalhos["X-Robots-Tag"]
    app.cookie = cookie
    assert app.requisitar(api, {"acao": "excluir", "id": id_conta, "csrf": sessao["csrf"]}).status == 200
    assert app.requisitar(f"{api}?acao=conta&id={id_conta}").status == 404
    assert len(ler_link()["itens"]) == 4
