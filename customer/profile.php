<?php
session_start();
require_once "../database.php";

// Check if customer is logged in
if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

$customer_id = (int) $_SESSION["customer_id"];

$message = "";
$message_type = "";

if (!isset($_SESSION["profile_token"])) {
    $_SESSION["profile_token"] = bin2hex(random_bytes(32));
}

$token = $_SESSION["profile_token"];

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF validation
    if (
        !isset($_POST["profile_token"]) ||
        !hash_equals($_SESSION["profile_token"], $_POST["profile_token"])
    ) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";

    } else {

        $action = $_POST["action"] ?? "";

        // UPDATE PERSONAL INFORMATION
        if ($action === "update_profile") {

            $first_name = trim($_POST["first_name"] ?? "");
            $last_name = trim($_POST["last_name"] ?? "");
            $full_name = trim($first_name . " " . $last_name);
            $email = trim($_POST["email"] ?? "");
            $phone = trim($_POST["phone"] ?? "");

            if (
                empty($first_name) ||
                empty($last_name) ||
                empty($email) ||
                empty($phone)
            ) {
                $message = "Please fill in all personal information fields.";
                $message_type = "error";

            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = "Please enter a valid email address.";
                $message_type = "error";

            } else {

                // Check if email is already used by another customer
                $check_email = $conn->prepare(
                    "SELECT id FROM customers WHERE email = ? AND id != ?"
                );

                $check_email->bind_param("si", $email, $customer_id);
                $check_email->execute();

                $email_result = $check_email->get_result();

                if ($email_result->num_rows > 0) {

                    $message = "This email address is already being used.";
                    $message_type = "error";

                } else {

                    // Update first name, last name, full name, email, and phone
                    $update = $conn->prepare(
                        "UPDATE customers
                         SET first_name = ?,
                             last_name = ?,
                             full_name = ?,
                             email = ?,
                             phone = ?
                         WHERE id = ?"
                    );

                    $update->bind_param(
                        "sssssi",
                        $first_name,
                        $last_name,
                        $full_name,
                        $email,
                        $phone,
                        $customer_id
                    );

                    if ($update->execute()) {

                        $_SESSION["customer_name"] = $full_name;
                        $_SESSION["customer_email"] = $email;

                        $message = "Your personal information has been updated successfully.";
                        $message_type = "success";

                    } else {

                        $message = "Unable to update your information. Please try again.";
                        $message_type = "error";
                    }

                    $update->close();
                }

                $check_email->close();
            }
        }

        // CHANGE PASSWORD
        elseif ($action === "change_password") {

            $current_password = $_POST["current_password"] ?? "";
            $new_password = $_POST["new_password"] ?? "";
            $confirm_password = $_POST["confirm_password"] ?? "";

            if (
                empty($current_password) ||
                empty($new_password) ||
                empty($confirm_password)
            ) {
                $message = "Please fill in all password fields.";
                $message_type = "error";

            } elseif (strlen($new_password) < 8) {
                $message = "Your new password must be at least 8 characters.";
                $message_type = "error";

            } elseif ($new_password !== $confirm_password) {
                $message = "The new password and confirmation do not match.";
                $message_type = "error";

            } else {

                // Get current password from database
                $password_query = $conn->prepare(
                    "SELECT password FROM customers WHERE id = ?"
                );

                $password_query->bind_param("i", $customer_id);
                $password_query->execute();

                $password_result = $password_query->get_result();
                $customer_password = $password_result->fetch_assoc();

                if (
                    !$customer_password ||
                    !password_verify(
                        $current_password,
                        $customer_password["password"]
                    )
                ) {
                    $message = "Your current password is incorrect.";
                    $message_type = "error";

                } else {

                    // Hash new password
                    $hashed_password = password_hash(
                        $new_password,
                        PASSWORD_DEFAULT
                    );

                    $password_update = $conn->prepare(
                        "UPDATE customers SET password = ? WHERE id = ?"
                    );

                    $password_update->bind_param(
                        "si",
                        $hashed_password,
                        $customer_id
                    );

                    if ($password_update->execute()) {

                        $message = "Your password has been changed successfully.";
                        $message_type = "success";

                    } else {

                        $message = "Unable to change password. Please try again.";
                        $message_type = "error";
                    }

                    $password_update->close();
                }

                $password_query->close();
            }
        }
    }
}

// Get latest customer information
$query = $conn->prepare(
    "SELECT first_name, last_name, full_name, email, phone, created_at
     FROM customers
     WHERE id = ?"
);

$query->bind_param("i", $customer_id);
$query->execute();

$result = $query->get_result();
$customer = $result->fetch_assoc();

$query->close();

if (!$customer) {
    session_destroy();
    header("Location: login.php");
    exit();
}

// Get first and last name
$first_name = trim($customer["first_name"] ?? "");
$last_name = trim($customer["last_name"] ?? "");

// For older accounts that have no first_name and last_name,
// split the existing full_name as a fallback.
if ($first_name === "" && $last_name === "") {
    $stored_full_name = trim($customer["full_name"] ?? "");
    $name_parts = preg_split('/\s+/', $stored_full_name, 2);

    $first_name = $name_parts[0] ?? "";
    $last_name = $name_parts[1] ?? "";
}

// Build display name from first and last name
$customer_name = trim($first_name . " " . $last_name);

if ($customer_name === "") {
    $customer_name = trim($customer["full_name"] ?? "");
}

$customer_email = $customer["email"];
$customer_phone = $customer["phone"];

// Refresh session values
$_SESSION["customer_name"] = $customer_name;
$_SESSION["customer_email"] = $customer_email;

$initial = strtoupper(substr($customer_name, 0, 1));

$joined_date = !empty($customer["created_at"])
    ? date("F Y", strtotime($customer["created_at"]))
    : "Customer";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | CakeCraft</title>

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
            --line-strong: #dfcec7;
            --line-glow: rgba(196, 124, 120, 0.56);
            --glow-card: 0 24px 52px rgba(59, 39, 36, 0.13), 0 0 34px rgba(196, 124, 120, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.32), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --gutter: max(6%, calc((100vw - 1180px) / 2));
            --radius: 22px;
            --shadow: 0 14px 36px rgba(59, 39, 36, 0.08), 0 0 22px rgba(196, 124, 120, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.94);
            --shadow-hover: 0 16px 38px rgba(73, 48, 45, 0.15);
            --ease: cubic-bezier(.22, .7, .2, 1);
        }

        @keyframes ccPanelRise {
            from { opacity: 0; transform: translateY(14px); }
            to { opacity: 1; transform: translateY(0); }
        }

        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html { scroll-behavior: smooth; }

        body {
            position: relative;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            color: var(--ink);
            background:
                radial-gradient(circle at 8% 10%, rgba(250, 224, 213, 0.92), transparent 42%),
                radial-gradient(circle at 92% 16%, rgba(216, 151, 146, 0.32), transparent 46%),
                radial-gradient(circle at 78% 64%, rgba(250, 224, 213, 0.78), transparent 44%),
                radial-gradient(circle at 16% 84%, rgba(236, 210, 200, 0.78), transparent 46%),
                var(--bg);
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
        main.main-container,
        footer {
            position: relative;
            z-index: 1;
        }

        h1, h2, h3, h4 {
            color: var(--ink-deep);
            font-family: var(--font-display);
        }

        button, input, select, textarea { font: inherit; }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 8px;
        }

        /* FROSTED GLASS NAVIGATION */
        .navbar {
            position: sticky;
            top: 0;
            z-index: 100;
            width: 100%;
            background: linear-gradient(180deg, rgba(255, 253, 251, 0.72) 0%, rgba(255, 245, 240, 0.58) 100%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.88);
            box-shadow: 0 12px 32px rgba(59, 39, 36, 0.08), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            -webkit-backdrop-filter: blur(24px) saturate(165%);
            backdrop-filter: blur(24px) saturate(165%);
        }

        .nav-container {
            width: 100%;
            max-width: 1180px;
            min-height: 74px;
            margin: 0 auto;
            padding: 14px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 24px;
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--ink-deep);
            line-height: 1;
            white-space: nowrap;
            flex: none;
            transition: transform 0.24s var(--ease);
        }

        .brand-mark:hover { transform: translateY(-1px); }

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
            transition: all 0.24s var(--ease);
        }

        .brand-mark:hover .brand-icon {
            border-color: rgba(255, 255, 255, 1);
            box-shadow: 0 0 18px rgba(196, 124, 120, 0.3), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            transform: scale(1.04);
        }

        .brand-icon svg { width: 18px; height: 18px; }

        .logo {
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.015em;
        }

        .logo span.brand-craft { color: var(--craft-color); }

        .nav-links {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px 25px;
        }

        .nav-links a {
            position: relative;
            padding: 6px 2px;
            color: var(--ink);
            font-size: 15px;
            font-weight: 500;
            text-decoration: none;
            white-space: nowrap;
            transition: color 0.2s var(--ease);
        }

        .nav-links a::after {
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
            transition: transform 0.25s var(--ease);
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: var(--rose-deep);
            font-weight: 600;
        }

        .nav-links a:hover::after,
        .nav-links a.active::after { transform: scaleX(1); }

        .nav-links a.logout {
            padding: 9px 20px;
            border: 1.5px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);
            color: var(--rose-deep);
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.96);
            transition: all 0.22s var(--ease);
        }

        .nav-links a.logout::after { display: none; }

        .nav-links a.logout:hover {
            color: #ffffff;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            border-color: rgba(255, 255, 255, 0.78);
            outline-color: var(--rose-deep);
            box-shadow: var(--glow-btn);
            transform: translateY(-1px);
        }

        /* MAIN CONTAINER */
        .main-container {
            width: 100%;
            max-width: 1250px;
            margin: 0 auto;
            padding: 44px 25px 64px;
            flex: 1;
        }

        /* GLASS PAGE HEADING */
        .page-heading {
            margin-bottom: 28px;
            padding: 28px 32px;
            border-radius: var(--radius);
            background:
                radial-gradient(circle at 88% 25%, rgba(250, 224, 213, 0.92), transparent 55%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(155%);
            -webkit-backdrop-filter: blur(20px) saturate(155%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            box-shadow: var(--shadow);
            animation: ccPanelRise 0.45s var(--ease) both;
        }

        .page-heading h1 {
            margin-bottom: 8px;
            font-family: var(--font-display);
            font-size: clamp(2rem, 4.4vw, 2.6rem);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.015em;
        }

        .page-heading p {
            color: var(--ink-soft);
            font-size: 16px;
            line-height: 1.6;
        }

        /* GLASS NOTIFICATION MESSAGE */
        .message {
            margin-bottom: 25px;
            padding: 15px 18px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            border-radius: 14px;
            font-size: 14px;
            line-height: 1.6;
            box-shadow: var(--shadow);
        }

        .message.success {
            color: #216b3a;
            background: linear-gradient(135deg, rgba(237, 248, 240, 0.88), rgba(220, 242, 227, 0.78));
            outline: 1px solid rgba(39, 131, 72, 0.22);
            outline-offset: -1px;
            border-left: 4px solid #278348;
        }

        .message.error {
            color: #9b1c1c;
            background: linear-gradient(135deg, rgba(253, 236, 234, 0.88), rgba(252, 224, 220, 0.78));
            outline: 1px solid rgba(155, 28, 28, 0.24);
            outline-offset: -1px;
            border-left: 4px solid #9b1c1c;
        }

        /* MAIN PROFILE LAYOUT */
        .profile-layout {
            display: grid;
            grid-template-columns: 290px minmax(0, 1fr);
            gap: 25px;
            align-items: start;
        }

        /* LAYERED GLASS PROFILE SIDEBAR */
        .profile-sidebar {
            padding: 30px 24px;
            text-align: center;
            background:
                radial-gradient(circle at 85% 15%, rgba(250, 224, 213, 0.76), transparent 52%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(22px) saturate(155%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            animation: ccPanelRise 0.5s var(--ease) both;
            transition: border-color 0.28s var(--ease), box-shadow 0.28s var(--ease), background 0.28s var(--ease);
        }

        .profile-sidebar:hover {
            background:
                radial-gradient(circle at 85% 15%, rgba(250, 224, 213, 0.88), transparent 55%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.66) 100%);
            border-color: rgba(255, 255, 255, 1);
            box-shadow: var(--glow-card);
        }

        .avatar {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100px;
            height: 100px;
            margin: 0 auto 18px;
            border: 3px solid rgba(255, 255, 255, 0.96);
            outline: 1.5px solid rgba(196, 124, 120, 0.32);
            border-radius: 50%;
            color: var(--rose-deep);
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.88), rgba(250, 224, 213, 0.88));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            font-family: var(--font-display);
            font-size: 38px;
            font-weight: 700;
            box-shadow: 0 10px 24px rgba(166, 90, 86, 0.16), 0 0 20px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 1);
        }

        .profile-sidebar h2 {
            margin-bottom: 8px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 21px;
            font-weight: 700;
            line-height: 1.3;
            overflow-wrap: anywhere;
        }

        .profile-sidebar .email {
            color: var(--ink-soft);
            font-size: 13px;
            overflow-wrap: anywhere;
            line-height: 1.6;
        }

        .profile-divider {
            height: 1px;
            margin: 25px 0;
            background: linear-gradient(90deg, transparent, rgba(196, 124, 120, 0.28), transparent);
            box-shadow: 0 1px 0 rgba(255, 255, 255, 0.85);
        }

        .profile-details { text-align: left; }

        .detail-item { margin-bottom: 20px; }
        .detail-item:last-child { margin-bottom: 0; }

        .detail-label {
            margin-bottom: 7px;
            color: var(--rose-deep);
            opacity: 0.9;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .detail-value {
            color: var(--ink);
            font-size: 14px;
            font-weight: 500;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        /* RIGHT SIDE */
        .profile-content {
            display: flex;
            flex-direction: column;
            gap: 25px;
            min-width: 0;
        }

        /* LAYERED GLASS CARDS */
        .content-card {
            overflow: hidden;
            background:
                radial-gradient(circle at 92% 12%, rgba(250, 224, 213, 0.72), transparent 50%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            backdrop-filter: blur(22px) saturate(155%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            animation: ccPanelRise 0.55s var(--ease) both;
            transition: border-color 0.28s var(--ease), box-shadow 0.28s var(--ease), background 0.28s var(--ease);
        }

        .content-card:hover {
            background:
                radial-gradient(circle at 92% 12%, rgba(250, 224, 213, 0.86), transparent 54%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.66) 100%);
            border-color: rgba(255, 255, 255, 1);
            box-shadow: var(--glow-card);
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 23px 27px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.62), rgba(250, 224, 213, 0.56));
            box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.16), inset 0 1px 0 rgba(255, 255, 255, 0.95);
        }

        .header-icon {
            display: flex;
            flex: none;
            align-items: center;
            justify-content: center;
            width: 43px;
            height: 43px;
            border-radius: 13px;
            border: 1px solid rgba(255, 255, 255, 0.94);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            color: var(--rose-deep);
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), rgba(250, 224, 213, 0.85));
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            font-size: 21px;
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 1);
        }

        .header-icon.password-icon {
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.88), rgba(250, 224, 213, 0.88));
        }

        .header-title h2 {
            margin-bottom: 5px;
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 19px;
            font-weight: 700;
            line-height: 1.3;
        }

        .header-title p {
            color: var(--ink-soft);
            font-size: 13px;
            line-height: 1.5;
        }

        .card-body { padding: 27px; }

        /* FORM */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .form-group.full-width { grid-column: 1 / -1; }

        .form-group label {
            margin-bottom: 9px;
            color: var(--ink-deep);
            font-size: 14px;
            font-weight: 600;
        }

        /* Frosted Glass Inputs */
        .form-group input {
            width: 100%;
            padding: 13px 14px;
            border: 1px solid rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(196, 124, 120, 0.28);
            outline-offset: -1px;
            border-radius: 14px;
            color: var(--ink);
            background: rgba(255, 255, 255, 0.62);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            font-family: var(--font-body);
            font-size: 15px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95), 0 3px 10px rgba(59, 39, 36, 0.03);
            transition: border-color 0.22s var(--ease), outline-color 0.22s var(--ease), box-shadow 0.22s var(--ease), background 0.22s var(--ease);
        }

        .form-group input:hover {
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            background: rgba(255, 255, 255, 0.76);
        }

        .form-group input:focus {
            outline: none;
            border-color: rgba(255, 255, 255, 1);
            background: rgba(255, 255, 255, 0.9);
            box-shadow: var(--glow-focus);
        }

        .form-group input::placeholder {
            color: var(--ink-soft);
            opacity: 0.72;
        }

        .form-note {
            margin-top: 7px;
            color: var(--ink-soft);
            font-size: 12px;
            line-height: 1.5;
        }

        /* GLASS BUTTONS */
        .form-footer {
            display: flex;
            justify-content: flex-end;
            margin-top: 25px;
            padding-top: 22px;
            border-top: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
        }

        .save-button {
            padding: 13px 25px;
            border: 1px solid rgba(255, 255, 255, 0.54);
            border-radius: 999px;
            color: #ffffff;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
            transition: background 0.22s var(--ease), border-color 0.22s var(--ease), transform 0.22s var(--ease), box-shadow 0.22s var(--ease);
        }

        .save-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            transform: translateY(-1.5px);
            box-shadow: var(--glow-btn);
        }

        .save-button:active { transform: translateY(0); }

        /* PASSWORD SECTION */
        .password-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
        }

        /* GLASS BACK LINK */
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 28px;
            padding: 8px 16px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.58);
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            color: var(--rose-deep);
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.96);
            transition: all 0.22s var(--ease);
        }

        .back-link:hover {
            background: rgba(250, 224, 213, 0.78);
            color: var(--rose-darker);
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateX(-2px);
        }

        /* GLASS FOOTER */
        footer {
            margin-top: 45px;
            padding: 28px 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.88);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
            color: var(--ink-soft);
            background: linear-gradient(180deg, rgba(255, 252, 250, 0.64) 0%, rgba(250, 224, 213, 0.56) 100%);
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            font-size: 13px;
            text-align: center;
        }

        /* RESPONSIVE */
        @media (max-width: 950px) {
            .profile-layout {
                grid-template-columns: 250px minmax(0, 1fr);
                gap: 18px;
            }

            .card-header { padding: 20px; }
            .card-body { padding: 22px; }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 18px;
            }

            .form-group.full-width { grid-column: auto; }
        }

        @media (max-width: 760px) {
            .nav-container {
                flex-direction: column;
                justify-content: center;
                gap: 12px;
                padding: 14px 6%;
            }

            .nav-links {
                justify-content: center;
                gap: 8px 20px;
            }

            .main-container { padding: 36px 6% 52px; }
            .page-heading { padding: 22px 20px; }
        }

        @media (max-width: 700px) {
            .page-heading h1 { font-size: 27px; }

            .profile-layout { grid-template-columns: 1fr; }
            .profile-sidebar { padding: 25px; }
            .profile-content { gap: 18px; }
            .card-header { padding: 18px; }
            .card-body { padding: 20px; }
            .header-title h2 { font-size: 17px; }
            .form-footer { margin-top: 20px; }
            .save-button { width: 100%; }
        }

        @media (max-width: 480px) {
            .nav-links { gap: 6px 14px; }
            .nav-links a { font-size: 13px; }
            .nav-links a.logout { padding: 8px 15px; }

            .main-container {
                padding-right: 16px;
                padding-left: 16px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }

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

<!-- NAVBAR -->
<header class="navbar">
    <div class="nav-container">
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

        <nav class="nav-links" aria-label="Customer navigation">
            <a href="dashboard.php">Home</a>
            <a href="cakes.php">Cakes</a>
            <a href="my_orders.php">My Orders</a>
            <a href="notifications.php">🔔 Notifications</a>
            <a href="profile.php" class="active" aria-current="page">Profile</a>
            <a href="logout.php" class="logout">Logout</a>
        </nav>
    </div>
</header>

<!-- MAIN CONTENT -->
<main class="main-container">

    <div class="page-heading">
        <h1>My Profile</h1>
        <p>Manage your personal information and account security.</p>
    </div>

    <?php if (!empty($message)): ?>
        <div class="message <?php echo htmlspecialchars($message_type); ?>" role="status">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="profile-layout">

        <!-- LEFT SIDEBAR -->
        <aside class="profile-sidebar">
            <div class="avatar">
                <?php echo htmlspecialchars($initial); ?>
            </div>

            <h2><?php echo htmlspecialchars($customer_name); ?></h2>
            <p class="email"><?php echo htmlspecialchars($customer_email); ?></p>

            <div class="profile-divider"></div>

            <div class="profile-details">
                <div class="detail-item">
                    <div class="detail-label">Name</div>
                    <div class="detail-value"><?php echo htmlspecialchars($customer_name); ?></div>
                </div>

                <div class="detail-item">
                    <div class="detail-label">Email Address</div>
                    <div class="detail-value"><?php echo htmlspecialchars($customer_email); ?></div>
                </div>

                <div class="detail-item">
                    <div class="detail-label">Contact Number</div>
                    <div class="detail-value"><?php echo htmlspecialchars($customer_phone); ?></div>
                </div>

                <div class="detail-item">
                    <div class="detail-label">Customer Since</div>
                    <div class="detail-value"><?php echo htmlspecialchars($joined_date); ?></div>
                </div>
            </div>
        </aside>

        <!-- RIGHT CONTENT -->
        <div class="profile-content">

            <!-- PERSONAL INFORMATION -->
            <section class="content-card">
                <div class="card-header">
                    <div class="header-icon" aria-hidden="true">👤</div>
                    <div class="header-title">
                        <h2>Personal Information</h2>
                        <p>Update your name, email, and contact number.</p>
                    </div>
                </div>

                <div class="card-body">
                    <form method="POST" action="profile.php">
                        <input type="hidden" name="profile_token" value="<?php echo htmlspecialchars($token); ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="form-grid">
                            <div class="form-group">
                                <label for="first_name">First Name</label>
                                <input
                                    type="text"
                                    id="first_name"
                                    name="first_name"
                                    value="<?php echo htmlspecialchars($first_name); ?>"
                                    placeholder="Enter your first name"
                                    maxlength="100"
                                    required
                                >
                            </div>

                            <div class="form-group">
                                <label for="last_name">Last Name</label>
                                <input
                                    type="text"
                                    id="last_name"
                                    name="last_name"
                                    value="<?php echo htmlspecialchars($last_name); ?>"
                                    placeholder="Enter your last name"
                                    maxlength="100"
                                    required
                                >
                            </div>

                            <div class="form-group">
                                <label for="email">Email Address</label>
                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    value="<?php echo htmlspecialchars($customer_email); ?>"
                                    placeholder="Enter your email"
                                    maxlength="100"
                                    required
                                >
                            </div>

                            <div class="form-group">
                                <label for="phone">Contact Number</label>
                                <input
                                    type="text"
                                    id="phone"
                                    name="phone"
                                    value="<?php echo htmlspecialchars($customer_phone); ?>"
                                    placeholder="Enter your contact number"
                                    maxlength="20"
                                    required
                                >
                            </div>
                        </div>

                        <div class="form-footer">
                            <button type="submit" class="save-button">Save Changes</button>
                        </div>
                    </form>
                </div>
            </section>

            <!-- CHANGE PASSWORD -->
            <section class="content-card">
                <div class="card-header">
                    <div class="header-icon password-icon" aria-hidden="true">🔒</div>
                    <div class="header-title">
                        <h2>Change Password</h2>
                        <p>Keep your account secure with a strong password.</p>
                    </div>
                </div>

                <div class="card-body">
                    <form method="POST" action="profile.php">
                        <input type="hidden" name="profile_token" value="<?php echo htmlspecialchars($token); ?>">
                        <input type="hidden" name="action" value="change_password">

                        <div class="password-grid">
                            <div class="form-group">
                                <label for="current_password">Current Password</label>
                                <input
                                    type="password"
                                    id="current_password"
                                    name="current_password"
                                    placeholder="Enter your current password"
                                    required
                                >
                            </div>

                            <div class="form-group">
                                <label for="new_password">New Password</label>
                                <input
                                    type="password"
                                    id="new_password"
                                    name="new_password"
                                    placeholder="Enter your new password"
                                    minlength="8"
                                    required
                                >
                                <span class="form-note">Your password must contain at least 8 characters.</span>
                            </div>

                            <div class="form-group">
                                <label for="confirm_password">Confirm New Password</label>
                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    placeholder="Re-enter your new password"
                                    minlength="8"
                                    required
                                >
                            </div>
                        </div>

                        <div class="form-footer">
                            <button type="submit" class="save-button">Update Password</button>
                        </div>
                    </form>
                </div>
            </section>

        </div>
    </div>

    <a href="dashboard.php" class="back-link">← Back to Dashboard</a>

</main>

<footer>
    &copy; <?php echo date("Y"); ?> CakeCraft. All rights reserved.
</footer>

</body>
</html>