<?php
session_start();
require_once "../database.php";

if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

$customer_id = (int)$_SESSION["customer_id"];

/* CSRF TOKEN */
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

/* HANDLE CANCELLATION AND DELETION */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $csrf_token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $csrf_token)) {
        header("Location: my_orders.php?result=invalid");
        exit();
    }

    /* CANCEL REGULAR ORDER */
    if (isset($_POST["cancel_order"])) {
        $order_id = (int)($_POST["order_id"] ?? 0);

        $cancel_stmt = $conn->prepare("
            UPDATE orders
            SET order_status = 'Cancelled'
            WHERE id = ?
              AND customer_id = ?
              AND order_status = 'Pending'
        ");

        $cancel_stmt->bind_param("ii", $order_id, $customer_id);
        $cancel_stmt->execute();

        $result = $cancel_stmt->affected_rows > 0
            ? "cancel_success"
            : "not_allowed";

        $cancel_stmt->close();

        header("Location: my_orders.php?result=" . $result);
        exit();
    }

    /* CANCEL CUSTOM CAKE REQUEST */
    if (isset($_POST["cancel_custom_request"])) {
        $request_id = (int)($_POST["request_id"] ?? 0);

        $cancel_stmt = $conn->prepare("
            UPDATE custom_cake_requests
            SET request_status = 'Cancelled'
            WHERE id = ?
              AND customer_id = ?
              AND request_status = 'Pending'
        ");

        $cancel_stmt->bind_param("ii", $request_id, $customer_id);
        $cancel_stmt->execute();

        $result = $cancel_stmt->affected_rows > 0
            ? "cancel_success"
            : "not_allowed";

        $cancel_stmt->close();

        header("Location: my_orders.php?result=" . $result);
        exit();
    }

    /* DELETE REGULAR ORDER - SOFT DELETE */
    if (isset($_POST["delete_order"])) {
        $order_id = (int)($_POST["order_id"] ?? 0);

        try {
            $delete_stmt = $conn->prepare("
                UPDATE orders
                SET customer_removed_at = NOW()
                WHERE id = ?
                  AND customer_id = ?
                  AND LOWER(TRIM(order_status)) IN ('completed', 'cancelled')
                  AND customer_removed_at IS NULL
            ");

            $delete_stmt->bind_param("ii", $order_id, $customer_id);
            $delete_stmt->execute();

            $deleted = $delete_stmt->affected_rows > 0;
            $delete_stmt->close();

            $result = $deleted ? "delete_success" : "delete_not_allowed";

        } catch (Throwable $e) {
            $result = "delete_failed";
        }

        header("Location: my_orders.php?result=" . $result);
        exit();
    }

    /* DELETE CUSTOM CAKE REQUEST - SOFT DELETE */
    if (isset($_POST["delete_custom_request"])) {
        $request_id = (int)($_POST["request_id"] ?? 0);

        try {
            $delete_stmt = $conn->prepare("
                UPDATE custom_cake_requests
                SET customer_removed_at = NOW()
                WHERE id = ?
                  AND customer_id = ?
                  AND LOWER(TRIM(request_status)) IN ('completed', 'cancelled')
                  AND customer_removed_at IS NULL
            ");

            $delete_stmt->bind_param("ii", $request_id, $customer_id);
            $delete_stmt->execute();

            $deleted = $delete_stmt->affected_rows > 0;
            $delete_stmt->close();

            $result = $deleted ? "delete_success" : "delete_not_allowed";

        } catch (Throwable $e) {
            $result = "delete_failed";
        }

        header("Location: my_orders.php?result=" . $result);
        exit();
    }
}

$result_message = $_GET["result"] ?? "";

/* ==========================================
   GET REGULAR ORDERS
   Uses current customer name first,
   then falls back to the saved order name
========================================== */
$stmt = $conn->prepare("
    SELECT
        o.id,
        o.customer_name,
        COALESCE(
            NULLIF(TRIM(cust.full_name), ''),
            NULLIF(TRIM(CONCAT_WS(' ', cust.first_name, cust.last_name)), ''),
            o.customer_name
        ) AS display_customer_name,
        o.contact_number,
        o.delivery_address,
        o.delivery_method,
        o.delivery_fee,
        o.total_price,
        o.quantity,
        o.preferred_date,
        o.special_instructions,
        o.order_status,
        o.created_at,
        o.payment_method,
        o.payment_status,
        o.gcash_reference_number,
        o.payment_proof,
        o.payment_submitted_at,
        o.payment_verified_at,
        o.payment_rejection_reason,
        COALESCE(c.cake_name, o.cake_name_snapshot, 'Cake Order') AS cake_name,
        COALESCE(s.size_name, o.cake_size_snapshot, 'Not specified') AS size_name,
        s.price
    FROM orders o
    LEFT JOIN customers cust
        ON o.customer_id = cust.id
    LEFT JOIN cake_options c
        ON o.cake_id = c.id
    LEFT JOIN cake_sizes s
        ON o.cake_size_id = s.id
    WHERE o.customer_id = ?
      AND o.customer_removed_at IS NULL
    ORDER BY o.created_at DESC
");

$stmt->bind_param("i", $customer_id);
$stmt->execute();
$orders = $stmt->get_result();

/* GET CUSTOM CAKE REQUESTS */
$custom_stmt = $conn->prepare("
    SELECT
        custom_cake_requests.*,
        customers.full_name,
        customers.phone
    FROM custom_cake_requests
    INNER JOIN customers
        ON custom_cake_requests.customer_id = customers.id
    WHERE custom_cake_requests.customer_id = ?
      AND custom_cake_requests.customer_removed_at IS NULL
    ORDER BY custom_cake_requests.created_at DESC
");

$custom_stmt->bind_param("i", $customer_id);
$custom_stmt->execute();
$custom_requests = $custom_stmt->get_result();

/* HELPER FUNCTIONS */
function order_status_class($status) {
    $key = strtolower(trim((string)$status));
    $key = str_replace([" ", "_"], "-", $key);

    return in_array($key, [
        "pending",
        "approved",
        "ready-for-pickup",
        "out-for-delivery",
        "completed",
        "cancelled"
    ], true) ? $key : "pending";
}

function order_status_label($status) {
    $status = trim((string)$status);

    if (strcasecmp($status, "ready for pickup") === 0) {
        return "Ready for Pickup";
    }

    if (strcasecmp($status, "out for delivery") === 0) {
        return "Out for Delivery";
    }

    if (strcasecmp($status, "pick-up") === 0) {
        return "Pick-up";
    }

    return $status !== "" ? $status : "Pending";
}

function is_pickup_method($method) {
    $method = strtolower(trim((string)$method));

    return in_array($method, ["pick-up", "pickup", "pick up"], true);
}

function is_delivery_method($method) {
    return strtolower(trim((string)$method)) === "delivery";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Orders | CakeCraft</title>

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
    --line-strong: #e0cbc3;
    --line-glow: rgba(196, 124, 120, 0.56);
    --glow-card: 0 24px 52px rgba(59, 39, 36, 0.13), 0 0 34px rgba(196, 124, 120, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
    --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.3), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
    --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
    --font-body: 'DM Sans', system-ui, sans-serif;
    --font-display: 'Playfair Display', Georgia, serif;
    --gutter: max(6%, calc((100vw - 1180px) / 2));
    --shadow: 0 14px 36px rgba(59, 39, 36, 0.08), 0 0 22px rgba(196, 124, 120, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.94);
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
    font-size: 16px;
    line-height: 1.6;
    background:
        radial-gradient(circle at 8% 10%, rgba(250, 224, 213, 0.92), transparent 42%),
        radial-gradient(circle at 92% 16%, rgba(216, 151, 146, 0.32), transparent 46%),
        radial-gradient(circle at 78% 64%, rgba(250, 224, 213, 0.78), transparent 44%),
        radial-gradient(circle at 16% 84%, rgba(236, 210, 200, 0.78), transparent 46%),
        var(--bg);
    color: var(--ink);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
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
div.container {
    position: relative;
    z-index: 1;
}

h1, h2, h3, h4 {
    font-family: var(--font-display);
    color: var(--ink-deep);
}

button, input, select, textarea {
    font: inherit;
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
    letter-spacing: -.015em;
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

/* Glass Page Heading */
.page-heading {
    position: relative;
    overflow: hidden;
    padding: 56px var(--gutter) 48px;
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
    margin-bottom: 12px;
    animation: ccPanelRise .5s var(--ease) both;
}

.subtitle {
    color: var(--ink-soft);
    font-size: 16px;
    animation: ccPanelRise .6s var(--ease) both;
}

.jump-links {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 24px;
}

.jump-links a {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 18px;
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.58);
    backdrop-filter: blur(12px) saturate(145%);
    -webkit-backdrop-filter: blur(12px) saturate(145%);
    color: var(--ink);
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.96);
    transition: all .22s var(--ease);
}

.jump-links a:hover {
    border-color: rgba(255, 255, 255, 1);
    outline-color: var(--rose);
    background: rgba(250, 224, 213, 0.78);
    color: var(--rose-darker);
    box-shadow: 0 6px 16px rgba(196, 124, 120, 0.2), inset 0 1px 0 rgba(255, 255, 255, 1);
    transform: translateY(-1px);
}

.count {
    min-width: 24px;
    padding: 0 7px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.78);
    border: 1px solid rgba(255, 255, 255, 0.92);
    color: var(--rose-deep);
    font-size: 12px;
    font-weight: 700;
    text-align: center;
}

.container {
    flex: 1;
    width: 100%;
    max-width: 1000px;
    margin: 0 auto;
    padding: 44px 24px 72px;
}

.section-title {
    display: flex;
    align-items: center;
    gap: 12px;
    font-family: var(--font-display);
    font-size: 27px;
    font-weight: 700;
    margin-bottom: 24px;
    scroll-margin-top: 96px;
}

.section-title.spaced {
    margin-top: 56px;
}

.section-title .count {
    font-family: var(--font-body);
    font-size: 13px;
    font-weight: 600;
    background: rgba(255, 255, 255, 0.68);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    border: 1px solid rgba(255, 255, 255, 0.92);
    outline: 1px solid rgba(196, 124, 120, 0.24);
    padding: 1px 9px;
}

/* Layered Glass Order Cards */
.order-card {
    background:
        radial-gradient(circle at 92% 14%, rgba(250, 224, 213, 0.72), transparent 48%),
        linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
    backdrop-filter: blur(22px) saturate(155%);
    -webkit-backdrop-filter: blur(22px) saturate(155%);
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    border-radius: 22px;
    padding: 28px 30px;
    margin-bottom: 26px;
    box-shadow: var(--shadow);
    animation: ccPanelRise .55s var(--ease) both;
    transition: border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
}

.order-card:hover {
    background:
        radial-gradient(circle at 92% 14%, rgba(250, 224, 213, 0.86), transparent 52%),
        linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.66) 100%);
    border-color: rgba(255, 255, 255, 1);
    box-shadow: var(--glow-card);
}

.order-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 14px;
    padding-bottom: 20px;
    margin-bottom: 22px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.85);
    box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.16);
}

.order-header h2 {
    font-family: var(--font-display);
    font-size: 24px;
    font-weight: 700;
    line-height: 1.25;
}

.order-number {
    margin-top: 3px;
    color: var(--ink-soft);
    font-size: 14px;
    font-weight: 500;
}

/* Glass Status Pills */
.status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex: none;
    padding: 6px 14px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.85);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    background: rgba(255, 241, 214, 0.78);
    color: #8a5a00;
    box-shadow: 0 3px 10px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.9);
}

.status::before {
    content: "";
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: currentColor;
}

.status.approved { background: rgba(229, 243, 232, 0.8); color: #1f6a37; }
.status.completed { background: rgba(227, 239, 255, 0.82); color: #1f559a; }
.status.cancelled { background: rgba(253, 232, 230, 0.82); color: #9b1c1c; }
.status.ready-for-pickup { background: rgba(255, 240, 220, 0.82); color: #9b641c; }
.status.out-for-delivery { background: rgba(232, 232, 255, 0.82); color: #5454a0; }

/* Glass Status Notices */
.status-notice {
    margin: 0 0 22px;
    padding: 15px 18px;
    border: 1px solid rgba(255, 255, 255, 0.88);
    border-left: 4px solid var(--rose-deep);
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.68), rgba(250, 224, 213, 0.62));
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    color: var(--ink);
    border-radius: 14px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    font-size: 14px;
    line-height: 1.6;
}

.status-notice strong {
    display: block;
    margin-bottom: 3px;
    font-size: 15px;
}

.status-notice.ready {
    border-color: rgba(255, 255, 255, 0.9);
    border-left-color: #278348;
    background: linear-gradient(135deg, rgba(237, 248, 240, 0.82), rgba(220, 242, 227, 0.72));
    color: #216b3a;
}

.status-notice.delivery {
    border-color: rgba(255, 255, 255, 0.9);
    border-left-color: #6262a8;
    background: linear-gradient(135deg, rgba(240, 240, 255, 0.82), rgba(226, 226, 252, 0.72));
    color: #4d4d91;
}

.status-notice.completed {
    border-color: rgba(255, 255, 255, 0.9);
    border-left-color: #2c6bb0;
    background: linear-gradient(135deg, rgba(237, 245, 255, 0.82), rgba(219, 234, 254, 0.72));
    color: #1f559a;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 22px 24px;
}

.span-2 {
    grid-column: span 2;
}

.detail-label {
    color: var(--ink-soft);
    font-size: 13px;
    font-weight: 500;
    margin-bottom: 4px;
}

.detail-value {
    font-size: 15px;
    font-weight: 600;
    line-height: 1.5;
    color: var(--ink-deep);
    overflow-wrap: anywhere;
}

/* Glass Price Breakdown & Total */
.price-breakdown {
    margin-top: 26px;
    padding: 18px 22px;
    background: linear-gradient(155deg, rgba(255, 255, 255, 0.66), rgba(250, 224, 213, 0.56));
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.22);
    outline-offset: -1px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.96);
    border-radius: 16px;
}

.price-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    padding: 7px 0;
    font-size: 14px;
}

.price-row strong {
    font-weight: 600;
    text-align: right;
}

.price-pending {
    color: var(--ink-soft);
    font-size: 14px !important;
    font-weight: 600 !important;
}

.total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    background: linear-gradient(155deg, rgba(255, 255, 255, 0.68), rgba(250, 224, 213, 0.58));
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.22);
    outline-offset: -1px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.96);
    padding: 18px 22px;
    border-radius: 16px;
    margin-top: 26px;
    font-weight: 500;
}

.price-breakdown .total {
    margin: 14px -22px -18px;
    border: none;
    outline: none;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9);
    border-top: 1px solid rgba(196, 124, 120, 0.24);
    border-radius: 0 0 16px 16px;
}

.total span {
    font-size: 15px;
}

.total strong {
    font-family: var(--font-display);
    font-size: 28px;
    font-weight: 700;
    color: var(--rose-deep);
}

.total strong.price-pending {
    font-family: var(--font-body);
    font-size: 15px;
    color: var(--ink-soft);
}

.order-actions {
    margin-top: 20px;
    display: flex;
    justify-content: flex-end;
}

.order-actions form {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.cancel-btn {
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(155, 28, 28, 0.24);
    outline-offset: -1px;
    background: rgba(255, 255, 255, 0.66);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: #9b1c1c;
    padding: 10px 22px;
    border-radius: 999px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.96);
    transition: all .22s var(--ease);
}

.cancel-btn:hover {
    background: rgba(253, 232, 230, 0.84);
    border-color: rgba(255, 255, 255, 1);
    outline-color: rgba(155, 28, 28, 0.42);
    transform: translateY(-1px);
}

.delete-btn {
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(155, 28, 28, 0.28);
    outline-offset: -1px;
    background: rgba(253, 232, 230, 0.72);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: #9b1c1c;
    padding: 10px 22px;
    border-radius: 999px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(155, 28, 28, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.96);
    transition: all .22s var(--ease);
}

.delete-btn:hover {
    background: rgba(251, 214, 210, 0.88);
    border-color: rgba(255, 255, 255, 1);
    outline-color: rgba(155, 28, 28, 0.46);
    transform: translateY(-1px);
}

/* Layered Glass Payment Section */
.payment-section {
    margin-top: 20px;
    padding: 20px;
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.22);
    outline-offset: -1px;
    background: linear-gradient(160deg, rgba(255, 255, 255, 0.68), rgba(250, 224, 213, 0.56));
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.96);
    border-radius: 16px;
}

.payment-section h3 {
    font-family: var(--font-display);
    font-size: 21px;
    font-weight: 700;
    margin-bottom: 8px;
}

.payment-section p {
    font-size: 14px;
    color: var(--ink-soft);
    margin: 10px 0 12px;
}

.payment-status {
    display: inline-flex;
    align-items: center;
    padding: 6px 13px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.85);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9);
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 4px;
}

.payment-status.unpaid {
    background: rgba(255, 241, 214, 0.8);
    color: #8a5a00;
}

.payment-status.verification {
    background: rgba(227, 239, 255, 0.82);
    color: #1f559a;
}

.payment-status.paid {
    background: rgba(229, 243, 232, 0.82);
    color: #1f6a37;
}

.payment-status.rejected {
    background: rgba(253, 232, 230, 0.82);
    color: #9b1c1c;
}

.pay-btn {
    display: inline-block;
    text-decoration: none;
    text-align: center;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.54);
    color: #fff;
    padding: 12px 24px;
    border-radius: 999px;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 8px 20px rgba(166, 90, 86, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
    transition: all .22s var(--ease);
}

.pay-btn:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
    border-color: rgba(255, 255, 255, 0.78);
    box-shadow: var(--glow-btn);
    transform: translateY(-1.5px);
}

.payment-rejection {
    margin: 10px 0 15px;
    padding: 12px 15px;
    border: 1px solid rgba(255, 255, 255, 0.88);
    border-left: 4px solid #9b1c1c;
    background: rgba(253, 236, 234, 0.84);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    color: #9b1c1c;
    border-radius: 12px;
    font-size: 14px;
}

.payment-reminder {
    margin: 12px 0 0;
    padding: 13px 15px;
    border: 1px solid rgba(255, 255, 255, 0.88);
    border-left: 4px solid #b57c00;
    background: rgba(255, 245, 220, 0.84);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    color: #805500;
    border-radius: 12px;
    font-size: 14px;
    line-height: 1.6;
}

.payment-reminder strong {
    display: block;
    margin-bottom: 3px;
}

/* Glass Alerts */
.alert {
    display: flex;
    gap: 10px;
    align-items: flex-start;
    padding: 13px 16px;
    border: 1px solid rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(16px) saturate(145%);
    -webkit-backdrop-filter: blur(16px) saturate(145%);
    border-radius: 14px;
    margin-bottom: 28px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.6;
    box-shadow: var(--shadow);
}

.alert svg {
    flex: none;
    width: 18px;
    height: 18px;
    margin-top: 2px;
}

.alert-success {
    background: linear-gradient(135deg, rgba(242, 249, 243, 0.88), rgba(232, 246, 236, 0.78));
    outline: 1px solid rgba(23, 96, 47, 0.22);
    outline-offset: -1px;
    color: #17602f;
    border-left: 4px solid #17602f;
}

.alert-error {
    background: linear-gradient(135deg, rgba(252, 240, 238, 0.88), rgba(253, 236, 234, 0.78));
    outline: 1px solid rgba(155, 28, 28, 0.24);
    outline-offset: -1px;
    color: #9b1c1c;
    border-left: 4px solid #9b1c1c;
}

/* Glass Empty State */
.empty {
    background:
        radial-gradient(circle at 85% 20%, rgba(250, 224, 213, 0.74), transparent 52%),
        linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
    backdrop-filter: blur(20px) saturate(150%);
    -webkit-backdrop-filter: blur(20px) saturate(150%);
    border: 1.5px dashed rgba(196, 124, 120, 0.55);
    border-radius: 20px;
    text-align: center;
    padding: 56px 24px;
    margin-bottom: 30px;
    box-shadow: var(--shadow);
}

.empty h2 {
    font-family: var(--font-display);
    font-size: 26px;
    font-weight: 700;
    margin-bottom: 10px;
}

.empty p {
    color: var(--ink-soft);
    font-size: 15px;
    max-width: 420px;
    margin: 0 auto;
}

.browse-btn {
    display: inline-block;
    margin-top: 24px;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.54);
    color: #fff;
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    padding: 14px 30px;
    border-radius: 999px;
    box-shadow: 0 8px 20px rgba(166, 90, 86, .24), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
    transition: all .22s var(--ease);
}

.browse-btn:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
    border-color: rgba(255, 255, 255, 0.78);
    box-shadow: var(--glow-btn);
    transform: translateY(-1.5px);
}

.custom-content-grid {
    display: grid;
    grid-template-columns: 240px minmax(0, 1fr);
    gap: 26px;
    align-items: start;
}

.image-container {
    margin: 0;
}

.image-container .detail-label {
    margin-bottom: 10px;
}

.design-image {
    display: block;
    width: 100%;
    height: 250px;
    object-fit: contain;
    border: 1px solid rgba(255, 255, 255, 0.92);
    outline: 1px solid rgba(196, 124, 120, 0.24);
    outline-offset: -1px;
    border-radius: 16px;
    background: linear-gradient(145deg, rgba(255, 255, 255, 0.72), rgba(250, 224, 213, 0.76));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    box-shadow: inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
    transition: all .25s var(--ease);
}

.image-container a {
    display: block;
}

.image-container a:hover .design-image {
    border-color: rgba(255, 255, 255, 1);
    outline-color: var(--line-glow);
    box-shadow: 0 10px 24px rgba(73, 48, 45, .14), 0 0 18px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 1);
}

.custom-details-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px 20px;
}

.custom-details-grid .span-2 {
    grid-column: 1 / -1;
}

.custom-content-grid + .total {
    margin-top: 22px;
}

.notice {
    margin-top: 18px;
    padding: 14px 16px;
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.66), rgba(250, 224, 213, 0.58));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.22);
    outline-offset: -1px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.96);
    border-radius: 14px;
    color: var(--ink-soft);
    font-size: 14px;
    line-height: 1.6;
}

@media (max-width: 800px) {
    .details-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .custom-content-grid {
        grid-template-columns: 210px minmax(0, 1fr);
        gap: 20px;
    }

    .design-image {
        height: 220px;
    }
}

@media (max-width: 700px) {
    header {
        flex-direction: column;
        gap: 12px;
        padding: 14px 6%;
    }

    .logo {
        font-size: 26px;
    }

    nav {
        flex-wrap: wrap;
        justify-content: center;
        gap: 8px 20px;
    }

    nav a {
        font-size: 14px;
    }

    .page-heading {
        padding: 40px 6% 36px;
    }

    .page-heading h1 {
        font-size: 36px;
    }

    .subtitle {
        font-size: 15px;
    }

    .container {
        padding: 32px 16px 56px;
    }

    .order-card {
        padding: 22px 18px;
    }

    .custom-content-grid {
        grid-template-columns: 1fr;
        gap: 22px;
    }

    .image-container {
        max-width: 320px;
        width: 100%;
    }

    .design-image {
        height: 260px;
    }

    .section-title {
        font-size: 24px;
    }

    .order-header h2 {
        font-size: 22px;
    }
}

@media (max-width: 480px) {
    .details-grid {
        grid-template-columns: 1fr;
    }

    .span-2 {
        grid-column: auto;
    }

    .custom-details-grid .span-2 {
        grid-column: 1 / -1;
    }

    .order-header {
        flex-direction: column;
    }

    .status {
        align-self: flex-start;
    }

    .order-actions form {
        width: 100%;
        flex-direction: column;
    }

    .order-actions .cancel-btn,
    .order-actions .delete-btn {
        width: 100%;
    }

    .total {
        padding: 16px;
    }

    .price-breakdown {
        padding: 16px;
    }

    .price-breakdown .total {
        margin: 14px -16px -16px;
    }

    .total strong {
        font-size: 24px;
    }

    .jump-links a {
        font-size: 13px;
        padding: 8px 14px;
    }

    .pay-btn {
        width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {
    html {
        scroll-behavior: auto;
    }

    *, *::before, *::after {
        transition-duration: .01ms !important;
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
        <a href="cakes.php">Cakes</a>
        <a href="my_orders.php" class="active" aria-current="page">My Orders</a>
        <a href="logout.php" class="logout">Logout</a>
    </nav>
</header>

<section class="page-heading">
    <h1>My orders</h1>
    <p class="subtitle">View and monitor your CakeCraft orders.</p>

    <div class="jump-links">
        <a href="#orders">
            Regular orders
            <span class="count"><?php echo (int)$orders->num_rows; ?></span>
        </a>

        <a href="#custom">
            Custom requests
            <span class="count"><?php echo (int)$custom_requests->num_rows; ?></span>
        </a>
    </div>
</section>

<div class="container">

    <!-- RESULT MESSAGES -->
    <?php if($result_message === "cancel_success"): ?>

        <div class="alert alert-success" role="status">
            <span>✓</span>
            <span>Your order/request has been successfully cancelled.</span>
        </div>

    <?php elseif($result_message === "delete_success"): ?>

        <div class="alert alert-success" role="status">
            <span>✓</span>
            <span>The selected order/request has been removed from your order history.</span>
        </div>

    <?php elseif($result_message === "not_allowed" || $result_message === "delete_not_allowed"): ?>

        <div class="alert alert-error" role="alert">
            <span>!</span>
            <span>This order/request cannot be cancelled or deleted because of its current status.</span>
        </div>

    <?php elseif($result_message === "delete_failed"): ?>

        <div class="alert alert-error" role="alert">
            <span>!</span>
            <span>Unable to remove this order/request from your history. Please try again or contact the administrator.</span>
        </div>

    <?php elseif($result_message === "invalid"): ?>

        <div class="alert alert-error" role="alert">
            <span>!</span>
            <span>Invalid request. Please try again.</span>
        </div>

    <?php endif; ?>


    <!-- ==========================================
         REGULAR CAKE ORDERS
    =========================================== -->

    <h2 class="section-title" id="orders">Regular cake orders</h2>

    <?php if($orders->num_rows > 0): ?>

        <?php while($order = $orders->fetch_assoc()): ?>

            <?php
            $status_raw = trim((string)($order["order_status"] ?? "Pending"));
            $status_lower = strtolower($status_raw);
            $status_class = order_status_class($status_raw);
            $display_status = order_status_label($status_raw);

            $method = $order["delivery_method"] ?? "";
            $pickup = is_pickup_method($method);
            $delivery = is_delivery_method($method);

            $completed = $status_lower === "completed";

            $payment_method = $order["payment_method"] ?? "";
            $payment_status = $order["payment_status"] ?? "Unpaid";

            // Show Cash as Paid to the customer once the admin marks the order Completed.
            if($payment_method === "Cash" && $completed) {
                $payment_status = "Paid";
            }

            $cake_subtotal = (float)($order["total_price"] ?? 0);

            $delivery_fee = $order["delivery_fee"];
            $fee_is_set = $delivery_fee !== null && $delivery_fee !== "";

            if($pickup) {
                $delivery_fee = 0;
                $fee_is_set = true;
            }

            $grand_total = $fee_is_set
                ? $cake_subtotal + (float)$delivery_fee
                : null;

            $can_pay = (
                $payment_method === "GCash" &&
                $status_lower === "approved" &&
                $fee_is_set &&
                in_array(
                    $order["payment_status"] ?? "Unpaid",
                    ["Unpaid", "Rejected"],
                    true
                )
            );
            ?>

            <div class="order-card">

                <div class="order-header">
                    <div>
                        <h2>
                            <?php echo htmlspecialchars($order["cake_name"] ?? "Cake Order"); ?>
                        </h2>

                        <p class="order-number">
                            Order #<?php echo (int)$order["id"]; ?>
                        </p>
                    </div>

                    <span class="status <?php echo htmlspecialchars($status_class); ?>">
                        <?php echo htmlspecialchars($display_status); ?>
                    </span>
                </div>

                <?php if($status_lower === "ready for pickup"): ?>

                    <div class="status-notice ready">
                        <strong>🎂 Your cake is ready for pickup!</strong>
                        Your order is ready. You may now collect your cake at CakeCraft.
                    </div>

                <?php elseif($status_lower === "out for delivery"): ?>

                    <div class="status-notice delivery">
                        <strong>🚚 Your cake is out for delivery!</strong>
                        Your order is on its way to your provided delivery address.
                    </div>

                <?php elseif($completed): ?>

                    <div class="status-notice completed">
                        <strong>🎉 Your order is completed!</strong>

                        <?php
                        echo $pickup
                            ? "Your cake has been marked as picked up. Thank you for ordering from CakeCraft!"
                            : "Your cake order has been marked as successfully delivered. Thank you for ordering from CakeCraft!";
                        ?>
                    </div>

                <?php endif; ?>


                <div class="details-grid">

                    <div>
                        <p class="detail-label">Cake size</p>
                        <p class="detail-value">
                            <?php echo htmlspecialchars($order["size_name"] ?? "Not specified"); ?>
                        </p>
                    </div>

                    <div>
                        <p class="detail-label">Quantity</p>
                        <p class="detail-value">
                            <?php echo (int)$order["quantity"]; ?>
                        </p>
                    </div>

                    <div>
                        <p class="detail-label">Preferred date</p>
                        <p class="detail-value">
                            <?php
                            echo !empty($order["preferred_date"])
                                ? date("F d, Y", strtotime($order["preferred_date"]))
                                : "Not specified";
                            ?>
                        </p>
                    </div>

                    <div>
                        <p class="detail-label">Order date</p>
                        <p class="detail-value">
                            <?php echo date("F d, Y", strtotime($order["created_at"])); ?>
                        </p>
                    </div>

                    <div class="span-2">
                        <p class="detail-label">Customer name</p>
                        <p class="detail-value">
                            <?php echo htmlspecialchars($order["display_customer_name"] ?? $order["customer_name"] ?? "Not available"); ?>
                        </p>
                    </div>

                    <div class="span-2">
                        <p class="detail-label">Contact number</p>
                        <p class="detail-value">
                            <?php echo htmlspecialchars($order["contact_number"]); ?>
                        </p>
                    </div>

                    <div>
                        <p class="detail-label">Delivery method</p>
                        <p class="detail-value">
                            <?php echo htmlspecialchars($method ?: "Not specified"); ?>
                        </p>
                    </div>

                    <div>
                        <p class="detail-label">Payment method</p>
                        <p class="detail-value">
                            <?php echo htmlspecialchars($payment_method ?: "Not specified"); ?>
                        </p>
                    </div>

                    <div class="span-2">
                        <p class="detail-label">Delivery address</p>
                        <p class="detail-value">
                            <?php
                            echo $pickup
                                ? "No delivery address required — Customer will pick up the order."
                                : nl2br(htmlspecialchars($order["delivery_address"] ?? "Not specified"));
                            ?>
                        </p>
                    </div>

                    <div class="span-2">
                        <p class="detail-label">Special instructions</p>
                        <p class="detail-value">
                            <?php
                            echo !empty($order["special_instructions"])
                                ? nl2br(htmlspecialchars($order["special_instructions"]))
                                : "None";
                            ?>
                        </p>
                    </div>

                </div>


                <!-- PRICE BREAKDOWN -->
                <div class="price-breakdown">

                    <div class="price-row">
                        <span>Cake subtotal</span>
                        <strong>₱<?php echo number_format($cake_subtotal, 2); ?></strong>
                    </div>

                    <div class="price-row">
                        <span>Delivery fee</span>

                        <strong>
                            <?php
                            echo $fee_is_set
                                ? "₱" . number_format((float)$delivery_fee, 2)
                                : "<span class=\"price-pending\">Pending delivery fee</span>";
                            ?>
                        </strong>
                    </div>

                    <div class="total">
                        <span>Grand total</span>

                        <strong<?php echo !$fee_is_set ? ' class="price-pending"' : ''; ?>>
                            <?php
                            echo $fee_is_set
                                ? "₱" . number_format((float)$grand_total, 2)
                                : "Awaiting delivery fee";
                            ?>
                        </strong>
                    </div>

                </div>


                <!-- PAYMENT SECTION -->
                <?php if($payment_method === "Cash"): ?>

                    <div class="payment-section">
                        <h3>Payment</h3>

                        <span class="payment-status <?php echo $payment_status === "Paid" ? "paid" : "unpaid"; ?>">
                            <?php echo htmlspecialchars($payment_status); ?>
                        </span>

                        <p>
                            <?php
                            echo $payment_status === "Paid"
                                ? "Your cash payment has been marked as received because your order is completed."
                                : "You selected cash payment. Please pay upon delivery or pick-up of your order.";
                            ?>
                        </p>
                    </div>

                <?php elseif($payment_method === "GCash" && $status_lower === "approved" && $fee_is_set): ?>

                    <div class="payment-section">
                        <h3>Payment</h3>

                        <?php if($payment_status === "Paid"): ?>

                            <span class="payment-status paid">Paid</span>
                            <p>Your payment has been verified by the admin.</p>

                        <?php elseif($payment_status === "Pending Verification"): ?>

                            <span class="payment-status verification">Pending Verification</span>
                            <p>Your payment proof has been submitted. Please wait while the admin verifies your payment.</p>

                        <?php elseif($payment_status === "Rejected"): ?>

                            <span class="payment-status rejected">Payment Rejected</span>

                            <?php if(!empty($order["payment_rejection_reason"])): ?>
                                <div class="payment-rejection">
                                    <strong>Reason:</strong><br>
                                    <?php echo nl2br(htmlspecialchars($order["payment_rejection_reason"])); ?>
                                </div>
                            <?php endif; ?>

                            <p>Please submit a new payment proof to continue.</p>

                        <?php else: ?>

                            <span class="payment-status unpaid">Unpaid</span>
                            <p>Your order has been approved and the final amount has been confirmed. You may now proceed with your GCash payment.</p>

                        <?php endif; ?>


                        <?php if($can_pay): ?>

                            <a href="payment.php?type=regular&amp;id=<?php echo (int)$order["id"]; ?>" class="pay-btn">
                                <?php
                                echo ($order["payment_status"] ?? "") === "Rejected"
                                    ? "Resubmit Payment"
                                    : "Pay via GCash";
                                ?>
                            </a>

                        <?php endif; ?>


                        <?php if($payment_status !== "Paid"): ?>

                            <div class="payment-reminder">
                                <strong>Payment Reminder</strong>
                                Your order will not be processed or marked as completed until your GCash payment has been submitted and verified by the admin.
                            </div>

                        <?php endif; ?>

                    </div>

                <?php elseif($payment_method === "GCash"): ?>

                    <div class="payment-section">
                        <h3>Payment</h3>

                        <span class="payment-status <?php echo $payment_status === "Paid" ? "paid" : ($payment_status === "Pending Verification" ? "verification" : "unpaid"); ?>">
                            <?php echo htmlspecialchars($payment_status); ?>
                        </span>

                        <p>GCash payment will be available once your order is approved and the final amount is set.</p>
                    </div>

                <?php endif; ?>


                <!-- CANCEL OR DELETE REGULAR ORDER -->
                <?php if($status_lower === "pending"): ?>

                    <div class="order-actions">
                        <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this order?');">

                            <input type="hidden" name="order_id" value="<?php echo (int)$order["id"]; ?>">

                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                            <button type="submit" name="cancel_order" class="cancel-btn">
                                Cancel order
                            </button>

                        </form>
                    </div>

                <?php elseif(in_array($status_lower, ["completed", "cancelled"], true)): ?>

                    <div class="order-actions">
                        <form method="POST" onsubmit="return confirm('Are you sure you want to remove this order from your history? The admin will still be able to view this record.');">

                            <input type="hidden" name="order_id" value="<?php echo (int)$order["id"]; ?>">

                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                            <button type="submit" name="delete_order" class="delete-btn">
                                Delete order
                            </button>

                        </form>
                    </div>

                <?php endif; ?>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h2>No regular orders yet</h2>
            <p>You haven't ordered any ready-made cakes yet.</p>
            <a href="cakes.php" class="browse-btn">Browse cakes</a>
        </div>

    <?php endif; ?>


    <!-- ==========================================
         CUSTOM CAKE REQUESTS
    =========================================== -->

    <h2 class="section-title spaced" id="custom">Custom cake requests</h2>

    <?php if($custom_requests->num_rows > 0): ?>

        <?php while($custom = $custom_requests->fetch_assoc()): ?>

            <?php
            $custom_status_raw = trim((string)($custom["request_status"] ?? "Pending"));
            $custom_status = strtolower($custom_status_raw);

            $custom_status_class = order_status_class($custom_status_raw);

            $custom_payment_method = $custom["payment_method"] ?? "";
            $custom_payment_status = $custom["payment_status"] ?? "Unpaid";

            // Display Cash as Paid for completed custom requests.
            if($custom_payment_method === "Cash" && $custom_status === "completed") {
                $custom_payment_status = "Paid";
            }

            $has_quote = (
                $custom_status === "approved" &&
                $custom["quoted_price"] !== null &&
                $custom["quoted_price"] !== ""
            );

            $custom_can_pay = (
                $custom_payment_method === "GCash" &&
                $custom_status === "approved" &&
                $has_quote &&
                in_array(
                    $custom["payment_status"] ?? "Unpaid",
                    ["Unpaid", "Rejected"],
                    true
                )
            );

            $image_name = basename((string)($custom["design_image"] ?? ""));

            $image_path = "../assets/images/custom_requests/" .
                rawurlencode($image_name);

            $custom_method = $custom["delivery_method"] ?? "";
            $custom_pickup = is_pickup_method($custom_method);
            ?>

            <div class="order-card">

                <div class="order-header">

                    <div>
                        <h2>Custom cake request</h2>

                        <p class="order-number">
                            Request #<?php echo (int)$custom["id"]; ?>
                        </p>
                    </div>

                    <span class="status <?php echo htmlspecialchars($custom_status_class); ?>">
                        <?php echo htmlspecialchars(order_status_label($custom_status_raw)); ?>
                    </span>

                </div>


                <?php if($custom_status === "ready for pickup"): ?>

                    <div class="status-notice ready">
                        <strong>🎂 Your custom cake is ready for pickup!</strong>
                        You may now collect your customized cake at CakeCraft.
                    </div>

                <?php elseif($custom_status === "out for delivery"): ?>

                    <div class="status-notice delivery">
                        <strong>🚚 Your custom cake is out for delivery!</strong>
                        Your customized cake is on its way to your provided address.
                    </div>

                <?php elseif($custom_status === "completed"): ?>

                    <div class="status-notice completed">
                        <strong>🎉 Your custom order is completed!</strong>

                        <?php
                        echo $custom_pickup
                            ? "Your custom cake has been marked as picked up. Thank you for choosing CakeCraft!"
                            : "Your custom cake has been marked as successfully delivered. Thank you for choosing CakeCraft!";
                        ?>
                    </div>

                <?php endif; ?>


                <div class="custom-content-grid">

                    <div class="image-container">
                        <p class="detail-label">Your uploaded cake design</p>

                        <?php if($image_name !== ""): ?>

                            <a href="<?php echo htmlspecialchars($image_path); ?>" target="_blank" rel="noopener">

                                <img
                                    src="<?php echo htmlspecialchars($image_path); ?>"
                                    alt="Your custom cake design"
                                    class="design-image"
                                    loading="lazy"
                                >

                            </a>

                        <?php else: ?>

                            <p class="detail-value">No design image uploaded.</p>

                        <?php endif; ?>

                    </div>


                    <div class="details-grid custom-details-grid">

                        <div>
                            <p class="detail-label">Customer name</p>
                            <p class="detail-value">
                                <?php echo htmlspecialchars($custom["full_name"] ?? "Not available"); ?>
                            </p>
                        </div>

                        <div>
                            <p class="detail-label">Contact number</p>
                            <p class="detail-value">
                                <?php echo htmlspecialchars($custom["phone"] ?? "Not available"); ?>
                            </p>
                        </div>

                        <div>
                            <p class="detail-label">Payment method</p>
                            <p class="detail-value">
                                <?php echo htmlspecialchars($custom_payment_method ?: "Not specified"); ?>
                            </p>
                        </div>

                        <div>
                            <p class="detail-label">Cake size</p>
                            <p class="detail-value">
                                <?php echo htmlspecialchars($custom["cake_size"] ?? "Not specified"); ?>
                            </p>
                        </div>

                        <div>
                            <p class="detail-label">Flavor</p>
                            <p class="detail-value">
                                <?php echo htmlspecialchars($custom["flavor"] ?? "Not specified"); ?>
                            </p>
                        </div>

                        <div>
                            <p class="detail-label">Preferred color</p>
                            <p class="detail-value">
                                <?php echo htmlspecialchars($custom["color"] ?? "Not specified"); ?>
                            </p>
                        </div>

                        <div>
                            <p class="detail-label">Quantity</p>
                            <p class="detail-value">
                                <?php echo (int)$custom["quantity"]; ?>
                            </p>
                        </div>

                        <div>
                            <p class="detail-label">Preferred date</p>
                            <p class="detail-value">
                                <?php
                                echo !empty($custom["preferred_date"])
                                    ? date("F d, Y", strtotime($custom["preferred_date"]))
                                    : "Not specified";
                                ?>
                            </p>
                        </div>

                        <div>
                            <p class="detail-label">Request date</p>
                            <p class="detail-value">
                                <?php
                                echo !empty($custom["created_at"])
                                    ? date("F d, Y", strtotime($custom["created_at"]))
                                    : "Not available";
                                ?>
                            </p>
                        </div>

                        <div class="span-2">
                            <p class="detail-label">Delivery address</p>
                            <p class="detail-value">
                                <?php
                                echo $custom_pickup
                                    ? "No delivery address required — Customer will pick up the order."
                                    : nl2br(htmlspecialchars($custom["delivery_address"] ?? "Not specified"));
                                ?>
                            </p>
                        </div>

                        <div class="span-2">
                            <p class="detail-label">Additional instructions</p>
                            <p class="detail-value">
                                <?php
                                echo !empty($custom["special_instructions"])
                                    ? nl2br(htmlspecialchars($custom["special_instructions"]))
                                    : "None";
                                ?>
                            </p>
                        </div>

                    </div>

                </div>


                <!-- QUOTED PRICE -->
                <div class="total">
                    <span>Quoted price</span>

                    <?php if($has_quote): ?>

                        <strong>
                            ₱<?php echo number_format((float)$custom["quoted_price"], 2); ?>
                        </strong>

                    <?php else: ?>

                        <strong class="price-pending">
                            Awaiting quotation
                        </strong>

                    <?php endif; ?>

                </div>


                <!-- PAYMENT SECTION -->
                <?php if($custom_payment_method === "Cash"): ?>

                    <div class="payment-section">
                        <h3>Payment</h3>

                        <span class="payment-status <?php echo $custom_payment_status === "Paid" ? "paid" : "unpaid"; ?>">
                            <?php echo htmlspecialchars($custom_payment_status); ?>
                        </span>

                        <p>
                            <?php
                            echo $custom_payment_status === "Paid"
                                ? "Your cash payment has been marked as received because your custom order is completed."
                                : "You selected cash payment. Please pay upon delivery or pick-up of your custom cake.";
                            ?>
                        </p>
                    </div>

                <?php elseif($custom_payment_method === "GCash" && $has_quote): ?>

                    <div class="payment-section">
                        <h3>Payment</h3>

                        <?php if($custom_payment_status === "Paid"): ?>

                            <span class="payment-status paid">Paid</span>
                            <p>Your custom cake payment has been verified.</p>

                        <?php elseif($custom_payment_status === "Pending Verification"): ?>

                            <span class="payment-status verification">Pending Verification</span>
                            <p>Your payment proof has been submitted. Please wait for admin verification.</p>

                        <?php elseif($custom_payment_status === "Rejected"): ?>

                            <span class="payment-status rejected">Payment Rejected</span>

                            <?php if(!empty($custom["payment_rejection_reason"])): ?>

                                <div class="payment-rejection">
                                    <strong>Reason:</strong><br>
                                    <?php echo nl2br(htmlspecialchars($custom["payment_rejection_reason"])); ?>
                                </div>

                            <?php endif; ?>

                            <p>Please submit a new payment proof.</p>

                        <?php else: ?>

                            <span class="payment-status unpaid">Unpaid</span>
                            <p>Your custom cake request has been approved and the quotation is finalized.</p>

                        <?php endif; ?>


                        <?php if($custom_can_pay): ?>

                            <a href="payment.php?type=custom&amp;id=<?php echo (int)$custom["id"]; ?>" class="pay-btn">

                                <?php
                                echo ($custom["payment_status"] ?? "") === "Rejected"
                                    ? "Resubmit Payment"
                                    : "Pay via GCash";
                                ?>

                            </a>

                        <?php endif; ?>


                        <?php if($custom_payment_status !== "Paid"): ?>

                            <div class="payment-reminder">
                                <strong>Payment Reminder</strong>
                                Your customized order will not be processed or marked as completed until your GCash payment has been submitted and verified by the admin.
                            </div>

                        <?php endif; ?>

                    </div>

                <?php elseif($custom_payment_method === "GCash"): ?>

                    <div class="payment-section">
                        <h3>Payment</h3>

                        <span class="payment-status <?php echo $custom_payment_status === "Paid" ? "paid" : ($custom_payment_status === "Pending Verification" ? "verification" : "unpaid"); ?>">
                            <?php echo htmlspecialchars($custom_payment_status); ?>
                        </span>

                        <p>GCash payment will be available once your request is approved and the quotation is set.</p>
                    </div>

                <?php endif; ?>


                <!-- CANCEL, NOTICE, OR DELETE CUSTOM REQUEST -->
                <?php if($custom_status === "pending"): ?>

                    <div class="order-actions">

                        <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this custom cake request?');">

                            <input type="hidden" name="request_id" value="<?php echo (int)$custom["id"]; ?>">

                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                            <button type="submit" name="cancel_custom_request" class="cancel-btn">
                                Cancel request
                            </button>

                        </form>

                    </div>

                <?php elseif($custom_status === "approved"): ?>

                    <div class="notice">
                        Your custom cake request has been approved by the admin. Please check the quoted price above.
                    </div>

                <?php elseif($custom_status === "cancelled"): ?>

                    <div class="notice">
                        This custom cake request has been cancelled.
                    </div>

                <?php endif; ?>


                <!-- DELETE CUSTOM REQUEST: COMPLETED OR CANCELLED ONLY -->
                <?php if(in_array($custom_status, ["completed", "cancelled"], true)): ?>

                    <div class="order-actions">

                        <form method="POST" onsubmit="return confirm('Are you sure you want to remove this custom cake request from your history? The admin will still be able to view the request and its uploaded design image.');">

                            <input type="hidden" name="request_id" value="<?php echo (int)$custom["id"]; ?>">

                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                            <button type="submit" name="delete_custom_request" class="delete-btn">
                                Delete request
                            </button>

                        </form>

                    </div>

                <?php endif; ?>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="empty">
            <h2>No custom cake requests yet</h2>
            <p>You haven't submitted any custom cake designs.</p>
            <a href="customize_request.php" class="browse-btn">Customize your cake</a>
        </div>

    <?php endif; ?>

</div>

</body>
</html>

<?php
$stmt->close();
$custom_stmt->close();
?>