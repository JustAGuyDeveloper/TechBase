<?php
require_once __DIR__ . '/config.php';
if (isLoggedIn()) redirect(isAdmin() ? BASE_URL . '/admin/index.php' : BASE_URL . '/index.php');

$error = '';
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $login = trim($_POST['login'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if ($login === '' || $pass === '') {
        $error = 'Введите логин и пароль.';
    } else {
        // Вход по имени пользователя ИЛИ по e-mail
        $st = $pdo->prepare('SELECT * FROM users WHERE username=? OR email=? LIMIT 1');
        $st->execute([$login, $login]);
        $user = $st->fetch();

        if ($user && password_verify($pass, $user['password_hash'])) {
            session_regenerate_id(true); // защита от фиксации сессии
            $_SESSION['user_id']  = (int)$user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role']     = $user['role'];
            setFlash('success', 'Добро пожаловать, ' . $user['username'] . '!');
            // Разграничение: админ → админ-панель, пользователь → личный кабинет
            redirect($user['role'] === 'admin' ? BASE_URL . '/admin/index.php' : BASE_URL . '/index.php');
        }
        $error = 'Неверный логин или пароль.';
    }
}

$pageTitle = 'Вход';
require __DIR__ . '/header.php';
?>
<div class="auth-card card">
    <div class="card-body p-4">
        <h1 class="h4 mb-3 text-center">Вход в систему</h1>
        <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="needs-validation" novalidate>
            <?= csrfField() ?>
            <div class="mb-3">
                <label class="form-label">Имя пользователя или e-mail</label>
                <input name="login" class="form-control" value="<?= e($login) ?>" required autofocus>
                <div class="invalid-feedback">Заполните поле</div>
            </div>
            <div class="mb-3">
                <label class="form-label">Пароль</label>
                <input type="password" name="password" class="form-control" required>
                <div class="invalid-feedback">Введите пароль</div>
            </div>
            <button class="btn btn-primary w-100">Войти</button>
        </form>
        <p class="text-center mt-3 mb-1 small">Нет аккаунта? <a href="<?= BASE_URL ?>/register.php">Зарегистрироваться</a></p>
        <p class="text-center text-muted small mb-0">После установки: <b>admin / admin123</b> · <b>user / user123</b></p>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>