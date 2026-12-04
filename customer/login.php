<?php
session_start();
require_once "../database.php";

$error = "";
$email = "";

// Allowed cake categories
$allowed_categories = [
    "Birthday Cake",
    "Wedding Cake",
    "Christening Cake",
    "Cupcakes",
    "Bento Cake",
    "All-Occasion Cakes"
];

// ==========================================
// STORE INTENDED REDIRECT
// ==========================================

if (isset($_GET["redirect"]) && $_GET["redirect"] === "cakes.php") {

    $_SESSION["login_redirect"] = "cakes.php";

    if (
        isset($_GET["category"]) &&
        in_array($_GET["category"], $allowed_categories, true)
    ) {
        $_SESSION["login_category"] = $_GET["category"];
    } else {
        unset($_SESSION["login_category"]);
    }
}

// ==========================================
// LOGIN PROCESS
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($email) || empty($password)) {

        $error = "Please enter your email and password.";

    } else {

        // ==========================================
        // CHECK ADMIN ACCOUNT FIRST
        // ==========================================

        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password
             FROM admins
             WHERE email = ?"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {

            $admin = $result->fetch_assoc();

            if (password_verify($password, $admin["password"])) {

                session_regenerate_id(true);

                // Clear customer session
                unset(
                    $_SESSION["customer_id"],
                    $_SESSION["customer_name"],
                    $_SESSION["customer_email"]
                );

                // Admin session
                $_SESSION["admin_id"] = $admin["id"];
                $_SESSION["admin_name"] = $admin["full_name"];
                $_SESSION["admin_email"] = $admin["email"];

                // Admin always goes to dashboard
                unset(
                    $_SESSION["login_redirect"],
                    $_SESSION["login_category"]
                );

                $stmt->close();

                header("Location: ../admin/dashboard.php");
                exit();
            }
        }

        $stmt->close();


        // ==========================================
        // CHECK CUSTOMER ACCOUNT
        // ==========================================

        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password
             FROM customers
             WHERE email = ?"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows === 1) {

            $customer = $result->fetch_assoc();

            if (password_verify($password, $customer["password"])) {

                session_regenerate_id(true);

                // Clear admin session
                unset(
                    $_SESSION["admin_id"],
                    $_SESSION["admin_name"],
                    $_SESSION["admin_email"]
                );

                // Customer session
                $_SESSION["customer_id"] = $customer["id"];
                $_SESSION["customer_name"] = $customer["full_name"];
                $_SESSION["customer_email"] = $customer["email"];

                $stmt->close();

                // ==========================================
                // REDIRECT TO SELECTED CAKE CATEGORY
                // ==========================================

                if (
                    isset($_SESSION["login_redirect"]) &&
                    $_SESSION["login_redirect"] === "cakes.php"
                ) {

                    $destination = "cakes.php";

                    if (
                        isset($_SESSION["login_category"]) &&
                        in_array(
                            $_SESSION["login_category"],
                            $allowed_categories,
                            true
                        )
                    ) {

                        $destination .= "?category=" .
                            urlencode($_SESSION["login_category"]);
                    }

                    // Clear redirect information
                    unset(
                        $_SESSION["login_redirect"],
                        $_SESSION["login_category"]
                    );

                    header("Location: " . $destination);
                    exit();
                }

                // Default customer login destination
                header("Location: dashboard.php");
                exit();
            }
        }

        $stmt->close();

        // ==========================================
        // INVALID LOGIN
        // ==========================================

        $error = "Incorrect email or password.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | CakeCraft</title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700;800&display=swap"
        rel="stylesheet"
    >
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

        .login-container {
            position: relative;
            z-index: 1;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 8px;
        }

        /* Glass Login Container */

        .login-container {
            background:
                radial-gradient(circle at 88% 12%, rgba(250, 224, 213, 0.78), transparent 52%),
                linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
            -webkit-backdrop-filter: blur(22px) saturate(155%);
            backdrop-filter: blur(22px) saturate(155%);

            width: 100%;
            max-width: 440px;

            padding: 44px 40px 36px;

            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            border-radius: 24px;

            box-shadow: var(--glow-card);
            animation: ccCardRise .5s var(--ease) both;
            transition: border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
        }

        .login-container:hover {
            background:
                radial-gradient(circle at 88% 12%, rgba(250, 224, 213, 0.9), transparent 55%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.66) 100%);
            border-color: rgba(255, 255, 255, 1);
        }

        /* Brand */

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

        /* Heading */

        h1 {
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

        /* Form */

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;

            margin-bottom: 7px;

            font-size: 14px;
            font-weight: 600;
            color: var(--ink-deep);
        }

        input {
            width: 100%;

            padding: 13px 14px;

            font-family: inherit;
            font-size: 16px;

            color: var(--ink);
            background: rgba(255, 255, 255, 0.62);
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);

            border: 1px solid rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(196, 124, 120, 0.28);
            outline-offset: -1px;
            border-radius: 14px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95), 0 3px 10px rgba(59, 39, 36, 0.03);

            transition:
                border-color .22s var(--ease),
                outline-color .22s var(--ease),
                box-shadow .22s var(--ease),
                background .22s var(--ease);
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

        /* Password Show / Hide */

        .password-field {
            position: relative;
        }

        .password-field input {
            padding-right: 78px;
        }

        .password-toggle {
            position: absolute;
            top: 50%;
            right: 10px;
            transform: translateY(-50%);

            width: auto;
            margin: 0;
            padding: 5px 11px;

            background: rgba(255, 255, 255, 0.68);
            -webkit-backdrop-filter: blur(8px);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.92);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            border-radius: 999px;

            color: var(--rose-deep);
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;

            cursor: pointer;
            box-shadow: 0 2px 8px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: background .2s var(--ease), color .2s var(--ease), border-color .2s var(--ease);
        }

        .password-toggle:hover {
            background: rgba(250, 224, 213, 0.85);
            color: var(--rose-darker);
            border-color: rgba(255, 255, 255, 1);
            box-shadow: 0 4px 12px rgba(196, 124, 120, 0.2), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-50%);
        }

        .password-toggle:active {
            transform: translateY(-50%);
        }

        /* Login Button */

        button {
            width: 100%;

            margin-top: 4px;
            padding: 14px;

            font-family: inherit;
            font-size: 16px;
            font-weight: 600;

            color: #fff;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);

            border: 1px solid rgba(255, 255, 255, 0.54);
            border-radius: 999px;

            cursor: pointer;

            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.25), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);

            transition:
                background .22s var(--ease),
                border-color .22s var(--ease),
                transform .22s var(--ease),
                box-shadow .22s var(--ease);
        }

        button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);

            transform: translateY(-1.5px);

            box-shadow: var(--glow-btn);
        }

        button:active {
            transform: translateY(0);
        }

        /* Glass Error Message */

        .error {
            display: flex;
            gap: 10px;
            align-items: flex-start;

            background: linear-gradient(135deg, rgba(253, 236, 234, 0.9), rgba(252, 224, 220, 0.8));
            -webkit-backdrop-filter: blur(14px);
            backdrop-filter: blur(14px);
            color: var(--error-ink);

            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(155, 28, 28, 0.24);
            outline-offset: -1px;
            border-left: 4px solid var(--error-ink);

            padding: 12px 14px;
            margin-bottom: 22px;

            border-radius: 14px;

            font-size: 14px;
            font-weight: 500;
            box-shadow: 0 8px 22px rgba(155, 28, 28, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.92);
        }

        .error svg {
            flex: none;

            width: 18px;
            height: 18px;

            margin-top: 2px;
        }

        /* Register Link */

        .register-link {
            text-align: center;

            margin-top: 26px;
            padding-top: 22px;

            border-top: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.14);

            color: var(--ink-soft);
            font-size: 15px;
        }

        .register-link a,
        .back-link {
            color: var(--rose-deep);
            text-decoration: none;
            font-weight: 600;
            transition: color .2s var(--ease);
        }

        .register-link a:hover,
        .back-link:hover {
            color: var(--rose-darker);

            text-decoration: underline;
            text-underline-offset: 3px;
        }

        /* Back to Home */

        .back-link {
            display: block;
            text-align: center;

            margin-top: 16px;

            font-size: 14px;
        }

        /* Mobile */

        @media (max-width: 480px) {

            .login-container {
                padding: 36px 24px 28px;
            }

        }

        /* Reduced Motion */

        @media (prefers-reduced-motion: reduce) {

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

    <div class="login-container">

        <!-- Brand -->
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

        <!-- Heading -->
        <h1>Welcome back</h1>

        <p class="subtitle">
            Log in to order and track your cakes.
        </p>


        <!-- Error Message -->
        <?php if (!empty($error)): ?>

            <div class="error" role="alert">

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >

                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 7.5v5M12 16h.01"/>

                </svg>

                <span>
                    <?php echo htmlspecialchars($error); ?>
                </span>

            </div>

        <?php endif; ?>


        <!-- Login Form -->
        <form method="POST" action="">

            <div class="form-group">

                <label for="email">
                    Email address
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="you@example.com"
                    autocomplete="email"
                    value="<?php echo htmlspecialchars($email); ?>"
                    required
                    <?php echo empty($error) ? "autofocus" : ""; ?>
                >

            </div>


            <div class="form-group">

                <label for="password">
                    Password
                </label>

                <div class="password-field">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                        <?php echo !empty($error) ? "autofocus" : ""; ?>
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        id="togglePassword"
                        aria-label="Show password"
                        aria-pressed="false"
                    >
                        Show
                    </button>

                </div>

            </div>


            <button type="submit">
                Log in
            </button>

        </form>


        <!-- Register Link -->
        <p class="register-link">

            Don't have an account?

            <a href="register.php">
                Register here
            </a>

        </p>


        <!-- Back to Home -->
        <a href="../index.php" class="back-link">
            Back to home
        </a>

    </div>

    <!-- Show / Hide Password Script -->
    <script>
        const passwordInput = document.getElementById("password");
        const togglePassword = document.getElementById("togglePassword");

        togglePassword.addEventListener("click", function () {

            const isPassword = passwordInput.type === "password";

            passwordInput.type = isPassword ? "text" : "password";

            togglePassword.textContent = isPassword ? "Hide" : "Show";

            togglePassword.setAttribute(
                "aria-label",
                isPassword ? "Hide password" : "Show password"
            );

            togglePassword.setAttribute(
                "aria-pressed",
                isPassword ? "true" : "false"
            );

        });
    </script>

</body>
</html>