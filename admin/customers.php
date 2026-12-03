<?php
session_start();
require_once "../database.php";

// Check if admin is logged in
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

// Get all registered customers using their latest saved name
$sql = "SELECT
            id,
            COALESCE(
                NULLIF(TRIM(full_name), ''),
                NULLIF(TRIM(CONCAT_WS(' ', first_name, last_name)), ''),
                'Not available'
            ) AS display_name,
            email,
            phone,
            created_at
        FROM customers
        ORDER BY created_at DESC";

$result = $conn->query($sql);

if (!$result) {
    die("Database error: " . htmlspecialchars($conn->error));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customers | CakeCraft Admin</title>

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
            --ink: #3b2724;
            --ink-deep: #2a1a17;
            --ink-soft: #6f5d57;
            --rose: #c47c78;
            --rose-deep: #a65a56;
            --rose-darker: #8c4845;
            --craft-color: #a65a56;
            --line: #efe0da;
            --line-soft: #f5e8e2;
            --line-strong: #e0cbc3;
            --line-glow: rgba(196, 124, 120, 0.45);
            --glow-card: 0 16px 36px rgba(59, 39, 36, 0.1), 0 0 22px rgba(196, 124, 120, 0.18);
            --glow-btn: 0 10px 24px rgba(166, 90, 86, 0.25), 0 0 18px rgba(216, 151, 146, 0.32);
            --glow-focus: 0 0 0 3px rgba(196, 124, 120, 0.2), 0 6px 16px rgba(166, 90, 86, 0.14);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --gutter: max(6%, calc((100vw - 1180px) / 2));
            --shadow: 0 8px 26px rgba(59, 39, 36, 0.06);
            --shadow-hover: 0 14px 34px rgba(59, 39, 36, 0.12);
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
            background:
                radial-gradient(circle at 12% 10%, rgba(249, 226, 216, 0.55), transparent 38%),
                radial-gradient(circle at 88% 18%, rgba(216, 151, 146, 0.14), transparent 42%),
                var(--bg);
            color: var(--ink);
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        /* HEADER / BRAND */
        header {
            position: sticky;
            top: 0;
            z-index: 50;
            background: rgba(255, 250, 247, 0.86);
            border-bottom: 1px solid rgba(236, 212, 203, 0.85);
            box-shadow: 0 6px 24px rgba(59, 39, 36, 0.05);
            padding: 14px var(--gutter);
            -webkit-backdrop-filter: blur(14px) saturate(135%);
            backdrop-filter: blur(14px) saturate(135%);
        }

        .header-inner {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 18px;
        }

        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--ink-deep);
            text-decoration: none;
            white-space: nowrap;
            line-height: 1;
            transition: transform .26s var(--ease);
        }

        .brand:hover {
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
            transition: all .26s var(--ease);
        }

        .brand:hover .brand-icon {
            border-color: var(--rose);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.25);
            transform: scale(1.04);
        }

        .brand-icon svg {
            width: 18px;
            height: 18px;
        }

        .brand-name {
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -.015em;
            line-height: 1;
        }

        .brand-name span.brand-craft {
            color: var(--craft-color);
        }

        .admin-badge {
            padding: 4px 11px;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--bg-soft), var(--blush-mist));
            border: 1px solid rgba(196, 124, 120, 0.35);
            color: var(--rose-deep);
            font-family: var(--font-body);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .05em;
            box-shadow: 0 2px 10px rgba(166, 90, 86, 0.08);
        }

        .header-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
        }

        .header-actions a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 9px 19px;
            border: 1.5px solid rgba(196, 124, 120, 0.55);
            border-radius: 999px;
            color: var(--ink);
            background: rgba(255, 255, 255, 0.82);
            backdrop-filter: blur(8px);
            text-decoration: none;
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04);
            transition: all .24s var(--ease);
        }

        .header-actions a:hover {
            background: var(--blush-mist);
            border-color: var(--rose);
            color: var(--rose-darker);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.22);
            transform: translateY(-1px);
        }

        .header-actions a.logout {
            color: #fff;
            background: linear-gradient(135deg, var(--rose), var(--rose-deep));
            border-color: rgba(255, 255, 255, 0.25);
            box-shadow: 0 5px 14px rgba(166, 90, 86, 0.18);
        }

        .header-actions a.logout:hover {
            color: #fff;
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: var(--rose-darker);
            box-shadow: var(--glow-btn);
        }

        /* PAGE CONTENT */
        .container {
            max-width: 1180px;
            margin: 0 auto;
            padding: 44px var(--gutter) 64px;
        }

        .back {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 24px;
            padding: 8px 16px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.82);
            border: 1px solid var(--rose-blush);
            color: var(--rose-deep);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 3px 10px rgba(59, 39, 36, 0.04);
            transition: all .22s var(--ease);
        }

        .back:hover {
            color: var(--rose-darker);
            background: var(--blush-mist);
            border-color: var(--rose);
            box-shadow: 0 0 14px rgba(196, 124, 120, 0.2);
            transform: translateX(-2px);
        }

        h1 {
            font-family: var(--font-display);
            font-size: clamp(2rem, 4vw, 2.6rem);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -.015em;
            margin-bottom: 8px;
            color: var(--ink-deep);
        }

        .subtitle {
            color: var(--ink-soft);
            font-size: 16px;
            margin-bottom: 28px;
        }

        /* CUSTOMER TABLE */
        .table-container {
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            background: linear-gradient(180deg, #ffffff 0%, var(--surface-warm) 100%);
            border: 1px solid var(--line);
            border-radius: 18px;
            box-shadow: var(--shadow), 0 0 22px rgba(196, 124, 120, 0.08);
            animation: ccPanelRise .55s var(--ease) both;
            transition: border-color .28s var(--ease), box-shadow .28s var(--ease);
        }

        .table-container:hover {
            border-color: var(--line-glow);
            box-shadow: var(--glow-card);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th,
        td {
            padding: 17px 20px;
            text-align: left;
            border-bottom: 1px solid var(--line-soft);
            font-family: var(--font-body);
            font-size: 14px;
        }

        th {
            background: linear-gradient(135deg, var(--bg-soft), rgba(249, 226, 216, 0.5));
            border-bottom: 1px solid var(--rose-blush);
            color: var(--ink-deep);
            font-weight: 700;
            white-space: nowrap;
        }

        td {
            color: var(--ink-soft);
            font-weight: 400;
        }

        /* Keep Registration Date and Time on one line */
        th:last-child,
        td:last-child {
            white-space: nowrap;
            min-width: 180px;
        }

        td:first-child {
            color: var(--rose-deep);
            font-weight: 700;
        }

        td:nth-child(2),
        td:nth-child(3) {
            color: var(--ink-deep);
            font-weight: 600;
        }

        tr:last-child td {
            border-bottom: none;
        }

        tbody tr {
            transition: background-color .18s var(--ease);
        }

        tbody tr:hover {
            background: rgba(249, 226, 216, 0.35);
        }

        .empty {
            text-align: center;
            padding: 48px 20px;
            color: var(--ink-soft);
        }

        .empty h3 {
            font-family: var(--font-display);
            font-size: 23px;
            font-weight: 700;
            color: var(--ink-deep);
            margin-bottom: 7px;
        }

        .empty p {
            font-size: 14px;
        }

        @media (max-width: 700px) {
            header {
                padding: 14px 5%;
            }

            .header-inner {
                flex-wrap: wrap;
                justify-content: space-between;
                gap: 14px;
            }

            .container {
                padding: 32px 5% 48px;
            }

            h1 {
                font-size: 29px;
            }

            .subtitle {
                font-size: 15px;
            }
        }

        @media (max-width: 420px) {
            .brand-name {
                font-size: 25px;
            }

            .admin-badge {
                font-size: 10px;
                padding: 3px 8px;
            }

            .header-actions a {
                padding: 9px 15px;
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
                transition-duration: .01ms !important;
            }
        }
    </style>
</head>

<body>

<header>
    <div class="header-inner">

        <div class="brand-wrap">
            <a href="dashboard.php" class="brand" aria-label="CakeCraft Admin Dashboard">
                <span class="brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3v3" />
                        <path d="M12 6c-1.1 0-2 .7-2 1.6 0 .5.2.9.5 1.4" />
                        <path d="M5 12h14a2 2 0 0 1 2 2v5H3v-5a2 2 0 0 1 2-2Z" />
                        <path d="M3 16c1.5 0 2.5-1 4-1s2.5 1 4 1 2.5-1 4-1 2.5 1 4 1 2-.5 2-1" />
                        <path d="M3 19h18" />
                    </svg>
                </span>

                <span class="brand-name">Cake<span class="brand-craft">Craft</span></span>
            </a>

            <span class="admin-badge">ADMIN</span>
        </div>

        <div class="header-actions">
            <a href="logout.php" class="logout">Logout</a>
        </div>

    </div>
</header>

<main class="container">

    <a href="dashboard.php" class="back">
        <span aria-hidden="true">←</span> Back to Dashboard
    </a>

    <h1>Registered Customers</h1>

    <p class="subtitle">
        View the customers who have registered on CakeCraft.
    </p>

    <div class="table-container">

        <?php if ($result->num_rows > 0): ?>

            <table>
                <thead>
                    <tr>
                        <th>Customer ID</th>
                        <th>Customer Name</th>
                        <th>Email Address</th>
                        <th>Contact Number</th>
                        <th>Registration Date</th>
                    </tr>
                </thead>

                <tbody>

                    <?php while ($customer = $result->fetch_assoc()): ?>

                        <tr>
                            <td>
                                <?php echo (int)$customer["id"]; ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($customer["display_name"] ?? "Not available", ENT_QUOTES, 'UTF-8'); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($customer["email"] ?? "", ENT_QUOTES, 'UTF-8'); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($customer["phone"] ?? "", ENT_QUOTES, 'UTF-8'); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($customer["created_at"] ?? "", ENT_QUOTES, 'UTF-8'); ?>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                </tbody>
            </table>

        <?php else: ?>

            <div class="empty">
                <h3>No Registered Customers Yet</h3>
                <p>Customer accounts will appear here after registration.</p>
            </div>

        <?php endif; ?>

    </div>

</main>

</body>
</html>