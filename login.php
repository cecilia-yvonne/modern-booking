<?php
declare(strict_types=1);
require_once __DIR__ . '/connection.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['login'])) {
    header('Location: index.html');
    exit;
}

$email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
$password = (string) ($_POST['password'] ?? '');

if (!$email || $password === '') {
    header('Location: index.html?error=invalid-login');
    exit;
}

$stmt = $conn->prepare('SELECT id, name, password, role FROM users WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user || !password_verify($password, $user['password'])) {
    header('Location: index.html?error=invalid-login');
    exit;
}

session_regenerate_id(true);
$_SESSION['user'] = $user['name'];
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['role'] = $user['role'];
header('Location: index.php');
exit;
