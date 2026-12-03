<?php
session_start();
require_once "../database.php";

$first_name = "";
$last_name = "";
$full_name = "";
$email = "";
$phone = "";
$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Get form data
    $first_name = trim($_POST["first_name"] ?? "");
    $last_name = trim($_POST["last_name"] ?? "");
    $full_name = trim($first_name . " " . $last_name);
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $password = $_POST["password"];
    $confirm_password = $_POST["confirm_password"];

    // Check if fields are empty
    if (empty($first_name) || empty($last_name) || empty($email) ||
        empty($phone) || empty($password) ||
        empty($confirm_password)) {

        $error = "Please fill in all fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } elseif (strlen($password) < 8) {

        $error = "Password must be at least 8 characters.";

    } elseif ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    } else {

        // Check if email already exists
        $check = $conn->prepare(
            "SELECT id FROM customers WHERE email = ?"
        );

        $check->bind_param("s", $email);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {

            $error = "Email address is already registered.";

        } else {

            // Secure password
            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Insert customer into database
            $stmt = $conn->prepare(
                "INSERT INTO customers
                (full_name, first_name, last_name, email, password, phone)
                VALUES (?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "ssssss",
                $full_name,
                $first_name,
                $last_name,
                $email,
                $hashed_password,
                $phone
            );

            if ($stmt->execute()) {

                $success = "Registration successful! You can now log in.";

                // Clear form fields
                $first_name = "";
                $last_name = "";
                $full_name = "";
                $email = "";
                $phone = "";

            } else {

                $error = "Something went wrong. Please try again.";

            }

            $stmt->close();
        }

        $check->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Registration | CakeCraft</title>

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
            --line: #e6d3cc;
            --line-glow: rgba(196, 124, 120, 0.45);
            --glow-card: 0 20px 46px rgba(59, 39, 36, 0.12), 0 0 28px rgba(196, 124, 120, 0.18);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.32), 0 0 18px rgba(216, 151, 146, 0.35);
            --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --error-bg: #fdecea;
            --error-ink: #9b1c1c;
            --ok-bg: #e8f6ec;
            --ok-ink: #17602f;
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
            --ease: cubic-bezier(.22, .7, .2, 1);
        }

        @keyframes ccCardRise {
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
            font-family: var(--font-body);
            line-height: 1.6;
            color: var(--ink);
            background:
                radial-gradient(circle at 14% 14%, rgba(249, 226, 216, 0.65), transparent 40%),
                radial-gradient(circle at 86% 84%, rgba(216, 151, 146, 0.16), transparent 44%),
                var(--bg);
            -webkit-font-smoothing: antialiased;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 24px;
            position: relative;
            overflow-x: hidden;
        }

        /* soft blush shape behind the card */
        body::before {
            content: "";
            position: fixed;
            top: -18vmin;
            right: -14vmin;
            width: 62vmin;
            height: 62vmin;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(249, 226, 216, 0.85) 0%, rgba(247, 238, 234, 0.35) 65%, transparent 100%);
            box-shadow: 0 0 60px rgba(196, 124, 120, 0.14);
            z-index: -1;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        .register-container {
            background: linear-gradient(180deg, #ffffff 0%, var(--surface-warm) 100%);
            width: 100%;
            max-width: 480px;
            padding: 44px 40px 36px;
            border: 1px solid var(--line);
            border-radius: 20px;
            box-shadow: var(--glow-card);
            animation: ccCardRise .5s var(--ease) both;
            transition: border-color .28s var(--ease), box-shadow .28s var(--ease);
        }

        .register-container:hover {
            border-color: var(--line-glow);
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            justify-content: center;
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
            width: 36px;
            height: 36px;
            border-radius: 11px;
            background: linear-gradient(145deg, #ffffff, var(--blush-mist));
            border: 1px solid rgba(196, 124, 120, 0.32);
            color: var(--craft-color);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.1);
            transition: all .24s var(--ease);
        }

        .brand-mark:hover .brand-icon {
            border-color: var(--rose);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.25);
            transform: scale(1.04);
        }

        .brand-icon svg {
            width: 18px;
            height: 18px;
        }

        .brand {
            display: flex;
            justify-content: center;
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.015em;
            color: var(--ink-deep);
            text-decoration: none;
            margin-bottom: 26px;
        }

        .brand span.brand-craft {
            color: var(--craft-color);
        }

        .register-container h1 {
            text-align: center;
            font-family: var(--font-display);
            font-size: 30px;
            font-weight: 600;
            color: var(--ink-deep);
            line-height: 1.2;
            margin-bottom: 8px;
        }

        .subtitle {
            text-align: center;
            color: var(--ink-soft);
            margin-bottom: 28px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-size: 14px;
            font-weight: 600;
            color: var(--ink-deep);
        }

        .hint {
            margin-top: 6px;
            font-size: 13px;
            color: var(--ink-soft);
        }

        input {
            width: 100%;
            padding: 13px 14px;
            font-family: inherit;
            font-size: 16px; /* 16px stops iOS zooming on focus */
            color: var(--ink);
            background: rgba(255, 255, 255, 0.92);
            border: 1.5px solid var(--line);
            border-radius: 12px;
            box-shadow: inset 0 1px 2px rgba(59, 39, 36, 0.03);
            transition: border-color .22s var(--ease), box-shadow .22s var(--ease), background .22s var(--ease);
        }

        input::placeholder {
            color: #a8978f;
        }

        input:hover {
            border-color: var(--rose);
            background: var(--surface);
        }

        input:focus {
            outline: none;
            background: #fff;
            border-color: var(--rose-deep);
            box-shadow: var(--glow-focus);
        }

        button,
        .btn {
            display: block;
            width: 100%;
            margin-top: 6px;
            padding: 14px;
            font-family: inherit;
            font-size: 16px;
            font-weight: 600;
            text-align: center;
            text-decoration: none;
            color: #fff;
            background: linear-gradient(135deg, var(--rose), var(--rose-deep));
            border: 1px solid rgba(255, 255, 255, 0.25);
            border-radius: 999px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.25);
            transition: background .22s var(--ease), transform .22s var(--ease), box-shadow .22s var(--ease);
        }

        button:hover,
        .btn:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            transform: translateY(-1.5px);
            box-shadow: var(--glow-btn);
        }

        button:active,
        .btn:active {
            transform: translateY(0);
        }

        .message {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            padding: 12px 14px;
            margin-bottom: 22px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
        }

        .message svg {
            flex: none;
            width: 18px;
            height: 18px;
            margin-top: 2px;
        }

        .error {
            background: var(--error-bg);
            color: var(--error-ink);
            border: 1px solid #f3c7c2;
            border-left: 4px solid var(--error-ink);
            box-shadow: 0 4px 12px rgba(155, 28, 28, 0.06);
        }

        .success {
            background: var(--ok-bg);
            color: var(--ok-ink);
            border: 1px solid #bfe3cb;
            border-left: 4px solid var(--ok-ink);
            box-shadow: 0 4px 12px rgba(23, 96, 47, 0.06);
        }

        .login-link {
            text-align: center;
            margin-top: 26px;
            padding-top: 22px;
            border-top: 1px solid var(--rose-blush);
            color: var(--ink-soft);
            font-size: 15px;
        }

        .login-link a,
        .back-link {
            color: var(--rose-deep);
            text-decoration: none;
            font-weight: 600;
            transition: color .2s var(--ease);
        }

        .login-link a:hover,
        .back-link:hover {
            color: var(--rose-darker);
            text-decoration: underline;
            text-underline-offset: 3px;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 16px;
            font-size: 14px;
        }

        @media (max-width: 520px) {
            .register-container {
                padding: 36px 24px 28px;
            }

            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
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

    <div class="register-container">

        <div class="brand">
            <a href="../index.php" class="brand-mark" aria-label="CakeCraft Home">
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
        </div>

        <h1>Create your account</h1>

        <p class="subtitle">Order, customize, and track your cakes in one place.</p>

        <?php if (!empty($error)): ?>
            <div class="message error" role="alert">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 7.5v5M12 16h.01"/>
                </svg>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="message success" role="status">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M8 12.5l2.6 2.6L16 9.5"/>
                </svg>
                <span><?php echo htmlspecialchars($success); ?></span>
            </div>

            <a href="login.php" class="btn">Go to login</a>
        <?php else: ?>

        <form method="POST" action="">

            <div class="form-row">
                <div class="form-group">
                    <label for="first_name">First name</label>
                    <input
                        type="text"
                        id="first_name"
                        name="first_name"
                        value="<?php echo htmlspecialchars($first_name, ENT_QUOTES, 'UTF-8'); ?>"
                        placeholder="Enter your first name"
                        autocomplete="given-name"
                        maxlength="100"
                        required>
                </div>

                <div class="form-group">
                    <label for="last_name">Last name</label>
                    <input
                        type="text"
                        id="last_name"
                        name="last_name"
                        value="<?php echo htmlspecialchars($last_name, ENT_QUOTES, 'UTF-8'); ?>"
                        placeholder="Enter your last name"
                        autocomplete="family-name"
                        maxlength="100"
                        required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="email">Email address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?php echo htmlspecialchars($email); ?>"
                        placeholder="you@example.com"
                        autocomplete="email"
                        required>
                </div>

                <div class="form-group">
                    <label for="phone">Phone number</label>
                    <input
                        type="tel"
                        id="phone"
                        name="phone"
                        value="<?php echo htmlspecialchars($phone); ?>"
                        placeholder="Enter your phone number"
                        autocomplete="tel"
                        required>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="At least 8 characters"
                    minlength="8"
                    autocomplete="new-password"
                    aria-describedby="password-hint"
                    required>
                <p class="hint" id="password-hint">Use at least 8 characters.</p>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm password</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Re-enter your password"
                    autocomplete="new-password"
                    required>
            </div>

            <button type="submit">Create account</button>

        </form>

        <?php endif; ?>

        <p class="login-link">
            Already have an account?
            <a href="login.php">Log in here</a>
        </p>

        <a href="../index.php" class="back-link">
            Back to home
        </a>

    </div>

</body>
</html>