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
            --line-glow: rgba(196, 124, 120, 0.56);
            --glow-card: 0 24px 52px rgba(59, 39, 36, 0.13), 0 0 34px rgba(196, 124, 120, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --footer: #3b2724;

            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;

            --gutter: max(6%, calc((100vw - 1180px) / 2));

            --radius: 22px;

            --shadow: 0 14px 36px rgba(59, 39, 36, 0.08), 0 0 22px rgba(196, 124, 120, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.94);
            --shadow-lift: 0 22px 48px rgba(73, 48, 45, 0.15);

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
            position: relative;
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

            min-height: 100vh;

            display: flex;
            flex-direction: column;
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

        header.navbar,
        main.main-container,
        footer {
            position: relative;
            z-index: 1;
        }

        img {
            display: block;
            max-width: 100%;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 8px;
        }

        /* =========================
           FROSTED GLASS NAVIGATION
        ========================= */

        .navbar {
            position: sticky;
            top: 0;
            z-index: 50;

            background: linear-gradient(180deg, rgba(255, 253, 251, 0.72) 0%, rgba(255, 245, 240, 0.58) 100%);

            -webkit-backdrop-filter: blur(24px) saturate(165%);
            backdrop-filter: blur(24px) saturate(165%);

            border-bottom: 1px solid rgba(255, 255, 255, 0.88);
            box-shadow: 0 12px 32px rgba(59, 39, 36, 0.08), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.95);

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
            gap: 28px;
        }

        .nav-links a {
            position: relative;

            text-decoration: none;
            color: var(--ink);

            font-size: 15px;
            font-weight: 500;

            padding: 6px 2px;

            transition: color .2s var(--ease);
        }

        .nav-links a::after {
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

        /* Glass Logout Button */

        .nav-links a.logout {
            padding: 10px 22px;

            border: 1.5px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: 999px;

            color: var(--ink);
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);

            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.96);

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
            background: rgba(250, 224, 213, 0.82);
            color: var(--rose-darker);
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            box-shadow: 0 6px 18px rgba(196, 124, 120, 0.25), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        /* Glass Notification Bell */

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
            background: rgba(255, 255, 255, 0.58);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.96);

            font-size: 19px;

            transition: all .22s var(--ease);
        }

        .nav-links a.notification-link::after {
            display: none;
        }

        .notification-link:hover {
            background: rgba(250, 224, 213, 0.82);
            color: var(--rose-deep);
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            box-shadow: 0 6px 16px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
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

            background: linear-gradient(135deg, rgba(196, 124, 120, 0.95), rgba(166, 90, 86, 0.98));
            color: #fff;

            border-radius: 999px;

            font-size: 10px;
            font-weight: 700;
            line-height: 1;

            border: 2px solid rgba(255, 255, 255, 0.94);
            box-shadow: 0 3px 8px rgba(166, 90, 86, 0.28);
        }

        /* =========================
           MAIN CONTENT
        ========================= */

        .main-container {
            width: 100%;
            max-width: 1250px;

            margin: 44px auto;

            padding: 0 25px;

            flex: 1;
        }

        /* =========================
           GLASS WELCOME BANNER
        ========================= */

        .welcome-section {
            position: relative;
            overflow: hidden;
            background:
                radial-gradient(circle at 86% 24%, rgba(255, 255, 255, 0.28), transparent 44%),
                radial-gradient(circle at 14% 88%, rgba(250, 224, 213, 0.22), transparent 50%),
                linear-gradient(
                    135deg,
                    rgba(140, 72, 69, 0.9),
                    rgba(166, 90, 86, 0.84) 55%,
                    rgba(196, 124, 120, 0.8)
                );
            backdrop-filter: blur(22px) saturate(160%);
            -webkit-backdrop-filter: blur(22px) saturate(160%);

            border-radius: 24px;
            border: 1px solid rgba(255, 255, 255, 0.62);
            outline: 1px solid rgba(255, 255, 255, 0.24);
            outline-offset: -4px;

            padding: 44px 46px;

            color: #fff;

            display: flex;
            justify-content: space-between;
            align-items: center;

            gap: 32px;

            margin-bottom: 46px;

            box-shadow: 0 20px 44px rgba(140, 72, 69, 0.25), 0 0 32px rgba(196, 124, 120, 0.26), inset 0 1.5px 0 rgba(255, 255, 255, 0.68);
            animation: ccPanelRise .55s var(--ease) both;
        }

        .welcome-section::before {
            content: "";
            position: absolute;
            top: -55%;
            right: 12%;
            width: 280px;
            height: 280px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.16), transparent 72%);
            pointer-events: none;
        }

        .welcome-text {
            position: relative;
            z-index: 1;
            max-width: 720px;
        }

        .welcome-text .subtitle {
            display: inline-flex;
            align-items: center;

            gap: 10px;

            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;

            letter-spacing: 1.8px;

            opacity: 0.96;

            margin-bottom: 16px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.28);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .welcome-text .subtitle::before {
            content: "";

            width: 18px;
            height: 2px;
            border-radius: 2px;

            background: rgba(255, 255, 255, 0.85);
        }

        .welcome-text h1 {
            font-family: var(--font-display);

            font-size: clamp(28px, 3.6vw, 37px);

            font-weight: 700;

            margin-bottom: 14px;

            line-height: 1.25;
        }

        .welcome-text p {
            font-size: 15px;

            line-height: 1.8;

            opacity: 0.96;

            max-width: 660px;
        }

        .welcome-icon {
            position: relative;
            z-index: 1;
            width: 112px;
            height: 112px;

            border-radius: 50%;

            background: linear-gradient(145deg, rgba(255, 255, 255, 0.26), rgba(255, 255, 255, 0.1));
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(255, 255, 255, 0.58);
            box-shadow: inset 0 1.5px 0 rgba(255, 255, 255, 0.72), 0 12px 28px rgba(59, 39, 36, 0.22);

            display: flex;
            justify-content: center;
            align-items: center;

            font-size: 54px;

            flex-shrink: 0;
        }

        /* =========================
           QUICK ACCESS HEADING
           ========================= */

        .section-heading {
            margin-bottom: 24px;
        }

        .section-heading h2 {
            font-family: var(--font-display);

            font-size: 28px;
            font-weight: 700;

            color: var(--ink-deep);

            margin-bottom: 6px;
        }

        .section-heading p {
            color: var(--ink-soft);

            font-size: 15px;
        }

        /* =========================
           LAYERED GLASS DASHBOARD CARDS
        ========================= */

        .dashboard-grid {
            display: grid;

            grid-template-columns: repeat(3, 1fr);

            gap: 24px;
        }

        .dashboard-card {
            position: relative;
            overflow: hidden;
            background:
                radial-gradient(circle at 92% 12%, rgba(250, 224, 213, 0.74), transparent 48%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(22px) saturate(155%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);

            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;

            border-radius: var(--radius);

            padding: 28px;

            display: flex;
            flex-direction: column;

            min-height: 274px;

            box-shadow: var(--shadow);
            animation: ccPanelRise .55s var(--ease) both;

            transition:
                transform .28s var(--ease),
                box-shadow .28s var(--ease),
                border-color .28s var(--ease),
                background .28s var(--ease);
        }

        .dashboard-card:hover {
            transform: translateY(-5px);
            background:
                radial-gradient(circle at 92% 12%, rgba(250, 224, 213, 0.88), transparent 52%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.68) 100%);

            box-shadow: var(--glow-card);

            border-color: rgba(255, 255, 255, 1);
        }

        /* Glass Card Icons */

        .card-icon {
            width: 56px;
            height: 56px;

            border-radius: 16px;
            border: 1px solid var(--glass-border);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: 0 6px 14px rgba(59, 39, 36, 0.06), inset 0 1.5px 0 rgba(255, 255, 255, 1);

            display: flex;
            justify-content: center;
            align-items: center;

            font-size: 27px;

            margin-bottom: 22px;
            transition: transform .26s var(--ease), box-shadow .26s var(--ease);
        }

        .dashboard-card:hover .card-icon {
            transform: scale(1.06);
            box-shadow: 0 0 18px rgba(196, 124, 120, 0.26), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .icon-cakes {
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), rgba(250, 224, 213, 0.76));
        }

        .icon-customize {
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), rgba(243, 226, 220, 0.8));
        }

        .icon-orders {
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), rgba(250, 224, 213, 0.76));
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

        /* Glass Action Pill Links */

        .card-link {
            margin-top: auto;

            align-self: flex-start;

            display: inline-flex;
            align-items: center;

            gap: 8px;

            padding: 8px 15px;
            border-radius: 999px;

            background: rgba(255, 255, 255, 0.56);
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            box-shadow: 0 3px 10px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.96);

            text-decoration: none;

            color: var(--rose-deep);

            font-size: 14px;
            font-weight: 600;

            transition:
                color .22s var(--ease),
                background .22s var(--ease),
                border-color .22s var(--ease),
                box-shadow .22s var(--ease);
        }

        .card-link:hover {
            color: var(--rose-darker);
            background: rgba(250, 224, 213, 0.78);
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            box-shadow: 0 6px 14px rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 1);
        }

        .card-link span {
            display: inline-block;

            transition: transform .22s var(--ease);
        }

        .card-link:hover span {
            transform: translateX(4px);
        }

        /* =========================
           GLASS HELP / CONTACT SECTION
        ========================= */

        .bottom-section {
            margin-top: 36px;

            background:
                radial-gradient(circle at 92% 20%, rgba(250, 224, 213, 0.74), transparent 48%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(152%);
            -webkit-backdrop-filter: blur(20px) saturate(152%);

            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;

            border-radius: var(--radius);

            padding: 25px 28px;

            display: flex;
            align-items: center;

            gap: 18px;

            box-shadow: var(--shadow);
            transition: border-color .26s var(--ease), box-shadow .26s var(--ease), background .26s var(--ease);
        }

        .bottom-section:hover {
            background:
                radial-gradient(circle at 92% 20%, rgba(250, 224, 213, 0.88), transparent 52%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.68) 100%);
            border-color: rgba(255, 255, 255, 1);
            box-shadow: var(--glow-card);
        }

        .bottom-icon {
            width: 52px;
            height: 52px;

            background: linear-gradient(145deg, rgba(255, 255, 255, 0.92), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;

            border-radius: 50%;

            display: flex;
            justify-content: center;
            align-items: center;

            font-size: 24px;

            flex-shrink: 0;
            box-shadow: 0 6px 14px rgba(166, 90, 86, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .bottom-text h3 {
            font-family: var(--font-display);

            font-size: 19px;
            font-weight: 700;
            color: var(--ink-deep);

            margin-bottom: 6px;
        }

        .bottom-text p {
            font-size: 14px;

            line-height: 1.7;

            color: var(--ink-soft);
        }

        .bottom-text a {
            display: inline-flex;
            align-items: center;
            margin-left: 6px;
            padding: 2px 10px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.64);
            border: 1px solid rgba(255, 255, 255, 0.92);
            color: var(--rose-deep);

            text-decoration: none;

            font-weight: 600;

            transition: all .2s var(--ease);
        }

        .bottom-text a:hover {
            color: var(--rose-darker);
            background: rgba(250, 224, 213, 0.85);
            border-color: rgba(255, 255, 255, 1);
        }

        /* =========================
           FROSTED GLASS FOOTER
        ========================= */

        footer {
            margin-top: 42px;

            padding: 28px 20px 35px;

            text-align: center;

            color: var(--ink-soft);

            font-size: 14px;

            border-top: 1px solid rgba(255, 255, 255, 0.88);
            box-shadow: 0 -8px 24px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(196, 124, 120, 0.16);

            background: linear-gradient(180deg, rgba(255, 253, 251, 0.62) 0%, rgba(250, 224, 213, 0.56) 100%);
            backdrop-filter: blur(18px) saturate(150%);
            -webkit-backdrop-filter: blur(18px) saturate(150%);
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

                border-radius: 18px;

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