import io
import json

import pytest
from sqlalchemy import create_engine, text

from scraper import cupons_awin as awin


def oferta():
    return dict(promotionId=10, type='voucher', advertiser=dict(id=17729, joined=True),
                voucher=dict(code='TESTE'), title='Frete grátis', terms='<p>Somente SSD</p>',
                startDate='2026-01-01T02:00:00.000', endDate='2027-01-01T00:00:00Z',
                url='https://www.kabum.com.br/ofertas')


def test_consulta(monkeypatch):
    class Cliente:
        def open(self, pedido, timeout):
            assert pedido.get_header('Authorization') == 'Bearer ficticio'
            assert 'ficticio' not in pedido.full_url
            body = json.loads(pedido.data)
            assert body['filters']['advertiserIds'] == [17729]
            assert body['pagination']['page'] == 1
            return io.BytesIO(json.dumps([oferta()]).encode())
    monkeypatch.setattr(awin, 'build_opener', lambda *_: Cliente())
    item, = awin.consultar('123', 'ficticio')
    c = awin.normalizar(item, '123')
    assert str(c['valido_de']) == '2025-12-31 22:00:00'
    assert c['condicoes'] == 'Somente SSD'
    assert 'awinaffid=123' in c['url_destino']
    assert awin.normalizar(item | {'url': 'https://example.org'}, '123') is None


def test_formatos_resposta():
    for dados in ([oferta()], {'data': [oferta()]}, {'results': [oferta()]},
                  {'data': {'promotions': [oferta()]}}, {'offers': [oferta()]}):
        assert awin.extrair_ofertas(dados) == [oferta()]
    for dados in ({}, {'error': 'falha', 'data': []}, {'outro': []}):
        with pytest.raises(awin.FalhaConsulta):
            awin.extrair_ofertas(dados)


@pytest.mark.filterwarnings("error:The default datetime adapter is deprecated:DeprecationWarning")
def test_sincronizacao(monkeypatch, request):
    engine = create_engine('sqlite://')
    request.addfinalizer(engine.dispose)
    with engine.begin() as db:
        db.exec_driver_sql('CREATE TABLE loja(id INTEGER PRIMARY KEY, nome TEXT, ativa INTEGER)')
        db.exec_driver_sql("INSERT INTO loja VALUES (1,'Kabum',1)")
        db.exec_driver_sql("""CREATE TABLE cupom(loja_id INTEGER, awin_id INTEGER, codigo TEXT,
            descricao TEXT, condicoes TEXT, valido_de TEXT, valido_ate TEXT, url_destino TEXT,
            ultima_conferencia_em TEXT, ativo INTEGER DEFAULT 1, awin_disponivel INTEGER DEFAULT 1,
            UNIQUE(loja_id, codigo))""")
        db.exec_driver_sql("INSERT INTO cupom(loja_id,codigo,descricao) VALUES(1,'MANUAL','Original')")
    itens = [oferta(), oferta() | {'voucher': {'code': 'MANUAL'}}]
    monkeypatch.setattr(awin, 'consultar', lambda *_: itens)
    assert awin.sincronizar(engine, '123', 'teste') == 1
    with engine.begin() as db:
        db.execute(text("UPDATE cupom SET ativo=0 WHERE codigo='TESTE'"))
    assert awin.sincronizar(engine, '123', 'teste') == 1
    itens.append({})
    with pytest.raises(KeyError):
        awin.sincronizar(engine, '123', 'teste')
    with engine.connect() as db:
        assert db.exec_driver_sql("SELECT ativo,awin_disponivel FROM cupom WHERE codigo='TESTE'").one() == (0,1)
    itens.clear()
    awin.sincronizar(engine, '123', 'teste')
    with engine.connect() as db:
        assert db.exec_driver_sql('SELECT descricao,awin_disponivel FROM cupom ORDER BY codigo').all() == [
            ('Original',1), ('Frete grátis',0)]
