from io import BytesIO
import json
from types import SimpleNamespace
from urllib.error import HTTPError

import pytest
from sqlalchemy.exc import SQLAlchemyError

from scraper import awin, email_alerta_preco, email_transacional


@pytest.mark.parametrize(("funcao", "erro", "etapa"), [
    ("ler_feed", OSError("rede"), "Leitura do feed"),
    ("interpretar_feed", ValueError("CSV inválido"), "Validação do feed"),
    ("criar_engine", SQLAlchemyError("banco"), "Gravação no PostgreSQL"),
])
def test_falha_na_coleta_mantem_exit_code_e_notifica(monkeypatch, funcao, erro, etapa):
    avisos = []
    monkeypatch.setattr(awin, "ler_feed", lambda _: b"feed")
    monkeypatch.setattr(awin, "interpretar_feed", lambda _: ([], "123"))

    def falhar(*_):
        raise erro

    monkeypatch.setattr(awin, funcao, falhar)
    monkeypatch.setattr(awin, "enviar_alerta_coleta", avisos.append)
    assert awin.main([]) == 1
    assert avisos == [etapa]


def test_modo_sem_gravar_nao_envia_alerta(monkeypatch):
    def falhar(_):
        raise OSError("rede")

    monkeypatch.setattr(awin, "ler_feed", falhar)
    monkeypatch.setattr(awin, "enviar_alerta_coleta", lambda *_: pytest.fail("Envio inesperado"))
    assert awin.main(["--sem-gravar"]) == 1


def test_coleta_processa_pendencias_mesmo_quando_feed_ja_foi_importado(monkeypatch):
    etapas = []
    engine = SimpleNamespace(dispose=lambda: etapas.append("encerrar"))
    monkeypatch.setattr(awin, "criar_engine", lambda: engine)
    monkeypatch.setattr(awin, "ler_feed", lambda _: b"feed")
    monkeypatch.setattr(awin, "interpretar_feed", lambda _: ([], "123"))

    def importar(*_):
        etapas.append("importar")
        return 0

    def enviar_pendencias(_):
        etapas.append("enviar")
        return 1

    monkeypatch.setattr(awin, "importar", importar)
    monkeypatch.setattr(awin, "processar_emails_alertas", enviar_pendencias)
    assert awin.main([]) == 0
    assert etapas == ["importar", "enviar", "encerrar"]


def test_modo_de_teste_envia_alerta_sem_consultar_feed_ou_banco(monkeypatch):
    monkeypatch.setenv("RESEND_API_KEY", "chave-de-teste")
    monkeypatch.setenv("ALERTA_COLETA_DE", "radar@example.invalid")
    monkeypatch.setenv("ALERTA_COLETA_PARA", "admin@example.invalid")
    monkeypatch.setattr(awin, "ler_feed", lambda *_: pytest.fail("Consulta inesperada ao feed"))
    monkeypatch.setattr(awin, "criar_engine", lambda: pytest.fail("Acesso inesperado ao banco"))

    def enviar(requisicao, timeout):
        assert requisicao.full_url == "https://api.resend.com/emails"
        assert requisicao.get_method() == "POST"
        assert requisicao.get_header("Authorization") == "Bearer chave-de-teste"
        assert timeout == 10
        dados = json.loads(requisicao.data)
        assert dados["from"] == "radar@example.invalid"
        assert dados["to"] == ["admin@example.invalid"]
        assert dados["subject"].startswith("[Teste]")
        assert "Simulação de falha" in dados["text"]
        assert "Manaus" in dados["text"]
        return BytesIO(b'{"id":"envio-teste"}')

    monkeypatch.setattr(email_transacional, "urlopen", enviar)
    assert awin.main(["--testar-alerta"]) == 0


def test_erro_do_provedor_nao_expoe_detalhes(monkeypatch, capsys):
    monkeypatch.setenv("RESEND_API_KEY", "chave-de-teste")
    monkeypatch.setenv("ALERTA_COLETA_DE", "radar@example.invalid")
    monkeypatch.setenv("ALERTA_COLETA_PARA", "admin@example.invalid")

    def rejeitar(requisicao, timeout):
        raise HTTPError(requisicao.full_url, 403, "detalhes internos", None, None)

    monkeypatch.setattr(email_transacional, "urlopen", rejeitar)
    assert awin.main(["--testar-alerta"]) == 1
    assert capsys.readouterr().err.strip() == "Alerta não enviado: serviço de e-mail retornou HTTP 403."


def test_alerta_de_preco_sem_dominio_usa_destinatario_da_coleta(monkeypatch):
    monkeypatch.setattr(email_alerta_preco, "load_dotenv", lambda: None)
    monkeypatch.setenv("RESEND_API_KEY", "chave-de-teste")
    monkeypatch.setenv("ALERTA_COLETA_PARA", "dono@example.invalid")
    monkeypatch.delenv("ALERTA_PRECO_DE", raising=False)

    def enviar(requisicao, timeout):
        dados = json.loads(requisicao.data)
        assert dados["from"] == "onboarding@resend.dev"
        assert dados["to"] == ["dono@example.invalid"]
        assert dados["subject"].startswith("[Teste]")
        return BytesIO(b'{"id":"teste-preco"}')

    monkeypatch.setattr(email_transacional, "urlopen", enviar)
    assert email_alerta_preco.main(["--teste-sem-dominio"]) == 0


def test_alerta_de_preco_sem_dominio_recusa_destinatario_informado(monkeypatch):
    monkeypatch.setattr(email_transacional, "urlopen", lambda *_: pytest.fail("Envio inesperado"))
    with pytest.raises(SystemExit) as erro:
        email_alerta_preco.main(["--teste-sem-dominio", "--destinatario", "outro@example.invalid"])
    assert erro.value.code == 2


def test_alerta_de_preco_brevo_envia_para_outro_destinatario(monkeypatch):
    monkeypatch.setattr(email_alerta_preco, "load_dotenv", lambda: None)
    monkeypatch.setenv("ALERTA_PRECO_PROVEDOR", "brevo")
    monkeypatch.setenv("BREVO_API_KEY", "chave-brevo-teste")
    monkeypatch.setenv("ALERTA_PRECO_DE", "Radar Hardware <remetente@gmail.com>")

    def enviar(requisicao, timeout):
        assert requisicao.full_url == "https://api.brevo.com/v3/smtp/email"
        assert requisicao.get_method() == "POST"
        assert requisicao.get_header("Api-key") == "chave-brevo-teste"
        assert timeout == 10
        dados = json.loads(requisicao.data)
        assert dados["sender"] == {"name": "Radar Hardware", "email": "remetente@gmail.com"}
        assert dados["to"] == [{"email": "usuario@example.invalid"}]
        assert dados["subject"].startswith("[Teste]")
        assert dados["textContent"]
        return BytesIO(b'{"messageId":"teste-brevo"}')

    monkeypatch.setattr(email_transacional, "urlopen", enviar)
    assert email_alerta_preco.main(["--destinatario", "usuario@example.invalid"]) == 0


def test_brevo_envia_html_e_chave_de_idempotencia_no_alerta(monkeypatch):
    mensagem = {
        "from": "Radar Hardware <radar@example.invalid>",
        "to": ["usuario@example.invalid"],
        "subject": "Caiu o preço",
        "text": "Abra o alerta",
        "html": '<a href="https://example.invalid/produto">Ver na loja</a>',
    }
    idempotencia = "8cea16cb-3876-5d9f-a558-9369e9438b3b"

    def enviar(requisicao, timeout):
        dados = json.loads(requisicao.data)
        assert dados["htmlContent"] == mensagem["html"]
        assert "textContent" not in dados
        assert dados["headers"] == {"idempotencyKey": idempotencia}
        return BytesIO(b'{"messageId":"alerta-brevo"}')

    monkeypatch.setattr(email_transacional, "urlopen", enviar)
    assert email_transacional.enviar_email_brevo("chave", mensagem, idempotencia=idempotencia) == "alerta-brevo"


@pytest.mark.parametrize(("provedor", "modo", "variavel", "valor"), [
    ("resend", ["--teste-sem-dominio"], "ALERTA_COLETA_PARA", "dono@example.invalid"),
    ("resend", [], "ALERTA_PRECO_DE", "Radar Hardware <alertas@example.invalid>"),
    ("brevo", [], "ALERTA_PRECO_DE", "Radar Hardware <remetente@gmail.com>"),
])
def test_verificacao_de_configuracao_nao_envia_nem_expoe_valores(
    monkeypatch, capsys, provedor, modo, variavel, valor,
):
    monkeypatch.setattr(email_alerta_preco, "load_dotenv", lambda: None)
    monkeypatch.setattr(email_transacional, "urlopen", lambda *_: pytest.fail("Envio inesperado"))
    monkeypatch.setenv("ALERTA_PRECO_PROVEDOR", provedor)
    monkeypatch.setenv(f"{provedor.upper()}_API_KEY", "chave-de-teste")
    monkeypatch.delenv(variavel, raising=False)
    opcoes = modo + ["--verificar-configuracao"]
    assert email_alerta_preco.main(opcoes) == 1
    assert variavel in capsys.readouterr().err

    monkeypatch.setenv(variavel, valor)
    assert email_alerta_preco.main(opcoes) == 0
    capturado = capsys.readouterr()
    assert "Variáveis de ambiente preenchidas" in capturado.out
    assert valor not in capturado.out
    assert "chave-de-teste" not in capturado.out
