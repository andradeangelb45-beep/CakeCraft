<?php
session_start();
require_once "../database.php";

// Check admin login
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

$message = "";
$message_type = "";

// ==========================================
// RESTORE CAKE
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["restore_cake"])) {

    $cake_id = (int)($_POST["cake_id"] ?? 0);

    if ($cake_id <= 0) {
        $message = "Invalid cake selected.";
        $message_type = "error";
    } else {
        try {
            $restore = $conn->prepare("
                UPDATE cake_options
                SET archived_at = NULL
                WHERE id = ?
                AND archived_at IS NOT NULL
            ");

            $restore->bind_param("i", $cake_id);
            $restore->execute();

            if ($restore->affected_rows > 0) {
                $message = "Cake successfully restored to Manage Cakes.";
                $message_type = "success";
            } else {
                $message = "Unable to restore cake. It may already be active or no longer exist.";
                $message_type = "error";
            }

            $restore->close();

        } catch (Throwable $e) {
            $message = "An error occurred while restoring the cake.";
            $message_type = "error";
        }
    }
}

// ==========================================
// PERMANENTLY DELETE CAKE
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["permanent_delete_cake"])) {

    $cake_id = (int)($_POST["cake_id"] ?? 0);

    if ($cake_id <= 0) {
        $message = "Invalid cake selected.";
        $message_type = "error";
    } else {

        $image_to_delete = "";
        $transaction_started = false;

        try {
            $conn->begin_transaction();
            $transaction_started = true;

            // 1. Make sure the selected cake is archived
            $check = $conn->prepare("
                SELECT cake_name, image
                FROM cake_options
                WHERE id = ?
                AND archived_at IS NOT NULL
                FOR UPDATE
            ");

            $check->bind_param("i", $cake_id);
            $check->execute();

            $cake_result = $check->get_result();
            $cake_data = $cake_result->fetch_assoc();
            $check->close();

            if (!$cake_data) {
                throw new Exception("The archived cake could not be found.");
            }

            $image_to_delete = $cake_data["image"] ?? "";

            // 2. Save cake name and size snapshots
            // Existing snapshots will not be overwritten.
            $save_snapshots = $conn->prepare("
                UPDATE orders o
                INNER JOIN cake_options co
                    ON o.cake_id = co.id
                LEFT JOIN cake_sizes cs
                    ON cs.id = o.cake_size_id
                    AND cs.cake_id = o.cake_id
                SET
                    o.cake_name_snapshot = COALESCE(
                        NULLIF(TRIM(o.cake_name_snapshot), ''),
                        co.cake_name
                    ),
                    o.cake_size_snapshot = COALESCE(
                        NULLIF(TRIM(o.cake_size_snapshot), ''),
                        cs.size_name
                    )
                WHERE o.cake_id = ?
            ");

            $save_snapshots->bind_param("i", $cake_id);
            $save_snapshots->execute();
            $save_snapshots->close();

            // 3. Verify that order details were saved
            $verify = $conn->prepare("
                SELECT id
                FROM orders
                WHERE cake_id = ?
                AND (
                    cake_name_snapshot IS NULL
                    OR TRIM(cake_name_snapshot) = ''
                    OR (
                        cake_size_id IS NOT NULL
                        AND (
                            cake_size_snapshot IS NULL
                            OR TRIM(cake_size_snapshot) = ''
                        )
                    )
                )
                LIMIT 1
            ");

            $verify->bind_param("i", $cake_id);
            $verify->execute();

            $verify_result = $verify->get_result();
            $missing_snapshot = $verify_result->fetch_assoc();
            $verify->close();

            if ($missing_snapshot) {
                throw new Exception("Some order details could not be saved.");
            }

            // 4. Disconnect existing orders from the cake
            // The order records themselves will remain.
            $detach_orders = $conn->prepare("
                UPDATE orders
                SET
                    cake_id = NULL,
                    cake_size_id = NULL
                WHERE cake_id = ?
            ");

            $detach_orders->bind_param("i", $cake_id);
            $detach_orders->execute();
            $detach_orders->close();

            // 5. Delete associated cake sizes
            $delete_sizes = $conn->prepare("
                DELETE FROM cake_sizes
                WHERE cake_id = ?
            ");

            $delete_sizes->bind_param("i", $cake_id);
            $delete_sizes->execute();
            $delete_sizes->close();

            // 6. Permanently delete the archived cake
            $delete_cake = $conn->prepare("
                DELETE FROM cake_options
                WHERE id = ?
                AND archived_at IS NOT NULL
            ");

            $delete_cake->bind_param("i", $cake_id);
            $delete_cake->execute();

            if ($delete_cake->affected_rows <= 0) {
                $delete_cake->close();
                throw new Exception("The cake could not be deleted.");
            }

            $delete_cake->close();

            // 7. Commit database changes
            $conn->commit();
            $transaction_started = false;

            // 8. Delete the associated image after successful commit
            if (!empty($image_to_delete)) {

                $image_filename = basename($image_to_delete);
                $image_path = __DIR__ . "/../assets/images/" . $image_filename;

                if (is_file($image_path) && !@unlink($image_path)) {
                    $message = "Cake permanently deleted, but its image file could not be removed.";
                    $message_type = "error";
                }
            }

            if ($message === "") {
                $message = "Cake permanently deleted successfully.";
                $message_type = "success";
            }

        } catch (Throwable $e) {

            if ($transaction_started) {
                $conn->rollback();
            }

            $message = "Unable to permanently delete this cake. Its order details were protected. Please try again or check the database records.";
            $message_type = "error";
        }
    }
}

// ==========================================
// GET ARCHIVED CAKES
// ==========================================
$result = $conn->query("
    SELECT *
    FROM cake_options
    WHERE archived_at IS NOT NULL
    ORDER BY archived_at DESC
");

// ==========================================
// GET CAKE SIZES
// ==========================================
$all_sizes = [];

if ($result && $result->num_rows > 0) {

    $size_result = $conn->query("
        SELECT cake_id, size_name, price
        FROM cake_sizes
        ORDER BY id ASC
    ");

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
    <title>Archived Cakes | CakeCraft Admin</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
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
            --line-glow: rgba(196, 124, 120, 0.54);
            --glow-card: 0 22px 48px rgba(59, 39, 36, 0.12), 0 0 30px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.3), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --shadow: 0 12px 32px rgba(59, 39, 36, 0.07), 0 0 20px rgba(196, 124, 120, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.92);
            --shadow-lift: 0 20px 44px rgba(59, 39, 36, 0.14);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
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
            min-height: 100vh;
            background:
                radial-gradient(circle at 10% 12%, rgba(249, 226, 216, 0.88), transparent 40%),
                radial-gradient(circle at 90% 18%, rgba(216, 151, 146, 0.28), transparent 44%),
                radial-gradient(circle at 80% 62%, rgba(249, 226, 216, 0.72), transparent 42%),
                radial-gradient(circle at 15% 82%, rgba(236, 212, 203, 0.72), transparent 44%),
                var(--bg);
            color: var(--ink);
            font-family: var(--font-body);
            font-size: 15px;
            line-height: 1.6;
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

        .admin-header,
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
        .admin-header {
            position: sticky;
            top: 0;
            z-index: 20;
            min-height: 76px;
            padding: 14px 6%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            background: linear-gradient(180deg, rgba(255, 252, 250, 0.74) 0%, rgba(255, 246, 242, 0.62) 100%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: 0 10px 30px rgba(59, 39, 36, 0.07), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(22px) saturate(160%);
            -webkit-backdrop-filter: blur(22px) saturate(160%);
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
            font-family: var(--font-display);
            font-size: 27px;
            font-weight: 700;
            letter-spacing: -0.6px;
            line-height: 1;
            transition: transform .26s var(--ease);
        }

        .brand:hover { transform: translateY(-1px); }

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

        .brand span.brand-craft { color: var(--craft-color); }

        .admin-label {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border: 1px solid var(--glass-border);
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: var(--rose-deep);
            font-family: var(--font-body);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.05em;
            box-shadow: 0 3px 10px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            vertical-align: middle;
        }

        .header-actions { display: flex; align-items: center; gap: 10px; }

        .header-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 8px 18px;
            border: 1.5px solid rgba(255, 255, 255, 0.88);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: 999px;
            color: var(--ink);
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .24s var(--ease);
        }

        .header-link:hover {
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            color: var(--rose-darker);
            background: rgba(249, 226, 216, 0.78);
            box-shadow: 0 6px 18px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        .container {
            width: min(1180px, 88%);
            margin: 0 auto;
            padding: 38px 0 68px;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 24px;
            padding: 7px 15px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.58);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            color: var(--rose-deep);
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .22s var(--ease);
        }

        .back-link:hover {
            color: var(--rose-darker);
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateX(-2px);
        }

        .page-heading { margin-bottom: 25px; }

        h1 {
            margin-bottom: 7px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: clamp(30px, 4vw, 39px);
            font-weight: 700;
            line-height: 1.2;
        }

        .subtitle { color: var(--ink-soft); font-size: 14.5px; }

        .toolbar {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 24px;
        }

        .primary-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 43px;
            padding: 10px 22px;
            border: 1px solid rgba(255, 255, 255, 0.56);
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            color: #fff;
            text-decoration: none;
            font-size: 13.5px;
            font-weight: 700;
            box-shadow: 0 8px 18px rgba(166, 90, 86, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.52);
            transition: all .24s var(--ease);
        }

        .primary-link:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.8);
            box-shadow: var(--glow-btn);
            transform: translateY(-1.5px);
        }

        /* GLASS MESSAGE BANNERS */
        .message {
            padding: 15px 20px;
            margin-bottom: 22px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            border-radius: 16px;
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            font-size: 13.5px;
            font-weight: 600;
            box-shadow: var(--shadow);
            animation: ccPanelRise .4s var(--ease) both;
        }

        .message.success {
            background: linear-gradient(135deg, rgba(238, 247, 239, 0.84), rgba(226, 241, 228, 0.76));
            outline: 1px solid rgba(88, 145, 102, 0.28);
            outline-offset: -1px;
            color: #365f41;
        }

        .message.error {
            background: linear-gradient(135deg, rgba(252, 240, 238, 0.86), rgba(248, 226, 223, 0.78));
            outline: 1px solid rgba(182, 82, 76, 0.28);
            outline-offset: -1px;
            color: #963f3b;
        }

        .cake-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
        }

        /* LAYERED GLASS ARCHIVED CAKE CARDS */
        .cake-card {
            min-width: 0;
            overflow: hidden;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 20px;
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.68), transparent 46%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(150%);
            -webkit-backdrop-filter: blur(20px) saturate(150%);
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
            height: 235px;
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
            transition: transform .48s var(--ease), filter .42s var(--ease);
        }

        .cake-card:hover .cake-image,
        .cake-media:hover .cake-image {
            transform: scale(1.07);
            filter: saturate(1.06) contrast(1.02);
        }

        .no-image {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 235px;
            background: linear-gradient(145deg, rgba(247, 238, 234, 0.72), rgba(249, 226, 216, 0.68));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            color: var(--ink-soft);
            font-size: 13px;
        }

        .cake-content { padding: 22px 23px 23px; }

        .cake-content h2 {
            margin-bottom: 9px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 700;
            line-height: 1.25;
        }

        .category {
            display: inline-flex;
            margin-bottom: 13px;
            padding: 5px 14px;
            border: 1px solid rgba(255, 255, 255, 0.94);
            outline: 1px solid rgba(196, 124, 120, 0.28);
            outline-offset: -1px;
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.76), rgba(249, 226, 216, 0.72));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            color: var(--rose-darker);
            font-size: 11px;
            font-weight: 700;
            box-shadow: 0 3px 10px rgba(166, 90, 86, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.96);
        }

        .description {
            margin-bottom: 14px;
            color: var(--ink-soft);
            font-size: 13.5px;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        .price {
            margin-bottom: 15px;
            color: var(--ink-deep);
            font-size: 14px;
            font-weight: 700;
        }

        .sizes {
            padding-top: 14px;
            margin-bottom: 16px;
            border-top: 1px solid rgba(255, 255, 255, 0.82);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
        }

        .sizes strong {
            display: block;
            margin-bottom: 7px;
            color: var(--ink-deep);
            font-size: 12.5px;
        }

        .sizes p {
            margin: 5px 0;
            color: var(--ink-soft);
            font-size: 13px;
        }

        .archived-date {
            margin-bottom: 18px;
            color: var(--ink-soft);
            font-size: 12px;
        }

        .actions {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            padding-top: 15px;
            border-top: 1px solid rgba(255, 255, 255, 0.82);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
        }

        .actions form { margin: 0; }

        .restore-button,
        .permanent-delete-button {
            min-height: 40px;
            padding: 9px 18px;
            border-radius: 999px;
            cursor: pointer;
            font-family: var(--font-body);
            font-size: 13px;
            font-weight: 700;
            transition: all .24s var(--ease);
        }

        .restore-button {
            border: 1px solid rgba(255, 255, 255, 0.54);
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: #fff;
            box-shadow: 0 6px 16px rgba(166, 90, 86, 0.2), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
        }

        .restore-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            box-shadow: var(--glow-btn);
            transform: translateY(-1px);
        }

        .permanent-delete-button {
            border: 1px solid rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(185, 77, 73, 0.48);
            outline-offset: -1px;
            background: rgba(255, 255, 255, 0.66);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: #a33e3a;
            box-shadow: 0 4px 12px rgba(150, 63, 59, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.96);
        }

        .permanent-delete-button:hover {
            background: rgba(252, 232, 230, 0.86);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: #963f3b;
            color: #963f3b;
            box-shadow: 0 6px 16px rgba(185, 77, 73, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        .empty {
            padding: 54px 24px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px dashed rgba(196, 124, 120, 0.45);
            outline-offset: -6px;
            border-radius: 20px;
            background: linear-gradient(160deg, rgba(255, 255, 255, 0.72), rgba(249, 226, 216, 0.56));
            backdrop-filter: blur(18px) saturate(145%);
            -webkit-backdrop-filter: blur(18px) saturate(145%);
            box-shadow: var(--shadow), 0 0 24px rgba(196, 124, 120, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
            text-align: center;
        }

        .empty h2 {
            margin-bottom: 7px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 700;
        }

        .empty p { color: var(--ink-soft); font-size: 13.5px; }

        @media (max-width: 760px) {
            .container {
                width: min(100% - 36px, 600px);
                padding-top: 28px;
            }

            .cake-grid {
                grid-template-columns: 1fr;
                gap: 18px;
            }

            .admin-header {
                padding: 13px 18px;
                flex-wrap: wrap;
            }

            .brand { font-size: 23px; }
        }

        @media (max-width: 440px) {
            .admin-header { align-items: flex-start; }

            .admin-label {
                padding: 3px 8px;
                font-size: 10px;
            }

            .header-link {
                min-height: 36px;
                padding: 7px 12px;
                font-size: 12px;
            }

            .cake-media, .no-image { height: 205px; }
            .cake-content { padding: 19px; }

            .toolbar { justify-content: stretch; }

            .primary-link { width: 100%; }

            .actions { justify-content: flex-start; }

            .restore-button,
            .permanent-delete-button {
                padding: 9px 13px;
                font-size: 12px;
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

<header class="admin-header">
    <div class="brand-wrap">
        <a class="brand" href="dashboard.php">
            <span class="brand-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3v3" />
                    <path d="M12 6c-1.1 0-2 .7-2 1.6 0 .5.2.9.5 1.4" />
                    <path d="M5 12h14a2 2 0 0 1 2 2v5H3v-5a2 2 0 0 1 2-2Z" />
                    <path d="M3 16c1.5 0 2.5-1 4-1s2.5 1 4 1 2.5-1 4-1 2.5 1 4 1 2-.5 2-1" />
                    <path d="M3 19h18" />
                </svg>
            </span>
            <span>Cake<span class="brand-craft">Craft</span></span>
        </a>
        <span class="admin-label">ADMIN</span>
    </div>

    <div class="header-actions">
        <a class="header-link" href="dashboard.php">Dashboard</a>
        <a class="header-link" href="logout.php">Logout</a>
    </div>
</header>

<main class="container">

    <a href="manage_cakes.php" class="back-link">← Back to Manage Cakes</a>

    <div class="page-heading">
        <h1>Archived Cakes</h1>
        <p class="subtitle">View, restore, or permanently delete cakes that have been moved to the archive.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo htmlspecialchars($message_type, ENT_QUOTES, 'UTF-8'); ?>" role="status">
            <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <div class="toolbar">
        <a href="manage_cakes.php" class="primary-link">Manage Active Cakes</a>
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

                        <div class="no-image">No cake image available</div>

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

                        <p class="archived-date">
                            Archived on:
                            <?php
                                echo htmlspecialchars(
                                    date("M d, Y h:i A", strtotime($cake["archived_at"])),
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                            ?>
                        </p>

                        <div class="actions">

                            <!-- RESTORE CAKE -->
                            <form
                                method="POST"
                                onsubmit="return confirm('Restore this cake to Manage Cakes?');"
                            >
                                <input
                                    type="hidden"
                                    name="cake_id"
                                    value="<?php echo (int)$cake["id"]; ?>"
                                >

                                <button
                                    type="submit"
                                    name="restore_cake"
                                    class="restore-button"
                                >
                                    Restore Cake
                                </button>
                            </form>

                            <!-- PERMANENTLY DELETE CAKE -->
                            <form
                                method="POST"
                                onsubmit="return confirm('WARNING: This will permanently delete this cake and its associated sizes and image. Existing orders will be preserved. This action cannot be undone. Are you sure you want to continue?');"
                            >
                                <input
                                    type="hidden"
                                    name="cake_id"
                                    value="<?php echo (int)$cake["id"]; ?>"
                                >

                                <button
                                    type="submit"
                                    name="permanent_delete_cake"
                                    class="permanent-delete-button"
                                >
                                    Delete Permanently
                                </button>
                            </form>

                        </div>
                    </div>
                </article>

            <?php endwhile; ?>

        </div>

    <?php else: ?>

        <div class="empty">
            <h2>No Archived Cakes</h2>
            <p>There are currently no cakes in the archive.</p>
        </div>

    <?php endif; ?>

</main>

</body>
</html>