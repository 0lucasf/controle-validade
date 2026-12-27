/* Controle de Validade — criação do banco Firebird.
   Antes de rodar, ajuste o caminho do arquivo .fdb e a senha do SYSDBA
   nas duas linhas abaixo (CREATE DATABASE e CONNECT).

   Rodar com a senha numa variável de ambiente temporária, lida sem eco:
     read -r -s -p 'Senha do SYSDBA: ' ISC_PASSWORD; echo
     export ISC_USER=SYSDBA ISC_PASSWORD
     isql -input database.sql
     unset ISC_PASSWORD
   (no Linux o comando pode se chamar isql-fb) */

CREATE DATABASE 'localhost:/caminho/para/controle_validade.fdb'
    USER 'SYSDBA' PASSWORD 'masterkey'
    PAGE_SIZE 8192 DEFAULT CHARACTER SET UTF8;

CONNECT 'localhost:/caminho/para/controle_validade.fdb'
    USER 'SYSDBA' PASSWORD 'masterkey';

CREATE TABLE usuarios (
    id         INTEGER NOT NULL PRIMARY KEY,
    nome       VARCHAR(80) NOT NULL,
    email      VARCHAR(120) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL
);

CREATE TABLE produtos (
    id     INTEGER NOT NULL PRIMARY KEY,
    nome   VARCHAR(100) NOT NULL,
    codigo VARCHAR(30),
    unidade VARCHAR(10) DEFAULT 'un' NOT NULL,
    ativo  SMALLINT DEFAULT 1 NOT NULL
);

CREATE TABLE lotes (
    id         INTEGER NOT NULL PRIMARY KEY,
    produto_id INTEGER NOT NULL REFERENCES produtos (id),
    numero     VARCHAR(30) NOT NULL,
    validade   DATE NOT NULL,
    quantidade INTEGER DEFAULT 0 NOT NULL,
    custo      DECIMAL(12,2) DEFAULT 0 NOT NULL,
    entrada_em DATE DEFAULT CURRENT_DATE NOT NULL
);

CREATE TABLE movimentacoes (
    id         INTEGER NOT NULL PRIMARY KEY,
    lote_id    INTEGER NOT NULL REFERENCES lotes (id),
    tipo       VARCHAR(10) NOT NULL CHECK (tipo IN ('ENTRADA', 'SAIDA', 'BAIXA')),
    quantidade INTEGER NOT NULL CHECK (quantidade > 0),
    motivo     VARCHAR(255),
    usuario_id INTEGER REFERENCES usuarios (id),
    criado_em  TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL
);

/* IDs no estilo clássico do Firebird: generator + trigger.
   (O Firebird 3 também tem IDENTITY, mas generator é o que a maioria
   dos sistemas comerciais antigos usa, então deixei assim de propósito.) */
CREATE GENERATOR gen_usuarios;
CREATE GENERATOR gen_produtos;
CREATE GENERATOR gen_lotes;
CREATE GENERATOR gen_movimentacoes;

SET TERM ^ ;

CREATE TRIGGER trg_usuarios_id FOR usuarios
ACTIVE BEFORE INSERT POSITION 0 AS
BEGIN
    IF (NEW.id IS NULL) THEN NEW.id = GEN_ID(gen_usuarios, 1);
END ^

CREATE TRIGGER trg_produtos_id FOR produtos
ACTIVE BEFORE INSERT POSITION 0 AS
BEGIN
    IF (NEW.id IS NULL) THEN NEW.id = GEN_ID(gen_produtos, 1);
END ^

CREATE TRIGGER trg_lotes_id FOR lotes
ACTIVE BEFORE INSERT POSITION 0 AS
BEGIN
    IF (NEW.id IS NULL) THEN NEW.id = GEN_ID(gen_lotes, 1);
END ^

CREATE TRIGGER trg_movimentacoes_id FOR movimentacoes
ACTIVE BEFORE INSERT POSITION 0 AS
BEGIN
    IF (NEW.id IS NULL) THEN NEW.id = GEN_ID(gen_movimentacoes, 1);
END ^

/* O saldo do lote é mantido pelo banco: toda movimentação ajusta a
   quantidade, e saída/baixa maior que o saldo é recusada aqui dentro,
   mesmo se algum outro programa tentar gravar direto na tabela. */
CREATE EXCEPTION ex_saldo_insuficiente 'Quantidade maior que o saldo do lote' ^

CREATE TRIGGER trg_movimentacoes_saldo FOR movimentacoes
ACTIVE BEFORE INSERT POSITION 1 AS
DECLARE VARIABLE v_saldo INTEGER;
BEGIN
    SELECT quantidade FROM lotes WHERE id = NEW.lote_id INTO :v_saldo;
    IF (NEW.tipo IN ('SAIDA', 'BAIXA') AND NEW.quantidade > v_saldo) THEN
        EXCEPTION ex_saldo_insuficiente;
    IF (NEW.tipo = 'ENTRADA') THEN
        UPDATE lotes SET quantidade = quantidade + NEW.quantidade WHERE id = NEW.lote_id;
    ELSE
        UPDATE lotes SET quantidade = quantidade - NEW.quantidade WHERE id = NEW.lote_id;
END ^

SET TERM ; ^

/* View que a tela de alertas usa: já traz os dias que faltam para vencer. */
CREATE VIEW vw_lotes AS
SELECT
    l.id,
    l.produto_id,
    p.nome AS produto,
    p.unidade,
    l.numero,
    l.validade,
    l.quantidade,
    l.custo,
    l.entrada_em,
    (l.validade - CURRENT_DATE) AS dias_para_vencer
FROM lotes l
JOIN produtos p ON p.id = l.produto_id;

/* Dados de exemplo (fictícios), com datas relativas a hoje para os
   alertas aparecerem: um lote vencido, um vencendo em 5 dias etc.
   O bloco só roda se o banco estiver vazio, então importar de novo
   não duplica os exemplos. */
SET TERM ^ ;
EXECUTE BLOCK AS
BEGIN
    IF (NOT EXISTS (SELECT 1 FROM produtos WHERE id = 1)) THEN
    BEGIN
        INSERT INTO usuarios (id, nome, email, senha_hash)
        VALUES (1, 'Dono do mercadinho', 'dono@exemplo.com',
                '$2y$10$5/wLXgZL/NirZCIPWno3luiFJKMg0YDcnT8.smSGgnme7PdCKMRxu');

        INSERT INTO produtos (id, nome, codigo, unidade) VALUES (1, 'Leite integral 1L', '78910001', 'un');
        INSERT INTO produtos (id, nome, codigo, unidade) VALUES (2, 'Iogurte de morango 170g', '78910002', 'un');
        INSERT INTO produtos (id, nome, codigo, unidade) VALUES (3, 'Queijo mussarela fatiado 500g', '78910003', 'pct');
        INSERT INTO produtos (id, nome, codigo, unidade) VALUES (4, 'Presunto fatiado 400g', '78910004', 'pct');
        INSERT INTO produtos (id, nome, codigo, unidade) VALUES (5, 'Refrigerante cola 2L', '78910005', 'un');

        INSERT INTO lotes (id, produto_id, numero, validade, custo, entrada_em)
        VALUES (1, 2, 'L2401', CURRENT_DATE - 2, 2.10, CURRENT_DATE - 20);
        INSERT INTO lotes (id, produto_id, numero, validade, custo, entrada_em)
        VALUES (2, 1, 'L2402', CURRENT_DATE + 5, 4.35, CURRENT_DATE - 10);
        INSERT INTO lotes (id, produto_id, numero, validade, custo, entrada_em)
        VALUES (3, 4, 'L2403', CURRENT_DATE + 12, 11.90, CURRENT_DATE - 6);
        INSERT INTO lotes (id, produto_id, numero, validade, custo, entrada_em)
        VALUES (4, 3, 'L2404', CURRENT_DATE + 25, 16.50, CURRENT_DATE - 4);
        INSERT INTO lotes (id, produto_id, numero, validade, custo, entrada_em)
        VALUES (5, 5, 'L2405', CURRENT_DATE + 90, 6.80, CURRENT_DATE - 2);
        INSERT INTO lotes (id, produto_id, numero, validade, custo, entrada_em)
        VALUES (6, 1, 'L2406', CURRENT_DATE + 40, 4.40, CURRENT_DATE - 1);

        INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
        VALUES (1, 'ENTRADA', 24, 'Compra do fornecedor', 1);
        INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
        VALUES (1, 'SAIDA', 10, 'Venda', 1);
        INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
        VALUES (2, 'ENTRADA', 60, 'Compra do fornecedor', 1);
        INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
        VALUES (2, 'SAIDA', 22, 'Venda', 1);
        INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
        VALUES (3, 'ENTRADA', 30, 'Compra do fornecedor', 1);
        INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
        VALUES (4, 'ENTRADA', 18, 'Compra do fornecedor', 1);
        INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
        VALUES (5, 'ENTRADA', 48, 'Compra do fornecedor', 1);
        INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
        VALUES (6, 'ENTRADA', 60, 'Compra do fornecedor', 1);
    END
END ^
SET TERM ; ^

/* Generators começam depois dos IDs de exemplo. */
SET GENERATOR gen_usuarios TO 100;
SET GENERATOR gen_produtos TO 100;
SET GENERATOR gen_lotes TO 100;
SET GENERATOR gen_movimentacoes TO 100;

COMMIT;
