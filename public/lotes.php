<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$filtro = campo($_GET, 'situacao');
$busca  = campo($_GET, 'busca');

$sql = 'SELECT * FROM vw_lotes WHERE 1 = 1';
$params = [];

if ($filtro === 'vencidos') {
    $sql .= ' AND quantidade > 0 AND dias_para_vencer < 0';
} elseif ($filtro === 'vencendo') {
    $sql .= ' AND quantidade > 0 AND dias_para_vencer BETWEEN 0 AND 30';
} elseif ($filtro === 'zerados') {
    $sql .= ' AND quantidade = 0';
} elseif ($filtro !== 'todos') {
    $sql .= ' AND quantidade > 0';
    $filtro = 'ativos';
}

if ($busca !== '') {
    // O % da busca é texto, não curinga: escapa antes de montar o LIKE.
    $termo = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $busca) . '%';
    // CAST no termo: sem ele o Firebird infere o tamanho do parâmetro
    // pela menor coluna (numero, VARCHAR(30)) e busca mais longa que
    // isso estoura com erro de truncamento em vez de só não achar nada.
    $sql .= " AND (UPPER(produto) LIKE UPPER(CAST(? AS VARCHAR(500))) ESCAPE '\\'"
        . " OR UPPER(numero) LIKE UPPER(CAST(? AS VARCHAR(500))) ESCAPE '\\')";
    $params[] = $termo;
    $params[] = $termo;
}

$sql .= ' ORDER BY dias_para_vencer, produto';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$lotes = $stmt->fetchAll();
?>
<h1>Lotes</h1>

<form method="get" class="filtros">
  <label>Situação
    <select name="situacao">
      <option value="ativos"   <?= $filtro === 'ativos' ? 'selected' : '' ?>>Com saldo</option>
      <option value="vencidos" <?= $filtro === 'vencidos' ? 'selected' : '' ?>>Vencidos</option>
      <option value="vencendo" <?= $filtro === 'vencendo' ? 'selected' : '' ?>>Vencendo em 30 dias</option>
      <option value="zerados"  <?= $filtro === 'zerados' ? 'selected' : '' ?>>Zerados</option>
      <option value="todos"    <?= $filtro === 'todos' ? 'selected' : '' ?>>Todos</option>
    </select>
  </label>
  <label>Buscar produto ou lote
    <input type="search" name="busca" value="<?= e($busca) ?>">
  </label>
  <button type="submit" class="botao secundario">Filtrar</button>
  <a class="botao" href="entrada.php">Nova entrada</a>
</form>

<?php if (!$lotes): ?>
  <p class="vazio">Nenhum lote encontrado com esse filtro.</p>
<?php else: ?>
<table>
  <thead>
    <tr><th>Produto</th><th>Lote</th><th>Entrada</th><th>Validade</th><th>Situação</th><th class="num">Qtd.</th><th class="num">Custo un.</th><th></th></tr>
  </thead>
  <tbody>
  <?php foreach ($lotes as $lote): [$classe, $rotulo] = situacaoLote((int) $lote['DIAS_PARA_VENCER']); ?>
    <tr>
      <td><?= e($lote['PRODUTO']) ?></td>
      <td><?= e($lote['NUMERO']) ?></td>
      <td><?= dataBr($lote['ENTRADA_EM']) ?></td>
      <td><?= dataBr($lote['VALIDADE']) ?></td>
      <td><span class="selo <?= $classe ?>"><?= e($rotulo) ?></span></td>
      <td class="num"><?= (int) $lote['QUANTIDADE'] ?> <?= e($lote['UNIDADE']) ?></td>
      <td class="num"><?= dinheiro((float) $lote['CUSTO']) ?></td>
      <td class="acoes"><a href="movimentar.php?id=<?= (int) $lote['ID'] ?>">Movimentar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
