<?php
declare(strict_types=1);
require_once __DIR__ . '/connection.php';

// Redirect to login if not logged in
if(!isset($_SESSION['user'], $_SESSION['user_id'])){
    header("Location: index.html");
    exit();
}

// Define user variable
$user = $_SESSION['user'];
$user_id = (int) $_SESSION['user_id'];

// Handle room booking
if(isset($_POST['book_room'])){
    $room = trim((string) ($_POST['room'] ?? ''));
    $checkin = (string) ($_POST['checkin'] ?? '');
    $checkout = (string) ($_POST['checkout'] ?? '');
    $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $payment_method = trim((string) ($_POST['payment_method'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $checkin_date = DateTime::createFromFormat('Y-m-d', $checkin);
    $checkout_date = DateTime::createFromFormat('Y-m-d', $checkout);

    if ($room !== '' && $amount !== false && $checkin_date && $checkout_date && $checkout_date > $checkin_date && in_array($payment_method, ['M-Pesa', 'Visa', 'Cash'], true)) {
        $stmt = $conn->prepare('INSERT INTO bookings (user_id, room, checkin, checkout, amount, payment_method, phone, status) VALUES (?, ?, ?, ?, ?, ?, ?, "Pending")');
        $stmt->bind_param('isssiss', $user_id, $room, $checkin, $checkout, $amount, $payment_method, $phone);
        if($stmt->execute()){
            $booking_id = $stmt->insert_id;
            $payment_stmt = $conn->prepare('INSERT INTO payments (user_id, booking_id, amount, method, phone) VALUES (?, ?, ?, ?, ?)');
            $payment_stmt->bind_param('iidss', $user_id, $booking_id, $amount, $payment_method, $phone);
            $payment_stmt->execute();
            $payment_id = $payment_stmt->insert_id;
            $success_booking = 'Room booked successfully. <a href="payment.php?id=' . (int) $payment_id . '">Complete payment</a>.';
        }
    } else {
        $error_booking = "Please enter valid booking dates and payment details.";
    }
}

// Handle food order
if(isset($_POST['order_food'])){
    $food = trim((string) ($_POST['food'] ?? ''));
    $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $payment_method = trim((string) ($_POST['payment_method'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));

    if ($food !== '' && $amount !== false && in_array($payment_method, ['M-Pesa', 'Visa', 'Cash'], true)) {
        $stmt = $conn->prepare('INSERT INTO orders (user_id, food, amount, payment_method, phone, status) VALUES (?, ?, ?, ?, ?, "Pending")');
        $stmt->bind_param('isiss', $user_id, $food, $amount, $payment_method, $phone);
        if($stmt->execute()){
            $order_id = $stmt->insert_id;
            $payment_stmt = $conn->prepare('INSERT INTO payments (user_id, order_id, amount, method, phone) VALUES (?, ?, ?, ?, ?)');
            $payment_stmt->bind_param('iidss', $user_id, $order_id, $amount, $payment_method, $phone);
            $payment_stmt->execute();
            $payment_id = $payment_stmt->insert_id;
            $success_order = 'Food order created. <a href="payment.php?id=' . (int) $payment_id . '">Complete payment</a>.';
        }
    } else {
        $error_order = "Please complete the food order and payment details.";
    }
}

// Fetch user's bookings
$bookings_stmt = $conn->prepare("SELECT b.*, p.id AS payment_id, p.status AS payment_status FROM bookings b LEFT JOIN payments p ON p.booking_id = b.id WHERE b.user_id = ? ORDER BY b.id DESC");
$bookings_stmt->bind_param('i', $user_id);
$bookings_stmt->execute();
$bookings_result = $bookings_stmt->get_result();

// Fetch user's orders
$orders_stmt = $conn->prepare("SELECT o.*, p.id AS payment_id, p.status AS payment_status FROM orders o LEFT JOIN payments p ON p.order_id = o.id WHERE o.user_id = ? ORDER BY o.id DESC");
$orders_stmt->bind_param('i', $user_id);
$orders_stmt->execute();
$orders_result = $orders_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Seaview Hotel</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        body {
            background: #f0f2f5;
        }

        /* Hidden auto-playing music - Smooth Jazz Saxophone */
        .hidden-music {
            display: none;
        }

        /* Navbar */
        header {
            background: linear-gradient(135deg, #2C3E50, #34495E);
            padding: 15px 5%;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }

        .logo {
            font-size: 26px;
            font-weight: bold;
            color: #FFD700;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
            cursor: pointer;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .user-info a, .nav-link {
            color: white;
            text-decoration: none;
            padding: 8px 18px;
            background: rgba(255,255,255,0.15);
            border-radius: 25px;
            transition: all 0.3s;
            cursor: pointer;
            border: none;
            font-size: 14px;
            font-weight: 500;
            backdrop-filter: blur(5px);
        }

        .user-info a:hover, .nav-link:hover {
            background: rgba(255,215,0,0.3);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255,215,0,0.2);
        }

        nav {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .container {
            max-width: 1300px;
            margin: 30px auto;
            padding: 0 20px;
        }

        section {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            transition: all 0.3s;
        }

        section:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(44, 62, 80, 0.2);
        }

        h2 {
            color: #2C3E50;
            margin-bottom: 30px;
            font-size: 32px;
            border-bottom: 3px solid #FFD700;
            padding-bottom: 10px;
            display: inline-block;
        }

        .success {
            background: linear-gradient(135deg, #FFD700, #FDB931);
            color: #2C3E50;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
            font-weight: bold;
            animation: slideIn 0.5s ease;
            box-shadow: 0 5px 15px rgba(255,215,0,0.3);
        }

        @keyframes slideIn {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        /* Room Cards */
        .room-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 30px;
            margin-top: 20px;
        }

        .room {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid rgba(44, 62, 80, 0.1);
        }

        .room:hover {
            transform: translateY(-15px) scale(1.02);
            box-shadow: 0 20px 40px rgba(255,215,0,0.3);
        }

        .room img {
            width: 100%;
            height: 220px;
            object-fit: cover;
            transition: transform 0.5s;
        }

        .room:hover img {
            transform: scale(1.1);
        }

        .room-content {
            padding: 20px;
        }

        .room-content h3 {
            color: #2C3E50;
            margin-bottom: 10px;
            font-size: 22px;
        }

        .room-content p {
            color: #FFD700;
            font-weight: bold;
            font-size: 20px;
            margin-bottom: 15px;
        }

        .room-content form {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .room-content input, .room-content select {
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s;
            background: #f8f9fa;
        }

        .room-content input:focus, .room-content select:focus {
            outline: none;
            border-color: #FFD700;
            box-shadow: 0 0 0 3px rgba(255,215,0,0.1);
        }

        .room-content button {
            background: linear-gradient(135deg, #2C3E50, #34495E);
            color: white;
            border: none;
            padding: 14px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 16px;
            font-weight: bold;
            letter-spacing: 0.5px;
        }

        .room-content button:hover {
            background: linear-gradient(135deg, #FFD700, #FDB931);
            color: #2C3E50;
            transform: scale(1.02);
            box-shadow: 0 10px 20px rgba(255,215,0,0.3);
        }

        /* Dining Cards */
        .dining-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }

        .dish {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid rgba(44, 62, 80, 0.1);
        }

        .dish:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 20px 40px rgba(255,215,0,0.3);
        }

        .dish img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            transition: transform 0.5s;
        }

        .dish:hover img {
            transform: scale(1.1);
        }

        .dish p {
            padding: 15px;
            font-weight: bold;
            text-align: center;
            font-size: 18px;
            color: #2C3E50;
        }

        .dish form {
            padding: 0 20px 20px;
        }

        .dish select, .dish input[type="text"] {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 14px;
            background: #f8f9fa;
        }

        .dish button {
            background: linear-gradient(135deg, #2C3E50, #34495E);
            color: white;
            border: none;
            padding: 12px;
            border-radius: 10px;
            cursor: pointer;
            width: 100%;
            transition: all 0.3s;
            font-size: 16px;
            font-weight: bold;
        }

        .dish button:hover {
            background: linear-gradient(135deg, #FFD700, #FDB931);
            color: #2C3E50;
            transform: scale(1.02);
            box-shadow: 0 10px 20px rgba(255,215,0,0.3);
        }

        /* Payment Method Styles */
        .payment-section {
            margin: 15px 0;
            padding: 15px;
            background: #f8f4e9;
            border-radius: 12px;
            border-left: 4px solid #FFD700;
        }

        .payment-options {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 10px;
            margin: 10px 0;
        }

        .payment-option {
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s;
            text-align: center;
            background: white;
        }

        .payment-option:hover {
            border-color: #FFD700;
            background: rgba(255,215,0,0.05);
            transform: translateY(-2px);
        }

        .payment-option.selected {
            border-color: #FFD700;
            background: rgba(255,215,0,0.1);
            box-shadow: 0 5px 15px rgba(255,215,0,0.2);
        }

        .payment-option input[type="radio"] {
            display: none;
        }

        .payment-option label {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }

        .payment-icon {
            font-size: 28px;
        }

        .payment-name {
            font-size: 13px;
            font-weight: bold;
            color: #2C3E50;
        }

        /* M-Pesa Phone Input */
        .mpesa-input {
            display: none;
            margin-top: 15px;
            padding: 15px;
            background: linear-gradient(135deg, #2C3E50, #34495E);
            border-radius: 10px;
            color: white;
        }

        .mpesa-input.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .mpesa-input label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #FFD700;
        }

        .mpesa-input input {
            width: 100%;
            padding: 12px;
            border: 2px solid #FFD700;
            border-radius: 8px;
            font-size: 16px;
            background: white;
        }

        .mpesa-input small {
            display: block;
            margin-top: 8px;
            color: rgba(255,255,255,0.8);
            font-size: 12px;
        }

        .stk-simulation {
            background: rgba(255,215,0,0.1);
            padding: 10px;
            border-radius: 8px;
            margin-top: 10px;
            font-size: 13px;
            color: #2C3E50;
            border: 1px dashed #FFD700;
        }

        /* Tables */
        .table-container {
            overflow-x: auto;
            margin-top: 20px;
            border-radius: 15px;
            background: white;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: linear-gradient(135deg, #2C3E50, #34495E);
            color: white;
            padding: 15px;
            text-align: left;
            font-size: 14px;
            font-weight: 500;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
        }

        tr {
            transition: all 0.3s;
            cursor: pointer;
        }

        tr:hover {
            background: rgba(255,215,0,0.05);
            transform: scale(1.01);
        }

        .status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            display: inline-block;
        }

        .status-Pending {
            background: #fff3cd;
            color: #856404;
        }

        .payment-badge {
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 11px;
            background: #FFD700;
            color: #2C3E50;
            font-weight: bold;
        }

        .phone-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            background: #2C3E50;
            color: #FFD700;
        }

        /* Welcome Banner */
        .welcome-banner {
            background: linear-gradient(135deg, #2C3E50, #34495E, #2C3E50);
            color: white;
            padding: 40px;
            border-radius: 20px;
            margin-bottom: 30px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 10px 30px rgba(44, 62, 80, 0.3);
            animation: gradientShift 8s ease infinite;
            background-size: 200% 200%;
        }

        @keyframes gradientShift {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        .welcome-banner:hover {
            transform: scale(1.02);
            box-shadow: 0 20px 40px rgba(255,215,0,0.3);
        }

        .welcome-banner h2 {
            color: #FFD700;
            border-bottom: 2px solid rgba(255,215,0,0.3);
            margin-bottom: 15px;
        }

        /* Footer */
        footer {
            background: linear-gradient(135deg, #2C3E50, #34495E);
            color: white;
            padding: 50px 5%;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 40px;
            margin-top: 50px;
        }

        footer h4 {
            margin-bottom: 20px;
            font-size: 20px;
            color: #FFD700;
            border-bottom: 2px solid rgba(255,215,0,0.2);
            padding-bottom: 10px;
        }

        footer a {
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            display: block;
            margin: 10px 0;
            transition: all 0.3s;
        }

        footer a:hover {
            color: #FFD700;
            transform: translateX(10px);
        }

        footer p {
            color: rgba(255,255,255,0.8);
            margin: 10px 0;
        }

        /* Responsive */
        @media (max-width: 768px) {
            header {
                flex-direction: column;
                text-align: center;
                padding: 15px 20px;
            }

            .user-info {
                justify-content: center;
            }

            nav {
                justify-content: center;
            }

            .welcome-banner {
                padding: 30px 20px;
            }

            h2 {
                font-size: 26px;
            }
        }

        @media (max-width: 480px) {
            .room-container, .dining-container {
                grid-template-columns: 1fr;
            }

            .payment-options {
                grid-template-columns: 1fr;
            }
        }
        
    </style>
</head>
<body>

<!-- Hidden auto-playing music - Smooth Jazz Saxophone -->
<audio id="bgMusic" loop autoplay>
    <source src="https://www.chosic.com/wp-content/uploads/2021/07/Smooth-Jazz-For-Day-Off.mp3" type="audio/mpeg">
    <source src="https://www.chosic.com/wp-content/uploads/2021/07/Jazz-in-paris.mp3" type="audio/mpeg">
    <source src="https://www.chosic.com/wp-content/uploads/2021/05/Rainy-Day-In-Paris.mp3" type="audio/mpeg">
</audio>

<!-- Click sound effect - Soft button click -->
<audio id="clickSound" preload="auto">
    <source src="https://www.soundjay.com/button/button-3.mp3" type="audio/mpeg">
    <source src="https://www.soundjay.com/button/button-4.mp3" type="audio/mpeg">
</audio>

<!-- Success sound effect - Gentle chime -->
<audio id="successSound" preload="auto">
    <source src="https://www.soundjay.com/misc/sounds/bell-chime-1.mp3" type="audio/mpeg">
</audio>

<!-- M-Pesa STK sound -->
<audio id="stkSound" preload="auto">
    <source src="https://www.soundjay.com/phone/sounds/phone-ring-1.mp3" type="audio/mpeg">
</audio>

<header>
    <div class="logo" onclick="playClickSound()">🎷 SEAVIEW HOTEL</div>
    <div class="user-info">
        <nav>
            <a href="#rooms" class="nav-link" onclick="playClickSound()">🏨 Rooms</a>
            <a href="#dining" class="nav-link" onclick="playClickSound()">🍽️ Dining</a>
            <a href="#bookings" class="nav-link" onclick="playClickSound()">📋 My Bookings</a>
            <a href="#orders" class="nav-link" onclick="playClickSound()">🛒 My Orders</a>
        </nav>
        <span>👋 Welcome, <?php echo htmlspecialchars($_SESSION['user']); ?>!</span>
        <a href="logout.php" onclick="playClickSound()">🚪 Logout</a>
    </div>
</header>

<div class="container">
    <!-- Welcome Banner -->
    <div class="welcome-banner" onclick="playClickSound()">
        <h2>Welcome back, <?php echo htmlspecialchars($_SESSION['user']); ?>!</h2>
        <p style="font-size: 18px; opacity: 0.9; color: #FFD700;">Enjoy smooth jazz vibes while you book your stay 🎷</p>
    </div>

    <?php if(isset($success_booking)): ?>
        <div class="success" id="successMessage">
            ✅ <?php echo $success_booking; ?>
            <script>playSuccessSound();</script>
        </div>
    <?php endif; ?>

    <?php if(isset($success_order)): ?>
        <div class="success" id="successMessage">
            ✅ <?php echo $success_order; ?>
            <script>playSuccessSound();</script>
        </div>
    <?php endif; ?>

    <!-- ROOMS SECTION -->
    <section id="rooms">
        <h2>🏨 Our Luxury Accommodations</h2>
        <div class="room-container">
            <!-- Single Room -->
            <div class="room" onclick="playClickSound()">
                <img src="images/room.jpg" alt="Single Room">
                <div class="room-content">
                    <h3>Single Room</h3>
                    <p>KES 1,500 / night</p>
                    <form method="POST" onsubmit="return validatePayment(this);">
                        <input type="hidden" name="room" value="Single Room">
                        <input type="hidden" name="amount" value="1500">
                        <input type="date" name="checkin" required min="<?php echo date('Y-m-d'); ?>" onclick="playClickSound()">
                        <input type="date" name="checkout" required onclick="playClickSound()">
                        
                        <div class="payment-section">
                            <label style="font-weight: bold; margin-bottom: 10px; display: block;">Select Payment Method:</label>
                            <div class="payment-options">
                                <div class="payment-option" onclick="showMpesaInput(this, 'single'); playClickSound()">
                                    <input type="radio" name="payment_method" value="M-Pesa" id="mpesa_single" required>
                                    <label for="mpesa_single">
                                        <span class="payment-icon">📱</span>
                                        <span class="payment-name">M-Pesa</span>
                                    </label>
                                </div>
                                <div class="payment-option" onclick="showMpesaInput(this, 'single'); playClickSound()">
                                    <input type="radio" name="payment_method" value="Visa" id="visa_single">
                                    <label for="visa_single">
                                        <span class="payment-icon">💳</span>
                                        <span class="payment-name">Visa Card</span>
                                    </label>
                                </div>
                                <div class="payment-option" onclick="showMpesaInput(this, 'single'); playClickSound()">
                                    <input type="radio" name="payment_method" value="Cash" id="cash_single">
                                    <label for="cash_single">
                                        <span class="payment-icon">💰</span>
                                        <span class="payment-name">Cash</span>
                                    </label>
                                </div>
                            </div>
                            
                            <!-- M-Pesa Phone Input (hidden by default) -->
                            <div id="mpesa-input-single" class="mpesa-input">
                                <label>📱 M-Pesa Phone Number:</label>
                                <input type="text" name="phone" placeholder="e.g., 0712345678" pattern="[0-9]{10}" title="Enter 10 digit phone number">
                                <small>You will receive an STK push on this number</small>
                                <div class="stk-simulation" id="stk-simulation-single" style="display: none;">
                                    ⏳ STK Push sent! Please check your phone to complete payment...
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" name="book_room" onclick="return simulateSTK(this.form, 'single');">Book Now</button>
                    </form>
                </div>
            </div>

            <!-- Double Room -->
            <div class="room" onclick="playClickSound()">
                <img src="images/bl.jpg" alt="Double Room">
                <div class="room-content">
                    <h3>Double Room</h3>
                    <p>KES 2,800 / night</p>
                    <form method="POST" onsubmit="return validatePayment(this);">
                        <input type="hidden" name="room" value="Double Room">
                        <input type="hidden" name="amount" value="2800">
                        <input type="date" name="checkin" required onclick="playClickSound()">
                        <input type="date" name="checkout" required onclick="playClickSound()">
                        
                        <div class="payment-section">
                            <label style="font-weight: bold; margin-bottom: 10px; display: block;">Select Payment Method:</label>
                            <div class="payment-options">
                                <div class="payment-option" onclick="showMpesaInput(this, 'double'); playClickSound()">
                                    <input type="radio" name="payment_method" value="M-Pesa" id="mpesa_double" required>
                                    <label for="mpesa_double">
                                        <span class="payment-icon">📱</span>
                                        <span class="payment-name">M-Pesa</span>
                                    </label>
                                </div>
                                <div class="payment-option" onclick="showMpesaInput(this, 'double'); playClickSound()">
                                    <input type="radio" name="payment_method" value="Visa" id="visa_double">
                                    <label for="visa_double">
                                        <span class="payment-icon">💳</span>
                                        <span class="payment-name">Visa Card</span>
                                    </label>
                                </div>
                                <div class="payment-option" onclick="showMpesaInput(this, 'double'); playClickSound()">
                                    <input type="radio" name="payment_method" value="Cash" id="cash_double">
                                    <label for="cash_double">
                                        <span class="payment-icon">💰</span>
                                        <span class="payment-name">Cash</span>
                                    </label>
                                </div>
                            </div>
                            
                            <!-- M-Pesa Phone Input (hidden by default) -->
                            <div id="mpesa-input-double" class="mpesa-input">
                                <label>📱 M-Pesa Phone Number:</label>
                                <input type="text" name="phone" placeholder="e.g., 0712345678" pattern="[0-9]{10}" title="Enter 10 digit phone number">
                                <small>You will receive an STK push on this number</small>
                                <div class="stk-simulation" id="stk-simulation-double" style="display: none;">
                                    ⏳ STK Push sent! Please check your phone to complete payment...
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" name="book_room" onclick="return simulateSTK(this.form, 'double');">Book Now</button>
                    </form>
                </div>
            </div>

            <!-- Executive Suite -->
            <div class="room" onclick="playClickSound()">
                <img src="images/bn.jpg" alt="Executive Suite">
                <div class="room-content">
                    <h3>Executive Suite</h3>
                    <p>KES 3,200 / night</p>
                    <form method="POST" onsubmit="return validatePayment(this);">
                        <input type="hidden" name="room" value="Executive Suite">
                        <input type="hidden" name="amount" value="3200">
                        <input type="date" name="checkin" required onclick="playClickSound()">
                        <input type="date" name="checkout" required onclick="playClickSound()">
                        
                        <div class="payment-section">
                            <label style="font-weight: bold; margin-bottom: 10px; display: block;">Select Payment Method:</label>
                            <div class="payment-options">
                                <div class="payment-option" onclick="showMpesaInput(this, 'executive'); playClickSound()">
                                    <input type="radio" name="payment_method" value="M-Pesa" id="mpesa_executive" required>
                                    <label for="mpesa_executive">
                                        <span class="payment-icon">📱</span>
                                        <span class="payment-name">M-Pesa</span>
                                    </label>
                                </div>
                                <div class="payment-option" onclick="showMpesaInput(this, 'executive'); playClickSound()">
                                    <input type="radio" name="payment_method" value="Visa" id="visa_executive">
                                    <label for="visa_executive">
                                        <span class="payment-icon">💳</span>
                                        <span class="payment-name">Visa Card</span>
                                    </label>
                                </div>
                                <div class="payment-option" onclick="showMpesaInput(this, 'executive'); playClickSound()">
                                    <input type="radio" name="payment_method" value="Cash" id="cash_executive">
                                    <label for="cash_executive">
                                        <span class="payment-icon">💰</span>
                                        <span class="payment-name">Cash</span>
                                    </label>
                                </div>
                            </div>
                            
                            <!-- M-Pesa Phone Input (hidden by default) -->
                            <div id="mpesa-input-executive" class="mpesa-input">
                                <label>📱 M-Pesa Phone Number:</label>
                                <input type="text" name="phone" placeholder="e.g., 0712345678" pattern="[0-9]{10}" title="Enter 10 digit phone number">
                                <small>You will receive an STK push on this number</small>
                                <div class="stk-simulation" id="stk-simulation-executive" style="display: none;">
                                    ⏳ STK Push sent! Please check your phone to complete payment...
                                </div>
                            </div>
                        </div>
                        
                        <button type="submit" name="book_room" onclick="return simulateSTK(this.form, 'executive');">Book Now</button>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <!-- DINING SECTION -->
    <section id="dining" style="background: linear-gradient(135deg, #f8f4e9, #f0f2f5);">
        <h2>🍽️ Our Delicious Meals</h2>
        <div class="dining-container">
            <!-- Chicken & Chips -->
            <div class="dish" onclick="playClickSound()">
                <img src="images/bd.jpg" alt="Chicken & Chips">
                <p>Chicken & Chips - 500 KES</p>
                <form method="POST" onsubmit="return validatePayment(this);">
                    <input type="hidden" name="food" value="Chicken & Chips">
                    <input type="hidden" name="amount" value="500">
                    
                    <select name="payment_method" required onclick="playClickSound()" onchange="showMpesaInputFood(this, 'chicken')">
                        <option value="">Select Payment</option>
                        <option value="M-Pesa">📱 M-Pesa (STK Push)</option>
                        <option value="Visa">💳 Visa Card</option>
                        <option value="Cash">💰 Cash</option>
                    </select>
                    
                    <!-- M-Pesa Phone Input for Food -->
                    <div id="mpesa-input-chicken" class="mpesa-input">
                        <label>📱 M-Pesa Phone Number:</label>
                        <input type="text" name="phone" placeholder="e.g., 0712345678" pattern="[0-9]{10}" title="Enter 10 digit phone number">
                        <small>You will receive an STK push on this number</small>
                        <div class="stk-simulation" id="stk-simulation-chicken" style="display: none;">
                            ⏳ STK Push sent! Please check your phone to complete payment...
                        </div>
                    </div>
                    
                    <button type="submit" name="order_food" onclick="return simulateSTKFood(this.form, 'chicken');">Order Now</button>
                </form>
            </div>

            <!-- Beef Burger -->
            <div class="dish" onclick="playClickSound()">
                <img src="images/ba.jpg" alt="Beef Burger">
                <p>Beef Burger - 800 KES</p>
                <form method="POST" onsubmit="return validatePayment(this);">
                    <input type="hidden" name="food" value="Beef Burger">
                    <input type="hidden" name="amount" value="800">
                    
                    <select name="payment_method" required onclick="playClickSound()" onchange="showMpesaInputFood(this, 'burger')">
                        <option value="">Select Payment</option>
                        <option value="M-Pesa">📱 M-Pesa (STK Push)</option>
                        <option value="Visa">💳 Visa Card</option>
                        <option value="Cash">💰 Cash</option>
                    </select>
                    
                    <!-- M-Pesa Phone Input for Food -->
                    <div id="mpesa-input-burger" class="mpesa-input">
                        <label>📱 M-Pesa Phone Number:</label>
                        <input type="text" name="phone" placeholder="e.g., 0712345678" pattern="[0-9]{10}" title="Enter 10 digit phone number">
                        <small>You will receive an STK push on this number</small>
                        <div class="stk-simulation" id="stk-simulation-burger" style="display: none;">
                            ⏳ STK Push sent! Please check your phone to complete payment...
                        </div>
                    </div>
                    
                    <button type="submit" name="order_food" onclick="return simulateSTKFood(this.form, 'burger');">Order Now</button>
                </form>
            </div>

            <!-- Cocktail -->
            <div class="dish" onclick="playClickSound()">
                <img src="images/bh.jpg" alt="Cocktail">
                <p>Cocktail - 800 KES</p>
                <form method="POST" onsubmit="return validatePayment(this);">
                    <input type="hidden" name="food" value="Cocktail">
                    <input type="hidden" name="amount" value="800">
                    
                    <select name="payment_method" required onclick="playClickSound()" onchange="showMpesaInputFood(this, 'cocktail')">
                        <option value="">Select Payment</option>
                        <option value="M-Pesa">📱 M-Pesa (STK Push)</option>
                        <option value="Visa">💳 Visa Card</option>
                        <option value="Cash">💰 Cash</option>
                    </select>
                    
                    <!-- M-Pesa Phone Input for Food -->
                    <div id="mpesa-input-cocktail" class="mpesa-input">
                        <label>📱 M-Pesa Phone Number:</label>
                        <input type="text" name="phone" placeholder="e.g., 0712345678" pattern="[0-9]{10}" title="Enter 10 digit phone number">
                        <small>You will receive an STK push on this number</small>
                        <div class="stk-simulation" id="stk-simulation-cocktail" style="display: none;">
                            ⏳ STK Push sent! Please check your phone to complete payment...
                        </div>
                    </div>
                    
                    <button type="submit" name="order_food" onclick="return simulateSTKFood(this.form, 'cocktail');">Order Now</button>
                </form>
            </div>

            <!-- Vegetable Pizza -->
            <div class="dish" onclick="playClickSound()">
                <img src="images/bk.jpg" alt="Vegetable Pizza">
                <p>Vegetable Pizza - 1200 KES</p>
                <form method="POST" onsubmit="return validatePayment(this);">
                    <input type="hidden" name="food" value="Vegetable Pizza">
                    <input type="hidden" name="amount" value="1200">
                    
                    <select name="payment_method" required onclick="playClickSound()" onchange="showMpesaInputFood(this, 'pizza')">
                        <option value="">Select Payment</option>
                        <option value="M-Pesa">📱 M-Pesa (STK Push)</option>
                        <option value="Visa">💳 Visa Card</option>
                        <option value="Cash">💰 Cash</option>
                    </select>
                    
                    <!-- M-Pesa Phone Input for Food -->
                    <div id="mpesa-input-pizza" class="mpesa-input">
                        <label>📱 M-Pesa Phone Number:</label>
                        <input type="text" name="phone" placeholder="e.g., 0712345678" pattern="[0-9]{10}" title="Enter 10 digit phone number">
                        <small>You will receive an STK push on this number</small>
                        <div class="stk-simulation" id="stk-simulation-pizza" style="display: none;">
                            ⏳ STK Push sent! Please check your phone to complete payment...
                        </div>
                    </div>
                    
                    <button type="submit" name="order_food" onclick="return simulateSTKFood(this.form, 'pizza');">Order Now</button>
                </form>
            </div>
        </div>
    </section>

    <!-- MY BOOKINGS -->
    <section id="bookings">
        <h2>📋 My Bookings</h2>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Room</th>
                        <th>Check-in</th>
                        <th>Check-out</th>
                        <th>Amount</th>
                        <th>Payment</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th>Payment status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($bookings_result && mysqli_num_rows($bookings_result) > 0): ?>
                        <?php while($booking = mysqli_fetch_assoc($bookings_result)): ?>
                            <tr onclick="playClickSound()">
                                <td><strong><?php echo htmlspecialchars($booking['room']); ?></strong></td>
                                <td><?php echo date('d M Y', strtotime($booking['checkin'])); ?></td>
                                <td><?php echo date('d M Y', strtotime($booking['checkout'])); ?></td>
                                <td>KES <?php echo number_format($booking['amount'], 0); ?></td>
                                <td><span class="payment-badge"><?php echo htmlspecialchars($booking['payment_method'] ?? 'N/A'); ?></span></td>
                                <td><?php if(!empty($booking['phone'])): ?><span class="phone-badge">📱 <?php echo htmlspecialchars($booking['phone']); ?></span><?php else: ?>-<?php endif; ?></td>
                                <td><span class="status status-Pending"><?php echo htmlspecialchars($booking['status']); ?></span></td>
                                <td><?php if (($booking['payment_status'] ?? '') === 'Paid'): ?><span class="status" style="background:#d1fae5;color:#065f46;">Paid</span><?php elseif (!empty($booking['payment_id'])): ?><a class="payment-badge" href="payment.php?id=<?php echo (int) $booking['payment_id']; ?>">Pay now</a><?php else: ?>-<?php endif; ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 30px; color: #666;">
                                🏨 No bookings yet. Book a room above!
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- MY ORDERS -->
    <section id="orders">
        <h2>🛒 My Food Orders</h2>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Food</th>
                        <th>Amount</th>
                        <th>Payment</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th>Payment status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($orders_result && mysqli_num_rows($orders_result) > 0): ?>
                        <?php while($order = mysqli_fetch_assoc($orders_result)): ?>
                            <tr onclick="playClickSound()">
                                <td><strong><?php echo htmlspecialchars($order['food']); ?></strong></td>
                                <td>KES <?php echo number_format($order['amount'], 0); ?></td>
                                <td><span class="payment-badge"><?php echo htmlspecialchars($order['payment_method'] ?? 'N/A'); ?></span></td>
                                <td><?php if(!empty($order['phone'])): ?><span class="phone-badge">📱 <?php echo htmlspecialchars($order['phone']); ?></span><?php else: ?>-<?php endif; ?></td>
                                <td><span class="status status-Pending"><?php echo htmlspecialchars($order['status']); ?></span></td>
                                <td><?php if (($order['payment_status'] ?? '') === 'Paid'): ?><span class="status" style="background:#d1fae5;color:#065f46;">Paid</span><?php elseif (!empty($order['payment_id'])): ?><a class="payment-badge" href="payment.php?id=<?php echo (int) $order['payment_id']; ?>">Pay now</a><?php else: ?>-<?php endif; ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 30px; color: #666;">
                                🍽️ No orders yet. Order some food above!
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<!-- FOOTER -->
<footer>
    <div>
        <h4>🎷 SEAVIEW HOTEL</h4>
        <p>Premium oceanfront accommodations in Nyali, Mombasa.</p>
        <p style="margin-top: 15px;">⭐ 5-Star Luxury Experience</p>
        <p style="color: #FFD700;">🎵 Smooth Jazz Vibes 24/7</p>
    </div>
    <div>
        <h4>Quick Links</h4>
        <a href="#rooms" onclick="playClickSound()">🏨 Rooms</a>
        <a href="#dining" onclick="playClickSound()">🍽️ Dining</a>
        <a href="#bookings" onclick="playClickSound()">📋 My Bookings</a>
        <a href="#orders" onclick="playClickSound()">🛒 My Orders</a>
    </div>
    <div>
        <h4>Contact Us</h4>
        <p>📞 +254 700 123 456</p>
        <p>✉️ hello@seaviewhotel.com</p>
        <p>📍 Nyali, Mombasa, Kenya</p>
        <p>⏰ Open 24/7</p>
        <p>📱 M-Pesa Till: 123456</p>
    </div>
</footer>

<script>
    // Audio elements
    const bgMusic = document.getElementById('bgMusic');
    const clickSound = document.getElementById('clickSound');
    const successSound = document.getElementById('successSound');
    const stkSound = document.getElementById('stkSound');

    // Set volume levels - Smooth and relaxing
    bgMusic.volume = 0.25; // Low background music for cafe vibes
    clickSound.volume = 0.15; // Soft click sound
    successSound.volume = 0.2; // Gentle success sound
    stkSound.volume = 0.2; // STK notification sound

    // Auto-play music when page loads
    document.addEventListener('DOMContentLoaded', function() {
        bgMusic.play().catch(e => {
            console.log('Auto-play prevented. User interaction will start music.');
            // Create a one-time click handler to start music
            document.body.addEventListener('click', function initMusic() {
                bgMusic.play();
                document.body.removeEventListener('click', initMusic);
            }, { once: true });
        });
    });

    // Play click sound function
    function playClickSound() {
        clickSound.currentTime = 0;
        clickSound.play().catch(e => console.log('Click sound error:', e));
    }

    // Play success sound function
    function playSuccessSound() {
        successSound.currentTime = 0;
        successSound.play().catch(e => console.log('Success sound error:', e));
    }

    // Play STK sound function
    function playSTKSound() {
        stkSound.currentTime = 0;
        stkSound.play().catch(e => console.log('STK sound error:', e));
    }

    // Show M-Pesa input for rooms
    function showMpesaInput(element, roomType) {
        // Remove selected class from all options in this group
        const options = element.parentElement.querySelectorAll('.payment-option');
        options.forEach(opt => opt.classList.remove('selected'));
        
        // Add selected class to clicked option
        element.classList.add('selected');
        
        // Get the radio button and check it
        const radio = element.querySelector('input[type="radio"]');
        radio.checked = true;
        
        // Show/hide M-Pesa input based on selection
        const mpesaInput = document.getElementById(`mpesa-input-${roomType}`);
        if (radio.value === 'M-Pesa') {
            mpesaInput.classList.add('active');
        } else {
            mpesaInput.classList.remove('active');
            // Hide STK simulation if visible
            document.getElementById(`stk-simulation-${roomType}`).style.display = 'none';
        }
    }

    // Show M-Pesa input for food
    function showMpesaInputFood(select, foodType) {
        const mpesaInput = document.getElementById(`mpesa-input-${foodType}`);
        if (select.value === 'M-Pesa') {
            mpesaInput.classList.add('active');
        } else {
            mpesaInput.classList.remove('active');
            document.getElementById(`stk-simulation-${foodType}`).style.display = 'none';
        }
    }

    // Simulate STK Push for rooms
    function simulateSTK(form, roomType) {
        playClickSound();
        
        const paymentMethod = form.querySelector('input[name="payment_method"]:checked');
        if (!paymentMethod) {
            alert('Please select a payment method');
            return false;
        }
        
        if (paymentMethod.value === 'M-Pesa') {
            const phone = form.querySelector('input[name="phone"]').value;
            if (!phone || phone.length < 10) {
                alert('Please enter a valid M-Pesa phone number');
                return false;
            }
            
            // Show STK simulation
            document.getElementById(`stk-simulation-${roomType}`).style.display = 'block';
            playSTKSound();
            
            // Simulate STK push
            setTimeout(() => {
                alert(`📱 STK Push sent to ${phone}\nPlease check your phone to complete the payment`);
            }, 500);
        }
        
        return true; // Allow form submission
    }

    // Simulate STK Push for food
    function simulateSTKFood(form, foodType) {
        playClickSound();
        
        const paymentMethod = form.querySelector('select[name="payment_method"]').value;
        
        if (paymentMethod === 'M-Pesa') {
            const phone = form.querySelector('input[name="phone"]').value;
            if (!phone || phone.length < 10) {
                alert('Please enter a valid M-Pesa phone number');
                return false;
            }
            
            // Show STK simulation
            document.getElementById(`stk-simulation-${foodType}`).style.display = 'block';
            playSTKSound();
            
            // Simulate STK push
            setTimeout(() => {
                alert(`📱 STK Push sent to ${phone}\nPlease check your phone to complete the payment`);
            }, 500);
        }
        
        return true; // Allow form submission
    }

    // Validate payment before submit
    function validatePayment(form) {
        const paymentMethod = form.querySelector('input[name="payment_method"]:checked') || 
                             form.querySelector('select[name="payment_method"]');
        
        if (!paymentMethod || !paymentMethod.value) {
            alert('Please select a payment method');
            return false;
        }
        
        if (paymentMethod.value === 'M-Pesa') {
            const phone = form.querySelector('input[name="phone"]');
            if (!phone || !phone.value || phone.value.length < 10) {
                alert('Please enter a valid M-Pesa phone number');
                return false;
            }
        }
        
        return true;
    }

    // Set minimum dates for date inputs
    document.addEventListener('DOMContentLoaded', function() {
        const today = new Date().toISOString().split('T')[0];
        const dateInputs = document.querySelectorAll('input[type="date"]');
        dateInputs.forEach(input => {
            input.min = today;
        });

        // Auto-hide success message after 5 seconds
        const successMsg = document.getElementById('successMessage');
        if (successMsg) {
            setTimeout(() => {
                successMsg.style.display = 'none';
            }, 5000);
        }

        // Add click sound to all clickable elements
        document.querySelectorAll('button, a, .room, .dish, .payment-option').forEach(el => {
            el.addEventListener('click', playClickSound);
        });
    });

    // Smooth scroll for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            playClickSound();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });

    // Auto-hide STK simulation after 5 seconds
    function hideSTKSimulation(id) {
        setTimeout(() => {
            const elem = document.getElementById(id);
            if (elem) elem.style.display = 'none';
        }, 5000);
    }
</script>

</body>
</html>