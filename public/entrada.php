<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$produtos = $pdo->query('SELECT id, nome, unidade FROM produtos WHERE ativo = 1 ORDER BY nome')->fetchAll();

$erro = '';
$valores = ['produto_id' => '', 'numero' => '', 'validade' => '', 'quantidade' => '', 'custo' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    foreach (array_keys($valores) as $campoNome) {
        $valores[$campoNome] = campo($_POST, $campoNome);
    }

    $produtoId  = (int) $valores['produto_id'];
    $quantidade = lerQuantidade($valores['quantidade']);
    $custo      = lerValor($valores['custo']);
    $validade   = DateTimeImmutable::createFromFormat('Y-m-d', $valores['validade']);

    $stmt = $pdo->prepare('SELECT id FROM produtos WHERE id = ? AND ativo = 1');
    $stmt->execute([$produtoId]);

    if (!$stmt->fetch()) {
        $erro = 'Escolha um produto ativo.';
    } elseif ($valores['numero'] === '' || tamanho($valores['numero']) > 30) {
        $erro = 'Informe o número do lote (até 30 caracteres).';
    } elseif (!$validade || $validade->format('Y-m-d') !== $valores['validade']) {
        $erro = 'Informe uma data de validade válida.';
    } elseif ($quantidade === null) {
        $erro = 'A quantidade precisa ser um número inteiro maior que zero.';
    } elseif ($custo === null || $custo < 0) {
        $erro = 'Informe o custo por unidade, por exemplo 4,35.';
    } elseif (!conferirTokenUnico()) {
        $erro = 'Essa entrada já foi registrada. Veja a lista de lotes.';
    } else {
        // Lote e movimentação de entrada na mesma transação: o saldo
        // quem soma é a trigger do banco.
        transacao($pdo, function () use ($pdo, $produtoId, $valores, $custo, $quantidade) {
            $stmt = $pdo->prepare(
                'INSERT INTO lotes (produto_id, numero, validade, custo) VALUES (?, ?, ?, ?) RETURNING id'
            );
            $stmt->execute([$produtoId, $valores['numero'], $valores['validade'], $custo]);
            $loteId = (int) $stmt->fetchColumn();

            $stmt = $pdo->prepare(
                "INSERT INTO movimentacoes (lote_id, tipo, quantidade, motivo, usuario_id)
                 VALUES (?, 'ENTRADA', ?, 'Entrada de mercadoria', ?)"
            );
            $stmt->execute([$loteId, $quantidade, $_SESSION['usuario_id']]);
        });

        if ($validade < new DateTimeImmutable('today')) {
            aviso('Entrada registrada, mas atenção: esse lote já entrou vencido.');
        } else {
            aviso('Entrada registrada.');
        }
        header('Location: lotes.php');
        exit;
    }
}
?>
<h1>Nova entrada de lote</h1>
<?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>

<?php if (!$produtos): ?>
  <p class="vazio">Nenhum produto ativo. <a href="produto_form.php">Cadastre um produto</a> antes da entrada.</p>
<?php else: ?>
<form method="post" class="formulario">
  <?= campoCsrf() ?>
  <input type="hidden" name="token_unico" value="<?= tokenUnico() ?>">
  <label>Produto
    <select name="produto_id" required>
      <option value="">Escolha...</option>
      <?php foreach ($produtos as $produto): ?>
        <option value="<?= (int) $produto['ID'] ?>" <?= $valores['produto_id'] === (string) $produto['ID'] ? 'selected' : '' ?>>
          <?= e($produto['NOME']) ?> (<?= e($produto['UNIDADE']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Número do lote (vem impresso na embalagem)
    <input type="text" name="numero" maxlength="30" required value="<?= e($valores['numero']) ?>">
  </label>
  <label>Data de validade
    <input type="date" name="validade" required value="<?= e($valores['validade']) ?>">
  </label>
  <label>Quantidade que entrou
    <input type="number" name="quantidade" min="1" step="1" required value="<?= e($valores['quantidade']) ?>">
  </label>
  <label>Custo por unidade (R$)
    <input type="text" name="custo" inputmode="decimal" required value="<?= e($valores['custo']) ?>" placeholder="4,35">
  </label>
  <div class="botoes">
    <button type="submit" class="botao">Registrar entrada</button>
    <a href="lotes.php">Cancelar</a>
  </div>
</form>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
