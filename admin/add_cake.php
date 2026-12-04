<?php
session_start();
require_once "../database.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

$message = "";
$is_success = false;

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

$bento_option_names = [
    "4 inches - 1 Layer",
    "5 inches - 1 Layer"
];

$cupcake_option_names = [
    "6 Pieces",
    "12 Pieces",
    "24 Pieces"
];

/*
|--------------------------------------------------------------------------
| VALIDATE CAKE SIZE FORMAT
|--------------------------------------------------------------------------
| Supported:
| 6 inches - 1 Layer
| 12 inches - 2 Layers
| 8 x 8 inches - 1 Layer
| 12 x 10 inches - 2 Layers
|--------------------------------------------------------------------------
*/

function isValidCakeSize($name) {

    $round_pattern =
        '/^[1-9][0-9]*(?:\.[0-9]+)? inches - ([1-9]|[1-9][0-9]) Layers?$/';

    $rectangle_pattern =
        '/^[1-9][0-9]*(?:\.[0-9]+)? x [1-9][0-9]*(?:\.[0-9]+)? inches - ([1-9]|[1-9][0-9]) Layers?$/';

    return preg_match($round_pattern, $name) ||
           preg_match($rectangle_pattern, $name);
}

/*
|--------------------------------------------------------------------------
| SAVE CAKE
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $cake_name = trim($_POST["cake_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $category = trim($_POST["category"] ?? "");

    $selected_flavor = trim($_POST["flavor"] ?? "");
    $custom_flavor = trim($_POST["custom_flavor"] ?? "");

    $flavor = ($selected_flavor === "Other")
        ? $custom_flavor
        : $selected_flavor;

    $option_names = $_POST["option_name"] ?? [];
    $option_prices = $_POST["option_price"] ?? [];

    if (
        $cake_name === "" ||
        $description === "" ||
        !in_array($category, $allowed_categories, true)
    ) {

        $message = "Please complete the cake name, category, and description.";

    } elseif (!in_array($selected_flavor, $allowed_flavors, true)) {

        $message = "Please select a valid cake flavor.";

    } elseif (
        $selected_flavor === "Other" &&
        $custom_flavor === ""
    ) {

        $message = "Please enter the custom cake flavor.";

    } elseif (
        $flavor === "" ||
        strlen($flavor) > 50
    ) {

        $message = "Cake flavor must be between 1 and 50 characters.";

    } elseif (
        !is_array($option_names) ||
        !is_array($option_prices) ||
        count($option_names) === 0 ||
        count($option_names) !== count($option_prices)
    ) {

        $message = "Please select at least one available option and enter its price.";

    } else {

        $options = [];
        $valid_options = true;
        $seen_options = [];

        foreach ($option_names as $i => $name) {

            $name = trim((string)$name);
            $price = $option_prices[$i] ?? "";

            if ($category === "Cupcakes") {

                $is_allowed_option = in_array(
                    $name,
                    $cupcake_option_names,
                    true
                );

            } elseif ($category === "Bento Cake") {

                $is_allowed_option = in_array(
                    $name,
                    $bento_option_names,
                    true
                );

            } else {

                $is_allowed_option = isValidCakeSize($name);

            }

            if (
                !$is_allowed_option ||
                isset($seen_options[$name]) ||
                !is_numeric($price) ||
                (float)$price <= 0
            ) {

                $valid_options = false;
                break;
            }

            $seen_options[$name] = true;

            $options[] = [
                "name" => $name,
                "price" => (float)$price
            ];
        }

        if (!$valid_options) {

            $message = "Please select valid options and enter a price greater than zero for each selected option.";

        } elseif (
            !isset($_FILES["image"]) ||
            $_FILES["image"]["error"] !== UPLOAD_ERR_OK
        ) {

            $message = "Please select a cake image.";

        } else {

            $upload_dir = "../assets/images/";

            if (
                !is_dir($upload_dir) &&
                !mkdir($upload_dir, 0755, true)
            ) {

                $message = "Unable to create the image folder.";

            } else {

                $image_info = getimagesize($_FILES["image"]["tmp_name"]);

                $allowed_types = [
                    "image/jpeg",
                    "image/png",
                    "image/webp"
                ];

                if (
                    $image_info === false ||
                    !in_array($image_info["mime"], $allowed_types, true)
                ) {

                    $message = "Only valid JPG, PNG, and WEBP images are allowed.";

                } elseif ($_FILES["image"]["size"] > 5 * 1024 * 1024) {

                    $message = "Image must not exceed 5MB.";

                } else {

                    $extension = [
                        "image/jpeg" => "jpg",
                        "image/png" => "png",
                        "image/webp" => "webp"
                    ][$image_info["mime"]];

                    $image_name = uniqid("cake_", true) . "." . $extension;
                    $image_path = $upload_dir . $image_name;

                    if (!move_uploaded_file(
                        $_FILES["image"]["tmp_name"],
                        $image_path
                    )) {

                        $message = "Image upload failed.";

                    } else {

                        try {

                            $conn->begin_transaction();

                            $base_price = min(
                                array_column($options, "price")
                            );

                            $stmt = $conn->prepare("
                                INSERT INTO cake_options
                                (cake_name, category, flavor, description, base_price, image)
                                VALUES (?, ?, ?, ?, ?, ?)
                            ");

                            $stmt->bind_param(
                                "ssssds",
                                $cake_name,
                                $category,
                                $flavor,
                                $description,
                                $base_price,
                                $image_name
                            );

                            if (!$stmt->execute()) {
                                throw new Exception("Cake insert failed.");
                            }

                            $cake_id = $conn->insert_id;
                            $stmt->close();

                            $size_stmt = $conn->prepare("
                                INSERT INTO cake_sizes
                                (cake_id, size_name, price)
                                VALUES (?, ?, ?)
                            ");

                            foreach ($options as $option) {

                                $option_name = $option["name"];
                                $option_price = $option["price"];

                                $size_stmt->bind_param(
                                    "isd",
                                    $cake_id,
                                    $option_name,
                                    $option_price
                                );

                                if (!$size_stmt->execute()) {
                                    throw new Exception("Option insert failed.");
                                }
                            }

                            $size_stmt->close();

                            $conn->commit();

                            $message = "Cake added successfully!";
                            $is_success = true;

                        } catch (Throwable $e) {

                            $conn->rollback();

                            if (file_exists($image_path)) {
                                unlink($image_path);
                            }

                            $message = "Unable to save cake and its options. Please try again.";
                        }
                    }
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| RESTORE FORM VALUES AFTER VALIDATION ERROR
|--------------------------------------------------------------------------
*/

$is_post_error = (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    !$is_success
);

$old_name = $is_post_error
    ? trim($_POST["cake_name"] ?? "")
    : "";

$old_description = $is_post_error
    ? trim($_POST["description"] ?? "")
    : "";

$old_category = $is_post_error
    ? trim($_POST["category"] ?? "")
    : "";

$old_flavor = $is_post_error
    ? trim($_POST["flavor"] ?? "")
    : "";

$old_custom_flavor = $is_post_error
    ? trim($_POST["custom_flavor"] ?? "")
    : "";

$old_option_names = (
    $is_post_error &&
    is_array($_POST["option_name"] ?? null)
) ? array_values($_POST["option_name"]) : [];

$old_option_prices = (
    $is_post_error &&
    is_array($_POST["option_price"] ?? null)
) ? array_values($_POST["option_price"]) : [];

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Add Cake | CakeCraft Admin</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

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
    --rose-dark: #8c4845;
    --line: #efe0da;
    --line-glow: rgba(196, 124, 120, 0.54);
    --glow-card: 0 22px 48px rgba(59, 39, 36, 0.12), 0 0 30px rgba(196, 124, 120, 0.22), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
    --glow-btn: 0 12px 26px rgba(166, 90, 86, 0.3), 0 0 20px rgba(216, 151, 146, 0.38), inset 0 1px 0 rgba(255, 255, 255, 0.52);
    --display: 'Playfair Display', Georgia, serif;
    --body: 'DM Sans', system-ui, sans-serif;
    --shadow: 0 12px 32px rgba(59, 39, 36, 0.07), 0 0 20px rgba(196, 124, 120, 0.12), inset 0 1.5px 0 rgba(255, 255, 255, 0.92);
    --glow-focus: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
    --ease: cubic-bezier(.22, .7, .2, 1);
}

* {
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
        radial-gradient(circle at 82% 68%, rgba(249, 226, 216, 0.72), transparent 42%),
        radial-gradient(circle at 14% 84%, rgba(236, 212, 203, 0.72), transparent 44%),
        var(--bg);
    color: var(--ink);
    min-height: 100vh;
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
    backdrop-filter: blur(22px) saturate(160%);
    -webkit-backdrop-filter: blur(22px) saturate(160%);
    border-bottom: 1px solid rgba(255, 255, 255, 0.85);
    box-shadow: 0 10px 30px rgba(59, 39, 36, 0.07), inset 0 -1px 0 rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.9);
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand-mark {
    display: flex;
    align-items: center;
    gap: 10px;
}

.brand-icon {
    width: 38px;
    height: 38px;
    border-radius: 12px;
    background: linear-gradient(145deg, rgba(255, 255, 255, 0.92), var(--glass-blush));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid var(--glass-border);
    color: var(--rose-deep);
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 6px 14px rgba(166, 90, 86, 0.14), inset 0 1.5px 0 rgba(255, 255, 255, 0.98);
}

.brand-icon svg {
    width: 18px;
    height: 18px;
}

.brand h2 {
    font-family: var(--display);
    font-size: 25px;
    color: var(--ink-deep);
}

.brand-craft {
    color: var(--rose-deep);
}

.badge {
    padding: 4px 12px;
    border-radius: 999px;
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), var(--glass-blush));
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid var(--glass-border);
    color: var(--rose-deep);
    font-size: 11px;
    font-weight: 700;
    box-shadow: 0 3px 10px rgba(166, 90, 86, 0.1), inset 0 1px 0 rgba(255, 255, 255, 0.95);
}

header a {
    color: var(--ink);
    text-decoration: none;
    padding: 9px 20px;
    border: 1.5px solid rgba(255, 255, 255, 0.88);
    outline: 1px solid rgba(196, 124, 120, 0.34);
    outline-offset: -1px;
    background: rgba(255, 255, 255, 0.56);
    backdrop-filter: blur(12px) saturate(140%);
    -webkit-backdrop-filter: blur(12px) saturate(140%);
    border-radius: 999px;
    font-size: 13px;
    font-weight: 700;
    box-shadow: 0 4px 14px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.95);
    transition: .22s var(--ease);
}

header a:hover {
    background: rgba(249, 226, 216, 0.78);
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose);
    color: var(--rose-dark);
    transform: translateY(-1px);
}

/* PAGE */

.container {
    max-width: 820px;
    margin: auto;
    padding: 38px 20px 72px;
}

.back {
    display: inline-flex;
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
    transition: .22s var(--ease);
}

.back:hover {
    background: rgba(249, 226, 216, 0.78);
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose);
    color: var(--rose-dark);
    transform: translateX(-2px);
}

h1 {
    font-family: var(--display);
    font-size: 36px;
    line-height: 1.2;
    margin-bottom: 8px;
    color: var(--ink-deep);
}

.subtitle {
    color: var(--ink-soft);
    font-size: 14.5px;
    margin-bottom: 26px;
}

/* GLASS FORM CONTAINER */

form {
    background:
        radial-gradient(circle at 92% 8%, rgba(249, 226, 216, 0.65), transparent 46%),
        linear-gradient(160deg, var(--glass-bg-strong) 0%, var(--glass-bg-mid) 58%, var(--glass-blush) 100%);
    backdrop-filter: blur(22px) saturate(150%);
    -webkit-backdrop-filter: blur(22px) saturate(150%);
    padding: 34px;
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    border-radius: 22px;
    box-shadow: var(--glow-card);
}

.form-group {
    margin-bottom: 22px;
}

label,
.label {
    display: block;
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: 700;
    color: var(--ink-deep);
}

input[type="text"],
input[type="number"],
input[type="file"],
textarea,
select {
    width: 100%;
    padding: 12px 14px;
    font-family: var(--body);
    font-size: 14px;
    color: var(--ink);
    background: rgba(255, 255, 255, 0.62);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.88);
    outline: 1px solid rgba(196, 124, 120, 0.22);
    outline-offset: -1px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.9);
    transition: .22s var(--ease);
}

input[type="text"]:hover,
input[type="number"]:hover,
input[type="file"]:hover,
textarea:hover,
select:hover {
    background: rgba(255, 255, 255, 0.78);
    border-color: rgba(255, 255, 255, 0.96);
    outline-color: rgba(196, 124, 120, 0.45);
}

input:focus,
textarea:focus,
select:focus {
    outline: none;
    background: rgba(255, 255, 255, 0.9);
    border-color: var(--rose);
    box-shadow: var(--glow-focus);
}

textarea {
    min-height: 110px;
    resize: vertical;
}

input[type="file"] {
    padding: 10px;
    cursor: pointer;
}

input[type="file"]::file-selector-button {
    border: 1px solid rgba(255, 255, 255, 0.5);
    background: linear-gradient(135deg, rgba(196, 124, 120, 0.92), rgba(166, 90, 86, 0.96));
    color: white;
    padding: 8px 14px;
    margin-right: 12px;
    border-radius: 8px;
    font-family: var(--body);
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(166, 90, 86, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.45);
    cursor: pointer;
    transition: .2s var(--ease);
}

input[type="file"]::file-selector-button:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-dark));
}

.hint {
    font-size: 12px;
    color: var(--ink-soft);
    margin-top: 5px;
}

/* SIZE SECTION */

.section-title {
    font: 600 23px var(--display);
    color: var(--ink-deep);
    margin: 28px 0 8px;
    padding-top: 23px;
    border-top: 1px solid rgba(255, 255, 255, 0.82);
    box-shadow: inset 0 1px 0 rgba(196, 124, 120, 0.16);
}

.options-note {
    font-size: 13.5px;
    color: var(--ink-soft);
    margin-bottom: 17px;
}

.size-card {
    border: 1px solid var(--glass-border);
    outline: 1px solid var(--glass-edge);
    outline-offset: -1px;
    border-radius: 18px;
    padding: 18px;
    margin-bottom: 14px;
    background: linear-gradient(155deg, rgba(255, 255, 255, 0.72) 0%, var(--glass-bg) 62%, var(--glass-blush) 100%);
    backdrop-filter: blur(16px) saturate(140%);
    -webkit-backdrop-filter: blur(16px) saturate(140%);
    box-shadow: var(--shadow);
    transition: .24s var(--ease);
}

.size-card:hover {
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--line-glow);
    box-shadow: var(--glow-card);
    transform: translateY(-2px);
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
    font-size: 11.5px;
    font-weight: 600;
    color: var(--rose-deep);
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.78), rgba(249, 226, 216, 0.72));
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    border: 1px solid rgba(255, 255, 255, 0.94);
    outline: 1px solid rgba(196, 124, 120, 0.28);
    outline-offset: -1px;
    padding: 5px 12px;
    border-radius: 20px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.96);
}

.layer-options {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 10px;
}

.add-layer-controls {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 9px;
    margin-top: 13px;
}

.add-layer-controls input {
    width: 145px;
    max-width: 100%;
    padding: 9px 11px;
    font-size: 13px;
}

.add-layer-button {
    padding: 9px 16px;
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px dashed rgba(196, 124, 120, 0.65);
    outline-offset: -3px;
    border-radius: 999px;
    background: rgba(249, 226, 216, 0.56);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    color: var(--rose-deep);
    font: 700 12px var(--body);
    cursor: pointer;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9);
    transition: .22s var(--ease);
}

.add-layer-button:hover {
    background: rgba(249, 226, 216, 0.82);
    outline-color: var(--rose-deep);
    box-shadow: 0 0 16px rgba(196, 124, 120, 0.22);
}

.layer-remove {
    margin-left: auto;
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.38);
    outline-offset: -1px;
    background: rgba(255, 255, 255, 0.72);
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
    color: var(--rose-dark);
    border-radius: 999px;
    padding: 5px 10px;
    font: 600 10px var(--body);
    cursor: pointer;
    transition: .2s var(--ease);
}

.layer-remove:hover {
    background: rgba(249, 233, 231, 0.9);
}

.layer-choice {
    border: 1px solid rgba(255, 255, 255, 0.88);
    outline: 1px solid rgba(196, 124, 120, 0.2);
    outline-offset: -1px;
    background: rgba(255, 255, 255, 0.58);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border-radius: 14px;
    padding: 12px;
    min-width: 0;
    box-shadow: 0 4px 12px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.92);
    transition: .22s var(--ease);
}

.layer-choice:hover {
    background: rgba(255, 255, 255, 0.74);
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: rgba(196, 124, 120, 0.45);
}

.layer-choice.selected {
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose);
    background: linear-gradient(145deg, rgba(255, 255, 255, 0.78), rgba(249, 226, 216, 0.72));
    box-shadow: 0 6px 18px rgba(196, 124, 120, 0.18), inset 0 1px 0 rgba(255, 255, 255, 0.98);
}

.layer-choice label {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 13px;
    cursor: pointer;
}

.layer-choice input[type="checkbox"],
.cupcake-row input[type="checkbox"] {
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

.price-wrap {
    position: relative;
}

.price-wrap span {
    position: absolute;
    left: 11px;
    top: 10px;
    color: var(--rose-deep);
    font-weight: 700;
    font-size: 13px;
    z-index: 2;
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
    outline: 1.5px dashed rgba(196, 124, 120, 0.55);
    outline-offset: -4px;
    border-radius: 16px;
    background: linear-gradient(135deg, rgba(255, 255, 255, 0.65), rgba(249, 226, 216, 0.62));
    backdrop-filter: blur(14px) saturate(140%);
    -webkit-backdrop-filter: blur(14px) saturate(140%);
    box-shadow: 0 8px 22px rgba(196, 124, 120, 0.14), inset 0 1px 0 rgba(255, 255, 255, 0.95);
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
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    color: #fff;
    font: 700 13px var(--body);
    cursor: pointer;
    box-shadow: 0 6px 16px rgba(166, 90, 86, 0.22), inset 0 1px 0 rgba(255, 255, 255, 0.48);
    transition: .22s var(--ease);
}

.add-size-button:hover {
    background: linear-gradient(135deg, var(--rose-deep), var(--rose-dark));
    border-color: rgba(255, 255, 255, 0.78);
    box-shadow: 0 8px 22px rgba(196, 124, 120, 0.34);
    transform: translateY(-1px);
}

.size-remove {
    border: 1px solid rgba(255, 255, 255, 0.9);
    outline: 1px solid rgba(196, 124, 120, 0.38);
    outline-offset: -1px;
    background: rgba(255, 255, 255, 0.72);
    backdrop-filter: blur(6px);
    -webkit-backdrop-filter: blur(6px);
    color: var(--rose-dark);
    border-radius: 999px;
    padding: 5px 11px;
    font: 600 11px var(--body);
    cursor: pointer;
    transition: .2s var(--ease);
}

.size-remove:hover {
    background: rgba(249, 233, 231, 0.9);
}

/* CUPCAKES GLASS ROW */

.cupcake-row {
    display: grid;
    grid-template-columns: 1.2fr 1fr;
    gap: 12px;
    align-items: center;
    margin-bottom: 12px;
    padding: 14px;
    border: 1px solid rgba(255, 255, 255, 0.88);
    outline: 1px solid rgba(196, 124, 120, 0.22);
    outline-offset: -1px;
    border-radius: 14px;
    background: linear-gradient(145deg, rgba(255, 255, 255, 0.7), rgba(249, 226, 216, 0.52));
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    box-shadow: 0 4px 14px rgba(59, 39, 36, 0.04), inset 0 1px 0 rgba(255, 255, 255, 0.94);
}

.cupcake-row label {
    display: flex;
    align-items: center;
    margin: 0;
    font-size: 13.5px;
    cursor: pointer;
}

.cupcake-row input[type="checkbox"] {
    margin-right: 9px;
}

/* GLASS DROPZONE */

.dropzone {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 170px;
    padding: 24px;
    text-align: center;
    background: linear-gradient(155deg, rgba(255, 255, 255, 0.64), rgba(249, 226, 216, 0.52));
    backdrop-filter: blur(16px) saturate(140%);
    -webkit-backdrop-filter: blur(16px) saturate(140%);
    border: 1px solid rgba(255, 255, 255, 0.92);
    outline: 2px dashed rgba(196, 124, 120, 0.55);
    outline-offset: -5px;
    border-radius: 18px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    overflow: hidden;
    transition: .24s var(--ease);
}

.dropzone:hover {
    border-color: rgba(255, 255, 255, 0.98);
    outline-color: var(--rose-deep);
    background: linear-gradient(155deg, rgba(255, 255, 255, 0.78), rgba(249, 226, 216, 0.7));
    box-shadow: 0 0 24px rgba(196, 124, 120, 0.2), inset 0 1px 0 rgba(255, 255, 255, 1);
}

.dropzone input {
    max-width: 100%;
}

.dropzone img {
    display: none;
    max-width: 100%;
    max-height: 190px;
    object-fit: contain;
    border-radius: 12px;
    box-shadow: 0 8px 20px rgba(59, 39, 36, 0.12);
}

.dropzone.has-image img {
    display: block;
}

.dropzone.has-image .drop-hint {
    display: none;
}

/* GLASS PRIMARY BUTTON */

.primary {
    width: 100%;
    margin-top: 12px;
    padding: 15px 24px;
    font-family: var(--body);
    font-size: 14.5px;
    font-weight: 700;
    color: white;
    background: linear-gradient(135deg, rgba(216, 151, 146, 0.92), rgba(196, 124, 120, 0.94), rgba(166, 90, 86, 0.98));
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.56);
    border-radius: 999px;
    cursor: pointer;
    box-shadow: 0 10px 22px rgba(166, 90, 86, 0.24), inset 0 1.5px 0 rgba(255, 255, 255, 0.52);
    transition: .25s var(--ease);
}

.primary:hover {
    background: linear-gradient(135deg, var(--rose), var(--rose-deep), var(--rose-dark));
    border-color: rgba(255, 255, 255, 0.8);
    transform: translateY(-2px);
    box-shadow: var(--glow-btn);
}

/* GLASS MESSAGES */

.message {
    padding: 15px 20px;
    margin-bottom: 22px;
    border-radius: 16px;
    font-size: 13.5px;
    backdrop-filter: blur(16px) saturate(145%);
    -webkit-backdrop-filter: blur(16px) saturate(145%);
    box-shadow: var(--shadow);
}

.success {
    background: linear-gradient(135deg, rgba(238, 247, 239, 0.84), rgba(226, 241, 228, 0.76));
    color: #365f41;
    border: 1px solid rgba(255, 255, 255, 0.92);
    outline: 1px solid rgba(88, 145, 102, 0.28);
    outline-offset: -1px;
}

.error {
    background: linear-gradient(135deg, rgba(252, 240, 238, 0.86), rgba(248, 226, 223, 0.78));
    color: #963f3b;
    border: 1px solid rgba(255, 255, 255, 0.92);
    outline: 1px solid rgba(182, 82, 76, 0.28);
    outline-offset: -1px;
}

/* RESPONSIVE */

@media (max-width: 600px) {

    header {
        padding: 14px 5%;
    }

    .brand {
        gap: 8px;
    }

    .brand h2 {
        font-size: 21px;
    }

    header a {
        padding: 8px 14px;
        font-size: 12px;
    }

    .container {
        padding: 28px 15px 54px;
    }

    h1 {
        font-size: 30px;
    }

    form {
        padding: 20px;
        border-radius: 18px;
    }

    .layer-options {
        grid-template-columns: 1fr;
    }

    .cupcake-row {
        grid-template-columns: 1fr;
    }

    .size-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .add-size-controls {
        flex-direction: column;
        align-items: stretch;
    }

    .add-size-button {
        width: 100%;
    }
}

</style>

</head>

<body>

<header>

    <div class="brand">

        <div class="brand-mark">

            <span class="brand-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="1.8"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3v3" />
                    <path d="M12 6c-1.1 0-2 .7-2 1.6.0.5.2.9.5 1.4" />
                    <path d="M5 12h14a2 2 0 0 1 2 2v5H3v-5a2 2 0 0 1 2-2Z" />
                    <path d="M3 16c1.5 0 2.5-1 4-1s2.5 1 4 1 2.5-1 4-1 2.5 1 4 1 2-.5 2-1" />
                    <path d="M3 19h18" />
                </svg>
            </span>

            <h2>Cake<span class="brand-craft">Craft</span></h2>

        </div>

        <span class="badge">ADMIN</span>

    </div>

    <a href="dashboard.php">Dashboard</a>

</header>

<div class="container">

    <a class="back" href="manage_cakes.php">
        &larr; Back to Manage Cakes
    </a>

    <h1>Add New Cake</h1>

    <p class="subtitle">
        Enter the cake details and choose only the sizes and layers available for this cake.
    </p>

    <?php if ($message !== ""): ?>

        <div class="message <?php echo $is_success ? "success" : "error"; ?>"
             role="<?php echo $is_success ? "status" : "alert"; ?>">

            <?php echo htmlspecialchars($message); ?>

        </div>

    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">

        <div class="form-group">

            <label for="cake_name">Cake Name</label>

            <input
                type="text"
                id="cake_name"
                name="cake_name"
                placeholder="e.g. Strawberry Dream"
                value="<?php echo htmlspecialchars($old_name); ?>"
                required>

        </div>

        <div class="form-group">

            <label for="category">Cake Category</label>

            <select id="category" name="category" required>

                <option value="">Select a category</option>

                <?php foreach ($allowed_categories as $cat): ?>

                    <option
                        value="<?php echo htmlspecialchars($cat); ?>"
                        <?php echo $old_category === $cat ? "selected" : ""; ?>>

                        <?php echo htmlspecialchars($cat); ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="form-group">

            <label for="flavor">Cake Flavor</label>

            <select id="flavor" name="flavor" required>

                <option value="">Select a flavor</option>

                <?php foreach ($allowed_flavors as $flavor_option): ?>

                    <option
                        value="<?php echo htmlspecialchars($flavor_option); ?>"
                        <?php echo $old_flavor === $flavor_option ? "selected" : ""; ?>>

                        <?php echo htmlspecialchars($flavor_option); ?>

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div
            class="form-group"
            id="custom-flavor-container"
            style="display: <?php echo $old_flavor === "Other" ? "block" : "none"; ?>;">

            <label for="custom_flavor">Custom Cake Flavor</label>

            <input
                type="text"
                id="custom_flavor"
                name="custom_flavor"
                maxlength="50"
                placeholder="Enter the cake flavor"
                value="<?php echo htmlspecialchars($old_custom_flavor); ?>"
                <?php echo $old_flavor === "Other" ? "required" : ""; ?>>

        </div>

        <div class="form-group">

            <label for="description">Description</label>

            <textarea
                id="description"
                name="description"
                placeholder="Describe the flavor, layers, and what makes this cake special"
                required><?php echo htmlspecialchars($old_description); ?></textarea>

        </div>

        <h2 class="section-title">
            Available Sizes, Layers & Prices
        </h2>

        <p class="options-note" id="option-help">
            Select a cake category first to see the available options.
        </p>

        <div id="options-container"></div>

        <div class="form-group">

            <label for="image">Cake Image</label>

            <div class="dropzone" id="dropzone">

                <div class="drop-hint">

                    <strong>Choose a Cake Photo</strong>

                    <p class="hint">
                        JPG, PNG, or WEBP, up to 5MB
                    </p>

                </div>

                <input
                    type="file"
                    id="image"
                    name="image"
                    accept=".jpg,.jpeg,.png,.webp"
                    required>

                <img id="preview" alt="Selected cake image preview">

            </div>

        </div>

        <button class="primary" type="submit">
            Save Cake
        </button>

    </form>

</div>

<script>

const category = document.getElementById('category');
const container = document.getElementById('options-container');
const help = document.getElementById('option-help');

const oldNames = <?php echo json_encode(
    $old_option_names,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
); ?>;

const oldPrices = <?php echo json_encode(
    $old_option_prices,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
); ?>;

/*
|--------------------------------------------------------------------------
| GET PREVIOUS PRICE
|--------------------------------------------------------------------------
*/

function oldPriceFor(name) {

    const i = oldNames.indexOf(name);

    return i >= 0 ? (oldPrices[i] || '') : '';

}

/*
|--------------------------------------------------------------------------
| CREATE LAYER OPTION
|--------------------------------------------------------------------------
*/

function addLayerChoice(card, sizeName, layer) {

    const name = sizeName + ' - ' + layer +
        (layer === 1 ? ' Layer' : ' Layers');

    const choice = document.createElement('div');
    choice.className = 'layer-choice';
    choice.dataset.layer = String(layer);

    const label = document.createElement('label');

    const check = document.createElement('input');
    check.type = 'checkbox';
    check.value = name;
    check.checked = oldNames.includes(name);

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
    input.value = oldPriceFor(name);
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
    remove.setAttribute('aria-label', 'Remove ' + name);
    remove.addEventListener('click', () => choice.remove());

    price.append(peso, input);
    choice.append(label, remove, hidden, price);
    choice.classList.toggle('selected', check.checked);
    card.append(choice);

    return choice;
}

/*
|--------------------------------------------------------------------------
| CREATE ROUND OR RECTANGULAR SIZE CARD
|--------------------------------------------------------------------------
*/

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
    h.textContent = (standardName ? standardName + ' — ' : '') + sizeName;

    const headingRight = document.createElement('div');
    headingRight.style.display = 'flex';
    headingRight.style.alignItems = 'center';
    headingRight.style.gap = '8px';

    const note = document.createElement('span');
    note.className = 'size-sub';
    note.textContent = 'Add the layers you offer';
    headingRight.append(note);

    if (isCustom) {
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'size-remove';
        remove.textContent = 'Remove size';
        remove.addEventListener('click', () => card.remove());
        headingRight.append(remove);
    }

    heading.append(h, headingRight);
    card.append(heading);

    const options = document.createElement('div');
    options.className = 'layer-options';
    card.append(options);

    const escapedSize = sizeName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const oldLayerPattern = new RegExp(
        '^' + escapedSize + ' - ([1-9][0-9]?) Layers?$'
    );

    const restoredLayers = oldNames
        .map(name => {
            const match = String(name).match(oldLayerPattern);
            return match ? Number(match[1]) : null;
        })
        .filter(layer => layer !== null);

    restoredLayers.sort((a, b) => a - b).forEach(layer => {
        if (!options.querySelector('[data-layer="' + layer + '"]')) {
            addLayerChoice(options, sizeName, layer);
        }
    });

    const layerControls = document.createElement('div');
    layerControls.className = 'add-layer-controls';

    const layerInput = document.createElement('input');
    layerInput.type = 'number';
    layerInput.min = '1';
    layerInput.max = '99';
    layerInput.step = '1';
    layerInput.placeholder = 'Enter layer (e.g. 3)';
    layerInput.setAttribute('aria-label', 'Specific number of layers for ' + sizeName);

    const addLayerButton = document.createElement('button');
    addLayerButton.type = 'button';
    addLayerButton.className = 'add-layer-button';
    addLayerButton.textContent = '+ Add Layer';

    function addSpecificLayer() {
        const layer = Number(layerInput.value);

        if (!Number.isInteger(layer) || layer < 1 || layer > 99) {
            alert('Please enter a layer number from 1 to 99.');
            layerInput.focus();
            return;
        }

        if (options.querySelector('[data-layer="' + layer + '"]')) {
            alert('This layer option is already added for this cake size.');
            layerInput.focus();
            return;
        }

        addLayerChoice(options, sizeName, layer);
        layerInput.value = '';
        layerInput.focus();
    }

    addLayerButton.addEventListener('click', addSpecificLayer);
    layerInput.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            addSpecificLayer();
        }
    });

    layerControls.append(layerInput, addLayerButton);
    card.append(layerControls);

    return card;
}

function buildRegular() {

    help.textContent =
        'Enter the specific layer numbers you offer, then select each option and set its price. You can add round or rectangular cake sizes below.';

    const sizes = [
        '6 inches',
        '8 inches',
        '10 inches'
    ];

    oldNames.forEach(name => {

        const roundMatch = String(name).match(
            /^([1-9][0-9]*(?:\.[0-9]+)?) inches - ([1-9][0-9]?) Layers?$/
        );

        const rectangleMatch = String(name).match(
            /^([1-9][0-9]*(?:\.[0-9]+)?) x ([1-9][0-9]*(?:\.[0-9]+)?) inches - ([1-9][0-9]?) Layers?$/
        );

        if (roundMatch) {

            const size = roundMatch[1] + ' inches';

            if (!sizes.includes(size)) {
                sizes.push(size);
            }

        } else if (rectangleMatch) {

            const size =
                rectangleMatch[1] + ' x ' +
                rectangleMatch[2] + ' inches';

            if (!sizes.includes(size)) {
                sizes.push(size);
            }

        }

    });

    sizes.forEach(sizeName => {

        const isStandard = [
            '6 inches',
            '8 inches',
            '10 inches'
        ].includes(sizeName);

        container.append(
            createRegularSizeCard(sizeName, !isStandard)
        );

    });

    const controls = document.createElement('div');
    controls.className = 'add-size-controls';

    const sizeInput = document.createElement('input');

    sizeInput.type = 'text';
    sizeInput.placeholder = 'Enter size (e.g. 12, 8x8, or 12x10)';
    sizeInput.setAttribute(
        'aria-label',
        'New cake size in inches'
    );

    const addButton = document.createElement('button');

    addButton.type = 'button';
    addButton.className = 'add-size-button';
    addButton.textContent = '+ Add New Size';

    function addCustomSize() {

        let rawSize = sizeInput.value.trim().toLowerCase();

        rawSize = rawSize.replace(/×/g, 'x');
        rawSize = rawSize.replace(/\s+/g, '');

        let formattedSize = '';

        const roundMatch = rawSize.match(
            /^([1-9][0-9]*(?:\.[0-9]+)?)$/
        );

        const rectangleMatch = rawSize.match(
            /^([1-9][0-9]*(?:\.[0-9]+)?)x([1-9][0-9]*(?:\.[0-9]+)?)$/
        );

        if (roundMatch) {

            const diameter = Number(roundMatch[1]);

            if (
                !Number.isFinite(diameter) ||
                diameter <= 0 ||
                diameter > 100
            ) {

                alert('Please enter a valid size between 1 and 100 inches.');
                sizeInput.focus();
                return;

            }

            formattedSize = diameter + ' inches';

        } else if (rectangleMatch) {

            const width = Number(rectangleMatch[1]);
            const length = Number(rectangleMatch[2]);

            if (
                !Number.isFinite(width) ||
                !Number.isFinite(length) ||
                width <= 0 ||
                length <= 0 ||
                width > 100 ||
                length > 100
            ) {

                alert('Please enter valid dimensions between 1 and 100 inches.');
                sizeInput.focus();
                return;

            }

            formattedSize = width + ' x ' + length + ' inches';

        } else {

            alert(
                'Invalid size format. Use examples like 12, 8x8, or 12x10.'
            );

            sizeInput.focus();
            return;

        }

        const exists = Array.from(
            container.querySelectorAll('.size-card[data-size]')
        ).some(card => card.dataset.size === formattedSize);

        if (exists) {

            alert('This cake size is already listed.');

            sizeInput.focus();
            return;

        }

        const newCard = createRegularSizeCard(
            formattedSize,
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

/*
|--------------------------------------------------------------------------
| BENTO CAKE OPTIONS
|--------------------------------------------------------------------------
*/

function buildBento() {

    help.textContent =
        'Bento Cakes are available in 4-inch and 5-inch sizes, single layer only. Select the sizes you offer and enter their prices.';

    [
        {
            name: '4 inches - 1 Layer',
            label: '4-inch Bento Cake',
            description: 'Small size · Single layer'
        },
        {
            name: '5 inches - 1 Layer',
            label: '5-inch Bento Cake',
            description: 'Larger size · Single layer'
        }
    ].forEach(option => {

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
        check.checked = oldNames.includes(option.name);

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
        input.value = oldPriceFor(option.name);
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

/*
|--------------------------------------------------------------------------
| CUPCAKE OPTIONS
|--------------------------------------------------------------------------
*/

function buildCupcakes() {

    help.textContent =
        'Choose the cupcake pack options you offer and enter a price for each selected pack.';

    ['6 Pieces', '12 Pieces', '24 Pieces'].forEach(name => {

        const row = document.createElement('div');
        row.className = 'cupcake-row';

        const left = document.createElement('div');

        const label = document.createElement('label');

        const check = document.createElement('input');
        check.type = 'checkbox';
        check.value = name;
        check.checked = oldNames.includes(name);
        check.style.marginRight = '8px';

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
        input.value = oldPriceFor(name);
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

/*
|--------------------------------------------------------------------------
| RENDER OPTIONS BASED ON CATEGORY
|--------------------------------------------------------------------------
*/

function renderOptions() {

    container.innerHTML = '';

    const val = category.value;

    if (!val) {

        help.textContent =
            'Select a cake category first to see the available size, layer, or pack options.';

        return;

    }

    if (val === 'Cupcakes') {

        buildCupcakes();

    } else if (val === 'Bento Cake') {

        buildBento();

    } else {

        buildRegular();

    }

}

category.addEventListener('change', renderOptions);

renderOptions();

/*
|--------------------------------------------------------------------------
| IMAGE PREVIEW
|--------------------------------------------------------------------------
*/

const imageInput = document.getElementById('image');
const dropzone = document.getElementById('dropzone');
const preview = document.getElementById('preview');

imageInput.addEventListener('change', () => {

    const file = imageInput.files && imageInput.files[0];

    if (!file) {

        preview.removeAttribute('src');
        dropzone.classList.remove('has-image');

        return;

    }

    const reader = new FileReader();

    reader.onload = event => {

        preview.src = event.target.result;
        dropzone.classList.add('has-image');

    };

    reader.readAsDataURL(file);

});

/*
|--------------------------------------------------------------------------
| CUSTOM FLAVOR FIELD
|--------------------------------------------------------------------------
*/

const flavorSelect = document.getElementById('flavor');
const customFlavorContainer = document.getElementById('custom-flavor-container');
const customFlavorInput = document.getElementById('custom_flavor');

function toggleCustomFlavor() {

    const isOther = flavorSelect.value === 'Other';

    customFlavorContainer.style.display = isOther ? 'block' : 'none';
    customFlavorInput.required = isOther;

    if (!isOther) {
        customFlavorInput.value = '';
    }
}

flavorSelect.addEventListener('change', toggleCustomFlavor);

toggleCustomFlavor();

</script>

</body>
</html>