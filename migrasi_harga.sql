-- =====================================================================
-- MIGRASI: menambah harga beli & harga jual pada tabel barang
-- Aman untuk database yang SUDAH berisi data: tidak ada data yang dihapus.
-- Cara pakai: phpMyAdmin > pilih database fotokopi_stok > tab "SQL" > tempel > Go.
-- Jalankan SEKALI saja, SEBELUM mengganti file PHP versi baru.
-- =====================================================================
USE fotokopi_stok;

ALTER TABLE barang
  ADD COLUMN harga_beli INT NOT NULL DEFAULT 0 AFTER stok_minimum,
  ADD COLUMN harga_jual INT NOT NULL DEFAULT 0 AFTER harga_beli;

-- Opsional: isi harga contoh untuk kode barang bawaan (hanya yang harganya masih 0).
UPDATE barang SET harga_beli = 48000, harga_jual = 55000 WHERE kode = 'KB001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 42000, harga_jual = 48000 WHERE kode = 'KB002' AND harga_beli = 0;
UPDATE barang SET harga_beli = 650000, harga_jual = 780000 WHERE kode = 'TN001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 120000, harga_jual = 150000 WHERE kode = 'TN002' AND harga_beli = 0;
UPDATE barang SET harga_beli = 70000, harga_jual = 85000 WHERE kode = 'TB001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 65000, harga_jual = 80000 WHERE kode = 'TB002' AND harga_beli = 0;
UPDATE barang SET harga_beli = 65000, harga_jual = 80000 WHERE kode = 'TB003' AND harga_beli = 0;
UPDATE barang SET harga_beli = 65000, harga_jual = 80000 WHERE kode = 'TB004' AND harga_beli = 0;
UPDATE barang SET harga_beli = 1200000, harga_jual = 1450000 WHERE kode = 'DR001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 3500, harga_jual = 5000 WHERE kode = 'ST001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 4000, harga_jual = 6000 WHERE kode = 'IS001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 2500, harga_jual = 4000 WHERE kode = 'MP001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 5000, harga_jual = 8000 WHERE kode = 'KL001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 24000, harga_jual = 30000 WHERE kode = 'PB001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 6000, harga_jual = 9000 WHERE kode = 'LK001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 75000, harga_jual = 95000 WHERE kode = 'PL001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 80000, harga_jual = 100000 WHERE kode = 'PL002' AND harga_beli = 0;
UPDATE barang SET harga_beli = 35000, harga_jual = 50000 WHERE kode = 'JL001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 40000, harga_jual = 55000 WHERE kode = 'CV001' AND harga_beli = 0;
UPDATE barang SET harga_beli = 15000, harga_jual = 22000 WHERE kode = 'BT001' AND harga_beli = 0;
