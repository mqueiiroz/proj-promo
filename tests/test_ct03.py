"""CT-03 do PRD MVP 3 com PostgreSQL local e resposta simulada da Brevo."""

import csv
import io
import json
import re
from html import unescape
from urllib.parse import parse_qs, urlsplit

import pytest

from scraper import awin, email_alerta_preco, email_transacional
from scraper.afiliados import ANUNCIANTE_KABUM, gerar_link_afiliado
from test_ct01 import AplicacaoCt01, RAIZ, postgres_ct01


EMAIL = "ct03@example.invalid"
ORIGEM = "http://localhost"
URL_PRODUTO = "https://www.kabum.com.br/produto/12345"
ID_AFILIADO = "123456"


def feed_awin(preco, nome="Produto CT-03"):
    registro = {
        "merchant_product_id": "12345",
        "aw_product_id": "67890",
        "product_name": nome,
        "merchant_category": "Hardware > Processadores",
        "search_price": preco,
        "currency": "BRL",
        "in_stock": "1",
        "merchant_deep_link": URL_PRODUTO,
        "aw_deep_link": f"https://www.awin1.com/pclick.php?a={ID_AFILIADO}&m={ANUNCIANTE_KABUM}&p=67890",
    }
    arquivo = io.StringIO()
    escritor = csv.DictWriter(arquivo, fieldnames=registro)
    escritor.writeheader()
    escritor.writerow(registro)
    return arquivo.getvalue().encode("utf-8")


def confirmar_link(app, url):
    partes = urlsplit(url)
    token, = parse_qs(partes.query)["token"]
    assert app.requisitar(f"{partes.path}?{partes.query}").status == 200
    resposta = app.requisitar(partes.path, {"token": token})
    assert resposta.status == 200
    return resposta.texto


def test_ct03_envia_um_alerta_por_queda_e_cancela_pelo_link(tmp_path, monkeypatch, postgres_ct01):
    engine, ambiente = postgres_ct01
    if engine is None:
        pytest.skip("Configure CT01_POSTGRES_PASSWORD para executar o CT-03 no PostgreSQL local.")
    app = AplicacaoCt01(tmp_path, engine, ambiente)
    for migracao in ("08_criar_favoritos_alertas_postgresql.sql", "10_preparar_envio_alertas_postgresql.sql"):
        sql = (RAIZ / "docs" / migracao).read_text(encoding="utf-8")
        with engine.begin() as banco:
            banco.exec_driver_sql(sql.split("BEGIN;", 1)[1].rsplit("COMMIT;", 1)[0])

    emails = []

    def capturar_email(requisicao, timeout):
        assert requisicao.full_url == "https://api.brevo.com/v3/smtp/email"
        assert requisicao.get_header("Api-key") == "chave-ct03"
        dados = json.loads(requisicao.data)
        assert dados["to"] == [{"email": EMAIL}]
        assert dados["headers"]["idempotencyKey"]
        emails.append(dados)
        return io.BytesIO(json.dumps({"messageId": f"ct03-{len(emails)}"}).encode())

    monkeypatch.setattr(email_transacional, "urlopen", capturar_email)
    monkeypatch.setattr(email_alerta_preco, "load_dotenv", lambda: None)
    monkeypatch.setenv("ALERTA_PRECO_PROVEDOR", "brevo")
    monkeypatch.setenv("ALERTA_PRECO_DE", "Radar Hardware <ct03-remetente@example.invalid>")
    monkeypatch.setenv("BREVO_API_KEY", "chave-ct03")
    monkeypatch.setenv("ALERTA_PRECO_URL_SITE", ORIGEM)
    monkeypatch.setattr(awin, "criar_engine", lambda: engine)

    def coletar(preco, nome="Produto CT-03"):
        dados = feed_awin(preco, nome)
        monkeypatch.setattr(awin, "ler_feed", lambda _: dados)
        assert awin.main([]) == 0

    coletar("120.00")
    produto = str(app.consultar("SELECT id FROM produto")[0][0])
    cadastro = app.requisitar("/criar-conta")
    token = re.search(r'name="csrf" value="([0-9a-f]{64})"', cadastro.texto)[1]
    assert app.requisitar("/criar-conta", {
        "csrf": token, "email": EMAIL, "senha": "senha-descartavel-CT03",
    }).status == 303

    conta = app.requisitar("/api/favoritos").json()
    assert conta["autenticado"] is True and conta["email_confirmado"] is False

    def agir(acao, **dados):
        return app.requisitar("/api/favoritos", {"csrf": conta["csrf"], "acao": acao, **dados})

    assert agir("salvar", **{"produtos[]": produto}).json()["ids"] == [produto]
    assert app.requisitar("/api/favoritos").json()["ids"] == [produto]
    assert agir("solicitar_confirmacao").status == 200
    assert agir("solicitar_confirmacao").status == 409
    coletar("120.00")
    assert len(emails) == 1 and "confirme seu e-mail" in emails[0]["subject"]
    link_confirmacao = emails[0]["textContent"].splitlines()[-1]
    assert "Seu e-mail foi confirmado." in confirmar_link(app, link_confirmacao)
    assert agir("solicitar_confirmacao").json()["email_confirmado"] is True

    regra = {"produto": produto, "tipo": "PRECO_ALVO", "preco_alvo": "90.00"}
    assert agir("salvar_alerta", **regra, consentimento="0").status == 422
    alerta = agir("salvar_alerta", **regra, consentimento="1").json()["alerta"]
    assert alerta == {"tipo": "PRECO_ALVO", "preco_alvo": "90.00", "ativo": True}
    coletar("100.00")
    assert len(emails) == 1
    coletar("85.00")
    assert len(emails) == 2
    mensagem = emails[1]["htmlContent"]
    assert all(texto in mensagem for texto in ("Produto CT-03", "R$ 100,00", "R$ 85,00", "Ver na loja"))
    horario, = app.consultar("SELECT coletado_em FROM historico_preco WHERE preco = 85")[0]
    assert horario.strftime("%d/%m/%Y às %H:%M (Manaus)") in mensagem
    links = [unescape(link) for link in re.findall(r'href="([^"]+)"', mensagem)]
    assert links[0] == gerar_link_afiliado(URL_PRODUTO, ID_AFILIADO)
    assert links[1].startswith(f"{ORIGEM}/alertas/cancelar?")
    assert app.consultar("SELECT status, id_envio_provedor FROM notificacao_enviada") == [("ENVIADA", "ct03-2")]

    coletar("85.00")
    coletar("85.00", nome="Produto CT-03 atualizado")
    assert len(emails) == 2
    assert app.consultar("SELECT count(*) FROM notificacao_enviada") == [(1,)]

    cookie = app.cookie
    app.cookie = ""
    assert "Seu alerta foi desativado." in confirmar_link(app, links[1])
    app.cookie = cookie
    favoritos = app.requisitar("/api/favoritos").json()
    assert favoritos["ids"] == [produto] and favoritos["alertas"][produto]["ativo"] is False
    with engine.begin() as banco:
        banco.exec_driver_sql("UPDATE alerta_preco SET ultimo_envio_em = CURRENT_TIMESTAMP - INTERVAL '25 hours'")
    coletar("110.00")
    coletar("80.00")
    assert len(emails) == 2
    assert app.consultar("SELECT count(*) FROM notificacao_enviada") == [(1,)]
