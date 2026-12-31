<?php
require_once __DIR__ . '/../config/config.php';

function q(string $sql, array $params = []): mysqli_stmt
{
    global $conn;
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function createNotification(int $userId, string $title, string $message, string $type = '', ?int $relatedId = null, ?string $targetUrl = null): bool
{
    if ($userId <= 0 || empty($title) || empty($message)) return false;
    q(
        "INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan) VALUES (?, ?, ?, ?)",
        [$userId, $relatedId, $title, $message]
    );
    return true;
}

function notifyAllAdmins(string $title, string $message, string $type = '', ?int $relatedId = null, ?string $targetUrl = null): void
{
    $res = q("SELECT id_user FROM Users WHERE role = 'Admin' AND status_akun = 'Aktif'")->get_result();
    while ($row = $res->fetch_assoc()) {
        createNotification((int) $row['id_user'], $title, $message, $type, $relatedId, $targetUrl);
    }
}

function getUnreadNotificationCount(int $userId): int
{
    $stmt = q("SELECT COUNT(*) FROM Notifikasi WHERE id_user = ? AND sudah_dibaca = 0", [$userId]);
    return (int) $stmt->get_result()->fetch_row()[0];
}

function getUserNotifications(int $userId, int $page = 1, int $limit = 10): array
{
    global $conn;
    $limit  = max(1, $limit);
    $offset = (max(1, $page) - 1) * $limit;

    $total = (int) q("SELECT COUNT(*) FROM Notifikasi WHERE id_user = ?", [$userId])->get_result()->fetch_row()[0];

    $stmt = $conn->prepare("SELECT * FROM Notifikasi WHERE id_user = ? ORDER BY created_at DESC LIMIT ? OFFSET ?");
    $stmt->bind_param('iii', $userId, $limit, $offset);
    $stmt->execute();

    return [
        'items' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC),
        'total' => $total,
        'pages' => max(1, (int) ceil($total / $limit))
    ];
}

function markNotificationAsRead(int $notificationId, int $userId): bool
{
    q("UPDATE Notifikasi SET sudah_dibaca = 1 WHERE id_notifikasi = ? AND id_user = ?", [$notificationId, $userId]);
    return true;
}

function markAllNotificationsAsRead(int $userId): bool
{
    q("UPDATE Notifikasi SET sudah_dibaca = 1 WHERE id_user = ?", [$userId]);
    return true;
}

function deleteNotification(int $notificationId, int $userId): bool
{
    q("DELETE FROM Notifikasi WHERE id_notifikasi = ? AND id_user = ?", [$notificationId, $userId]);
    return true;
}

function deleteAllNotifications(int $userId): bool
{
    q("DELETE FROM Notifikasi WHERE id_user = ?", [$userId]);
    return true;
}
