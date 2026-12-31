-- =====================================================================
-- Migration: Tambah kolom foto_profil pada tabel Users
-- Jalankan query ini di Railway MySQL / phpMyAdmin (tanpa hapus data lama)
-- =====================================================================
ALTER TABLE `Users`
  ADD COLUMN `foto_profil` VARCHAR(255) NULL DEFAULT NULL AFTER `status_akun`;
