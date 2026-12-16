<?php
require_once __DIR__ . '/../src/conexao.php';
require_once __DIR__ . '/../src/funcoes.php';
iniciarSessao();

if (!empty($_SESSION['usuario_id'])) {
    header('Location: index.php');
    exit;
}

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $email = campo($_POST, 'email');
    $senha = campo($_POST, 'senha');

    $stmt = conectar()->prepare('SELECT id, nome, senha_hash FROM usuarios WHERE email = ?');
    $stmt->execute([$email]);
    $usuario = $stmt->fetch();

    if ($usuario && password_verify($senha, $usuario['SENHA_HASH'])) {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = (int) $usuario['ID'];
        $_SESSION['usuario_nome'] = $usuario['NOME'];
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        header('Location: index.php');
        exit;
    }
    $erro = 'E-mail ou senha não conferem.';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Entrar — Controle de Validade</title>
<link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<main class="caixa-login">
  <h1>Controle de Validade</h1>
  <p class="sub">Lotes e vencimentos do mercadinho, sem depender da memória.</p>
  <?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>
  <form method="post">
    <?= campoCsrf() ?>
    <label>E-mail
      <input type="email" name="email" required autofocus>
    </label>
    <label>Senha
      <input type="password" name="senha" required>
    </label>
    <button type="submit" class="botao">Entrar</button>
  </form>
</main>
</body>
</html>
