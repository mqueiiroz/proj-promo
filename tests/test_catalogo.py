"""Contratos de paginação e de consulta em lote com bancos isolados do CT-01."""

import sqlite3

from test_ct01 import aplicacao, postgres_ct01


def inserir(app, sql):
    if app.engine_postgres is None:
        with sqlite3.connect(app.banco) as db:
            db.execute(sql)
    else:
        with app.engine_postgres.begin() as db:
            db.exec_driver_sql(sql, execution_options={"no_parameters": True})


def test_paginas_e_favoritos(aplicacao):
    app = aplicacao
    inserir(app, """INSERT INTO produto (id, loja_id, codigo_loja, nome, categoria, url_original, preco_atual, preco_original)
        VALUES (1, 1, '1', 'Memória RAM', 'RAM', 'https://www.kabum.com.br', 250, 300),
               (2, 1, '2', 'Memória 10%', 'RAM', 'https://www.kabum.com.br', 200, 300),
               (3, 2, '3', 'SSD', 'SSD', 'https://example.com', 100, 300),
               (4, 1, '4', 'HD', 'HD', 'https://www.kabum.com.br', 120, NULL)""")

    def get(rota):
        resposta = app.requisitar(rota)
        assert resposta.status == 200, resposta.texto
        return resposta.json()

    rota = "/api/produtos.php?categoria=RAM&loja=Kabum&busca=memoria&ordem=menor&limit=1&page="
    primeira = get(rota + "1")
    assert primeira["total"] == 2 and primeira["quedas"] == 0
    assert primeira["lojas"] == ["Kabum"]
    assert get("/api/produtos.php?page=1&loja=Kabum")["lojas"] == ["Kabum", "Terabyte"]
    assert get("/api/produtos.php?page=1&faixa=150")["lojas"] == ["Terabyte"]
    assert get("/api/produtos.php?page=1&categoria=HD")["lojas"] == []
    assert primeira["produtos"][0]["id"] == "2"
    assert get(rota + "2")["produtos"][0]["id"] == "1"
    fim = get(rota + "3")
    assert fim["total"] == 2 and fim["produtos"] == []
    assert get("/api/produtos.php?page=1&faixa=210&busca=%25")["total"] == 1
    assert get("/api/produtos.php?page=1&home=1")["total"] == 3
    assert len(get("/api/produtos.php")["produtos"]) == 3
    lote = get("/api/produto.php?ids=2,4,999")
    assert {item["id"] for item in lote["produtos"]} == {"2", "4"}
    assert all("historico" not in item for item in lote["produtos"])
    for parametro in ["page=0", "limit=101", "ordem=x", "busca[]=x"]:
        assert app.requisitar("/api/produtos.php?" + parametro).status == 400
    for ids in ["1,0", "a", "1," * 30 + "2"]:
        assert app.requisitar("/api/produto.php?ids=" + ids).status == 400


def test_movimentos_priorizam_data_da_queda(aplicacao):
    inserir(aplicacao, """INSERT INTO produto
        (id, loja_id, codigo_loja, nome, categoria, url_original, preco_atual, visto_em)
        VALUES (1, 1, '1', 'Antiga', 'SSD', 'https://example.invalid', 80, '2026-02-08 12:00:00'),
               (2, 1, '2', 'Recente', 'SSD', 'https://example.invalid', 80, '2026-02-07 12:00:00')""")
    inserir(aplicacao, """INSERT INTO historico_preco(produto_id, preco, coletado_em)
        VALUES (1,100,'2026-02-01 12:00:00'), (1,80,'2026-02-02 12:00:00'),
               (2,100,'2026-02-05 12:00:00'), (2,80,'2026-02-06 12:00:00')""")
    lista = aplicacao.requisitar("/api/produtos.php?page=1&home=1").json()["movimentos"]
    assert [item["nome"] for item in lista] == ["Recente", "Antiga"]
    assert lista[0]["queda_em"] == "2026-02-06 12:00:00"


def test_comparacao_por_identidade(aplicacao):
    inserir(aplicacao, """INSERT INTO produto (id, loja_id, codigo_loja, nome, categoria, url_original, preco_atual)
        VALUES (1, 1, '1', 'SSD Kingston EAN 4006381333931', 'SSD', 'https://example.com/1', 250),
               (2, 2, '1', 'SSD Kingston NV2 GTIN: 4006381333931', 'SSD', 'https://example.com/2', 200),
               (3, 2, '3', 'Kit Kingston GTIN 4006381333931', 'SSD', 'https://example.com/3', 50),
               (4, 2, '4', 'Samsung GTIN 4006381333931', 'SSD', 'https://example.com/4', 55),
               (5, 2, '5', 'Kingston GTIN 4006381333931', 'RAM', 'https://example.com/5', 70),
               (6, 1, '6', 'SSD Kingston 1 TB MPN SNV2S/1000G', 'SSD', 'https://example.com/6', 110),
               (16, 2, '16', 'Kingston 2TB MPN SNV2S/1000G', 'SSD', 'https://example.com/16', 80),
               (7, 2, '7', 'Kingston P/N: SNV2S/1000G', 'SSD', 'https://example.com/7', 120),
               (8, 2, '8', 'Kingston P/N: SNV2S/1000GX', 'SSD', 'https://example.com/8', 95),
               (9, 2, '9', 'Samsung MPN SNV2S/1000G', 'SSD', 'https://example.com/9', 45),
               (10, 1, '10', 'SSD Kingston NV2 1TB', 'SSD', 'https://example.com/10', 120),
               (11, 2, '11', 'ssd kingston nv2 1tb', 'SSD', 'https://example.com/11', 130),
               (12, 1, '12', 'SSD Kingston 1TB', 'SSD', 'https://example.com/12', 150),
               (13, 2, '13', 'SSD Kingston 1TB', 'SSD', 'https://example.com/13', 140),
               (14, 1, '14', 'SSD EAN 4006381333932', 'SSD', 'https://example.com/14', 160),
               (15, 2, '15', 'SSD EAN 4006381333932', 'SSD', 'https://example.com/15', 170)""")

    def comparadas(produto):
        resposta = aplicacao.requisitar(f"/api/produto.php?id={produto}&comparar=1")
        assert resposta.status == 200
        return [int(item["url"].rsplit("/", 1)[1]) for item in resposta.json()["ofertas"]]

    assert comparadas(1) == [2, 1]
    assert comparadas(6) == [6, 7]
    assert comparadas(10) == [10]  # Mesmo título específico ainda exige evidência.
    assert comparadas(12) == [12]
    assert comparadas(14) == [14]
    inserir(aplicacao, "INSERT INTO vinculo_oferta (produto_a, produto_b) VALUES (10,11)")
    assert comparadas(10) == comparadas(11) == [10, 11]
    inserir(aplicacao, "DELETE FROM vinculo_oferta")
    assert comparadas(10) == [10]


def test_identidade_estruturada_e_vinculo_direto(aplicacao):
    inserir(aplicacao, """INSERT INTO produto
        (id, loja_id, codigo_loja, nome, categoria, url_original, preco_atual, ean, fabricante, mpn)
        VALUES (1,1,'1','SSD 1TB','SSD','https://example.com/1',250,'4006381333931','Marca','K-123'),
               (2,3,'2','Unidade 1 TB','SSD','https://example.com/2',200,'4006381333931',NULL,NULL),
               (3,2,'3','Disco novo','SSD','https://example.com/3',240,NULL,'marca','k-123'),
               (4,3,'4','Unidade 2 TB','SSD','https://example.com/4',150,'4006381333931',NULL,NULL),
               (5,2,'5','Disco 1 TB','SSD','https://example.com/5',160,NULL,'Outra','K-123'),
               (6,1,'6','Placa','GPU','https://example.com/6',90,NULL,NULL,NULL),
               (7,2,'7','Placa alternativa','GPU','https://example.com/7',80,NULL,NULL,NULL),
               (8,3,'8','GPU terceira','GPU','https://example.com/8',60,NULL,NULL,NULL)""")
    inserir(aplicacao, "INSERT INTO vinculo_oferta (produto_a,produto_b) VALUES (6,7),(7,8),(1,4)")

    def ofertas(id):
        dados = aplicacao.requisitar(f"/api/produto.php?id={id}&comparar=1").json()
        return [x["url"].split("/")[-1] for x in dados["ofertas"]]

    assert ofertas(1) == ["2", "3", "1"]
    assert ofertas(6) == ["7", "6"]
    assert ofertas(7) == ["8", "7", "6"]
    assert ofertas(8) == ["8", "7"]
    inserir(aplicacao, "UPDATE loja SET ativa=0 WHERE id=3")
    assert ofertas(1) == ["3", "1"]


def test_categorias_seo_e_selo_bom_preco(aplicacao):
    from datetime import datetime, timedelta, timezone
    agora = datetime.now(timezone(timedelta(hours=-4)))
    d1 = (agora - timedelta(days=20)).strftime("%Y-%m-%d %H:%M:%S")
    d2 = (agora - timedelta(days=10)).strftime("%Y-%m-%d %H:%M:%S")
    d3 = (agora - timedelta(days=1)).strftime("%Y-%m-%d %H:%M:%S")
    inserir(aplicacao, """INSERT INTO produto (id, loja_id, codigo_loja, nome, categoria, url_original, preco_atual)
        VALUES (1, 1, '1', 'GPU Teste', 'GPU', 'https://www.kabum.com.br/produto/1', 800)""")
    inserir(aplicacao, f"""INSERT INTO historico_preco (produto_id, preco, coletado_em)
        VALUES (1, 1100, '{d1}'), (1, 1100, '{d2}'), (1, 800, '{d3}')""")

    detalhe = aplicacao.requisitar("/api/produto.php?id=1").json()
    assert detalhe["selo_preco"] == {
        "nivel": "bom_preco", "rotulo": "Bom preço", "janela_dias": 30,
        "media": "1000.00", "economia_pct": 20, "amostras": 3,
    }

    pagina = aplicacao.requisitar("/categoria/placas-de-video")
    assert pagina.status == 200
    assert "Placas de vídeo em oferta" in pagina.texto
    assert '/categoria/placas-de-video"' in pagina.texto
    assert 'CollectionPage' in pagina.texto and 'BreadcrumbList' in pagina.texto
    assert 'value="GPU" selected' in pagina.texto

    redirecionamento = aplicacao.requisitar("/categoria/placas-de-video/")
    assert redirecionamento.status == 301
    assert redirecionamento.cabecalhos["Location"] == "/categoria/placas-de-video"
    assert aplicacao.requisitar("/categoria/nao-existe").status == 404

    sitemap = aplicacao.requisitar("/sitemap.xml").texto
    assert "/categoria/placas-de-video" in sitemap
    assert "/categoria/ssds" in sitemap

