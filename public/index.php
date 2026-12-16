<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

// Resumo: quantos lotes e quanto dinheiro está em cada faixa de risco.
$resumo = $pdo->query(
    "SELECT
        SUM(CASE WHEN dias_para_vencer < 0 THEN 1 ELSE 0 END) AS vencidos,
        SUM(CASE WHEN dias_para_vencer BETWEEN 0 AND 7 THEN 1 ELSE 0 END) AS criticos,
        SUM(CASE WHEN dias_para_vencer BETWEEN 8 AND 30 THEN 1 ELSE 0 END) AS atencao,
        COALESCE(SUM(CASE WHEN dias_para_vencer <= 30 THEN quantidade * custo ELSE 0 END), 0) AS valor_em_risco
     FROM vw_lotes WHERE quantidade > 0"
)->fetch();

$alertas = $pdo->query(
    'SELECT * FROM vw_lotes
      WHERE quantidade > 0 AND dias_para_vencer <= 30
      ORDER BY dias_para_vencer, produto'
)->fetchAll();
?>
<h1>Alertas de validade</h1>

<section class="cartoes">
  <div class="cartao vermelho">
    <span class="numero"><?= (int) ($resumo['VENCIDOS'] ?? 0) ?></span>
    <span>lote(s) vencido(s)</span>
  </div>
  <div class="cartao laranja">
    <span class="numero"><?= (int) ($resumo['CRITICOS'] ?? 0) ?></span>
    <span>vencendo em até 7 dias</span>
  </div>
  <div class="cartao amarelo">
    <span class="numero"><?= (int) ($resumo['ATENCAO'] ?? 0) ?></span>
    <span>vencendo em até 30 dias</span>
  </div>
  <div class="cartao">
    <span class="numero"><?= dinheiro((float) $resumo['VALOR_EM_RISCO']) ?></span>
    <span>em mercadoria vencida ou vencendo</span>
  </div>
</section>

<?php if (!$alertas): ?>
  <p class="vazio">Nenhum lote vencido ou vencendo nos próximos 30 dias. 
     <a href="entrada.php">Registrar uma entrada</a> ou ver <a href="lotes.php">todos os lotes</a>.</p>
<?php else: ?>
<table>
  <thead>
    <tr><th>Produto</th><th>Lote</th><th>Validade</th><th>Situação</th><th class="num">Qtd.</th><th class="num">Valor</th><th></th></tr>
  </thead>
  <tbody>
  <?php foreach ($alertas as $lote): [$classe, $rotulo] = situacaoLote((int) $lote['DIAS_PARA_VENCER']); ?>
    <tr>
      <td><?= e($lote['PRODUTO']) ?></td>
      <td><?= e($lote['NUMERO']) ?></td>
      <td><?= dataBr($lote['VALIDADE']) ?></td>
      <td><span class="selo <?= $classe ?>"><?= e($rotulo) ?></span></td>
      <td class="num"><?= (int) $lote['QUANTIDADE'] ?> <?= e($lote['UNIDADE']) ?></td>
      <td class="num"><?= dinheiro((int) $lote['QUANTIDADE'] * (float) $lote['CUSTO']) ?></td>
      <td class="acoes"><a href="movimentar.php?id=<?= (int) $lote['ID'] ?>">Movimentar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="dica">A ordem é a de vencimento: o que vence primeiro deve sair primeiro da prateleira.</p>
<?php endif; ?>

<?php require __DIR__ . '/_rodape.php'; ?>
