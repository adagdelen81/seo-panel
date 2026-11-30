<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
logoutUser($pdo);
header('Location: index.php');
exit;
