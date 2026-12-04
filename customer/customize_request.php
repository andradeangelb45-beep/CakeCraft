<?php
session_start();
require_once "../database.php";

if (!isset($_SESSION["customer_id"])) {
    header("Location: login.php");
    exit();
}

$message = "";
$is_success = false;
$customer_id = (int) $_SESSION["customer_id"];

// Cake options
$bento_sizes = ["4 inches", "5 inches"];
$cupcake_sizes = ["6 Pieces", "12 Pieces", "24 Pieces"];

$allowed_flavors = [
    "Vanilla",
    "Chocolate",
    "Red Velvet",
    "Strawberry",
    "Ube",
    "Mocha",
    "Other"
];

$allowed_delivery_methods = ["Pickup", "Delivery"];
$allowed_payment_methods = ["Cash", "GCash"];

// Old form values
$old_type = "";
$old_base_size = "";
$old_regular_size = "";
$old_layers = "";
$old_size = "";

$old_flavor = "";
$old_flavor_choice = "";
$old_custom_flavor = "";

$old_color = "";
$old_quantity = "1";
$old_date = "";
$old_delivery_method = "Delivery";
$old_address = "";
$old_payment_method = "Cash";
$old_instructions = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get submitted values
    $old_type = trim($_POST["cake_type"] ?? "");
    $old_base_size = trim($_POST["base_size"] ?? "");
    $old_regular_size = trim($_POST["regular_size"] ?? "");
    $old_layers = trim($_POST["layers"] ?? "");

    $old_flavor_choice = trim($_POST["flavor"] ?? "");
    $old_custom_flavor = trim($_POST["custom_flavor"] ?? "");

    // Save the actual flavor instead of "Other"
    $old_flavor = ($old_flavor_choice === "Other")
        ? $old_custom_flavor
        : $old_flavor_choice;

    $old_color = trim($_POST["color"] ?? "");
    $old_quantity = trim($_POST["quantity"] ?? "1");
    $old_date = trim($_POST["preferred_date"] ?? "");

    $old_delivery_method = trim($_POST["delivery_method"] ?? "Delivery");
    $old_address = trim($_POST["delivery_address"] ?? "");

    $old_payment_method = trim($_POST["payment_method"] ?? "");
    $old_instructions = trim($_POST["special_instructions"] ?? "");

    // Construct cake size value
    if ($old_type === "regular") {

        // Accept round sizes (12) and rectangular sizes (8x8, 12x10)
        if (
            preg_match(
                '/^(\d+(?:\.\d{1,2})?)(?:\s*[xX×]\s*(\d+(?:\.\d{1,2})?))?$/',
                $old_regular_size,
                $matches
            )
        ) {

            $dimension1 = (float) $matches[1];
            $dimension2 = isset($matches[2])
                ? (float) $matches[2]
                : null;

            if (
                $dimension1 > 0 &&
                $dimension1 <= 100 &&
                (
                    $dimension2 === null ||
                    ($dimension2 > 0 && $dimension2 <= 100)
                ) &&
                filter_var($old_layers, FILTER_VALIDATE_INT) !== false &&
                (int) $old_layers >= 1
            ) {

                $format_dimension = function ($value) {
                    return rtrim(
                        rtrim(
                            number_format((float) $value, 2, '.', ''),
                            '0'
                        ),
                        '.'
                    );
                };

                $size_value = $format_dimension($dimension1);

                if ($dimension2 !== null) {
                    $size_value .= " x " . $format_dimension($dimension2);
                }

                $old_size = $size_value . " inches - " .
                    $old_layers . " " .
                    ((int) $old_layers === 1 ? "Layer" : "Layers");
            }
        }

    } elseif ($old_type === "bento") {

        $old_size = $old_base_size . " - 1 Layer";

    } elseif ($old_type === "cupcakes") {

        $old_size = $old_base_size;
    }

    // Pickup does not require a delivery address
    if ($old_delivery_method === "Pickup") {
        $old_address = "";
    }

    // Validate cake type
    if (!in_array($old_type, ["regular", "bento", "cupcakes"], true)) {

        $message = "Please select a valid cake type.";

    } elseif ($old_type === "regular" && $old_size === "") {

        $message = "Please enter a valid cake size and number of layers (at least 1).";

    } elseif (
        $old_type === "bento" &&
        !in_array($old_base_size, $bento_sizes, true)
    ) {

        $message = "Please select a valid Bento cake size.";

    } elseif (
        $old_type === "cupcakes" &&
        !in_array($old_base_size, $cupcake_sizes, true)
    ) {

        $message = "Please select a valid cupcake quantity.";

    } elseif (!in_array($old_flavor_choice, $allowed_flavors, true)) {

        $message = "Please select a valid cake flavor.";

    } elseif (
        $old_flavor_choice === "Other" &&
        $old_custom_flavor === ""
    ) {

        $message = "Please enter your preferred cake flavor.";

    } elseif (strlen($old_flavor) > 100) {

        $message = "Cake flavor must not exceed 100 characters.";

    } elseif ($old_color === "") {

        $message = "Please enter your preferred cake color.";

    } elseif (
        !filter_var($old_quantity, FILTER_VALIDATE_INT) ||
        (int) $old_quantity < 1 ||
        (int) $old_quantity > 50
    ) {

        $message = "Quantity must be between 1 and 50.";

    } elseif (
        $old_date === "" ||
        $old_date < date("Y-m-d")
    ) {

        $message = "Please choose a valid preferred date (today or a future date).";

    } elseif (
        !in_array($old_delivery_method, $allowed_delivery_methods, true)
    ) {

        $message = "Please select a valid delivery method.";

    } elseif (
        $old_delivery_method === "Delivery" &&
        $old_address === ""
    ) {

        $message = "Please enter your delivery address.";

    } elseif (
        !in_array($old_payment_method, $allowed_payment_methods, true)
    ) {

        $message = "Please select a valid payment method.";

    } elseif (
        !isset($_FILES["design_image"]) ||
        $_FILES["design_image"]["error"] !== UPLOAD_ERR_OK
    ) {

        $message = "Please upload a design inspiration image.";

    } elseif ($_FILES["design_image"]["size"] > 5 * 1024 * 1024) {

        $message = "Image must not exceed 5MB.";

    } else {

        $image_info = getimagesize($_FILES["design_image"]["tmp_name"]);

        $allowed_mimes = [
            "image/jpeg",
            "image/png",
            "image/webp"
        ];

        if (
            $image_info === false ||
            !in_array($image_info["mime"], $allowed_mimes, true)
        ) {

            $message = "Please upload a valid JPG, PNG, or WEBP image.";

        } else {

            $mime_to_extension = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            $extension = $mime_to_extension[$image_info["mime"]];
            $upload_dir = "../assets/images/custom_requests/";

            if (
                !is_dir($upload_dir) &&
                !mkdir($upload_dir, 0755, true)
            ) {

                $message = "Unable to create the upload folder.";

            } else {

                $image_name = "custom_" . bin2hex(random_bytes(16)) . "." . $extension;
                $image_path = $upload_dir . $image_name;

                if (!move_uploaded_file(
                    $_FILES["design_image"]["tmp_name"],
                    $image_path
                )) {

                    $message = "Image upload failed. Please try again.";

                } else {

                    try {

                        // Insert custom cake request including payment method
                        $stmt = $conn->prepare(
                            "INSERT INTO custom_cake_requests
                            (
                                customer_id,
                                design_image,
                                cake_size,
                                flavor,
                                color,
                                quantity,
                                preferred_date,
                                delivery_method,
                                delivery_address,
                                special_instructions,
                                payment_method,
                                request_status
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')"
                        );

                        $quantity = (int) $old_quantity;

                        $stmt->bind_param(
                            "issssisssss",
                            $customer_id,
                            $image_name,
                            $old_size,
                            $old_flavor,
                            $old_color,
                            $quantity,
                            $old_date,
                            $old_delivery_method,
                            $old_address,
                            $old_instructions,
                            $old_payment_method
                        );

                        if (!$stmt->execute()) {
                            throw new Exception("Insert failed");
                        }

                        $stmt->close();

                        $message = "Your custom cake request has been submitted! The admin will review your design and provide a quotation.";

                        $is_success = true;

                        // Reset form
                        $old_type = "";
                        $old_base_size = "";
                        $old_regular_size = "";
                        $old_layers = "";
                        $old_size = "";

                        $old_flavor = "";
                        $old_flavor_choice = "";
                        $old_custom_flavor = "";

                        $old_color = "";
                        $old_date = "";
                        $old_delivery_method = "Delivery";
                        $old_address = "";
                        $old_payment_method = "Cash";
                        $old_instructions = "";
                        $old_quantity = "1";

                    } catch (Throwable $e) {

                        if (
                            isset($image_path) &&
                            file_exists($image_path)
                        ) {
                            unlink($image_path);
                        }

                        $message = "Unable to submit your request right now. Please try again.";
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Custom Cake Request | CakeCraft</title>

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
    --glow-focus: 0 0 0 4px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
    --body: 'DM Sans', system-ui, sans-serif;
    --display: 'Playfair Display', Georgia, serif;
    --shadow: 0 14px 36px rgba(59, 39, 36, 0.08), 0 0 22px rgba(196, 124, 120, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.94);
    --shadow-lift: 0 16px 38px rgba(73, 48, 45, 0.15);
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
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

html {
    scroll-behavior: smooth;
    scroll-padding-top: 90px;
}

body {
    position: relative;
    font-family: var(--body);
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
div.container {
    position: relative;
    z-index: 1;
}

button, input, select, textarea {
    font: inherit;
}

:focus-visible {
    outline: none;
    box-shadow: var(--glow-focus);
    border-radius: 8px;
}

/* FROSTED GLASS NAVIGATION */
header {
    position: sticky;
    top: 0;
    z-index: 50;
    background: linear-gradient(180deg, rgba(255, 253, 251, 0.72) 0%, rgba(255, 245, 240, 0.58) 100%);
    -webkit-backdrop-filter: blur(24px) saturate(165%);
    backdrop-filter: blur(24px) saturate(165%);
    border-bottom: 1px solid rgba(255, 255, 255, 0.88);
    box-shadow: 0 12px 32px rgba(59, 39, 36, 0.08), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.95);
}

.navbar {
    max-width: 1400px;
    min-height: 76px;
    margin: 0 auto;
    padding: 14px max(6%, calc((100vw - 1180px) / 2));
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 24px;
    background: transparent;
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

.brand {
    display: inline-block;
    color: var(--ink-deep);
    font-family: var(--display);
    font-size: 28px;
    font-weight: 800;
    letter-spacing: -0.015em;
    line-height: 1.2;
}

.brand span.brand-craft {
    color: var(--craft-color);
}

header nav {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px 28px;
}

header nav a {
    position: relative;
    color: var(--ink);
    text-decoration: none;
    font-size: 15px;
    font-weight: 500;
    padding: 6px 2px;
    transition: color .2s var(--ease);
}

header nav a::after {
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

header nav a:hover,
header nav a.active {
    color: var(--rose-deep);
    font-weight: 600;
}

header nav a:hover::after,
header nav a.active::after {
    transform: scaleX(1);
}

header nav a.logout {
    padding: 10px 22px;
    color: #fff;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.54);
    border-radius: 999px;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 6px 16px rgba(166, 90, 86, 0.2), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
    transition: all .22s var(--ease);
}

header nav a.logout::after {
    display: none;
}

header nav a.logout:hover {
    color: #fff;
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
    border-color: rgba(255, 255, 255, 0.78);
    box-shadow: var(--glow-btn);
    transform: translateY(-1px);
}

/* PAGE CONTENT */
.container {
    width: 100%;
    max-width: 850px;
    margin: 0 auto;
    padding: 42px 24px 76px;
}

.back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    padding: 7px 15px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.58);
    backdrop-filter: blur(12px) saturate(145%);
    -webkit-backdrop-filter: blur(12px) saturate(145%);
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    color: var(--rose-deep);
    text-decoration: none;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.96);
    transition: all .22s var(--ease);
}

.back:hover {
    color: var(--rose-darker);
    background: rgba(250, 224, 213, 0.78);
    border-color: rgba(255, 255, 255, 1);
    outline-color: var(--rose);
    box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
    transform: translateX(-2px);
}

h1, h2, h3, h4 {
    color: var(--ink-deep);
}

h1 {
    font-family: var(--display);
    font-size: clamp(2rem, 4vw, 2.6rem);
    font-weight: 700;
    line-height: 1.2;
    letter-spacing: -0.015em;
    margin-bottom: 8px;
}

.subtitle {
    color: var(--ink-soft);
    font-size: 16px;
    line-height: 1.7;
    margin-bottom: 26px;
}

/* Glass Notice & Messages */
.notice {
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.68), rgba(250, 224, 213, 0.62));
    backdrop-filter: blur(14px) saturate(145%);
    -webkit-backdrop-filter: blur(14px) saturate(145%);
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.2);
    outline-offset: -1px;
    border-left: 4px solid var(--rose-deep);
    border-radius: 16px;
    padding: 16px 18px;
    margin-bottom: 22px;
    font-size: 14px;
    line-height: 1.7;
    color: var(--ink-soft);
    box-shadow: var(--shadow);
}

.notice strong {
    color: var(--ink-deep);
}

.message {
    padding: 14px 17px;
    margin-bottom: 20px;
    border: 1px solid rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(16px) saturate(145%);
    -webkit-backdrop-filter: blur(16px) saturate(145%);
    border-radius: 14px;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.6;
    box-shadow: var(--shadow);
}

.message.success {
    background: linear-gradient(135deg, rgba(242, 249, 242, 0.88), rgba(237, 245, 237, 0.78));
    outline: 1px solid rgba(47, 97, 62, 0.22);
    outline-offset: -1px;
    color: #2f613e;
    border-left: 4px solid #2f613e;
}

.message.error {
    background: linear-gradient(135deg, rgba(252, 240, 238, 0.88), rgba(249, 233, 231, 0.78));
    outline: 1px solid rgba(150, 63, 59, 0.24);
    outline-offset: -1px;
    color: #963f3b;
    border-left: 4px solid #963f3b;
}

/* LAYERED GLASS FORM CARD */
.form-card {
    background:
        radial-gradient(circle at 92% 12%, rgba(250, 224, 213, 0.72), transparent 48%),
        linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 56%, var(--glass-blush) 100%);
    backdrop-filter: blur(22px) saturate(155%);
    -webkit-backdrop-filter: blur(22px) saturate(155%);
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    border-radius: 24px;
    padding: 32px;
    box-shadow: var(--shadow);
    animation: ccPanelRise .55s var(--ease) both;
    transition: border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
}

.form-card:hover {
    background:
        radial-gradient(circle at 92% 12%, rgba(250, 224, 213, 0.86), transparent 52%),
        linear-gradient(160deg, rgba(255, 255, 255, 0.86) 0%, var(--glass-bg-mid) 56%, rgba(250, 224, 213, 0.66) 100%);
    border-color: rgba(255, 255, 255, 1);
    box-shadow: var(--glow-card);
}

.field {
    margin-bottom: 22px;
}

.field:last-child {
    margin-bottom: 0;
}

label {
    display: block;
    color: var(--ink-deep);
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 8px;
}

/* Frosted Glass Inputs */
input, select, textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid rgba(255, 255, 255, 0.92);
    outline: 1px solid rgba(196, 124, 120, 0.28);
    outline-offset: -1px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.62);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: var(--ink);
    font-family: var(--body);
    font-size: 15px;
    line-height: 1.5;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95), 0 3px 10px rgba(59, 39, 36, 0.03);
    transition: border-color .22s ease, outline-color .22s ease, box-shadow .22s ease, background-color .22s ease;
}

input:hover, select:hover, textarea:hover {
    border-color: rgba(255, 255, 255, 1);
    outline-color: var(--rose);
    background: rgba(255, 255, 255, 0.74);
}

input:focus, select:focus, textarea:focus {
    outline: none;
    background: rgba(255, 255, 255, 0.88);
    border-color: rgba(255, 255, 255, 1);
    box-shadow: var(--glow-focus);
}

input::placeholder, textarea::placeholder {
    color: var(--ink-soft);
    opacity: 0.72;
}

input[type="file"] {
    background: rgba(255, 255, 255, 0.58);
    padding: 10px 12px;
    cursor: pointer;
}

input[type="file"]::file-selector-button {
    margin-right: 12px;
    padding: 8px 14px;
    border: 1px solid rgba(255, 255, 255, 0.5);
    border-radius: 999px;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    color: #fff;
    font-family: var(--body);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 3px 10px rgba(166, 90, 86, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.45);
    transition: all .2s var(--ease);
}

input[type="file"]::file-selector-button:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
    box-shadow: 0 6px 16px rgba(166, 90, 86, 0.26);
}

textarea {
    min-height: 115px;
    resize: vertical;
}

.hint {
    font-size: 13px;
    line-height: 1.6;
    color: var(--ink-soft);
    margin-top: 6px;
}

.grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}

/* GLASS DELIVERY AND PAYMENT OPTIONS */
.delivery-options {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}

.delivery-option {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 16px;
    background: rgba(255, 255, 255, 0.56);
    backdrop-filter: blur(12px) saturate(145%);
    -webkit-backdrop-filter: blur(12px) saturate(145%);
    border: 1px solid rgba(255, 255, 255, 0.88);
    outline: 1px solid rgba(196, 124, 120, 0.22);
    outline-offset: -1px;
    border-radius: 16px;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.95);
    transition: border-color .22s ease, background .22s ease, box-shadow .22s ease, transform .22s ease;
}

.delivery-option:hover {
    border-color: rgba(255, 255, 255, 1);
    outline-color: var(--rose);
    background: rgba(255, 255, 255, 0.72);
    transform: translateY(-1px);
}

.delivery-option:has(input:checked) {
    border-color: rgba(255, 255, 255, 1);
    outline: 1.5px solid var(--rose-deep);
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.76), rgba(250, 224, 213, 0.72));
    box-shadow: 0 8px 20px rgba(196, 124, 120, 0.2), inset 0 1.5px 0 rgba(255, 255, 255, 1);
}

.delivery-option input {
    width: 18px;
    height: 18px;
    margin-top: 3px;
    accent-color: var(--rose-deep);
    flex-shrink: 0;
    cursor: pointer;
    box-shadow: none;
    outline: none;
    border: none;
    backdrop-filter: none;
    -webkit-backdrop-filter: none;
}

.delivery-option strong {
    display: block;
    color: var(--ink-deep);
    font-size: 15px;
    font-weight: 700;
}

.delivery-option span {
    display: block;
    color: var(--ink-soft);
    font-size: 13px;
    line-height: 1.55;
    margin-top: 3px;
}

#delivery_address_field {
    margin-top: 18px;
}

.payment-notice {
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.64), rgba(250, 224, 213, 0.56));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.2);
    outline-offset: -1px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    border-radius: 14px;
    padding: 14px 16px;
    margin-top: 13px;
    color: var(--ink-soft);
    font-size: 13px;
    line-height: 1.65;
}

.payment-notice strong {
    color: var(--ink-deep);
}

/* GLASS SUBMIT BUTTON */
.primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    margin-top: 5px;
    padding: 15px 24px;
    border: 1px solid rgba(255, 255, 255, 0.54);
    border-radius: 999px;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: #fff;
    font-family: var(--body);
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 8px 20px rgba(166, 90, 86, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
    transition: all .24s var(--ease);
}

.primary:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-darker));
    border-color: rgba(255, 255, 255, 0.78);
    transform: translateY(-2px);
    box-shadow: var(--glow-btn);
}

/* RESPONSIVE */
@media (max-width: 768px) {
    .navbar {
        flex-direction: column;
        justify-content: center;
        gap: 13px;
        padding: 14px 6%;
    }

    header nav {
        justify-content: center;
        gap: 8px 20px;
    }

    header nav a {
        font-size: 14px;
    }

    .container {
        padding: 34px 20px 60px;
    }

    .form-card {
        padding: 26px 22px;
    }
}

@media (max-width: 600px) {
    .grid,
    .delivery-options {
        grid-template-columns: 1fr;
    }

    .container {
        padding: 28px 16px 52px;
    }

    .form-card {
        padding: 22px 18px;
        border-radius: 18px;
    }

    h1 {
        font-size: 30px;
    }

    .subtitle {
        font-size: 15px;
    }

    .delivery-option {
        padding: 14px;
    }
}

@media (prefers-reduced-motion: reduce) {
    html {
        scroll-behavior: auto;
    }

    *, *::before, *::after {
        animation: none !important;
        transition-duration: 0.01ms !important;
    }
}
</style>
</head>

<body>

<header>
    <div class="navbar">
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
            <span class="brand">Cake<span class="brand-craft">Craft</span></span>
        </a>

        <nav aria-label="Main navigation">
            <a href="dashboard.php">Home</a>
            <a href="cakes.php">Browse Cakes</a>
            <a href="my_orders.php">My Orders</a>
            <a href="logout.php" class="logout">Logout</a>
        </nav>
    </div>
</header>

<div class="container">

    <a class="back" href="dashboard.php">&larr; Back to Dashboard</a>

    <h1>Customize your cake</h1>

    <p class="subtitle">
        Tell us what you have in mind. Our admin will review your request and provide a quotation.
    </p>

    <div class="notice">
        <strong>Price notice:</strong>
        No price is shown when you submit your request. The admin will provide a quotation after reviewing your design.
        Your delivery fee, if applicable, will also be determined by the admin after approval.
    </div>

    <?php if ($message !== ""): ?>
        <div
            class="message <?php echo $is_success ? "success" : "error"; ?>"
            role="<?php echo $is_success ? "status" : "alert"; ?>"
        >
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="form-card">

        <form method="POST" enctype="multipart/form-data">

            <!-- Cake Design Image -->
            <div class="field">
                <label for="design_image">Cake design inspiration *</label>

                <input
                    type="file"
                    id="design_image"
                    name="design_image"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    required
                >

                <p class="hint">
                    Upload a photo of the cake design you want (JPG, PNG, or WEBP; max 5MB).
                </p>
            </div>

            <!-- Cake Type -->
            <div class="field">
                <label for="cake_type">Cake type *</label>

                <select id="cake_type" name="cake_type" required>
                    <option value="">Select cake type</option>
                    <option value="regular" <?php echo $old_type === "regular" ? "selected" : ""; ?>>Regular Cake</option>
                    <option value="bento" <?php echo $old_type === "bento" ? "selected" : ""; ?>>Bento Cake</option>
                    <option value="cupcakes" <?php echo $old_type === "cupcakes" ? "selected" : ""; ?>>Cupcakes</option>
                </select>
            </div>

            <!-- Size and Layers -->
            <div class="grid">

                <div class="field">
                    <label for="base_size">Size *</label>

                    <!-- Custom size for Regular Cake -->
                    <input
                        type="text"
                        id="regular_size"
                        name="regular_size"
                        inputmode="decimal"
                        placeholder="e.g. 12 or 8x8"
                        value="<?php echo htmlspecialchars($old_regular_size); ?>"
                        style="display:none;"
                        disabled
                    >

                    <p class="hint" id="regular_size_hint" style="display:none;">
                        Enter a round size (e.g. 12) or rectangular size (e.g. 8x8).
                    </p>

                    <!-- Preset sizes for Bento Cake and Cupcakes -->
                    <select
                        id="base_size"
                        name="base_size"
                        required
                        disabled
                    >
                        <option value="">Select size</option>
                    </select>
                </div>

                <div class="field" id="layers_field">
                    <label for="layers">Number of Layers *</label>

                    <input
                        type="number"
                        id="layers"
                        name="layers"
                        min="1"
                        step="1"
                        placeholder="Enter number of layers"
                        value="<?php echo htmlspecialchars($old_layers); ?>"
                        style="display:none;"
                        disabled
                    >
                </div>

            </div>

            <!-- Flavor -->
            <div class="field">
                <label for="flavor">Flavor *</label>

                <select id="flavor" name="flavor" required>
                    <option value="">Select flavor</option>

                    <?php foreach ($allowed_flavors as $flavor): ?>
                        <option
                            value="<?php echo htmlspecialchars($flavor); ?>"
                            <?php echo $old_flavor_choice === $flavor ? "selected" : ""; ?>
                        >
                            <?php echo htmlspecialchars($flavor); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- Custom Flavor -->
                <div
                    id="custom_flavor_field"
                    style="<?php echo $old_flavor_choice === 'Other' ? '' : 'display:none;'; ?> margin-top: 14px;"
                >
                    <label for="custom_flavor">Enter your preferred flavor *</label>

                    <input
                        type="text"
                        id="custom_flavor"
                        name="custom_flavor"
                        maxlength="100"
                        placeholder="e.g. Cookies and Cream, Mango, Caramel"
                        value="<?php echo htmlspecialchars($old_custom_flavor); ?>"
                        <?php echo $old_flavor_choice === "Other" ? "required" : "disabled"; ?>
                    >

                    <p class="hint">
                        Please specify the flavor you want.
                    </p>
                </div>
            </div>

            <!-- Color and Quantity -->
            <div class="grid">
                <div class="field">
                    <label for="color">Preferred color *</label>
                    <input
                        type="text"
                        id="color"
                        name="color"
                        placeholder="e.g. pastel pink and white"
                        value="<?php echo htmlspecialchars($old_color); ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="quantity">Quantity *</label>
                    <input
                        type="number"
                        id="quantity"
                        name="quantity"
                        min="1"
                        max="50"
                        value="<?php echo htmlspecialchars($old_quantity); ?>"
                        required
                    >
                </div>
            </div>

            <!-- Preferred Date -->
            <div class="field">
                <label for="preferred_date">Preferred date *</label>
                <input
                    type="date"
                    id="preferred_date"
                    name="preferred_date"
                    min="<?php echo date("Y-m-d"); ?>"
                    value="<?php echo htmlspecialchars($old_date); ?>"
                    required
                >
            </div>

            <!-- Pickup or Delivery -->
            <div class="field">
                <label>How would you like to receive your cake? *</label>

                <div class="delivery-options">
                    <label class="delivery-option">
                        <input
                            type="radio"
                            name="delivery_method"
                            value="Pickup"
                            <?php echo $old_delivery_method === "Pickup" ? "checked" : ""; ?>
                            required
                        >
                        <div>
                            <strong>Pick-up</strong>
                            <span>Pick up your cake at the shop. No delivery fee.</span>
                        </div>
                    </label>

                    <label class="delivery-option">
                        <input
                            type="radio"
                            name="delivery_method"
                            value="Delivery"
                            <?php echo $old_delivery_method === "Delivery" ? "checked" : ""; ?>
                            required
                        >
                        <div>
                            <strong>Delivery</strong>
                            <span>Admin will determine the delivery fee after reviewing your request.</span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Delivery Address -->
            <div
                class="field"
                id="delivery_address_field"
                <?php echo $old_delivery_method !== "Delivery" ? 'style="display:none;"' : ""; ?>
            >
                <label for="delivery_address">Delivery address *</label>
                <textarea
                    id="delivery_address"
                    name="delivery_address"
                    placeholder="Enter your complete delivery address"
                    <?php echo $old_delivery_method === "Delivery" ? "required" : ""; ?>
                ><?php echo htmlspecialchars($old_address); ?></textarea>

                <p class="hint">
                    Please provide your complete address. The delivery fee will be added after Admin approves your request.
                </p>
            </div>

            <!-- Payment Method -->
            <div class="field">
                <label>Payment method *</label>

                <div class="delivery-options">
                    <label class="delivery-option">
                        <input
                            type="radio"
                            name="payment_method"
                            value="Cash"
                            <?php echo $old_payment_method === "Cash" ? "checked" : ""; ?>
                            required
                        >
                        <div>
                            <strong>Cash</strong>
                            <span>Pay in cash upon pick-up or delivery.</span>
                        </div>
                    </label>

                    <label class="delivery-option">
                        <input
                            type="radio"
                            name="payment_method"
                            value="GCash"
                            <?php echo $old_payment_method === "GCash" ? "checked" : ""; ?>
                            required
                        >
                        <div>
                            <strong>GCash</strong>
                            <span>Pay through GCash after your request is approved.</span>
                        </div>
                    </label>
                </div>

                <div class="payment-notice">
                    <strong>Payment reminder:</strong>
                    Your custom cake request will first be reviewed by the admin.
                    If you choose GCash, payment instructions will be provided after your request is approved and the final quotation is set.
                </div>
            </div>

            <!-- Additional Instructions -->
            <div class="field">
                <label for="special_instructions">Additional instructions</label>
                <textarea
                    id="special_instructions"
                    name="special_instructions"
                    placeholder="Cake message, details, decorations, or other requests..."
                ><?php echo htmlspecialchars($old_instructions); ?></textarea>
            </div>

            <button type="submit" class="primary">
                Submit Custom Cake Request
            </button>

        </form>
    </div>
</div>

<script>
// Available preset sizes
const sizeOptions = {
    bento: ["4 inches", "5 inches"],
    cupcakes: ["6 Pieces", "12 Pieces", "24 Pieces"]
};

const cakeTypeSelect = document.getElementById("cake_type");

const sizeSelect = document.getElementById("base_size");
const regularSizeInput = document.getElementById("regular_size");
const regularSizeHint = document.getElementById("regular_size_hint");

const layersInput = document.getElementById("layers");
const layersField = document.getElementById("layers_field");

// Flavor fields
const flavorSelect = document.getElementById("flavor");
const customFlavorField = document.getElementById("custom_flavor_field");
const customFlavorInput = document.getElementById("custom_flavor");

const previousType = <?php echo json_encode($old_type); ?>;
const previousSize = <?php echo json_encode($old_base_size); ?>;
const previousRegularSize = <?php echo json_encode($old_regular_size); ?>;
const previousLayers = <?php echo json_encode($old_layers); ?>;

// Delivery fields
const deliveryRadios = document.querySelectorAll(
    'input[name="delivery_method"]'
);

const deliveryAddressField = document.getElementById(
    "delivery_address_field"
);

const deliveryAddressInput = document.getElementById(
    "delivery_address"
);

// Toggle address field based on selected delivery method
function updateDeliveryFields() {

    const selectedMethod = document.querySelector(
        'input[name="delivery_method"]:checked'
    );

    if (selectedMethod && selectedMethod.value === "Delivery") {

        deliveryAddressField.style.display = "";
        deliveryAddressInput.required = true;

    } else {

        deliveryAddressField.style.display = "none";
        deliveryAddressInput.required = false;
        deliveryAddressInput.value = "";
    }
}

deliveryRadios.forEach(radio => {
    radio.addEventListener("change", updateDeliveryFields);
});

// Initialize delivery fields
updateDeliveryFields();


// Show custom flavor input when Other is selected
function updateCustomFlavor() {

    if (flavorSelect.value === "Other") {

        customFlavorField.style.display = "";
        customFlavorInput.disabled = false;
        customFlavorInput.required = true;

    } else {

        customFlavorField.style.display = "none";
        customFlavorInput.disabled = true;
        customFlavorInput.required = false;
        customFlavorInput.value = "";
    }
}

flavorSelect.addEventListener("change", updateCustomFlavor);

// Initialize custom flavor field
updateCustomFlavor();


// Update size and layer fields based on cake type
function updateSizes(selectedSize = "") {

    const cakeType = cakeTypeSelect.value;

    // Reset preset size options
    sizeSelect.innerHTML = '<option value="">Select size</option>';

    // No cake type selected
    if (!cakeType) {

        sizeSelect.style.display = "";
        sizeSelect.disabled = true;
        sizeSelect.required = true;

        regularSizeInput.style.display = "none";
        regularSizeInput.disabled = true;
        regularSizeInput.required = false;

        regularSizeHint.style.display = "none";

        layersField.style.display = "none";
        layersInput.style.display = "none";
        layersInput.disabled = true;
        layersInput.required = false;

        return;
    }

    // REGULAR CAKE
    if (cakeType === "regular") {

        sizeSelect.style.display = "none";
        sizeSelect.disabled = true;
        sizeSelect.required = false;

        regularSizeInput.style.display = "";
        regularSizeInput.disabled = false;
        regularSizeInput.required = true;

        regularSizeHint.style.display = "";

        layersField.style.display = "";
        layersInput.style.display = "";
        layersInput.disabled = false;
        layersInput.required = true;

        return;
    }

    // BENTO CAKE AND CUPCAKES
    regularSizeInput.style.display = "none";
    regularSizeInput.disabled = true;
    regularSizeInput.required = false;
    regularSizeInput.value = "";

    regularSizeHint.style.display = "none";

    layersField.style.display = "none";
    layersInput.style.display = "none";
    layersInput.disabled = true;
    layersInput.required = false;
    layersInput.value = "";

    // Show preset size dropdown
    sizeSelect.style.display = "";
    sizeSelect.disabled = false;
    sizeSelect.required = true;

    if (sizeOptions[cakeType]) {

        sizeOptions[cakeType].forEach(size => {

            const option = document.createElement("option");

            option.value = size;
            option.textContent = size;

            if (size === selectedSize) {
                option.selected = true;
            }

            sizeSelect.appendChild(option);
        });
    }
}


// When cake type changes
cakeTypeSelect.addEventListener("change", function () {

    updateSizes();

    regularSizeInput.value = "";
    layersInput.value = "";
    sizeSelect.value = "";
});


// Restore previous values after validation error
if (previousType) {

    cakeTypeSelect.value = previousType;

    updateSizes(previousSize);

    if (previousType === "regular") {

        regularSizeInput.value = previousRegularSize;
        layersInput.value = previousLayers;
    }

} else {

    updateSizes();
}
</script>

</body>
</html>