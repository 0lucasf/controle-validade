<?php
require_once __DIR__ . '/../src/conexao.php';
require_once __DIR__ . '/../src/funcoes.php';
exigirLogin();
$pagina = basename($_SERVER['SCRIPT_NAME']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Controle de Validade</title>
<link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="topo">
  <div class="marca">Controle de Validade</div>
  <nav>
    <a href="index.php" class="<?= $pagina === 'index.php' ? 'ativo' : '' ?>">Alertas</a>
    <a href="lotes.php" class="<?= $pagina === 'lotes.php' ? 'ativo' : '' ?>">Lotes</a>
    <a href="produtos.php" class="<?= str_starts_with($pagina, 'produto') ? 'ativo' : '' ?>">Produtos</a>
    <a href="entrada.php" class="<?= $pagina === 'entrada.php' ? 'ativo' : '' ?>">Nova entrada</a>
    <a href="historico.php" class="<?= $pagina === 'historico.php' ? 'ativo' : '' ?>">Histórico</a>
    <form method="post" action="sair.php" class="sair">
      <?= campoCsrf() ?>
      <button type="submit">Sair</button>
    </form>
  </nav>
</header>
<main>
<?php mostrarAviso(); ?>
