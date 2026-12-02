<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

$error = '';
$ip = client_ip();
$lockout = login_lockout_remaining($ip);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($lockout > 0) {
        $error = 'Muitas tentativas incorretas. Tente novamente em ' . ceil($lockout / 60) . ' min.';
    } elseif (!csrf_verify()) {
        $error = 'Sessão expirada, tente novamente.';
    } else {
        $user = trim($_POST['user'] ?? '');
        $pass = $_POST['pass'] ?? '';
        if ($user === ADMIN_USER && password_verify($pass, ADMIN_PASS_HASH)) {
            reset_login_attempts($ip);
            session_regenerate_id(true); // evita fixação de sessão
            $_SESSION['admin_logged_in'] = true;
            header('Location: admin.php');
            exit;
        }
        register_failed_login($ip);
        $lockout = login_lockout_remaining($ip);
        $error = $lockout > 0
            ? 'Muitas tentativas incorretas. Tente novamente em ' . ceil($lockout / 60) . ' min.'
            : 'Usuário ou senha incorretos.';
    }
}

if (empty($error) && $lockout > 0) {
    $error = 'Muitas tentativas incorretas. Tente novamente em ' . ceil($lockout / 60) . ' min.';
}

if (!empty($_SESSION['admin_logged_in'])) {
    header('Location: admin.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Entrar — Missão Maranhão</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="admin-body login-body">
    <div class="login-card">
        <div class="login-brand">🎬 Missão Maranhão</div>
        <h1>Área administrativa</h1>
        <p class="login-hint">Entre para editar os dados do painel.</p>
        <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
        <?php if ($lockout <= 0): ?>
        <form method="post">
            <?= csrf_field() ?>
            <label>Usuário
                <input type="text" name="user" required autofocus>
            </label>
            <label>Senha
                <input type="password" name="pass" required>
            </label>
            <button type="submit" class="btn-primary">Entrar</button>
        </form>
        <?php endif; ?>
        <a class="back-link" href="index.php">← Voltar para o painel</a>
    </div>
</body>
</html>
