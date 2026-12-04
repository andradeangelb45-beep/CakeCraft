<?php
session_start();
require_once "../database.php";

$error = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"]);
    $password = $_POST["password"];

    if (empty($email) || empty($password)) {

        $error = "Please enter your email and password.";

    } else {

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

                $_SESSION["admin_id"] = $admin["id"];
                $_SESSION["admin_name"] = $admin["full_name"];
                $_SESSION["admin_email"] = $admin["email"];

                header("Location: dashboard.php");
                exit();

            } else {

                $error = "Incorrect email or password.";

            }

        } else {

            $error = "Incorrect email or password.";

        }

        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Login | CakeCraft</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/brand-system.css">

    <style>
        :root {
            --bg: #fffaf7;
            --bg-soft: #f7eeea;
            --blush-mist: #f9e2d8;
            --rose-blush: #ecd4cb;
            --rose-petal: #d89792;
            --surface: #ffffff;
            --surface-warm: #fff6f2;
            --glass-card: rgba(255, 253, 251, 0.64);
            --glass-card-hover: rgba(255, 255, 255, 0.76);
            --glass-input: rgba(255, 255, 255, 0.58);
            --glass-input-focus: rgba(255, 255, 255, 0.88);
            --glass-border: rgba(255, 255, 255, 0.88);
            --ink: #3b2724;
            --ink-deep: #2a1a17;
            --ink-soft: #6f5d57;
            --rose: #c47c78;
            --rose-deep: #a65a56;
            --rose-darker: #8c4845;
            --craft-color: #a65a56;
            --line: #e6d3cc;
            --line-glow: rgba(196, 124, 120, 0.52);
            --glow-card: 0 22px 48px rgba(59, 39, 36, 0.13), 0 0 28px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.95);
            --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.32), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.5);
            --glow-focus: 0 0 0 4px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
            --error-bg: rgba(253, 236, 234, 0.84);
            --error-ink: #9b1c1c;
            --font-body: 'DM Sans', system-ui, sans-serif;
            --font-display: 'Playfair Display', Georgia, serif;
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
            font-family: var(--font-body);
            line-height: 1.6;
            color: var(--ink);
            background:
                radial-gradient(circle at 14% 16%, rgba(249, 226, 216, 0.82), transparent 44%),
                radial-gradient(circle at 86% 84%, rgba(216, 151, 146, 0.24), transparent 46%),
                radial-gradient(circle at 75% 22%, rgba(236, 212, 203, 0.55), transparent 40%),
                var(--bg);
            -webkit-font-smoothing: antialiased;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 24px;
            overflow-x: hidden;
        }

        /* Soft blush glass orbs behind the card */
        body::before {
            content: "";
            position: fixed;
            top: -18vmin;
            right: -14vmin;
            width: 62vmin;
            height: 62vmin;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(249, 226, 216, 0.88) 0%, rgba(216, 151, 146, 0.25) 65%, transparent 100%);
            z-index: -1;
            pointer-events: none;
        }

        body::after {
            content: "";
            position: fixed;
            bottom: -18vmin;
            left: -12vmin;
            width: 54vmin;
            height: 54vmin;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(216, 151, 146, 0.24) 0%, rgba(249, 226, 216, 0.55) 68%, transparent 100%);
            z-index: -1;
            pointer-events: none;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        .login-container {
            background: linear-gradient(165deg, var(--glass-card-hover) 0%, var(--glass-card) 60%, rgba(249, 226, 216, 0.54) 100%);
            -webkit-backdrop-filter: blur(20px) saturate(145%);
            backdrop-filter: blur(20px) saturate(145%);
            width: 100%;
            max-width: 440px;
            padding: 44px 40px 36px;
            border: 1px solid var(--glass-border);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            border-radius: 22px;
            box-shadow: var(--glow-card);
            animation: ccPanelRise .55s var(--ease) both;
            transition: border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
        }

        .login-container:hover {
            background: linear-gradient(165deg, rgba(255, 255, 255, 0.82) 0%, var(--glass-card-hover) 62%, rgba(249, 226, 216, 0.62) 100%);
            border-color: rgba(255, 255, 255, 0.96);
            box-shadow: 0 24px 54px rgba(59, 39, 36, 0.14), 0 0 34px rgba(196, 124, 120, 0.28), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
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
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.88), rgba(249, 226, 216, 0.72));
            -webkit-backdrop-filter: blur(8px);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.9);
            color: var(--craft-color);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(166, 90, 86, 0.12), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .24s var(--ease);
        }

        .brand-mark:hover .brand-icon {
            border-color: var(--rose);
            box-shadow: 0 0 16px rgba(196, 124, 120, 0.28);
            transform: scale(1.04);
        }

        .brand-icon svg {
            width: 18px;
            height: 18px;
        }

        .logo {
            display: flex;
            justify-content: center;
            font-family: var(--font-display);
            font-size: 30px;
            font-weight: 800;
            letter-spacing: -0.015em;
            margin-bottom: 14px;
            color: var(--ink-deep);
        }

        .logo span.brand-craft {
            color: var(--craft-color);
        }

        .admin-label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            width: fit-content;
            margin: 0 auto 22px;
            padding: 5px 14px;
            border-radius: 999px;
            background: linear-gradient(135deg, rgba(42, 26, 23, 0.88), rgba(140, 72, 69, 0.86));
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.36);
            color: #fff;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.05em;
            box-shadow: 0 6px 16px rgba(59, 39, 36, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.35);
        }

        .admin-label svg {
            width: 13px;
            height: 13px;
        }

        h1 {
            text-align: center;
            font-family: var(--font-display);
            font-size: 28px;
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -0.01em;
            margin-bottom: 8px;
            color: var(--ink-deep);
        }

        .subtitle {
            text-align: center;
            color: var(--ink-soft);
            margin-bottom: 28px;
        }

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
            background: var(--glass-input);
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            border: 1.5px solid rgba(255, 255, 255, 0.82);
            outline: 1px solid rgba(196, 124, 120, 0.22);
            outline-offset: -1px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.85);
            transition: border-color .22s var(--ease), box-shadow .22s var(--ease), background .22s var(--ease);
        }

        input::placeholder {
            color: #a8978f;
        }

        input:hover {
            background: rgba(255, 255, 255, 0.74);
            border-color: rgba(255, 255, 255, 0.96);
            outline-color: var(--rose);
        }

        input:focus {
            outline: none;
            background: var(--glass-input-focus);
            border-color: var(--rose-deep);
            box-shadow: var(--glow-focus);
        }

        /* Password Show / Hide */

        .password-field {
            position: relative;
        }

        .password-field input {
            padding-right: 75px;
        }

        .password-toggle {
            position: absolute;
            top: 50%;
            right: 14px;
            transform: translateY(-50%);

            width: auto;
            margin: 0;
            padding: 5px 3px;

            background: transparent;
            border: none;
            border-radius: 6px;

            color: var(--rose-deep);
            font-family: inherit;
            font-size: 13px;
            font-weight: 600;

            cursor: pointer;
            box-shadow: none;
        }

        .password-toggle:hover {
            background: transparent;
            color: var(--rose-darker);
            box-shadow: none;
            transform: translateY(-50%);
        }

        .password-toggle:active {
            transform: translateY(-50%);
        }

        /* Glass Login Button */

        button {
            width: 100%;
            margin-top: 4px;
            padding: 14px;
            font-family: inherit;
            font-size: 16px;
            font-weight: 700;
            color: #fff;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.9), rgba(166, 90, 86, 0.96));
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.48);
            border-radius: 999px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.45);
            transition: all .24s var(--ease);
        }

        button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.72);
            transform: translateY(-1.5px);
            box-shadow: var(--glow-btn);
        }

        button:active {
            transform: translateY(0);
        }

        .error {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            background: linear-gradient(135deg, rgba(254, 242, 241, 0.9), var(--error-bg));
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            color: var(--error-ink);
            border: 1px solid rgba(243, 199, 194, 0.9);
            border-left: 4px solid var(--error-ink);
            padding: 12px 14px;
            margin-bottom: 22px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            box-shadow: 0 6px 16px rgba(155, 28, 28, 0.08), inset 0 1px 0 rgba(255, 255, 255, 0.75);
        }

        .error svg {
            flex: none;
            width: 18px;
            height: 18px;
            margin-top: 2px;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 26px;
            padding-top: 22px;
            border-top: 1px solid rgba(255, 255, 255, 0.75);
            box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.14);
            color: var(--rose-deep);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: color .2s var(--ease);
        }

        .back-link:hover {
            color: var(--rose-darker);
            text-decoration: underline;
            text-underline-offset: 3px;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 36px 24px 28px;
                border-radius: 18px;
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

    <div class="login-container">

        <div class="logo">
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

        <p class="admin-label">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="5" y="11" width="14" height="9" rx="2"/>
                <path d="M8 11V8a4 4 0 0 1 8 0v3"/>
            </svg>
            ADMINISTRATOR
        </p>

        <h1>Admin sign in</h1>

        <p class="subtitle">Welcome back! Please log in to manage orders.</p>

        <?php if (!empty($error)): ?>
            <div class="error" role="alert">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 7.5v5M12 16h.01"/>
                </svg>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <div class="form-group">

                <label for="email">Email address</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter admin email"
                    autocomplete="username"
                    value="<?php echo htmlspecialchars($email); ?>"
                    required
                    <?php echo empty($error) ? "autofocus" : ""; ?>>

            </div>

            <div class="form-group">

                <label for="password">Password</label>

                <div class="password-field">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter admin password"
                        autocomplete="current-password"
                        required
                        <?php echo !empty($error) ? "autofocus" : ""; ?>>

                    <button
                        type="button"
                        class="password-toggle"
                        id="togglePassword"
                        aria-label="Show password"
                        aria-pressed="false">
                        Show
                    </button>

                </div>

            </div>

            <button type="submit">Log in as admin</button>

        </form>

        <a href="../index.php" class="back-link">
            Back to website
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