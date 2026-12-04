<?php
session_start();
require_once "../database.php";

if (!isset($_SESSION["admin_id"])) {
    header("Location: login.php");
    exit();
}

/* CSRF TOKEN */
if (empty($_SESSION["archive_csrf"])) {
    $_SESSION["archive_csrf"] = bin2hex(random_bytes(32));
}

$message = "";
$message_type = "success";

/* ==========================================
   RESTORE REGULAR ORDER
========================================== */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["restore_order"])) {
    if (!hash_equals($_SESSION["archive_csrf"], $_POST["csrf_token"] ?? "")) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";
    } else {
        $order_id = (int)($_POST["order_id"] ?? 0);

        if ($order_id > 0) {
            $stmt = $conn->prepare("
                UPDATE orders
                SET archived_at = NULL
                WHERE id = ?
                AND archived_at IS NOT NULL
                AND admin_removed_at IS NULL
            ");
            $stmt->bind_param("i", $order_id);
            $stmt->execute();

            if ($stmt->affected_rows > 0) {
                $message = "Order #{$order_id} restored successfully.";
            } else {
                $message = "Order not found or already restored.";
                $message_type = "error";
            }
            $stmt->close();
        } else {
            $message = "Invalid order ID.";
            $message_type = "error";
        }
    }
}

/* ==========================================
   RESTORE CUSTOM CAKE REQUEST
========================================== */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["restore_custom_request"])) {
    if (!hash_equals($_SESSION["archive_csrf"], $_POST["csrf_token"] ?? "")) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";
    } else {
        $request_id = (int)($_POST["request_id"] ?? 0);

        if ($request_id > 0) {
            $stmt = $conn->prepare("
                UPDATE custom_cake_requests
                SET archived_at = NULL
                WHERE id = ?
                AND archived_at IS NOT NULL
                AND admin_removed_at IS NULL
            ");
            $stmt->bind_param("i", $request_id);
            $stmt->execute();

            if ($stmt->affected_rows > 0) {
                $message = "Custom cake request #{$request_id} restored successfully.";
            } else {
                $message = "Request not found or already restored.";
                $message_type = "error";
            }
            $stmt->close();
        } else {
            $message = "Invalid request ID.";
            $message_type = "error";
        }
    }
}

/* ==========================================
   PERMANENT DELETE REGULAR ORDER
   Also deletes its uploaded GCash proof
========================================== */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["permanent_delete_order"])) {
    if (!hash_equals($_SESSION["archive_csrf"], $_POST["csrf_token"] ?? "")) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";
    } else {
        $order_id = (int)($_POST["order_id"] ?? 0);

        if ($order_id > 0) {
            try {
                /* GET PAYMENT PROOF PATH BEFORE DELETING THE ORDER */
                $proof_stmt = $conn->prepare("
                    SELECT payment_proof
                    FROM orders
                    WHERE id = ?
                    AND archived_at IS NOT NULL
                    AND admin_removed_at IS NULL
                    AND order_status IN ('Completed', 'Cancelled')
                    LIMIT 1
                ");
                $proof_stmt->bind_param("i", $order_id);
                $proof_stmt->execute();
                $proof_result = $proof_stmt->get_result();
                $order_data = $proof_result->fetch_assoc();
                $proof_stmt->close();

                if (!$order_data) {
                    $message = "Order could not be permanently deleted. It may not be archived or its status is not Completed or Cancelled.";
                    $message_type = "error";
                } else {
                    $payment_proof = trim((string)($order_data["payment_proof"] ?? ""));

                    /* DELETE DATABASE RECORD */
                    $delete_stmt = $conn->prepare("
                        DELETE FROM orders
                        WHERE id = ?
                        AND archived_at IS NOT NULL
                        AND admin_removed_at IS NULL
                        AND order_status IN ('Completed', 'Cancelled')
                    ");
                    $delete_stmt->bind_param("i", $order_id);
                    $delete_stmt->execute();
                    $deleted = $delete_stmt->affected_rows > 0;
                    $delete_stmt->close();

                    if ($deleted) {
                        $proof_deleted = true;

                        /*
                         * payment_proof stores a project-relative path such as:
                         * assets/images/payment_proofs/payment_1_regular_17_xxxx.jpg
                         */
                        if ($payment_proof !== "") {
                            $project_root = realpath(__DIR__ . "/..");
                            $proof_folder = realpath(__DIR__ . "/../assets/images/payment_proofs");

                            $relative_path = str_replace("\\", "/", $payment_proof);
                            $expected_prefix = "assets/images/payment_proofs/";

                            /* Only allow files inside the payment_proofs folder */
                            if (
                                $project_root !== false &&
                                $proof_folder !== false &&
                                strpos($relative_path, $expected_prefix) === 0 &&
                                strpos($relative_path, "..") === false
                            ) {
                                $proof_path = realpath(
                                    $project_root . DIRECTORY_SEPARATOR .
                                    str_replace("/", DIRECTORY_SEPARATOR, $relative_path)
                                );

                                $allowed_prefix = rtrim($proof_folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

                                if (
                                    $proof_path !== false &&
                                    strpos($proof_path, $allowed_prefix) === 0 &&
                                    is_file($proof_path)
                                ) {
                                    $proof_deleted = unlink($proof_path);
                                }
                            } else {
                                $proof_deleted = false;
                            }
                        }

                        if ($proof_deleted) {
                            $message = "Order #{$order_id} and its uploaded payment proof were permanently deleted.";
                        } else {
                            $message = "Order #{$order_id} was permanently deleted, but its payment proof image could not be removed. Please check assets/images/payment_proofs/.";
                            $message_type = "error";
                        }
                    } else {
                        $message = "Order could not be permanently deleted.";
                        $message_type = "error";
                    }
                }
            } catch (Throwable $e) {
                $message = "Unable to permanently delete this order. It may be connected to other records.";
                $message_type = "error";
            }
        } else {
            $message = "Invalid order ID.";
            $message_type = "error";
        }
    }
}

/* ==========================================
   PERMANENT DELETE CUSTOM CAKE REQUEST
   Also deletes its design image and GCash payment proof
========================================== */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["permanent_delete_custom_request"])) {
    if (!hash_equals($_SESSION["archive_csrf"], $_POST["csrf_token"] ?? "")) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";
    } else {
        $request_id = (int)($_POST["request_id"] ?? 0);

        if ($request_id > 0) {
            try {
                $image_stmt = $conn->prepare("
                    SELECT design_image, payment_proof
                    FROM custom_cake_requests
                    WHERE id = ?
                    AND archived_at IS NOT NULL
                    AND admin_removed_at IS NULL
                    AND request_status IN ('Completed', 'Cancelled')
                    LIMIT 1
                ");
                $image_stmt->bind_param("i", $request_id);
                $image_stmt->execute();
                $image_result = $image_stmt->get_result();
                $request_data = $image_result->fetch_assoc();
                $image_stmt->close();

                if (!$request_data) {
                    $message = "Request could not be permanently deleted. It may not be archived or its status is not Completed or Cancelled.";
                    $message_type = "error";
                } else {
                    $design_image = trim((string)($request_data["design_image"] ?? ""));
                    $payment_proof = trim((string)($request_data["payment_proof"] ?? ""));

                    $delete_stmt = $conn->prepare("
                        DELETE FROM custom_cake_requests
                        WHERE id = ?
                        AND archived_at IS NOT NULL
                        AND admin_removed_at IS NULL
                        AND request_status IN ('Completed', 'Cancelled')
                    ");
                    $delete_stmt->bind_param("i", $request_id);
                    $delete_stmt->execute();
                    $deleted = $delete_stmt->affected_rows > 0;
                    $delete_stmt->close();

                    if ($deleted) {
                        $design_deleted = true;
                        $proof_deleted = true;

                        /* DELETE CUSTOM REQUEST DESIGN IMAGE SAFELY */
                        if ($design_image !== "") {
                            $design_folder = realpath(__DIR__ . "/../assets/images/custom_requests");
                            $design_filename = basename(str_replace("\\", "/", $design_image));

                            if ($design_folder !== false && $design_filename !== "" && $design_filename !== "." && $design_filename !== "..") {
                                $design_path = realpath($design_folder . DIRECTORY_SEPARATOR . $design_filename);
                                $design_prefix = rtrim($design_folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

                                if ($design_path !== false && strpos($design_path, $design_prefix) === 0 && is_file($design_path)) {
                                    $design_deleted = unlink($design_path);
                                } elseif ($design_path === false) {
                                    // The file is already missing; the database record is still deleted.
                                    $design_deleted = true;
                                } else {
                                    $design_deleted = false;
                                }
                            } else {
                                $design_deleted = false;
                            }
                        }

                        /* DELETE CUSTOM REQUEST GCASH PAYMENT PROOF SAFELY */
                        if ($payment_proof !== "") {
                            $project_root = realpath(__DIR__ . "/..");
                            $proof_folder = realpath(__DIR__ . "/../assets/images/payment_proofs");
                            $relative_path = str_replace("\\", "/", $payment_proof);
                            $expected_prefix = "assets/images/payment_proofs/";

                            if (
                                $project_root !== false &&
                                $proof_folder !== false &&
                                strpos($relative_path, $expected_prefix) === 0 &&
                                strpos($relative_path, "..") === false
                            ) {
                                $proof_path = realpath(
                                    $project_root . DIRECTORY_SEPARATOR .
                                    str_replace("/", DIRECTORY_SEPARATOR, $relative_path)
                                );
                                $proof_prefix = rtrim($proof_folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

                                if ($proof_path !== false && strpos($proof_path, $proof_prefix) === 0 && is_file($proof_path)) {
                                    $proof_deleted = unlink($proof_path);
                                } elseif ($proof_path === false) {
                                    // The file is already missing; the database record is still deleted.
                                    $proof_deleted = true;
                                } else {
                                    $proof_deleted = false;
                                }
                            } else {
                                $proof_deleted = false;
                            }
                        }

                        if ($design_deleted && $proof_deleted) {
                            $message = "Custom cake request #{$request_id}, its design image, and its payment proof were permanently deleted.";
                        } elseif (!$design_deleted && !$proof_deleted) {
                            $message = "Custom cake request #{$request_id} was deleted, but its design image and payment proof could not both be removed. Please check the custom_requests and payment_proofs folders.";
                            $message_type = "error";
                        } elseif (!$design_deleted) {
                            $message = "Custom cake request #{$request_id} and its payment proof were deleted, but its design image could not be removed. Please check assets/images/custom_requests/.";
                            $message_type = "error";
                        } else {
                            $message = "Custom cake request #{$request_id} and its design image were deleted, but its payment proof could not be removed. Please check assets/images/payment_proofs/.";
                            $message_type = "error";
                        }
                    } else {
                        $message = "Request could not be permanently deleted.";
                        $message_type = "error";
                    }
                }
            } catch (Throwable $e) {
                $message = "Unable to permanently delete this custom cake request. Please check its database relationships and image column.";
                $message_type = "error";
            }
        } else {
            $message = "Invalid request ID.";
            $message_type = "error";
        }
    }
}

/* ==========================================
   SEARCH
========================================== */
$search = trim($_GET["search"] ?? "");
$search_like = "%" . $search . "%";

/* ==========================================
   FETCH ARCHIVED REGULAR ORDERS
========================================== */
$orders = [];

$order_sql = "
    SELECT
        orders.*,
        COALESCE(cake_options.cake_name, orders.cake_name_snapshot) AS cake_name,
        COALESCE(cake_sizes.size_name, orders.cake_size_snapshot) AS size_name,
        COALESCE(
            NULLIF(TRIM(customers.full_name), ''),
            NULLIF(TRIM(CONCAT_WS(' ', customers.first_name, customers.last_name)), ''),
            NULLIF(TRIM(orders.customer_name), ''),
            CONCAT('Customer ID: ', orders.customer_id)
        ) AS display_customer_name
    FROM orders
    LEFT JOIN cake_options ON orders.cake_id = cake_options.id
    LEFT JOIN cake_sizes ON orders.cake_size_id = cake_sizes.id
    LEFT JOIN customers ON orders.customer_id = customers.id
    WHERE orders.archived_at IS NOT NULL
    AND orders.admin_removed_at IS NULL
";

if ($search !== "") {
    $order_sql .= "
        AND (
            CAST(orders.id AS CHAR) LIKE ?
            OR CAST(orders.customer_id AS CHAR) LIKE ?
            OR COALESCE(
                NULLIF(TRIM(customers.full_name), ''),
                NULLIF(TRIM(CONCAT_WS(' ', customers.first_name, customers.last_name)), ''),
                NULLIF(TRIM(orders.customer_name), '')
            ) LIKE ?
            OR COALESCE(cake_options.cake_name, orders.cake_name_snapshot) LIKE ?
        )
    ";
}

$order_sql .= " ORDER BY orders.archived_at DESC";

$stmt = $conn->prepare($order_sql);

if ($search !== "") {
    $stmt->bind_param(
        "ssss",
        $search_like,
        $search_like,
        $search_like,
        $search_like
    );
}

$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $orders[] = $row;
}

$stmt->close();

/* ==========================================
   FETCH ARCHIVED CUSTOM CAKE REQUESTS
========================================== */
$custom_requests = [];

$custom_sql = "
    SELECT
        custom_cake_requests.*,
        COALESCE(
            NULLIF(TRIM(customers.full_name), ''),
            NULLIF(TRIM(CONCAT_WS(' ', customers.first_name, customers.last_name)), ''),
            CONCAT('Customer ID: ', custom_cake_requests.customer_id)
        ) AS display_customer_name
    FROM custom_cake_requests
    LEFT JOIN customers
        ON custom_cake_requests.customer_id = customers.id
    WHERE custom_cake_requests.archived_at IS NOT NULL
    AND custom_cake_requests.admin_removed_at IS NULL
";

if ($search !== "") {
    $custom_sql .= "
        AND (
            CAST(custom_cake_requests.id AS CHAR) LIKE ?
            OR CAST(custom_cake_requests.customer_id AS CHAR) LIKE ?
            OR COALESCE(
                NULLIF(TRIM(customers.full_name), ''),
                NULLIF(TRIM(CONCAT_WS(' ', customers.first_name, customers.last_name)), '')
            ) LIKE ?
        )
    ";
}

$custom_sql .= " ORDER BY custom_cake_requests.archived_at DESC";

$stmt = $conn->prepare($custom_sql);

if ($search !== "") {
    $stmt->bind_param(
        "sss",
        $search_like,
        $search_like,
        $search_like
    );
}

$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $custom_requests[] = $row;
}

$stmt->close();

/* ==========================================
   COUNTS
========================================== */
$regular_count = count($orders);
$custom_count = count($custom_requests);
$total_archived = $regular_count + $custom_count;

/* ==========================================
   HELPER FUNCTIONS
========================================== */
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function get_first_value(array $row, array $keys, $default = "—") {
    foreach ($keys as $key) {
        if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== "") {
            return $row[$key];
        }
    }
    return $default;
}

function format_money($value) {
    if ($value === "—" || $value === null || $value === "") {
        return "—";
    }
    if (is_numeric($value)) {
        return "₱" . number_format((float)$value, 2);
    }
    return e($value);
}

function display_order_details(array $row, $is_custom = false) {
    $details = [];

    if ($is_custom) {
        $possible_fields = [
            "Design" => ["design_description", "description", "cake_description", "custom_design", "design"],
            "Size" => ["size", "cake_size", "size_name"],
            "Flavor" => ["flavor", "cake_flavor"],
            "Quantity" => ["quantity", "qty"],
            "Quoted Price" => ["quoted_price", "quote_price", "total_price", "price"]
        ];
    } else {
        $possible_fields = [
            "Cake" => ["cake_name", "item_name", "product_name", "name"],
            "Size" => ["size_name", "cake_size", "size"],
            "Flavor" => ["flavor", "cake_flavor"],
            "Quantity" => ["quantity", "qty"],
            "Total" => ["total_amount", "total_price", "amount", "grand_total"]
        ];
    }

    foreach ($possible_fields as $label => $keys) {
        $value = get_first_value($row, $keys, "");
        if ($value !== "") {
            $details[] = "<span><b>" . e($label) . ":</b> " . e($value) . "</span>";
        }
    }

    return $details ? implode("", $details) : "<span>Additional details are unavailable.</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Archived Orders | CakeCraft Admin</title>
<link rel="stylesheet" href="../assets/css/brand-system.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700;800&display=swap');

:root {
    --bg:#fffaf7; --bg-soft:#f7eeea; --bg-tint:#f4e5df; --blush-mist:#f9e2d8;
    --rose-blush:#ecd4cb; --rose-petal:#d89792; --surface:#fff; --surface-warm:#fff6f2;
    --glass-bg:rgba(255,255,255,.48); --glass-bg-mid:rgba(255,252,250,.62);
    --glass-bg-strong:rgba(255,254,253,.74); --glass-blush:rgba(249,226,216,.56);
    --glass-border:rgba(255,255,255,.9); --glass-edge:rgba(196,124,120,.24);
    --ink:#3b2724; --ink-deep:#2a1a17; --ink-soft:#6f5d57; --rose:#c47c78;
    --rose-deep:#a65a56; --rose-darker:#8c4845; --craft-color:#a65a56;
    --line:#efe0da; --line-soft:#f5e8e2; --line-glow:rgba(196,124,120,.54);
    --glow-card:0 22px 48px rgba(59,39,36,.12),0 0 30px rgba(196,124,120,.22),inset 0 1.5px 0 rgba(255,255,255,.98);
    --glow-btn:0 12px 26px rgba(166,90,86,.3),0 0 20px rgba(216,151,146,.38),inset 0 1px 0 rgba(255,255,255,.52);
    --glow-focus:0 0 0 3.5px rgba(196,124,120,.24),0 6px 16px rgba(166,90,86,.15);
    --brand-green:#365f41; --brand-red:#963f3b;
    --brand-shadow:0 12px 32px rgba(59,39,36,.07),0 0 20px rgba(196,124,120,.12),inset 0 1.5px 0 rgba(255,255,255,.92);
    --ease:cubic-bezier(.22,.7,.2,1);
}
@keyframes ccPanelRise {
    from {opacity:0;transform:translateY(12px)}
    to {opacity:1;transform:translateY(0)}
}
*,*::before,*::after {box-sizing:border-box}
body {
    position:relative;margin:0;min-height:100vh;
    background:
        radial-gradient(circle at 10% 12%,rgba(249,226,216,.88),transparent 40%),
        radial-gradient(circle at 90% 18%,rgba(216,151,146,.28),transparent 44%),
        radial-gradient(circle at 80% 62%,rgba(249,226,216,.72),transparent 42%),
        radial-gradient(circle at 15% 82%,rgba(236,212,203,.72),transparent 44%),
        var(--bg);
    color:var(--ink);font-family:'DM Sans',system-ui,sans-serif;font-size:16px;line-height:1.6;
    -webkit-font-smoothing:antialiased;overflow-x:hidden;
}
body::before,
body::after {
    content:"";position:fixed;border-radius:50%;pointer-events:none;z-index:0;
}
body::before {
    top:14vh;left:-12vw;width:42vw;height:42vw;
    background:radial-gradient(circle,rgba(216,151,146,.24) 0%,rgba(249,226,216,.45) 55%,transparent 75%);
}
body::after {
    bottom:-14vh;right:-10vw;width:46vw;height:46vw;
    background:radial-gradient(circle,rgba(249,226,216,.85) 0%,rgba(216,151,146,.22) 60%,transparent 78%);
}
header,
main {position:relative;z-index:1}
:focus-visible {outline:none;box-shadow:var(--glow-focus);border-radius:6px}

/* FROSTED GLASS HEADER */
header {
    position:sticky;top:0;z-index:20;display:flex;align-items:center;justify-content:space-between;
    gap:18px;flex-wrap:wrap;padding:14px 5%;
    background:linear-gradient(180deg,rgba(255,252,250,.74) 0%,rgba(255,246,242,.62) 100%);
    border-bottom:1px solid rgba(255,255,255,.85);
    box-shadow:0 10px 30px rgba(59,39,36,.07),inset 0 -1px 0 rgba(196,124,120,.18),inset 0 1px 0 rgba(255,255,255,.9);
    backdrop-filter:blur(22px) saturate(160%);-webkit-backdrop-filter:blur(22px) saturate(160%);
}
.brand-wrap {display:flex;align-items:center;gap:12px}
.brand {
    display:inline-flex;align-items:center;gap:10px;color:var(--ink-deep);
    font-family:'Playfair Display',Georgia,serif;font-size:24px;font-weight:800;line-height:1;
    text-decoration:none;transition:transform .26s var(--ease)
}
.brand:hover {transform:translateY(-1px)}
.brand-icon {
    width:38px;height:38px;border-radius:12px;background:linear-gradient(145deg,rgba(255,255,255,.92),var(--glass-blush));
    backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);
    border:1px solid var(--glass-border);color:var(--craft-color);display:inline-flex;
    align-items:center;justify-content:center;flex-shrink:0;
    box-shadow:0 6px 14px rgba(166,90,86,.14),inset 0 1.5px 0 rgba(255,255,255,.98);
    transition:all .26s var(--ease)
}
.brand:hover .brand-icon {border-color:rgba(255,255,255,.98);box-shadow:0 0 18px rgba(196,124,120,.28),inset 0 1.5px 0 rgba(255,255,255,1);transform:scale(1.04)}
.brand-icon svg {width:18px;height:18px}
.brand-name span.brand-craft {color:var(--craft-color)}
.admin-badge {
    display:inline-flex;align-items:center;padding:4px 12px;border:1px solid var(--glass-border);
    border-radius:999px;background:linear-gradient(135deg,rgba(255,255,255,.78),var(--glass-blush));
    backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);
    color:var(--rose-deep);font-size:11px;font-weight:700;letter-spacing:.05em;
    box-shadow:0 3px 10px rgba(166,90,86,.1),inset 0 1px 0 rgba(255,255,255,.95)
}
.header-links {display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.header-links a {
    display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:8px 18px;
    border:1.5px solid rgba(255,255,255,.88);outline:1px solid rgba(196,124,120,.34);outline-offset:-1px;
    border-radius:999px;color:var(--ink);background:rgba(255,255,255,.56);
    backdrop-filter:blur(12px) saturate(140%);-webkit-backdrop-filter:blur(12px) saturate(140%);
    font-size:13px;font-weight:700;text-decoration:none;
    box-shadow:0 4px 14px rgba(59,39,36,.05),inset 0 1px 0 rgba(255,255,255,.95);transition:all .24s var(--ease)
}
.header-links a:hover {
    border-color:rgba(255,255,255,.98);outline-color:var(--rose);background:rgba(249,226,216,.78);color:var(--rose-darker);
    box-shadow:0 6px 18px rgba(196,124,120,.24),inset 0 1px 0 rgba(255,255,255,1);transform:translateY(-1px)
}
main {width:min(1200px,92%);margin:34px auto 52px}
.page-heading {margin-bottom:24px}
h1,.section-title {color:var(--ink-deep);font-family:'Playfair Display',Georgia,serif;font-weight:700}
h1 {margin:0 0 6px;font-size:clamp(27px,3vw,34px);line-height:1.25}
.subtitle {max-width:760px;margin:0;color:var(--ink-soft);font-size:14.5px}

/* GLASS NOTICE BANNER */
.notice {
    margin:0 0 20px;padding:13px 16px;border:1px solid rgba(255,255,255,.9);border-radius:16px;
    background:linear-gradient(135deg,rgba(238,247,239,.84),rgba(226,241,228,.76));
    outline:1px solid rgba(88,145,102,.28);outline-offset:-1px;
    backdrop-filter:blur(16px) saturate(145%);-webkit-backdrop-filter:blur(16px) saturate(145%);
    color:var(--brand-green);font-size:14px;font-weight:600;box-shadow:var(--brand-shadow);
    animation:ccPanelRise .4s var(--ease) both
}
.notice.error {
    background:linear-gradient(135deg,rgba(252,240,238,.86),rgba(248,226,223,.78));
    outline:1px solid rgba(182,82,76,.28);outline-offset:-1px;color:var(--brand-red)
}

/* GLASS STAT CARDS */
.stats {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin-bottom:24px}
.stat {
    min-width:0;padding:20px 22px;border:1px solid var(--glass-border);outline:1px solid var(--glass-edge);outline-offset:-1px;
    border-radius:18px;background:radial-gradient(circle at 92% 14%,rgba(249,226,216,.68),transparent 48%),
    linear-gradient(160deg,var(--glass-bg-strong) 0%,var(--glass-bg) 58%,var(--glass-blush) 100%);
    backdrop-filter:blur(20px) saturate(150%);-webkit-backdrop-filter:blur(20px) saturate(150%);
    box-shadow:var(--brand-shadow);animation:ccPanelRise .5s var(--ease) both;
    transition:transform .26s var(--ease),box-shadow .26s var(--ease),border-color .26s var(--ease)
}
.stat:hover {transform:translateY(-3px);border-color:rgba(255,255,255,.98);box-shadow:var(--glow-card)}
.stat .label {color:var(--ink-soft);font-size:12.5px;font-weight:600}
.stat .number {
    margin-top:4px;color:var(--rose-deep);font-family:'Playfair Display',Georgia,serif;
    font-size:30px;font-weight:700;line-height:1.25;font-variant-numeric:tabular-nums
}

/* GLASS TOOLBAR */
.toolbar {
    display:flex;gap:10px;flex-wrap:wrap;margin-bottom:28px;padding:15px;border:1px solid var(--glass-border);
    outline:1px solid var(--glass-edge);outline-offset:-1px;border-radius:18px;
    background:linear-gradient(160deg,var(--glass-bg-strong) 0%,var(--glass-bg-mid) 100%);
    backdrop-filter:blur(18px) saturate(150%);-webkit-backdrop-filter:blur(18px) saturate(150%);
    box-shadow:var(--brand-shadow)
}
.toolbar input {
    flex:1;min-width:220px;min-height:43px;padding:10px 14px;border:1px solid rgba(255,255,255,.88);
    outline:1px solid rgba(196,124,120,.24);outline-offset:-1px;border-radius:12px;
    background:rgba(255,255,255,.66);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);
    box-shadow:inset 0 1px 0 rgba(255,255,255,.92);color:var(--ink);font:inherit;font-size:14px;
    transition:all .22s var(--ease)
}
.toolbar input:hover {background:rgba(255,255,255,.8);border-color:rgba(255,255,255,.96)}
.toolbar input:focus {border-color:var(--rose);background:rgba(255,255,255,.92);box-shadow:var(--glow-focus)}
.btn {
    display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:9px 18px;
    border:0;border-radius:999px;cursor:pointer;font-family:'DM Sans',system-ui,sans-serif;
    font-size:13px;font-weight:700;line-height:1.3;text-decoration:none;transition:all .24s var(--ease)
}
.btn:hover {transform:translateY(-1.5px)}
.btn-primary {
    background:linear-gradient(135deg,rgba(196,124,120,.92),rgba(166,90,86,.96));
    backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);
    border:1px solid rgba(255,255,255,.54);color:#fff;
    box-shadow:0 8px 18px rgba(166,90,86,.22),inset 0 1.5px 0 rgba(255,255,255,.5)
}
.btn-primary:hover {background:linear-gradient(135deg,var(--rose-deep),var(--rose-darker));border-color:rgba(255,255,255,.78);box-shadow:var(--glow-btn)}
.btn-secondary {
    background:rgba(255,255,255,.62);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);
    color:var(--ink);border:1px solid rgba(255,255,255,.9);outline:1px solid rgba(196,124,120,.28);outline-offset:-1px;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.95)
}
.btn-secondary:hover {background:rgba(249,226,216,.78);border-color:rgba(255,255,255,.98);outline-color:var(--rose)}
.btn-restore {
    background:linear-gradient(135deg,rgba(238,247,239,.86),rgba(226,241,228,.78));
    backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);
    color:var(--brand-green);border:1px solid rgba(255,255,255,.9);outline:1px solid rgba(54,95,65,.24);outline-offset:-1px;
    box-shadow:0 4px 12px rgba(54,95,65,.08),inset 0 1px 0 rgba(255,255,255,.9)
}
.btn-restore:hover {background:rgba(220,236,220,.92);box-shadow:0 6px 16px rgba(54,95,65,.16)}
.btn-delete {
    background:linear-gradient(135deg,rgba(252,240,238,.86),rgba(248,226,223,.78));
    backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);
    color:var(--brand-red);border:1px solid rgba(255,255,255,.9);outline:1px solid rgba(150,63,59,.28);outline-offset:-1px;
    box-shadow:0 4px 12px rgba(150,63,59,.08),inset 0 1px 0 rgba(255,255,255,.9)
}
.btn-delete:hover {background:rgba(243,217,214,.92);border-color:rgba(255,255,255,.98);outline-color:var(--brand-red);box-shadow:0 6px 16px rgba(150,63,59,.2)}
.section-title {margin:28px 0 14px;font-size:23px;line-height:1.3}
.cards {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}

/* LAYERED GLASS ARCHIVED ORDER CARDS */
.card {
    min-width:0;padding:19px;border:1px solid var(--glass-border);outline:1px solid var(--glass-edge);outline-offset:-1px;
    border-radius:18px;background:radial-gradient(circle at 92% 14%,rgba(249,226,216,.68),transparent 46%),
    linear-gradient(160deg,var(--glass-bg-strong) 0%,var(--glass-bg) 58%,var(--glass-blush) 100%);
    backdrop-filter:blur(20px) saturate(150%);-webkit-backdrop-filter:blur(20px) saturate(150%);
    box-shadow:var(--brand-shadow);animation:ccPanelRise .55s var(--ease) both;
    transition:transform .26s var(--ease),border-color .26s var(--ease),box-shadow .26s var(--ease),background .26s var(--ease)
}
.card:hover {
    transform:translateY(-3px);
    background:radial-gradient(circle at 92% 14%,rgba(249,226,216,.84),transparent 50%),
    linear-gradient(160deg,rgba(255,255,255,.84) 0%,var(--glass-bg-mid) 58%,rgba(249,226,216,.64) 100%);
    border-color:rgba(255,255,255,.98);box-shadow:var(--glow-card)
}
.card-head {display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.card h3 {
    margin:0;color:var(--ink-deep);font-family:'Playfair Display',Georgia,serif;
    font-size:18px;font-weight:700;line-height:1.4;overflow-wrap:anywhere
}
.tag {
    display:inline-flex;flex:0 0 auto;align-items:center;padding:5px 12px;border-radius:999px;
    background:linear-gradient(135deg,rgba(255,255,255,.76),rgba(249,226,216,.72));
    backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);
    border:1px solid rgba(255,255,255,.94);outline:1px solid rgba(196,124,120,.26);outline-offset:-1px;
    color:var(--rose-darker);font-size:11px;font-weight:700;line-height:1.4;text-transform:capitalize;
    box-shadow:inset 0 1px 0 rgba(255,255,255,.96)
}
.tag.status-completed {background:rgba(237,245,237,.84);outline-color:rgba(54,95,65,.24);color:var(--brand-green)}
.tag.status-cancelled {background:rgba(249,233,231,.84);outline-color:rgba(150,63,59,.24);color:var(--brand-red)}
.meta {display:grid;gap:7px;margin:12px 0;color:var(--ink-soft);font-size:13.5px;overflow-wrap:anywhere}
.meta b,.details b {color:var(--ink-deep);font-weight:700}
.details {
    display:flex;flex-direction:column;gap:6px;margin:11px 0 0;padding:12px 14px;
    border:1px solid rgba(255,255,255,.88);outline:1px solid rgba(196,124,120,.2);outline-offset:-1px;
    border-radius:14px;background:rgba(255,255,255,.56);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);
    box-shadow:inset 0 1px 0 rgba(255,255,255,.94);
    color:var(--ink-soft);font-size:13px;overflow-wrap:anywhere
}
.card-footer {
    display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
    margin-top:14px;padding-top:13px;border-top:1px solid rgba(255,255,255,.82);
    box-shadow:inset 0 1px 0 rgba(196,124,120,.16)
}
.card-actions {display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.card-actions form {margin:0}
.archived-date {color:var(--ink-soft);font-size:11.5px}
.empty {
    padding:30px 20px;border:1px solid rgba(255,255,255,.9);outline:1px dashed rgba(196,124,120,.45);outline-offset:-6px;
    border-radius:18px;background:linear-gradient(160deg,rgba(255,255,255,.72),rgba(249,226,216,.56));
    backdrop-filter:blur(18px) saturate(145%);-webkit-backdrop-filter:blur(18px) saturate(145%);
    box-shadow:var(--brand-shadow),inset 0 1.5px 0 rgba(255,255,255,.95);
    color:var(--ink-soft);font-size:14px;text-align:center
}
@media(max-width:760px) {
    header {padding:14px 4%}
    main {width:92%;margin-top:27px}
    .stats {grid-template-columns:1fr;gap:10px}
    .stat {padding:15px 17px}
    .stat .number {font-size:25px}
    .cards {grid-template-columns:1fr}
}
@media(max-width:480px) {
    .brand {font-size:21px}
    .header-links {width:100%}
    .header-links a {flex:1}
    .toolbar {padding:11px}
    .toolbar input {min-width:100%}
    .toolbar .btn {flex:1}
    .card {padding:15px}
    .card-head {flex-wrap:wrap}
    .card-footer {align-items:flex-start}
    .card-actions {width:100%}
    .card-actions form {flex:1}
    .card-actions .btn {width:100%}
}
@media(prefers-reduced-motion:reduce) {
    *,*::before,*::after {animation:none!important;transition-duration:.01ms!important}
}
</style>
</head>
<body>
<header>
    <div class="brand-wrap">
        <a class="brand" href="dashboard.php" aria-label="CakeCraft Admin Dashboard">
            <span class="brand-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3v3" />
                    <path d="M12 6c-1.1 0-2 .7-2 1.6.2.5.2.9.5 1.4" />
                    <path d="M5 12h14a2 2 0 0 1 2 2v5H3v-5a2 2 0 0 1 2-2Z" />
                    <path d="M3 16c1.5 0 2.5-1 4-1s2.5 1 4 1 2.5-1 4-1 2.5 1 4 1 2-.5 2-1" />
                    <path d="M3 19h18" />
                </svg>
            </span>
            <span class="brand-name">Cake<span class="brand-craft">Craft</span></span>
        </a>
        <span class="admin-badge">ADMIN</span>
    </div>
    <nav class="header-links" aria-label="Admin navigation">
        <a href="orders.php">Manage Orders</a>
        <a href="dashboard.php">Dashboard</a>
    </nav>
</header>

<main>
    <div class="page-heading">
        <h1>Archived Orders</h1>
        <p class="subtitle">
            View archived regular orders and custom cake requests.
            Restore an item to return it to Manage Orders, or permanently delete it.
            Uploaded payment proof images and custom request design images will also be deleted when permanently deleting an order or request.
        </p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="notice <?= $message_type === "error" ? "error" : "" ?>" role="status">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <section class="stats" aria-label="Archive summary">
        <div class="stat">
            <div class="label">Total Archived</div>
            <div class="number"><?= $total_archived ?></div>
        </div>
        <div class="stat">
            <div class="label">Regular Orders</div>
            <div class="number"><?= $regular_count ?></div>
        </div>
        <div class="stat">
            <div class="label">Custom Cake Requests</div>
            <div class="number"><?= $custom_count ?></div>
        </div>
    </section>

    <form class="toolbar" method="GET" role="search">
        <input type="text" name="search" value="<?= e($search) ?>"
            placeholder="Search by order ID or customer name..." aria-label="Search by order ID or customer name">
        <button class="btn btn-primary" type="submit">Search</button>
        <?php if ($search !== ""): ?>
            <a class="btn btn-secondary" href="archive_orders.php">Clear</a>
        <?php endif; ?>
    </form>

    <h2 class="section-title">Regular Orders</h2>
    <?php if (!$orders): ?>
        <div class="empty">No archived regular orders found.</div>
    <?php else: ?>
        <div class="cards">
        <?php foreach ($orders as $order):
            $order_id = (int)($order["id"] ?? 0);
            $status = get_first_value($order, ["order_status", "status"]);
            $status_class = strtolower($status) === "completed"
                ? "status-completed"
                : (strtolower($status) === "cancelled" ? "status-cancelled" : "");
            $customer = get_first_value(
                $order,
                ["display_customer_name"],
                "Customer ID: " . get_first_value($order, ["customer_id"], "—")
            );
            $payment_method = get_first_value($order, ["payment_method"]);
            $payment_status = get_first_value($order, ["payment_status"]);
            $archived_at = get_first_value($order, ["archived_at"]);
            $total = get_first_value($order, ["total_amount", "total_price", "amount", "grand_total"]);
            $order_date = get_first_value($order, ["order_date", "created_at", "date_ordered"]);
            $can_remove = in_array($status, ["Completed", "Cancelled"], true) && !empty($order["archived_at"]);
        ?>
            <article class="card">
                <div class="card-head">
                    <h3>Order #<?= $order_id ?></h3>
                    <span class="tag <?= e($status_class) ?>"><?= e($status) ?></span>
                </div>
                <div class="meta">
                    <span><b>Customer:</b> <?= e($customer) ?></span>
                    <span><b>Order Date:</b> <?= e($order_date) ?></span>
                    <span><b>Payment:</b> <?= e($payment_method) ?> — <?= e($payment_status) ?></span>
                    <span><b>Total:</b> <?= format_money($total) ?></span>
                </div>
                <div class="details"><?= display_order_details($order, false) ?></div>
                <div class="card-footer">
                    <span class="archived-date">Archived: <?= e($archived_at) ?></span>
                    <div class="card-actions">
                        <form method="POST" onsubmit="return confirm('Restore order #<?= $order_id ?> to Manage Orders?');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["archive_csrf"]) ?>">
                            <input type="hidden" name="order_id" value="<?= $order_id ?>">
                            <button class="btn btn-restore" type="submit" name="restore_order">Restore</button>
                        </form>
                        <?php if ($can_remove): ?>
                            <form method="POST"
                                onsubmit="return confirm('PERMANENTLY DELETE order #<?= $order_id ?> and its uploaded payment proof image, if any? This action cannot be undone.');">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION["archive_csrf"]) ?>">
                                <input type="hidden" name="order_id" value="<?= $order_id ?>">
                                <button class="btn btn-delete" type="submit" name="permanent_delete_order">Permanent Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2 class="section-title">Custom Cake Requests</h2>
    <?php if (!$custom_requests): ?>
        <div class="empty">No archived custom cake requests found.</div>
    <?php else: ?>
        <div class="cards">
        <?php foreach ($custom_requests as $request):
            $request_id = (int)($request["id"] ?? 0);
            $status = get_first_value($request, ["request_status", "status"]);
            $status_class = strtolower($status) === "completed"
                ? "status-completed"
                : (strtolower($status) === "cancelled" ? "status-cancelled" : "");
            $customer = get_first_value(
                $request,
                ["display_customer_name"],
                "Customer ID: " . get_first_value($request, ["customer_id"], "—")
            );
            $payment_method = get_first_value($request, ["payment_method"]);
            $payment_status = get_first_value($request, ["payment_status"]);
            $archived_at = get_first_value($request, ["archived_at"]);
            $price = get_first_value($request, ["quoted_price", "quote_price", "total_price", "price"]);
            $request_date = get_first_value($request, ["request_date", "created_at", "date_requested"]);
            $can_remove = in_array($status, ["Completed", "Cancelled"], true) && !empty($request["archived_at"]);
        ?>
            <article class="card">
                <div class="card-head">
                    <h3>Custom Request #<?= $request_id ?></h3>
                    <span class="tag <?= e($status_class) ?>"><?= e($status) ?></span>
                </div>
                <div class="meta">
                    <span><b>Customer:</b> <?= e($customer) ?></span>
                    <span><b>Request Date:</b> <?= e($request_date) ?></span>
                    <span><b>Payment:</b> <?= e($payment_method) ?> — <?= e($payment_status) ?></span>
                    <span><b>Quoted Price:</b> <?= format_money($price) ?></span>
                </div>
                <div class="details"><?= display_order_details($request, true) ?></div>
                <div class="card-footer">
                    <span class="archived-date">Archived: <?= e($archived_at) ?></span>
                    <div class="card-actions">
                        <form method="POST"
                            onsubmit="return confirm('Restore custom cake request #<?= $request_id ?> to Manage Orders?');">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["archive_csrf"]) ?>">
                            <input type="hidden" name="request_id" value="<?= $request_id ?>">
                            <button class="btn btn-restore" type="submit" name="restore_custom_request">Restore</button>
                        </form>
                        <?php if ($can_remove): ?>
                            <form method="POST"
                                onsubmit="return confirm('PERMANENTLY DELETE custom cake request #<?= $request_id ?>, its uploaded design image, and its payment proof image, if any? This action cannot be undone.');">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION["archive_csrf"]) ?>">
                                <input type="hidden" name="request_id" value="<?= $request_id ?>">
                                <button class="btn btn-delete" type="submit" name="permanent_delete_custom_request">Permanent Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>