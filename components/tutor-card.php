<?php

/** Kartu tutor: membutuhkan data dari query tutors.php */
$tutorPhotoPath = !empty($t['foto_profil']) ? dirname(__DIR__) . '/' . ltrim($t['foto_profil'], '/') : '';
$tutorPhotoUrl  = ($tutorPhotoPath !== '' && is_file($tutorPhotoPath)) ? '../' . ltrim($t['foto_profil'], '/') : '';
?>

<div class="card tutor-card" style="display:flex; flex-direction:column; justify-content:space-between; height:100%; padding:1.5rem; text-align:center;">
    <div>
        <div style="width:72px; height:72px; margin:0 auto 1rem; border-radius:50%; border:3px solid var(--primary-color); overflow:hidden; display:flex; align-items:center; justify-content:center; font-size:1.75rem; font-weight:700; color:var(--text-main);">
            <?php if ($tutorPhotoUrl !== ''): ?>
                <img src="<?= htmlspecialchars($tutorPhotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($t['nama'], ENT_QUOTES, 'UTF-8') ?>" style="width:100%; height:100%; object-fit:cover; display:block;">
            <?php else: ?>
                <?= htmlspecialchars(strtoupper(substr($t['nama'], 0, 1))) ?>
            <?php endif; ?>
        </div>

        <h4 style="margin-bottom:0.35rem; color:var(--text-main);">
            <?= htmlspecialchars($t['nama']) ?>
        </h4>

        <div style="margin-bottom:0.75rem;">
            <span style="color:var(--warning-color); font-weight:700;">
                ★ <?= number_format((float)($t['rating'] ?? 0), 1) ?>
            </span>
            <span class="text-muted">
                (<?= (int)$t['ulasan'] ?> ulasan)
            </span>
        </div>

        <div class="text-muted" style="font-size:0.8rem; margin-bottom:0.75rem;">
            <?= htmlspecialchars($t['prodi'] ?? '-') ?>
            &bull;
            <?= htmlspecialchars($t['angkatan'] ?? '-') ?>
        </div>

        <p style="font-size:0.875rem;">
            <strong><?= htmlspecialchars($t['kode_mk']) ?></strong>
            - <?= htmlspecialchars($t['nama_mk']) ?>
        </p>

        <p style="font-weight:700;">
            <?= (float)$t['tarif_per_jam'] > 0
                ? 'Rp' . number_format((float)$t['tarif_per_jam'], 0, ',', '.') . '/jam'
                : 'Gratis' ?>
        </p>
    </div>

    <div style="display:flex; flex-direction:column; gap:0.5rem; margin-top:1rem;">
        <a href="tutor-profile.php?id=<?= (int)$t['id_user'] ?>"
            class="btn btn-outline"
            style="width:100%;">
            Lihat Profil
        </a>

        <?php if ((int) ($t['slot_tersedia'] ?? 0) > 0): ?>
            <a href="booking.php?id=<?= (int) $t['id_tutor_mk'] ?>"
                class="btn btn-primary"
                style="width:100%;">
                Booking (<?= (int) $t['slot_tersedia'] ?> jadwal)
            </a>
        <?php else: ?>
            <button type="button" class="btn btn-outline" disabled style="width:100%; opacity:0.55; cursor:not-allowed;">
                Belum Ada Jadwal
            </button>
        <?php endif; ?>
    </div>
</div>