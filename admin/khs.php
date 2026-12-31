<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';

check_session_timeout();

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: ../index.php');
    exit;
}

$s = $conn->prepare("SELECT bukti_nilai FROM Tutor_Mata_Kuliah WHERE id_tutor_mk = ?");
$s->execute([(int) ($_GET['id'] ?? 0)]);
$row = $s->get_result()->fetch_row();
$path = $row ? __DIR__ . '/../uploads/khs/' . basename($row[0]) : '';

if (!is_file($path)) {
    http_response_code(404);
    exit('File tidak ditemukan');
}
header('Content-Type: ' . mime_content_type($path));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="' . basename($path) . '"');
readfile($path);
