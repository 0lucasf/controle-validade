# Controle de Validade (lotes e vencimentos)

[![CI](https://github.com/0lucasf/controle-validade/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/controle-validade/actions/workflows/ci.yml)

Mercadinho e farmácia pequena perdem dinheiro com produto vencendo na
prateleira: a pessoa só percebe quando o cliente reclama ou quando vai
fazer o inventário. E quase todo sistema comercial desse ramo aqui no
Brasil roda em cima de Firebird, então fiz esse projeto com ele de
propósito, para aprender o banco que o mercado local realmente usa.

O sistema controla cada lote que entra, com número, data de validade e
custo. A página inicial mostra o que já venceu, o que vence em até 7 e
em até 30 dias, e quanto dinheiro está parado nessa mercadoria.


## Telas

Capturas reais do sistema rodando localmente, com os dados fictícios de exemplo do `database.sql`:

![Painel de alertas de vencimento](docs/screenshots/alertas.png)
![Lista de lotes ordenada por vencimento](docs/screenshots/lotes.png)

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
#    (nas linhas CREATE DATABASE e CONNECT) e crie o banco.
#    A senha vai numa variável de ambiente temporária, lida sem eco
#    (não fica no histórico do shell) e apagada logo depois:
read -r -s -p 'Senha do SYSDBA: ' ISC_PASSWORD; echo
export ISC_USER=SYSDBA ISC_PASSWORD
isql -input database.sql
unset ISC_PASSWORD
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
script `database.sql` cria um banco **novo** — ele não serve para
atualizar um banco que já tem dados (veja "Backup e atualização"
abaixo). Para testar do zero, crie o banco de teste com outro nome de
arquivo `.fdb`, sem apagar o banco que está em uso.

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

## Modelagem do banco

![Diagrama entidade-relacionamento do controle de validade: cada lote pertence a exatamente um produto e cada movimentação a exatamente um lote, mas usuario_id da movimentação aceita NULL, então uma movimentação pode ter zero ou um usuário; a trigger de saldo no banco mantém lotes.quantidade.](docs/diagrams/modelo-de-dados.svg)

[Ampliar diagrama](docs/diagrams/modelo-de-dados.svg)

Leitura do diagrama: a cardinalidade foi conferida no `database.sql` — FK marcada `NULL` é opcional (0..1) e campo sem marca é `NOT NULL`. O quadro inferior separa o que o **banco** garante (FK, `CHECK`, trigger, `ENUM`) do que a **aplicação** garante (regra no PHP). Fonte editável (Mermaid): [docs/diagrams/modelo-de-dados.mmd](docs/diagrams/modelo-de-dados.mmd).

## Regras de negócio e exemplo

- **Saldo é do banco** (trigger `trg_movimentacoes_saldo`): toda
  movimentação ajusta `lotes.quantidade`; saída/baixa maior que o saldo é
  recusada com a exception `ex_saldo_insuficiente`, mesmo gravando direto
  na tabela. Exemplo fictício: lote com entrada de 24 e saída de 10 fica
  com saldo 14; tentar baixar 15 é recusado e nada é gravado.
- **Baixa exige motivo** (vencido, avaria etc.) e fica no histórico com o
  usuário que fez; saída comum é venda/uso.
- **Alertas**: a view `vw_lotes` calcula `dias_para_vencer`; o painel
  separa vencidos, vencendo em até 7 dias e em até 30 dias, somando o
  valor em risco (`quantidade × custo`) de cada grupo.
- **Ordem de saída**: a lista de lotes é ordenada por validade — o que
  vence primeiro aparece primeiro (FEFO na prática da prateleira).
- IDs por generator + trigger (estilo clássico do Firebird), de propósito
  diferente do `IDENTITY` usado nos outros projetos.

## Segurança e erros

- **Login com limite de tentativas:** 10 falhas em 15 minutos para o
  mesmo par conta + IP bloqueiam novas tentativas até a janela passar
  (HTTP 429 com `Retry-After`); acerto limpa o contador e o bloqueio
  não se estende sozinho. O contador fica num arquivo no diretório
  temporário do servidor — em hospedagem com vários servidores, o
  limite vale por servidor.
- **Headers de segurança** em todas as páginas: CSP (`script-src`
  só do próprio site), `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy`, `Permissions-Policy` e HSTS quando a requisição
  já é HTTPS (o cookie de sessão também ganha `Secure` em HTTPS).
- **Credencial de demonstração só em localhost:** a conta de exemplo
  do `database.sql` e a senha de banco padrão (vazia ou `masterkey`)
  são recusadas fora de localhost. Para publicar, troque a senha do
  usuário no banco e a do banco no `config.php`; para uma demonstração
  pública consciente, declare `'permitir_credencial_demo' => true`
  no `config.php`.

- Login com `password_verify` sobre hash bcrypt gravado no banco; a senha
  de exemplo do `database.sql` é pública de propósito (é dado fictício de
  estudo) e **precisa ser trocada** antes de qualquer uso real.
- Sessão com cookie `httponly` e `samesite=Lax`, regeneração do ID de
  sessão no login e token CSRF em todos os formulários que gravam dados.
- Consultas com prepared statements do PDO; saída escapada com
  `htmlspecialchars`.
- O `config.php` (caminho do `.fdb` e senha do Firebird) fica fora do Git
  pelo `.gitignore`. Em uso real, crie um usuário Firebird próprio para o
  sistema em vez de usar o `SYSDBA`, e não exponha a porta 3050 na
  internet.
- Erros de regra do banco (exceptions próprias, `CHECK`s) são tratados na
  tela com mensagem em português; erro inesperado de conexão aparece como
  falha ao conectar — confira caminho do `.fdb`, senha e se o serviço do
  Firebird está rodando.

## Backup e atualização de um banco existente

O `database.sql` é script de **criação**, não de migração: rodar de novo
num banco existente não atualiza estrutura nem deve ser o caminho para
"recomeçar". Apagar o `.fdb` apaga todos os dados de forma irreversível,
então isso nunca é o procedimento padrão.

Backup com a ferramenta oficial do Firebird (`gbak`), sem parar o banco:

```bash
read -r -s -p 'Senha do SYSDBA: ' ISC_PASSWORD; echo
export ISC_USER=SYSDBA ISC_PASSWORD
gbak -b localhost:/caminho/banco.fdb backup-AAAA-MM-DD.fbk
unset ISC_PASSWORD
```

Restauração (sempre para um arquivo **novo**, conferindo antes de trocar
o banco em uso):

```bash
read -r -s -p 'Senha do SYSDBA: ' ISC_PASSWORD; echo
export ISC_USER=SYSDBA ISC_PASSWORD
gbak -c backup-AAAA-MM-DD.fbk localhost:/caminho/banco-restaurado.fdb
unset ISC_PASSWORD
```

Para atualizar a estrutura de um banco que já tem dados:

1. Faça backup com `gbak` e guarde o `.fbk` fora da pasta do sistema.
2. Aplique só as alterações novas (um `ALTER TABLE`, uma procedure
   recriada com `CREATE OR ALTER`, um `CHECK` novo) num script separado,
   testando antes numa cópia restaurada do backup.
3. Se um `CHECK` novo recusar dados antigos, corrija os dados primeiro —
   não force a alteração apagando registros.
4. Só depois de conferir na cópia, aplique no banco em uso, de
   preferência com ninguém usando o sistema.

## Testes

Suíte de integração em `tests/integracao.php` (13 casos), rodada no CI
contra um **Firebird 3 real**: o workflow instala o servidor, cria o
banco de teste pelo `database.sql`, roda os testes (funcional,
login de exemplo, precisão monetária, transação/rollback e
concorrência com dois processos disputando o mesmo registro) e faz
backup com `gbak` restaurando num arquivo novo e comparando as
contagens. Também confere a sintaxe PHP (`php -l`) em PHP 8.2 e 8.3.

Reprodutibilidade do CI: runner pinado em `ubuntu-26.04` (o
`ubuntu-latest` troca de release sozinho e mudaria PHP/Firebird do
apt sem decisão), servidor Firebird 3 instalado do apt dessa release
com as versões impressas no log do run, banco descartável criado do
zero pelo `database.sql` a cada execução, fuso `America/Recife` e
espera explícita da porta do servidor antes dos testes. As datas dos
casos são relativas (`CURRENT_DATE`) ou fixas em função pura, sem
depender do dia da execução — a única fronteira é rodar exatamente
na virada da meia-noite.

Para rodar local, com um banco descartável criado pelo `database.sql`:

```bash
TEST_FB_DB=/caminho/controle_validade_teste.fdb TEST_FB_USER=SYSDBA \
TEST_FB_PASS=... php tests/integracao.php
```

Os testes usam dados fictícios com prefixo `TESTE-` e apagam tudo no
fim. Roteiro manual rápido, com os exemplos recém-criados:

1. Entrar com o usuário de exemplo: lote vencido e grupos de 7/30 dias.
2. Conferir a ordem por vencimento e os saldos dos lotes.
3. Tentar dar saída maior que o saldo de um lote: recusado.
4. Dar baixa com motivo num lote vencido e conferir no histórico.

Há ainda a suíte de segurança de login em `tests/seguranca.php`
(19 casos, sem banco): limite de tentativas por conta + IP,
credencial de demonstração só em localhost e senha de banco
padrão recusada fora de localhost e página genérica de erro interno sem vazar detalhe. Ela roda no CI em PHP 8.2 e
8.3 (`php tests/seguranca.php` para rodar local). Somando as
suítes, o projeto tem 32 casos de teste.

## Licença e autoria

Feito por Lucas França como projeto de estudo/portfólio. Licença MIT —
veja o arquivo [LICENSE](LICENSE).
