<?php
$pageTitle = $pageTitle ?? 'Учёт бытовой техники';
$u = currentUser();
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> — Учёт техники</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light d-flex flex-column min-vh-100">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4 shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/index.php">🔧 Учёт техники</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto">
                <?php if ($u): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/index.php">Личный кабинет</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/appliances/add.php">Добавить технику</a></li>
                    <?php if (isAdmin()): ?>
                        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/index.php">Админ-панель</a></li>
                        <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/receipts.php">Чеки и OCR</a></li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>
            <ul class="navbar-nav align-items-lg-center">
                <?php if ($u): ?>
                    <li class="nav-item">
                        <span class="navbar-text me-3">
                            👤 <?= e($u['username']) ?>
                            <span class="badge <?= isAdmin() ? 'bg-danger' : 'bg-light text-primary' ?>"><?= e($u['role']) ?></span>
                        </span>
                    </li>
                    <li class="nav-item"><a class="btn btn-outline-light btn-sm" href="<?= BASE_URL ?>/logout.php">Выход</a></li>
                <?php else: ?>
                    <li class="nav-item me-2"><a class="btn btn-outline-light btn-sm" href="<?= BASE_URL ?>/login.php">Вход</a></li>
                    <li class="nav-item"><a class="btn btn-light btn-sm" href="<?= BASE_URL ?>/register.php">Регистрация</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="container flex-grow-1">
<?php if ($f = getFlash()): ?>
    <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show">
        <?= e($f['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>