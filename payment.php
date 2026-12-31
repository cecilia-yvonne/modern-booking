<?php
declare(strict_types=1);
require_once __DIR__ . '/connection.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.html?error=login-required');
    exit;
}

$paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($paymentId === false || $paymentId === null) {
    http_response_code(400);
    exit('A valid payment reference is required.');
}

$stmt = $conn->prepare(
    'SELECT p.id, p.amount, p.method, p.phone, p.status, p.transaction_reference,
            b.room, b.checkin, b.checkout, o.food
     FROM payments p
     LEFT JOIN bookings b ON b.id = p.booking_id
     LEFT JOIN orders o ON o.id = p.order_id
     WHERE p.id = ? AND p.user_id = ?
     LIMIT 1'
);
$userId = (int) $_SESSION['user_id'];
$stmt->bind_param('ii', $paymentId, $userId);
$stmt->execute();
$payment = $stmt->get_result()->fetch_assoc();

if (!$payment) {
    http_response_code(404);
    exit('Payment not found.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$itemName = $payment['room'] !== null ? 'Room booking: ' . $payment['room'] : 'Food order: ' . $payment['food'];
$isPaid = $payment['status'] === 'Paid';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Seaview | Secure checkout</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-950 text-slate-800">
    <main class="mx-auto flex min-h-screen max-w-6xl items-center justify-center px-4 py-10">
        <div class="grid w-full overflow-hidden rounded-3xl bg-white shadow-2xl md:grid-cols-[0.85fr_1.15fr]">
            <section class="bg-gradient-to-br from-slate-900 via-slate-800 to-teal-900 p-8 text-white md:p-12">
                <a href="index.php" class="text-sm font-semibold text-teal-300">&larr; Back to dashboard</a>
                <p class="mt-16 text-sm font-semibold uppercase tracking-[0.25em] text-teal-300">Seaview Hotel</p>
                <h1 class="mt-4 text-4xl font-bold tracking-tight">Simple, secure checkout.</h1>
                <p class="mt-5 leading-7 text-slate-300">Review your order and choose how you would like to settle the bill. This student project uses a simulated payment confirmation; no real card or mobile-money charge is made.</p>
                <div class="mt-10 rounded-2xl border border-white/10 bg-white/10 p-5">
                    <p class="text-sm text-slate-300">You are paying for</p>
                    <p class="mt-2 text-lg font-semibold"><?= htmlspecialchars($itemName) ?></p>
                    <p class="mt-5 text-3xl font-bold">KES <?= number_format((float) $payment['amount'], 2) ?></p>
                    <?php if ($payment['room'] !== null): ?>
                        <p class="mt-2 text-sm text-slate-300"><?= htmlspecialchars($payment['checkin']) ?> &rarr; <?= htmlspecialchars($payment['checkout']) ?></p>
                    <?php endif; ?>
                </div>
            </section>

            <section class="p-8 md:p-12">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-semibold uppercase tracking-widest text-teal-700">Payment</p>
                        <h2 class="mt-2 text-3xl font-bold text-slate-900">Complete your order</h2>
                    </div>
                    <span class="rounded-full px-3 py-1 text-xs font-bold <?= $isPaid ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>">
                        <?= htmlspecialchars($payment['status']) ?>
                    </span>
                </div>

                <?php if ($isPaid): ?>
                    <div class="mt-10 rounded-2xl bg-emerald-50 p-6 text-emerald-800">
                        <p class="text-lg font-bold">Payment confirmed</p>
                        <p class="mt-2 text-sm">Reference: <?= htmlspecialchars((string) $payment['transaction_reference']) ?></p>
                        <a href="index.php" class="mt-5 inline-block rounded-xl bg-emerald-700 px-5 py-3 text-sm font-bold text-white">Return to dashboard</a>
                    </div>
                <?php else: ?>
                    <form class="mt-8 space-y-5" method="post" action="process_payment.php" id="payment-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="payment_id" value="<?= (int) $payment['id'] ?>">
                        <label class="block">
                            <span class="mb-2 block text-sm font-semibold text-slate-700">Payment method</span>
                            <select name="method" id="method" class="w-full rounded-xl border border-slate-300 px-4 py-3 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100">
                                <?php foreach (['M-Pesa', 'Visa', 'Cash'] as $method): ?>
                                    <option value="<?= $method ?>" <?= $payment['method'] === $method ? 'selected' : '' ?>><?= $method ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div id="mpesa-fields">
                            <label class="block">
                                <span class="mb-2 block text-sm font-semibold text-slate-700">M-Pesa phone number</span>
                                <input name="phone" value="<?= htmlspecialchars((string) $payment['phone']) ?>" pattern="(?:\+?254|0)7\d{8}" placeholder="0712 345 678" class="w-full rounded-xl border border-slate-300 px-4 py-3 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100">
                            </label>
                        </div>
                        <div id="card-fields" class="hidden space-y-5">
                            <label class="block">
                                <span class="mb-2 block text-sm font-semibold text-slate-700">Card number</span>
                                <input name="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="4242 4242 4242 4242" class="w-full rounded-xl border border-slate-300 px-4 py-3 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100">
                            </label>
                            <div class="grid grid-cols-2 gap-4">
                                <input name="expiry" placeholder="MM/YY" autocomplete="cc-exp" class="rounded-xl border border-slate-300 px-4 py-3 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100">
                                <input name="cvv" inputmode="numeric" placeholder="CVV" autocomplete="cc-csc" class="rounded-xl border border-slate-300 px-4 py-3 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-100">
                            </div>
                        </div>
                        <p id="cash-note" class="hidden rounded-xl bg-slate-100 p-4 text-sm text-slate-600">Cash payments remain pending until the front desk confirms receipt.</p>
                        <button class="w-full rounded-xl bg-teal-700 px-5 py-3.5 font-bold text-white transition hover:bg-teal-800" type="submit" id="submit-button">Confirm payment</button>
                    </form>
                <?php endif; ?>
            </section>
        </div>
    </main>
    <script>
        const method = document.getElementById('method');
        const mpesaFields = document.getElementById('mpesa-fields');
        const cardFields = document.getElementById('card-fields');
        const cashNote = document.getElementById('cash-note');
        const submitButton = document.getElementById('submit-button');
        function updatePaymentFields() {
            if (!method) return;
            const selected = method.value;
            mpesaFields.classList.toggle('hidden', selected !== 'M-Pesa');
            cardFields.classList.toggle('hidden', selected !== 'Visa');
            cashNote.classList.toggle('hidden', selected !== 'Cash');
            submitButton.textContent = selected === 'Cash' ? 'Record cash payment' : 'Confirm payment';
        }
        method?.addEventListener('change', updatePaymentFields);
        updatePaymentFields();
    </script>
</body>
</html>
