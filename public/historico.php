<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$movimentacoes = $pdo->query(
    'SELECT FIRST 100 m.*, p.nome AS produto, l.numero AS lote, u.nome AS usuario
       FROM movimentacoes m
       JOIN lotes l ON l.id = m.lote_id
       JOIN produtos p ON p.id = l.produto_id
       LEFT JOIN usuarios u ON u.id = m.usuario_id
      ORDER BY m.criado_em DESC, m.id DESC'
)->fetchAll();

$rotulosTipo = ['ENTRADA' => 'Entrada', 'SAIDA' => 'Saída', 'BAIXA' => 'Baixa'];
?>
<h1>Histórico de movimentações</h1>
<p class="dica">As 100 movimentações mais recentes de todos os lotes.</p>

<?php if (!$movimentacoes): ?>
  <p class="vazio">Nenhuma movimentação ainda.</p>
<?php else: ?>
<table>
  <thead><tr><th>Quando</th><th>Produto</th><th>Lote</th><th>Tipo</th><th class="num">Qtd.</th><th>Motivo</th><th>Quem</th></tr></thead>
  <tbody>
  <?php foreach ($movimentacoes as $mov): ?>
    <tr>
      <td><?= dataBr($mov['CRIADO_EM']) ?></td>
      <td><?= e($mov['PRODUTO']) ?></td>
      <td><?= e($mov['LOTE']) ?></td>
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
