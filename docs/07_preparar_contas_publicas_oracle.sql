-- Aplicar uma vez em instalações Oracle já existentes antes de habilitar o cadastro.
ALTER TABLE USUARIO ADD (
    PAPEL VARCHAR2(16) DEFAULT 'administrador' NOT NULL
        CONSTRAINT CK_USUARIO_PAPEL CHECK (PAPEL IN ('administrador', 'visitante')),
    EMAIL_CONFIRMADO_EM TIMESTAMP WITH TIME ZONE
);

ALTER TABLE USUARIO MODIFY (PAPEL DEFAULT 'visitante');
