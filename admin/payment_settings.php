<?php
session_start();
require_once "../database.php";

// ==========================================
// CHECK ADMIN LOGIN
// ==========================================

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

// ==========================================
// CSRF TOKEN
// ==========================================

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// ==========================================
// GET CURRENT GCASH QR
// ==========================================

$stmt = $conn->prepare("
    SELECT gcash_qr_image
    FROM payment_settings
    WHERE id = 1
    LIMIT 1
");

$stmt->execute();
$result = $stmt->get_result();
$settings = $result->fetch_assoc();
$stmt->close();

$current_qr = $settings["gcash_qr_image"] ?? null;

// ==========================================
// HANDLE QR UPLOAD
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $submitted_token)) {

        $error = "Invalid request. Please refresh the page and try again.";

    } elseif (
        !isset($_FILES["gcash_qr"]) ||
        $_FILES["gcash_qr"]["error"] !== UPLOAD_ERR_OK
    ) {

        $error = "Please select a GCash QR image to upload.";

    } else {

        $file = $_FILES["gcash_qr"];

        $max_size = 5 * 1024 * 1024; // 5 MB

        if ($file["size"] > $max_size) {

            $error = "The image must not exceed 5 MB.";

        } elseif ($file["size"] <= 0) {

            $error = "The uploaded file is empty.";

        } else {

            // ==========================================
            // VALIDATE IMAGE TYPE
            // ==========================================

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime_type = $finfo->file($file["tmp_name"]);

            $allowed_types = [
                "image/jpeg" => "jpg",
                "image/png"  => "png",
                "image/webp" => "webp"
            ];

            if (!isset($allowed_types[$mime_type])) {

                $error = "Only JPG, PNG, and WEBP images are allowed.";

            } elseif (getimagesize($file["tmp_name"]) === false) {

                $error = "The uploaded file is not a valid image.";

            } else {

                // ==========================================
                // UPLOAD DIRECTORY
                // ==========================================

                $upload_directory = "../assets/images/payment/";

                if (
                    !is_dir($upload_directory) &&
                    !mkdir($upload_directory, 0755, true)
                ) {

                    $error = "Unable to create payment image folder.";
                }

                // ==========================================
                // PREVENT DIRECTORY LISTING / PHP EXECUTION
                // ==========================================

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

                if (
                    !$error &&
                    !is_writable($upload_directory)
                ) {

                    $error = "The payment image folder is not writable.";
                }

                // ==========================================
                // SAVE IMAGE
                // ==========================================

                if (!$error) {

                    $extension = $allowed_types[$mime_type];

                    $new_filename =
                        "gcash_qr_" .
                        bin2hex(random_bytes(16)) .
                        "." . $extension;

                    $destination = $upload_directory . $new_filename;

                    $database_path =
                        "assets/images/payment/" .
                        $new_filename;

                    if (
                        !move_uploaded_file(
                            $file["tmp_name"],
                            $destination
                        )
                    ) {

                        $error = "Unable to upload GCash QR image.";

                    } else {

                        // ==========================================
                        // GET OLD IMAGE
                        // ==========================================

                        $old_qr = null;

                        $stmt = $conn->prepare("
                            SELECT gcash_qr_image
                            FROM payment_settings
                            WHERE id = 1
                            LIMIT 1
                        ");

                        $stmt->execute();

                        $old_result = $stmt->get_result();
                        $old_settings = $old_result->fetch_assoc();

                        if ($old_settings) {
                            $old_qr = $old_settings["gcash_qr_image"];
                        }

                        $stmt->close();

                        // ==========================================
                        // SAVE NEW IMAGE PATH TO DATABASE
                        // ==========================================

                        $stmt = $conn->prepare("
                            INSERT INTO payment_settings
                                (id, gcash_qr_image)
                            VALUES
                                (1, ?)
                            ON DUPLICATE KEY UPDATE
                                gcash_qr_image = VALUES(gcash_qr_image)
                        ");

                        $stmt->bind_param("s", $database_path);

                        if ($stmt->execute()) {

                            $stmt->close();

                            // ==========================================
                            // DELETE OLD QR AFTER SUCCESSFUL UPDATE
                            // ==========================================

                            if (
                                !empty($old_qr) &&
                                $old_qr !== $database_path &&
                                strpos(
                                    $old_qr,
                                    "assets/images/payment/"
                                ) === 0
                            ) {

                                $old_filename = basename($old_qr);
                                $old_file = $upload_directory . $old_filename;

                                if (
                                    is_file($old_file) &&
                                    $old_filename !== "."
                                ) {
                                    @unlink($old_file);
                                }
                            }

                            // Refresh current QR
                            $current_qr = $database_path;

                            $success = "GCash QR code uploaded successfully!";

                        } else {

                            $error = "Failed to save GCash QR settings.";

                            $stmt->close();

                            // Remove uploaded file if database update failed
                            if (is_file($destination)) {
                                @unlink($destination);
                            }
                        }
                    }
                }
            }
        }
    }
}

// ==========================================
// REFRESH CURRENT QR AFTER POST
// ==========================================

$stmt = $conn->prepare("
    SELECT gcash_qr_image
    FROM payment_settings
    WHERE id = 1
    LIMIT 1
");

$stmt->execute();
$result = $stmt->get_result();
$settings = $result->fetch_assoc();
$stmt->close();

$current_qr = $settings["gcash_qr_image"] ?? null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>GCash QR Settings | CakeCraft Admin</title>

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
            --shadow: 0 12px 32px rgba(59, 39, 36, 0.07), 0 0 20px rgba(196, 124, 120, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.92);
            --ease: cubic-bezier(.22, .7, .2, 1);
            --body: 'DM Sans', system-ui, sans-serif;
            --display: 'Playfair Display', Georgia, serif;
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

        body {
            position: relative;
            font-family: var(--body);
            font-size: 16px;
            line-height: 1.6;
            background:
                radial-gradient(circle at 10% 12%, rgba(249, 226, 216, 0.88), transparent 40%),
                radial-gradient(circle at 90% 18%, rgba(216, 151, 146, 0.28), transparent 44%),
                radial-gradient(circle at 80% 62%, rgba(249, 226, 216, 0.72), transparent 42%),
                radial-gradient(circle at 15% 82%, rgba(236, 212, 203, 0.72), transparent 44%),
                var(--bg);
            color: var(--ink);
            min-height: 100vh;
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

        header,
        .page-heading,
        .container {
            position: relative;
            z-index: 1;
        }

        button,
        input,
        select,
        textarea {
            font: inherit;
        }

        :focus-visible {
            outline: none;
            box-shadow: var(--glow-focus);
            border-radius: 6px;
        }

        /* FROSTED GLASS HEADER */
        header {
            position: sticky;
            top: 0;
            z-index: 20;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding: 14px 6%;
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

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--ink-deep);
            line-height: 1;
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

        .logo {
            font-family: var(--display);
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -.015em;
            color: var(--ink-deep);
        }

        .logo span.brand-craft {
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

        header a.dash-link {
            text-decoration: none;
            color: var(--ink);
            background: rgba(255, 255, 255, 0.56);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            font-family: var(--body);
            font-size: 13px;
            font-weight: 700;
            padding: 8px 17px;
            border: 1.5px solid rgba(255, 255, 255, 0.88);
            outline: 1px solid rgba(196, 124, 120, 0.34);
            outline-offset: -1px;
            border-radius: 999px;
            box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .24s var(--ease);
        }

        header a.dash-link:hover {
            color: var(--rose-darker);
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            box-shadow: 0 6px 18px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateY(-1px);
        }

        /* TRANSLUCENT GLASS PAGE HEADING */
        .page-heading {
            padding: 36px 6%;
            background:
                radial-gradient(circle at 20% 20%, rgba(249, 226, 216, 0.78), transparent 55%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.62) 0%, rgba(247, 238, 234, 0.54) 100%);
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            border-bottom: 1px solid rgba(255, 255, 255, 0.85);
            box-shadow: inset 0 -1px 0 rgba(196, 124, 120, 0.16);
        }

        .page-heading h1 {
            font-family: var(--display);
            font-size: clamp(28px, 4vw, 40px);
            font-weight: 700;
            line-height: 1.2;
            letter-spacing: -.015em;
            color: var(--ink-deep);
        }

        .page-heading p {
            margin-top: 6px;
            color: var(--ink-soft);
            font-size: 16px;
        }

        .container {
            max-width: 900px;
            margin: auto;
            padding: 36px 20px 72px;
        }

        /* LAYERED GLASS CARDS */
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
            padding: 28px;
            margin-bottom: 24px;
            box-shadow: var(--shadow);
            animation: ccPanelRise .55s var(--ease) both;
            transition: transform .28s var(--ease), border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
        }

        .card:hover {
            transform: translateY(-2px);
            background:
                radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.84), transparent 50%),
                linear-gradient(160deg, rgba(255, 255, 255, 0.84) 0%, var(--glass-bg-mid) 58%, rgba(249, 226, 216, 0.64) 100%);
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .card h2 {
            font-family: var(--display);
            font-size: 24px;
            font-weight: 700;
            line-height: 1.25;
            color: var(--ink-deep);
            margin-bottom: 10px;
        }

        .description {
            color: var(--ink-soft);
            font-size: 15px;
            line-height: 1.65;
            margin-bottom: 20px;
        }

        .qr-container {
            width: 100%;
            max-width: 380px;
            min-height: 300px;
            margin: 20px auto;
            padding: 20px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            border-radius: 20px;
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.62), rgba(249, 226, 216, 0.58));
            backdrop-filter: blur(14px) saturate(140%);
            -webkit-backdrop-filter: blur(14px) saturate(140%);
            box-shadow: inset 0 1.5px 0 rgba(255, 255, 255, 0.96), 0 8px 20px rgba(59, 39, 36, 0.06);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: border-color .28s var(--ease), box-shadow .28s var(--ease);
        }

        .qr-container:hover {
            border-color: rgba(255, 255, 255, 0.98);
            box-shadow: var(--glow-card);
        }

        .qr-image {
            width: 100%;
            max-width: 340px;
            max-height: 420px;
            object-fit: contain;
            display: block;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.86);
            padding: 6px;
            border: 1px solid rgba(255, 255, 255, 0.94);
            box-shadow: 0 8px 20px rgba(59, 39, 36, 0.08);
            transition: transform .36s var(--ease);
        }

        .qr-container:hover .qr-image {
            transform: scale(1.02);
        }

        .qr-empty {
            text-align: center;
            color: var(--ink-soft);
            padding: 30px 15px;
        }

        .qr-empty .icon {
            font-size: 62px;
            line-height: 1;
            margin-bottom: 12px;
            color: var(--rose-deep);
        }

        .qr-empty strong {
            display: block;
            color: var(--ink-deep);
            font-size: 17px;
            font-weight: 700;
        }

        .qr-empty p {
            font-size: 14px;
            margin-top: 6px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-family: var(--body);
            font-size: 14px;
            font-weight: 600;
            color: var(--ink-deep);
        }

        .form-group input[type="file"] {
            width: 100%;
            padding: 13px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            outline: 1px dashed rgba(196, 124, 120, 0.55);
            outline-offset: -4px;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.64);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.94);
            color: var(--ink);
            font-family: var(--body);
            font-size: 14px;
            transition: all .22s var(--ease);
        }

        .form-group input[type="file"]:hover {
            outline-color: var(--rose);
            background: rgba(255, 255, 255, 0.8);
        }

        .form-group input[type="file"]::file-selector-button {
            border: 1px solid rgba(255, 255, 255, 0.48);
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            color: #fff;
            padding: 8px 14px;
            margin-right: 12px;
            border-radius: 9px;
            font-family: var(--body);
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 10px rgba(166, 90, 86, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.45);
            transition: all .2s var(--ease);
        }

        .form-group input[type="file"]::file-selector-button:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
        }

        .form-group input:focus {
            outline: none;
            border-color: var(--rose);
            box-shadow: var(--glow-focus);
        }

        .hint {
            color: var(--ink-soft);
            font-size: 13px;
            line-height: 1.5;
            margin-top: 8px;
        }

        .preview {
            display: none;
            width: 100%;
            max-width: 340px;
            max-height: 400px;
            object-fit: contain;
            margin-top: 16px;
            padding: 6px;
            border-radius: 14px;
            border: 1px solid rgba(255, 255, 255, 0.94);
            outline: 1px solid rgba(196, 124, 120, 0.24);
            outline-offset: -1px;
            background: rgba(255, 255, 255, 0.86);
            box-shadow: 0 10px 24px rgba(59, 39, 36, 0.08), 0 0 18px rgba(196, 124, 120, 0.16);
        }

        .btn {
            display: inline-block;
            width: 100%;
            border: 1px solid rgba(255, 255, 255, 0.54);
            border-radius: 999px;
            padding: 14px 24px;
            background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            color: #fff;
            font-family: var(--body);
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            box-shadow: 0 8px 20px rgba(166, 90, 86, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
            transition: all .24s var(--ease);
        }

        .btn:hover {
            background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
            border-color: rgba(255, 255, 255, 0.78);
            box-shadow: var(--glow-btn);
            transform: translateY(-1.5px);
        }

        /* GLASS ALERTS */
        .alert {
            padding: 15px 18px;
            border: 1px solid rgba(255, 255, 255, 0.9);
            border-radius: 16px;
            backdrop-filter: blur(16px) saturate(145%);
            -webkit-backdrop-filter: blur(16px) saturate(145%);
            margin-bottom: 22px;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.6;
            box-shadow: var(--shadow);
            animation: ccPanelRise .4s var(--ease) both;
        }

        .alert.error {
            background: linear-gradient(135deg, rgba(252, 240, 238, 0.86), rgba(248, 226, 223, 0.78));
            outline: 1px solid rgba(150, 63, 59, 0.26);
            outline-offset: -1px;
            border-left: 4px solid #963f3b;
            color: #963f3b;
        }

        .alert.success {
            background: linear-gradient(135deg, rgba(242, 249, 243, 0.86), rgba(230, 243, 232, 0.78));
            outline: 1px solid rgba(66, 108, 78, 0.24);
            outline-offset: -1px;
            border-left: 4px solid #426c4e;
            color: #35583f;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            color: var(--rose-deep);
            background: rgba(255, 255, 255, 0.58);
            backdrop-filter: blur(12px) saturate(140%);
            -webkit-backdrop-filter: blur(12px) saturate(140%);
            border: 1px solid var(--glass-border);
            outline: 1px solid var(--glass-edge);
            outline-offset: -1px;
            padding: 8px 16px;
            border-radius: 999px;
            font-family: var(--body);
            font-size: 14px;
            font-weight: 600;
            margin-top: 8px;
            box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
            transition: all .22s var(--ease);
        }

        .back-btn:hover {
            color: var(--rose-darker);
            background: rgba(249, 226, 216, 0.78);
            border-color: rgba(255, 255, 255, 0.98);
            outline-color: var(--rose);
            box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
            transform: translateX(-2px);
        }

        @media (max-width: 600px) {
            header {
                padding: 14px 5%;
                gap: 12px;
                flex-wrap: wrap;
            }

            .logo {
                font-size: 26px;
            }

            .container {
                padding: 25px 15px 50px;
            }

            .card {
                padding: 20px;
            }

            .qr-container {
                min-height: 250px;
            }

            .page-heading {
                padding: 30px 5%;
            }
        }

        @media (prefers-reduced-motion: reduce) {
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

<header>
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
            <span class="logo">Cake<span class="brand-craft">Craft</span></span>
        </a>
        <span class="admin-badge">ADMIN</span>
    </div>
    <a href="dashboard.php" class="dash-link">← Dashboard</a>
</header>

<section class="page-heading">
    <h1>GCash QR Settings</h1>
    <p>Upload and manage the GCash QR code displayed to your customers.</p>
</section>

<div class="container">

    <?php if ($success !== ""): ?>
        <div class="alert success">
            <?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="alert error">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <!-- CURRENT QR CODE -->
    <div class="card">
        <h2>Current GCash QR Code</h2>
        <p class="description">
            This QR code will be displayed on the customer payment page.
        </p>

        <div class="qr-container">
            <?php if (!empty($current_qr)): ?>
                <img
                    src="../<?php echo htmlspecialchars($current_qr); ?>"
                    alt="Current GCash QR Code"
                    class="qr-image">
            <?php else: ?>
                <div class="qr-empty">
                    <div class="icon">▦</div>
                    <strong>No GCash QR uploaded yet</strong>
                    <p>Upload your QR code below to make it visible to customers.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- UPLOAD / REPLACE QR -->
    <div class="card">
        <h2><?php echo !empty($current_qr)
            ? "Replace GCash QR Code"
            : "Upload GCash QR Code"; ?></h2>

        <p class="description">
            Select the image of your GCash QR code.
            Uploading a new image will replace the current QR code.
        </p>

        <form method="POST" enctype="multipart/form-data">
            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

            <div class="form-group">
                <label for="gcash_qr">GCash QR Image</label>

                <input
                    type="file"
                    name="gcash_qr"
                    id="gcash_qr"
                    accept="image/jpeg,image/png,image/webp"
                    required>

                <p class="hint">
                    JPG, PNG, or WEBP only. Maximum file size: 5 MB.
                </p>

                <img
                    id="image_preview"
                    class="preview"
                    alt="Selected GCash QR preview">
            </div>

            <button type="submit" class="btn">
                <?php echo !empty($current_qr)
                    ? "Update GCash QR Code"
                    : "Upload GCash QR Code"; ?>
            </button>
        </form>
    </div>

    <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>

</div>

<script>
// ==========================================
// IMAGE PREVIEW
// ==========================================

const fileInput = document.getElementById("gcash_qr");
const preview = document.getElementById("image_preview");
let previewUrl = null;

if (fileInput && preview) {
    fileInput.addEventListener("change", function () {
        const file = this.files[0];

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        if (!file) {
            preview.style.display = "none";
            preview.removeAttribute("src");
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
            preview.removeAttribute("src");
            return;
        }

        if (file.size > 5 * 1024 * 1024) {
            alert("The image must not exceed 5 MB.");
            this.value = "";
            preview.style.display = "none";
            preview.removeAttribute("src");
            return;
        }

        previewUrl = URL.createObjectURL(file);
        preview.src = previewUrl;
        preview.style.display = "block";
    });
}
</script>

</body>
</html>