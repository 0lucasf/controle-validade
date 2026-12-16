<?php
require_once __DIR__ . '/../src/funcoes.php';
iniciarSessao();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $_SESSION = [];
    session_destroy();
}
header('Location: login.php');
