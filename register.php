<?php
require_once __DIR__ . '/config.php';
if (isLoggedIn()) redirect(BASE_URL . '/index.php');

$errors = [];
$old = ['username' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $old['username'] = trim($_POST['username'] ?? '');
    $old['email']    = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $pass2 = $_POST['password_confirm'] ?? '';

    // Валидация
    if (!preg_match('/^[A-Za-zА-Яа-яЁё0-9_-]{3,50}$/u', $old['username'])) {
        $errors['username'] = 'Логин: 3–50 символов (буквы, цифры, «_», «-»).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 100) {
        $errors['email'] = 'Укажите корректный e-mail.';
    }
    if (strlen($pass) < 6)   $errors['password'] = 'Пароль — минимум 6 символов.';
    if ($pass !== $pass2)    $errors['password_confirm'] = 'Пароли не совпадают.';

    // Проверка уникальности логина и e-mail
    if (!$errors) {
        $st = $pdo->prepare('SELECT username, email FROM users WHERE username=? OR email=?');
        $st->execute([$old['username'], $old['email']]);
        if ($row = $st->fetch()) {
            if ($row['username'] === $old['username']) $errors['username'] = 'Этот логин уже занят.';
            if ($row['email'] === $old['email'])       $errors['email'] = 'Этот e-mail уже зарегистрирован.';
        }
    }

    // Сохранение в БД. Роль всегда 'user' — админ выдаётся отдельно (install.php / SQL).
    if (!$errors) {
        try {
            $pdo->prepare('INSERT INTO users (username, email, password_hash, role) VALUES (?,?,?,\'Пользователь\')')
                ->execute([$old['username'], $old['email'], password_hash($pass, PASSWORD_DEFAULT)]);
            setFlash('success', 'Регистрация успешна! Войдите под своими данными.');
            redirect(BASE_URL . '/login.php');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') $errors['username'] = 'Логин или e-mail уже заняты.';
            else throw $e;
        }
    }
}

$pageTitle = 'Регистрация';
require __DIR__ . '/header.php';
?>
<div class="auth-card card">
    <div class="card-body p-4">
        <h1 class="h4 mb-3 text-center">Регистрация</h1>
        <form method="post" class="needs-validation" novalidate>
            <?= csrfField() ?>
            <div class="mb-3">
                <label class="form-label">Имя пользователя *</label>
                <input name="username" class="form-control <?= isset($errors['username']) ? 'is-invalid' : '' ?>"
                       value="<?= e($old['username']) ?>" required maxlength="50">
                <div class="invalid-feedback"><?= e($errors['username'] ?? 'Заполните поле') ?></div>
            </div>
            <div class="mb-3">
                <label class="form-label">E-mail *</label>
                <input type="email" name="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                       value="<?= e($old['email']) ?>" required maxlength="100">
                <div class="invalid-feedback"><?= e($errors['email'] ?? 'Укажите e-mail') ?></div>
            </div>
            <div class="mb-3">
                <label class="form-label">Пароль *</label>
                <input type="password" name="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                       required minlength="6">
                <div class="invalid-feedback"><?= e($errors['password'] ?? 'Минимум 6 символов') ?></div>
            </div>
            <div class="mb-3">
                <label class="form-label">Повторите пароль *</label>
                <input type="password" name="password_confirm"
                       class="form-control <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>" required>
                <div class="invalid-feedback"><?= e($errors['password_confirm'] ?? 'Повторите пароль') ?></div>
            </div>
            <button class="btn btn-primary w-100">Зарегистрироваться</button>
        </form>
        <p class="text-center mt-3 mb-0 small">Уже есть аккаунт? <a href="<?= BASE_URL ?>/login.php">Войти</a></p>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>