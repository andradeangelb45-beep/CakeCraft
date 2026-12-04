<?php
session_start();
require_once "../database.php";

// Check admin login
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

// Total active cakes (exclude archived)
$cake_query = $conn->query("
    SELECT COUNT(*) AS total
    FROM cake_options
    WHERE archived_at IS NULL
");
$total_cakes = (int)$cake_query->fetch_assoc()["total"];

// Total customers
$customer_query = $conn->query("SELECT COUNT(*) AS total FROM customers");
$total_customers = (int)$customer_query->fetch_assoc()["total"];

// Total active orders (exclude archived)
$order_query = $conn->query("SELECT
    (SELECT COUNT(*) FROM orders WHERE archived_at IS NULL) +
    (SELECT COUNT(*) FROM custom_cake_requests WHERE archived_at IS NULL) AS total");
$total_orders = (int)$order_query->fetch_assoc()["total"];

// Pending
$pending_query = $conn->query("SELECT
    (SELECT COUNT(*) FROM orders WHERE order_status = 'Pending' AND archived_at IS NULL) +
    (SELECT COUNT(*) FROM custom_cake_requests WHERE request_status = 'Pending' AND archived_at IS NULL) AS total");
$total_pending = (int)$pending_query->fetch_assoc()["total"];

// Approved
$approved_query = $conn->query("SELECT
    (SELECT COUNT(*) FROM orders WHERE order_status = 'Approved' AND archived_at IS NULL) +
    (SELECT COUNT(*) FROM custom_cake_requests WHERE request_status = 'Approved' AND archived_at IS NULL) AS total");
$total_approved = (int)$approved_query->fetch_assoc()["total"];

// Ready for Pickup
$pickup_query = $conn->query("SELECT
    (SELECT COUNT(*) FROM orders WHERE order_status = 'Ready for Pickup' AND archived_at IS NULL) +
    (SELECT COUNT(*) FROM custom_cake_requests WHERE request_status = 'Ready for Pickup' AND archived_at IS NULL) AS total");
$total_ready_pickup = (int)$pickup_query->fetch_assoc()["total"];

// Out for Delivery
$delivery_query = $conn->query("SELECT
    (SELECT COUNT(*) FROM orders WHERE order_status = 'Out for Delivery' AND archived_at IS NULL) +
    (SELECT COUNT(*) FROM custom_cake_requests WHERE request_status = 'Out for Delivery' AND archived_at IS NULL) AS total");
$total_out_delivery = (int)$delivery_query->fetch_assoc()["total"];

// Completed
$completed_query = $conn->query("SELECT
    (SELECT COUNT(*) FROM orders WHERE order_status = 'Completed' AND archived_at IS NULL) +
    (SELECT COUNT(*) FROM custom_cake_requests WHERE request_status = 'Completed' AND archived_at IS NULL) AS total");
$total_completed = (int)$completed_query->fetch_assoc()["total"];

// Cancelled
$cancelled_query = $conn->query("SELECT
    (SELECT COUNT(*) FROM orders WHERE order_status = 'Cancelled' AND archived_at IS NULL) +
    (SELECT COUNT(*) FROM custom_cake_requests WHERE request_status = 'Cancelled' AND archived_at IS NULL) AS total");
$total_cancelled = (int)$cancelled_query->fetch_assoc()["total"];

// Pending payments
$payment_query = $conn->query("SELECT
    (SELECT COUNT(*) FROM orders WHERE payment_status = 'Pending Verification' AND archived_at IS NULL) +
    (SELECT COUNT(*) FROM custom_cake_requests WHERE payment_status = 'Pending Verification' AND archived_at IS NULL) AS total");
$total_pending_payments = (int)$payment_query->fetch_assoc()["total"];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | CakeCraft</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/brand-system.css">

    <style>
        :root {
            --bg: #fffaf7;
            --bg-soft: #f7eeea;
            --bg-tint: #f4e5df;
            --blush-mist: #f9e2d8;
            --rose-blush: #ecd4cb;
            --rose-petal: #d89792;
            --surface: #ffffff;
            --surface-warm: #fff6f2;
            --glass-bg: rgba(255, 255, 255, 0.44);
            --glass-bg-mid: rgba(255, 252, 250, 0.56);
            --glass-bg-strong: rgba(255, 254, 253, 0.68);
            --glass-blush: rgba(249, 226, 216, 0.52);
            --glass-rose-tint: rgba(216, 151, 146, 0.16);
            --glass-border: rgba(255, 255, 255, 0.9);
            --glass-edge: rgba(196, 124, 120, 0.24);
            --ink: #3b2724;
            --ink-deep: #2a1a17;
            --ink-soft: #6f5d57;
            --rose: #c47c78;
            --rose-deep: #a65a56;
            --rose-darker: #8c4845;
            --craft-color: #a65a56;
            --line: #efe0da;
            --line-soft: #f5e8e2;
            --line-glow: rgba(196, 124, 120, 0.56);
            --glow-card: 0 22px 48px rgba(59, 39, 36, 0.13), 0 0 32px rgba(196, 124, 120, 0.26), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-btn: 0 14px 28px rgba(166, 90, 86, 0.32), 0 0 22px rgba(216, 151, 146, 0.42), inset 0 1px 0 rgba(255, 255, 255, 0.55);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.25), 0 6px 16px rgba(166, 90, 86, 0.16);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --gutter: max(6%, calc((100vw - 1180px) / 2));
            --shadow: 0 12px 32px rgba(59, 39, 36, 0.07), 0 0 20px rgba(196, 124, 120, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.92);
            --shadow-lift: 0 20px 44px rgba(59, 39, 36, 0.14);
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

        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            position: relative;
            font-family: var(--font-body);
            font-size: 16px;
            line-height: 1.6;
            background:
                radial-gradient(circle at 8% 12%, rgba(249, 226, 216, 0.9), transparent 38%),
                radial-gradient(circle at 90% 18%, rgba(216, 151, 146, 0.32), transparent 42%),
                radial-gradient(circle at 76% 52%, rgba(249, 226, 216, 0.78), transparent 40%),
                radial-gradient(circle at 16% 68%, rgba(216, 151, 146, 0.26), transparent 44%),
                radial-gradient(circle at 86% 88%, rgba(236, 212, 203, 0.72), transparent 44%),
                var(--bg);
            color: var(--ink);
            -webkit-font-smoothing: antialiased;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Ambient soft glass orbs behind frosted panels */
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
            background: radial-gradient(circle, rgba(216, 151, 146, 0.24) 0%, rgba(249, 226, 216, 0.45) 55%, transparent 75%);
        }

        body::after {
            bottom: -14vh;
            right: -10vw;
            width: 48vw;
            height: 48vw;
            background: radial-gradient(circle, rgba(249, 226, 216, 0.85) 0%, rgba(216, 151, 146, 0.22) 60%, transparent 78%);
        }

        header,
        .container {
            position: relative;
            z-index: 1;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        /* FROSTED GLASS HEADER */
        header {
            position: sticky;
            top: 0;
            z-index: 50;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            padding: 14px var(--gutter);
            background: linear-gradient(180deg, rgba(255, 252, 250, 0.74) 0%, rgba(255, 246, 242, 0.62) 100%);
            backdrop-filter: blur(22px) saturate(160%);
            -webkit-backdrop-filter: blur(22px) saturate(160%);
            color: var(--ink);
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: 0 10px 30px rgba(59, 39, 36, 0.07), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.9);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
        }

        header .brand { color: var(--ink); }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            line-height: 1;
            transition: transform .28s var(--ease);
        }

        .brand-mark:hover { transform: translateY(-1px); }

        .brand-icon {
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.92), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            color: var(--craft-color);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 6px 14px rgba(166, 90, 86, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            transition: all .28s var(--ease);
        }

        .brand-mark:hover .brand-icon {
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: 0 0 20px rgba(196, 124, 120, 0.32), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            transform: scale(1.04);
        }

        .brand-icon svg {
            width: 18px;
            height: 18px;
        }

        .brand h2 {
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.015em;
        }

        .brand h2 span.brand-craft { color: var(--craft-color); }

        .brand .badge {
            padding: 4px 13px;
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            color: var(--rose-deep);
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: .06em;
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 0.95);
        }

        .header-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 14px;
        }

        /* SETTINGS DROPDOWN */
        .settings-dropdown { position: relative; }

        .settings-toggle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 10px 20px;
            border: 1.5px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.36);
            outline-offset: -1px;
            border-radius: 999px;
            color: var(--ink);
            background: rgba(255, 255, 255, 0.54);
            backdrop-filter: blur(14px) saturate(145%);
            -webkit-backdrop-filter: blur(14px) saturate(145%);
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 6px 16px rgba(59, 39, 36, 0.06), inset 0 1.5px 0 rgba(255, 255, 255, 0.96);
            transition: all .24s var(--ease);
        }

        .settings-toggle:hover,
        .settings-toggle[aria-expanded="true"] {
            color: var(--rose-darker);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            background: rgba(249, 226, 216, 0.78);
            box-shadow: 0 8px 20px rgba(196, 124, 120, 0.26), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        .settings-toggle svg {
            width: 17px;
            height: 17px;
            transition: transform .24s var(--ease);
        }

        .settings-toggle[aria-expanded="true"] svg {
            transform: rotate(180deg);
        }

        .settings-menu {
            position: absolute;
            top: calc(100% + 12px);
            right: 0;
            width: 228px;
            padding: 8px;
            background: linear-gradient(165deg, rgba(255, 255, 255, 0.84) 0%, rgba(255, 246, 242, 0.76) 100%);
            backdrop-filter: blur(22px) saturate(155%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 16px;
            box-shadow: var(--glow-card);
            opacity: 0;
            visibility: hidden;
            transform: translateY(-8px) scale(0.98);
            transition: opacity .22s var(--ease), visibility .22s var(--ease), transform .22s var(--ease);
            z-index: 100;
        }

        .settings-dropdown.open .settings-menu {
            opacity: 1;
            visibility: visible;
            transform: translateY(0) scale(1);
        }

        header .settings-menu a {
            display: flex;
            align-items: center;
            gap: 11px;
            width: 100%;
            padding: 12px;
            border-radius: 11px;
            color: var(--ink);
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: background .2s var(--ease), color .2s var(--ease), transform .2s var(--ease);
        }

        header .settings-menu a:hover {
            color: var(--rose-darker);
            background: rgba(249, 226, 216, 0.68);
            transform: translateX(2px);
        }

        .settings-menu svg {
            width: 18px;
            height: 18px;
            color: var(--rose-deep);
            flex: none;
        }

        header .header-actions .logout-btn {
            padding: 10px 22px;
            border: 1px solid rgba(255, 255, 255, 0.56);
            border-radius: 999px;
            color: #fff;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            box-shadow: 0 8px 18px rgba(166, 90, 86, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.52);
            transition: all .24s var(--ease);
        }

        header .header-actions .logout-btn:hover {
            color: #fff;
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.8);
            box-shadow: var(--glow-btn);
            transform: translateY(-1.5px);
        }

        /* MAIN */
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 48px var(--gutter) 68px;
        }

        /* LAYERED GLASS WELCOME ADMINISTRATOR CARD */
        .welcome {
            position: relative;
            overflow: hidden;
            margin-bottom: 38px;
            padding: 30px 34px;
            background:
                radial-gradient(circle at 90% 18%, rgba(216, 151, 146, 0.42), transparent 48%),
                radial-gradient(circle at 12% 85%, rgba(255, 255, 255, 0.65), transparent 52%),
                linear-gradient(135deg, rgba(249, 226, 216, 0.68) 0%, rgba(255, 246, 242, 0.54) 55%, rgba(255, 255, 255, 0.62) 100%);
            backdrop-filter: blur(22px) saturate(155%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);
            border: 1px solid rgba(255, 255, 255, 0.92);
            border-left: 5px solid var(--rose-deep);
            border-radius: 22px;
            box-shadow: 0 18px 40px rgba(166, 90, 86, 0.15), 0 0 32px rgba(196, 124, 120, 0.26), inset 0 1.5px 0 rgba(255, 255, 255, 0.96);
            animation: ccPanelRise .55s var(--ease) both;
            transition: transform .26s var(--ease), box-shadow .26s var(--ease), border-color .26s var(--ease);
        }

        .welcome::after {
            content: "";
            position: absolute;
            top: -55px;
            right: -45px;
            width: 190px;
            height: 190px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.55) 0%, rgba(216, 151, 146, 0.16) 65%, transparent 100%);
            pointer-events: none;
        }

        .welcome:hover {
            transform: translateY(-2px);
            border-color: rgba(255, 255, 255, 0.98);
            border-left-color: var(--rose-deep);
            box-shadow: 0 22px 46px rgba(166, 90, 86, 0.2), 0 0 38px rgba(196, 124, 120, 0.32), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .welcome h1 {
            font-family: var(--font-display);
            font-size: clamp(1.9rem, 4vw, 2.55rem);
            font-weight: 700;
            color: var(--ink-deep);
            line-height: 1.15;
            letter-spacing: -.015em;
            margin-bottom: 8px;
        }

        .welcome p {
            color: var(--rose-darker);
            font-size: 15.5px;
            font-weight: 500;
        }

        /* GENERAL STATISTICS */
        .stats {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 22px;
            margin-bottom: 46px;
        }

        .stat-card {
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            gap: 20px;
            background:
                radial-gradient(circle at 94% 12%, rgba(249, 226, 216, 0.65), transparent 46%),
                linear-gradient(155deg, var(--glass-bg-strong) 0%, var(--glass-bg) 55%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(150%);
            -webkit-backdrop-filter: blur(20px) saturate(150%);
            padding: 28px;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 20px;
            box-shadow: var(--shadow);
            animation: ccPanelRise .6s var(--ease) both;
            transition: transform .28s var(--ease), box-shadow .28s var(--ease), border-color .28s var(--ease), background .28s var(--ease);
        }

        .stat-card:hover {
            transform: translateY(-4px);
            background:
                radial-gradient(circle at 94% 12%, rgba(249, 226, 216, 0.82), transparent 50%),
                linear-gradient(155deg, rgba(255, 255, 255, 0.82) 0%, var(--glass-bg-mid) 55%, rgba(249, 226, 216, 0.62) 100%);
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .stat-card .icon {
            flex: none;
            display: grid;
            place-items: center;
            width: 60px;
            height: 60px;
            border-radius: 17px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), rgba(249, 226, 216, 0.72));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.95);
            box-shadow: 0 6px 16px rgba(166, 90, 86, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            color: var(--rose-deep);
            transition: transform .28s var(--ease), box-shadow .28s var(--ease);
        }

        .stat-card:hover .icon {
            transform: scale(1.06);
            box-shadow: 0 0 18px rgba(196, 124, 120, 0.28), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .stat-card .icon svg {
            width: 27px;
            height: 27px;
        }

        .stat-card h3 {
            color: var(--ink-soft);
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 5px;
        }

        .stat-card p {
            font-family: var(--font-display);
            font-size: 36px;
            font-weight: 700;
            color: var(--ink-deep);
            line-height: 1.1;
        }

        /* ORDERS OVERVIEW GLASS CONTAINER */
        .orders-overview {
            margin-bottom: 52px;
            padding: 32px;
            background:
                radial-gradient(circle at 88% 8%, rgba(249, 226, 216, 0.65), transparent 44%),
                linear-gradient(165deg, rgba(255, 255, 255, 0.48) 0%, rgba(255, 246, 242, 0.42) 100%);
            backdrop-filter: blur(18px) saturate(140%);
            -webkit-backdrop-filter: blur(18px) saturate(140%);
            border: 1px solid rgba(255, 255, 255, 0.85);
            outline: 1px solid rgba(196, 124, 120, 0.18);
            outline-offset: -1px;
            border-radius: 24px;
            box-shadow: 0 14px 36px rgba(59, 39, 36, 0.06), inset 0 1.5px 0 rgba(255, 255, 255, 0.9);
        }

        .orders-heading { margin-bottom: 30px; }

        .orders-heading h2 {
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 700;
            color: var(--ink-deep);
            margin-bottom: 5px;
        }

        .orders-heading p {
            color: var(--ink-soft);
            font-size: 14.5px;
        }

        .order-group { margin-bottom: 30px; }
        .order-group:last-child { margin-bottom: 0; }

        .group-heading {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .group-heading h3 {
            font-size: 15.5px;
            font-weight: 700;
            color: var(--ink-deep);
        }

        .group-line {
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, rgba(196, 124, 120, 0.5), rgba(255, 255, 255, 0.8), transparent);
        }

        /* ORDER GLASS CARDS */
        .order-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .order-stats.two-cards {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .order-card {
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            gap: 16px;
            background: linear-gradient(155deg, rgba(255, 255, 255, 0.72) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            padding: 22px;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 18px;
            box-shadow: var(--shadow);
            transition: transform .26s var(--ease), box-shadow .26s var(--ease), border-color .26s var(--ease), background .26s var(--ease);
        }

        .order-card:hover {
            transform: translateY(-4px);
            background: linear-gradient(155deg, rgba(255, 255, 255, 0.84) 0%, rgba(255, 252, 250, 0.66) 58%, rgba(249, 226, 216, 0.65) 100%);
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .order-card .order-icon {
            flex: none;
            width: 50px;
            height: 50px;
            display: grid;
            place-items: center;
            border-radius: 15px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), rgba(249, 226, 216, 0.72));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.95);
            color: var(--rose-deep);
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.1), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            transition: transform .26s var(--ease), box-shadow .26s var(--ease);
        }

        .order-card:hover .order-icon {
            transform: scale(1.06);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.26), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .order-card .order-icon svg {
            width: 24px;
            height: 24px;
        }

        .order-card h3 {
            font-size: 13.5px;
            font-weight: 500;
            color: var(--ink-soft);
            margin-bottom: 5px;
        }

        .order-card p {
            font-family: var(--font-display);
            font-size: 32px;
            font-weight: 700;
            color: var(--ink-deep);
            line-height: 1.1;
        }

        /* MANAGEMENT */
        .management { margin-top: 10px; }

        .section-title {
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 700;
            color: var(--ink-deep);
            margin-bottom: 6px;
        }

        .management-intro {
            color: var(--ink-soft);
            font-size: 14.5px;
            margin-bottom: 28px;
        }

        .management-group {
            margin-bottom: 34px;
            padding: 26px;
            background:
                radial-gradient(circle at 92% 10%, rgba(249, 226, 216, 0.58), transparent 45%),
                linear-gradient(165deg, rgba(255, 255, 255, 0.52) 0%, rgba(255, 246, 242, 0.44) 100%);
            backdrop-filter: blur(20px) saturate(145%);
            -webkit-backdrop-filter: blur(20px) saturate(145%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 22px;
            box-shadow: var(--shadow), 0 0 24px rgba(196, 124, 120, 0.12);
        }

        .management-group:last-child { margin-bottom: 0; }

        .management-heading {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
        }

        .management-heading h3 {
            font-size: 16px;
            font-weight: 700;
            color: var(--ink-deep);
            white-space: nowrap;
        }

        .management-heading .heading-line {
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, rgba(196, 124, 120, 0.5), rgba(255, 255, 255, 0.85), transparent);
        }

        .management-heading-icon {
            display: grid;
            place-items: center;
            width: 38px;
            height: 38px;
            flex: none;
            border-radius: 12px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), rgba(249, 226, 216, 0.72));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.95);
            color: var(--rose-deep);
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.1), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .management-heading-icon svg {
            width: 19px;
            height: 19px;
        }

        .menu {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .menu-card {
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.68), transparent 46%),
                linear-gradient(155deg, rgba(255, 255, 255, 0.76) 0%, var(--glass-bg) 60%, var(--glass-blush) 100%);
            backdrop-filter: blur(18px) saturate(145%);
            -webkit-backdrop-filter: blur(18px) saturate(145%);
            padding: 28px;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 18px;
            box-shadow: 0 8px 24px rgba(59, 39, 36, 0.06), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
            min-height: 245px;
            transition: transform .3s var(--ease), box-shadow .3s var(--ease), border-color .3s var(--ease), background .3s var(--ease);
        }

        .menu-card:hover {
            transform: translateY(-4px);
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.85), transparent 50%),
                linear-gradient(155deg, rgba(255, 255, 255, 0.86) 0%, rgba(255, 252, 250, 0.66) 60%, rgba(249, 226, 216, 0.64) 100%);
            box-shadow: var(--glow-card);
            border-color: rgba(255, 255, 255, 0.98);
        }

        .menu-icon {
            display: grid;
            place-items: center;
            width: 54px;
            height: 54px;
            border-radius: 16px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.92), rgba(249, 226, 216, 0.74));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.96);
            color: var(--rose-deep);
            margin-bottom: 18px;
            box-shadow: 0 6px 14px rgba(166, 90, 86, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            transition: transform .28s var(--ease), box-shadow .28s var(--ease);
        }

        .menu-card:hover .menu-icon {
            transform: scale(1.06);
            box-shadow: 0 0 18px rgba(196, 124, 120, 0.28), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .menu-icon svg {
            width: 26px;
            height: 26px;
        }

        .menu-card h3 {
            font-family: var(--font-display);
            font-size: 22px;
            font-weight: 700;
            color: var(--ink-deep);
            margin-bottom: 10px;
        }

        .menu-card p {
            color: var(--ink-soft);
            font-size: 15px;
            line-height: 1.65;
            margin-bottom: 24px;
        }

        .menu-card a {
            margin-top: auto;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.56);
            padding: 12px 24px;
            border-radius: 999px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 8px 18px rgba(166, 90, 86, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.52);
            transition: all .24s var(--ease);
        }

        .menu-card a:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.8);
            box-shadow: var(--glow-btn);
            transform: translateY(-2px);
        }

        .menu-card a span {
            font-size: 17px;
            line-height: 1;
            transition: transform .22s var(--ease);
        }

        .menu-card a:hover span { transform: translateX(4px); }

        .payment-note {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), rgba(249, 226, 216, 0.72));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.95);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            color: var(--rose-darker);
            padding: 8px 15px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 20px;
            box-shadow: 0 4px 14px rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.96);
        }

        .payment-note svg {
            width: 17px;
            height: 17px;
            flex: none;
        }

        /* RESPONSIVE */
        @media (max-width: 1000px) {
            .order-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .menu { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        @media (max-width: 760px) {
            .stats { grid-template-columns: 1fr; }

            .order-stats,
            .order-stats.two-cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            header {
                padding: 14px 6%;
                flex-wrap: wrap;
            }

            .header-actions {
                margin-left: auto;
                gap: 10px;
            }

            .container { padding: 36px 6% 48px; }
            .welcome { padding: 22px; }
            .orders-overview { padding: 22px; }
            .management-group { padding: 18px; }
            .menu-card { min-height: 225px; }
        }

        @media (max-width: 520px) {
            .order-stats,
            .order-stats.two-cards,
            .menu {
                grid-template-columns: 1fr;
            }

            .stat-card,
            .order-card {
                padding: 22px;
            }

            .orders-overview {
                padding: 18px;
                border-radius: 18px;
            }

            .orders-heading {
                align-items: flex-start;
                flex-direction: column;
                gap: 4px;
            }

            .header-actions {
                width: 100%;
                justify-content: flex-start;
                gap: 10px;
            }

            .settings-toggle {
                padding: 9px 16px;
                font-size: 13px;
            }

            header .header-actions .logout-btn {
                padding: 9px 16px;
                font-size: 13px;
            }

            .settings-menu {
                right: auto;
                left: 0;
            }

            .group-heading h3,
            .management-heading h3 {
                font-size: 15px;
            }

            .management-group {
                padding: 15px;
                margin-bottom: 24px;
            }

            .management-heading { gap: 9px; }

            .management-heading-icon {
                width: 32px;
                height: 32px;
            }

            .menu-card {
                padding: 23px;
                min-height: auto;
            }
        }

        @media (max-width: 420px) {
            .brand .badge { display: none; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation: none !important;
                transition-duration: .01ms !important;
            }
        }
    </style>
</head>
<body>

<header>
    <div class="brand">
        <div class="brand-mark">
            <span class="brand-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3v3" />
                    <path d="M12 6c-1.1 0-2 .7-2 1.6 0 .5.2.9.5 1.4" />
                    <path d="M5 12h14a2 2 0 0 1 2 2v5H3v-5a2 2 0 0 1 2-2Z" />
                    <path d="M3 16c1.5 0 2.5-1 4-1s2.5 1 4 1 2.5-1 4-1 2.5 1 4 1 2-.5 2-1" />
                    <path d="M3 19h18" />
                </svg>
            </span>
            <h2>Cake<span class="brand-craft">Craft</span></h2>
        </div>
        <span class="badge">ADMIN</span>
    </div>

    <div class="header-actions">
        <div class="settings-dropdown" id="settingsDropdown">
            <button type="button" class="settings-toggle" id="settingsToggle"
                    aria-expanded="false" aria-haspopup="true" aria-controls="settingsMenu">
                Settings
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m6 9 6 6 6-6"/>
                </svg>
            </button>

            <div class="settings-menu" id="settingsMenu">
                <a href="contact.php">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <path d="m3 7 9 6 9-6"/>
                    </svg>
                    Contact Settings
                </a>

                <a href="account_settings.php">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M5 21a7 7 0 0 1 14 0"/>
                        <path d="m19 8 1.5 1.5L23 7"/>
                    </svg>
                    Account Settings
                </a>
            </div>
        </div>

        <a href="logout.php" class="logout-btn">Logout</a>
    </div>
</header>

<div class="container">

    <!-- WELCOME -->
    <div class="welcome">
        <h1>Welcome, <?php echo htmlspecialchars($_SESSION["admin_name"]); ?></h1>
        <p>Manage your CakeCraft website from your admin dashboard.</p>
    </div>

    <!-- GENERAL STATISTICS -->
    <div class="stats">

        <div class="stat-card">
            <div class="icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 20v-7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v7"/>
                    <path d="M4 16c1.5 1.2 3 1.2 4 0 1 1.2 3 1.2 4 0 1.2 1.2 3 0 4 0 .5.5 1 .8 2 .8"/>
                    <path d="M12 11V8"/>
                    <path d="M12 5.5c.9-.9.9-1.6 0-2.5-.9.9-.9 1.6 0 2.5z"/>
                </svg>
            </div>
            <div>
                <h3>Total cakes</h3>
                <p><?php echo number_format($total_cakes); ?></p>
            </div>
        </div>

        <div class="stat-card">
            <div class="icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="9" cy="8" r="3.5"/>
                    <path d="M2.5 20a6.5 6.5 0 0 1 13 0"/>
                    <path d="M16 4.7a3.5 3.5 0 0 1 0 6.6M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>
                </svg>
            </div>
            <div>
                <h3>Total customers</h3>
                <p><?php echo number_format($total_customers); ?></p>
            </div>
        </div>

    </div>

    <!-- ORDERS OVERVIEW -->
    <div class="orders-overview">
        <div class="orders-heading">
            <h2>Orders Overview</h2>
            <p>Regular orders and customized cake requests</p>
        </div>

        <!-- ORDER SUMMARY -->
        <div class="order-group">
            <div class="group-heading">
                <h3>Order Summary</h3>
                <div class="group-line"></div>
            </div>

            <div class="order-stats">

                <div class="order-card">
                    <div class="order-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="5" y="4" width="14" height="17" rx="2"/>
                            <path d="M9 4.5h6v2H9z"/>
                            <path d="M9 12h6M9 16h4"/>
                        </svg>
                    </div>
                    <div>
                        <h3>Total Orders</h3>
                        <p><?php echo number_format($total_orders); ?></p>
                    </div>
                </div>

                <div class="order-card">
                    <div class="order-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="M12 7v5l3 3"/>
                        </svg>
                    </div>
                    <div>
                        <h3>Pending</h3>
                        <p><?php echo number_format($total_pending); ?></p>
                    </div>
                </div>

                <div class="order-card">
                    <div class="order-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="m8 12 2.5 2.5L16 9"/>
                        </svg>
                    </div>
                    <div>
                        <h3>Approved</h3>
                        <p><?php echo number_format($total_approved); ?></p>
                    </div>
                </div>

            </div>
        </div>

        <!-- IN PROGRESS -->
        <div class="order-group">
            <div class="group-heading">
                <h3>In Progress</h3>
                <div class="group-line"></div>
            </div>

            <div class="order-stats two-cards">

                <div class="order-card">
                    <div class="order-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 7h18l-2 13H5L3 7z"/>
                            <path d="M8 7V5a4 4 0 0 1 8 0v2"/>
                            <path d="M9 13h6"/>
                        </svg>
                    </div>
                    <div>
                        <h3>Ready for Pickup</h3>
                        <p><?php echo number_format($total_ready_pickup); ?></p>
                    </div>
                </div>

                <div class="order-card">
                    <div class="order-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 5h11v12H3z"/>
                            <path d="M14 9h4l3 4v4h-7z"/>
                            <circle cx="7.5" cy="18" r="2"/>
                            <circle cx="17.5" cy="18" r="2"/>
                        </svg>
                    </div>
                    <div>
                        <h3>Out for Delivery</h3>
                        <p><?php echo number_format($total_out_delivery); ?></p>
                    </div>
                </div>

            </div>
        </div>

        <!-- ORDER RESULTS -->
        <div class="order-group">
            <div class="group-heading">
                <h3>Order Results</h3>
                <div class="group-line"></div>
            </div>

            <div class="order-stats two-cards">

                <div class="order-card">
                    <div class="order-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12.5 9.5 17 19 7"/>
                            <path d="M21 12a9 9 0 1 1-9-9"/>
                        </svg>
                    </div>
                    <div>
                        <h3>Completed</h3>
                        <p><?php echo number_format($total_completed); ?></p>
                    </div>
                </div>

                <div class="order-card">
                    <div class="order-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <path d="m9 9 6 6m0-6-6 6"/>
                        </svg>
                    </div>
                    <div>
                        <h3>Cancelled</h3>
                        <p><?php echo number_format($total_cancelled); ?></p>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- MANAGEMENT -->
    <section class="management" aria-labelledby="managementTitle">
        <h2 class="section-title" id="managementTitle">Management</h2>
        <p class="management-intro">Access and manage the main areas of your CakeCraft website.</p>

        <!-- WEBSITE MANAGEMENT -->
        <div class="management-group">
            <div class="management-heading">
                <span class="management-heading-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="4" width="18" height="16" rx="2"/>
                        <path d="M3 9h18M8 4v5"/>
                    </svg>
                </span>
                <h3>Website Management</h3>
                <div class="heading-line"></div>
            </div>

            <div class="menu">
                <div class="menu-card">
                    <div class="menu-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 7h16M4 12h16M4 17h10"/>
                        </svg>
                    </div>
                    <h3>Manage Cakes</h3>
                    <p>Add, view, update, or archive cakes in your CakeCraft menu.</p>
                    <a href="manage_cakes.php">Manage Cakes <span>→</span></a>
                </div>

                <div class="menu-card">
                    <div class="menu-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="9" cy="8" r="3.5"/>
                            <path d="M2.5 20a6.5 6.5 0 0 1 13 0"/>
                            <path d="M16 4.7a3.5 3.5 0 0 1 0 6.6M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>
                        </svg>
                    </div>
                    <h3>Customers</h3>
                    <p>View registered customer accounts and order activity.</p>
                    <a href="customers.php">Customers <span>→</span></a>
                </div>
            </div>
        </div>

        <!-- ORDER MANAGEMENT -->
        <div class="management-group">
            <div class="management-heading">
                <span class="management-heading-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/>
                        <path d="M3 6h18"/>
                        <path d="M16 10a4 4 0 0 1-8 0"/>
                    </svg>
                </span>
                <h3>Order Management</h3>
                <div class="heading-line"></div>
            </div>

            <div class="menu">
                <div class="menu-card">
                    <div class="menu-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="4" y="4" width="16" height="16" rx="2"/>
                            <path d="M8 9h8M8 13h8M8 17h5"/>
                        </svg>
                    </div>
                    <h3>Manage Orders</h3>
                    <p>Review, approve, update progress, or manage regular orders and custom cake requests.</p>
                    <a href="orders.php">Manage Orders <span>→</span></a>
                </div>

                <div class="menu-card">
                    <div class="menu-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 8v13H3V8"/>
                            <path d="M1 3h22v5H1z"/>
                            <path d="M10 12h4"/>
                        </svg>
                    </div>
                    <h3>Archived Orders</h3>
                    <p>Review archived orders and custom cake records for reference.</p>
                    <a href="archive_orders.php">Archived Orders <span>→</span></a>
                </div>
            </div>
        </div>

        <!-- PAYMENT MANAGEMENT -->
        <div class="management-group">
            <div class="management-heading">
                <span class="management-heading-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="2" y="5" width="20" height="14" rx="2"/>
                        <path d="M2 10h20"/>
                    </svg>
                </span>
                <h3>Payment Management</h3>
                <div class="heading-line"></div>
            </div>

            <div class="menu">
                <div class="menu-card">
                    <div class="menu-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="2" y="5" width="20" height="14" rx="2"/>
                            <path d="M2 10h20"/>
                        </svg>
                    </div>
                    <h3>Verify Payments</h3>
                    <p>Check uploaded payment proofs and verify customer payments for orders.</p>
                    <?php if ($total_pending_payments > 0): ?>
                        <div class="payment-note">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"/>
                                <path d="M12 8v4M12 16h.01"/>
                            </svg>
                            <?php echo number_format($total_pending_payments); ?> pending verification
                        </div>
                    <?php endif; ?>
                    <a href="verify_payments.php">Verify Payments <span>→</span></a>
                </div>

                <div class="menu-card">
                    <div class="menu-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="2" y="5" width="20" height="14" rx="2"/>
                            <path d="M12 9v6M9 12h6"/>
                        </svg>
                    </div>
                    <h3>Payment Settings</h3>
                    <p>Manage GCash details, QR code, and payment instructions.</p>
                    <a href="payment_settings.php">Payment Settings <span>→</span></a>
                </div>
            </div>
        </div>
    </section>

</div>

<script>
(function () {
    const dropdown = document.getElementById("settingsDropdown");
    const toggle = document.getElementById("settingsToggle");
    const menu = document.getElementById("settingsMenu");

    if (!dropdown || !toggle || !menu) return;

    function closeMenu() {
        dropdown.classList.remove("open");
        toggle.setAttribute("aria-expanded", "false");
    }

    toggle.addEventListener("click", function (e) {
        e.stopPropagation();
        const isOpen = dropdown.classList.toggle("open");
        toggle.setAttribute("aria-expanded", isOpen ? "true" : "false");
    });

    document.addEventListener("click", function (e) {
        if (!dropdown.contains(e.target)) {
            closeMenu();
        }
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") {
            closeMenu();
        }
    });
})();
</script>
</body>
</html>