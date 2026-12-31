<?php
declare(strict_types=1);
require_once __DIR__ . '/connection.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id'])) {
    header('Location: index.html?error=login-required');
    exit;
}

$token = (string) ($_POST['csrf_token'] ?? '');
if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $token)) {
    http_response_code(403);
    exit('Invalid payment form. Please go back and try again.');
}

$paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$method = trim((string) ($_POST['method'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$cardNumber = preg_replace('/\D+/', '', (string) ($_POST['card_number'] ?? ''));
$expiry = trim((string) ($_POST['expiry'] ?? ''));
$cvv = trim((string) ($_POST['cvv'] ?? ''));
$userId = (int) $_SESSION['user_id'];

if ($paymentId === false || !in_array($method, ['M-Pesa', 'Visa', 'Cash'], true)) {
    exit('Invalid payment details.');
}
if ($method === 'M-Pesa' && !preg_match('/^(?:\+?254|0)7\d{8}$/', preg_replace('/\s+/', '', $phone))) {
    exit('Please provide a valid M-Pesa number.');
}
if ($method === 'Visa' && (!preg_match('/^\d{16}$/', $cardNumber) || !preg_match('/^\d{2}\/\d{2}$/', $expiry) || !preg_match('/^\d{3,4}$/', $cvv))) {
    exit('Please provide valid demo card details.');
}

$lookup = $conn->prepare('SELECT booking_id, order_id, status FROM payments WHERE id = ? AND user_id = ? LIMIT 1');
$lookup->bind_param('ii', $paymentId, $userId);
$lookup->execute();
$payment = $lookup->get_result()->fetch_assoc();
if (!$payment) {
    http_response_code(404);
    exit('Payment not found.');
}
if ($payment['status'] === 'Paid') {
    header('Location: payment.php?id=' . (int) $paymentId);
    exit;
}

$conn->begin_transaction();
$paymentStatus = $method === 'Cash' ? 'Pending' : 'Paid';
$reference = $paymentStatus === 'Paid' ? 'SV-' . strtoupper(bin2hex(random_bytes(5))) : null;
$update = $conn->prepare('UPDATE payments SET method = ?, phone = ?, status = ?, transaction_reference = ?, paid_at = CASE WHEN ? = "Paid" THEN CURRENT_TIMESTAMP ELSE NULL END WHERE id = ? AND user_id = ?');
$update->bind_param('sssssii', $method, $phone, $paymentStatus, $reference, $paymentStatus, $paymentId, $userId);
if (!$update->execute()) {
    $conn->rollback();
    exit('Payment could not be saved. Please try again.');
}

if ($paymentStatus === 'Paid') {
    if ($payment['booking_id'] !== null) {
        $itemUpdate = $conn->prepare('UPDATE bookings SET status = "Confirmed" WHERE id = ? AND user_id = ?');
        $itemUpdate->bind_param('ii', $payment['booking_id'], $userId);
    } else {
        $itemUpdate = $conn->prepare('UPDATE orders SET status = "Preparing" WHERE id = ? AND user_id = ?');
        $itemUpdate->bind_param('ii', $payment['order_id'], $userId);
    }
    if (!$itemUpdate->execute()) {
        $conn->rollback();
        exit('Payment was not completed because the order could not be updated.');
    }
}

$conn->commit();
header('Location: payment.php?id=' . (int) $paymentId);
exit;
