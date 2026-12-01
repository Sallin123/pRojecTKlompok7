-- Jalankan sekali pada database aktif setelah migration akun_masyarakat.
-- Tidak mengubah akun atau membuat akun admin baru.

ALTER TABLE `akun_masyarakat`
    ADD COLUMN `nama_lengkap` VARCHAR(100) NOT NULL DEFAULT '' AFTER `id`,
    ADD COLUMN `google_subject` VARCHAR(255) NULL AFTER `status`,
    ADD COLUMN `google_email` VARCHAR(254) NULL AFTER `google_subject`,
    ADD COLUMN `google_linked_at` DATETIME NULL AFTER `google_email`,
    ADD UNIQUE KEY `uq_akun_masyarakat_google_subject` (`google_subject`);
