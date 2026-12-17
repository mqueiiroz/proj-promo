-- O desconto da Awin pode existir apenas no texto da oferta.
ALTER TABLE cupom ADD COLUMN IF NOT EXISTS awin_id BIGINT;
ALTER TABLE cupom ADD COLUMN IF NOT EXISTS awin_disponivel SMALLINT DEFAULT 1 NOT NULL;
ALTER TABLE cupom ALTER COLUMN tipo_desconto DROP NOT NULL;
ALTER TABLE cupom ALTER COLUMN valor DROP NOT NULL;
ALTER TABLE cupom ALTER COLUMN condicoes TYPE TEXT;
ALTER TABLE cupom ALTER COLUMN descricao TYPE TEXT;
CREATE TABLE IF NOT EXISTS estado_cupons_awin (
    loja_id BIGINT PRIMARY KEY REFERENCES loja(id),
    consultado_em TIMESTAMP NOT NULL,
    resultado VARCHAR(80) NOT NULL
);
