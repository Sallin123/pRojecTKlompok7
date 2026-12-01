-- Jalankan satu kali pada database aktif setelah backup.
-- Menambahkan profil kontak, kepemilikan aduan untuk pengajuan terautentikasi,
-- dan notifikasi personal tanpa mengubah baris data yang sudah ada.

ALTER TABLE `akun_masyarakat`
    ADD COLUMN `no_hp` VARCHAR(20) NULL AFTER `email`,
    ADD COLUMN `google_picture` VARCHAR(2048) NULL AFTER `google_email`;

ALTER TABLE `aduan`
    ADD COLUMN `akun_masyarakat_id` INT UNSIGNED NULL AFTER `id`,
    ADD INDEX `idx_aduan_akun_tanggal` (`akun_masyarakat_id`, `tanggal`, `id`),
    ADD CONSTRAINT `fk_aduan_akun_masyarakat`
        FOREIGN KEY (`akun_masyarakat_id`) REFERENCES `akun_masyarakat` (`id`)
        ON UPDATE CASCADE ON DELETE SET NULL;

CREATE TABLE `masyarakat_notifikasi` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `akun_masyarakat_id` INT UNSIGNED NOT NULL,
    `layanan` ENUM('surat', 'aduan') NOT NULL,
    `layanan_id` INT UNSIGNED NOT NULL,
    `jenis_event` ENUM('submitted', 'status_changed') NOT NULL,
    `status_baru` VARCHAR(30) NULL,
    `event_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `read_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_masyarakat_notifikasi_event` (`event_key`),
    KEY `idx_masyarakat_notifikasi_unread` (`akun_masyarakat_id`, `read_at`, `created_at`, `id`),
    KEY `idx_masyarakat_notifikasi_layanan` (`layanan`, `layanan_id`),
    CONSTRAINT `fk_masyarakat_notifikasi_akun`
        FOREIGN KEY (`akun_masyarakat_id`) REFERENCES `akun_masyarakat` (`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
