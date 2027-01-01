<?php
require_once __DIR__ . '/../config/config.php';
require_role('admin');
$token = csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_penarikan'])) {
    verify_csrf();
    $id     = (int) $_POST['id_penarikan'];
    $aksi   = $_POST['aksi'] ?? '';
    $ref    = trim($_POST['referensi_transfer'] ?? '');
    $alasan = trim($_POST['alasan_penolakan'] ?? '');

    if ($aksi === 'tolak' && $alasan === '') {
        $_SESSION['flash']['error'] = 'Isi alasan penolakan dulu.';
        header('Location: withdrawals.php');
        exit;
    }

    $conn->begin_transaction();
    try {
        // Kunci baris penarikan untuk mencegah double-process / double-refund
        $st = $conn->prepare("SELECT * FROM Penarikan WHERE id_penarikan = ? FOR UPDATE");
        $st->execute([$id]);
        $w = $st->get_result()->fetch_assoc();

        if ($w && in_array($w['status'], ['Diajukan', 'Diproses'], true)) {
            if ($aksi === 'proses' && $w['status'] === 'Diajukan') {
                $upd = $conn->prepare("UPDATE Penarikan SET status = 'Diproses', id_admin = ?, waktu_proses = NOW() WHERE id_penarikan = ? AND status = 'Diajukan'");
                $upd->execute([$_SESSION['user_id'], $id]);
                if ($upd->affected_rows === 1) {
                    $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) VALUES (?, 'Penarikan sedang diproses', ?)")
                        ->execute([$w['id_user'], 'Pengajuan penarikan ' . rupiah($w['jumlah']) . ' ke ' . $w['nama_bank'] . ' sedang diproses admin.']);
                    $_SESSION['flash']['success'] = 'Status penarikan diubah menjadi Diproses.';
                }
            } elseif ($aksi === 'selesai') {
                if ($w['status'] !== 'Diproses') {
                    $_SESSION['flash']['error'] = 'Klik Proses Penarikan terlebih dahulu sebelum menandai Selesai.';
                } else {
                    $refCode = $ref !== '' ? mb_substr($ref, 0, 100) : ('TRF-' . time());
                    $upd = $conn->prepare("UPDATE Penarikan SET status = 'Selesai', id_admin = ?, waktu_proses = NOW(), referensi_transfer = ? WHERE id_penarikan = ? AND status = 'Diproses'");
                    $upd->execute([$_SESSION['user_id'], $refCode, $id]);
                    if ($upd->affected_rows === 1) {
                        $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) VALUES (?, 'Penarikan saldo selesai', ?)")
                            ->execute([$w['id_user'], 'Transfer sebesar ' . rupiah($w['jumlah']) . ' ke ' . $w['nama_bank'] . ' sudah selesai. Ref: ' . $refCode]);
                        $_SESSION['flash']['success'] = 'Penarikan ditandai Selesai.';
                    }
                }
            } elseif ($aksi === 'tolak') {
                $alasanTrim = mb_substr($alasan, 0, 255);
                $upd = $conn->prepare("UPDATE Penarikan SET status = 'Ditolak', id_admin = ?, waktu_proses = NOW(), alasan_penolakan = ? WHERE id_penarikan = ? AND status IN ('Diajukan','Diproses')");
                $upd->execute([$_SESSION['user_id'], $alasanTrim, $id]);
                if ($upd->affected_rows === 1) {
                    // Refund otomatis ke Mutasi_Saldo (dijamin hanya sekali)
                    $conn->prepare("INSERT INTO Mutasi_Saldo (id_user, id_penarikan, jenis_akun, jenis, jumlah) VALUES (?, ?, 'Tutor', 'Pengembalian Penarikan', ?)")
                        ->execute([$w['id_user'], $id, abs((float) $w['jumlah'])]);
                    $conn->prepare("INSERT INTO Notifikasi (id_user, judul, pesan) VALUES (?, 'Penarikan ditolak (saldo dikembalikan)', ?)")
                        ->execute([$w['id_user'], 'Penarikan ' . rupiah($w['jumlah']) . " ditolak. Alasan: $alasanTrim. Saldo telah dikembalikan."]);
                    $_SESSION['flash']['success'] = 'Penarikan ditolak & saldo dikembalikan ke tutor.';
                }
            }
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        $_SESSION['flash']['error'] = 'Gagal memproses status penarikan. Silakan coba lagi.';
    }
    header('Location: withdrawals.php');
    exit;
}

$rows = $conn->query("
    SELECT p.*, u.nama AS tutor, u.email
    FROM Penarikan p
    JOIN Users u ON u.id_user = p.id_user
    ORDER BY FIELD(p.status,'Diajukan','Diproses','Selesai','Ditolak'), p.waktu_ajuan DESC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Penarikan Saldo - Admin PEERS';
require_once __DIR__ . '/../components/header.php';
?>
<style>
    .wd-actions {
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
        min-width: 210px;
    }

    .wd-actions .btn {
        width: 100%;
        white-space: nowrap;
        justify-content: center;
    }

    .wd-reject summary {
        font-size: 0.82rem;
        font-weight: 600;
        color: #dc2626;
        cursor: pointer;
        user-select: none;
        list-style: none;
        text-align: center;
        padding: 0.2rem 0;
    }

    .wd-reject summary::-webkit-details-marker {
        display: none;
    }

    .wd-reject summary::before {
        content: '▸ ';
    }

    .wd-reject[open] summary::before {
        content: '▾ ';
    }

    .wd-reject-body {
        display: flex;
        flex-direction: column;
        gap: 0.4rem;
        margin-top: 0.35rem;
        padding-top: 0.45rem;
        border-top: 1px dashed #e5e7eb;
    }

    .wd-modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.52);
        backdrop-filter: blur(2px);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 1rem;
        z-index: 10000;
    }

    .wd-modal-backdrop.open {
        display: flex;
    }

    .wd-modal {
        width: 100%;
        max-width: 400px;
        background: #fff;
        border-radius: 18px;
        padding: 1.4rem;
        box-shadow: 0 24px 48px rgba(15, 23, 42, 0.25);
        animation: wdPop .18s ease-out;
    }

    @keyframes wdPop {
        from {
            opacity: 0;
            transform: scale(0.95);
        }

        to {
            opacity: 1;
            transform: scale(1);
        }
    }

    .wd-modal h4 {
        margin: 0 0 0.45rem;
        font-size: 1.05rem;
        color: #0f172a;
    }

    .wd-modal p {
        margin: 0 0 1.2rem;
        font-size: 0.9rem;
        line-height: 1.5;
        color: #475569;
    }

    .wd-modal-actions {
        display: flex;
        justify-content: flex-end;
        gap: 0.55rem;
    }
</style>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../components/admin-sidebar.php'; ?>
    <div class="dashboard-main">
        <h2>Kelola Penarikan Saldo Tutor</h2>
        <div class="card" style="overflow-x:auto; margin-top:1.5rem;">
            <?php if ($rows): ?>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Tutor</th>
                            <th>Jumlah</th>
                            <th>Rekening Tujuan</th>
                            <th>Status</th>
                            <th>Diajukan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td style="vertical-align:top;">
                                    <strong><?= htmlspecialchars($r['tutor']) ?></strong><br>
                                    <small class="text-muted"><?= htmlspecialchars($r['email']) ?></small>
                                </td>
                                <td style="vertical-align:top; white-space:nowrap;">
                                    <strong><?= rupiah($r['jumlah']) ?></strong>
                                </td>
                                <td style="vertical-align:top;">
                                    <?= htmlspecialchars($r['nama_bank']) ?> — <?= htmlspecialchars($r['nomor_rekening']) ?><br>
                                    <small class="text-muted">a.n. <?= htmlspecialchars($r['atas_nama']) ?></small>
                                </td>
                                <td style="vertical-align:top; white-space:nowrap;">
                                    <span class="badge <?= status_badge_class($r['status']) ?>"><?= htmlspecialchars($r['status']) ?></span>
                                    <?php if (!empty($r['referensi_transfer'])): ?>
                                        <br><small class="text-muted">Ref: <?= htmlspecialchars($r['referensi_transfer']) ?></small>
                                    <?php endif; ?>
                                    <?php if (!empty($r['alasan_penolakan'])): ?>
                                        <br><small class="text-muted" style="white-space:normal;"><?= htmlspecialchars($r['alasan_penolakan']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td style="vertical-align:top; white-space:nowrap;">
                                    <?= date('d M Y', strtotime($r['waktu_ajuan'])) ?><br>
                                    <small class="text-muted"><?= date('H:i', strtotime($r['waktu_ajuan'])) ?></small>
                                </td>
                                <td style="vertical-align:top;">
                                    <?php if (in_array($r['status'], ['Diajukan', 'Diproses'], true)): ?>
                                        <div class="wd-actions">
                                            <?php if ($r['status'] === 'Diajukan'): ?>
                                                <form method="POST">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                                    <input type="hidden" name="id_penarikan" value="<?= (int) $r['id_penarikan'] ?>">
                                                    <button name="aksi" value="proses" class="btn btn-primary btn-sm">Proses Penarikan</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" style="display:flex; flex-direction:column; gap:0.4rem;">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                                    <input type="hidden" name="id_penarikan" value="<?= (int) $r['id_penarikan'] ?>">
                                                    <input type="text" name="referensi_transfer" class="form-control" placeholder="No. Ref transfer (opsional)">
                                                    <button name="aksi" value="selesai" class="btn btn-success btn-sm">Tandai Selesai</button>
                                                </form>
                                            <?php endif; ?>

                                            <details class="wd-reject">
                                                <summary>Tolak pengajuan</summary>
                                                <form method="POST" class="wd-reject-body js-wd-reject-form"
                                                    data-tutor="<?= htmlspecialchars($r['tutor']) ?>"
                                                    data-jumlah="<?= htmlspecialchars(rupiah($r['jumlah'])) ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
                                                    <input type="hidden" name="id_penarikan" value="<?= (int) $r['id_penarikan'] ?>">
                                                    <input type="text" name="alasan_penolakan" class="form-control" placeholder="Alasan penolakan" required>
                                                    <button name="aksi" value="tolak" class="btn btn-danger btn-sm">Tolak &amp; Refund</button>
                                                </form>
                                            </details>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div style="text-align:center; padding:2.5rem 1rem;">
                    <div style="font-size:2rem; margin-bottom:0.5rem;">💸</div>
                    <h4 style="margin-bottom:0.35rem;">Belum Ada Pengajuan Penarikan</h4>
                    <p class="text-muted" style="margin:0;">Pengajuan tarik saldo dari tutor akan muncul di sini.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div id="wdRejectModal" class="wd-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="wdRejectTitle">
    <div class="wd-modal">
        <h4 id="wdRejectTitle">Tolak Penarikan Saldo?</h4>
        <p id="wdRejectDesc">Saldo akan dikembalikan ke akun tutor.</p>
        <div class="wd-modal-actions">
            <button type="button" id="wdRejectCancel" class="btn btn-outline btn-sm">Batal</button>
            <button type="button" id="wdRejectConfirm" class="btn btn-danger btn-sm">Ya, Tolak &amp; Refund</button>
        </div>
    </div>
</div>

<script>
    (() => {
        const modal = document.getElementById("wdRejectModal");
        const desc = document.getElementById("wdRejectDesc");
        const btnCancel = document.getElementById("wdRejectCancel");
        const btnConfirm = document.getElementById("wdRejectConfirm");
        let pendingForm = null;
        let pendingSubmitter = null;

        const closeModal = () => {
            modal.classList.remove("open");
            pendingForm = null;
            pendingSubmitter = null;
        };

        // Tangkap submit di capture phase supaya jalan sebelum handler AJAX realtime.js
        document.addEventListener("submit", (e) => {
            const form = e.target;
            if (!(form instanceof HTMLFormElement) || !form.classList.contains("js-wd-reject-form")) return;
            if (form.dataset.confirmed === "1") {
                delete form.dataset.confirmed;
                return;
            }
            e.preventDefault();
            e.stopPropagation();

            pendingForm = form;
            pendingSubmitter = e.submitter || form.querySelector('button[name="aksi"][value="tolak"]');
            const tutor = form.dataset.tutor || "tutor";
            const jumlah = form.dataset.jumlah || "";
            desc.innerHTML = `Penarikan sebesar <strong>${jumlah}</strong> untuk <strong>${tutor}</strong> akan ditolak dan saldo otomatis dikembalikan ke wallet tutor.`;
            modal.classList.add("open");
            btnConfirm.focus();
        }, true);

        btnCancel.addEventListener("click", closeModal);
        modal.addEventListener("click", (e) => {
            if (e.target === modal) closeModal();
        });
        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape" && modal.classList.contains("open")) closeModal();
        });

        btnConfirm.addEventListener("click", () => {
            if (!pendingForm) return;
            const form = pendingForm;
            const submitter = pendingSubmitter;
            closeModal();
            form.dataset.confirmed = "1";
            if (submitter && typeof form.requestSubmit === "function") {
                form.requestSubmit(submitter);
            } else {
                form.submit();
            }
        });
    })();

    (() => {
        let lastSig = null;
        let refreshing = false;

        document.addEventListener("peers:realtime", async (e) => {
            const admin = e.detail?.admin;
            if (!admin) return;

            // Pakai withdrawals_sig kalau ada, fallback ke jumlah pending_withdrawals
            const sig = (typeof admin.withdrawals_sig === "string" && admin.withdrawals_sig !== "") ?
                admin.withdrawals_sig :
                "pending:" + String(admin.pending_withdrawals ?? 0);

            if (lastSig === null) {
                lastSig = sig;
                return;
            }
            if (sig === lastSig || refreshing) return;

            // Jangan timpa saat admin lagi ngetik di form aksi / buka Tolak pengajuan
            const active = document.activeElement;
            if (active && active.closest("form") && ["INPUT", "TEXTAREA", "SELECT"].includes(active.tagName)) return;
            if (document.querySelector("details.wd-reject[open]")) return;

            refreshing = true;
            try {
                const url = window.location.pathname + window.location.search + (window.location.search ? "&" : "?") + "_rt=" + Date.now();
                const res = await fetch(url, {
                    credentials: "same-origin",
                    cache: "no-store"
                });
                if (!res.ok) return;
                const doc = new DOMParser().parseFromString(await res.text(), "text/html");
                const newMain = doc.querySelector(".dashboard-main");
                const curMain = document.querySelector(".dashboard-main");
                if (newMain && curMain) {
                    curMain.innerHTML = newMain.innerHTML;
                    lastSig = sig; // Baru update sig SETELAH tabel sukses berubah
                }
            } catch (_) {} finally {
                refreshing = false;
            }
        });
    })();
</script>
<?php require_once __DIR__ . '/../components/footer.php'; ?>