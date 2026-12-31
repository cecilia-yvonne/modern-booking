<?php
declare(strict_types=1);
require_once __DIR__ . '/connection.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.html?error=login-required');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['book'])) {
    header('Location: index.php');
    exit;
}

$room = trim((string) ($_POST['room'] ?? ''));
$amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$checkin = (string) ($_POST['checkin'] ?? '');
$checkout = (string) ($_POST['checkout'] ?? '');
$checkinDate = DateTime::createFromFormat('Y-m-d', $checkin);
$checkoutDate = DateTime::createFromFormat('Y-m-d', $checkout);
$user_id = (int) $_SESSION['user_id'];

if ($room === '' || $amount === false || !$checkinDate || !$checkoutDate || $checkoutDate <= $checkinDate) {
    header('Location: index.php?error=invalid-booking');
    exit;
}

$stmt = $conn->prepare('INSERT INTO bookings (user_id, room, checkin, checkout, amount, status) VALUES (?, ?, ?, ?, ?, "Pending")');
$stmt->bind_param('isssi', $user_id, $room, $checkin, $checkout, $amount);
$stmt->execute();
header('Location: index.php?booking=success');
exit;
