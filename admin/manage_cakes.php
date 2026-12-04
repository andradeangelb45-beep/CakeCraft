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
                 * Check all regular orders connected to this cake.
                 * Only Completed and Cancelled orders are allowed.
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
            --glass-bg: rgba(255, 255, 255, 0.48);
            --glass-bg-mid: rgba(255, 252, 250, 0.6);
            --glass-bg-strong: rgba(255, 254, 253, 0.72);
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

        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            position: relative;
            font-family: var(--font-body);
            font-size: 16px;
            line-height: 1.6;
            background:
                radial-gradient(circle at 10% 12%, rgba(249, 226, 216, 0.88), transparent 40%),
                radial-gradient(circle at 90% 18%, rgba(216, 151, 146, 0.3), transparent 44%),
                radial-gradient(circle at 80% 62%, rgba(249, 226, 216, 0.72), transparent 42%),
                radial-gradient(circle at 15% 82%, rgba(236, 212, 203, 0.75), transparent 44%),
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

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            line-height: 1;
            transition: transform .28s var(--ease);
        }

        .brand-mark:hover {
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

        .brand h2 span.brand-craft {
            color: var(--craft-color);
        }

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

        .logout-btn {
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.56);
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            box-shadow: 0 8px 18px rgba(166, 90, 86, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.52);
        }

        .logout-btn:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.8);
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
            padding: 7px 15px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.58);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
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

        /* GLASS MESSAGE BANNERS */
        .message {
            padding: 15px 20px;
            border-radius: 16px;
            margin-bottom: 22px;
            border: 1px solid rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            box-shadow: var(--shadow);
            animation: ccPanelRise .4s var(--ease) both;
        }

        .message.success {
            background: linear-gradient(135deg, rgba(238, 247, 239, 0.84), rgba(226, 241, 228, 0.76));
            color: #365f41;
            border-color: rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(88, 145, 102, 0.28);
            outline-offset: -1px;
            box-shadow: 0 8px 20px rgba(66, 108, 78, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
        }

        .message.error {
            background: linear-gradient(135deg, rgba(252, 240, 238, 0.86), rgba(248, 226, 223, 0.78));
            color: #963f3b;
            border-color: rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(182, 82, 76, 0.28);
            outline-offset: -1px;
            box-shadow: 0 8px 20px rgba(150, 63, 59, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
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
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.66), rgba(247, 238, 234, 0.56));
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            color: var(--rose-darker);
            border: 1px solid var(--glass-border);
            outline: 1px solid rgba(196, 124, 120, 0.32);
            outline-offset: -1px;
            box-shadow: 0 6px 16px rgba(59, 39, 36, 0.06), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
        }

        .archive-button:hover {
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            box-shadow: 0 8px 20px rgba(196, 124, 120, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .add-button {
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.56);
            box-shadow: 0 8px 18px rgba(166, 90, 86, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.52);
        }

        .add-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.8);
            box-shadow: var(--glow-btn);
        }

        .cake-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
        }

        /* LAYERED GLASS CAKE CARDS */
        .cake-card {
            position: relative;
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.68), transparent 46%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(150%);
            -webkit-backdrop-filter: blur(20px) saturate(150%);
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
            transform: translateY(-4px);
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.84), transparent 50%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.84) 0%, var(--glass-bg-mid) 58%, rgba(249, 226, 216, 0.64) 100%);
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .cake-media {
            position: relative;
            width: 100%;
            height: 245px;
            overflow: hidden;
            background: rgba(247, 238, 234, 0.65);
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.16);
        }

        .cake-media::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.12) 0%, transparent 32%, rgba(42, 26, 23, 0.08) 100%);
            pointer-events: none;
        }

        .cake-image {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            cursor: zoom-in;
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
            background: linear-gradient(145deg, rgba(247, 238, 234, 0.72), rgba(249, 226, 216, 0.68));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: var(--ink-soft);
            font-size: 14px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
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
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.76), rgba(249, 226, 216, 0.72));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            color: var(--rose-darker);
            border: 1px solid rgba(255, 255, 255, 0.94);
            outline: 1px solid rgba(196, 124, 120, 0.28);
            outline-offset: -1px;
            padding: 5px 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 13px;
            box-shadow: 0 3px 10px rgba(166, 90, 86, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.96);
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
            border-top: 1px solid rgba(255, 255, 255, 0.82);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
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
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.72), rgba(247, 238, 234, 0.62));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(196, 124, 120, 0.32);
            outline-offset: -1px;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.06), inset 0 1px 0 rgba(255, 255, 255, 0.96);
        }

        .edit-button:hover {
            background: rgba(249, 226, 216, 0.8);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            box-shadow: 0 6px 16px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        .delete-button {
            color: #fff;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.52);
            box-shadow: 0 6px 16px rgba(166, 90, 86, 0.2), inset 0 1px 0 rgba(255, 255, 255, 0.48);
        }

        .delete-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            box-shadow: var(--glow-btn);
            transform: translateY(-1px);
        }

        .empty {
            background: linear-gradient(160deg, rgba(255, 255, 255, 0.72), rgba(249, 226, 216, 0.56));
            backdrop-filter: blur(18px) saturate(145%);
            -webkit-backdrop-filter: blur(18px) saturate(145%);
            padding: 44px 25px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px dashed rgba(196, 124, 120, 0.45);
            outline-offset: -6px;
            border-radius: 20px;
            text-align: center;
            color: var(--ink-soft);
            box-shadow: var(--shadow), 0 0 24px rgba(196, 124, 120, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
        }

        .empty h2 {
            font-family: var(--font-display);
            color: var(--ink-deep);
            font-size: 23px;
            margin-bottom: 8px;
        }

        /* FULL IMAGE VIEWER */
        .image-viewer {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: rgba(42, 26, 23, 0.88);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .image-viewer.show {
            display: flex;
        }

        .image-viewer img {
            display: block;
            max-width: min(100%, 1200px);
            max-height: 90vh;
            width: auto;
            height: auto;
            object-fit: contain;
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.35);
        }

        .image-viewer-close {
            position: absolute;
            top: 20px;
            right: 24px;
            width: 44px;
            height: 44px;
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.16);
            color: #fff;
            font-size: 28px;
            line-height: 1;
            cursor: pointer;
        }

        .image-viewer-close:hover {
            background: rgba(255, 255, 255, 0.3);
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

            .image-viewer {
                padding: 12px;
            }

            .image-viewer-close {
                top: 12px;
                right: 12px;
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

    <!-- Dashboard button removed; Logout remains -->
    <nav class="header-actions" aria-label="Admin navigation">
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
                                data-full-image="../assets/images/<?php echo htmlspecialchars(basename($cake["image"]), ENT_QUOTES, 'UTF-8'); ?>"
                                tabindex="0"
                                role="button"
                                aria-label="View full image of <?php echo htmlspecialchars($cake["cake_name"], ENT_QUOTES, 'UTF-8'); ?>"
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

                        <p class="flavor">
                            <strong>Flavor:</strong>
                            <?php echo htmlspecialchars($cake["flavor"] ?? "Not specified", ENT_QUOTES, 'UTF-8'); ?>
                        </p>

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

<!-- FULL IMAGE VIEWER -->
<div
    class="image-viewer"
    id="imageViewer"
    role="dialog"
    aria-modal="true"
    aria-label="Full cake image"
>
    <button
        type="button"
        class="image-viewer-close"
        id="closeImageViewer"
        aria-label="Close image viewer"
    >
        &times;
    </button>

    <img id="fullCakeImage" src="" alt="">
</div>

<script>
    const imageViewer = document.getElementById("imageViewer");
    const fullCakeImage = document.getElementById("fullCakeImage");
    const closeImageViewer = document.getElementById("closeImageViewer");

    function openImageViewer(image) {
        fullCakeImage.src = image.dataset.fullImage;
        fullCakeImage.alt = image.alt;

        imageViewer.classList.add("show");
        document.body.style.overflow = "hidden";
        closeImageViewer.focus();
    }

    function closeViewer() {
        imageViewer.classList.remove("show");
        fullCakeImage.src = "";
        document.body.style.overflow = "";
    }

    document.querySelectorAll(".cake-image").forEach(image => {
        image.addEventListener("click", () => {
            openImageViewer(image);
        });

        image.addEventListener("keydown", event => {
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                openImageViewer(image);
            }
        });
    });

    closeImageViewer.addEventListener("click", closeViewer);

    imageViewer.addEventListener("click", event => {
        if (event.target === imageViewer) {
            closeViewer();
        }
    });

    document.addEventListener("keydown", event => {
        if (
            event.key === "Escape" &&
            imageViewer.classList.contains("show")
        ) {
            closeViewer();
        }
    });
</script>

</body>
</html>