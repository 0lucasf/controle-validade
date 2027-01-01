<?php
/**
 * Testes funcionais e de concorrência contra um Firebird 3 real e
 * descartável, criado pelo database.sql.
 *
 * Uso:
 *   TEST_FB_DB=/caminho/controle_validade_teste.fdb \
 *   TEST_FB_USER=SYSDBA TEST_FB_PASS=... php tests/integracao.php
 *
 * Produto fictício TESTE-*; apaga tudo no fim.
 */
require __DIR__ . '/../src/funcoes.php';

function conectarTeste(): PDO
{
    $db = getenv('TEST_FB_DB') ?: '';
    if ($db === '') {
        fwrite(STDERR, "Defina TEST_FB_DB (banco Firebird descartável do database.sql).\n");
        exit(2);
    }
    $host = getenv('TEST_FB_HOST') ?: 'localhost';
    $pdo = new PDO(
        "firebird:dbname=$host:$db;charset=UTF8",
        getenv('TEST_FB_USER') ?: 'SYSDBA',
        getenv('TEST_FB_PASS') ?: ''
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

// Trabalhador: saída disputada entre dois processos, do mesmo jeito
// que public/movimentar.php (trava no lote, confere saldo, grava).
// worker <lote_id> <quantidade> <usuario_id>
if (($argv[1] ?? '') === 'worker') {
    $pdo = conectarTeste();
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, false);
    try {
        [$loteId, $quantidade, $usuarioId] = [(int) $argv[2], (int) $argv[3], (int) $argv[4]];
        $gravou = false;
        transacao($pdo, function () use ($pdo, $loteId, $quantidade, $usuarioId, &$gravou) {
            $stmt = $pdo->prepare('SELECT quantidade FROM lotes WHERE id = ? WITH LOCK');
            $stmt->execute([$loteId]);
            $saldo = (int) $stmt->fetchColumn();
            if ($quantidade <= $saldo) {
                $pdo->prepare(
                    "INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
                     VALUES (?, 'SAIDA', ?, 'TESTE simultânea', ?)"
                )->execute([$loteId, $quantidade, $usuarioId]);
                $gravou = true;
            }
        });
        echo $gravou ? "OK\n" : "ERRO: saldo insuficiente\n";
    } catch (Throwable $e) {
        echo 'ERRO: ' . $e->getMessage() . "\n";
    }
    exit(0);
}

$falhas = 0;
$total = 0;
function caso(string $nome, bool $ok): void
{
    global $falhas, $total;
    $total++;
    if (!$ok) {
        $falhas++;
    }
    echo ($ok ? 'ok   ' : 'FALHA') . " - $nome\n";
}

// --- Leitura de valor e situação do lote ------------------------------
caso('valor "1.234,56" lê 1234.56', lerValor('1.234,56') === 1234.56);
caso('valor malformado "1.2.3,45" é recusado', lerValor('1.2.3,45') === null);
caso('valor malformado "12.34,56" é recusado', lerValor('12.34,56') === null);
caso('situação: vencido, vence hoje, crítico, atenção e ok',
    situacaoLote(-1)[0] === 'vencido' && situacaoLote(0)[0] === 'critico'
    && situacaoLote(7)[0] === 'critico' && situacaoLote(30)[0] === 'atencao'
    && situacaoLote(31)[0] === 'ok');

$pdo = conectarTeste();
$produtoId = null;
$loteId = null;

try {
    caso('usuário de exemplo entra com a senha documentada', (function () use ($pdo) {
        $hash = $pdo->query(
            "SELECT senha_hash FROM usuarios WHERE email = 'dono@exemplo.com'"
        )->fetchColumn();
        return $hash && password_verify('validade123', $hash)
            && !password_verify('errada', $hash);
    })());
    $usuarioId = (int) $pdo->query(
        "SELECT id FROM usuarios WHERE email = 'dono@exemplo.com'"
    )->fetchColumn();
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    $stmt = $pdo->prepare(
        "INSERT INTO produtos (nome, codigo, unidade)
         VALUES ('TESTE-Produto', 'TESTE001', 'un') RETURNING id"
    );
    $stmt->execute();
    $produtoId = (int) $stmt->fetchColumn();

    // Lote vencendo em 5 dias, custo R$ 4,35, entrada de 10.
    $stmt = $pdo->prepare(
        'INSERT INTO lotes (produto_id, numero, validade, custo)
         VALUES (?, ?, CURRENT_DATE + 5, 4.35) RETURNING id'
    );
    $stmt->execute([$produtoId, 'TESTE-L1']);
    $loteId = (int) $stmt->fetchColumn();
    $pdo->prepare(
        "INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
         VALUES (?, 'ENTRADA', 10, 'TESTE entrada', ?)"
    )->execute([$loteId, $usuarioId]);
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    $saldo = function () use ($loteId): int {
        $db = conectarTeste();
        $valor = (int) $db->query(
            "SELECT quantidade FROM lotes WHERE id = $loteId"
        )->fetchColumn();
        if ($db->inTransaction()) {
            $db->commit();
        }
        return $valor;
    };
    caso('trigger soma a entrada no saldo do lote', $saldo() === 10);

    $stmt = $pdo->prepare('SELECT * FROM vw_lotes WHERE id = ?');
    $stmt->execute([$loteId]);
    $view = $stmt->fetch();
    caso('view vw_lotes traz dias para vencer e custo exato',
        (int) $view['DIAS_PARA_VENCER'] === 5
        && number_format((float) $view['CUSTO'], 2, '.', '') === '4.35');
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }

    caso('trigger recusa saída maior que o saldo, mesmo direto na tabela',
        (function () use ($pdo, $loteId, $usuarioId, $saldo) {
            try {
                $pdo->prepare(
                    "INSERT INTO movimentacoes (lote_id, tipo, quantidade, usuario_id)
                     VALUES (?, 'SAIDA', 11, ?)"
                )->execute([$loteId, $usuarioId]);
                return false;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return (str_contains($e->getMessage(), 'EX_SALDO')
                    || str_contains($e->getMessage(), 'saldo'))
                    && $saldo() === 10;
            }
        })());

    $pdo->prepare(
        "INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
         VALUES (?, 'BAIXA', 3, 'TESTE avaria', ?)"
    )->execute([$loteId, $usuarioId]);
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
    caso('baixa com motivo subtrai do saldo', $saldo() === 7);

    // Rollback: transação desfeita não mexe no saldo nem no histórico.
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, false);
    $pdo->beginTransaction();
    $pdo->prepare(
        "INSERT INTO movimentacoes (lote_id, tipo, quantidade, usuario_id)
         VALUES (?, 'SAIDA', 2, ?)"
    )->execute([$loteId, $usuarioId]);
    $pdo->rollBack();
    $pdo->setAttribute(PDO::ATTR_AUTOCOMMIT, true);
    caso('transação desfeita não altera saldo (rollback)', $saldo() === 7);

    caso('CHECK do banco recusa movimentação de quantidade zero',
        (function () use ($pdo, $loteId, $usuarioId) {
            try {
                $pdo->prepare(
                    "INSERT INTO movimentacoes (lote_id, tipo, quantidade, usuario_id)
                     VALUES (?, 'SAIDA', 0, ?)"
                )->execute([$loteId, $usuarioId]);
                return false;
            } catch (PDOException) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return true;
            }
        })());

    // --- Busca longa não estoura o LIKE (CAST no termo) ---------------
    caso('busca com 100 caracteres não estoura o LIKE do Firebird',
        (function () use ($pdo) {
            $termo = '%' . str_repeat('x', 100) . '%';
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM vw_lotes"
                . " WHERE UPPER(produto) LIKE UPPER(CAST(? AS VARCHAR(500))) ESCAPE '\\'"
                . " OR UPPER(numero) LIKE UPPER(CAST(? AS VARCHAR(500))) ESCAPE '\\'"
            );
            $stmt->execute([$termo, $termo]);
            return (int) $stmt->fetchColumn() === 0;
        })());

    // --- Concorrência: duas saídas de 5 disputando saldo 7 ------------
    $processos = [];
    for ($i = 0; $i < 2; $i++) {
        $proc = proc_open(
            [PHP_BINARY, __FILE__, 'worker', (string) $loteId, '5', (string) $usuarioId],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $processos[] = [$proc, $pipes];
    }
    $saidas = [];
    foreach ($processos as [$proc, $pipes]) {
        $saidas[] = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
    }
    if (count(array_filter($saidas, fn ($s) => $s === 'OK')) !== 1) {
        echo '  trabalhadores: ' . implode(' | ', $saidas) . "\n";
    }
    caso('duas saídas simultâneas de 5 com saldo 7: só uma passa, saldo fica 2',
        count(array_filter($saidas, fn ($s) => $s === 'OK')) === 1
        && $saldo() === 2);
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($loteId !== null) {
        // Apagar movimentação não devolve saldo (trigger é só no INSERT),
        // mas aqui o lote inteiro vai embora em seguida.
        $pdo->prepare('DELETE FROM movimentacoes WHERE lote_id = ?')->execute([$loteId]);
        $pdo->prepare('DELETE FROM lotes WHERE id = ?')->execute([$loteId]);
    }
    if ($produtoId !== null) {
        $pdo->prepare('DELETE FROM produtos WHERE id = ?')->execute([$produtoId]);
    }
    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
}

echo "\n$total casos, $falhas falha(s)\n";
exit($falhas === 0 ? 0 : 1);
