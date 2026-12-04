<?php
session_start();
require_once "../database.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: manage_cakes.php");
    exit();
}

$cake_id = (int)$_GET["id"];
$message = "";

$allowed_categories = [
    "Birthday Cake",
    "Wedding Cake",
    "Christening Cake",
    "Cupcakes",
    "Bento Cake",
    "All-Occasion Cakes"
];

$allowed_flavors = [
    "Vanilla",
    "Chocolate",
    "Red Velvet",
    "Strawberry",
    "Ube",
    "Mocha",
    "Other"
];

$bento_options = [
    "4 inches - 1 Layer",
    "5 inches - 1 Layer"
];

$cupcake_options = [
    "6 Pieces",
    "12 Pieces",
    "24 Pieces"
];

function loadCake(mysqli $conn, int $cake_id): ?array {
    $stmt = $conn->prepare("
        SELECT *
        FROM cake_options
        WHERE id = ?
    ");

    $stmt->bind_param("i", $cake_id);
    $stmt->execute();

    $cake = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $cake ?: null;
}

function loadCakeOptions(mysqli $conn, int $cake_id): array {
    $stmt = $conn->prepare("
        SELECT id, size_name, price
        FROM cake_sizes
        WHERE cake_id = ?
        ORDER BY id ASC
    ");

    $stmt->bind_param("i", $cake_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $options = [];

    while ($row = $result->fetch_assoc()) {
        $options[$row["size_name"]] = (float)$row["price"];
    }

    $stmt->close();

    return $options;
}

$cake = loadCake($conn, $cake_id);

if (!$cake) {
    die("Cake not found.");
}

$sizes = loadCakeOptions($conn, $cake_id);

/*
|--------------------------------------------------------------------------
| FLAVOR FORM VALUES
|--------------------------------------------------------------------------
| If the saved flavor is not one of the standard flavors, show "Other"
| and place the saved flavor in the custom flavor field.
*/

$saved_flavor = trim((string)($cake["flavor"] ?? "Vanilla"));

if (in_array($saved_flavor, $allowed_flavors, true)) {
    $selected_flavor = $saved_flavor;
    $custom_flavor = "";
} else {
    $selected_flavor = "Other";
    $custom_flavor = $saved_flavor;
}

$flavor = $saved_flavor;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $cake_name = trim($_POST["cake_name"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $description = trim($_POST["description"] ?? "");

    $selected_flavor = trim($_POST["flavor"] ?? "");
    $custom_flavor = trim($_POST["custom_flavor"] ?? "");

    if ($selected_flavor === "Other") {
        $flavor = $custom_flavor;
    } else {
        $flavor = $selected_flavor;
    }

    $option_names = $_POST["option_name"] ?? [];
    $option_prices = $_POST["option_price"] ?? [];

    $valid_options = [];
    $valid = true;

    if (
        $cake_name === "" ||
        !in_array($category, $allowed_categories, true)
    ) {

        $message = "Please enter a cake name and select a valid category.";
        $valid = false;

    } elseif (
        !in_array($selected_flavor, $allowed_flavors, true) ||
        $flavor === "" ||
        mb_strlen($flavor) > 50
    ) {

        $message = "Please select a valid flavor or enter a custom flavor with no more than 50 characters.";
        $valid = false;

    } elseif (
        !is_array($option_names) ||
        !is_array($option_prices) ||
        count($option_names) === 0 ||
        count($option_names) !== count($option_prices)
    ) {

        $message = "Please select at least one available option and enter its price.";
        $valid = false;

    } else {

        $seen = [];

        foreach ($option_names as $index => $option_name) {

            $option_name = trim((string)$option_name);
            $price = $option_prices[$index] ?? "";

            if ($category === "Cupcakes") {

                $is_allowed_option = in_array(
                    $option_name,
                    $cupcake_options,
                    true
                );

            } elseif ($category === "Bento Cake") {

                $is_allowed_option = in_array(
                    $option_name,
                    $bento_options,
                    true
                );

            } else {

                // Round cake sizes.
                $round_pattern =
                    '/^[1-9][0-9]*(?:\.[0-9]+)? inches - [1-9][0-9]* Layers?$/';

                // Rectangular cake sizes.
                $rectangle_pattern =
                    '/^[1-9][0-9]*(?:\.[0-9]+)? x [1-9][0-9]*(?:\.[0-9]+)? inches - [1-9][0-9]* Layers?$/';

                $is_allowed_option = (
                    preg_match($round_pattern, $option_name) ||
                    preg_match($rectangle_pattern, $option_name)
                );
            }

            if (
                !$is_allowed_option ||
                isset($seen[$option_name]) ||
                !is_numeric($price) ||
                (float)$price <= 0
            ) {

                $valid = false;
                break;
            }

            $seen[$option_name] = true;

            $valid_options[] = [
                "name" => $option_name,
                "price" => (float)$price
            ];
        }

        if (!$valid) {
            $message = "Please select valid options and enter a price greater than zero for every selected option.";
        }
    }

    $image_name = $cake["image"] ?? "";
    $new_image_path = null;

    if (
        $valid &&
        isset($_FILES["image"]) &&
        $_FILES["image"]["error"] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES["image"]["error"] !== UPLOAD_ERR_OK) {

            $message = "Image upload failed. Please try again.";
            $valid = false;

        } else {

            $image_info = getimagesize($_FILES["image"]["tmp_name"]);

            $allowed_mimes = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            if (
                $image_info === false ||
                !isset($allowed_mimes[$image_info["mime"]])
            ) {

                $message = "Only valid JPG, PNG, and WEBP images are allowed.";
                $valid = false;

            } elseif ($_FILES["image"]["size"] > 5 * 1024 * 1024) {

                $message = "Image must not exceed 5MB.";
                $valid = false;

            } else {

                $upload_dir = "../assets/images/";

                if (
                    !is_dir($upload_dir) &&
                    !mkdir($upload_dir, 0755, true)
                ) {

                    $message = "Unable to create the image folder.";
                    $valid = false;

                } else {

                    $extension = $allowed_mimes[$image_info["mime"]];

                    $new_image = "cake_" . uniqid("", true) . "." . $extension;

                    $new_image_path = $upload_dir . $new_image;

                    if (!move_uploaded_file(
                        $_FILES["image"]["tmp_name"],
                        $new_image_path
                    )) {

                        $message = "Unable to save the uploaded image.";
                        $valid = false;
                        $new_image_path = null;

                    } else {

                        $image_name = $new_image;
                    }
                }
            }
        }
    }

    if ($valid) {

        try {

            $conn->begin_transaction();

            $base_price = min(array_column($valid_options, "price"));

            $update = $conn->prepare("
                UPDATE cake_options
                SET cake_name = ?,
                    category = ?,
                    flavor = ?,
                    description = ?,
                    base_price = ?,
                    image = ?
                WHERE id = ?
            ");

            $update->bind_param(
                "ssssdsi",
                $cake_name,
                $category,
                $flavor,
                $description,
                $base_price,
                $image_name,
                $cake_id
            );

            if (!$update->execute()) {
                throw new Exception("Cake update failed.");
            }

            $update->close();

            // Insert or update selected size options.
            foreach ($valid_options as $option) {

                $option_name = $option["name"];
                $price = $option["price"];

                $check = $conn->prepare("
                    SELECT id
                    FROM cake_sizes
                    WHERE cake_id = ?
                    AND size_name = ?
                    LIMIT 1
                ");

                $check->bind_param(
                    "is",
                    $cake_id,
                    $option_name
                );

                $check->execute();

                $existing = $check->get_result()->fetch_assoc();
                $check->close();

                if ($existing) {

                    $option_id = (int)$existing["id"];

                    $update_option = $conn->prepare("
                        UPDATE cake_sizes
                        SET price = ?
                        WHERE id = ?
                        AND cake_id = ?
                    ");

                    $update_option->bind_param(
                        "dii",
                        $price,
                        $option_id,
                        $cake_id
                    );

                    if (!$update_option->execute()) {
                        throw new Exception("Option update failed.");
                    }

                    $update_option->close();

                } else {

                    $insert_option = $conn->prepare("
                        INSERT INTO cake_sizes
                        (cake_id, size_name, price)
                        VALUES (?, ?, ?)
                    ");

                    $insert_option->bind_param(
                        "isd",
                        $cake_id,
                        $option_name,
                        $price
                    );

                    if (!$insert_option->execute()) {
                        throw new Exception("Option insert failed.");
                    }

                    $insert_option->close();
                }
            }

            // Remove unchecked options only if they are not used by orders.
            $selected_names = array_column(
                $valid_options,
                "name"
            );

            $old_options_stmt = $conn->prepare("
                SELECT id, size_name
                FROM cake_sizes
                WHERE cake_id = ?
            ");

            $old_options_stmt->bind_param("i", $cake_id);
            $old_options_stmt->execute();

            $old_options_result = $old_options_stmt->get_result();

            while ($old_option = $old_options_result->fetch_assoc()) {

                if (in_array(
                    $old_option["size_name"],
                    $selected_names,
                    true
                )) {
                    continue;
                }

                $old_option_id = (int)$old_option["id"];

                $order_check = $conn->prepare("
                    SELECT id
                    FROM orders
                    WHERE cake_size_id = ?
                    LIMIT 1
                ");

                $order_check->bind_param(
                    "i",
                    $old_option_id
                );

                $order_check->execute();

                $is_used = (bool)$order_check->get_result()->fetch_assoc();

                $order_check->close();

                if (!$is_used) {

                    $delete_option = $conn->prepare("
                        DELETE FROM cake_sizes
                        WHERE id = ?
                        AND cake_id = ?
                    ");

                    $delete_option->bind_param(
                        "ii",
                        $old_option_id,
                        $cake_id
                    );

                    if (!$delete_option->execute()) {
                        throw new Exception("Unused option cleanup failed.");
                    }

                    $delete_option->close();
                }
            }

            $old_options_stmt->close();

            $conn->commit();

            header("Location: manage_cakes.php?updated=1");
            exit();

        } catch (Throwable $e) {

            $conn->rollback();

            if (
                $new_image_path &&
                file_exists($new_image_path)
            ) {
                unlink($new_image_path);
            }

            $message = "Unable to update cake. Please try again.";
        }

    } elseif (
        $new_image_path &&
        file_exists($new_image_path)
    ) {

        unlink($new_image_path);
    }

    // Keep submitted values if validation or saving fails.
    $cake["cake_name"] = $cake_name;
    $cake["category"] = $category;
    $cake["flavor"] = $flavor;
    $cake["description"] = $description;

    $sizes = [];

    if (
        is_array($option_names) &&
        is_array($option_prices)
    ) {

        foreach ($option_names as $i => $name) {

            if (isset($option_prices[$i])) {
                $sizes[(string)$name] = $option_prices[$i];
            }
        }
    }
}

$display_sizes = $sizes;

// Support older size names.
$legacy_map = [
    "Small (6 inches)" => "6 inches - 1 Layer",
    "Medium (8 inches)" => "8 inches - 1 Layer",
    "Large (10 inches)" => "10 inches - 1 Layer"
];

foreach ($legacy_map as $legacy => $new_name) {

    if (
        isset($display_sizes[$legacy]) &&
        !isset($display_sizes[$new_name])
    ) {
        $display_sizes[$new_name] = $display_sizes[$legacy];
    }
}

$display_names = array_keys($display_sizes);
$display_prices = array_values($display_sizes);
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Edit Cake | CakeCraft Admin</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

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
    --soft: #6f5d57;
    --rose: #c47c78;
    --rose-deep: #a65a56;
    --rose-dark: #8c4845;
    --rose-darker: #8c4845;
    --craft-color: #a65a56;
    --line: #efe0da;
    --line-soft: #f5e8e2;
    --line-glow: rgba(196, 124, 120, 0.54);
    --glow-card: 0 22px 48px rgba(59, 39, 36, 0.12), 0 0 30px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
    --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.3), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
    --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
    --display: 'Playfair Display', Georgia, serif;
    --body: 'DM Sans', system-ui, sans-serif;
    --shadow: 0 12px 32px rgba(59, 39, 36, 0.07), 0 0 20px rgba(196, 124, 120, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.92);
    --shadow-lift: 0 20px 44px rgba(73, 48, 45, 0.14);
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

body {
    position: relative;
    font-family: var(--body);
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
.container {
    position: relative;
    z-index: 1;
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
    padding: 14px 6%;
    background: linear-gradient(180deg, rgba(255, 252, 250, 0.74) 0%, rgba(255, 246, 242, 0.62) 100%);
    color: var(--ink);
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

header h2 {
    font-family: var(--display);
    font-size: 25px;
    font-weight: 700;
    letter-spacing: -0.5px;
    color: var(--ink-deep);
}

header h2 span.brand-craft {
    color: var(--craft-color);
}

header .badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 12px;
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), var(--glass-blush));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid var(--glass-border);
    color: var(--rose-deep);
    border-radius: 999px;
    font-family: var(--body);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.04em;
    vertical-align: middle;
    box-shadow: 0 3px 10px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 0.95);
}

header a {
    color: var(--ink);
    background: rgba(255, 255, 255, 0.56);
    backdrop-filter: blur(12px) saturate(140%);
    -webkit-backdrop-filter: blur(12px) saturate(140%);
    text-decoration: none;
    padding: 9px 20px;
    border: 1.5px solid rgba(255, 255, 255, 0.88);
    outline: 1px solid rgba(196, 124, 120, 0.34);
    outline-offset: -1px;
    border-radius: 999px;
    font-size: 13px;
    font-weight: 700;
    box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
    transition: all .24s var(--ease);
}

header a:hover {
    background: rgba(249, 226, 216, 0.78);
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose);
    color: var(--rose-darker);
    box-shadow: 0 6px 18px rgba(196, 124, 120, 0.24), inset 0 1px 0 rgba(255, 255, 255, 1);
    transform: translateY(-1px);
}

.container {
    max-width: 800px;
    margin: auto;
    padding: 38px 20px 70px;
}

.back {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 24px;
    padding: 7px 15px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.58);
    backdrop-filter: blur(12px) saturate(140%);
    -webkit-backdrop-filter: blur(12px) saturate(140%);
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    color: var(--rose-deep);
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
    transition: all .22s var(--ease);
}

.back:hover {
    color: var(--rose-darker);
    background: rgba(249, 226, 216, 0.78);
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose);
    box-shadow: 0 6px 16px rgba(196, 124, 120, 0.22), inset 0 1px 0 rgba(255, 255, 255, 1);
    transform: translateX(-3px);
}

h1 {
    font-family: var(--display);
    font-size: 36px;
    line-height: 1.2;
    margin-bottom: 8px;
    color: var(--ink-deep);
    letter-spacing: -0.015em;
}

.subtitle {
    color: var(--ink-soft);
    font-size: 14px;
    margin-bottom: 26px;
}

/* LAYERED GLASS FORM CARD */
.form-card {
    background:
        radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.68), transparent 46%),
        linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg) 58%, var(--glass-blush) 100%);
    backdrop-filter: blur(20px) saturate(150%);
    -webkit-backdrop-filter: blur(20px) saturate(150%);
    padding: 32px;
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    border-radius: 20px;
    box-shadow: var(--shadow);
    animation: ccPanelRise .55s var(--ease) both;
    transition: border-color .28s var(--ease), box-shadow .28s var(--ease), background .28s var(--ease);
}

.form-card:hover {
    background:
        radial-gradient(circle at 92% 14%, rgba(249, 226, 216, 0.84), transparent 50%),
        linear-gradient(160deg, rgba(255, 255, 255, 0.84) 0%, var(--glass-bg-mid) 58%, rgba(249, 226, 216, 0.64) 100%);
    border-color: rgba(255, 255, 255, 0.98);
    box-shadow: var(--glow-card);
}

.field {
    margin-bottom: 22px;
}

label {
    display: block;
    font-size: 14px;
    font-weight: 700;
    margin-bottom: 8px;
    color: var(--ink-deep);
}

input,
textarea,
select {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.24);
    outline-offset: -1px;
    border-radius: 12px;
    font-family: var(--body);
    font-size: 14px;
    background: rgba(255, 255, 255, 0.66);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    color: var(--ink);
    transition: all .22s var(--ease);
}

input:focus,
textarea:focus,
select:focus {
    outline: none;
    border-color: var(--rose);
    background: rgba(255, 255, 255, 0.92);
    box-shadow: var(--glow-focus);
}

textarea {
    min-height: 110px;
    resize: vertical;
}

input[type="file"] {
    padding: 10px;
    outline: 1px dashed rgba(196, 124, 120, 0.55);
    outline-offset: -4px;
    background: rgba(255, 255, 255, 0.64);
    cursor: pointer;
}

input[type="file"]::file-selector-button {
    border: 1px solid rgba(255, 255, 255, 0.48);
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    color: white;
    padding: 8px 14px;
    margin-right: 12px;
    border-radius: 999px;
    font-family: var(--body);
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 3px 10px rgba(166, 90, 86, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.45);
    transition: all .2s var(--ease);
}

input[type="file"]::file-selector-button:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-dark));
    box-shadow: 0 6px 16px rgba(166, 90, 86, 0.26);
}

/* CENTERED CURRENT CAKE IMAGE */
.preview {
    display: block;
    width: 190px;
    height: 145px;
    object-fit: cover;
    object-position: center;
    border-radius: 14px;
    margin: 8px auto 15px;
    padding: 4px;
    background: rgba(255, 255, 255, 0.82);
    border: 1px solid rgba(255, 255, 255, 0.94);
    outline: 1px solid rgba(196, 124, 120, 0.24);
    outline-offset: -1px;
    box-shadow: 0 8px 20px rgba(59, 39, 36, 0.08);
    transition: transform .25s var(--ease), border-color .25s var(--ease);
}

.preview:hover {
    transform: scale(1.02);
    border-color: rgba(255, 255, 255, 0.98);
}

.hint {
    display: block;
    font-size: 12px;
    color: var(--ink-soft);
    margin-top: 7px;
}

.section-title {
    font-family: var(--display);
    font-size: 23px;
    margin: 28px 0 8px;
    padding-top: 23px;
    border-top: 1px solid rgba(255, 255, 255, 0.82);
    box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
    color: var(--ink-deep);
}

.options-note {
    font-size: 13px;
    color: var(--ink-soft);
    margin-bottom: 17px;
}

/* GLASS SIZE CARDS */
.size-card {
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.22);
    outline-offset: -1px;
    border-radius: 18px;
    padding: 18px;
    margin-bottom: 14px;
    background: linear-gradient(160deg, rgba(255, 255, 255, 0.68) 0%, rgba(255, 255, 255, 0.48) 58%, rgba(249, 226, 216, 0.52) 100%);
    backdrop-filter: blur(16px) saturate(145%);
    -webkit-backdrop-filter: blur(16px) saturate(145%);
    box-shadow: 0 8px 22px rgba(59, 39, 36, 0.06), inset 0 1px 0 rgba(255, 255, 255, 0.95);
    transition: border-color .24s var(--ease), box-shadow .24s var(--ease);
}

.size-card:hover {
    border-color: rgba(255, 255, 255, 0.98);
    box-shadow: 0 12px 28px rgba(59, 39, 36, 0.09), 0 0 18px rgba(196, 124, 120, 0.16), inset 0 1px 0 rgba(255, 255, 255, 1);
}

.size-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 14px;
}

.size-heading h3 {
    font: 600 18px var(--display);
    color: var(--ink-deep);
}

.size-sub {
    font-size: 11px;
    font-weight: 600;
    color: var(--rose-deep);
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.76), rgba(249, 226, 216, 0.72));
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    border: 1px solid rgba(255, 255, 255, 0.92);
    outline: 1px solid rgba(196, 124, 120, 0.25);
    outline-offset: -1px;
    padding: 5px 11px;
    border-radius: 999px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
}

.layer-options {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
}

.layer-choice {
    position: relative;
    border: 1px solid rgba(255, 255, 255, 0.88);
    outline: 1px solid rgba(196, 124, 120, 0.2);
    outline-offset: -1px;
    background: rgba(255, 255, 255, 0.58);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.94);
    border-radius: 14px;
    padding: 12px;
    min-width: 0;
    transition: all .22s var(--ease);
}

.layer-choice:hover {
    border-color: rgba(255, 255, 255, 0.98);
    background: rgba(255, 255, 255, 0.76);
    box-shadow: 0 6px 14px rgba(196, 124, 120, 0.14), inset 0 1px 0 rgba(255, 255, 255, 1);
}

.layer-choice.selected {
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose-deep);
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), rgba(249, 226, 216, 0.72));
    box-shadow: 0 0 16px rgba(196, 124, 120, 0.2), inset 0 1px 0 rgba(255, 255, 255, 1);
}

.layer-choice label {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 13px;
    cursor: pointer;
}

.layer-choice input[type="checkbox"] {
    width: auto;
    accent-color: var(--rose-deep);
    cursor: pointer;
}

.layer-price {
    margin-top: 10px;
    display: none;
}

.layer-choice.selected .layer-price {
    display: block;
}

.layer-remove {
    display: block;
    margin-top: 10px;
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.36);
    outline-offset: -1px;
    background: rgba(255, 255, 255, 0.72);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    color: var(--rose-dark);
    border-radius: 999px;
    padding: 5px 11px;
    font: 600 11px var(--body);
    cursor: pointer;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    transition: all .2s var(--ease);
}

.layer-remove:hover {
    background: rgba(249, 233, 231, 0.9);
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose-deep);
}

.add-layer-controls {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 14px;
    padding: 12px;
    border: 1px solid rgba(255, 255, 255, 0.88);
    outline: 1px dashed rgba(196, 124, 120, 0.5);
    outline-offset: -4px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.52);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
}

.add-layer-controls input {
    flex: 1 1 120px;
    min-width: 0;
}

.add-layer-button {
    border: 1px solid rgba(255, 255, 255, 0.5);
    border-radius: 999px;
    padding: 10px 17px;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    color: white;
    font: 700 12px var(--body);
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(166, 90, 86, 0.2), inset 0 1px 0 rgba(255, 255, 255, 0.48);
    transition: all .2s var(--ease);
}

.add-layer-button:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-dark));
    box-shadow: var(--glow-btn);
}

.price-wrap {
    position: relative;
}

.price-wrap span {
    position: absolute;
    left: 11px;
    top: 9px;
    color: var(--ink-soft);
    font-weight: 700;
    font-size: 13px;
}

.price-wrap input {
    padding: 9px 10px 9px 29px;
    font-size: 13px;
}

/* ADD CUSTOM SIZE GLASS PANEL */
.add-size-controls {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    margin: 18px 0 24px;
    padding: 16px;
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px dashed rgba(196, 124, 120, 0.55);
    outline-offset: -4px;
    border-radius: 16px;
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.62), rgba(249, 226, 216, 0.58));
    backdrop-filter: blur(14px) saturate(140%);
    -webkit-backdrop-filter: blur(14px) saturate(140%);
    box-shadow: 0 8px 20px rgba(196, 124, 120, 0.12), inset 0 1px 0 rgba(255, 255, 255, 0.95);
}

.add-size-controls input {
    flex: 1 1 180px;
    min-width: 0;
}

.add-size-button {
    border: 1px solid rgba(255, 255, 255, 0.52);
    border-radius: 999px;
    padding: 11px 20px;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    color: #fff;
    font: 700 13px var(--body);
    cursor: pointer;
    box-shadow: 0 6px 16px rgba(166, 90, 86, 0.22), inset 0 1px 0 rgba(255, 255, 255, 0.48);
    transition: all .22s var(--ease);
}

.add-size-button:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-dark));
    box-shadow: var(--glow-btn);
    transform: translateY(-1px);
}

.size-remove {
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.36);
    outline-offset: -1px;
    background: rgba(255, 255, 255, 0.74);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    color: var(--rose-dark);
    border-radius: 999px;
    padding: 5px 11px;
    font: 600 11px var(--body);
    cursor: pointer;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    transition: all .2s var(--ease);
}

.size-remove:hover {
    background: rgba(249, 233, 231, 0.9);
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose-deep);
}

.cupcake-row {
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 12px;
    align-items: center;
    margin-bottom: 12px;
    padding: 13px;
    border: 1px solid rgba(255, 255, 255, 0.88);
    outline: 1px solid rgba(196, 124, 120, 0.2);
    outline-offset: -1px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.6);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    transition: border-color .2s var(--ease), box-shadow .2s var(--ease), background .2s var(--ease);
}

.cupcake-row:hover {
    border-color: rgba(255, 255, 255, 0.98);
    background: rgba(255, 255, 255, 0.78);
    box-shadow: 0 6px 14px rgba(196, 124, 120, 0.14), inset 0 1px 0 rgba(255, 255, 255, 1);
}

.cupcake-row label {
    display: flex;
    align-items: center;
    margin: 0;
    font-size: 13px;
    cursor: pointer;
}

.cupcake-row input[type="checkbox"] {
    width: auto;
    margin-right: 9px;
    accent-color: var(--rose-deep);
}

.save-button {
    width: 100%;
    padding: 14px 20px;
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: white;
    border: 1px solid rgba(255, 255, 255, 0.54);
    border-radius: 999px;
    font-family: var(--body);
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    margin-top: 18px;
    box-shadow: 0 8px 20px rgba(166, 90, 86, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.5);
    transition: all .24s var(--ease);
}

.save-button:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-dark));
    border-color: rgba(255, 255, 255, 0.78);
    transform: translateY(-2px);
    box-shadow: var(--glow-btn);
}

.message {
    padding: 13px 16px;
    background: linear-gradient(135deg, rgba(252, 240, 238, 0.86), rgba(249, 233, 231, 0.78));
    backdrop-filter: blur(14px) saturate(140%);
    -webkit-backdrop-filter: blur(14px) saturate(140%);
    color: #963f3b;
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(150, 63, 59, 0.24);
    outline-offset: -1px;
    border-left: 4px solid #963f3b;
    border-radius: 14px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
    box-shadow: 0 6px 16px rgba(59, 39, 36, 0.06);
}

@media (max-width: 600px) {

    header {
        padding: 14px 5%;
        flex-wrap: wrap;
    }

    header h2 {
        font-size: 21px;
    }

    header a {
        padding: 8px 14px;
        font-size: 12px;
    }

    .container {
        padding: 28px 15px 50px;
    }

    h1 {
        font-size: 30px;
    }

    .form-card {
        padding: 20px;
        border-radius: 16px;
    }

    .layer-options {
        grid-template-columns: 1fr;
    }

    .cupcake-row {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .size-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation: none !important;
        transition-duration: .01ms !important;
    }
}

</style>

</head>

<body>

<header>

    <div class="brand-wrap">

        <div class="brand-mark">

            <span class="brand-icon" aria-hidden="true">

                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8"
                     stroke-linecap="round" stroke-linejoin="round">

                    <path d="M12 3v3" />
                    <path d="M12 6c-1.1 0-2 .7-2 1.6 0 .5.2.9.5 1.4" />
                    <path d="M5 12h14a2 2 0 0 1 2 2v5H3v-5a2 2 0 0 1 2-2Z" />
                    <path d="M3 16c1.5 0 2.5-1 4-1s2.5 1 4 1 2.5-1 4-1 2.5 1 4 1 2-.5 2-1" />
                    <path d="M3 19h18" />

                </svg>

            </span>

            <h2>Cake<span class="brand-craft">Craft</span></h2>

        </div>

        <span class="badge">ADMIN</span>

    </div>

    <a href="logout.php">Logout</a>

</header>

<div class="container">

    <a href="manage_cakes.php" class="back">
        &larr; Back to Manage Cakes
    </a>

    <h1>Edit Cake</h1>

    <p class="subtitle">
        Update cake information and choose only the sizes, layers, or cupcake packs available.
    </p>

    <?php if ($message !== ""): ?>

        <div class="message" role="alert">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>

    <div class="form-card">

        <form method="POST" enctype="multipart/form-data">

            <div class="field">

                <label for="cake_name">Cake Name</label>

                <input
                    type="text"
                    id="cake_name"
                    name="cake_name"
                    value="<?php echo htmlspecialchars($cake["cake_name"] ?? ""); ?>"
                    required>

            </div>

            <div class="field">

                <label for="category">Category</label>

                <select id="category" name="category" required>

                    <?php foreach ($allowed_categories as $cat): ?>

                        <option
                            value="<?php echo htmlspecialchars($cat); ?>"
                            <?php echo (($cake["category"] ?? "") === $cat) ? "selected" : ""; ?>>

                            <?php echo htmlspecialchars($cat); ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="field">

                <label for="flavor">Flavor</label>

                <select id="flavor" name="flavor" required>

                    <?php foreach ($allowed_flavors as $allowed_flavor): ?>

                        <option
                            value="<?php echo htmlspecialchars($allowed_flavor); ?>"
                            <?php echo ($selected_flavor === $allowed_flavor) ? "selected" : ""; ?>>

                            <?php echo htmlspecialchars($allowed_flavor); ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div
                class="field"
                id="custom-flavor-field"
                style="<?php echo ($selected_flavor === "Other") ? "" : "display:none;"; ?>">

                <label for="custom_flavor">Custom Flavor</label>

                <input
                    type="text"
                    id="custom_flavor"
                    name="custom_flavor"
                    maxlength="50"
                    value="<?php echo htmlspecialchars($custom_flavor); ?>"
                    placeholder="Enter custom flavor"
                    <?php echo ($selected_flavor === "Other") ? "required" : ""; ?>>

                <small class="hint">
                    Enter the flavor name. Maximum 50 characters.
                </small>

            </div>

            <div class="field">

                <label for="description">Description</label>

                <textarea
                    id="description"
                    name="description"><?php echo htmlspecialchars($cake["description"] ?? ""); ?></textarea>

            </div>

            <div class="field">

                <label>Current Cake Image</label>

                <br>

                <?php if (!empty($cake["image"])): ?>

                    <img
                        class="preview"
                        src="../assets/images/<?php echo htmlspecialchars(basename($cake["image"])); ?>"
                        alt="Current cake image">

                <?php else: ?>

                    <p>No image available.</p>

                <?php endif; ?>

                <label for="image">Upload New Image (Optional)</label>

                <input
                    type="file"
                    id="image"
                    name="image"
                    accept=".jpg,.jpeg,.png,.webp">

                <small class="hint">
                    Maximum file size: 5MB.
                </small>

            </div>

            <h2 class="section-title">
                Available sizes, layers & prices
            </h2>

            <p class="options-note" id="option-help">
                Selected options and prices are loaded from this cake. Uncheck options you no longer offer.
            </p>

            <div id="options-container"></div>

            <button type="submit" class="save-button">
                Save Changes
            </button>

        </form>

    </div>

</div>

<script>

const category = document.getElementById('category');
const container = document.getElementById('options-container');
const help = document.getElementById('option-help');

const flavorSelect = document.getElementById('flavor');
const customFlavorField = document.getElementById('custom-flavor-field');
const customFlavorInput = document.getElementById('custom_flavor');

function toggleCustomFlavor() {

    const isOther = flavorSelect.value === 'Other';

    customFlavorField.style.display = isOther ? '' : 'none';
    customFlavorInput.required = isOther;

    if (!isOther) {
        customFlavorInput.value = '';
    }
}

flavorSelect.addEventListener('change', toggleCustomFlavor);
toggleCustomFlavor();

const existingNames = <?php echo json_encode(
    $display_names,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
); ?>;

const existingPrices = <?php echo json_encode(
    $display_prices,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
); ?>;

function priceFor(name) {

    const index = existingNames.indexOf(name);

    return index >= 0
        ? (existingPrices[index] ?? '')
        : '';
}

function legacyNameFor(name) {

    const map = {
        '6 inches - 1 Layer': 'Small (6 inches)',
        '8 inches - 1 Layer': 'Medium (8 inches)',
        '10 inches - 1 Layer': 'Large (10 inches)'
    };

    return map[name] || name;
}

function isOptionExisting(name) {

    return existingNames.includes(name) ||
           existingNames.includes(legacyNameFor(name));
}

/* GET EXISTING LAYERS FOR A SIZE */
function getExistingLayers(sizeName) {

    const layers = [];

    existingNames.forEach(name => {

        const prefix = sizeName + ' - ';

        if (!String(name).startsWith(prefix)) {
            return;
        }

        const layerText = String(name).substring(prefix.length);
        const match = layerText.match(/^([1-9][0-9]*) Layers?$/);

        if (match) {
            const layer = Number(match[1]);

            if (!layers.includes(layer)) {
                layers.push(layer);
            }
        }
    });

    return layers.sort((a, b) => a - b);
}


/* CREATE LAYER CHOICE */
function addLayerChoice(card, sizeName, layer) {

    const name = sizeName + ' - ' + layer +
        (layer === 1 ? ' Layer' : ' Layers');

    const choice = document.createElement('div');
    choice.className = 'layer-choice';
    choice.dataset.layer = layer;

    const label = document.createElement('label');
    const check = document.createElement('input');

    check.type = 'checkbox';
    check.value = name;
    check.checked = isOptionExisting(name);

    label.append(
        check,
        document.createTextNode(
            layer + ' ' + (layer === 1 ? 'Layer' : 'Layers')
        )
    );

    const price = document.createElement('div');
    price.className = 'layer-price price-wrap';

    const peso = document.createElement('span');
    peso.textContent = '₱';

    const input = document.createElement('input');

    input.type = 'number';
    input.name = 'option_price[]';
    input.min = '0.01';
    input.step = '0.01';
    input.placeholder = 'Price';
    input.value = priceFor(name) || priceFor(legacyNameFor(name));
    input.required = check.checked;
    input.disabled = !check.checked;

    const hidden = document.createElement('input');

    hidden.type = 'hidden';
    hidden.name = 'option_name[]';
    hidden.value = name;
    hidden.disabled = !check.checked;

    check.addEventListener('change', () => {

        choice.classList.toggle('selected', check.checked);

        input.required = check.checked;
        input.disabled = !check.checked;

        hidden.disabled = !check.checked;
    });

    const remove = document.createElement('button');

    remove.type = 'button';
    remove.className = 'layer-remove';
    remove.textContent = 'Remove';

    remove.addEventListener('click', () => {
        choice.remove();
    });

    price.append(peso, input);
    choice.append(label, hidden, price, remove);

    choice.classList.toggle('selected', check.checked);

    card.append(choice);
}


/* CREATE REGULAR SIZE CARD */
function createRegularSizeCard(sizeName, isCustom = false) {

    const card = document.createElement('section');

    card.className = 'size-card';
    card.dataset.size = sizeName;

    const heading = document.createElement('div');
    heading.className = 'size-heading';

    const h = document.createElement('h3');

    const standardNames = {
        '6 inches': 'Small',
        '8 inches': 'Medium',
        '10 inches': 'Large'
    };

    const standardName = standardNames[sizeName];

    h.textContent =
        (standardName ? standardName + ' — ' : '') +
        sizeName;

    const headingRight = document.createElement('div');

    headingRight.style.display = 'flex';
    headingRight.style.alignItems = 'center';
    headingRight.style.gap = '8px';

    const note = document.createElement('span');

    note.className = 'size-sub';
    note.textContent = 'Manage available layers';

    headingRight.append(note);

    if (isCustom) {

        const removeSize = document.createElement('button');

        removeSize.type = 'button';
        removeSize.className = 'size-remove';
        removeSize.textContent = 'Remove Size';

        removeSize.addEventListener('click', () => {
            card.remove();
        });

        headingRight.append(removeSize);
    }

    heading.append(h, headingRight);
    card.append(heading);

    const options = document.createElement('div');
    options.className = 'layer-options';

    // Load only the layers already saved for this cake size.
    const existingLayers = getExistingLayers(sizeName);

    existingLayers.forEach(layer => {
        addLayerChoice(options, sizeName, layer);
    });

    card.append(options);

    // Manual Add Layer controls.
    const controls = document.createElement('div');
    controls.className = 'add-layer-controls';

    const layerInput = document.createElement('input');

    layerInput.type = 'number';
    layerInput.min = '1';
    layerInput.max = '100';
    layerInput.step = '1';
    layerInput.placeholder = 'Enter layer number';
    layerInput.setAttribute(
        'aria-label',
        'Layer number for ' + sizeName
    );

    const addButton = document.createElement('button');

    addButton.type = 'button';
    addButton.className = 'add-layer-button';
    addButton.textContent = '+ Add Layer';

    function addCustomLayer() {

        const layer = Number(layerInput.value);

        if (
            !Number.isInteger(layer) ||
            layer < 1 ||
            layer > 100
        ) {
            alert('Please enter a whole layer number from 1 to 100.');
            layerInput.focus();
            return;
        }

        const duplicate = Array.from(
            options.querySelectorAll('.layer-choice')
        ).some(choice => {
            return Number(choice.dataset.layer) === layer;
        });

        if (duplicate) {
            alert('This layer number is already listed for this cake size.');
            layerInput.focus();
            return;
        }

        addLayerChoice(options, sizeName, layer);

        layerInput.value = '';
        layerInput.focus();
    }

    addButton.addEventListener('click', addCustomLayer);

    layerInput.addEventListener('keydown', event => {

        if (event.key === 'Enter') {
            event.preventDefault();
            addCustomLayer();
        }
    });

    controls.append(layerInput, addButton);
    card.append(controls);

    return card;
}


/* REGULAR CAKES */
function buildRegular() {

    help.textContent =
        'Select the available layers and enter a price for each selected option. You can add round or rectangular cake sizes below.';

    const sizeNames = [
        '6 inches',
        '8 inches',
        '10 inches'
    ];

    // Detect and load existing round and rectangular custom sizes.
    existingNames.forEach(name => {

        const match = String(name).match(
            /^((?:[1-9][0-9]*(?:\.[0-9]+)? inches)|(?:[1-9][0-9]*(?:\.[0-9]+)? x [1-9][0-9]*(?:\.[0-9]+)? inches)) - [1-9][0-9]* Layers?$/
        );

        if (match && !sizeNames.includes(match[1])) {
            sizeNames.push(match[1]);
        }
    });

    // Display standard and existing custom sizes.
    sizeNames.forEach(sizeName => {

        container.append(
            createRegularSizeCard(
                sizeName,
                ![
                    '6 inches',
                    '8 inches',
                    '10 inches'
                ].includes(sizeName)
            )
        );

    });

    // ADD NEW SIZE CONTROLS
    const controls = document.createElement('div');

    controls.className = 'add-size-controls';

    const sizeInput = document.createElement('input');

    sizeInput.type = 'text';
    sizeInput.placeholder = 'Enter size (e.g. 12, 8x8, 12x10)';
    sizeInput.setAttribute(
        'aria-label',
        'New round or rectangular cake size'
    );

    const addButton = document.createElement('button');

    addButton.type = 'button';
    addButton.className = 'add-size-button';
    addButton.textContent = '+ Add New Size';

    function addCustomSize() {

        let rawSize = sizeInput.value.trim();

        // Normalize multiplication symbols and remove spaces.
        rawSize = rawSize
            .replace(/[×✕]/g, 'x')
            .replace(/\s+/g, '');

        let sizeName = '';

        // Round size: 12, 8, 10.5, etc.
        const roundMatch = rawSize.match(
            /^([0-9]+(?:\.[0-9]+)?)$/
        );

        // Rectangular size: 8x8, 12x10, etc.
        const rectangleMatch = rawSize.match(
            /^([0-9]+(?:\.[0-9]+)?)x([0-9]+(?:\.[0-9]+)?)$/i
        );

        if (roundMatch) {

            const width = Number(roundMatch[1]);

            if (
                !Number.isFinite(width) ||
                width < 1 ||
                width > 100
            ) {

                alert('Please enter a size between 1 and 100 inches.');
                sizeInput.focus();
                return;
            }

            sizeName = width + ' inches';

        } else if (rectangleMatch) {

            const width = Number(rectangleMatch[1]);
            const height = Number(rectangleMatch[2]);

            if (
                !Number.isFinite(width) ||
                !Number.isFinite(height) ||
                width < 1 ||
                height < 1 ||
                width > 100 ||
                height > 100
            ) {

                alert('Please enter rectangular dimensions between 1 and 100 inches.');
                sizeInput.focus();
                return;
            }

            sizeName = width + ' x ' + height + ' inches';

        } else {

            alert(
                'Invalid size. Use a round size (12) or rectangular size (8x8 or 12x10).'
            );

            sizeInput.focus();
            return;
        }

        // Prevent duplicate sizes.
        const exists = Array.from(
            container.querySelectorAll('.size-card[data-size]')
        ).some(card => {
            return card.dataset.size === sizeName;
        });

        if (exists) {

            alert('This cake size is already listed.');

            sizeInput.focus();
            return;
        }

        const newCard = createRegularSizeCard(
            sizeName,
            true
        );

        container.insertBefore(newCard, controls);

        sizeInput.value = '';
        sizeInput.focus();
    }

    addButton.addEventListener('click', addCustomSize);

    sizeInput.addEventListener('keydown', event => {

        if (event.key === 'Enter') {

            event.preventDefault();
            addCustomSize();

        }

    });

    controls.append(sizeInput, addButton);

    container.append(controls);
}

/* BENTO CAKES */
function buildBento() {

    help.textContent =
        'Bento Cakes have dedicated 4-inch and 5-inch sizes, single layer only. Select the sizes available and update their prices.';

    const bentoSizes = [
        {
            name: '4 inches - 1 Layer',
            label: '4-inch Bento Cake',
            description: 'Small · Single layer'
        },
        {
            name: '5 inches - 1 Layer',
            label: '5-inch Bento Cake',
            description: 'Medium · Single layer'
        }
    ];

    bentoSizes.forEach(option => {

        const card = document.createElement('section');
        card.className = 'size-card';

        const heading = document.createElement('div');
        heading.className = 'size-heading';

        const h = document.createElement('h3');
        h.textContent = option.label;

        const note = document.createElement('span');
        note.className = 'size-sub';
        note.textContent = option.description;

        heading.append(h, note);

        card.append(heading);

        const choice = document.createElement('div');
        choice.className = 'layer-choice';

        const label = document.createElement('label');

        const check = document.createElement('input');

        check.type = 'checkbox';
        check.value = option.name;
        check.checked = existingNames.includes(option.name);

        label.append(
            check,
            document.createTextNode('Available')
        );

        const price = document.createElement('div');
        price.className = 'layer-price price-wrap';

        const peso = document.createElement('span');
        peso.textContent = '₱';

        const input = document.createElement('input');

        input.type = 'number';
        input.name = 'option_price[]';
        input.min = '0.01';
        input.step = '0.01';
        input.placeholder = 'Price';
        input.value = priceFor(option.name);
        input.required = check.checked;
        input.disabled = !check.checked;

        const hidden = document.createElement('input');

        hidden.type = 'hidden';
        hidden.name = 'option_name[]';
        hidden.value = option.name;
        hidden.disabled = !check.checked;

        check.addEventListener('change', () => {

            choice.classList.toggle('selected', check.checked);

            input.required = check.checked;
            input.disabled = !check.checked;

            hidden.disabled = !check.checked;

        });

        price.append(peso, input);

        choice.append(label, hidden, price);

        choice.classList.toggle('selected', check.checked);

        card.append(choice);

        container.append(card);
    });
}

/* CUPCAKES */
function buildCupcakes() {

    help.textContent =
        'Check the cupcake pack sizes offered and edit their prices. Unchecked packs will not be saved unless they are tied to an existing order.';

    ['6 Pieces', '12 Pieces', '24 Pieces'].forEach(name => {

        const row = document.createElement('div');
        row.className = 'cupcake-row';

        const left = document.createElement('div');

        const label = document.createElement('label');

        const check = document.createElement('input');

        check.type = 'checkbox';
        check.value = name;
        check.checked = existingNames.includes(name);

        label.append(
            check,
            document.createTextNode(name)
        );

        left.append(label);

        const priceField = document.createElement('div');
        priceField.className = 'price-wrap';

        const peso = document.createElement('span');
        peso.textContent = '₱';

        const input = document.createElement('input');

        input.type = 'number';
        input.name = 'option_price[]';
        input.min = '0.01';
        input.step = '0.01';
        input.placeholder = 'Price';
        input.value = priceFor(name);
        input.required = check.checked;
        input.disabled = !check.checked;

        const hidden = document.createElement('input');

        hidden.type = 'hidden';
        hidden.name = 'option_name[]';
        hidden.value = name;
        hidden.disabled = !check.checked;

        check.addEventListener('change', () => {

            input.required = check.checked;
            input.disabled = !check.checked;

            hidden.disabled = !check.checked;

        });

        priceField.append(peso, input);

        row.append(left, hidden, priceField);

        container.append(row);
    });
}

/* BUILD OPTIONS BASED ON CATEGORY */
function buildOptions() {

    container.innerHTML = '';

    if (category.value === 'Cupcakes') {

        buildCupcakes();

    } else if (category.value === 'Bento Cake') {

        buildBento();

    } else if (category.value) {

        help.textContent =
            'Select only the layer options offered for each cake size. You can also add custom round or rectangular sizes.';

        buildRegular();

    } else {

        help.textContent =
            'Select a category to show the available options.';

    }
}

category.addEventListener('change', buildOptions);

buildOptions();

</script>

</body>
</html>