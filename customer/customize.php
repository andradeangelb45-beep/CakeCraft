<?php
session_start();
require_once "../database.php";

// Check customer login
if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

// Get selected cake ID
$cake_id = isset($_GET["cake_id"]) ? (int)$_GET["cake_id"] : 0;

if ($cake_id <= 0) {
    header("Location: cakes.php");
    exit();
}

// Get cake information including category and flavor
// Exclude archived cakes
$stmt = $conn->prepare(
    "SELECT id, cake_name, category, flavor, description, image
     FROM cake_options
     WHERE id = ? AND archived_at IS NULL"
);

$stmt->bind_param("i", $cake_id);
$stmt->execute();

$cake = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$cake) {
    header("Location: cakes.php");
    exit();
}

// Get ALL available sizes and prices for this cake
$size_stmt = $conn->prepare(
    "SELECT id, size_name, price
     FROM cake_sizes
     WHERE cake_id = ?
     ORDER BY id ASC"
);

$size_stmt->bind_param("i", $cake_id);
$size_stmt->execute();

$sizes = $size_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$size_stmt->close();

// Re-index array
$sizes = array_values($sizes);

$image_path = "../assets/images/" . $cake["image"];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customize Cake | CakeCraft</title>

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
            --line-strong: #e0cbc3;
            --line-glow: rgba(196, 124, 120, 0.56);
            --glow-card: 0 24px 52px rgba(59, 39, 36, 0.13), 0 0 34px rgba(196, 124, 120, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.32), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --gutter: max(6%, calc((100vw - 1180px) / 2));
            --shadow: 0 14px 36px rgba(59, 39, 36, 0.08), 0 0 22px rgba(196, 124, 120, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.94);
            --ease: cubic-bezier(.22, .7, .2, 1);
        }

        @keyframes ccCardRise {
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
        div.container {
            position: relative;
            z-index: 1;
        }

        body.image-modal-open {
            overflow: hidden;
        }

        h1, h2, h3, h4 {
            font-family: var(--font-display);
            color: var(--ink-deep);
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 8px;
        }

        /* FROSTED GLASS HEADER */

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
            gap: 30px;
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

        /* CONTENT */

        .container {
            max-width: 1180px;
            margin: 0 auto;
            padding: 40px 24px 72px;
        }

        .back {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 22px;
            padding: 7px 14px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.58);
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            color: var(--rose-deep);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.96);
            transition: all .22s var(--ease);
        }

        .back:hover {
            background: rgba(250, 224, 213, 0.78);
            color: var(--rose-darker);
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateX(-2px);
        }

        /* LAYERED GLASS CONTENT PANEL */

        .content {
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            gap: 56px;
            align-items: start;
            background:
                radial-gradient(circle at 92% 14%, rgba(250, 224, 213, 0.74), transparent 50%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(22px) saturate(155%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);
            padding: 36px;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 24px;
            box-shadow: var(--glow-card);
            animation: ccCardRise .5s var(--ease) both;
        }

        .image-col {
            position: sticky;
            top: 96px;
        }

        .cake-image {
            width: 100%;
            height: 480px;
            object-fit: cover;
            border-radius: 18px;
            border: 1.5px solid rgba(255, 255, 255, 0.96);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            display: block;
            box-shadow: var(--shadow);
            cursor: zoom-in;
            transition: transform .35s var(--ease), box-shadow .35s var(--ease), border-color .35s var(--ease);
        }

        .image-col:hover .cake-image {
            transform: scale(1.012);
            border-color: rgba(255, 255, 255, 1);
            box-shadow: 0 18px 38px rgba(59, 39, 36, 0.14), 0 0 22px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .image-col > p {
            display: grid;
            place-items: center;
            height: 320px;
            border-radius: 18px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.68), rgba(250, 224, 213, 0.72));
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border: 1px solid rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(196, 124, 120, 0.22);
            outline-offset: -1px;
            color: var(--rose-deep);
            font-weight: 500;
            box-shadow: var(--shadow);
        }

        .cake-category-pill {
            display: inline-block;
            margin-bottom: 10px;
            padding: 5px 13px;
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.76), rgba(250, 224, 213, 0.78));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.94);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            color: var(--rose-deep);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .02em;
            box-shadow: 0 3px 10px rgba(166, 90, 86, 0.08), inset 0 1px 0 rgba(255, 255, 255, 1);
        }

        /* CAKE FLAVOR */

        .cake-flavor {
            color: var(--ink-soft);
            font-size: 15px;
            margin: 0 0 12px;
        }

        .cake-flavor strong {
            color: var(--rose-deep);
            font-weight: 700;
        }

        .cake-info h1 {
            font-family: var(--font-display);
            font-size: clamp(1.9rem, 3.4vw, 2.6rem);
            font-weight: 700;
            line-height: 1.15;
            letter-spacing: -0.015em;
            margin-bottom: 14px;
        }

        .description {
            color: var(--ink-soft);
            font-size: 16px;
            line-height: 1.75;
            margin-bottom: 32px;
            padding-bottom: 28px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: 0 1px 0 rgba(196, 124, 120, 0.14);
        }

        .section-title {
            font-family: var(--font-display);
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 16px;
        }

        /* GLASS SIZE OPTIONS */

        .size-option {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            border-radius: 16px;
            padding: 16px 18px;
            margin-bottom: 12px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: border-color .22s var(--ease), outline-color .22s var(--ease), background .22s var(--ease), box-shadow .22s var(--ease), transform .22s var(--ease);
        }

        .size-option:hover {
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            background: rgba(255, 255, 255, 0.74);
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(196, 124, 120, 0.14), inset 0 1px 0 rgba(255, 255, 255, 1);
        }

        .size-option:has(input:checked) {
            border-color: rgba(255, 255, 255, 1);
            outline: 1.5px solid var(--rose-deep);
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), rgba(250, 224, 213, 0.72));
            box-shadow: 0 0 0 3px rgba(196, 124, 120, 0.22), 0 10px 22px rgba(166, 90, 86, 0.16), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .size-option:has(input:focus-visible) {
            box-shadow: var(--glow-focus);
        }

        .size-option > span:first-child {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .size-option input {
            width: 20px;
            height: 20px;
            accent-color: var(--rose-deep);
            margin: 0;
            cursor: pointer;
        }

        .size-name {
            font-weight: 600;
            font-size: 16px;
            color: var(--ink-deep);
        }

        .size-price {
            color: var(--rose-deep);
            font-weight: 700;
            font-size: 16px;
            white-space: nowrap;
        }

        /* GLASS SUMMARY */

        .selected-price {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.72), rgba(250, 224, 213, 0.72));
            backdrop-filter: blur(14px) saturate(150%);
            -webkit-backdrop-filter: blur(14px) saturate(150%);
            border: 1px solid rgba(255, 255, 255, 0.94);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            padding: 20px 22px;
            border-radius: 16px;
            margin-top: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 500;
            box-shadow: 0 6px 18px rgba(59, 39, 36, 0.05), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
        }

        .selected-price span {
            color: var(--ink);
            font-weight: 600;
        }

        .selected-price strong {
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 700;
            color: var(--rose-deep);
        }

        .continue-btn {
            display: block;
            width: 100%;
            margin-top: 20px;
            padding: 15px;
            font-family: inherit;
            font-size: 16px;
            font-weight: 600;
            color: #fff;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.54);
            border-radius: 999px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.25), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
            transition: background .22s var(--ease), border-color .22s var(--ease), transform .22s var(--ease), box-shadow .22s var(--ease);
        }

        .continue-btn:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            transform: translateY(-1.5px);
            box-shadow: var(--glow-btn);
        }

        .continue-btn:active {
            transform: translateY(0);
        }

        .no-sizes {
            padding: 20px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.62), rgba(250, 224, 213, 0.58));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1.5px dashed rgba(196, 124, 120, 0.55);
            border-radius: 16px;
            color: var(--ink-soft);
        }

        /* FULL IMAGE VIEWER */

        .image-modal {
            position: fixed;
            inset: 0;
            z-index: 1000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 60px 24px 24px;
            background: rgba(30, 20, 18, 0.84);
            -webkit-backdrop-filter: blur(14px) saturate(140%);
            backdrop-filter: blur(14px) saturate(140%);
        }

        .image-modal.is-open {
            display: flex;
        }

        .image-modal-image {
            display: block;
            max-width: 100%;
            max-height: calc(100vh - 84px);
            width: auto;
            height: auto;
            object-fit: contain;
            border: 1.5px solid rgba(255, 255, 255, 0.52);
            border-radius: 16px;
            box-shadow: 0 22px 64px rgba(0, 0, 0, 0.4), 0 0 28px rgba(216, 151, 146, 0.25);
            animation: ccCardRise .2s ease both;
        }

        .image-modal-close {
            position: absolute;
            top: 16px;
            right: 22px;
            width: 44px;
            height: 44px;
            display: grid;
            place-items: center;
            border: 1px solid rgba(255, 255, 255, 0.65);
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.18);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: #fff;
            font-family: var(--font-body);
            font-size: 30px;
            line-height: 1;
            cursor: pointer;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.5);
            transition: background .2s ease, transform .2s ease;
        }

        .image-modal-close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: scale(1.05);
        }

        /* RESPONSIVE */

        @media (max-width: 900px) {
            .content {
                grid-template-columns: 1fr;
                gap: 32px;
                padding: 24px;
            }

            .image-col {
                position: static;
            }

            .cake-image {
                height: 320px;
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

            .container {
                padding: 28px 16px 56px;
            }

            .image-modal {
                padding: 60px 12px 16px;
            }

            .image-modal-image {
                max-height: calc(100vh - 76px);
            }

            .image-modal-close {
                top: 10px;
                right: 12px;
                width: 40px;
                height: 40px;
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

<header>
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

    <nav>
        <a href="dashboard.php">Home</a>
        <a href="cakes.php" class="active">Cakes</a>
        <a href="my_orders.php">My Orders</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</header>

<div class="container">

    <a href="cakes.php" class="back">← Back to cakes</a>

    <div class="content">

        <div class="image-col">
            <?php if (!empty($cake["image"]) && file_exists($image_path)): ?>
                <img
                    src="<?php echo htmlspecialchars($image_path, ENT_QUOTES, 'UTF-8'); ?>"
                    alt="<?php echo htmlspecialchars($cake["cake_name"], ENT_QUOTES, 'UTF-8'); ?>"
                    class="cake-image"
                    id="cakeImage"
                    tabindex="0"
                    role="button"
                    aria-label="View full image of <?php echo htmlspecialchars($cake["cake_name"], ENT_QUOTES, 'UTF-8'); ?>"
                    aria-haspopup="dialog"
                >
            <?php else: ?>
                <p>Image not available.</p>
            <?php endif; ?>
        </div>

        <div class="cake-info">

            <?php if (!empty($cake["category"])): ?>
                <span class="cake-category-pill">
                    <?php echo htmlspecialchars($cake["category"]); ?>
                </span>
            <?php endif; ?>

            <?php if (!empty($cake["flavor"])): ?>
                <p class="cake-flavor">
                    <strong>Flavor:</strong>
                    <?php echo htmlspecialchars($cake["flavor"]); ?>
                </p>
            <?php endif; ?>

            <h1><?php echo htmlspecialchars($cake["cake_name"]); ?></h1>

            <p class="description">
                <?php echo nl2br(htmlspecialchars($cake["description"])); ?>
            </p>

            <h3 class="section-title">Choose your cake size</h3>

            <?php if (count($sizes) > 0): ?>

                <form method="POST" action="order_details.php">

                    <input type="hidden" name="cake_id" value="<?php echo $cake_id; ?>">

                    <?php foreach ($sizes as $index => $size): ?>

                        <label class="size-option">

                            <span>
                                <input
                                    type="radio"
                                    name="size_id"
                                    value="<?php echo (int)$size["id"]; ?>"
                                    data-price="<?php echo (float)$size["price"]; ?>"
                                    <?php echo $index === 0 ? "checked" : ""; ?>
                                    required
                                >

                                <span class="size-name">
                                    <?php echo htmlspecialchars($size["size_name"]); ?>
                                </span>
                            </span>

                            <span class="size-price">
                                ₱<?php echo number_format((float)$size["price"], 2); ?>
                            </span>

                        </label>

                    <?php endforeach; ?>

                    <div class="selected-price">
                        <span>Selected price</span>
                        <strong id="selectedPrice" aria-live="polite">
                            ₱<?php echo number_format((float)$sizes[0]["price"], 2); ?>
                        </strong>
                    </div>

                    <button type="submit" class="continue-btn">
                        Confirm size
                    </button>

                </form>

            <?php else: ?>

                <div class="no-sizes">
                    No available sizes for this cake yet.
                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<!-- Full-size cake image overlay -->
<div
    class="image-modal"
    id="imageModal"
    role="dialog"
    aria-modal="true"
    aria-label="Full-size cake image"
    aria-hidden="true"
>
    <button
        type="button"
        class="image-modal-close"
        id="closeImageModal"
        aria-label="Close full-size image"
    >&times;</button>

    <img
        src=""
        alt=""
        class="image-modal-image"
        id="imageModalImage"
    >
</div>

<script>
    // Update selected cake size price
    const sizeInputs = document.querySelectorAll('input[name="size_id"]');
    const selectedPrice = document.getElementById("selectedPrice");

    sizeInputs.forEach(input => {
        input.addEventListener("change", function () {
            const price = Number(this.dataset.price);

            selectedPrice.textContent = "₱" + price.toLocaleString(
                "en-PH",
                {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }
            );
        });
    });

    // Full-size cake image viewer
    const cakeImage = document.getElementById("cakeImage");
    const imageModal = document.getElementById("imageModal");
    const imageModalImage = document.getElementById("imageModalImage");
    const closeImageModal = document.getElementById("closeImageModal");

    function openImageModal() {
        if (!cakeImage || !imageModal || !imageModalImage) {
            return;
        }

        imageModalImage.src = cakeImage.src;
        imageModalImage.alt = cakeImage.alt;

        imageModal.classList.add("is-open");
        imageModal.setAttribute("aria-hidden", "false");
        document.body.classList.add("image-modal-open");

        closeImageModal.focus();
    }

    function closeImageViewer() {
        if (!imageModal || !imageModalImage) {
            return;
        }

        imageModal.classList.remove("is-open");
        imageModal.setAttribute("aria-hidden", "true");
        document.body.classList.remove("image-modal-open");

        imageModalImage.src = "";

        if (cakeImage) {
            cakeImage.focus();
        }
    }

    if (cakeImage) {
        cakeImage.addEventListener("click", openImageModal);

        cakeImage.addEventListener("keydown", function (event) {
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                openImageModal();
            }
        });
    }

    if (closeImageModal) {
        closeImageModal.addEventListener("click", closeImageViewer);
    }

    if (imageModal) {
        // Close when the user clicks the dark area outside the image
        imageModal.addEventListener("click", function (event) {
            if (event.target === imageModal) {
                closeImageViewer();
            }
        });
    }

    // Close with Escape
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && imageModal?.classList.contains("is-open")) {
            closeImageViewer();
        }
    });
</script>

</body>
</html>