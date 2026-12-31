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

    $espera = loginBloqueadoSegundos($email);
    if ($espera > 0) {
        http_response_code(429);
        header('Retry-After: ' . $espera);
        $erro = 'Muitas tentativas de login. Aguarde ' . (int) ceil($espera / 60)
            . ' minuto(s) e tente de novo.';
    } elseif (credencialDemoBloqueada($email, $senha)) {
        $erro = 'Esta é a credencial de demonstração e ela só funciona '
            . 'em localhost. Troque a senha no banco para publicar.';
    } else {
        $stmt = conectar()->prepare('SELECT id, nome, senha_hash FROM usuarios WHERE email = ?');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        $hash = $usuario ? $usuario['SENHA_HASH'] : HASH_DUMMY_LOGIN;
        if ($usuario && password_verify($senha, $hash)) {
            registrarSucessoLogin($email);
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int) $usuario['ID'];
            $_SESSION['usuario_nome'] = $usuario['NOME'];
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            header('Location: index.php');
            exit;
        }
        registrarFalhaLogin($email);
        $erro = 'E-mail ou senha não conferem.';
    }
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
