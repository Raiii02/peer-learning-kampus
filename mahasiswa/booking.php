<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/session.php';

check_session_timeout();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'mahasiswa') {
    header('Location: ../index.php');
    exit;
}

date_default_timezone_set('Asia/Jakarta');

$pageTitle = 'Booking Sesi Tutoring';

$uid = (int) $_SESSION['user_id'];
$idTutorMk = (int) ($_GET['id'] ?? 0);

$error = '';
$tutorDetails = null;
$selectedTutorSlots = [];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$hasFotoProfilCol = false;
$colCheck = $conn->query("SHOW COLUMNS FROM Users LIKE 'foto_profil'");
if ($colCheck && $colCheck->num_rows > 0) {
    $hasFotoProfilCol = true;
}

$hasKuotaCol = false;
$kuotaCheck = $conn->query("SHOW COLUMNS FROM Jadwal_Tutor LIKE 'kuota'");
if ($kuotaCheck && $kuotaCheck->num_rows > 0) {
    $hasKuotaCol = true;
}

$hasTopikCol = false;
$topikCheck = $conn->query("SHOW COLUMNS FROM Jadwal_Tutor LIKE 'topik'");
if ($topikCheck && $topikCheck->num_rows > 0) {
    $hasTopikCol = true;
}

$hasDeskripsiCol = false;
$deskCheck = $conn->query("SHOW COLUMNS FROM Jadwal_Tutor LIKE 'deskripsi_topik'");
if ($deskCheck && $deskCheck->num_rows > 0) {
    $hasDeskripsiCol = true;
}

$hasCatatanPesertaCol = false;
$cpCheck = $conn->query("SHOW COLUMNS FROM Sesi_Tutoring LIKE 'catatan_peserta'");
if ($cpCheck && $cpCheck->num_rows > 0) {
    $hasCatatanPesertaCol = true;
}

if ($idTutorMk > 0) {
    $fotoSelect = $hasFotoProfilCol ? "u.foto_profil," : "NULL AS foto_profil,";
    $stmt = $conn->prepare("
        SELECT
            tm.id_tutor_mk,
            tm.id_user,
            tm.id_mk,
            tm.nilai_mk,
            tm.tarif_per_jam,
            u.nama AS nama_tutor,
            u.email,
            u.prodi,
            {$fotoSelect}
            mk.nama_mk,
            mk.kode_mk
        FROM Tutor_Mata_Kuliah tm
        JOIN Users u ON tm.id_user = u.id_user
        JOIN Mata_Kuliah mk ON tm.id_mk = mk.id_mk
        WHERE tm.id_tutor_mk = ?
          AND tm.status_verifikasi = 'Disetujui'
          AND u.status_akun = 'Aktif'
        LIMIT 1
    ");
    $stmt->bind_param('i', $idTutorMk);
    $stmt->execute();
    $tutorDetails = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $idJadwal = (int) ($_POST['id_jadwal'] ?? 0);
    $catatanPeserta = trim($_POST['catatan_peserta'] ?? ($_POST['topik'] ?? ''));
    if (mb_strlen($catatanPeserta, 'UTF-8') > 500) {
        $catatanPeserta = mb_substr($catatanPeserta, 0, 500, 'UTF-8');
    }

    if (!hash_equals($csrfToken, $token)) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } elseif (!$tutorDetails) {
        $error = 'Data tutor tidak ditemukan atau tidak tersedia.';
    } elseif ((int) $tutorDetails['id_user'] === $uid) {
        $error = 'Tidak bisa melakukan booking pada jadwal kamu sendiri.';
    } elseif ($idJadwal <= 0) {
        $error = 'Silakan pilih jadwal tutoring terlebih dahulu.';
    } else {
        try {
            $conn->begin_transaction();

            // Kunci baris jadwal untuk mencegah race condition / melebihi kuota.
            $kuotaSelect = $hasKuotaCol ? "kuota" : "1 AS kuota";
            $topikSelect = $hasTopikCol ? "topik" : "'' AS topik";
            $stmt = $conn->prepare("
                SELECT id_jadwal, {$kuotaSelect}, {$topikSelect}, status_slot
                FROM Jadwal_Tutor
                WHERE id_jadwal = ?
                  AND id_tutor_mk = ?
                  AND status_slot <> 'Dibatalkan'
                  AND TIMESTAMP(tanggal, jam_mulai) > NOW()
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->bind_param('ii', $idJadwal, $idTutorMk);
            $stmt->execute();
            $slotRow = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$slotRow) {
                throw new Exception('Jadwal sudah tidak tersedia atau sudah lewat. Silakan pilih jadwal lain.');
            }

            $kuotaMax = max(1, (int) $slotRow['kuota']);

            // Cegah 1 mahasiswa booking slot yang sama 2 kali.
            $cekUser = $conn->prepare("
                SELECT COUNT(*) FROM Sesi_Tutoring
                WHERE id_jadwal = ? AND id_peserta = ? AND status NOT IN ('Dibatalkan','Ditolak')
            ");
            $cekUser->bind_param('ii', $idJadwal, $uid);
            $cekUser->execute();
            $sudahBooking = (int) $cekUser->get_result()->fetch_row()[0];
            $cekUser->close();

            if ($sudahBooking > 0) {
                throw new Exception('Kamu sudah terdaftar di slot jadwal ini.');
            }

            // Hitung jumlah peserta aktif saat ini.
            $cekCnt = $conn->prepare("
                SELECT COUNT(*) FROM Sesi_Tutoring
                WHERE id_jadwal = ? AND status NOT IN ('Dibatalkan','Ditolak')
            ");
            $cekCnt->bind_param('i', $idJadwal);
            $cekCnt->execute();
            $terisiSekarang = (int) $cekCnt->get_result()->fetch_row()[0];
            $cekCnt->close();

            if ($terisiSekarang >= $kuotaMax) {
                throw new Exception('Kuota sesi ini sudah penuh (' . $terisiSekarang . '/' . $kuotaMax . '). Silakan pilih jadwal lain.');
            }

            // Simpan sesi tutoring (gratis -> 'Menunggu', berbayar -> 'Menunggu Pembayaran').
            $tarif = (float) $tutorDetails['tarif_per_jam'];
            $statusAwal = $tarif > 0 ? 'Menunggu Pembayaran' : 'Menunggu';

            // Opsi 2: topik sesi selalu mengikuti topik yang ditetapkan tutor pada slot jadwal.
            $topikSesi = trim((string) ($slotRow['topik'] ?? ''));
            if ($topikSesi === '') {
                $topikSesi = $tutorDetails['nama_mk'];
            }
            $topikSesi = mb_substr($topikSesi, 0, 200, 'UTF-8');

            if ($hasCatatanPesertaCol) {
                $catatanDb = $catatanPeserta !== '' ? $catatanPeserta : null;
                $stmt = $conn->prepare("
                    INSERT INTO Sesi_Tutoring (id_jadwal, id_peserta, topik, catatan_peserta, tarif_saat_booking, status)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param('iissds', $idJadwal, $uid, $topikSesi, $catatanDb, $tarif, $statusAwal);
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO Sesi_Tutoring (id_jadwal, id_peserta, topik, tarif_saat_booking, status)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->bind_param('iisds', $idJadwal, $uid, $topikSesi, $tarif, $statusAwal);
            }
            $stmt->execute();
            $idSesi = $conn->insert_id;
            $stmt->close();

            // Tandai slot 'Dipesan' jika kuota sudah penuh.
            if ($terisiSekarang + 1 >= $kuotaMax) {
                $upd = $conn->prepare("UPDATE Jadwal_Tutor SET status_slot = 'Dipesan' WHERE id_jadwal = ?");
                $upd->bind_param('i', $idJadwal);
                $upd->execute();
                $upd->close();
            }

            // Notifikasi ke tutor.
            $idTutor = (int) $tutorDetails['id_user'];
            $judul = 'Permintaan Tutoring Baru';
            $pesan = ($_SESSION['user_name'] ?? 'Mahasiswa') . ' mengajukan sesi tutoring untuk mata kuliah ' . $tutorDetails['nama_mk'] . '.';
            $stmt = $conn->prepare("
                INSERT INTO Notifikasi (id_user, id_sesi, judul, pesan, sudah_dibaca)
                VALUES (?, ?, ?, ?, 0)
            ");
            $stmt->bind_param('iiss', $idTutor, $idSesi, $judul, $pesan);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            unset($_SESSION['csrf_token']);

            $_SESSION['flash']['success'] = $tarif > 0
                ? 'Booking berhasil dibuat! Silakan selesaikan pembayaran dalam 24 jam.'
                : 'Booking berhasil dikirim! Menunggu konfirmasi dari tutor.';

            header('Location: booking-details.php?id=' . $idSesi);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e->getMessage();
        }
    }
}

if ($tutorDetails) {
    $kuotaSelect = $hasKuotaCol ? "j.kuota" : "1 AS kuota";
    $topikSelect = $hasTopikCol ? "j.topik" : "'' AS topik";
    $deskSelect  = $hasDeskripsiCol ? "j.deskripsi_topik" : "NULL AS deskripsi_topik";
    $stmt = $conn->prepare("
        SELECT
            j.id_jadwal,
            j.tanggal,
            j.jam_mulai,
            j.jam_selesai,
            j.metode,
            {$kuotaSelect},
            {$topikSelect},
            {$deskSelect},
            (SELECT COUNT(*) FROM Sesi_Tutoring st WHERE st.id_jadwal = j.id_jadwal AND st.status NOT IN ('Dibatalkan','Ditolak')) AS terisi
        FROM Jadwal_Tutor j
        WHERE j.id_tutor_mk = ?
          AND j.status_slot <> 'Dibatalkan'
          AND TIMESTAMP(j.tanggal, j.jam_mulai) > NOW()
        HAVING terisi < kuota
        ORDER BY j.tanggal ASC, j.jam_mulai ASC
    ");
    $stmt->bind_param('i', $idTutorMk);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $kuota = max(1, (int) $row['kuota']);
        $terisi = (int) $row['terisi'];
        $selectedTutorSlots[] = [
            'id' => (int) $row['id_jadwal'],
            'date' => $row['tanggal'],
            'start_time' => $row['jam_mulai'],
            'end_time' => $row['jam_selesai'],
            'start_fmt' => date('H:i', strtotime($row['jam_mulai'])),
            'end_fmt' => date('H:i', strtotime($row['jam_selesai'])),
            'method' => $row['metode'],
            'kuota' => $kuota,
            'terisi' => $terisi,
            'sisa' => max(0, $kuota - $terisi),
            'topik' => trim((string) ($row['topik'] ?? '')),
            'deskripsi' => trim((string) ($row['deskripsi_topik'] ?? '')),
        ];
    }
    $stmt->close();
}

require_once __DIR__ . '/../components/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/sidebar.php'; ?>
    <div class="dashboard-main">
        <div class="booking-wizard-card">
            <div class="booking-header-banner">
                <h2>Booking Sesi Tutoring</h2>
                <p>Ikuti langkah berikut untuk menjadwalkan sesi belajar bersama tutor sebaya.</p>
            </div>
            <div class="booking-form-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <div id="booking-client-err" class="alert alert-danger" hidden></div>

                <?php if ($tutorDetails): ?>
                    <form method="POST" data-validate data-no-ajax onsubmit="return validateBookingSubmission();">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="id_tutor_mk" value="<?= (int) $tutorDetails['id_tutor_mk'] ?>">

                        <div class="tutor-summary-card">
                            <div class="tutor-summary-main">
                                <?php
                                $tutorPhotoPath = !empty($tutorDetails['foto_profil']) ? dirname(__DIR__) . '/' . ltrim($tutorDetails['foto_profil'], '/') : '';
                                $tutorPhotoUrl  = ($tutorPhotoPath !== '' && is_file($tutorPhotoPath)) ? '../' . ltrim($tutorDetails['foto_profil'], '/') : '';
                                ?>
                                <div class="tutor-avatar-large avatar-dash" style="overflow:hidden;padding:0;">
                                    <?php if ($tutorPhotoUrl !== ''): ?>
                                        <img src="<?= htmlspecialchars($tutorPhotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($tutorDetails['nama_tutor'], ENT_QUOTES, 'UTF-8') ?>" style="width:100%;height:100%;object-fit:cover;display:block;">
                                    <?php else: ?>
                                        <?= htmlspecialchars(strtoupper(substr($tutorDetails['nama_tutor'], 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                                    <?php endif; ?>
                                </div>
                                <div class="tutor-summary-info">
                                    <h3><?= htmlspecialchars($tutorDetails['nama_tutor'], ENT_QUOTES, 'UTF-8') ?></h3>
                                    <div class="tutor-meta-line">
                                        <span><?= htmlspecialchars($tutorDetails['prodi'] ?? 'Program Studi', ENT_QUOTES, 'UTF-8') ?></span>
                                        <span>&bull;</span>
                                        <span><?= htmlspecialchars($tutorDetails['nama_mk'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span>&bull;</span>
                                        <span><?= htmlspecialchars($tutorDetails['kode_mk'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="badge-student">Tutor Terverifikasi</span>
                                    </div>
                                </div>
                            </div>
                            <a href="tutors.php" class="btn btn-outline btn-sm">Ganti Tutor</a>
                        </div>

                        <div class="form-section" style="margin-top: 1.75rem;">
                            <div class="form-section-header">
                                <span class="form-section-icon">📚</span>
                                <h3 class="form-section-title">Mata Kuliah</h3>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Mata Kuliah yang Ditutorkan</label>
                                <input type="text" class="form-control" value="<?= htmlspecialchars($tutorDetails['kode_mk'] . ' - ' . $tutorDetails['nama_mk'], ENT_QUOTES, 'UTF-8') ?>" readonly>
                                <span class="form-hint">Mata kuliah mengikuti bidang tutoring yang dipilih.</span>
                            </div>
                        </div>

                        <div class="form-section" style="margin-top: 1.75rem;">
                            <div class="form-section-header">
                                <span class="form-section-icon">📅</span>
                                <h3 class="form-section-title">Pilih Tanggal Sesi</h3>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Tanggal Tutoring *</label>
                                <input type="hidden" id="session_date" value="">
                                <div id="available_dates_chips" style="display:flex; gap:0.5rem; flex-wrap:wrap; margin-top:0.5rem;"></div>
                                <span class="form-hint">Pilih tanggal untuk melihat jadwal tutor yang tersedia.</span>
                            </div>
                        </div>

                        <div class="form-section" style="margin-top: 1.75rem;">
                            <div class="form-section-header">
                                <span class="form-section-icon">🕒</span>
                                <h3 class="form-section-title">Pilih Waktu Sesi</h3>
                            </div>
                            <input type="hidden" name="id_jadwal" id="selected_jadwal_id" value="" required>
                            <div id="weekday_info_banner" style="display: none; padding: 0.65rem 0.85rem; background: var(--bg-main); border: 1px solid var(--border-color); border-radius: var(--radius-sm); font-size: 0.9rem; font-weight: 600; margin-bottom: 1rem;">
                                📅 <span id="weekday_name_display"></span>
                            </div>
                            <div id="slot_selection_container">
                                <div class="alert alert-info" style="margin: 0;">
                                    👉 Silakan pilih tanggal terlebih dahulu untuk melihat jadwal tutoring.
                                </div>
                            </div>
                        </div>

                        <div class="form-section" style="margin-top: 1.75rem;">
                            <div class="form-section-header">
                                <span class="form-section-icon">📌</span>
                                <h3 class="form-section-title">Topik Sesi &amp; Pertanyaan Khusus</h3>
                            </div>
                            <div id="selected_topic_preview" style="display: none; padding: 0.85rem 1rem; background: var(--primary-light); border: 1px solid var(--border-color); border-radius: var(--radius-sm); margin-bottom: 1rem;">
                                <small class="text-muted" style="display:block; font-weight:600; text-transform:uppercase; font-size:0.72rem; letter-spacing:0.03em;">Topik yang ditetapkan tutor</small>
                                <strong id="selected_topic_title" style="display:block; margin-top:0.15rem; font-size:1rem;"></strong>
                                <small id="selected_topic_desc" class="text-muted" style="display:none; margin-top:0.2rem;"></small>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label class="form-label">Pertanyaan / Bagian yang Masih Bingung <small class="text-muted">(Opsional)</small></label>
                                <div class="input-icon-group">
                                    <textarea name="catatan_peserta" id="booking_note" class="form-control" rows="2" maxlength="500" placeholder="Contoh: Masih bingung di bagian konversi 2NF ke 3NF dan contoh studi kasusnya" style="padding: 0.65rem 0.85rem;"></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="form-actions-bar">
                            <a href="tutors.php" class="btn btn-outline" style="height: 44px; min-width: 110px; display: inline-flex; align-items: center; justify-content: center;">Batal</a>
                            <button type="submit" class="btn btn-primary" style="height: 44px; min-width: 220px; display: inline-flex; align-items: center; justify-content: center;">Kirim Booking</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="alert alert-warning">Tutor tidak ditemukan atau belum tersedia. Silakan pilih tutor terlebih dahulu.</div>
                    <a href="tutors.php" class="btn btn-primary">Cari Tutor</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
    const tutorSlots = <?= json_encode($selectedTutorSlots, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function updateSelectedTopicPreview(slot) {
        const box = document.getElementById('selected_topic_preview');
        const titleEl = document.getElementById('selected_topic_title');
        const descEl = document.getElementById('selected_topic_desc');
        if (!box || !titleEl || !descEl) return;
        if (!slot) {
            box.style.display = 'none';
            return;
        }
        titleEl.textContent = slot.topik || <?= json_encode($tutorDetails['nama_mk'] ?? 'Sesi Tutoring', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        if (slot.deskripsi) {
            descEl.textContent = slot.deskripsi;
            descEl.style.display = 'block';
        } else {
            descEl.textContent = '';
            descEl.style.display = 'none';
        }
        box.style.display = 'block';
    }

    (function renderDateChips() {
        const wrap = document.getElementById('available_dates_chips');
        const dateInput = document.getElementById('session_date');
        if (!wrap) return;
        if (!tutorSlots.length) {
            wrap.innerHTML = '<span class="text-muted">Belum ada tanggal tersedia saat ini.</span>';
            return;
        }
        const uniqueDates = [...new Set(tutorSlots.map(s => s.date))];
        wrap.innerHTML = uniqueDates.map(d => {
            const label = new Date(d + 'T00:00:00').toLocaleDateString('id-ID', {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                year: 'numeric'
            });
            const count = tutorSlots.filter(s => s.date === d).length;
            return `<button type="button" class="btn btn-outline btn-sm" data-pick-date="${d}">${label} (${count})</button>`;
        }).join('');
        wrap.querySelectorAll('[data-pick-date]').forEach(btn => {
            btn.addEventListener('click', () => {
                const picked = btn.dataset.pickDate;
                const isActive = dateInput && dateInput.value === picked;

                wrap.querySelectorAll('[data-pick-date]').forEach(b => b.className = 'btn btn-outline btn-sm');

                if (isActive) {
                    if (dateInput) dateInput.value = '';
                    onDateSelected('');
                    return;
                }

                btn.className = 'btn btn-primary btn-sm';
                if (dateInput) dateInput.value = picked;
                onDateSelected(picked);
            });
        });
    })();

    function onDateSelected(dateString) {
        const container = document.getElementById('slot_selection_container');
        const banner = document.getElementById('weekday_info_banner');
        const nameDisplay = document.getElementById('weekday_name_display');
        const slotInput = document.getElementById('selected_jadwal_id');
        slotInput.value = '';
        updateSelectedTopicPreview(null);

        if (!dateString) {
            banner.style.display = 'none';
            container.innerHTML = `<div class="alert alert-info" style="margin: 0;">👉 Silakan pilih tanggal terlebih dahulu untuk melihat jadwal tutoring.</div>`;
            return;
        }

        const selectedDate = new Date(dateString + 'T00:00:00');
        const formattedDate = selectedDate.toLocaleDateString('id-ID', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric'
        });
        nameDisplay.textContent = formattedDate;
        banner.style.display = 'block';

        const availableSlots = tutorSlots.filter(slot => slot.date === dateString);
        if (availableSlots.length === 0) {
            nameDisplay.textContent = formattedDate + ' — Tidak Ada Jadwal';
            banner.style.color = '#b45309';
            container.innerHTML = `<div class="alert alert-warning" style="margin: 0;">⚠️ <strong>Jadwal Tidak Tersedia:</strong> Tutor tidak memiliki jadwal pada <strong>${formattedDate}</strong>.</div>`;
            return;
        }
        nameDisplay.textContent = formattedDate + ' — ' + availableSlots.length + ' Slot Tersedia';
        banner.style.color = 'var(--primary-color)';

        let html = `<div class="slot-selector-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0.85rem; margin-top: 0.5rem;">`;
        availableSlots.forEach(slot => {
            const kuota = Number(slot.kuota || 1);
            const sisa = Number(slot.sisa ?? kuota);
            const kuotaText = kuota > 1 ? `Sisa ${sisa}/${kuota} kursi` : 'Sesi Privat (1 orang)';
            const topikHtml = slot.topik ?
                `<div style="font-size: 0.84rem; font-weight: 600; color: var(--text-main); margin-top: 0.35rem; line-height: 1.35;">📌 ${escapeHtml(slot.topik)}</div>` :
                '';
            const descHtml = slot.deskripsi ?
                `<div style="font-size: 0.76rem; color: var(--text-muted); margin-top: 0.15rem; line-height: 1.3;">${escapeHtml(slot.deskripsi)}</div>` :
                '';
            html += `
                <div class="slot-option-card" onclick="selectSlotCard(this, ${Number(slot.id)})" style="padding: 1rem; background: var(--bg-main); border: 2px solid var(--border-color); border-radius: var(--radius-md); cursor: pointer; transition: all 0.2s ease;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem;">
                        <span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">${escapeHtml(slot.method)}</span>
                        <span class="slot-check-icon" style="display: none; color: var(--primary-color); font-weight: bold; font-size: 1.1rem;">✓</span>
                    </div>
                    <div style="font-weight: 700; font-size: 1.05rem; color: var(--text-main);">🕒 ${escapeHtml(slot.start_fmt)} &ndash; ${escapeHtml(slot.end_fmt)}</div>
                    ${topikHtml}
                    ${descHtml}
                    <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.35rem;">${kuotaText}</div>
                </div>
            `;
        });
        html += '</div>';
        container.innerHTML = html;
    }

    function selectSlotCard(cardEl, slotId) {
        const slotInput = document.getElementById('selected_jadwal_id');
        const isActive = String(slotInput.value) === String(slotId);

        document.querySelectorAll('.slot-option-card').forEach(card => {
            card.style.borderColor = 'var(--border-color)';
            card.style.background = 'var(--bg-main)';
            const icon = card.querySelector('.slot-check-icon');
            if (icon) icon.style.display = 'none';
        });

        if (isActive) {
            slotInput.value = '';
            updateSelectedTopicPreview(null);
            return;
        }

        cardEl.style.borderColor = 'var(--primary-color)';
        cardEl.style.background = 'var(--primary-light)';
        const checkIcon = cardEl.querySelector('.slot-check-icon');
        if (checkIcon) checkIcon.style.display = 'inline';
        slotInput.value = slotId;
        const pickedSlot = tutorSlots.find(s => Number(s.id) === Number(slotId)) || null;
        updateSelectedTopicPreview(pickedSlot);
    }

    function validateBookingSubmission() {
        const errBox = document.getElementById('booking-client-err');
        const dateVal = document.getElementById('session_date').value;
        const slotVal = document.getElementById('selected_jadwal_id').value;

        function showErr(msg, scrollEl) {
            if (errBox) {
                errBox.textContent = msg;
                errBox.hidden = false;
                (scrollEl || errBox).scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });
            }
            return false;
        }

        if (errBox) errBox.hidden = true;
        if (!dateVal) return showErr('Silakan pilih tanggal tutoring terlebih dahulu.', document.getElementById('available_dates_chips'));
        if (!slotVal) return showErr('Silakan pilih salah satu jadwal tutoring.', document.getElementById('slot_selection_container'));
        return true;
    }
</script>

<?php require_once __DIR__ . '/../components/footer.php'; ?>