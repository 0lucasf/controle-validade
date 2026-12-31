<?php

require_once __DIR__ . '/seguranca.php';

function iniciarSessao(): void
{
    enviarHeadersSeguranca();
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => requisicaoHttps(),
    ]);
    session_start();
}

function exigirLogin(): void
{
    iniciarSessao();
    if (empty($_SESSION['usuario_id'])) {
        header('Location: login.php');
        exit;
    }
}

function e(?string $texto): string
{
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

function dinheiro(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

function dataBr(?string $data): string
{
    if (!$data) {
        return '-';
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d', substr($data, 0, 10));
    return $d ? $d->format('d/m/Y') : $data;
}

/**
 * Lê um valor em dinheiro do formulário: aceita "49,90", "49.90" e
 * "1.234,56". Com vírgula, o ponto é milhar; sem vírgula, o ponto é
 * decimal. Mais de duas casas decimais é recusado (retorna null).
 */
function lerValor(string $texto): ?float
{
    $texto = trim(str_replace('R$', '', $texto));
    if ($texto === '' || !preg_match('/^-?\d{1,3}(\.\d{3})*(,\d{1,2})?$|^-?\d+(,\d{1,2})?$|^-?\d+\.\d{1,2}$/', $texto)) {
        return null;
    }
    if (str_contains($texto, ',')) {
        $texto = str_replace(['.', ','], ['', '.'], $texto);
    }
    return round((float) $texto, 2);
}

/** Inteiro positivo do formulário; qualquer outra coisa vira null. */
function lerQuantidade(string $texto): ?int
{
    $texto = trim($texto);
    if (!preg_match('/^\d+$/', $texto)) {
        return null;
    }
    $n = (int) $texto;
    return $n > 0 ? $n : null;
}

/** Campo de texto do POST, sem quebrar se mandarem array. */
function campo(array $fonte, string $nome): string
{
    $valor = $fonte[$nome] ?? '';
    return is_string($valor) ? trim($valor) : '';
}

function tokenCsrf(): string
{
    iniciarSessao();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function campoCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . tokenCsrf() . '">';
}

function conferirCsrf(): void
{
    iniciarSessao();
    $enviado = $_POST['csrf'] ?? '';
    if (!is_string($enviado) || !hash_equals($_SESSION['csrf'] ?? '', $enviado)) {
        http_response_code(419);
        exit('Sessão expirada. Volte e tente de novo.');
    }
}

/** Token de uso único para o clique duplo não cadastrar duas vezes. */
function tokenUnico(): string
{
    iniciarSessao();
    $token = bin2hex(random_bytes(8));
    $_SESSION['tokens_unicos'][$token] = true;
    return $token;
}

function conferirTokenUnico(): bool
{
    iniciarSessao();
    $token = $_POST['token_unico'] ?? '';
    if (!is_string($token) || empty($_SESSION['tokens_unicos'][$token])) {
        return false;
    }
    unset($_SESSION['tokens_unicos'][$token]);
    return true;
}

function aviso(string $mensagem): void
{
    iniciarSessao();
    $_SESSION['aviso'] = $mensagem;
}

function mostrarAviso(): void
{
    iniciarSessao();
    if (!empty($_SESSION['aviso'])) {
        echo '<p class="aviso">' . e($_SESSION['aviso']) . '</p>';
        unset($_SESSION['aviso']);
    }
}

/** Rótulo da situação do lote a partir dos dias que faltam. */
function situacaoLote(int $dias): array
{
    if ($dias < 0) {
        return ['vencido', 'Vencido há ' . abs($dias) . ' dia(s)'];
    }
    if ($dias === 0) {
        return ['critico', 'Vence hoje'];
    }
    if ($dias <= 7) {
        return ['critico', 'Vence em ' . $dias . ' dia(s)'];
    }
    if ($dias <= 30) {
        return ['atencao', 'Vence em ' . $dias . ' dia(s)'];
    }
    return ['ok', 'Vence em ' . $dias . ' dia(s)'];
}

/** Conta caracteres (não bytes) sem depender da extensão mbstring. */
function tamanho(string $texto): int
{
    return preg_match_all('/./us', $texto);
}

/**
 * Roda um bloco de gravação numa transação e confirma no fim.
 * O PDO do Firebird abre a transação sozinho na primeira consulta,
 * então beginTransaction() puro dá erro ("already an active
 * transaction"); aqui eu só abro se ainda não houver uma aberta.
 */
function transacao(PDO $pdo, callable $bloco): void
{
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
    }
    try {
        $bloco();
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
}
