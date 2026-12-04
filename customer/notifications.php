<?php
session_start();
require_once "../database.php";

// Check customer login
if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

$customer_id = (int) $_SESSION["customer_id"];

// Mark notification as read when opened
if (isset($_GET["read"])) {
    $notification_id = (int) $_GET["read"];

    $stmt = $conn->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE notification_id = ?
          AND customer_id = ?
    ");
    $stmt->bind_param("ii", $notification_id, $customer_id);
    $stmt->execute();
    $stmt->close();

    // Get notification link
    $stmt = $conn->prepare("
        SELECT link
        FROM notifications
        WHERE notification_id = ?
          AND customer_id = ?
    ");
    $stmt->bind_param("ii", $notification_id, $customer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $notification = $result->fetch_assoc();
    $stmt->close();

    $redirect_link = "my_orders.php";

    if (!empty($notification["link"])) {
        $stored_link = trim($notification["link"]);

        // Allow safe internal PHP links only
        if (!preg_match('/^[a-zA-Z0-9_-]+\.php(?:\?[a-zA-Z0-9_&=-]*)?$/', $stored_link)) {
            $stored_link = "my_orders.php";
        }

        $redirect_link = $stored_link;
    }

    header("Location: " . $redirect_link);
    exit();
}

// Mark all notifications as read
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["mark_all_read"])) {
    $stmt = $conn->prepare("
        UPDATE notifications
        SET is_read = 1
        WHERE customer_id = ?
          AND is_read = 0
    ");
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $stmt->close();

    header("Location: notifications.php");
    exit();
}

// Get unread count
$stmt = $conn->prepare("
    SELECT COUNT(*) AS unread_count
    FROM notifications
    WHERE customer_id = ?
      AND is_read = 0
");
$stmt->bind_param("i", $customer_id);
$stmt->execute();
$unread_result = $stmt->get_result();
$unread_count = (int) ($unread_result->fetch_assoc()["unread_count"] ?? 0);
$stmt->close();

// Get customer notifications
$stmt = $conn->prepare("
    SELECT *
    FROM notifications
    WHERE customer_id = ?
    ORDER BY created_at DESC
");
$stmt->bind_param("i", $customer_id);
$stmt->execute();
$result = $stmt->get_result();

$notifications = [];
while ($row = $result->fetch_assoc()) {
    $notifications[] = $row;
}
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | CakeCraft</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/brand-system.css">

    <style>
        :root {
            --bg: #fff9f6;
            --bg-soft: #f7ece7;
            --bg-tint: #f3e2dc;
            --blush-mist: #fae0d5;
            --rose-blush: #ecd2c8;
            --rose-petal: #d89792;
            --surface: #ffffff;
            --surface-warm: #fff5f0;

            --glass-bg: rgba(255, 255, 255, 0.44);
            --glass-bg-mid: rgba(255, 252, 250, 0.58);
            --glass-bg-strong: rgba(255, 254, 253, 0.72);
            --glass-blush: rgba(250, 224, 213, 0.52);
            --glass-border: rgba(255, 255, 255, 0.94);
            --glass-edge: rgba(196, 124, 120, 0.24);

            --ink: #3b2724;
            --ink-deep: #291815;
            --ink-soft: #6d5953;
            --rose: #c47c78;
            --rose-deep: #a65a56;
            --rose-darker: #8c4845;
            --craft-color: #a65a56;
            --line: #efe0da;
            --line-soft: #f5e8e2;
            --line-strong: #dfc9c1;
            --line-glow: rgba(196, 124, 120, 0.56);
            --glow-card: 0 24px 52px rgba(59, 39, 36, 0.13), 0 0 34px rgba(196, 124, 120, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.32), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --gutter: max(6%, calc((100vw - 1180px) / 2));
            --radius: 22px;
            --radius-pill: 999px;
            --shadow: 0 14px 36px rgba(59, 39, 36, 0.08), 0 0 22px rgba(196, 124, 120, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.94);
            --shadow-hover: 0 22px 46px rgba(59, 39, 36, 0.12), 0 0 28px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --ease: cubic-bezier(.22, .7, .2, 1);
        }

        @keyframes ccPanelRise {
            from {
                opacity: 0;
                transform: translateY(14px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            position: relative;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            font-family: var(--font-body);
            font-size: 16px;
            line-height: 1.6;
            color: var(--ink);
            background:
                radial-gradient(circle at 8% 10%, rgba(250, 224, 213, 0.92), transparent 42%),
                radial-gradient(circle at 92% 16%, rgba(216, 151, 146, 0.32), transparent 46%),
                radial-gradient(circle at 78% 64%, rgba(250, 224, 213, 0.78), transparent 44%),
                radial-gradient(circle at 16% 84%, rgba(236, 210, 200, 0.78), transparent 46%),
                var(--bg);
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        body::before,
        body::after {
            content: "";
            position: fixed;
            border-radius: 50%;
            pointer-events: none;
            z-index: 0;
        }

        body::before {
            top: 12vh;
            left: -12vw;
            width: 44vw;
            height: 44vw;
            background: radial-gradient(circle, rgba(216, 151, 146, 0.28) 0%, rgba(250, 224, 213, 0.5) 55%, transparent 76%);
        }

        body::after {
            bottom: -14vh;
            right: -10vw;
            width: 48vw;
            height: 48vw;
            background: radial-gradient(circle, rgba(250, 224, 213, 0.9) 0%, rgba(216, 151, 146, 0.25) 60%, transparent 78%);
        }

        header,
        main.container {
            position: relative;
            z-index: 1;
        }

        h1, h2, h3, h4 {
            color: var(--ink-deep);
        }

        button,
        input,
        select,
        textarea {
            font: inherit;
        }

        a:focus-visible,
        button:focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 8px;
        }

        /* FROSTED GLASS NAVIGATION */
        header {
            position: sticky;
            top: 0;
            z-index: 50;
            width: 100%;
            background: linear-gradient(180deg, rgba(255, 253, 251, 0.72) 0%, rgba(255, 245, 240, 0.58) 100%);
            -webkit-backdrop-filter: blur(24px) saturate(165%);
            backdrop-filter: blur(24px) saturate(165%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.88);
            box-shadow: 0 12px 32px rgba(59, 39, 36, 0.08), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.95);
        }

        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 24px;
            width: 100%;
            padding: 14px var(--gutter);
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--ink-deep);
            line-height: 1;
            white-space: nowrap;
            flex: none;
            transition: transform .24s var(--ease);
        }

        .brand-mark:hover {
            transform: translateY(-1px);
        }

        .brand-icon {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.94), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            color: var(--craft-color);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 6px 14px rgba(166, 90, 86, 0.15), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            transition: all .24s var(--ease);
        }

        .brand-mark:hover .brand-icon {
            border-color: rgba(255, 255, 255, 1);
            box-shadow: 0 0 18px rgba(196, 124, 120, 0.3), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            transform: scale(1.04);
        }

        .brand-icon svg {
            width: 18px;
            height: 18px;
        }

        .logo {
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.015em;
        }

        .logo span.brand-craft {
            color: var(--craft-color);
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 28px;
            list-style: none;
        }

        .nav-links a {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 2px;
            color: var(--ink);
            font-size: 15px;
            font-weight: 500;
            text-decoration: none;
            white-space: nowrap;
            transition: color .2s var(--ease), background .2s var(--ease), border-color .2s var(--ease);
        }

        .nav-links a:not(.logout)::after {
            content: "";
            position: absolute;
            left: 0;
            bottom: 0;
            width: 100%;
            height: 2px;
            border-radius: 999px;
            background: linear-gradient(90deg, var(--rose), var(--rose-deep));
            transform: scaleX(0);
            transform-origin: left;
            transition: transform .25s var(--ease);
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: var(--rose-deep);
            font-weight: 600;
        }

        .nav-links a:hover::after,
        .nav-links a.active::after {
            transform: scaleX(1);
        }

        .nav-links a.logout {
            padding: 9px 20px;
            border: 1.5px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: var(--radius-pill);
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.96);
            transition: all .22s var(--ease);
        }

        .nav-links a.logout::after {
            display: none;
        }

        .nav-links a.logout:hover {
            color: var(--rose-darker);
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            background: rgba(250, 224, 213, 0.82);
            box-shadow: 0 6px 18px rgba(196, 124, 120, 0.25), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        /* GLASS PAGE HEADER */
        .container {
            flex: 1;
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 48px 24px 72px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
            padding: 28px 32px;
            border-radius: var(--radius);
            background:
                radial-gradient(circle at 88% 25%, rgba(250, 224, 213, 0.92), transparent 55%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(155%);
            -webkit-backdrop-filter: blur(20px) saturate(155%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            box-shadow: var(--shadow);
            animation: ccPanelRise .45s var(--ease) both;
        }

        .page-header h1 {
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: clamp(2rem, 4.4vw, 2.6rem);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.015em;
        }

        .page-header p {
            margin-top: 7px;
            color: var(--ink-soft);
            font-size: 16px;
        }

        .mark-all-btn {
            flex: none;
            border: 1px solid rgba(255, 255, 255, 0.54);
            border-radius: var(--radius-pill);
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: #ffffff;
            padding: 11px 22px;
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
            transition: background .22s var(--ease), border-color .22s var(--ease), transform .22s var(--ease), box-shadow .22s var(--ease);
        }

        .mark-all-btn:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            transform: translateY(-1.5px);
            box-shadow: var(--glow-btn);
        }

        .mark-all-btn:active {
            transform: translateY(0);
        }

        /* LAYERED GLASS NOTIFICATION CARDS */
        .notification-card {
            display: flex;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 16px;
            padding: 22px 24px;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: var(--radius);
            background:
                radial-gradient(circle at 92% 18%, rgba(250, 224, 213, 0.65), transparent 50%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(155%);
            -webkit-backdrop-filter: blur(20px) saturate(155%);
            color: inherit;
            text-decoration: none;
            box-shadow: var(--shadow);
            animation: ccPanelRise .55s var(--ease) both;
            transition: transform .25s var(--ease), box-shadow .25s var(--ease), border-color .25s var(--ease), background .25s var(--ease);
        }

        .notification-card:hover {
            transform: translateY(-2.5px);
            background:
                radial-gradient(circle at 92% 18%, rgba(250, 224, 213, 0.82), transparent 54%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.84) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.64) 100%);
            border-color: rgba(255, 255, 255, 1);
            box-shadow: var(--shadow-hover);
        }

        /* UNREAD NOTIFICATION: MORE VISIBLE BLUSH-PINK CARD */
        .notification-card.unread {
            border-left: 5px solid var(--rose-deep);
            border-color: rgba(255, 255, 255, 0.98);
            outline: 1px solid rgba(196, 124, 120, 0.62);
            background:
                radial-gradient(
                    circle at 90% 20%,
                    rgba(216, 151, 146, 0.42),
                    transparent 54%
                ),
                linear-gradient(
                    135deg,
                    #f9e1dc 0%,
                    #f3d1ca 100%
                );
            box-shadow:
                0 14px 34px rgba(166, 90, 86, 0.18),
                0 0 24px rgba(196, 124, 120, 0.22),
                inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
        }

        .notification-card.unread:hover {
            background:
                radial-gradient(
                    circle at 90% 20%,
                    rgba(216, 151, 146, 0.52),
                    transparent 54%
                ),
                linear-gradient(
                    135deg,
                    #f6d5cf 0%,
                    #edc1b9 100%
                );
            box-shadow: var(--glow-card);
        }

        .notification-icon {
            display: flex;
            flex: none;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.92), rgba(250, 224, 213, 0.88));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.95);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            font-size: 22px;
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 1);
            transition: transform .24s var(--ease), box-shadow .24s var(--ease);
        }

        .notification-card:hover .notification-icon {
            transform: scale(1.05);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
        }

        .notification-content {
            flex: 1;
            min-width: 0;
        }

        .notification-content h3 {
            margin-bottom: 6px;
            color: var(--ink-deep);
            font-family: var(--font-body);
            font-size: 16px;
            font-weight: 700;
            line-height: 1.45;
        }

        .notification-content p {
            color: var(--ink-soft);
            font-size: 14px;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        .notification-date {
            margin-top: 10px;
            color: var(--ink-soft);
            opacity: 0.88;
            font-size: 12px;
            font-weight: 400;
        }

        .unread-dot {
            flex: none;
            width: 11px;
            height: 11px;
            margin-top: 6px;
            border-radius: 50%;
            border: 1.5px solid rgba(255, 255, 255, 0.92);
            background: var(--rose-deep);
            box-shadow: 0 0 12px rgba(166, 90, 86, 0.65);
        }

        /* GLASS EMPTY STATE */
        .empty-state {
            padding: 60px 25px;
            border: 1.5px dashed rgba(196, 124, 120, 0.55);
            border-radius: var(--radius);
            background:
                radial-gradient(circle at 85% 20%, rgba(250, 224, 213, 0.76), transparent 52%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(150%);
            -webkit-backdrop-filter: blur(20px) saturate(150%);
            text-align: center;
            box-shadow: var(--shadow);
            animation: ccPanelRise .5s var(--ease) both;
        }

        .empty-state .icon {
            margin-bottom: 15px;
            font-size: 52px;
        }

        .empty-state h2 {
            margin-bottom: 10px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 26px;
            font-weight: 700;
        }

        .empty-state p {
            color: var(--ink-soft);
            font-size: 15px;
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .navbar {
                gap: 16px;
            }

            .nav-links {
                gap: 18px;
            }
        }

        @media (max-width: 700px) {
            .navbar {
                flex-direction: column;
                justify-content: center;
                gap: 12px;
                padding: 14px 6%;
            }

            .logo {
                font-size: 26px;
            }

            .nav-links {
                flex-wrap: wrap;
                justify-content: center;
                gap: 8px 18px;
            }

            .nav-links a {
                font-size: 14px;
            }

            .container {
                width: 94%;
                padding: 34px 0 56px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 16px;
                margin-bottom: 24px;
                padding: 22px 20px;
            }

            .page-header h1 {
                font-size: 30px;
            }

            .page-header p {
                font-size: 15px;
            }

            .mark-all-btn {
                width: 100%;
            }

            .notification-card {
                gap: 13px;
                padding: 18px 16px;
            }
        }

        @media (max-width: 420px) {
            .nav-links {
                column-gap: 13px;
            }

            .notification-icon {
                width: 42px;
                height: 42px;
                font-size: 20px;
            }

            .notification-content h3 {
                font-size: 15px;
            }

            .notification-content p {
                font-size: 13px;
            }
        }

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
    <!-- NAVIGATION -->
    <header>
        <nav class="navbar" aria-label="Main navigation">
            <a href="dashboard.php" class="brand-mark" aria-label="CakeCraft Home">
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

            <div class="nav-links">
                <a href="dashboard.php">Home</a>
                <a href="cakes.php">Cakes</a>
                <a href="my_orders.php">My Orders</a>
                <a href="notifications.php" class="active" aria-current="page">🔔 Notifications</a>
                <a href="profile.php">Profile</a>
                <a href="logout.php" class="logout">Logout</a>
            </div>
        </nav>
    </header>

    <!-- MAIN CONTENT -->
    <main class="container">
        <div class="page-header">
            <div>
                <h1>Notifications 🔔</h1>
                <p>
                    <?php if ($unread_count > 0): ?>
                        You have <?= $unread_count ?> unread notification(s).
                    <?php else: ?>
                        You're all caught up!
                    <?php endif; ?>
                </p>
            </div>

            <?php if ($unread_count > 0): ?>
                <form method="POST">
                    <button type="submit" name="mark_all_read" class="mark-all-btn">
                        Mark All as Read
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <!-- NOTIFICATIONS LIST -->
        <?php if (!empty($notifications)): ?>
            <?php foreach ($notifications as $notification): ?>
                <?php
                    $is_unread = (int) $notification["is_read"] === 0;
                    $notification_link = "notifications.php?read=" . (int) $notification["notification_id"];

                    $title = htmlspecialchars($notification["title"], ENT_QUOTES, "UTF-8");
                    $message = htmlspecialchars($notification["message"], ENT_QUOTES, "UTF-8");
                    $date = date("M d, Y - h:i A", strtotime($notification["created_at"]));
                ?>

                <a href="<?= htmlspecialchars($notification_link, ENT_QUOTES, "UTF-8") ?>"
                   class="notification-card <?= $is_unread ? 'unread' : '' ?>">
                    <div class="notification-icon" aria-hidden="true">📦</div>

                    <div class="notification-content">
                        <h3><?= $title ?></h3>
                        <p><?= nl2br($message) ?></p>
                        <div class="notification-date"><?= htmlspecialchars($date, ENT_QUOTES, "UTF-8") ?></div>
                    </div>

                    <?php if ($is_unread): ?>
                        <div class="unread-dot" aria-label="Unread notification"></div>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <div class="icon" aria-hidden="true">🔔</div>
                <h2>No Notifications Yet</h2>
                <p>You'll see updates about your cake orders here.</p>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>