<?php
session_start();
require_once "../database.php";

// ADMIN LOGIN CHECK
if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

$admin_id = (int) $_SESSION["admin_id"];
$message = "";
$message_type = "";

// CSRF TOKEN
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_token"];

// HANDLE VERIFY / REJECT
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request.");
    }

    $type = $_POST["type"] ?? "";
    $id = (int) ($_POST["id"] ?? 0);
    $action = $_POST["action"] ?? "";
    $reason = trim($_POST["rejection_reason"] ?? "");

    if ($id <= 0 || !in_array($type, ["regular", "custom"], true)) {
        $message = "Invalid payment information.";
        $message_type = "error";
    } else {

        if ($type === "regular") {
            $stmt = $conn->prepare("\n                SELECT customer_id, payment_status\n                FROM orders\n                WHERE id = ?\n            ");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $payment = $result->fetch_assoc();
            $stmt->close();
        } else {
            $stmt = $conn->prepare("\n                SELECT customer_id, payment_status\n                FROM custom_cake_requests\n                WHERE id = ?\n            ");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $payment = $result->fetch_assoc();
            $stmt->close();
        }

        if (!$payment) {
            $message = "Payment record not found.";
            $message_type = "error";

        } elseif ($payment["payment_status"] !== "Pending Verification") {
            $message = "This payment is no longer awaiting verification.";
            $message_type = "error";

        } elseif ($action === "verify") {

            if ($type === "regular") {
                $stmt = $conn->prepare("\n                    UPDATE orders\n                    SET payment_status = 'Paid',\n                        payment_verified_at = NOW(),\n                        payment_verified_by = ?,\n                        payment_rejection_reason = NULL\n                    WHERE id = ?\n                    AND payment_status = 'Pending Verification'\n                ");
                $stmt->bind_param("ii", $admin_id, $id);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $conn->prepare("\n                    UPDATE custom_cake_requests\n                    SET payment_status = 'Paid',\n                        payment_verified_at = NOW(),\n                        payment_verified_by = ?,\n                        payment_rejection_reason = NULL\n                    WHERE id = ?\n                    AND payment_status = 'Pending Verification'\n                ");
                $stmt->bind_param("ii", $admin_id, $id);
                $stmt->execute();
                $stmt->close();
            }

            // CUSTOMER NOTIFICATION
            $customer_id = (int) $payment["customer_id"];
            $title = "Payment Verified";
            $notification_message = ($type === "regular")
                ? "Your payment for Order #$id has been verified. Your payment is now marked as Paid."
                : "Your payment for Custom Cake Request #$id has been verified. Your payment is now marked as Paid.";
            $link = "my_orders.php";

            $stmt = $conn->prepare("\n                INSERT INTO notifications\n                (customer_id, order_id, title, message, link)\n                VALUES (?, ?, ?, ?, ?)\n            ");
            $stmt->bind_param(
                "iisss",
                $customer_id,
                $id,
                $title,
                $notification_message,
                $link
            );
            $stmt->execute();
            $stmt->close();

            $message = "Payment successfully verified!";
            $message_type = "success";

        } elseif ($action === "reject") {

            if ($reason === "") {
                $message = "Please provide a reason for rejecting the payment.";
                $message_type = "error";
            } else {

                if ($type === "regular") {
                    $stmt = $conn->prepare("\n                        UPDATE orders\n                        SET payment_status = 'Rejected',\n                            payment_rejection_reason = ?,\n                            payment_verified_at = NULL,\n                            payment_verified_by = NULL\n                        WHERE id = ?\n                        AND payment_status = 'Pending Verification'\n                    ");
                    $stmt->bind_param("si", $reason, $id);
                    $stmt->execute();
                    $stmt->close();
                } else {
                    $stmt = $conn->prepare("\n                        UPDATE custom_cake_requests\n                        SET payment_status = 'Rejected',\n                            payment_rejection_reason = ?,\n                            payment_verified_at = NULL,\n                            payment_verified_by = NULL\n                        WHERE id = ?\n                        AND payment_status = 'Pending Verification'\n                    ");
                    $stmt->bind_param("si", $reason, $id);
                    $stmt->execute();
                    $stmt->close();
                }

                // CUSTOMER NOTIFICATION
                $customer_id = (int) $payment["customer_id"];
                $title = "Payment Rejected";
                $notification_message = ($type === "regular")
                    ? "Your payment for Order #$id was rejected. Reason: $reason Please submit your payment again."
                    : "Your payment for Custom Cake Request #$id was rejected. Reason: $reason Please submit your payment again.";
                $link = "my_orders.php";

                $stmt = $conn->prepare("\n                    INSERT INTO notifications\n                    (customer_id, order_id, title, message, link)\n                    VALUES (?, ?, ?, ?, ?)\n                ");
                $stmt->bind_param(
                    "iisss",
                    $customer_id,
                    $id,
                    $title,
                    $notification_message,
                    $link
                );
                $stmt->execute();
                $stmt->close();

                $message = "Payment rejected. Customer has been notified.";
                $message_type = "success";
            }

        } else {
            $message = "Invalid action.";
            $message_type = "error";
        }
    }
}

// FETCH REGULAR PAYMENTS
$regular_payments = [];
$sql = "\n    SELECT *\n    FROM orders\n   WHERE payment_status = 'Pending Verification'\n    ORDER BY payment_submitted_at DESC\n";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $regular_payments[] = $row;
    }
}

// FETCH CUSTOM CAKE PAYMENTS
$custom_payments = [];
$sql = "\n    SELECT *\n    FROM custom_cake_requests\n    WHERE payment_status = 'Pending Verification'\n    ORDER BY created_at DESC\n";
$result = $conn->query($sql);
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $custom_payments[] = $row;
    }
}

$total_pending = count($regular_payments) + count($custom_payments);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Verification | CakeCraft Admin</title>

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
            min-height: 100vh;
            background:
                radial-gradient(circle at 10% 12%, rgba(249, 226, 216, 0.88), transparent 40%),
                radial-gradient(circle at 90% 18%, rgba(216, 151, 146, 0.28), transparent 44%),
                radial-gradient(circle at 80% 62%, rgba(249, 226, 216, 0.72), transparent 42%),
                radial-gradient(circle at 15% 82%, rgba(236, 212, 203, 0.72), transparent 44%),
                var(--bg);
            color: var(--ink);
            font-family: var(--font-body);
            font-size: 16px;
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

        .topbar,
        main.container {
            position: relative;
            z-index: 1;
        }

        button,
        input,
        textarea {
            font: inherit;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        /* FROSTED GLASS HEADER / BRAND */
        .topbar {
            position: sticky;
            top: 0;
            z-index: 50;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            padding: 14px var(--gutter);
            background: linear-gradient(180deg, rgba(255, 252, 250, 0.74) 0%, rgba(255, 246, 242, 0.62) 100%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: 0 10px 30px rgba(59, 39, 36, 0.07), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.9);
            -webkit-backdrop-filter: blur(22px) saturate(160%);
            backdrop-filter: blur(22px) saturate(160%);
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
            text-decoration: none;
            color: var(--ink-deep);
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
            line-height: 1.1;
            letter-spacing: -.015em;
        }

        .brand-name span.brand-craft {
            color: var(--craft-color);
        }

        .admin-badge {
            padding: 4px 12px;
            border: 1px solid var(--glass-border);
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: var(--rose-deep);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .05em;
            box-shadow: 0 3px 10px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 0.95);
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 9px 19px;
            border: 1.5px solid rgba(255, 255, 255, 0.88);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            color: var(--ink);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .24s var(--ease);
        }

        .back-btn:hover {
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            color: var(--rose-darker);
            box-shadow: 0 6px 18px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        /* PAGE LAYOUT */
        .container {
            width: 100%;
            max-width: 1240px;
            margin: 0 auto;
            padding: 44px 24px 72px;
        }

        .page-heading {
            margin-bottom: 28px;
        }

        .eyebrow {
            margin-bottom: 8px;
            color: var(--rose-deep);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
        }

        .page-heading h1 {
            margin-bottom: 9px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: clamp(2rem, 4vw, 2.7rem);
            font-weight: 700;
            line-height: 1.15;
            letter-spacing: -.015em;
        }

        .page-heading p {
            color: var(--ink-soft);
            font-size: 16px;
        }

        /* GLASS SUMMARY */
        .summary {
            display: flex;
            align-items: center;
            gap: 18px;
            padding: 22px 25px;
            margin-bottom: 30px;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 20px;
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.68), transparent 48%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(150%);
            -webkit-backdrop-filter: blur(20px) saturate(150%);
            box-shadow: var(--shadow);
            animation: ccPanelRise .5s var(--ease) both;
            transition: transform .26s var(--ease), border-color .26s var(--ease), box-shadow .26s var(--ease);
        }

        .summary:hover {
            transform: translateY(-2px);
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .summary-icon {
            display: grid;
            flex: none;
            place-items: center;
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.86), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            color: var(--rose-deep);
            font-size: 25px;
            box-shadow: 0 6px 14px rgba(166, 90, 86, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
        }

        .summary h2 {
            color: var(--rose-deep);
            font-family: var(--font-display);
            font-size: 32px;
            font-weight: 700;
            line-height: 1.1;
        }

        .summary p {
            margin-top: 4px;
            color: var(--ink-soft);
            font-size: 14px;
        }

        /* GLASS ALERTS */
        .alert {
            padding: 14px 18px;
            margin-bottom: 22px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            border-radius: 16px;
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            font-size: 14px;
            font-weight: 600;
            line-height: 1.6;
            box-shadow: var(--shadow);
            animation: ccPanelRise .4s var(--ease) both;
        }

        .alert.success {
            border-left: 4px solid #426c4e;
            outline: 1px solid rgba(66, 108, 78, 0.24);
            outline-offset: -1px;
            background: linear-gradient(135deg, rgba(242, 249, 243, 0.86), rgba(230, 243, 232, 0.78));
            color: #35583f;
        }

        .alert.error {
            border-left: 4px solid #963f3b;
            outline: 1px solid rgba(150, 63, 59, 0.26);
            outline-offset: -1px;
            background: linear-gradient(135deg, rgba(252, 240, 238, 0.86), rgba(248, 226, 223, 0.78));
            color: #963f3b;
        }

        /* SECTION HEADINGS */
        .section-title {
            margin: 38px 0 18px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 27px;
            font-weight: 700;
            line-height: 1.25;
        }

        .section-description {
            margin: -10px 0 18px;
            color: var(--ink-soft);
            font-size: 14px;
        }

        /* LAYERED GLASS PAYMENT CARDS */
        .payment-card {
            padding: 24px;
            margin-bottom: 22px;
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
            transition: transform .28s var(--ease), border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
        }

        .payment-card:hover {
            transform: translateY(-3px);
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.84), transparent 50%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.84) 0%, var(--glass-bg-mid) 58%, rgba(249, 226, 216, 0.64) 100%);
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .payment-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 14px;
            flex-wrap: wrap;
            padding-bottom: 17px;
            margin-bottom: 19px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.82);
            box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.16);
        }

        .payment-header h3 {
            margin-bottom: 4px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 22px;
            font-weight: 700;
            line-height: 1.3;
        }

        .payment-header p {
            color: var(--ink-soft);
            font-size: 13px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            height: fit-content;
            padding: 7px 14px;
            border: 1px solid rgba(255, 255, 255, 0.94);
            outline: 1px solid rgba(196, 124, 120, 0.28);
            outline-offset: -1px;
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.76), rgba(249, 226, 216, 0.72));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            color: var(--rose-darker);
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.96);
        }

        .badge::before {
            content: "";
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: currentColor;
        }

        .details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }

        .detail {
            min-width: 0;
            padding: 14px 16px;
            border: 1px solid rgba(255, 255, 255, 0.88);
            outline: 1px solid rgba(196, 124, 120, 0.2);
            outline-offset: -1px;
            border-radius: 15px;
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.94);
            transition: border-color .22s var(--ease), background .22s var(--ease), box-shadow .22s var(--ease);
        }

        .detail:hover {
            border-color: rgba(255, 255, 255, 0.98);
            background: rgba(255, 255, 255, 0.74);
            box-shadow: 0 6px 16px rgba(59, 39, 36, 0.06), inset 0 1px 0 rgba(255, 255, 255, 1);
        }

        .detail small {
            display: block;
            margin-bottom: 5px;
            color: var(--ink-soft);
            font-size: 12px;
            font-weight: 500;
        }

        .detail strong {
            display: block;
            color: var(--ink-deep);
            font-size: 15px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        /* GLASS PAYMENT PROOF */
        .proof-section {
            margin: 18px 0 20px;
            padding: 16px 18px;
            border: 1px solid rgba(255, 255, 255, 0.88);
            outline: 1px solid rgba(196, 124, 120, 0.22);
            outline-offset: -1px;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.54);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.94);
        }

        .proof-section h4 {
            margin-bottom: 12px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 18px;
            font-weight: 700;
        }

        .proof-image {
            display: block;
            width: 400px;
            max-width: 100%;
            max-height: 500px;
            object-fit: contain;
            border: 1px solid rgba(255, 255, 255, 0.94);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.78);
            padding: 6px;
            box-shadow: 0 8px 20px rgba(59, 39, 36, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.98);
            transition: transform .36s var(--ease), border-color .28s var(--ease), box-shadow .28s var(--ease);
        }

        .proof-image:hover {
            transform: scale(1.02);
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .proof-link {
            display: inline-block;
            margin-top: 10px;
            color: var(--rose-deep);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: color .2s var(--ease);
        }

        .proof-link:hover {
            color: var(--rose-darker);
            text-decoration: underline;
        }

        .no-proof {
            color: var(--ink-soft);
            font-size: 14px;
        }

        /* ACTIONS */
        .actions {
            display: flex;
            align-items: center;
            gap: 11px;
            flex-wrap: wrap;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid rgba(255, 255, 255, 0.82);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
        }

        .actions form {
            margin: 0;
        }

        .actions button,
        .reject-form button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 42px;
            padding: 10px 20px;
            border: 1px solid rgba(255, 255, 255, 0.54);
            border-radius: 999px;
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: all .24s var(--ease);
        }

        .actions button:hover,
        .reject-form button:hover {
            transform: translateY(-1.5px);
        }

        .verify-btn {
            background: linear-gradient(135deg, rgba(79, 126, 92, 0.92), rgba(60, 99, 71, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: #fff;
            box-shadow: 0 6px 16px rgba(60, 99, 71, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.45);
        }

        .verify-btn:hover {
            background: linear-gradient(135deg, #426c4e, #2f4f38);
            border-color: rgba(255, 255, 255, 0.78);
            box-shadow: 0 10px 24px rgba(60, 99, 71, 0.32), inset 0 1.5px 0 rgba(255, 255, 255, 0.52);
        }

        .reject-btn,
        .confirm-reject {
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: #fff;
            box-shadow: 0 6px 16px rgba(166, 90, 86, 0.2), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
        }

        .reject-btn:hover,
        .confirm-reject:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            box-shadow: var(--glow-btn);
        }

        .reject-form {
            display: none;
            width: 100%;
            padding: 18px;
            margin-top: 14px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            border-radius: 16px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.62), rgba(249, 226, 216, 0.56));
            backdrop-filter: blur(14px) saturate(140%);
            -webkit-backdrop-filter: blur(14px) saturate(140%);
            box-shadow: var(--shadow);
            animation: ccPanelRise .35s var(--ease) both;
        }

        .reject-form.is-open {
            display: block;
        }

        .reject-form textarea {
            display: block;
            width: 100%;
            min-height: 100px;
            padding: 13px 15px;
            margin-bottom: 12px;
            border: 1px solid rgba(255, 255, 255, 0.88);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.72);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
            color: var(--ink);
            font-family: var(--font-body);
            font-size: 14px;
            line-height: 1.5;
            resize: vertical;
            transition: all .22s var(--ease);
        }

        .reject-form textarea:focus {
            outline: none;
            border-color: var(--rose);
            background: rgba(255, 255, 255, 0.92);
            box-shadow: var(--glow-focus);
        }

        .cancel-reject {
            margin-left: 7px;
            background: rgba(255, 255, 255, 0.66) !important;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            color: var(--ink) !important;
            border: 1px solid rgba(255, 255, 255, 0.9) !important;
            outline: 1px solid rgba(196, 124, 120, 0.26) !important;
            outline-offset: -1px !important;
            box-shadow: 0 3px 10px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
        }

        .cancel-reject:hover {
            background: rgba(249, 226, 216, 0.82) !important;
            border-color: rgba(255, 255, 255, 0.98) !important;
            outline-color: var(--rose) !important;
        }

        /* GLASS EMPTY STATE */
        .empty {
            padding: 48px 24px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px dashed rgba(196, 124, 120, 0.45);
            outline-offset: -6px;
            border-radius: 20px;
            background: linear-gradient(160deg, rgba(255, 255, 255, 0.72), rgba(249, 226, 216, 0.56));
            backdrop-filter: blur(18px) saturate(145%);
            -webkit-backdrop-filter: blur(18px) saturate(145%);
            color: var(--ink-soft);
            text-align: center;
            box-shadow: var(--shadow), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
        }

        .empty-icon {
            display: grid;
            place-items: center;
            width: 58px;
            height: 58px;
            margin: 0 auto 15px;
            border-radius: 16px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), var(--glass-blush));
            border: 1px solid var(--glass-border);
            color: var(--rose-deep);
            font-size: 27px;
            box-shadow: 0 6px 14px rgba(166, 90, 86, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
        }

        .empty h3 {
            margin-bottom: 7px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 23px;
            font-weight: 700;
        }

        .empty p {
            font-size: 14px;
        }

        @media (max-width: 700px) {
            .topbar {
                padding: 13px 5%;
            }

            .brand-name {
                font-size: 25px;
            }

            .container {
                padding: 32px 16px 55px;
            }

            .page-heading h1 {
                font-size: 32px;
            }

            .payment-card {
                padding: 20px 17px;
            }

            .summary {
                padding: 19px;
            }
        }

        @media (max-width: 480px) {
            .topbar {
                align-items: flex-start;
                flex-direction: column;
                gap: 12px;
            }

            .back-btn {
                width: 100%;
            }

            .payment-header {
                flex-direction: column;
            }

            .actions {
                align-items: stretch;
                flex-direction: column;
            }

            .actions form,
            .actions button {
                width: 100%;
            }

            .reject-form button {
                width: 100%;
            }

            .cancel-reject {
                margin: 8px 0 0;
            }

            .summary h2 {
                font-size: 28px;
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

<header class="topbar">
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

    <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
</header>

<main class="container">
    <div class="page-heading">
        <p class="eyebrow">Order &amp; Payment Management</p>
        <h1>Payment Verification</h1>
        <p>Review submitted GCash payments and verify or reject customer payment proofs.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?php echo htmlspecialchars($message_type); ?>" role="<?php echo $message_type === "success" ? "status" : "alert"; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="summary">
        <div class="summary-icon" aria-hidden="true">₱</div>
        <div>
            <h2><?php echo (int) $total_pending; ?></h2>
            <p>Payments awaiting verification</p>
        </div>
    </div>

    <?php if ($total_pending === 0): ?>
        <div class="empty">
            <div class="empty-icon" aria-hidden="true">✓</div>
            <h3>No pending payments</h3>
            <p>There are currently no payments waiting for verification.</p>
        </div>
    <?php else: ?>

        <!-- REGULAR ORDERS -->
        <?php if (!empty($regular_payments)): ?>
            <h2 class="section-title">Regular Cake Orders</h2>
            <p class="section-description">GCash payments submitted for regular cake orders.</p>

            <?php foreach ($regular_payments as $payment): ?>
                <?php
                $order_id = (int) $payment["id"];
                $customer_id = (int) $payment["customer_id"];
                $delivery_fee = (float) ($payment["delivery_fee"] ?? 0);
                $cake_total = (float) $payment["total_price"];

                if (($payment["delivery_method"] ?? "") === "Pickup") {
                    $delivery_fee = 0;
                }

                $payable = $cake_total + $delivery_fee;
                $proof_name = basename($payment["payment_proof"] ?? "");
                $proof_path = "../assets/images/payment_proofs/" . rawurlencode($proof_name);
                ?>

                <article class="payment-card">
                    <div class="payment-header">
                        <div>
                            <h3>Order #<?php echo $order_id; ?></h3>
                            <p>Customer ID: <?php echo $customer_id; ?></p>
                        </div>
                        <span class="badge">Pending Verification</span>
                    </div>

                    <div class="details">
                        <div class="detail">
                            <small>Amount to Pay</small>
                            <strong>₱<?php echo number_format($payable, 2); ?></strong>
                        </div>
                        <div class="detail">
                            <small>GCash Reference Number</small>
                            <strong><?php echo htmlspecialchars($payment["gcash_reference_number"] ?? ""); ?></strong>
                        </div>
                        <div class="detail">
                            <small>Delivery Method</small>
                            <strong><?php echo htmlspecialchars($payment["delivery_method"] ?? ""); ?></strong>
                        </div>
                        <div class="detail">
                            <small>Payment Submitted</small>
                            <strong><?php echo htmlspecialchars($payment["payment_submitted_at"] ?? "N/A"); ?></strong>
                        </div>
                    </div>

                    <div class="proof-section">
                        <h4>Payment Screenshot</h4>
                        <?php if ($proof_name !== ""): ?>
                            <a href="<?php echo htmlspecialchars($proof_path); ?>" target="_blank" rel="noopener">
                                <img src="<?php echo htmlspecialchars($proof_path); ?>" class="proof-image" alt="Payment proof">
                            </a>
                            <a href="<?php echo htmlspecialchars($proof_path); ?>" target="_blank" rel="noopener" class="proof-link">Open Full Image</a>
                        <?php else: ?>
                            <p class="no-proof">No payment screenshot found.</p>
                        <?php endif; ?>
                    </div>

                    <div class="actions">
                        <form method="POST" onsubmit="return confirm('Verify this payment and mark it as Paid?');">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <input type="hidden" name="type" value="regular">
                            <input type="hidden" name="id" value="<?php echo $order_id; ?>">
                            <input type="hidden" name="action" value="verify">
                            <button type="submit" class="verify-btn">✓ Verify Payment</button>
                        </form>

                        <button type="button" class="reject-btn" onclick="toggleReject('regular-<?php echo $order_id; ?>')">✕ Reject Payment</button>
                    </div>

                    <form method="POST" class="reject-form" id="regular-<?php echo $order_id; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="type" value="regular">
                        <input type="hidden" name="id" value="<?php echo $order_id; ?>">
                        <input type="hidden" name="action" value="reject">
                        <textarea name="rejection_reason" placeholder="Enter the reason for rejecting this payment..." required></textarea>
                        <button type="submit" class="confirm-reject">Confirm Rejection</button>
                        <button type="button" class="cancel-reject" onclick="toggleReject('regular-<?php echo $order_id; ?>')">Cancel</button>
                    </form>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- CUSTOM CAKE REQUESTS -->
        <?php if (!empty($custom_payments)): ?>
            <h2 class="section-title">Custom Cake Payments</h2>
            <p class="section-description">GCash payments submitted for customized cake requests.</p>

            <?php foreach ($custom_payments as $payment): ?>
                <?php
                $request_id = (int) $payment["id"];
                $customer_id = (int) $payment["customer_id"];
                $payable = (float) ($payment["quoted_price"] ?? 0);
                $proof_name = basename($payment["payment_proof"] ?? "");
                $proof_path = "../assets/images/payment_proofs/" . rawurlencode($proof_name);
                ?>

                <article class="payment-card">
                    <div class="payment-header">
                        <div>
                            <h3>Custom Request #<?php echo $request_id; ?></h3>
                            <p>Customer ID: <?php echo $customer_id; ?></p>
                        </div>
                        <span class="badge">Pending Verification</span>
                    </div>

                    <div class="details">
                        <div class="detail">
                            <small>Quoted Amount to Pay</small>
                            <strong>₱<?php echo number_format($payable, 2); ?></strong>
                        </div>
                        <div class="detail">
                            <small>GCash Reference Number</small>
                            <strong><?php echo htmlspecialchars($payment["gcash_reference"] ?? $payment["gcash_reference_number"] ?? ""); ?></strong>
                        </div>
                        <div class="detail">
                            <small>Cake Size</small>
                            <strong><?php echo htmlspecialchars($payment["cake_size"] ?? "Custom Cake"); ?></strong>
                        </div>
                        <div class="detail">
                            <small>Submitted On</small>
                            <strong><?php echo htmlspecialchars($payment["created_at"] ?? "N/A"); ?></strong>
                        </div>
                    </div>

                    <div class="proof-section">
                        <h4>Payment Screenshot</h4>
                        <?php if ($proof_name !== ""): ?>
                            <a href="<?php echo htmlspecialchars($proof_path); ?>" target="_blank" rel="noopener">
                                <img src="<?php echo htmlspecialchars($proof_path); ?>" class="proof-image" alt="Custom request payment proof">
                            </a>
                            <a href="<?php echo htmlspecialchars($proof_path); ?>" target="_blank" rel="noopener" class="proof-link">Open Full Image</a>
                        <?php else: ?>
                            <p class="no-proof">No payment screenshot found.</p>
                        <?php endif; ?>
                    </div>

                    <div class="actions">
                        <form method="POST" onsubmit="return confirm('Verify this payment and mark it as Paid?');">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <input type="hidden" name="type" value="custom">
                            <input type="hidden" name="id" value="<?php echo $request_id; ?>">
                            <input type="hidden" name="action" value="verify">
                            <button type="submit" class="verify-btn">✓ Verify Payment</button>
                        </form>

                        <button type="button" class="reject-btn" onclick="toggleReject('custom-<?php echo $request_id; ?>')">✕ Reject Payment</button>
                    </div>

                    <form method="POST" class="reject-form" id="custom-<?php echo $request_id; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="type" value="custom">
                        <input type="hidden" name="id" value="<?php echo $request_id; ?>">
                        <input type="hidden" name="action" value="reject">
                        <textarea name="rejection_reason" placeholder="Enter the reason for rejecting this payment..." required></textarea>
                        <button type="submit" class="confirm-reject">Confirm Rejection</button>
                        <button type="button" class="cancel-reject" onclick="toggleReject('custom-<?php echo $request_id; ?>')">Cancel</button>
                    </form>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>

    <?php endif; ?>
</main>

<script>
function toggleReject(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    const isOpen = form.classList.toggle("is-open");
    if (isOpen) {
        const textarea = form.querySelector("textarea");
        if (textarea) textarea.focus();
    }
}
</script>

</body>
</html>