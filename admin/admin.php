<?php
declare(strict_types=1);
require_once __DIR__ . '/../connection.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Administrator access required.');
}

$bookings = $conn->query(
    'SELECT b.room, b.checkin, b.checkout, b.amount, b.status, p.status AS payment_status, u.name AS guest
     FROM bookings b JOIN users u ON u.id = b.user_id LEFT JOIN payments p ON p.booking_id = b.id ORDER BY b.created_at DESC'
);
$orders = $conn->query(
    'SELECT o.food, o.amount, o.status, p.status AS payment_status, u.name AS guest
     FROM orders o JOIN users u ON u.id = o.user_id LEFT JOIN payments p ON p.order_id = o.id ORDER BY o.created_at DESC'
);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Seaview | Admin overview</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 p-6 text-slate-700">
<main class="mx-auto max-w-7xl">
    <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
        <div><p class="text-sm font-semibold uppercase tracking-widest text-teal-700">Seaview Hotel</p><h1 class="mt-1 text-3xl font-bold text-slate-900">Operations overview</h1></div>
        <a class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white" href="../logout.php">Sign out</a>
    </header>
    <section class="mb-8 rounded-2xl bg-white p-6 shadow-sm"><h2 class="mb-4 text-xl font-bold text-slate-900">Recent bookings</h2><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="border-b text-xs uppercase text-slate-500"><tr><th class="p-3">Guest</th><th class="p-3">Room</th><th class="p-3">Dates</th><th class="p-3">Amount</th><th class="p-3">Booking</th><th class="p-3">Payment</th></tr></thead><tbody><?php while ($row = $bookings->fetch_assoc()): ?><tr class="border-b last:border-0"><td class="p-3 font-medium"><?= htmlspecialchars($row['guest']) ?></td><td class="p-3"><?= htmlspecialchars($row['room']) ?></td><td class="p-3"><?= htmlspecialchars($row['checkin']) ?> → <?= htmlspecialchars($row['checkout']) ?></td><td class="p-3">KES <?= number_format((float) $row['amount']) ?></td><td class="p-3"><?= htmlspecialchars($row['status']) ?></td><td class="p-3"><?= htmlspecialchars($row['payment_status'] ?? 'Pending') ?></td></tr><?php endwhile; ?></tbody></table></div></section>
    <section class="rounded-2xl bg-white p-6 shadow-sm"><h2 class="mb-4 text-xl font-bold text-slate-900">Recent food orders</h2><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="border-b text-xs uppercase text-slate-500"><tr><th class="p-3">Guest</th><th class="p-3">Order</th><th class="p-3">Amount</th><th class="p-3">Order status</th><th class="p-3">Payment</th></tr></thead><tbody><?php while ($row = $orders->fetch_assoc()): ?><tr class="border-b last:border-0"><td class="p-3 font-medium"><?= htmlspecialchars($row['guest']) ?></td><td class="p-3"><?= htmlspecialchars($row['food']) ?></td><td class="p-3">KES <?= number_format((float) $row['amount']) ?></td><td class="p-3"><?= htmlspecialchars($row['status']) ?></td><td class="p-3"><?= htmlspecialchars($row['payment_status'] ?? 'Pending') ?></td></tr><?php endwhile; ?></tbody></table></div></section>
</main>
</body>
</html>
