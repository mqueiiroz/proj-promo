-- Executar junto da atualização que restringe o painel ao papel administrador.
BEGIN;

SELECT pg_advisory_xact_lock(hashtext('radar_hardware_contas_publicas'));

ALTER TABLE USUARIO
    ADD COLUMN IF NOT EXISTS PAPEL VARCHAR(16) NOT NULL DEFAULT 'administrador'
        CONSTRAINT CK_USUARIO_PAPEL CHECK (PAPEL IN ('administrador', 'visitante')),
    ADD COLUMN IF NOT EXISTS EMAIL_CONFIRMADO_EM TIMESTAMPTZ;

-- As contas existentes já pertencem ao painel. Cadastros futuros começam como visitantes.
ALTER TABLE USUARIO ALTER COLUMN PAPEL SET DEFAULT 'visitante';

COMMIT;
