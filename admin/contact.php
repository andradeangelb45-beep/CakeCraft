<?php
session_start();
require_once "../database.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

$message = "";
$message_type = "";

$result = $conn->query("SELECT * FROM site_contact WHERE id = 1");
$contact = $result ? $result->fetch_assoc() : null;

// Initialize contact settings if not yet created
if (!$contact) {
    $default_name = $_SESSION["admin_name"] ?? "CakeCraft Admin";
    $default_email = $_SESSION["admin_email"] ?? "";

    $stmt = $conn->prepare(
        "INSERT INTO site_contact
         (id, contact_name, email, contact_number, location)
         VALUES (1, ?, ?, '', '')"
    );

    $stmt->bind_param("ss", $default_name, $default_email);
    $stmt->execute();
    $stmt->close();

    $result = $conn->query("SELECT * FROM site_contact WHERE id = 1");
    $contact = $result ? $result->fetch_assoc() : null;
}

// Save contact information
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $contact_name = trim($_POST["contact_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $contact_number = trim($_POST["contact_number"] ?? "");
    $location = trim($_POST["location"] ?? "");

    if ($contact_name === "" || $email === "") {

        $message = "Please complete the name and email address.";
        $message_type = "error";

        // Keep entered values
        $contact["contact_name"] = $contact_name;
        $contact["email"] = $email;
        $contact["contact_number"] = $contact_number;
        $contact["location"] = $location;

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

        // Keep entered values
        $contact["contact_name"] = $contact_name;
        $contact["email"] = $email;
        $contact["contact_number"] = $contact_number;
        $contact["location"] = $location;

    } else {

        $stmt = $conn->prepare(
            "UPDATE site_contact
             SET contact_name = ?,
                 email = ?,
                 contact_number = ?,
                 location = ?
             WHERE id = 1"
        );

        $stmt->bind_param(
            "ssss",
            $contact_name,
            $email,
            $contact_number,
            $location
        );

        if ($stmt->execute()) {

            $message = "Contact details updated successfully!";
            $message_type = "success";

        } else {

            $message = "Unable to update contact details.";
            $message_type = "error";
        }

        $stmt->close();

        // Reload updated contact settings
        $result = $conn->query("SELECT * FROM site_contact WHERE id = 1");
        $contact = $result ? $result->fetch_assoc() : null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Admin Contact | CakeCraft</title>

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

        html {
            scroll-behavior: smooth;
        }

        body {
            position: relative;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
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

        .site-header,
        main.container,
        footer {
            position: relative;
            z-index: 1;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        /* FROSTED GLASS NAVIGATION */
        .site-header {
            position: sticky;
            top: 0;
            z-index: 50;
            width: 100%;
            background: linear-gradient(180deg, rgba(255, 252, 250, 0.74) 0%, rgba(255, 246, 242, 0.62) 100%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: 0 10px 30px rgba(59, 39, 36, 0.07), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.9);
            -webkit-backdrop-filter: blur(22px) saturate(160%);
            backdrop-filter: blur(22px) saturate(160%);
        }

        .nav-container {
            width: 100%;
            max-width: 1180px;
            min-height: 76px;
            margin: 0 auto;
            padding: 14px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
        }

        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: var(--ink-deep);
            text-decoration: none;
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.015em;
            line-height: 1;
            white-space: nowrap;
            transition: transform .26s var(--ease);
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
            transition: all .26s var(--ease);
        }

        .brand-mark:hover .brand-icon {
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: 0 0 18px rgba(196, 124, 120, 0.28), inset 0 1.5px 0 rgba(255, 255, 255, 1);
            transform: scale(1.04);
        }

        .brand-icon svg {
            width: 18px;
            height: 18px;
        }

        .brand-mark span.brand-craft {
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
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .05em;
            box-shadow: 0 3px 10px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 0.95);
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .back-dashboard {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 22px;
            border: 1.5px solid rgba(255, 255, 255, 0.88);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            color: var(--ink);
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .24s var(--ease);
        }

        .back-dashboard:hover {
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            color: var(--rose-darker);
            box-shadow: 0 6px 18px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        /* PAGE */
        .container {
            width: 100%;
            max-width: 900px;
            margin: 0 auto;
            padding: 54px 24px 72px;
            flex: 1;
        }

        .page-heading {
            margin-bottom: 30px;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            color: var(--rose-deep);
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .eyebrow::before {
            content: "";
            width: 28px;
            height: 2px;
            border-radius: 2px;
            background: linear-gradient(90deg, var(--rose), var(--rose-deep));
        }

        .page-heading h1 {
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: clamp(2rem, 4.4vw, 2.6rem);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.015em;
            margin-bottom: 10px;
        }

        .page-heading p {
            color: var(--ink-soft);
            font-size: 16px;
            line-height: 1.7;
        }

        /* LAYERED GLASS FORM CARD */
        .card {
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.68), transparent 46%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
            backdrop-filter: blur(20px) saturate(150%);
            -webkit-backdrop-filter: blur(20px) saturate(150%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 20px;
            box-shadow: var(--shadow);
            overflow: hidden;
            animation: ccPanelRise .55s var(--ease) both;
            transition: transform .28s var(--ease), border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
        }

        .card:hover {
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.84), transparent 50%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.84) 0%, var(--glass-bg-mid) 58%, rgba(249, 226, 216, 0.64) 100%);
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 24px 30px;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.62), rgba(249, 226, 216, 0.56));
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.82);
            box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.16);
        }

        .card-icon {
            width: 48px;
            height: 48px;
            flex: none;
            display: grid;
            place-items: center;
            border-radius: 15px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.9), var(--glass-blush));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            color: var(--rose-deep);
            box-shadow: 0 6px 14px rgba(166, 90, 86, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
        }

        .card-icon svg {
            width: 23px;
            height: 23px;
        }

        .card-heading h2 {
            color: var(--ink-deep);
            font-family: var(--font-display);
            font-size: 21px;
            font-weight: 700;
            line-height: 1.3;
            margin-bottom: 3px;
        }

        .card-heading p {
            color: var(--ink-soft);
            font-size: 13px;
        }

        .card-body {
            padding: 30px;
        }

        .form-group {
            margin-bottom: 23px;
        }

        .form-group:last-of-type {
            margin-bottom: 0;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: var(--ink-deep);
            font-size: 14px;
            font-weight: 700;
        }

        input {
            display: block;
            width: 100%;
            min-height: 48px;
            padding: 12px 15px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.66);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
            color: var(--ink);
            font-family: var(--font-body);
            font-size: 15px;
            transition: all .22s var(--ease);
        }

        input::placeholder {
            color: var(--ink-soft);
            opacity: 0.7;
        }

        input:focus {
            outline: none;
            border-color: var(--rose);
            box-shadow: var(--glow-focus);
            background: rgba(255, 255, 255, 0.92);
        }

        .help {
            margin-top: 7px;
            color: var(--ink-soft);
            font-size: 13px;
            line-height: 1.5;
        }

        /* GLASS FEEDBACK */
        .message {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 24px;
            padding: 14px 18px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            border-radius: 16px;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.6;
            box-shadow: var(--shadow);
            animation: ccPanelRise .4s var(--ease) both;
        }

        .message.success {
            background: linear-gradient(135deg, rgba(242, 249, 243, 0.86), rgba(230, 243, 232, 0.78));
            outline: 1px solid rgba(66, 108, 78, 0.24);
            outline-offset: -1px;
            color: #35583f;
            border-left: 4px solid #426c4e;
        }

        .message.error {
            background: linear-gradient(135deg, rgba(252, 240, 238, 0.86), rgba(248, 226, 223, 0.78));
            outline: 1px solid rgba(150, 63, 59, 0.26);
            outline-offset: -1px;
            color: #963f3b;
            border-left: 4px solid #963f3b;
        }

        /* ACTIONS */
        .buttons {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 30px;
            padding-top: 24px;
            border-top: 1px solid rgba(255, 255, 255, 0.82);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
        }

        .save-button,
        .back-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 46px;
            padding: 12px 26px;
            border-radius: 999px;
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: all .24s var(--ease);
        }

        .save-button {
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.54);
            box-shadow: 0 8px 20px rgba(166, 90, 86, .24), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
        }

        .save-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            box-shadow: var(--glow-btn);
            transform: translateY(-1.5px);
        }

        .back-button {
            background: rgba(255, 255, 255, 0.62);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.28);
            outline-offset: -1px;
            color: var(--ink);
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
        }

        .back-button:hover {
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            color: var(--rose-darker);
        }

        /* FROSTED GLASS FOOTER */
        footer {
            margin-top: auto;
            padding: 24px;
            border-top: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: 0 -8px 24px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(196, 124, 120, 0.16);
            background: linear-gradient(180deg, rgba(255, 252, 250, 0.64) 0%, rgba(249, 226, 216, 0.56) 100%);
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            color: var(--ink-soft);
            font-size: 13px;
            text-align: center;
        }

        @media (max-width: 650px) {
            .nav-container {
                min-height: auto;
                padding: 15px 6%;
                flex-direction: column;
                gap: 12px;
            }

            .brand-mark {
                font-size: 26px;
            }

            .back-dashboard {
                padding: 9px 18px;
            }

            .container {
                padding: 38px 18px 55px;
            }

            .page-heading h1 {
                font-size: 2rem;
            }

            .page-heading p {
                font-size: 15px;
            }

            .card-header {
                padding: 20px;
            }

            .card-body {
                padding: 22px 20px;
            }
        }

        @media (max-width: 480px) {
            .buttons {
                flex-direction: column-reverse;
                align-items: stretch;
            }

            .save-button,
            .back-button {
                width: 100%;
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

<header class="site-header">
    <div class="nav-container">
        <div class="brand-wrap">
            <a href="dashboard.php" class="brand-mark" aria-label="CakeCraft Admin Dashboard">
                <span class="brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3v3" />
                        <path d="M12 6c-1.1 0-2 .7-2 1.6 0 .5.2.9.5 1.4" />
                        <path d="M5 12h14a2 2 0 0 1 2 2v5H3v-5a2 2 0 0 1 2-2Z" />
                        <path d="M3 16c1.5 0 2.5-1 4-1s2.5 1 4 1 2.5-1 4-1 2.5 1 4 1 2-.5 2-1" />
                        <path d="M3 19h18" />
                    </svg>
                </span>
                Cake<span class="brand-craft">Craft</span>
            </a>
            <span class="admin-badge">ADMIN</span>
        </div>

        <div class="header-actions">
            <a href="dashboard.php" class="back-dashboard">← Back to Dashboard</a>
        </div>
    </div>
</header>

<main class="container">
    <div class="page-heading">
        <div class="eyebrow">Website Information</div>
        <h1>Manage Admin Contact</h1>
        <p>Update the contact information displayed on the CakeCraft homepage.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo htmlspecialchars($message_type); ?>" role="<?php echo $message_type === "success" ? "status" : "alert"; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <div class="card-header">
            <div class="card-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="3.5"/>
                    <path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>
                </svg>
            </div>
            <div class="card-heading">
                <h2>Contact Information</h2>
                <p>These details are visible to customers on the homepage.</p>
            </div>
        </div>

        <div class="card-body">
            <form method="POST">
                <!-- CONTACT PERSON -->
                <div class="form-group">
                    <label for="contact_name">Contact Person Name</label>
                    <input
                        type="text"
                        id="contact_name"
                        name="contact_name"
                        value="<?php echo htmlspecialchars($contact["contact_name"] ?? ""); ?>"
                        maxlength="150"
                        placeholder="Enter contact person's name"
                        required
                    >
                    <p class="help">Name shown to customers on the homepage.</p>
                </div>

                <!-- EMAIL -->
                <div class="form-group">
                    <label for="email">Contact Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?php echo htmlspecialchars($contact["email"] ?? ""); ?>"
                        maxlength="150"
                        placeholder="Enter contact email address"
                        required
                    >
                    <p class="help">Customers can click this email to contact you.</p>
                </div>

                <!-- CONTACT NUMBER -->
                <div class="form-group">
                    <label for="contact_number">Contact Number</label>
                    <input
                        type="text"
                        id="contact_number"
                        name="contact_number"
                        value="<?php echo htmlspecialchars($contact["contact_number"] ?? ""); ?>"
                        maxlength="20"
                        placeholder="e.g. 09XXXXXXXXX"
                    >
                    <p class="help">Optional. Customers can click this number to call.</p>
                </div>

                <!-- BUSINESS LOCATION -->
                <div class="form-group">
                    <label for="location">Business Location</label>
                    <input
                        type="text"
                        id="location"
                        name="location"
                        value="<?php echo htmlspecialchars($contact["location"] ?? ""); ?>"
                        maxlength="255"
                        placeholder="e.g. Poblacion, Lopez, Quezon"
                    >
                    <p class="help">Enter the CakeCraft business address or location displayed on the homepage.</p>
                </div>

                <div class="buttons">
                    <a href="dashboard.php" class="back-button">Cancel</a>
                    <button type="submit" class="save-button">Save Changes</button>
                </div>
            </form>
        </div>
    </section>
</main>

<footer>
    &copy; <?php echo date("Y"); ?> CakeCraft. All rights reserved.
</footer>

</body>
</html>