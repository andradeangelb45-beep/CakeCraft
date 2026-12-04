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
            --line: #e6d3cc;
            --line-glow: rgba(196, 124, 120, 0.56);
            --glow-card: 0 24px 54px rgba(59, 39, 36, 0.14), 0 0 34px rgba(196, 124, 120, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.32), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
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
                radial-gradient(circle at 10% 12%, rgba(250, 224, 213, 0.92), transparent 42%),
                radial-gradient(circle at 88% 18%, rgba(216, 151, 146, 0.32), transparent 46%),
                radial-gradient(circle at 82% 84%, rgba(236, 210, 200, 0.8), transparent 46%),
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

        /* Ambient blush glass orbs behind the card */
        body::before,
        body::after {
            content: "";
            position: fixed;
            border-radius: 50%;
            pointer-events: none;
            z-index: 0;
        }

        body::before {
            top: -16vmin;
            right: -12vmin;
            width: 62vmin;
            height: 62vmin;
            background: radial-gradient(circle, rgba(250, 224, 213, 0.9) 0%, rgba(216, 151, 146, 0.28) 60%, transparent 78%);
        }

        body::after {
            bottom: -18vmin;
            left: -14vmin;
            width: 56vmin;
            height: 56vmin;
            background: radial-gradient(circle, rgba(216, 151, 146, 0.26) 0%, rgba(250, 224, 213, 0.56) 62%, transparent 80%);
        }

        .register-container {
            position: relative;
            z-index: 1;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 8px;
        }

        /* Glass Register Container */

        .register-container {
            background:
                radial-gradient(circle at 88% 12%, rgba(250, 224, 213, 0.78), transparent 52%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);
            backdrop-filter: blur(22px) saturate(155%);
            width: 100%;
            max-width: 480px;
            padding: 44px 40px 36px;
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 24px;
            box-shadow: var(--glow-card);
            animation: ccCardRise .5s var(--ease) both;
            transition: border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
        }

        .register-container:hover {
            background:
                radial-gradient(circle at 88% 12%, rgba(250, 224, 213, 0.9), transparent 55%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.66) 100%);
            border-color: rgba(255, 255, 255, 1);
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
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.94), var(--glass-blush));
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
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

        /* Frosted Glass Inputs */

        input {
            width: 100%;
            padding: 13px 14px;
            font-family: inherit;
            font-size: 16px; /* 16px stops iOS zooming on focus */
            color: var(--ink);
            background: rgba(255, 255, 255, 0.62);
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(196, 124, 120, 0.28);
            outline-offset: -1px;
            border-radius: 14px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95), 0 3px 10px rgba(59, 39, 36, 0.03);
            transition: border-color .22s var(--ease), outline-color .22s var(--ease), box-shadow .22s var(--ease), background .22s var(--ease);
        }

        input::placeholder {
            color: #9e8a82;
        }

        input:hover {
            border-color: rgba(255, 255, 255, 1);
            outline-color: var(--rose);
            background: rgba(255, 255, 255, 0.76);
        }

        input:focus {
            outline: none;
            background: rgba(255, 255, 255, 0.9);
            border-color: rgba(255, 255, 255, 1);
            box-shadow: var(--glow-focus);
        }

        /* Glass Button */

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
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.54);
            border-radius: 999px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.25), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
            transition: background .22s var(--ease), border-color .22s var(--ease), transform .22s var(--ease), box-shadow .22s var(--ease);
        }

        button:hover,
        .btn:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            transform: translateY(-1.5px);
            box-shadow: var(--glow-btn);
        }

        button:active,
        .btn:active {
            transform: translateY(0);
        }

        /* Glass Messages */

        .message {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            padding: 12px 14px;
            margin-bottom: 22px;
            border-radius: 14px;
            font-size: 14px;
            font-weight: 500;
            border: 1px solid rgba(255, 255, 255, 0.9);
            -webkit-backdrop-filter: blur(14px);
            backdrop-filter: blur(14px);
        }

        .message svg {
            flex: none;
            width: 18px;
            height: 18px;
            margin-top: 2px;
        }

        .error {
            background: linear-gradient(135deg, rgba(253, 236, 234, 0.9), rgba(252, 224, 220, 0.8));
            outline: 1px solid rgba(155, 28, 28, 0.24);
            outline-offset: -1px;
            color: var(--error-ink);
            border-left: 4px solid var(--error-ink);
            box-shadow: 0 8px 22px rgba(155, 28, 28, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.92);
        }

        .success {
            background: linear-gradient(135deg, rgba(232, 246, 236, 0.9), rgba(214, 238, 221, 0.8));
            outline: 1px solid rgba(23, 96, 47, 0.22);
            outline-offset: -1px;
            color: var(--ok-ink);
            border-left: 4px solid var(--ok-ink);
            box-shadow: 0 8px 22px rgba(23, 96, 47, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.92);
        }

        .login-link {
            text-align: center;
            margin-top: 26px;
            padding-top: 22px;
            border-top: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.14);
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