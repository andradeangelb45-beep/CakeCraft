<?php
session_start();
require_once "../database.php";

// Check customer login
if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

$customer_id = (int) $_SESSION["customer_id"];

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

// Cake categories available for filtering
$categories = [
    "Birthday Cake",
    "Wedding Cake",
    "Christening Cake",
    "Cupcakes",
    "Bento Cake",
    "All-Occasion Cakes"
];

$selected_category = trim($_GET["category"] ?? "");

if (!in_array($selected_category, $categories, true)) {
    $selected_category = "";
}

// ==========================================
// GET AVAILABLE CAKES
// EXCLUDE ARCHIVED CAKES
// ==========================================

if ($selected_category !== "") {

    $stmt = $conn->prepare("
        SELECT *
        FROM cake_options
        WHERE category = ?
        AND archived_at IS NULL
        ORDER BY id DESC
    ");

    if (!$stmt) {
        die("Error preparing cake query: " . $conn->error);
    }

    $stmt->bind_param("s", $selected_category);
    $stmt->execute();

    $result = $stmt->get_result();

} else {

    $sql = "
        SELECT *
        FROM cake_options
        WHERE archived_at IS NULL
        ORDER BY id DESC
    ";

    $result = $conn->query($sql);

}

if (!$result) {
    die("Error loading cakes: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Our Cakes | CakeCraft</title>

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
            --line-glow: rgba(196, 124, 120, 0.56);
            --glow-card: 0 24px 52px rgba(59, 39, 36, 0.13), 0 0 34px rgba(196, 124, 120, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.3), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --gutter: max(6%, calc((100vw - 1180px) / 2));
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
            line-height: 1.6;
            background:
                radial-gradient(circle at 8% 10%, rgba(250, 224, 213, 0.92), transparent 42%),
                radial-gradient(circle at 92% 16%, rgba(216, 151, 146, 0.32), transparent 46%),
                radial-gradient(circle at 78% 64%, rgba(250, 224, 213, 0.78), transparent 44%),
                radial-gradient(circle at 16% 84%, rgba(236, 210, 200, 0.78), transparent 46%),
                var(--bg);
            color: var(--ink);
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

        header,
        section.page-heading,
        section.catalog,
        footer {
            position: relative;
            z-index: 1;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 8px;
        }

        /* Frosted Glass Navigation */
        header {
            position: sticky;
            top: 0;
            z-index: 50;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 14px var(--gutter);
            background: linear-gradient(180deg, rgba(255, 253, 251, 0.72) 0%, rgba(255, 245, 240, 0.58) 100%);
            -webkit-backdrop-filter: blur(24px) saturate(165%);
            backdrop-filter: blur(24px) saturate(165%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.88);
            box-shadow: 0 12px 32px rgba(59, 39, 36, 0.08), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.95);
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--ink-deep);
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
            letter-spacing: -0.015em;
            color: var(--ink-deep);
        }

        .logo span.brand-craft {
            color: var(--craft-color);
        }

        nav {
            display: flex;
            align-items: center;
            gap: 28px;
        }

        nav a {
            position: relative;
            color: var(--ink);
            text-decoration: none;
            font-size: 15px;
            font-weight: 500;
            padding: 6px 2px;
            transition: color .2s var(--ease);
        }

        nav a::after {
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

        nav a:hover,
        nav a.active {
            color: var(--rose-deep);
            font-weight: 600;
        }

        nav a:hover::after,
        nav a.active::after {
            transform: scaleX(1);
        }

        nav a.logout {
            padding: 9px 20px;
            border: 1.5px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.96);
            transition: all .22s var(--ease);
        }

        nav a.logout::after {
            display: none;
        }

        nav a.logout:hover {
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

        .notification-link::after {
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

        /* Glass Page Heading Banner */
        .page-heading {
            position: relative;
            overflow: hidden;
            padding: 64px var(--gutter) 56px;
            background:
                radial-gradient(circle at 86% 24%, rgba(250, 224, 213, 0.92), transparent 52%),
                radial-gradient(circle at 15% 82%, rgba(216, 151, 146, 0.22), transparent 48%),
                linear-gradient(180deg, rgba(255, 252, 250, 0.68) 0%, rgba(250, 224, 213, 0.56) 100%);
            backdrop-filter: blur(18px) saturate(150%);
            -webkit-backdrop-filter: blur(18px) saturate(150%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.88);
            box-shadow: 0 10px 28px rgba(59, 39, 36, 0.05), inset 0 -1px 0 rgba(196, 124, 120, 0.16);
        }

        .page-heading h1 {
            font-family: var(--font-display);
            font-size: clamp(2rem, 4.4vw, 3rem);
            font-weight: 700;
            line-height: 1.15;
            letter-spacing: -0.015em;
            color: var(--ink-deep);
            margin-bottom: 14px;
            animation: ccPanelRise .5s var(--ease) both;
        }

        .page-heading p {
            color: var(--ink-soft);
            font-size: 17px;
            line-height: 1.7;
            max-width: 540px;
            animation: ccPanelRise .6s var(--ease) both;
        }

        /* Catalog */
        .catalog {
            flex: 1;
            padding: 56px var(--gutter) 24px;
        }

        .catalog h2 {
            font-family: var(--font-display);
            font-size: 26px;
            font-weight: 700;
            color: var(--ink-deep);
            margin-bottom: 8px;
        }

        .catalog-description {
            color: var(--ink-soft);
            margin-bottom: 24px;
        }

        /* Glass Category Filter Pills */
        .category-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 32px;
        }

        .category-filter {
            display: inline-block;
            padding: 9px 18px;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.58);
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);
            color: var(--ink-soft);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.96);
            transition: all .22s var(--ease);
        }

        .category-filter:hover {
            background: rgba(250, 224, 213, 0.78);
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            color: var(--rose-darker);
            box-shadow: 0 6px 16px rgba(196, 124, 120, 0.2), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        .category-filter.active {
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.94), rgba(166, 90, 86, 0.98));
            border-color: rgba(255, 255, 255, 0.65);
            outline-color: rgba(166, 90, 86, 0.45);
            color: #fff;
            box-shadow: 0 8px 18px rgba(166, 90, 86, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.45);
        }

        .cake-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 32px;
        }

        /* Layered Glass Cake Cards */
        .cake-card {
            display: flex;
            flex-direction: column;
            background:
                radial-gradient(circle at 90% 62%, rgba(250, 224, 213, 0.74), transparent 52%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(22px) saturate(155%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: var(--shadow);
            animation: ccPanelRise .55s var(--ease) both;
            transition: transform .28s var(--ease), box-shadow .28s var(--ease), border-color .28s var(--ease), background .28s var(--ease);
        }

        .cake-card:hover {
            transform: translateY(-5px);
            background:
                radial-gradient(circle at 90% 62%, rgba(250, 224, 213, 0.88), transparent 55%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.68) 100%);
            box-shadow: var(--glow-card);
            border-color: rgba(255, 255, 255, 1);
        }

        .cake-image {
            position: relative;
            width: 100%;
            height: 250px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.72), rgba(250, 224, 213, 0.78));
            display: flex;
            justify-content: center;
            align-items: center;
            overflow: hidden;
            border-bottom: 1px solid rgba(255, 255, 255, 0.88);
            box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.16);
        }

        .cake-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform .5s var(--ease);
        }

        .cake-card:hover .cake-image img {
            transform: scale(1.04);
        }

        .no-image {
            color: var(--rose-deep);
            font-size: 14px;
            font-weight: 500;
            text-align: center;
            padding: 0 20px;
        }

        .cake-info {
            display: flex;
            flex-direction: column;
            flex: 1;
            padding: 26px;
        }

        .cake-info h3 {
            font-family: var(--font-display);
            font-size: 22px;
            font-weight: 700;
            line-height: 1.3;
            color: var(--ink-deep);
            margin-bottom: 8px;
        }

        .cake-category {
            display: inline-block;
            align-self: flex-start;
            margin-bottom: 12px;
            padding: 5px 12px;
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.82), rgba(250, 224, 213, 0.76));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.98);
            color: var(--rose-deep);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .02em;
        }

        /* Cake flavor */
        .cake-flavor {
            color: var(--ink-soft);
            font-size: 14px;
            line-height: 1.5;
            margin: -2px 0 12px;
        }

        .cake-flavor strong {
            color: var(--ink);
            font-weight: 700;
        }

        .cake-description {
            color: var(--ink-soft);
            font-size: 15px;
            line-height: 1.65;
            margin-bottom: 18px;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .cake-price {
            margin-top: auto;
            margin-bottom: 20px;
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 700;
            color: var(--rose-deep);
        }

        .cake-price small {
            display: block;
            font-family: var(--font-body);
            font-size: 12px;
            font-weight: 500;
            color: var(--ink-soft);
            margin-bottom: 2px;
        }

        .cake-button {
            display: block;
            text-align: center;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.54);
            color: #fff;
            padding: 13px;
            border-radius: 999px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
            transition: all .24s var(--ease);
        }

        .cake-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            box-shadow: var(--glow-btn);
            transform: translateY(-1.5px);
        }

        /* Glass Empty state */
        .empty-state {
            background:
                radial-gradient(circle at 85% 20%, rgba(250, 224, 213, 0.74), transparent 52%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(150%);
            -webkit-backdrop-filter: blur(20px) saturate(150%);
            border: 1.5px dashed rgba(196, 124, 120, 0.55);
            border-radius: 20px;
            padding: 64px 24px;
            text-align: center;
            margin-top: 25px;
            box-shadow: var(--shadow);
        }

        .empty-state h3 {
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 700;
            color: var(--ink-deep);
            margin-bottom: 10px;
        }

        .empty-state p {
            color: var(--ink-soft);
            max-width: 420px;
            margin: 0 auto;
        }

        /* Frosted Glass Footer */
        footer {
            padding: 28px 20px 36px;
            margin-top: 40px;
            border-top: 1px solid rgba(255, 255, 255, 0.88);
            text-align: center;
            color: var(--ink-soft);
            font-size: 14px;
            box-shadow: 0 -8px 24px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(196, 124, 120, 0.16);
            background: linear-gradient(180deg, rgba(255, 253, 251, 0.62) 0%, rgba(250, 224, 213, 0.56) 100%);
            backdrop-filter: blur(18px) saturate(150%);
            -webkit-backdrop-filter: blur(18px) saturate(150%);
        }

        @media (max-width: 1000px) {
            .cake-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 700px) {
            header {
                flex-direction: column;
                gap: 12px;
                padding: 14px 6%;
            }

            nav {
                flex-wrap: wrap;
                justify-content: center;
                gap: 8px 20px;
            }

            .page-heading {
                padding: 44px 6% 40px;
            }

            .catalog {
                padding: 40px 6% 16px;
            }

            .cake-grid {
                grid-template-columns: 1fr;
            }

            .cake-image {
                height: 230px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            html {
                scroll-behavior: auto;
            }

            *, *::before, *::after {
                animation: none !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>

<body>

<header>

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

    <nav>
        <a href="dashboard.php">Home</a>

        <a href="cakes.php" class="active" aria-current="page">
            Cakes
        </a>

        <a href="my_orders.php">
            My Orders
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

</header>

<section class="page-heading">

    <h1>Our cakes</h1>

    <p>
        Discover our delicious cake selections
        and find the perfect cake for your celebration.
    </p>

</section>

<section class="catalog">

    <h2>Available cakes</h2>

    <p class="catalog-description">
        Choose from our collection of cakes made for your special moments.
    </p>

    <div class="category-filters" aria-label="Filter cakes by category">

        <a class="category-filter <?php echo $selected_category === "" ? "active" : ""; ?>"
           href="cakes.php"
           <?php echo $selected_category === "" ? 'aria-current="page"' : ""; ?>>
            All Cakes
        </a>

        <?php foreach ($categories as $filter_category): ?>

            <a class="category-filter <?php echo $selected_category === $filter_category ? "active" : ""; ?>"
               href="cakes.php?category=<?php echo urlencode($filter_category); ?>"
               <?php echo $selected_category === $filter_category ? 'aria-current="page"' : ""; ?>>

                <?php echo htmlspecialchars($filter_category); ?>

            </a>

        <?php endforeach; ?>

    </div>

    <?php if ($result->num_rows > 0): ?>

        <div class="cake-grid">

            <?php while ($cake = $result->fetch_assoc()): ?>

                <?php
                    $image = !empty($cake["image"])
                        ? "../assets/images/" . rawurlencode(basename($cake["image"]))
                        : "";

                    $category = trim($cake["category"] ?? "");

                    if ($category === "") {
                        $category = "Uncategorized";
                    }

                    // Get cake flavor
                    $flavor = trim($cake["flavor"] ?? "");

                    if ($flavor === "") {
                        $flavor = "Not specified";
                    }
                ?>

                <div class="cake-card">

                    <div class="cake-image">

                        <?php if (!empty($image)): ?>

                            <img
                                src="<?php echo htmlspecialchars($image); ?>"
                                alt="<?php echo htmlspecialchars($cake["cake_name"]); ?>"
                                loading="lazy"
                                onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">

                            <div class="no-image" style="display:none;">
                                Cake image unavailable
                            </div>

                        <?php else: ?>

                            <div class="no-image">
                                Cake image coming soon
                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="cake-info">

                        <h3>
                            <?php echo htmlspecialchars($cake["cake_name"]); ?>
                        </h3>

                        <span class="cake-category">
                            <?php echo htmlspecialchars($category); ?>
                        </span>

                        <p class="cake-flavor">
                            <strong>Flavor:</strong>
                            <?php echo htmlspecialchars($flavor); ?>
                        </p>

                        <p class="cake-description">
                            <?php echo htmlspecialchars(
                                $cake["description"] ?? "A delicious cake for your special occasion."
                            ); ?>
                        </p>

                        <div class="cake-price">
                            <small>Base price</small>
                            ₱<?php echo number_format((float)$cake["base_price"], 2); ?>
                        </div>

                        <a href="customize.php?cake_id=<?php echo (int)$cake["id"]; ?>"
                           class="cake-button">
                            Customize this cake
                        </a>

                    </div>

                </div>

            <?php endwhile; ?>

        </div>

    <?php else: ?>

        <div class="empty-state">

            <h3>
                <?php echo $selected_category !== "" ? "No cakes in this category yet" : "No cakes available yet"; ?>
            </h3>

            <p>

                <?php if ($selected_category !== ""): ?>

                    There are currently no <?php echo htmlspecialchars($selected_category); ?> options available. Please check another category.

                <?php else: ?>

                    Our cake collection is currently being prepared. Please check back soon!

                <?php endif; ?>

            </p>

        </div>

    <?php endif; ?>

</section>

<footer>

    <p>&copy; <?php echo date("Y"); ?> CakeCraft. All rights reserved.</p>

</footer>

</body>
</html>