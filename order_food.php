<?php
declare(strict_types=1);
require_once __DIR__ . '/connection.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.html?error=login-required');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['order'])) {
    header('Location: index.php');
    exit;
}

$food = trim((string) ($_POST['food'] ?? ''));
$amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($food === '' || $amount === false) {
    header('Location: index.php?error=invalid-order');
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$stmt = $conn->prepare('INSERT INTO orders (user_id, food, amount, status) VALUES (?, ?, ?, "Pending")');
$stmt->bind_param('isi', $user_id, $food, $amount);
$stmt->execute();
header('Location: index.php?order=success');
exit;
