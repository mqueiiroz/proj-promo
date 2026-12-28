"""Mede a visão e a consulta paginada em um esquema local revertido ao final."""
import os
from pathlib import Path
from uuid import uuid4

import psycopg
from psycopg import sql


RAIZ = Path(__file__).resolve().parents[1]
PAGINA = """
SELECT pagina.*, (SELECT json_agg(recentes.preco) FROM (
    SELECT preco FROM historico_preco WHERE produto_id = pagina.id
    ORDER BY coletado_em DESC, id DESC LIMIT 12
) recentes)
FROM (
    SELECT v.id, v.desconto_pct, count(*) OVER () AS total
    FROM v_promocoes_ativas v JOIN produto p ON p.id = v.id
    JOIN loja l ON l.id = p.loja_id WHERE l.ativa = 1
    ORDER BY v.desconto_pct DESC, p.atualizado_em DESC, v.id DESC LIMIT 24
) pagina
"""


def medir(db, produtos, observacoes):
    db.execute("TRUNCATE produto, historico_preco, log_coleta")
    db.execute("DROP INDEX idx_historico_produto_data")
    db.execute("""INSERT INTO produto(id, loja_id, codigo_loja, nome, categoria, url_original,
                                      preco_atual, preco_original, visto_em)
        SELECT i, 1, i::text, 'Produto ' || i, 'GPU', 'https://example.invalid', 80,
               CASE WHEN mod(i, 2) = 0 THEN 100 END, LOCALTIMESTAMP
        FROM generate_series(1, %s) i""", (produtos,))
    # Limita a fila de validações das chaves estrangeiras durante a carga.
    for n in range(observacoes):
        db.execute("""INSERT INTO historico_preco(produto_id, preco, coletado_em)
            SELECT p.id, %s, LOCALTIMESTAMP - %s*interval '1 day' FROM produto p""",
                   (80 if n == 0 else 100+n, n))
    db.execute("CREATE INDEX idx_historico_produto_data ON historico_preco(produto_id, coletado_em)")
    for tabela in ('produto', 'historico_preco', 'log_coleta'):
        db.execute(sql.SQL("ANALYZE {}").format(sql.Identifier(tabela)))
    for rodada in range(1, 3):
        plano = db.execute("EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) " + PAGINA).fetchone()[0][0]
        raiz = plano['Plan']
        print(f"{produtos} produtos, {produtos * observacoes} preços, rodada {rodada}: "
              f"{plano['Execution Time']:.1f} ms, {raiz['Actual Rows']} linhas, "
              f"{raiz['Shared Read Blocks']} blocos lidos, {raiz['Temp Written Blocks']} temporários", flush=True)


if __name__ == '__main__':
    with psycopg.connect(host="127.0.0.1", port=int(os.environ['CT01_POSTGRES_PORT']),
                         user='postgres', dbname='proj_promo', password=os.environ['CT01_POSTGRES_PASSWORD']) as db:
        with db.transaction(force_rollback=True):
            esquema = sql.Identifier('bench_' + uuid4().hex)
            db.execute(sql.SQL('CREATE SCHEMA {}').format(esquema))
            db.execute(sql.SQL('SET LOCAL search_path TO {}').format(esquema))
            db.execute("SET LOCAL statement_timeout = '90s'")
            ddl = (RAIZ / 'docs/03_criar_tabelas_postgresql.sql').read_text(encoding='utf-8')
            # O esquema é descartável. Evite gerar WAL para os dados sintéticos.
            ddl = ddl.split('BEGIN;', 1)[1].rsplit('COMMIT;', 1)[0]
            db.execute(ddl.replace('CREATE TABLE ', 'CREATE UNLOGGED TABLE '))
            for tamanho, precos in [(1000, 10), (10000, 10), (50000, 20)]:
                medir(db, tamanho, precos)
