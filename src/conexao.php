<?php

require_once __DIR__ . '/seguranca.php';

function conectar(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = require __DIR__ . '/../config.php';
    exigirSenhaBancoSegura((string) ($config['senha'] ?? ''));
    $dsn = 'firebird:dbname=' . $config['host'] . ':' . $config['banco'] . ';charset=UTF8';

    $pdo = new PDO($dsn, $config['usuario'], $config['senha']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Colunas do Firebird voltam em maiúsculas; deixo assim mesmo e uso
    // os nomes em maiúsculo nas telas, para não esconder o que o banco faz.
    return $pdo;
}
