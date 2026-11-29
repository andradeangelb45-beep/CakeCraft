<?php
session_start();
require_once "../database.php";

// Check if customer is logged in
if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

$customer_id = (int) $_SESSION["customer_id"];
$customer_name = $_SESSION["customer_name"] ?? "Customer";

// Get unread notification count
$notification_count = 0;

$stmt_notifications = $conn->prepare("
    SELECT COUNT(*) AS unread_count
    FROM notifications
    WHERE customer_id = ? AND is_read = 0
");

if ($stmt_notifications) {
    $stmt_notifications->bind_param("i", $customer_id);
    $stmt_notifications->execute();

    $notification_result = $stmt_notifications->get_result();
    $notification_data = $notification_result->fetch_assoc();

    $notification_count = (int) ($notification_data["unread_count"] ?? 0);

    $stmt_notifications->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Dashboard | CakeCraft</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/brand-system.css">

    <style>
        /* =========================
           VARIABLES
        ========================= */

        :root {
            --bg: #fffaf7;
            --bg-soft: #f7eeea;
            --bg-tint: #f4e5df;
            --blush-mist: #f9e2d8;
            --rose-blush: #ecd4cb;
            --rose-petal: #d89792;
            --surface: #ffffff;
            --surface-warm: #fff6f2;

            --ink: #3b2724;
            --ink-deep: #2a1a17;
            --ink-soft: #6f5d57;

            --rose: #c47c78;
            --rose-deep: #a65a56;
            --rose-darker: #8c4845;
            --craft-color: #a65a56;

            --line: #efe0da;
            --line-soft: #f5e8e2;
            --line-glow: rgba(196, 124, 120, 0.45);
            --glow-card: 0 18px 38px rgba(59, 39, 36, 0.11), 0 0 24px rgba(196, 124, 120, 0.18);
            --glow-focus: 0 0 0 3px rgba(196, 124, 120, 0.22), 0 6px 16px rgba(166, 90, 86, 0.14);
            --footer: #3b2724;

            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;

            --gutter: max(6%, calc((100vw - 1180px) / 2));

            --radius: 16px;

            --shadow: 0 8px 26px rgba(59, 39, 36, 0.06);
            --shadow-lift: 0 14px 34px rgba(73, 48, 45, 0.14);

            --ease: cubic-bezier(.22, .7, .2, 1);
        }

        @keyframes ccPanelRise {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* =========================
           RESET
        ========================= */

        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: var(--font-body);
            font-size: 16px;
            line-height: 1.6;
            color: var(--ink);
            background:
                radial-gradient(circle at 12% 10%, rgba(249, 226, 216, 0.55), transparent 38%),
                radial-gradient(circle at 88% 18%, rgba(216, 151, 146, 0.14), transparent 42%),
                var(--bg);

            -webkit-font-smoothing: antialiased;

            min-height: 100vh;

            display: flex;
            flex-direction: column;
        }

        img {
            display: block;
            max-width: 100%;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        /* =========================
           NAVIGATION
        ========================= */

        .navbar {
            position: sticky;
            top: 0;
            z-index: 50;

            background: rgba(255, 250, 247, 0.86);

            -webkit-backdrop-filter: blur(14px) saturate(135%);
            backdrop-filter: blur(14px) saturate(135%);

            border-bottom: 1px solid rgba(236, 212, 203, 0.85);
            box-shadow: 0 6px 24px rgba(59, 39, 36, 0.05);

            padding: 14px var(--gutter);
        }

        .nav-container {
            max-width: 1400px;
            margin: auto;

            display: flex;
            justify-content: space-between;
            align-items: center;

            gap: 30px;
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--ink-deep);
            text-decoration: none;
            line-height: 1;
            white-space: nowrap;
            transition: transform .24s var(--ease);
        }

        .brand-mark:hover {
            transform: translateY(-1px);
        }

        .brand-icon {
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: linear-gradient(145deg, #ffffff, var(--blush-mist));
            border: 1px solid rgba(196, 124, 120, 0.3);
            color: var(--craft-color);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.1);
            transition: all .24s var(--ease);
        }

        .brand-mark:hover .brand-icon {
            border-color: var(--rose);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.25);
            transform: scale(1.04);
        }

        .brand-icon svg {
            width: 18px;
            height: 18px;
        }

        .logo {
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 800;

            color: var(--ink-deep);

            letter-spacing: -0.015em;
        }

        .logo span.brand-craft {
            color: var(--craft-color);
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 30px;
        }

        .nav-links a {
            position: relative;

            text-decoration: none;
            color: var(--ink);

            font-size: 15px;
            font-weight: 500;

            padding: 6px 0;

            transition: color .2s var(--ease);
        }

        .nav-links a::after {
            content: "";

            position: absolute;
            left: 0;
            bottom: 0;

            width: 100%;
            height: 2px;

            background: var(--rose);

            transform: scaleX(0);
            transform-origin: left;

            transition: transform .25s var(--ease);
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: var(--rose-deep);
        }

        .nav-links a:hover::after,
        .nav-links a.active::after {
            transform: scaleX(1);
        }

        /* Logout Button */

        .nav-links a.logout {
            padding: 10px 22px;

            border: 1.5px solid rgba(196, 124, 120, 0.55);
            border-radius: 999px;

            color: var(--ink);
            background: rgba(255, 255, 255, 0.82);

            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04);

            transition:
                background .22s var(--ease),
                color .22s var(--ease),
                border-color .22s var(--ease),
                box-shadow .22s var(--ease),
                transform .22s var(--ease);
        }

        .nav-links a.logout::after {
            display: none;
        }

        .nav-links a.logout:hover {
            background: var(--blush-mist);
            color: var(--rose-darker);
            border-color: var(--rose);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.22);
            transform: translateY(-1px);
        }

        /* Notification Bell */

        .notification-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;

            position: relative;

            width: 38px;
            height: 38px;

            border-radius: 50%;

            text-decoration: none;
            color: var(--ink);
            background: rgba(255, 255, 255, 0.72);
            border: 1px solid var(--rose-blush);

            font-size: 20px;

            transition: all .22s var(--ease);
        }

        .nav-links a.notification-link::after {
            display: none;
        }

        .notification-link:hover {
            background: var(--blush-mist);
            color: var(--rose-deep);
            border-color: var(--rose);
            box-shadow: 0 0 14px rgba(196, 124, 120, 0.2);
            transform: translateY(-1px);
        }

        .notification-badge {
            position: absolute;
            top: -2px;
            right: -2px;

            min-width: 18px;
            height: 18px;

            padding: 0 5px;

            display: flex;
            justify-content: center;
            align-items: center;

            background: linear-gradient(135deg, var(--rose), var(--rose-deep));
            color: #fff;

            border-radius: 999px;

            font-size: 10px;
            font-weight: 700;
            line-height: 1;

            border: 2px solid var(--bg);
            box-shadow: 0 3px 8px rgba(166, 90, 86, 0.25);
        }

        /* =========================
           MAIN CONTENT
        ========================= */

        .main-container {
            width: 100%;
            max-width: 1250px;

            margin: 45px auto;

            padding: 0 25px;

            flex: 1;
        }

        /* =========================
           WELCOME BANNER
        ========================= */

        .welcome-section {
            background: linear-gradient(
                135deg,
                var(--rose-darker),
                var(--rose-deep) 55%,
                var(--rose)
            );

            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.22);

            padding: 42px 45px;

            color: #fff;

            display: flex;
            justify-content: space-between;
            align-items: center;

            gap: 30px;

            margin-bottom: 45px;

            box-shadow: 0 14px 34px rgba(140, 72, 69, 0.22), 0 0 28px rgba(196, 124, 120, 0.22);
            animation: ccPanelRise .55s var(--ease) both;
        }

        .welcome-text {
            max-width: 720px;
        }

        .welcome-text .subtitle {
            display: inline-flex;
            align-items: center;

            gap: 12px;

            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;

            letter-spacing: 2px;

            opacity: 0.92;

            margin-bottom: 15px;
        }

        .welcome-text .subtitle::before {
            content: "";

            width: 30px;
            height: 2px;

            background: rgba(255, 255, 255, 0.75);
        }

        .welcome-text h1 {
            font-family: var(--font-display);

            font-size: clamp(27px, 3.5vw, 36px);

            font-weight: 700;

            margin-bottom: 15px;

            line-height: 1.3;
        }

        .welcome-text p {
            font-size: 15px;

            line-height: 1.8;

            opacity: 0.95;

            max-width: 680px;
        }

        .welcome-icon {
            width: 110px;
            height: 110px;

            border-radius: 50%;

            background: rgba(255, 255, 255, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.28);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.35), 0 8px 24px rgba(59, 39, 36, 0.16);

            display: flex;
            justify-content: center;
            align-items: center;

            font-size: 53px;

            flex-shrink: 0;
        }

        /* =========================
           QUICK ACCESS HEADING
           ========================= */

        .section-heading {
            margin-bottom: 25px;
        }

        .section-heading h2 {
            font-family: var(--font-display);

            font-size: 28px;
            font-weight: 700;

            color: var(--ink-deep);

            margin-bottom: 8px;
        }

        .section-heading p {
            color: var(--ink-soft);

            font-size: 15px;
        }

        /* =========================
           DASHBOARD CARDS
        ========================= */

        .dashboard-grid {
            display: grid;

            grid-template-columns: repeat(3, 1fr);

            gap: 24px;
        }

        .dashboard-card {
            background: linear-gradient(180deg, #ffffff 0%, var(--surface-warm) 100%);

            border: 1px solid var(--line);

            border-radius: var(--radius);

            padding: 27px;

            display: flex;
            flex-direction: column;

            min-height: 270px;

            box-shadow: var(--shadow);
            animation: ccPanelRise .55s var(--ease) both;

            transition:
                transform .28s var(--ease),
                box-shadow .28s var(--ease),
                border-color .28s var(--ease);
        }

        .dashboard-card:hover {
            transform: translateY(-4px);

            box-shadow: var(--glow-card);

            border-color: var(--line-glow);
        }

        /* Card Icons */

        .card-icon {
            width: 55px;
            height: 55px;

            border-radius: 14px;
            border: 1px solid var(--rose-blush);
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05);

            display: flex;
            justify-content: center;
            align-items: center;

            font-size: 27px;

            margin-bottom: 22px;
            transition: transform .26s var(--ease), box-shadow .26s var(--ease);
        }

        .dashboard-card:hover .card-icon {
            transform: scale(1.05);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.22);
        }

        .icon-cakes {
            background: linear-gradient(145deg, var(--bg-soft), var(--blush-mist));
        }

        .icon-customize {
            background: linear-gradient(145deg, var(--bg-tint), var(--blush-mist));
        }

        .icon-orders {
            background: linear-gradient(145deg, var(--bg-soft), var(--blush-mist));
        }

        /* Card Text */

        .dashboard-card h3 {
            font-family: var(--font-display);

            font-size: 21px;
            font-weight: 700;

            color: var(--ink-deep);

            margin-bottom: 10px;
        }

        .dashboard-card p {
            color: var(--ink-soft);

            font-size: 15px;

            line-height: 1.7;

            margin-bottom: 24px;
        }

        /* Card Links */

        .card-link {
            margin-top: auto;

            display: inline-flex;
            align-items: center;

            gap: 8px;

            text-decoration: none;

            color: var(--rose-deep);

            font-size: 14px;
            font-weight: 600;

            transition: color .2s var(--ease);
        }

        .card-link:hover {
            color: var(--rose-darker);
        }

        .card-link span {
            display: inline-block;

            transition: transform .22s var(--ease);
        }

        .card-link:hover span {
            transform: translateX(4px);
        }

        /* =========================
           HELP / CONTACT SECTION
        ========================= */

        .bottom-section {
            margin-top: 35px;

            background: linear-gradient(180deg, #ffffff 0%, var(--surface-warm) 100%);

            border: 1px solid var(--line);

            border-radius: var(--radius);

            padding: 25px 28px;

            display: flex;
            align-items: center;

            gap: 18px;

            box-shadow: var(--shadow);
            transition: border-color .26s var(--ease), box-shadow .26s var(--ease);
        }

        .bottom-section:hover {
            border-color: var(--line-glow);
            box-shadow: var(--glow-card);
        }

        .bottom-icon {
            width: 52px;
            height: 52px;

            background: linear-gradient(145deg, var(--bg-soft), var(--blush-mist));
            border: 1px solid var(--rose-blush);

            border-radius: 50%;

            display: flex;
            justify-content: center;
            align-items: center;

            font-size: 24px;

            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.1);
        }

        .bottom-text h3 {
            font-family: var(--font-display);

            font-size: 19px;
            font-weight: 700;
            color: var(--ink-deep);

            margin-bottom: 7px;
        }

        .bottom-text p {
            font-size: 14px;

            line-height: 1.7;

            color: var(--ink-soft);
        }

        .bottom-text a {
            color: var(--rose-deep);

            text-decoration: none;

            font-weight: 600;

            transition: color .2s;
        }

        .bottom-text a:hover {
            color: var(--rose-darker);
            text-decoration: underline;
        }

        /* =========================
           FOOTER
        ========================= */

        footer {
            margin-top: 40px;

            padding: 28px 20px 35px;

            text-align: center;

            color: var(--ink-soft);

            font-size: 14px;

            border-top: 1px solid var(--rose-blush);

            background: linear-gradient(180deg, var(--bg-soft) 0%, var(--bg-tint) 100%);
        }

        /* =========================
           RESPONSIVE - TABLET
        ========================= */

        @media (max-width: 1000px) {

            .nav-container {
                gap: 20px;
            }

            .nav-links {
                gap: 20px;
            }

            .dashboard-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .welcome-text h1 {
                font-size: 29px;
            }
        }

        /* =========================
           RESPONSIVE - MOBILE
        ========================= */

        @media (max-width: 700px) {

            .navbar {
                padding: 14px 6%;
            }

            .nav-container {
                flex-direction: column;

                gap: 15px;
            }

            .nav-links {
                width: 100%;

                justify-content: center;

                flex-wrap: wrap;

                gap: 12px 20px;
            }

            .nav-links a {
                font-size: 13px;
            }

            .nav-links a.logout {
                padding: 8px 16px;
            }

            .main-container {
                margin: 30px auto;

                padding: 0 6%;
            }

            .welcome-section {
                padding: 30px 25px;

                border-radius: 15px;

                margin-bottom: 35px;
            }

            .welcome-text h1 {
                font-size: 25px;
            }

            .welcome-text p {
                font-size: 14px;
            }

            .welcome-icon {
                display: none;
            }

            .section-heading h2 {
                font-size: 24px;
            }

            .dashboard-grid {
                grid-template-columns: 1fr;

                gap: 18px;
            }

            .dashboard-card {
                min-height: 240px;

                padding: 25px;
            }

            .dashboard-card h3 {
                font-size: 20px;
            }

            .bottom-section {
                padding: 20px;

                align-items: flex-start;
            }

            .bottom-icon {
                width: 45px;
                height: 45px;

                font-size: 21px;
            }

            .bottom-text h3 {
                font-size: 17px;
            }
        }

        /* =========================
           SMALL MOBILE
        ========================= */

        @media (max-width: 420px) {

            .nav-links {
                gap: 8px;
            }

            .nav-links a {
                padding: 5px 0;
                font-size: 12px;
            }

            .nav-links a.logout {
                padding: 8px 14px;
            }

            .welcome-section {
                padding: 25px 20px;
            }

            .welcome-text h1 {
                font-size: 23px;
            }

            .dashboard-card {
                padding: 22px;
            }
        }

        /* =========================
           REDUCED MOTION
        ========================= */

        @media (prefers-reduced-motion: reduce) {

            html {
                scroll-behavior: auto;
            }

            *,
            *::before,
            *::after {
                animation: none !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>

<body>

<!-- =========================
     NAVBAR
========================= -->

<header class="navbar">

    <div class="nav-container">

        <a href="dashboard.php" class="brand-mark" aria-label="CakeCraft Customer Dashboard">
            <span class="brand-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3v3" />
                    <path d="M12 6c-1.1 0-2 .7-2 1.6 0 .5.2.9.5 1.4" />
                    <path d="M5 12h14a2 2 0 0 1 2 2v5H3v-5a2 2 0 0 1 2-2Z" />
                    <path d="M3 16c1.5 0 2.5-1 4-1s2.5 1 4 1 2.5-1 4-1 2.5 1 4 1 2-.5 2-1" />
                    <path d="M3 19h18" />
                </svg>
            </span>
            <span class="logo">Cake<span class="brand-craft">Craft</span></span>
        </a>

        <nav class="nav-links">

            <a href="dashboard.php" class="active" aria-current="page">
                Dashboard
            </a>

            <a href="cakes.php">
                Cakes
            </a>

            <a href="my_orders.php">
                My Orders
            </a>

            <a href="profile.php">
                My Profile
            </a>

            <!-- Notification Bell -->
            <a href="notifications.php"
               class="notification-link"
               aria-label="Notifications<?php echo $notification_count > 0 ? ', ' . $notification_count . ' unread' : ''; ?>"
               title="Notifications">

                🔔

                <?php if ($notification_count > 0): ?>

                    <span class="notification-badge">
                        <?php echo $notification_count > 99 ? "99+" : $notification_count; ?>
                    </span>

                <?php endif; ?>

            </a>

            <a href="logout.php" class="logout">
                Logout
            </a>

        </nav>

    </div>

</header>

<!-- =========================
     MAIN CONTENT
========================= -->

<main class="main-container">

    <!-- WELCOME BANNER -->

    <section class="welcome-section">

        <div class="welcome-text">

            <div class="subtitle">
                Customer Dashboard
            </div>

            <h1>
                Welcome back,
                <?php echo htmlspecialchars($customer_name); ?>!
            </h1>

            <p>
                We're happy to have you here. Explore our delicious cakes,
                create your own customized design, and keep track of your orders
                all in one place.
            </p>

        </div>

        <div class="welcome-icon">
            🎂
        </div>

    </section>

    <!-- QUICK ACCESS -->

    <section>

        <div class="section-heading">

            <h2>Quick Access</h2>

            <p>
                Choose what you would like to do today.
            </p>

        </div>

        <div class="dashboard-grid">

            <!-- BROWSE CAKES -->

            <div class="dashboard-card">

                <div class="card-icon icon-cakes">
                    🎂
                </div>

                <h3>Browse Cakes</h3>

                <p>
                    Explore our available cakes, discover different flavors,
                    and find the perfect cake for your special occasion.
                </p>

                <a href="cakes.php" class="card-link">
                    Explore Cakes <span>→</span>
                </a>

            </div>

            <!-- CUSTOMIZE CAKE -->

            <div class="dashboard-card">

                <div class="card-icon icon-customize">
                    🎨
                </div>

                <h3>Customize Your Cake</h3>

                <p>
                    Create your own cake request by choosing your preferred
                    size, flavor, design, and other details.
                </p>

                <a href="customize_request.php" class="card-link">
                    Create Custom Cake <span>→</span>
                </a>

            </div>

            <!-- MY ORDERS -->

            <div class="dashboard-card">

                <div class="card-icon icon-orders">
                    📦
                </div>

                <h3>My Orders</h3>

                <p>
                    View your orders, check their current status, and review
                    the details of your cake purchases and requests.
                </p>

                <a href="my_orders.php" class="card-link">
                    View My Orders <span>→</span>
                </a>

            </div>

        </div>

    </section>

    <!-- HELP SECTION -->

    <section class="bottom-section">

        <div class="bottom-icon">
            💌
        </div>

        <div class="bottom-text">

            <h3>
                Need assistance with your order?
            </h3>

            <p>
                If you have questions or need help with your cake order,
                you may contact us through the contact details available
                on the CakeCraft homepage.

                <a href="../index.php">
                    Visit Homepage
                </a>
            </p>

        </div>

    </section>

</main>

<!-- FOOTER -->

<footer>

    &copy; <?php echo date("Y"); ?> CakeCraft.
    All rights reserved.

</footer>

</body>
</html>