-- =====================================================================
-- Peer Learning (PEERS) - MySQL 8 Database Schema (12 Tables)
-- =====================================================================
CREATE DATABASE IF NOT EXISTS `peer_learning`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `peer_learning`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `Penarikan`;
DROP TABLE IF EXISTS `Mutasi_Saldo`;
DROP TABLE IF EXISTS `Pembayaran`;
DROP TABLE IF EXISTS `Notifikasi`;
DROP TABLE IF EXISTS `Hasil_Belajar`;
DROP TABLE IF EXISTS `Ulasan_Sesi`;
DROP TABLE IF EXISTS `Sesi_Tutoring`;
DROP TABLE IF EXISTS `Jadwal_Tutor`;
DROP TABLE IF EXISTS `Tutor_Mata_Kuliah`;
DROP TABLE IF EXISTS `Materi`;
DROP TABLE IF EXISTS `Mata_Kuliah`;
DROP TABLE IF EXISTS `Users`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Users
CREATE TABLE `Users` (
  `id_user`     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nim_nip`     VARCHAR(30)  NOT NULL,
  `nama`        VARCHAR(120) NOT NULL,
  `email`       VARCHAR(150) NOT NULL,
  `password`    VARCHAR(255) NOT NULL,
  `prodi`       VARCHAR(100) NOT NULL,
  `angkatan`    YEAR         NOT NULL,
  `role`        ENUM('Mahasiswa','Admin') NOT NULL DEFAULT 'Mahasiswa',
  `status_akun` ENUM('Aktif','Nonaktif')  NOT NULL DEFAULT 'Aktif',
  `foto_profil` VARCHAR(255) NULL DEFAULT NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `uq_users_nim_nip` (`nim_nip`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Mata_Kuliah
CREATE TABLE `Mata_Kuliah` (
  `id_mk`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_mk`  VARCHAR(20)  NOT NULL,
  `nama_mk`  VARCHAR(150) NOT NULL,
  `prodi`    VARCHAR(100) NOT NULL,
  `semester` TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id_mk`),
  UNIQUE KEY `uq_mk_kode` (`kode_mk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Materi
CREATE TABLE `Materi` (
  `id_materi`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_mk`            INT UNSIGNED NOT NULL,
  `id_pengunggah`    INT UNSIGNED NOT NULL,
  `id_admin`         INT UNSIGNED NULL,
  `judul`            VARCHAR(180) NOT NULL,
  `deskripsi`        TEXT         NULL,
  `jenis`            ENUM('Catatan','Rangkuman','Soal Latihan','Slide') NOT NULL,
  `file_path`        VARCHAR(255) NOT NULL,
  `status`           ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
  `alasan_penolakan` VARCHAR(255) NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_materi`),
  KEY `idx_materi_mk` (`id_mk`),
  KEY `idx_materi_pengunggah` (`id_pengunggah`),
  KEY `idx_materi_admin` (`id_admin`),
  CONSTRAINT `fk_materi_mk` FOREIGN KEY (`id_mk`) REFERENCES `Mata_Kuliah` (`id_mk`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_materi_pengunggah` FOREIGN KEY (`id_pengunggah`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_materi_admin` FOREIGN KEY (`id_admin`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tutor_Mata_Kuliah
CREATE TABLE `Tutor_Mata_Kuliah` (
  `id_tutor_mk`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_user`            INT UNSIGNED NOT NULL,
  `id_mk`              INT UNSIGNED NOT NULL,
  `nilai_mk`           ENUM('A','A-','B+','B') NOT NULL,
  `bukti_nilai`        VARCHAR(255) NOT NULL,
  `tarif_per_jam`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status_verifikasi`  ENUM('Menunggu','Disetujui','Ditolak','Nonaktif') NOT NULL DEFAULT 'Menunggu',
  `id_admin`           INT UNSIGNED NULL,
  `tanggal_verifikasi` DATETIME     NULL,
  `alasan_penolakan`   VARCHAR(255) NULL,
  `tanggal_daftar`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_tutor_mk`),
  UNIQUE KEY `uq_tutor_user_mk` (`id_user`, `id_mk`),
  KEY `idx_tutor_mk` (`id_mk`),
  KEY `idx_tutor_admin` (`id_admin`),
  CONSTRAINT `fk_tutor_user` FOREIGN KEY (`id_user`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_tutor_mk` FOREIGN KEY (`id_mk`) REFERENCES `Mata_Kuliah` (`id_mk`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_tutor_admin` FOREIGN KEY (`id_admin`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Jadwal_Tutor
CREATE TABLE `Jadwal_Tutor` (
  `id_jadwal`   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_tutor_mk` INT UNSIGNED NOT NULL,
  `tanggal`     DATE         NOT NULL,
  `jam_mulai`   TIME         NOT NULL,
  `jam_selesai` TIME         NOT NULL,
  `metode`      ENUM('Tatap Muka','Daring') NOT NULL,
  `status_slot` ENUM('Tersedia','Dipesan','Dibatalkan') NOT NULL DEFAULT 'Tersedia',
  PRIMARY KEY (`id_jadwal`),
  UNIQUE KEY `uq_jadwal_tutor_slot` (`id_tutor_mk`, `tanggal`, `jam_mulai`),
  CONSTRAINT `fk_jadwal_tutor_mk` FOREIGN KEY (`id_tutor_mk`) REFERENCES `Tutor_Mata_Kuliah` (`id_tutor_mk`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Sesi_Tutoring
CREATE TABLE `Sesi_Tutoring` (
  `id_sesi`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_jadwal`          INT UNSIGNED NOT NULL,
  `id_peserta`         INT UNSIGNED NOT NULL,
  `topik`              VARCHAR(200) NOT NULL,
  `tarif_saat_booking` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status`             ENUM('Menunggu Pembayaran','Dibayar','Diterima','Ditolak','Selesai','Dibatalkan') NOT NULL DEFAULT 'Menunggu Pembayaran',
  `catatan_tutor`      TEXT         NULL,
  `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_sesi`),
  KEY `idx_sesi_jadwal` (`id_jadwal`),
  KEY `idx_sesi_peserta` (`id_peserta`),
  CONSTRAINT `fk_sesi_jadwal` FOREIGN KEY (`id_jadwal`) REFERENCES `Jadwal_Tutor` (`id_jadwal`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_sesi_peserta` FOREIGN KEY (`id_peserta`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Ulasan_Sesi
CREATE TABLE `Ulasan_Sesi` (
  `id_ulasan_sesi` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_sesi`        INT UNSIGNED NOT NULL,
  `rating`         TINYINT UNSIGNED NOT NULL,
  `komentar`       TEXT         NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_ulasan_sesi`),
  UNIQUE KEY `uq_ulasan_sesi` (`id_sesi`),
  CONSTRAINT `chk_ulasan_rating` CHECK (`rating` BETWEEN 1 AND 5),
  CONSTRAINT `fk_ulasan_sesi` FOREIGN KEY (`id_sesi`) REFERENCES `Sesi_Tutoring` (`id_sesi`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Hasil_Belajar
CREATE TABLE `Hasil_Belajar` (
  `id_hasil`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_sesi`       INT UNSIGNED NOT NULL,
  `tahap`         ENUM('Sebelum','Sesudah') NOT NULL,
  `jenis_asesmen` ENUM('Kuis','Tugas','UTS','Mini-tes') NOT NULL,
  `nilai`         DECIMAL(5,2) NOT NULL,
  `tanggal`       DATE         NOT NULL,
  PRIMARY KEY (`id_hasil`),
  UNIQUE KEY `uq_hasil_sesi_tahap_jenis` (`id_sesi`, `tahap`, `jenis_asesmen`),
  CONSTRAINT `chk_hasil_nilai` CHECK (`nilai` BETWEEN 0 AND 100),
  CONSTRAINT `fk_hasil_sesi` FOREIGN KEY (`id_sesi`) REFERENCES `Sesi_Tutoring` (`id_sesi`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Notifikasi
CREATE TABLE `Notifikasi` (
  `id_notifikasi` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_user`       INT UNSIGNED NOT NULL,
  `id_sesi`       INT UNSIGNED NULL,
  `judul`         VARCHAR(150) NOT NULL,
  `pesan`         TEXT         NOT NULL,
  `sudah_dibaca`  TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_notifikasi`),
  KEY `idx_notif_user` (`id_user`, `sudah_dibaca`),
  KEY `idx_notif_sesi` (`id_sesi`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`id_user`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_notif_sesi` FOREIGN KEY (`id_sesi`) REFERENCES `Sesi_Tutoring` (`id_sesi`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Pembayaran
CREATE TABLE `Pembayaran` (
  `id_pembayaran`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_sesi`                INT UNSIGNED NOT NULL,
  `order_id`               VARCHAR(80)  NOT NULL,
  `gateway`                VARCHAR(50)  NOT NULL DEFAULT 'Simulasi',
  `gateway_transaction_id` VARCHAR(100) NULL,
  `jumlah`                 DECIMAL(12,2) NOT NULL,
  `persentase_komisi`      DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  `jumlah_komisi`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `jumlah_tutor`           DECIMAL(12,2) NOT NULL,
  `metode`                 VARCHAR(50)  NOT NULL DEFAULT 'QRIS',
  `status`                 ENUM('Menunggu','Lunas','Gagal','Kedaluwarsa','Dikembalikan') NOT NULL DEFAULT 'Menunggu',
  `waktu_dibuat`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `waktu_bayar`            DATETIME     NULL,
  `waktu_kedaluwarsa`      DATETIME     NULL,
  `payload_notifikasi`     JSON         NULL,
  PRIMARY KEY (`id_pembayaran`),
  UNIQUE KEY `uq_pembayaran_order_id` (`order_id`),
  KEY `idx_pembayaran_sesi` (`id_sesi`),
  CONSTRAINT `fk_pembayaran_sesi` FOREIGN KEY (`id_sesi`) REFERENCES `Sesi_Tutoring` (`id_sesi`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Penarikan (dibuat sebelum Mutasi_Saldo karena FK)
CREATE TABLE `Penarikan` (
  `id_penarikan`       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_user`            INT UNSIGNED NOT NULL,
  `id_admin`           INT UNSIGNED NULL,
  `jumlah`             DECIMAL(12,2) NOT NULL,
  `nama_bank`          VARCHAR(80)  NOT NULL,
  `nomor_rekening`     VARCHAR(60)  NOT NULL,
  `atas_nama`          VARCHAR(120) NOT NULL,
  `status`             ENUM('Diajukan','Diproses','Selesai','Ditolak') NOT NULL DEFAULT 'Diajukan',
  `alasan_penolakan`   VARCHAR(255) NULL,
  `waktu_ajuan`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `waktu_proses`       DATETIME     NULL,
  `referensi_transfer` VARCHAR(100) NULL,
  PRIMARY KEY (`id_penarikan`),
  KEY `idx_penarikan_user` (`id_user`),
  KEY `idx_penarikan_admin` (`id_admin`),
  CONSTRAINT `fk_penarikan_user` FOREIGN KEY (`id_user`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_penarikan_admin` FOREIGN KEY (`id_admin`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Mutasi_Saldo
CREATE TABLE `Mutasi_Saldo` (
  `id_mutasi`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_user`      INT UNSIGNED NULL,
  `id_sesi`      INT UNSIGNED NULL,
  `id_penarikan` INT UNSIGNED NULL,
  `jenis_akun`   ENUM('Tutor','Platform') NOT NULL DEFAULT 'Tutor',
  `jenis`        ENUM('Pendapatan Sesi','Penarikan','Pengembalian Penarikan') NOT NULL,
  `jumlah`       DECIMAL(12,2) NOT NULL,
  `waktu`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_mutasi`),
  KEY `idx_mutasi_user` (`id_user`),
  KEY `idx_mutasi_sesi` (`id_sesi`),
  KEY `idx_mutasi_penarikan` (`id_penarikan`),
  CONSTRAINT `fk_mutasi_user` FOREIGN KEY (`id_user`) REFERENCES `Users` (`id_user`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_mutasi_sesi` FOREIGN KEY (`id_sesi`) REFERENCES `Sesi_Tutoring` (`id_sesi`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_mutasi_penarikan` FOREIGN KEY (`id_penarikan`) REFERENCES `Penarikan` (`id_penarikan`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
