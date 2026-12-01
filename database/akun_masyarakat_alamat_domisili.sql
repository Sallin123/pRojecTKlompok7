-- Jalankan satu kali pada database aktif setelah backup.
-- Menambahkan alamat domisili opsional tanpa mengubah data akun yang sudah ada.

ALTER TABLE `akun_masyarakat`
    ADD COLUMN `alamat_domisili` VARCHAR(1000) NULL AFTER `no_hp`;
