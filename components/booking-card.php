<?php

/** Kartu sesi, dipanggil dalam foreach ($sesi as $b) */
/** @var array $b */ ?>
<div class="card booking-card" data-s="<?= $b['status'] ?>" data-cari="<?= htmlspecialchars(strtolower($b['topik'] . ' ' . $b['tutor'] . ' ' . $b['nama_mk'])) ?>">
    <span class="badge badge-info" style="width: fit-content;"><?= $b['status'] ?></span>
    <h4><?= htmlspecialchars($b['nama_mk']) ?></h4>
    <p><?= htmlspecialchars($b['topik']) ?></p>
    <p>Tutor: <strong><?= htmlspecialchars($b['tutor']) ?></strong></p>
    <p class="text-muted">📅 <?= date('d M Y', strtotime($b['tanggal'])) ?> · <?= substr($b['jam_mulai'], 0, 5) ?>-<?= substr($b['jam_selesai'], 0, 5) ?> · <?= $b['metode'] ?></p>
    <a href="booking-details.php?id=<?= (int) $b['id_sesi'] ?>" class="btn btn-outline btn-sm">Detail</a>
</div>