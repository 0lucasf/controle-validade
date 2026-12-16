<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;
$stmt = $pdo->prepare('SELECT * FROM vw_lotes WHERE id = ?');
$stmt->execute([$id]);
$lote = $stmt->fetch();
if (!$lote) {
    http_response_code(404);
    exit('Lote não encontrado.');
}

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $tipo       = campo($_POST, 'tipo');
    $quantidade = lerQuantidade(campo($_POST, 'quantidade'));
    $motivo     = campo($_POST, 'motivo');

    if (!in_array($tipo, ['SAIDA', 'BAIXA'], true)) {
        $erro = 'Escolha saída ou baixa.';
    } elseif ($quantidade === null) {
        $erro = 'A quantidade precisa ser um número inteiro maior que zero.';
    } elseif ($tipo === 'BAIXA' && $motivo === '') {
        $erro = 'Para baixa, informe o motivo (vencido, avaria, quebra...).';
    } elseif (tamanho($motivo) > 255) {
        $erro = 'O motivo pode ter no máximo 255 caracteres.';
    } else {
        // Trava a linha do lote para duas movimentações ao mesmo tempo
        // não passarem as duas pelo mesmo saldo. A trigger do banco
        // confere de novo e recusa se faltar saldo.
        try {
            $saldo = null;
            transacao($pdo, function () use ($pdo, $id, $tipo, $quantidade, $motivo, &$saldo) {
                $stmt = $pdo->prepare('SELECT quantidade FROM lotes WHERE id = ? WITH LOCK');
                $stmt->execute([$id]);
                $saldo = (int) $stmt->fetchColumn();

                if ($quantidade <= $saldo) {
                    $stmt = $pdo->prepare(
                        'INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([$id, $tipo, $quantidade, $motivo ?: null, $_SESSION['usuario_id']]);
                }
            });

            if ($quantidade > $saldo) {
                $erro = "Só há {$saldo} unidade(s) nesse lote. Confira a quantidade.";
            } else {
                aviso($tipo === 'SAIDA' ? 'Saída registrada.' : 'Baixa registrada.');
                header('Location: movimentar.php?id=' . $id);
                exit;
            }
        } catch (Throwable $ex) {
            if (str_contains($ex->getMessage(), 'Saldo insuficiente') || str_contains($ex->getMessage(), 'EX_SALDO')) {
                $erro = 'Quantidade maior que o saldo do lote.';
            } else {
                throw $ex;
            }
        }
    }

    // Recarrega o lote para mostrar o saldo atual junto do erro.
    $stmt = $pdo->prepare('SELECT * FROM vw_lotes WHERE id = ?');
    $stmt->execute([$id]);
    $lote = $stmt->fetch();
}

$stmt = $pdo->prepare(
    'SELECT m.*, u.nome AS usuario
       FROM movimentacoes m
       LEFT JOIN usuarios u ON u.id = m.usuario_id
      WHERE m.lote_id = ?
      ORDER BY m.criado_em DESC, m.id DESC'
);
$stmt->execute([$id]);
$movimentacoes = $stmt->fetchAll();

[$classe, $rotulo] = situacaoLote((int) $lote['DIAS_PARA_VENCER']);
$rotulosTipo = ['ENTRADA' => 'Entrada', 'SAIDA' => 'Saída', 'BAIXA' => 'Baixa'];
?>
<h1><?= e($lote['PRODUTO']) ?> — lote <?= e($lote['NUMERO']) ?></h1>
<p class="resumo-lote">
  Validade <?= dataBr($lote['VALIDADE']) ?>
  <span class="selo <?= $classe ?>"><?= e($rotulo) ?></span>
  · Saldo: <strong><?= (int) $lote['QUANTIDADE'] ?> <?= e($lote['UNIDADE']) ?></strong>
  · Custo: <?= dinheiro((float) $lote['CUSTO']) ?> por unidade
</p>

<?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>

<?php if ((int) $lote['QUANTIDADE'] > 0): ?>
<form method="post" class="formulario">
  <?= campoCsrf() ?>
  <label>O que aconteceu?
    <select name="tipo" required>
      <option value="SAIDA">Saída (venda ou uso)</option>
      <option value="BAIXA">Baixa (vencido, avaria, quebra)</option>
    </select>
  </label>
  <label>Quantidade
    <input type="number" name="quantidade" min="1" step="1" required>
  </label>
  <label>Motivo (obrigatório na baixa)
    <input type="text" name="motivo" maxlength="255" placeholder="Ex.: vencido, retirado da prateleira">
  </label>
  <div class="botoes">
    <button type="submit" class="botao">Registrar</button>
    <a href="lotes.php">Voltar aos lotes</a>
  </div>
</form>
<?php else: ?>
<p class="vazio">Esse lote está zerado. <a href="lotes.php">Voltar aos lotes</a></p>
<?php endif; ?>

<h2>Histórico do lote</h2>
<?php if (!$movimentacoes): ?>
  <p class="vazio">Nenhuma movimentação registrada.</p>
<?php else: ?>
<table>
  <thead><tr><th>Quando</th><th>Tipo</th><th class="num">Qtd.</th><th>Motivo</th><th>Quem</th></tr></thead>
  <tbody>
  <?php foreach ($movimentacoes as $mov): ?>
    <tr>
      <td><?= dataBr($mov['CRIADO_EM']) ?></td>
      <td><?= e($rotulosTipo[$mov['TIPO']] ?? $mov['TIPO']) ?></td>
      <td class="num"><?= (int) $mov['QUANTIDADE'] ?></td>
      <td><?= e($mov['MOTIVO'] ?? '-') ?></td>
      <td><?= e($mov['USUARIO'] ?? '-') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
