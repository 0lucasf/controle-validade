<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$produtos = $pdo->query(
    "SELECT p.*,
            (SELECT COUNT(*) FROM lotes l WHERE l.produto_id = p.id AND l.quantidade > 0) AS lotes_ativos,
            (SELECT COALESCE(SUM(l.quantidade), 0) FROM lotes l WHERE l.produto_id = p.id) AS saldo_total
       FROM produtos p
      ORDER BY p.ativo DESC, p.nome"
)->fetchAll();
?>
<h1>Produtos</h1>
<p><a class="botao" href="produto_form.php">Novo produto</a></p>

<?php if (!$produtos): ?>
  <p class="vazio">Nenhum produto cadastrado ainda.</p>
<?php else: ?>
<table>
  <thead>
    <tr><th>Produto</th><th>Código</th><th>Unidade</th><th class="num">Lotes com saldo</th><th class="num">Saldo total</th><th></th></tr>
  </thead>
  <tbody>
  <?php foreach ($produtos as $produto): ?>
    <tr class="<?= (int) $produto['ATIVO'] === 1 ? '' : 'inativo' ?>">
      <td><?= e($produto['NOME']) ?><?= (int) $produto['ATIVO'] === 1 ? '' : ' (inativo)' ?></td>
      <td><?= e($produto['CODIGO'] ?? '-') ?></td>
      <td><?= e($produto['UNIDADE']) ?></td>
      <td class="num"><?= (int) $produto['LOTES_ATIVOS'] ?></td>
      <td class="num"><?= (int) $produto['SALDO_TOTAL'] ?></td>
      <td class="acoes"><a href="produto_form.php?id=<?= (int) $produto['ID'] ?>">Editar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
