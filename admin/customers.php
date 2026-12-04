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
            --glass-bg: rgba(255, 255, 255, 0.48);
            --glass-bg-mid: rgba(255, 252, 250, 0.62);
            --glass-bg-strong: rgba(255, 254, 253, 0.74);
            --glass-blush: rgba(249, 226, 216, 0.56);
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
            --line-strong: #e0cbc3;
            --line-glow: rgba(196, 124, 120, 0.54);
            --glow-card: 0 22px 48px rgba(59, 39, 36, 0.12), 0 0 30px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.3), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --gutter: max(6%, calc((100vw - 1180px) / 2));
            --shadow: 0 12px 32px rgba(59, 39, 36, 0.07), 0 0 20px rgba(196, 124, 120, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.92);
            --shadow-hover: 0 20px 44px rgba(59, 39, 36, 0.14);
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
            position: relative;
            font-family: var(--font-body);
            font-size: 16px;
            line-height: 1.6;
            background:
                radial-gradient(circle at 10% 12%, rgba(249, 226, 216, 0.88), transparent 40%),
                radial-gradient(circle at 90% 18%, rgba(216, 151, 146, 0.28), transparent 44%),
                radial-gradient(circle at 80% 62%, rgba(249, 226, 216, 0.72), transparent 42%),
                radial-gradient(circle at 15% 82%, rgba(236, 212, 203, 0.72), transparent 44%),
                var(--bg);
            color: var(--ink);
            min-height: 100vh;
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
            top: 14vh;
            left: -12vw;
            width: 42vw;
            height: 42vw;
            background: radial-gradient(circle, rgba(216, 151, 146, 0.24) 0%, rgba(249, 226, 216, 0.45) 55%, transparent 75%);
        }

        body::after {
            bottom: -14vh;
            right: -10vw;
            width: 46vw;
            height: 46vw;
            background: radial-gradient(circle, rgba(249, 226, 216, 0.85) 0%, rgba(216, 151, 146, 0.22) 60%, transparent 78%);
        }

        header,
        main.container {
            position: relative;
            z-index: 1;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        /* FROSTED GLASS HEADER / BRAND */
        header {
            position: sticky;
            top: 0;
            z-index: 50;
            background: linear-gradient(180deg, rgba(255, 252, 250, 0.74) 0%, rgba(255, 246, 242, 0.62) 100%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: 0 10px 30px rgba(59, 39, 36, 0.07), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.9);
            padding: 14px var(--gutter);
            -webkit-backdrop-filter: blur(22px) saturate(160%);
            backdrop-filter: blur(22px) saturate(160%);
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
            transition: all .26s var(--ease);
        }

        .brand:hover .brand-icon {
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: 0 0 18px rgba(196, 124, 120, 0.28), inset 0 1.5px 0 rgba(255, 255, 255, 1);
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
            padding: 4px 12px;
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            color: var(--rose-deep);
            font-family: var(--font-body);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .05em;
            box-shadow: 0 3px 10px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 0.95);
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
            border: 1.5px solid rgba(255, 255, 255, 0.88);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: 999px;
            color: var(--ink);
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            text-decoration: none;
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .24s var(--ease);
        }

        .header-actions a:hover {
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            color: var(--rose-darker);
            box-shadow: 0 6px 18px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        .header-actions a.logout {
            color: #fff;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-color: rgba(255, 255, 255, 0.56);
            outline: none;
            box-shadow: 0 8px 18px rgba(166, 90, 86, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.52);
        }

        .header-actions a.logout:hover {
            color: #fff;
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.8);
            box-shadow: var(--glow-btn);
        }

        /* PAGE CONTENT */
        .container {
            max-width: 1240px;
            margin: 0 auto;
            padding: 44px 4% 64px;
        }

        .back {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 24px;
            padding: 8px 16px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.58);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            color: var(--rose-deep);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .22s var(--ease);
        }

        .back:hover {
            color: var(--rose-darker);
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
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

        /* GLASS CUSTOMER TABLE */
        .table-container {
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            background:
                radial-gradient(circle at 92% 10%, rgba(249, 226, 216, 0.65), transparent 46%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg-mid) 58%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(150%);
            -webkit-backdrop-filter: blur(20px) saturate(150%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 20px;
            box-shadow: var(--shadow);
            animation: ccPanelRise .55s var(--ease) both;
            transition: border-color .28s var(--ease), box-shadow .28s var(--ease);
        }

        .table-container:hover {
            border-color: rgba(255, 255, 255, 0.98);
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
            border-bottom: 1px solid rgba(255, 255, 255, 0.72);
            box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.1);
            font-family: var(--font-body);
            font-size: 14px;
        }

        th {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.72), rgba(249, 226, 216, 0.64));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.92);
            box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 0.95);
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
            box-shadow: none;
        }

        tbody tr {
            transition: background-color .2s var(--ease), box-shadow .2s var(--ease);
        }

        tbody tr:hover {
            background: rgba(255, 255, 255, 0.56);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9);
        }

        .empty {
            text-align: center;
            padding: 48px 20px;
            color: var(--ink-soft);
            background: linear-gradient(160deg, rgba(255, 255, 255, 0.58), rgba(249, 226, 216, 0.44));
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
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