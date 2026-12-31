<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/midtrans.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!midtrans_is_configured()) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Midtrans not configured']);
    exit;
}

$raw = file_get_contents('php://input');
$notif = json_decode($raw, true);
if (!is_array($notif)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

$orderId           = (string) ($notif['order_id'] ?? '');
$statusCode        = (string) ($notif['status_code'] ?? '');
$grossAmount       = (string) ($notif['gross_amount'] ?? '');
$signatureKey      = (string) ($notif['signature_key'] ?? '');
$transactionStatus = (string) ($notif['transaction_status'] ?? '');
$fraudStatus       = (string) ($notif['fraud_status'] ?? '');
$transactionId     = (string) ($notif['transaction_id'] ?? '');
$paymentType       = (string) ($notif['payment_type'] ?? 'Midtrans');

if (strpos($orderId, 'payment_notif_test_') === 0) {
    http_response_code(200);
    echo json_encode(['ok' => true, 'message' => 'Test notification received']);
    exit;
}

if (!midtrans_verify_signature($orderId, $statusCode, $grossAmount, $signatureKey)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid signature']);
    exit;
}

$metodeLabel = strtoupper(str_replace('_', ' ', $paymentType));
if ($metodeLabel === 'BANK TRANSFER' && !empty($notif['va_numbers'][0]['bank'])) {
    $metodeLabel = 'VA ' . strtoupper((string) $notif['va_numbers'][0]['bank']);
} elseif ($metodeLabel === 'ECHANNEL') {
    $metodeLabel = 'Mandiri Bill';
}
$metodeLabel = mb_substr($metodeLabel, 0, 50);

$newPayStatus = 'Menunggu';
if ($transactionStatus === 'capture') {
    $newPayStatus = ($fraudStatus === 'challenge') ? 'Menunggu' : 'Lunas';
} elseif ($transactionStatus === 'settlement') {
    $newPayStatus = 'Lunas';
} elseif ($transactionStatus === 'pending') {
    $newPayStatus = 'Menunggu';
} elseif ($transactionStatus === 'expire') {
    $newPayStatus = 'Kedaluwarsa';
} elseif (in_array($transactionStatus, ['deny', 'cancel'], true)) {
    $newPayStatus = 'Gagal';
} elseif (in_array($transactionStatus, ['refund', 'partial_refund'], true)) {
    $newPayStatus = 'Dikembalikan';
}

$conn->begin_transaction();
try {
    $st = $conn->prepare("
        SELECT p.*, s.id_peserta, s.status AS status_sesi, s.topik, t.id_user AS id_tutor
        FROM Pembayaran p
        JOIN Sesi_Tutoring s ON s.id_sesi = p.id_sesi
        JOIN Jadwal_Tutor j ON j.id_jadwal = s.id_jadwal
        JOIN Tutor_Mata_Kuliah t ON t.id_tutor_mk = j.id_tutor_mk
        WHERE p.order_id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $st->execute([$orderId]);
    $pay = $st->get_result()->fetch_assoc();

    if (!$pay) {
        $conn->rollback();
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Order not found']);
        exit;
    }

    if (abs((float) $grossAmount - (float) $pay['jumlah']) > 1.0) {
        $conn->rollback();
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Amount mismatch']);
        exit;
    }

    $wasLunas = ($pay['status'] === 'Lunas');

    if ($wasLunas && in_array($newPayStatus, ['Menunggu', 'Gagal', 'Kedaluwarsa'], true)) {
        $conn->commit();
        echo json_encode(['ok' => true, 'message' => 'Already paid, ignored']);
        exit;
    }

    if ($newPayStatus === 'Lunas') {
        $upd = $conn->prepare("
            UPDATE Pembayaran
            SET gateway = 'Midtrans',
                gateway_transaction_id = ?,
                metode = ?,
                status = 'Lunas',
                waktu_bayar = COALESCE(waktu_bayar, NOW()),
                payload_notifikasi = ?
            WHERE id_pembayaran = ?
        ");
        $upd->execute([$transactionId ?: null, $metodeLabel, $raw, (int) $pay['id_pembayaran']]);
    } else {
        $upd = $conn->prepare("
            UPDATE Pembayaran
            SET gateway = 'Midtrans',
                gateway_transaction_id = ?,
                metode = ?,
                status = ?,
                payload_notifikasi = ?
            WHERE id_pembayaran = ?
        ");
        $upd->execute([$transactionId ?: null, $metodeLabel, $newPayStatus, $raw, (int) $pay['id_pembayaran']]);
    }

    if ($newPayStatus === 'Lunas' && !$wasLunas) {
        if ($newPayStatus === 'Kedaluwarsa' && $pay['status_sesi'] === 'Menunggu Pembayaran') {
            $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Dibatalkan' WHERE id_sesi = ?")
                ->execute([(int) $pay['id_sesi']]);
            $conn->prepare("
            UPDATE Jadwal_Tutor j
            JOIN Sesi_Tutoring s ON s.id_jadwal = j.id_jadwal
            SET j.status_slot = 'Tersedia'
            WHERE s.id_sesi = ?
        ")->execute([(int) $pay['id_sesi']]);
            $conn->prepare("
            INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan)
            VALUES (?, ?, 'Pembayaran kedaluwarsa', ?)
        ")->execute([
                (int) $pay['id_peserta'],
                (int) $pay['id_sesi'],
                'Sesi "' . $pay['topik'] . '" otomatis dibatalkan karena tidak dibayar dalam 24 jam.',
            ]);
        }
        if ($pay['status_sesi'] === 'Menunggu Pembayaran') {
            $conn->prepare("UPDATE Sesi_Tutoring SET status = 'Dibayar' WHERE id_sesi = ?")
                ->execute([(int) $pay['id_sesi']]);
        }

        $jumlahTutor = (float) $pay['jumlah_tutor'];
        if ($jumlahTutor > 0) {
            $cekMutasi = $conn->prepare("SELECT id_mutasi FROM Mutasi_Saldo WHERE id_sesi = ? AND jenis = 'Pendapatan Sesi' LIMIT 1");
            $cekMutasi->execute([(int) $pay['id_sesi']]);
            if (!$cekMutasi->get_result()->fetch_assoc()) {
                $conn->prepare("
                    INSERT INTO Mutasi_Saldo (id_user, id_sesi, jenis_akun, jenis, jumlah)
                    VALUES (?, ?, 'Tutor', 'Pendapatan Sesi', ?)
                ")->execute([(int) $pay['id_tutor'], (int) $pay['id_sesi'], $jumlahTutor]);
            }
        }

        $conn->prepare("
            INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan)
            VALUES (?, ?, 'Pembayaran diterima', ?)
        ")->execute([
            (int) $pay['id_tutor'],
            (int) $pay['id_sesi'],
            'Peserta telah melunasi sesi "' . $pay['topik'] . '" via Midtrans (' . $metodeLabel . '). Silakan konfirmasi jadwal!',
        ]);

        $conn->prepare("
            INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan)
            VALUES (?, ?, 'Pembayaran berhasil', ?)
        ")->execute([
            (int) $pay['id_peserta'],
            (int) $pay['id_sesi'],
            'Pembayaran ' . rupiah((float) $pay['jumlah']) . ' untuk sesi "' . $pay['topik'] . '" sudah lunas.',
        ]);
    }

    $conn->commit();
    echo json_encode(['ok' => true, 'order_id' => $orderId, 'status' => $newPayStatus]);
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error']);
}
