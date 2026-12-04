<?php
if (!isset($conn)) {
    require_once __DIR__ . "/../database.php";
}

$unread_notifications = 0;

$customer_id = (int) ($_SESSION["customer_id"] ?? 0);

if ($customer_id > 0) {
    $stmt_notifications = $conn->prepare("
        SELECT COUNT(*) AS unread_count
        FROM notifications
        WHERE customer_id = ? AND is_read = 0
    ");

    if ($stmt_notifications) {
        $stmt_notifications->bind_param("i", $customer_id);
        $stmt_notifications->execute();

        $notification_result = $stmt_notifications->get_result();
        $notification_data = $notification_result->fetch_assoc();

        $unread_notifications = (int) ($notification_data["unread_count"] ?? 0);

        $stmt_notifications->close();
    }
}
?>

<style>
    .notification-nav {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        position: relative;
        text-decoration: none;
        width: 38px;
        height: 38px;
        font-size: 21px;
        color: var(--ink-deep, var(--ink, #291815));
        background: linear-gradient(145deg, rgba(255, 255, 255, 0.72), rgba(250, 224, 213, 0.56));
        -webkit-backdrop-filter: blur(12px) saturate(145%);
        backdrop-filter: blur(12px) saturate(145%);
        border: 1px solid rgba(255, 255, 255, 0.94);
        outline: 1px solid rgba(196, 124, 120, 0.28);
        outline-offset: -1px;
        border-radius: 999px;
        box-shadow: 0 4px 12px rgba(59, 39, 36, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.96);
        transition:
            transform .22s cubic-bezier(.22, .7, .2, 1),
            background .22s cubic-bezier(.22, .7, .2, 1),
            color .22s cubic-bezier(.22, .7, .2, 1),
            border-color .22s cubic-bezier(.22, .7, .2, 1),
            outline-color .22s cubic-bezier(.22, .7, .2, 1),
            box-shadow .22s cubic-bezier(.22, .7, .2, 1);
    }

    .notification-nav::after {
        display: none !important;
    }

    .notification-nav:hover,
    .notification-nav.active {
        background: linear-gradient(145deg, rgba(255, 255, 255, 0.86), rgba(250, 224, 213, 0.78));
        color: var(--rose-deep, #a65a56);
        border-color: rgba(255, 255, 255, 1);
        outline-color: var(--rose, #c47c78);
        box-shadow: 0 0 18px rgba(196, 124, 120, 0.28), 0 6px 16px rgba(166, 90, 86, 0.14), inset 0 1px 0 rgba(255, 255, 255, 1);
        transform: translateY(-1px) scale(1.03);
    }

    .notification-nav:focus-visible {
        outline: none;
        box-shadow: 0 0 0 3.5px rgba(196, 124, 120, 0.24), 0 6px 16px rgba(166, 90, 86, 0.15);
    }

    .notification-badge {
        position: absolute;
        top: -4px;
        right: -5px;
        min-width: 18px;
        height: 18px;
        padding: 0 5px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, rgba(196, 124, 120, 0.94), rgba(140, 72, 69, 0.96));
        -webkit-backdrop-filter: blur(8px);
        backdrop-filter: blur(8px);
        color: var(--surface, #ffffff);
        border-radius: 999px;
        font-family: var(--font-body, 'DM Sans', system-ui, sans-serif);
        font-size: 10px;
        font-weight: 700;
        line-height: 1;
        border: 1.5px solid rgba(255, 255, 255, 0.92);
        box-shadow: 0 3px 10px rgba(140, 72, 69, 0.35), 0 0 10px rgba(196, 124, 120, 0.32), inset 0 1px 0 rgba(255, 255, 255, 0.5);
    }

    @media (prefers-reduced-motion: reduce) {
        .notification-nav {
            transition-duration: 0.01ms !important;
        }
    }
</style>

<a href="notifications.php"
   class="notification-nav"
   title="Notifications"
   aria-label="Notifications<?php echo $unread_notifications > 0 ? ', ' . $unread_notifications . ' unread' : ''; ?>">

    <span aria-hidden="true">🔔</span>

    <?php if ($unread_notifications > 0): ?>

        <span class="notification-badge">
            <?php echo $unread_notifications > 99 ? "99+" : $unread_notifications; ?>
        </span>

    <?php endif; ?>

</a>