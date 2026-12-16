# Controle de Validade (lotes e vencimentos)

Mercadinho e farmácia pequena perdem dinheiro com produto vencendo na
prateleira: a pessoa só percebe quando o cliente reclama ou quando vai
fazer o inventário. E quase todo sistema comercial desse ramo aqui no
Brasil roda em cima de Firebird, então fiz esse projeto com ele de
propósito, para aprender o banco que o mercado local realmente usa.

O sistema controla cada lote que entra, com número, data de validade e
custo. A página inicial mostra o que já venceu, o que vence em até 7 e
em até 30 dias, e quanto dinheiro está parado nessa mercadoria.

## O que dá para fazer

- Cadastrar produto (nome, código de barras, unidade)
- Registrar a entrada de um lote com validade, quantidade e custo
- **Painel de alertas**: vencidos, vencendo em 7/30 dias e o valor em risco
- Dar saída (venda/uso) ou **baixa com motivo obrigatório** (vencido, avaria)
- Saída ou baixa maior que o saldo do lote é recusada
- Lista de lotes ordenada por vencimento — o que vence primeiro sai primeiro
- Histórico de movimentações de cada lote e geral

## Tecnologias

- PHP 8 orientado a objetos, sem framework
- **Firebird 3** com PDO (`pdo_firebird`) e prepared statements
- HTML e CSS, sem JavaScript

Coisas do Firebird que usei de verdade:

- **Generators + triggers** para gerar os IDs, do jeito clássico
- **Trigger de saldo**: quem soma e subtrai a quantidade do lote é o
  banco, e ele recusa movimentação maior que o saldo com uma
  `EXCEPTION` própria — nem gravando direto na tabela passa
- **View `vw_lotes`** com os dias que faltam para vencer calculados no SQL
- `FIRST 100` no histórico, `WITH LOCK` para travar o lote durante a
  movimentação e não deixar duas saídas passarem pelo mesmo saldo

Uma pegadinha que aprendi: o PDO do Firebird abre a transação sozinho
na primeira consulta, então chamar `beginTransaction()` depois dá erro.
O helper `transacao()` em `src/funcoes.php` trata disso.

## Como rodar

Precisa de PHP 8+ com a extensão `pdo_firebird` e de um servidor
Firebird 3 (ou mais novo) rodando.

```bash
# 1. ajuste o caminho do .fdb e a senha do SYSDBA no database.sql
#    (nas linhas CREATE DATABASE e CONNECT) e crie o banco:
isql -user SYSDBA -password <senha> -input database.sql
#    no Linux o comando pode se chamar isql-fb

# 2. configure a conexão
cp config.example.php config.php
# edite o config.php com o caminho do .fdb e a senha do seu Firebird

# 3. suba o servidor
php -S localhost:8010 -t public
```

Acesse <http://localhost:8010> e entre com o usuário de exemplo:

- **E-mail:** `dono@exemplo.com`
- **Senha:** `validade123`

Os produtos e lotes de exemplo são fictícios, com datas relativas a
hoje para os alertas aparecerem — inclusive um lote já vencido. O
script `database.sql` cria um banco novo; para recomeçar do zero,
apague o arquivo `.fdb` e rode o script de novo.

## Estrutura

```
controle-validade/
├── database.sql          # cria o banco, tabelas, triggers, view e exemplos
├── config.example.php
├── public/               # telas (login, alertas, lotes, entrada...)
│   └── assets/estilo.css
└── src/
    ├── conexao.php       # conexão PDO com o Firebird
    └── funcoes.php       # sessão, CSRF, dinheiro, transação...
```

## Limitações

É um projeto de estudo/portfólio, feito para eu praticar PHP com
Firebird resolvendo um problema real de mercadinho. Ainda não tem:
leitura de código de barras pela câmera, aviso por WhatsApp quando algo
está vencendo, nem controle de quem pode fazer baixa (hoje é um único
tipo de usuário). Testei com Firebird 3.0 e PHP 8.3 no Linux; no
Windows deve funcionar igual, só muda o caminho do arquivo `.fdb`.
