<?php
require __DIR__ . '/_cabecalho.php';
$pdo = conectar();

$id = isset($_GET['id']) && is_string($_GET['id']) ? (int) $_GET['id'] : 0;
$produto = null;
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM produtos WHERE id = ?');
    $stmt->execute([$id]);
    $produto = $stmt->fetch() ?: null;
    if (!$produto) {
        http_response_code(404);
        exit('Produto não encontrado.');
    }
}

$erro = '';
$valores = [
    'nome'    => $produto['NOME'] ?? '',
    'codigo'  => $produto['CODIGO'] ?? '',
    'unidade' => $produto['UNIDADE'] ?? 'un',
    'ativo'   => $produto ? (int) $produto['ATIVO'] : 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $valores['nome']    = campo($_POST, 'nome');
    $valores['codigo']  = campo($_POST, 'codigo');
    $valores['unidade'] = campo($_POST, 'unidade') ?: 'un';
    $valores['ativo']   = isset($_POST['ativo']) ? 1 : 0;

    if ($valores['nome'] === '') {
        $erro = 'Informe o nome do produto.';
    } elseif (tamanho($valores['nome']) > 100 || tamanho($valores['codigo']) > 30 || tamanho($valores['unidade']) > 10) {
        $erro = 'Algum campo passou do tamanho permitido (nome até 100, código até 30, unidade até 10 caracteres).';
    } elseif (!$produto && !conferirTokenUnico()) {
        $erro = 'Esse cadastro já foi enviado. Veja a lista de produtos.';
    } else {
        transacao($pdo, function () use ($pdo, $produto, $valores, $id) {
            if ($produto) {
                $stmt = $pdo->prepare('UPDATE produtos SET nome = ?, codigo = ?, unidade = ?, ativo = ? WHERE id = ?');
                $stmt->execute([$valores['nome'], $valores['codigo'] ?: null, $valores['unidade'], $valores['ativo'], $id]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO produtos (nome, codigo, unidade, ativo) VALUES (?, ?, ?, ?)');
                $stmt->execute([$valores['nome'], $valores['codigo'] ?: null, $valores['unidade'], $valores['ativo']]);
            }
        });
        aviso($produto ? 'Produto atualizado.' : 'Produto cadastrado. Agora registre a entrada do primeiro lote.');
        header('Location: produtos.php');
        exit;
    }
}
?>
<h1><?= $produto ? 'Editar produto' : 'Novo produto' ?></h1>
<?php if ($erro): ?><p class="erro"><?= e($erro) ?></p><?php endif; ?>

<form method="post" class="formulario">
  <?= campoCsrf() ?>
  <?php if (!$produto): ?><input type="hidden" name="token_unico" value="<?= tokenUnico() ?>"><?php endif; ?>
  <label>Nome do produto
    <input type="text" name="nome" maxlength="100" required value="<?= e($valores['nome']) ?>">
  </label>
  <label>Código de barras (opcional)
    <input type="text" name="codigo" maxlength="30" value="<?= e($valores['codigo']) ?>">
  </label>
  <label>Unidade (un, pct, kg, cx...)
    <input type="text" name="unidade" maxlength="10" value="<?= e($valores['unidade']) ?>">
  </label>
  <label class="marcador">
    <input type="checkbox" name="ativo" value="1" <?= $valores['ativo'] ? 'checked' : '' ?>>
    Produto ativo (aparece na tela de entrada)
  </label>
  <div class="botoes">
    <button type="submit" class="botao">Salvar</button>
    <a href="produtos.php">Cancelar</a>
  </div>
</form>

<?php require __DIR__ . '/_rodape.php'; ?>
