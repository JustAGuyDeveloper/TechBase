<?php
require_once __DIR__ . '/config.php';
unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['role']);
session_regenerate_id(true);
setFlash('success', 'Вы вышли из системы.');
redirect(BASE_URL . '/login.php');