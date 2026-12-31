<?php
declare(strict_types=1);
require_once __DIR__ . '/connection.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['register'])) {
    header('Location: index.html');
    exit;
}

$name = trim((string) ($_POST['name'] ?? ''));
$email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
$password = (string) ($_POST['password'] ?? '');

if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || !$email || strlen($password) < 6) {
    header('Location: index.html?error=invalid-registration');
    exit;
}

$check = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$check->bind_param('s', $email);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    header('Location: index.html?error=email-exists');
    exit;
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare('INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, "guest")');
$stmt->bind_param('sss', $name, $email, $hash);
$stmt->execute();

header('Location: index.html?registered=1');
exit;
