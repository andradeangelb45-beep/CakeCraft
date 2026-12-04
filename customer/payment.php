<?php
session_start();
require_once "../database.php";

if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

$customer_id = (int) $_SESSION["customer_id"];

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$type = $_GET["type"] ?? "";
$id = (int) ($_GET["id"] ?? 0);

if (!in_array($type, ["regular", "custom"], true) || $id <= 0) {
    header("Location: my_orders.php");
    exit();
}

$error = "";
$success = isset($_GET["success"]);
$order = null;
$amount = 0;
$description = "";
$payment_status = "Unpaid";
$can_submit = false;

/* ==========================================
   GET ADMIN GCash QR CODE
========================================== */

$gcash_qr_image = null;

$stmt = $conn->prepare("
    SELECT gcash_qr_image, updated_at
    FROM payment_settings
    WHERE id = 1
    LIMIT 1
");

$stmt->execute();

$qr_result = $stmt->get_result();
$qr_settings = $qr_result->fetch_assoc();

$stmt->close();

if (!empty($qr_settings["gcash_qr_image"])) {

    $gcash_qr_image = "../" . $qr_settings["gcash_qr_image"];

    // Refresh browser cache whenever the QR is replaced
    $gcash_qr_image .= "?v=" . strtotime($qr_settings["updated_at"]);
}

/* ==========================================
   GET ORDER INFORMATION
========================================== */

if ($type === "regular") {

    $stmt = $conn->prepare("
        SELECT
            id,
            cake_id,
            customer_id,
            delivery_method,
            delivery_fee,
            total_price,
            quantity,
            order_status,
            payment_status,
            gcash_reference_number,
            payment_proof,
            payment_rejection_reason
        FROM orders
        WHERE id = ?
        AND customer_id = ?
        LIMIT 1
    ");

    $stmt->bind_param("ii", $id, $customer_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $order = $result->fetch_assoc();

    $stmt->close();

    if (!$order) {
        header("Location: my_orders.php");
        exit();
    }

    $order_status = strtolower(trim($order["order_status"] ?? ""));
    $payment_status = $order["payment_status"] ?? "Unpaid";

    $delivery_method = strtolower(
        trim($order["delivery_method"] ?? "")
    );

    $is_pickup = (
        $delivery_method === "pickup" ||
        $delivery_method === "pick-up"
    );

    $fee_is_set = (
        $order["delivery_fee"] !== null &&
        $order["delivery_fee"] !== ""
    );

    if ($is_pickup) {
        $delivery_fee = 0;
        $fee_is_set = true;
    } else {
        $delivery_fee = (float) ($order["delivery_fee"] ?? 0);
    }

    $subtotal = (float) ($order["total_price"] ?? 0);

    $amount = $subtotal + $delivery_fee;

    $description = "Regular Cake Order #" . $id;

    $can_submit = (
        $order_status === "approved" &&
        $fee_is_set &&
        in_array($payment_status, ["Unpaid", "Rejected"], true)
    );

} else {

    /* CUSTOM CAKE REQUEST */

    $stmt = $conn->prepare("
        SELECT
            id,
            customer_id,
            request_status,
            quoted_price,
            payment_method,
            payment_status,
            gcash_reference,
            payment_proof,
            payment_rejection_reason
        FROM custom_cake_requests
        WHERE id = ?
        AND customer_id = ?
        LIMIT 1
    ");

    $stmt->bind_param("ii", $id, $customer_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $order = $result->fetch_assoc();

    $stmt->close();

    if (!$order) {
        header("Location: my_orders.php");
        exit();
    }

    $order_status = strtolower(trim($order["request_status"] ?? ""));
    $payment_status = $order["payment_status"] ?? "Unpaid";

    $has_quote = (
        $order["quoted_price"] !== null &&
        $order["quoted_price"] !== ""
    );

    $amount = (float) ($order["quoted_price"] ?? 0);

    $description = "Custom Cake Request #" . $id;

    $can_submit = (
        $order_status === "approved" &&
        $has_quote &&
        $amount > 0 &&
        in_array($payment_status, ["Unpaid", "Rejected"], true)
    );
}

/* ==========================================
   HANDLE PAYMENT SUBMISSION
========================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $submitted_token)) {

        $error = "Invalid request. Please refresh the page and try again.";

    } elseif (!$can_submit) {

        $error = "This order is not currently eligible for payment.";

    } else {

        $reference_number = trim(
            $_POST["reference_number"] ?? ""
        );

        if ($reference_number === "") {

            $error = "Please enter your GCash reference number.";

        } elseif (strlen($reference_number) < 6) {

            $error = "Please enter a valid reference number.";

        } elseif (strlen($reference_number) > 100) {

            $error = "Reference number is too long.";

        } elseif (
            !isset($_FILES["payment_proof"]) ||
            $_FILES["payment_proof"]["error"] !== UPLOAD_ERR_OK
        ) {

            $error = "Please upload your payment screenshot.";

        } else {

            $file = $_FILES["payment_proof"];

            $max_size = 5 * 1024 * 1024; // 5 MB

            if ($file["size"] > $max_size) {

                $error = "The image must not exceed 5 MB.";

            } elseif ($file["size"] <= 0) {

                $error = "The uploaded file is empty.";

            } else {

                /* VERIFY IMAGE MIME TYPE */

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime_type = $finfo->file($file["tmp_name"]);

                $allowed_types = [
                    "image/jpeg" => "jpg",
                    "image/png"  => "png",
                    "image/webp" => "webp"
                ];

                if (!isset($allowed_types[$mime_type])) {

                    $error = "Only JPG, PNG, and WEBP images are allowed.";

                } else {

                    /* CREATE UPLOAD DIRECTORY */

                    $upload_directory =
                        "../assets/images/payment_proofs/";

                    if (!is_dir($upload_directory)) {

                        if (!mkdir($upload_directory, 0755, true)) {
                            $error = "Unable to create payment upload folder.";
                        }

                    }

                    /* PREVENT DIRECTORY LISTING AND PHP EXECUTION */

                    $htaccess_path = $upload_directory . ".htaccess";

                    if (
                        !$error &&
                        !file_exists($htaccess_path)
                    ) {

                        $htaccess_content = "
Options -Indexes
<FilesMatch \"\\.(php|phtml|phar)$\">
Require all denied
</FilesMatch>
";

                        @file_put_contents(
                            $htaccess_path,
                            $htaccess_content
                        );
                    }

                    if (!$error && !is_writable($upload_directory)) {

                        $error = "The payment upload folder is not writable.";

                    }

                    if (!$error) {

                        /* GENERATE SAFE FILE NAME */

                        $extension = $allowed_types[$mime_type];

                        $new_filename =
                            "payment_" .
                            $customer_id . "_" .
                            $type . "_" .
                            $id . "_" .
                            bin2hex(random_bytes(12)) .
                            "." . $extension;

                        $destination =
                            $upload_directory . $new_filename;

                        $database_path =
                            "assets/images/payment_proofs/" .
                            $new_filename;

                        if (
                            !move_uploaded_file(
                                $file["tmp_name"],
                                $destination
                            )
                        ) {

                            $error = "Unable to upload payment proof.";

                        } else {

                            /* ==================================
                               SAVE REGULAR ORDER PAYMENT
                            ================================== */

                            if ($type === "regular") {

                                $stmt = $conn->prepare("
                                    UPDATE orders
                                    SET
                                        payment_method = 'GCash',
                                        payment_status = 'Pending Verification',
                                        gcash_reference_number = ?,
                                        payment_proof = ?,
                                        payment_submitted_at = NOW(),
                                        payment_verified_at = NULL,
                                        payment_verified_by = NULL,
                                        payment_rejection_reason = NULL
                                    WHERE id = ?
                                    AND customer_id = ?
                                    AND order_status = 'Approved'
                                    AND payment_status IN ('Unpaid', 'Rejected')
                                ");

                                $stmt->bind_param(
                                    "ssii",
                                    $reference_number,
                                    $database_path,
                                    $id,
                                    $customer_id
                                );

                            } else {

                                /* ==================================
                                   SAVE CUSTOM REQUEST PAYMENT
                                ================================== */

                                $stmt = $conn->prepare("
                                    UPDATE custom_cake_requests
                                    SET
                                        payment_method = 'GCash',
                                        payment_status = 'Pending Verification',
                                        gcash_reference = ?,
                                        payment_proof = ?,
                                        payment_verified_at = NULL,
                                        payment_verified_by = NULL,
                                        payment_rejection_reason = NULL
                                    WHERE id = ?
                                    AND customer_id = ?
                                    AND request_status = 'Approved'
                                    AND payment_status IN ('Unpaid', 'Rejected')
                                ");

                                $stmt->bind_param(
                                    "ssii",
                                    $reference_number,
                                    $database_path,
                                    $id,
                                    $customer_id
                                );

                            }

                            if ($stmt->execute()) {

                                if ($stmt->affected_rows > 0) {

                                    $stmt->close();

                                    header(
                                        "Location: payment.php?type=" .
                                        urlencode($type) .
                                        "&id=" . $id .
                                        "&success=1"
                                    );

                                    exit();

                                } else {

                                    $error = "Your payment could not be submitted. Please check your order status.";

                                    $stmt->close();

                                    /* REMOVE UNUSED UPLOAD */

                                    if (file_exists($destination)) {
                                        @unlink($destination);
                                    }

                                }

                            } else {

                                $error = "Something went wrong while saving your payment.";

                                $stmt->close();

                                if (file_exists($destination)) {
                                    @unlink($destination);
                                }

                            }

                        }

                    }

                }

            }

        }

    }

}

/* ==========================================
   REFRESH PAYMENT STATUS AFTER SUBMISSION
========================================== */

if ($type === "regular") {

    $stmt = $conn->prepare("
        SELECT
            payment_status,
            gcash_reference_number,
            payment_rejection_reason
        FROM orders
        WHERE id = ?
        AND customer_id = ?
    ");

} else {

    $stmt = $conn->prepare("
        SELECT
            payment_status,
            gcash_reference,
            payment_rejection_reason
        FROM custom_cake_requests
        WHERE id = ?
        AND customer_id = ?
    ");

}

$stmt->bind_param("ii", $id, $customer_id);
$stmt->execute();

$payment_result = $stmt->get_result()->fetch_assoc();

$stmt->close();

if ($payment_result) {

    $payment_status = $payment_result["payment_status"] ?? "Unpaid";

    if ($type === "regular") {
        $saved_reference =
            $payment_result["gcash_reference_number"] ?? "";
    } else {
        $saved_reference =
            $payment_result["gcash_reference"] ?? "";
    }

    $rejection_reason =
        $payment_result["payment_rejection_reason"] ?? "";

} else {

    $saved_reference = "";
    $rejection_reason = "";

}

?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>GCash Payment | CakeCraft</title>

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

body {
    position: relative;
    font-family: var(--font-body);
    background:
        radial-gradient(circle at 8% 10%, rgba(250, 224, 213, 0.92), transparent 42%),
        radial-gradient(circle at 92% 16%, rgba(216, 151, 146, 0.32), transparent 46%),
        radial-gradient(circle at 78% 64%, rgba(250, 224, 213, 0.78), transparent 44%),
        radial-gradient(circle at 16% 84%, rgba(236, 210, 200, 0.78), transparent 46%),
        var(--bg);
    color: var(--ink);
    min-height: 100vh;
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

/* FROSTED GLASS HEADER */

header {
    position: sticky;
    top: 0;
    z-index: 50;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 15px 6%;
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

header > a:not(.brand-mark) {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.58);
    backdrop-filter: blur(12px) saturate(145%);
    -webkit-backdrop-filter: blur(12px) saturate(145%);
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    text-decoration: none;
    color: var(--ink-deep);
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.96);
    transition: all .22s var(--ease);
}

header > a:not(.brand-mark):hover {
    background: rgba(250, 224, 213, 0.78);
    color: var(--rose-darker);
    border-color: rgba(255, 255, 255, 1);
    outline-color: var(--rose);
    box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
    transform: translateY(-1px);
}

/* GLASS PAGE HEADING */

.page-heading {
    padding: 40px 6%;
    background:
        radial-gradient(circle at 85% 25%, rgba(250, 224, 213, 0.9), transparent 54%),
        linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
    backdrop-filter: blur(20px) saturate(155%);
    -webkit-backdrop-filter: blur(20px) saturate(155%);
    border-bottom: 1px solid rgba(255, 255, 255, 0.9);
    box-shadow: 0 10px 28px rgba(59, 39, 36, 0.05), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.96);
}

.page-heading h1 {
    font-family: var(--font-display);
    font-size: clamp(30px, 4vw, 42px);
    font-weight: 700;
    line-height: 1.15;
    letter-spacing: -0.015em;
    animation: ccPanelRise .45s var(--ease) both;
}

.page-heading p {
    color: var(--ink-soft);
    animation: ccPanelRise .55s var(--ease) both;
}

.container {
    max-width: 850px;
    margin: auto;
    padding: 35px 20px 70px;
}

/* LAYERED GLASS CARDS */

.card {
    background:
        radial-gradient(circle at 92% 14%, rgba(250, 224, 213, 0.74), transparent 50%),
        linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
    backdrop-filter: blur(22px) saturate(155%);
    -webkit-backdrop-filter: blur(22px) saturate(155%);
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    border-radius: 22px;
    padding: 28px;
    margin-bottom: 22px;
    box-shadow: var(--shadow);
    animation: ccPanelRise .55s var(--ease) both;
    transition: border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
}

.card:hover {
    background:
        radial-gradient(circle at 92% 14%, rgba(250, 224, 213, 0.88), transparent 54%),
        linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.66) 100%);
    border-color: rgba(255, 255, 255, 1);
    box-shadow: var(--glow-card);
}

.card h2 {
    font-family: var(--font-display);
    font-size: 24px;
    font-weight: 700;
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.85);
    box-shadow: 0 1px 0 rgba(196, 124, 120, 0.16);
}

.order-info {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    padding-bottom: 18px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.85);
    box-shadow: 0 1px 0 rgba(196, 124, 120, 0.14);
    margin-bottom: 18px;
}

.order-info p {
    color: var(--ink-soft);
    font-size: 14px;
}

.order-info strong {
    color: var(--ink-deep);
}

.amount-box {
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.72), rgba(250, 224, 213, 0.72));
    backdrop-filter: blur(14px) saturate(150%);
    -webkit-backdrop-filter: blur(14px) saturate(150%);
    border: 1px solid rgba(255, 255, 255, 0.94);
    outline: 1px solid rgba(196, 124, 120, 0.24);
    outline-offset: -1px;
    padding: 20px;
    border-radius: 16px;
    margin-top: 20px;
    box-shadow: 0 6px 18px rgba(59, 39, 36, 0.05), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
}

.amount-box .label {
    color: var(--ink-soft);
    font-size: 14px;
}

.amount {
    font-family: var(--font-display);
    font-size: 36px;
    font-weight: 700;
    color: var(--rose-deep);
}

.qr-placeholder {
    width: 100%;
    max-width: 320px;
    min-height: 320px;
    margin: 20px auto;
    border: 1.5px dashed rgba(196, 124, 120, 0.6);
    border-radius: 18px;
    background: linear-gradient(145deg, rgba(255, 255, 255, 0.68), rgba(250, 224, 213, 0.72));
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 20px;
    box-shadow: 0 8px 24px rgba(59, 39, 36, 0.06), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
}

.qr-placeholder-inner {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 12px;
}

.qr-placeholder .qr-icon {
    width: 90px;
    height: 90px;
    border: 2px solid rgba(255, 255, 255, 0.96);
    outline: 2px solid rgba(196, 124, 120, 0.45);
    border-radius: 18px;
    background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), rgba(250, 224, 213, 0.86));
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 35px;
    color: var(--rose-deep);
    font-weight: 700;
    box-shadow: 0 8px 20px rgba(166, 90, 86, 0.14), 0 0 18px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 1);
}

.qr-placeholder strong {
    font-size: 17px;
    color: var(--ink-deep);
}

.qr-placeholder p {
    color: var(--ink-soft);
    font-size: 13px;
}

.qr-image {
    display: block;
    width: 100%;
    max-width: 320px;
    max-height: 400px;
    object-fit: contain;
    border-radius: 14px;
}

.instructions {
    padding-left: 22px;
    color: var(--ink-soft);
}

.instructions li {
    margin-bottom: 8px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: var(--ink-deep);
}

/* Frosted Glass Inputs */

.form-group input[type="text"],
.form-group input[type="file"] {
    width: 100%;
    padding: 13px 15px;
    border: 1px solid rgba(255, 255, 255, 0.92);
    outline: 1px solid rgba(196, 124, 120, 0.28);
    outline-offset: -1px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.62);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    font-size: 15px;
    color: var(--ink);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95), 0 3px 10px rgba(59, 39, 36, 0.03);
    transition: border-color .22s var(--ease), outline-color .22s var(--ease), box-shadow .22s var(--ease), background .22s var(--ease);
}

.form-group input[type="text"]:hover,
.form-group input[type="file"]:hover {
    border-color: rgba(255, 255, 255, 1);
    outline-color: var(--rose);
    background: rgba(255, 255, 255, 0.76);
}

.form-group input:focus {
    outline: none;
    background: rgba(255, 255, 255, 0.9);
    border-color: rgba(255, 255, 255, 1);
    box-shadow: var(--glow-focus);
}

.hint {
    color: var(--ink-soft);
    font-size: 13px;
    margin-top: 6px;
}

.preview {
    display: none;
    width: 100%;
    max-width: 350px;
    max-height: 400px;
    object-fit: contain;
    margin-top: 15px;
    border-radius: 14px;
    border: 1.5px solid rgba(255, 255, 255, 0.96);
    outline: 1px solid rgba(196, 124, 120, 0.24);
    background: rgba(255, 255, 255, 0.65);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    box-shadow: 0 8px 22px rgba(59, 39, 36, 0.08), inset 0 1px 0 rgba(255, 255, 255, 1);
}

/* GLASS BUTTONS */

.btn {
    display: inline-block;
    width: 100%;
    border: 1px solid rgba(255, 255, 255, 0.54);
    border-radius: 999px;
    padding: 14px 22px;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: white;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
    text-align: center;
    box-shadow: 0 8px 20px rgba(166, 90, 86, 0.25), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
    transition: background .22s var(--ease), border-color .22s var(--ease), transform .22s var(--ease), box-shadow .22s var(--ease);
}

.btn:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
    border-color: rgba(255, 255, 255, 0.78);
    transform: translateY(-1.5px);
    box-shadow: var(--glow-btn);
}

.btn:active {
    transform: translateY(0);
}

.btn:disabled {
    opacity: .6;
    cursor: not-allowed;
    transform: none;
    box-shadow: none;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 16px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.58);
    backdrop-filter: blur(12px) saturate(145%);
    -webkit-backdrop-filter: blur(12px) saturate(145%);
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    text-decoration: none;
    color: var(--rose-deep);
    font-weight: 600;
    margin-top: 18px;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.96);
    transition: all .22s var(--ease);
}

.back-btn:hover {
    background: rgba(250, 224, 213, 0.78);
    color: var(--rose-darker);
    border-color: rgba(255, 255, 255, 1);
    outline-color: var(--rose);
    box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
    transform: translateX(-2px);
}

/* GLASS ALERTS & STATUS */

.alert {
    padding: 15px 18px;
    border-radius: 14px;
    margin-bottom: 20px;
    font-size: 14px;
    border: 1px solid rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    box-shadow: var(--shadow);
}

.alert.error {
    background: linear-gradient(135deg, rgba(253, 236, 234, 0.9), rgba(252, 224, 220, 0.8));
    outline: 1px solid rgba(155, 28, 28, 0.24);
    outline-offset: -1px;
    border-left: 4px solid #9b1c1c;
    color: #9b1c1c;
}

.alert.success {
    background: linear-gradient(135deg, rgba(232, 246, 236, 0.9), rgba(214, 238, 221, 0.8));
    outline: 1px solid rgba(23, 96, 47, 0.22);
    outline-offset: -1px;
    border-left: 4px solid #17602f;
    color: #17602f;
}

.status {
    display: inline-block;
    padding: 6px 13px;
    border-radius: 999px;
    font-size: 13px;
    font-weight: 700;
    border: 1px solid rgba(255, 255, 255, 0.92);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    box-shadow: 0 3px 10px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
}

.status.unpaid {
    background: rgba(255, 241, 214, 0.88);
    outline: 1px solid rgba(138, 90, 0, 0.24);
    color: #8a5a00;
}

.status.verification {
    background: rgba(227, 239, 255, 0.88);
    outline: 1px solid rgba(31, 85, 154, 0.24);
    color: #1f559a;
}

.status.paid {
    background: rgba(229, 243, 232, 0.88);
    outline: 1px solid rgba(31, 106, 55, 0.24);
    color: #1f6a37;
}

.status.rejected {
    background: rgba(253, 232, 230, 0.88);
    outline: 1px solid rgba(155, 28, 28, 0.24);
    color: #9b1c1c;
}

.rejection {
    padding: 13px 15px;
    background: linear-gradient(135deg, rgba(253, 236, 234, 0.9), rgba(252, 224, 220, 0.8));
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    color: #9b1c1c;
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(155, 28, 28, 0.24);
    outline-offset: -1px;
    border-left: 4px solid #9b1c1c;
    border-radius: 12px;
    margin: 15px 0;
}

@media (max-width: 600px) {

    header {
        padding: 14px 5%;
    }

    .container {
        padding: 25px 15px 50px;
    }

    .card {
        padding: 20px;
    }

    .amount {
        font-size: 30px;
    }

    .qr-placeholder {
        min-height: 260px;
    }

}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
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

    <a href="my_orders.php">← My Orders</a>

</header>

<section class="page-heading">

    <h1>GCash Payment</h1>

    <p>Complete your payment and submit your proof of payment.</p>

</section>

<div class="container">

    <?php if ($success): ?>

        <div class="alert success">

            <strong>Payment submitted successfully!</strong><br>

            Your payment proof has been sent to the admin
            for verification. You can check your payment status
            in My Orders.

        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="alert error">
            <?php echo htmlspecialchars($error); ?>
        </div>

    <?php endif; ?>

    <!-- ORDER SUMMARY -->

    <div class="card">

        <h2>Order Summary</h2>

        <div class="order-info">

            <div>
                <p>Order type</p>
                <strong>
                    <?php echo $type === "regular"
                        ? "Regular Cake Order"
                        : "Custom Cake Request"; ?>
                </strong>
            </div>

            <div>
                <p>Order number</p>
                <strong>#<?php echo $id; ?></strong>
            </div>

        </div>

        <p>
            <?php echo htmlspecialchars($description); ?>
        </p>

        <div class="amount-box">

            <p class="label">Total amount to pay</p>

            <div class="amount">
                ₱<?php echo number_format($amount, 2); ?>
            </div>

        </div>

    </div>

    <!-- GCash QR CODE -->

    <div class="card">

        <h2>Pay using GCash</h2>

        <?php if (!empty($gcash_qr_image)): ?>

            <div class="qr-placeholder">

                <img
                    src="<?php echo htmlspecialchars($gcash_qr_image); ?>"
                    alt="CakeCraft GCash QR Code"
                    class="qr-image">

            </div>

        <?php else: ?>

            <div class="qr-placeholder">

                <div class="qr-placeholder-inner">

                    <div class="qr-icon">
                        ₱
                    </div>

                    <strong>GCash QR Not Available</strong>

                    <p>
                        The GCash QR code has not been uploaded yet.
                        Please contact the admin for payment instructions.
                    </p>

                </div>

            </div>

        <?php endif; ?>

        <ol class="instructions">

            <li>Open your GCash application.</li>

            <li>Select Scan QR.</li>

            <li>Scan the CakeCraft GCash QR code.</li>

            <li>Enter the exact amount shown above.</li>

            <li>Complete your payment.</li>

            <li>Save a screenshot of your successful transaction.</li>

        </ol>

    </div>

    <!-- PAYMENT SUBMISSION -->

    <div class="card">

        <h2>Submit Payment Proof</h2>

        <?php if ($payment_status === "Pending Verification"): ?>

            <span class="status verification">
                Pending Verification
            </span>

            <p style="margin-top:12px;">
                Your payment proof has already been submitted.
                Please wait for the admin to verify it.
            </p>

        <?php elseif ($payment_status === "Paid"): ?>

            <span class="status paid">
                Paid
            </span>

            <p style="margin-top:12px;">
                Your payment has already been verified.
            </p>

        <?php elseif (!$can_submit): ?>

            <p>
                This order is not currently eligible for payment.
                Please return to My Orders to check its status.
            </p>

        <?php else: ?>

            <?php if ($payment_status === "Rejected"): ?>

                <span class="status rejected">
                    Payment Rejected
                </span>

                <?php if (!empty($rejection_reason)): ?>

                    <div class="rejection">

                        <strong>Reason for rejection:</strong><br>

                        <?php echo nl2br(htmlspecialchars($rejection_reason)); ?>

                    </div>

                <?php endif; ?>

                <p style="margin:12px 0;">
                    Please correct the issue and submit a new payment proof.
                </p>

            <?php else: ?>

                <span class="status unpaid">
                    Unpaid
                </span>

            <?php endif; ?>

            <form method="POST"
                  enctype="multipart/form-data"
                  style="margin-top:20px;">

                <input type="hidden"
                       name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                <div class="form-group">

                    <label for="reference_number">
                        GCash Reference Number
                    </label>

                    <input
                        type="text"
                        name="reference_number"
                        id="reference_number"
                        maxlength="100"
                        value="<?php echo htmlspecialchars($saved_reference ?? ""); ?>"
                        placeholder="Enter your GCash reference number"
                        required>

                    <p class="hint">
                        Enter the reference number shown in your GCash transaction.
                    </p>

                </div>

                <div class="form-group">

                    <label for="payment_proof">
                        Upload Payment Screenshot
                    </label>

                    <input
                        type="file"
                        name="payment_proof"
                        id="payment_proof"
                        accept="image/jpeg,image/png,image/webp"
                        required>

                    <p class="hint">
                        JPG, PNG, or WEBP only. Maximum file size: 5 MB.
                    </p>

                    <img
                        id="image_preview"
                        class="preview"
                        alt="Payment proof preview">

                </div>

                <button type="submit" class="btn">
                    Submit Payment
                </button>

            </form>

        <?php endif; ?>

    </div>

    <a href="my_orders.php" class="back-btn">
        ← Back to My Orders
    </a>

</div>

<script>

/* PAYMENT PROOF PREVIEW */

const fileInput = document.getElementById("payment_proof");
const preview = document.getElementById("image_preview");

if (fileInput && preview) {

    fileInput.addEventListener("change", function () {

        const file = this.files[0];

        if (!file) {
            preview.style.display = "none";
            preview.src = "";
            return;
        }

        const allowedTypes = [
            "image/jpeg",
            "image/png",
            "image/webp"
        ];

        if (!allowedTypes.includes(file.type)) {

            alert("Please select a JPG, PNG, or WEBP image.");

            this.value = "";
            preview.style.display = "none";

            return;
        }

        if (file.size > 5 * 1024 * 1024) {

            alert("The image must not exceed 5 MB.");

            this.value = "";
            preview.style.display = "none";

            return;
        }

        preview.src = URL.createObjectURL(file);
        preview.style.display = "block";

    });

}

</script>

</body>
</html>