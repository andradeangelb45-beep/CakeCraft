<?php
session_start();
require_once "../database.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

$message = "";
$message_type = "";

/* ==========================================
   ARCHIVE CAKE (SOFT DELETE)
   Only allow archiving if all related orders
   are Completed or Cancelled.
========================================== */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_cake"])) {
    $cake_id = (int)($_POST["cake_id"] ?? 0);

    if ($cake_id <= 0) {
        $message = "Invalid cake selected.";
        $message_type = "error";
    } else {
        try {
            // Check whether the cake exists and is not archived.
            $check_cake = $conn->prepare(
                "SELECT id FROM cake_options
                 WHERE id = ? AND archived_at IS NULL"
            );

            $check_cake->bind_param("i", $cake_id);
            $check_cake->execute();
            $cake_result = $check_cake->get_result();
            $cake_exists = $cake_result->num_rows > 0;
            $check_cake->close();

            if (!$cake_exists) {
                $message = "Cake not found or already archived.";
                $message_type = "error";
            } else {
                /*
- Check all regular orders connected to this cake.
- Only Completed and Cancelled orders are allowed.
                 */
                $check_orders = $conn->prepare(
                    "SELECT COUNT(*) AS active_orders
                     FROM orders
                     WHERE cake_id = ?
                     AND (
                         order_status IS NULL
                         OR LOWER(TRIM(order_status)) NOT IN ('completed', 'cancelled')
                     )"
                );

                $check_orders->bind_param("i", $cake_id);
                $check_orders->execute();

                $order_result = $check_orders->get_result();
                $order_data = $order_result->fetch_assoc();

                $active_orders = (int)($order_data["active_orders"] ?? 0);

                $check_orders->close();

                if ($active_orders > 0) {
                    $message = "This cake cannot be archived because it still has {$active_orders} order(s) that are not Completed or Cancelled. Please complete or cancel those orders first.";
                    $message_type = "error";
                } else {
                    // Archive cake only if there are no ongoing orders.
                    $archive_cake = $conn->prepare(
                        "UPDATE cake_options
                         SET archived_at = NOW()
                         WHERE id = ?
                         AND archived_at IS NULL"
                    );

                    $archive_cake->bind_param("i", $cake_id);
                    $archive_cake->execute();

                    if ($archive_cake->affected_rows > 0) {
                        $message = "Cake successfully moved to Archived Cakes.";
                        $message_type = "success";
                    } else {
                        $message = "Unable to archive cake. It may already be archived or does not exist.";
                        $message_type = "error";
                    }

                    $archive_cake->close();
                }
            }
        } catch (Exception $e) {
            $message = "Unable to archive cake. Please try again.";
            $message_type = "error";
        }
    }
}

/* ==========================================
   GET ACTIVE CAKES ONLY
========================================== */
$sql = "SELECT * FROM cake_options
        WHERE archived_at IS NULL
        ORDER BY id DESC";

$result = $conn->query($sql);

/* ==========================================
   GET ALL SIZES IN ONE QUERY
========================================== */
$all_sizes = [];

if ($result && $result->num_rows > 0) {
    $size_result = $conn->query(
        "SELECT cake_id, size_name, price
         FROM cake_sizes
         ORDER BY id ASC"
    );

    if ($size_result) {
        while ($size = $size_result->fetch_assoc()) {
            $all_sizes[$size["cake_id"]][] = $size;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Cakes | CakeCraft Admin</title>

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
            --line-glow: rgba(196, 124, 120, 0.45);
            --glow-card: 0 16px 36px rgba(59, 39, 36, 0.1), 0 0 22px rgba(196, 124, 120, 0.18);
            --glow-btn: 0 10px 24px rgba(166, 90, 86, 0.25), 0 0 18px rgba(216, 151, 146, 0.32);
            --glow-focus: 0 0 0 3px rgba(196, 124, 120, 0.2), 0 6px 16px rgba(166, 90, 86, 0.14);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --gutter: max(6%, calc((100vw - 1180px) / 2));
            --shadow: 0 8px 26px rgba(59, 39, 36, 0.06);
            --shadow-lift: 0 16px 36px rgba(59, 39, 36, 0.12);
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

        body {
            font-family: var(--font-body);
            font-size: 16px;
            line-height: 1.6;
            background:
                radial-gradient(circle at 12% 10%, rgba(249, 226, 216, 0.55), transparent 38%),
                radial-gradient(circle at 88% 18%, rgba(216, 151, 146, 0.14), transparent 42%),
                var(--bg);
            color: var(--ink);
            -webkit-font-smoothing: antialiased;
            min-height: 100vh;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        header {
            position: sticky;
            top: 0;
            z-index: 50;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            padding: 14px var(--gutter);
            background: rgba(255, 250, 247, 0.86);
            backdrop-filter: blur(14px) saturate(135%);
            -webkit-backdrop-filter: blur(14px) saturate(135%);
            color: var(--ink);
            border-bottom: 1px solid rgba(236, 212, 203, 0.85);
            box-shadow: 0 6px 24px rgba(59, 39, 36, 0.05);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            line-height: 1;
            transition: transform .28s var(--ease);
        }

        .brand-mark:hover { transform: translateY(-1px); }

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
            transition: all .28s var(--ease);
        }

        .brand-mark:hover .brand-icon {
            border-color: var(--rose);
            box-shadow: 0 0 18px rgba(196, 124, 120, 0.28);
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

        .brand h2 span.brand-craft {
            color: var(--craft-color);
        }

        .brand .badge {
            padding: 4px 12px;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--bg-soft), var(--blush-mist));
            border: 1px solid rgba(196, 124, 120, 0.35);
            color: var(--rose-deep);
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: .06em;
            box-shadow: 0 2px 10px rgba(166, 90, 86, 0.08);
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-actions a {
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            padding: 9px 19px;
            border-radius: 999px;
            transition: all .24s var(--ease);
        }

        .dashboard-btn {
            color: var(--ink);
            border: 1.5px solid rgba(196, 124, 120, 0.55);
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(8px);
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04);
        }

        .dashboard-btn:hover {
            color: var(--rose-darker);
            background: var(--blush-mist);
            border-color: var(--rose);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.22);
            transform: translateY(-1px);
        }

        .logout-btn {
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.25);
            background: linear-gradient(135deg, var(--rose), var(--rose-deep));
            box-shadow: 0 6px 16px rgba(166, 90, 86, 0.2);
        }

        .logout-btn:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            box-shadow: var(--glow-btn);
            transform: translateY(-1.5px);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 42px var(--gutter) 68px;
        }

        .back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 22px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.75);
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
            font-size: clamp(1.9rem, 4vw, 2.6rem);
            font-weight: 700;
            color: var(--ink-deep);
            line-height: 1.15;
            letter-spacing: -.015em;
            margin-bottom: 9px;
        }

        .subtitle {
            color: var(--ink-soft);
            margin-bottom: 26px;
        }

        .message {
            padding: 14px 18px;
            border-radius: 14px;
            margin-bottom: 22px;
            border: 1px solid transparent;
            box-shadow: var(--shadow);
            animation: ccPanelRise .4s var(--ease) both;
        }

        .message.success {
            background: linear-gradient(135deg, #eef7ef, #e2f1e4);
            color: #365f41;
            border-color: #c7e2ca;
            box-shadow: 0 6px 18px rgba(66, 108, 78, 0.1);
        }

        .message.error {
            background: linear-gradient(135deg, #fcf0ee, #f8e2df);
            color: #963f3b;
            border-color: #ecc9c4;
            box-shadow: 0 6px 18px rgba(150, 63, 59, 0.1);
        }

        .top-actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 26px;
        }

        .action-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 22px;
            border-radius: 999px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: all .24s var(--ease);
        }

        .action-button:hover {
            transform: translateY(-1.5px);
        }

        .archive-button {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.9), var(--bg-soft));
            color: var(--rose-darker);
            border: 1px solid rgba(196, 124, 120, 0.35);
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05);
        }

        .archive-button:hover {
            background: var(--blush-mist);
            border-color: var(--rose);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.22);
        }

        .add-button {
            background: linear-gradient(135deg, var(--rose), var(--rose-deep));
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.25);
            box-shadow: 0 6px 16px rgba(166, 90, 86, 0.2);
        }

        .add-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            box-shadow: var(--glow-btn);
        }

        .cake-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
        }

        .cake-card {
            background: linear-gradient(180deg, #ffffff 0%, var(--surface-warm) 100%);
            border: 1px solid var(--line);
            border-radius: 18px;
            overflow: hidden;
            box-shadow: var(--shadow);
            animation: ccPanelRise .55s var(--ease) both;
            transition: transform .28s var(--ease), box-shadow .28s var(--ease), border-color .28s var(--ease);
        }

        .cake-card:hover {
            transform: translateY(-4px);
            border-color: var(--line-glow);
            box-shadow: var(--glow-card);
        }

        .cake-media {
            position: relative;
            width: 100%;
            height: 245px;
            overflow: hidden;
            background: var(--bg-soft);
            border-bottom: 1px solid var(--line-soft);
        }

        .cake-image {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform .48s var(--ease), filter .42s var(--ease);
        }

        .cake-card:hover .cake-image,
        .cake-media:hover .cake-image {
            transform: scale(1.07);
            filter: saturate(1.06) contrast(1.02);
        }

        .no-image {
            height: 210px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(145deg, var(--bg-soft), var(--blush-mist));
            color: var(--ink-soft);
            font-size: 14px;
            border-bottom: 1px solid var(--line-soft);
        }

        .cake-content {
            padding: 24px;
        }

        .cake-content h2 {
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 700;
            color: var(--ink-deep);
            margin-bottom: 9px;
        }

        .category {
            display: inline-block;
            background: linear-gradient(135deg, var(--bg-soft), var(--blush-mist));
            color: var(--rose-darker);
            border: 1px solid rgba(196, 124, 120, 0.3);
            padding: 5px 13px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 13px;
            box-shadow: 0 2px 8px rgba(166, 90, 86, 0.06);
        }

        .description {
            color: var(--ink-soft);
            line-height: 1.65;
            margin-bottom: 15px;
        }

        .price {
            color: var(--ink-deep);
            font-weight: 700;
            margin-bottom: 16px;
        }

        .sizes {
            border-top: 1px solid var(--rose-blush);
            padding-top: 14px;
            margin-bottom: 19px;
        }

        .sizes strong {
            display: block;
            color: var(--ink-deep);
            margin-bottom: 8px;
            font-size: 14px;
        }

        .sizes p {
            color: var(--ink-soft);
            font-size: 14px;
            margin: 6px 0;
        }

        .actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .edit-button, .delete-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 19px;
            border-radius: 999px;
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: all .24s var(--ease);
        }

        .edit-button {
            color: var(--rose-darker);
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.9), var(--bg-soft));
            border: 1px solid rgba(196, 124, 120, 0.35);
            box-shadow: 0 3px 10px rgba(59, 39, 36, 0.05);
        }

        .edit-button:hover {
            background: var(--blush-mist);
            border-color: var(--rose);
            box-shadow: 0 0 15px rgba(196, 124, 120, 0.22);
            transform: translateY(-1px);
        }

        .delete-button {
            color: #fff;
            background: linear-gradient(135deg, var(--rose), var(--rose-deep));
            border: 1px solid rgba(255, 255, 255, 0.25);
            box-shadow: 0 5px 14px rgba(166, 90, 86, 0.18);
        }

        .delete-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            box-shadow: var(--glow-btn);
            transform: translateY(-1px);
        }

        .empty {
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.9), var(--blush-mist));
            padding: 44px 25px;
            border: 1px dashed rgba(196, 124, 120, 0.45);
            border-radius: 18px;
            text-align: center;
            color: var(--ink-soft);
            box-shadow: var(--shadow), 0 0 22px rgba(196, 124, 120, 0.1);
        }

        .empty h2 {
            font-family: var(--font-display);
            color: var(--ink-deep);
            font-size: 23px;
            margin-bottom: 8px;
        }

        @media (max-width: 760px) {
            header {
                padding: 14px 6%;
                flex-wrap: wrap;
            }

            .container {
                padding: 34px 6% 48px;
            }

            .cake-grid {
                grid-template-columns: 1fr;
            }

            .top-actions {
                justify-content: flex-start;
            }
        }

        @media (max-width: 520px) {
            .brand h2 {
                font-size: 25px;
            }

            .brand .badge {
                font-size: 10px;
            }

            .header-actions {
                width: 100%;
                justify-content: flex-start;
            }

            .cake-content {
                padding: 20px;
            }

            .cake-content h2 {
                font-size: 22px;
            }

            .actions {
                justify-content: flex-start;
            }

            .action-button {
                padding: 10px 15px;
            }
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

    <nav class="header-actions" aria-label="Admin navigation">
        <a href="dashboard.php" class="dashboard-btn">Dashboard</a>
        <a href="logout.php" class="logout-btn">Logout</a>
    </nav>
</header>

<main class="container">

    <a href="dashboard.php" class="back">← Back to Dashboard</a>

    <h1>Manage Cakes</h1>

    <p class="subtitle">
        View and manage the cakes available on your CakeCraft website.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo htmlspecialchars($message_type, ENT_QUOTES, 'UTF-8'); ?>" role="status">
            <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <div class="top-actions">
        <a href="archived_cakes.php" class="action-button archive-button">
            ♲ Archived Cakes
        </a>

        <a href="add_cake.php" class="action-button add-button">
            + Add New Cake
        </a>
    </div>

    <?php if ($result && $result->num_rows > 0): ?>

        <div class="cake-grid">

            <?php while ($cake = $result->fetch_assoc()): ?>

                <article class="cake-card">

                    <?php if (!empty($cake["image"])): ?>

                        <div class="cake-media">
                            <img
                                class="cake-image"
                                src="../assets/images/<?php echo htmlspecialchars(basename($cake["image"]), ENT_QUOTES, 'UTF-8'); ?>"
                                alt="<?php echo htmlspecialchars($cake["cake_name"], ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        </div>

                    <?php else: ?>

                        <div class="no-image">
                            No cake image available
                        </div>

                    <?php endif; ?>

                    <div class="cake-content">

                        <h2>
                            <?php echo htmlspecialchars($cake["cake_name"], ENT_QUOTES, 'UTF-8'); ?>
                        </h2>

                        <span class="category">
                            <?php echo htmlspecialchars($cake["category"] ?? "Uncategorized", ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <p class="description">
                            <?php echo htmlspecialchars($cake["description"] ?? "", ENT_QUOTES, 'UTF-8'); ?>
                        </p>

                        <p class="price">
                            Base Price: ₱<?php echo number_format((float)$cake["base_price"], 2); ?>
                        </p>

                        <div class="sizes">

                            <strong>Available Sizes and Prices</strong>

                            <?php $cake_sizes = $all_sizes[$cake["id"]] ?? []; ?>

                            <?php if (!empty($cake_sizes)): ?>

                                <?php foreach ($cake_sizes as $size): ?>

                                    <p>
                                        <?php echo htmlspecialchars($size["size_name"], ENT_QUOTES, 'UTF-8'); ?>
                                        — ₱<?php echo number_format((float)$size["price"], 2); ?>
                                    </p>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <p>No sizes added yet.</p>

                            <?php endif; ?>

                        </div>

                        <div class="actions">

                            <a
                                href="edit_cake.php?id=<?php echo (int)$cake["id"]; ?>"
                                class="edit-button"
                            >
                                Edit Cake
                            </a>

                            <form
                                method="POST"
                                onsubmit="return confirm('Are you sure you want to archive this cake? This is only allowed when all its orders are Completed or Cancelled.');"
                            >

                                <input
                                    type="hidden"
                                    name="cake_id"
                                    value="<?php echo (int)$cake["id"]; ?>"
                                >

                                <button
                                    type="submit"
                                    name="delete_cake"
                                    class="delete-button"
                                >
                                    Archive Cake
                                </button>

                            </form>

                        </div>

                    </div>

                </article>

            <?php endwhile; ?>

        </div>

    <?php else: ?>

        <div class="empty">
            <h2>No Active Cakes Available</h2>

            <p>
                Click "Add New Cake" to add a new cake or visit Archived Cakes to restore an existing one.
            </p>
        </div>

    <?php endif; ?>

</main>

</body>
</html>