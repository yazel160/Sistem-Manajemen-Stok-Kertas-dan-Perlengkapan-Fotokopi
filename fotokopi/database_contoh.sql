-- =====================================================================
-- DATA CONTOH untuk demo. Database: Sistem Informasi Manajemen Stok Kertas dan Perlengkapan Fotokopi
-- Cara pakai: buka phpMyAdmin > tab "Import" > pilih file ini > Go.
-- PERHATIAN: file ini menghapus tabel lama lalu membuatnya ulang,
-- jadi jangan di-import lagi kalau datamu sudah terisi.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS fotokopi_stok
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fotokopi_stok;

DROP TABLE IF EXISTS mutasi_stok;
DROP TABLE IF EXISTS barang;
DROP TABLE IF EXISTS supplier;
DROP TABLE IF EXISTS users;

-- Pengguna sistem. Petugas: kelola barang dan catat mutasi. Pemilik: memantau dan membaca laporan.
CREATE TABLE users (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  nama       VARCHAR(100) NOT NULL,
  username   VARCHAR(50)  NOT NULL UNIQUE,
  password   VARCHAR(255) NOT NULL,
  role       ENUM('petugas','pemilik') NOT NULL DEFAULT 'petugas',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Data barang. Barang yang sudah dipakai transaksi tidak dihapus, cukup dinonaktifkan (aktif = 0).
-- Kolom stok adalah saldo berjalan; nilainya selalu sama dengan jumlah mutasi_stok barang tsb.
CREATE TABLE barang (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  kode         VARCHAR(20)  NOT NULL UNIQUE,
  nama         VARCHAR(100) NOT NULL,
  kategori     VARCHAR(30)  NOT NULL,
  satuan       VARCHAR(20)  NOT NULL,           -- satuan dasar (semua mutasi memakai satuan ini)
  stok_minimum INT NOT NULL DEFAULT 0,
  harga_beli   INT NOT NULL DEFAULT 0,           -- harga beli per satuan dasar (Rp)
  harga_jual   INT NOT NULL DEFAULT 0,           -- harga jual per satuan dasar (Rp)
  stok         INT NOT NULL DEFAULT 0,
  aktif        TINYINT(1) NOT NULL DEFAULT 1,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Data supplier (opsional dipilih saat penerimaan barang)
CREATE TABLE supplier (
  id      INT AUTO_INCREMENT PRIMARY KEY,
  nama    VARCHAR(100) NOT NULL,
  telepon VARCHAR(30)  NULL,
  alamat  VARCHAR(200) NULL
) ENGINE=InnoDB;

-- Mutasi stok: awal (stok awal, sekali per barang), masuk (penerimaan), keluar (pemakaian/penjualan)
CREATE TABLE mutasi_stok (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  tanggal     DATE NOT NULL,
  barang_id   INT  NOT NULL,
  jenis       ENUM('awal','masuk','keluar') NOT NULL,
  jumlah      INT  NOT NULL,
  supplier_id INT  NULL,
  catatan     VARCHAR(150) NULL,
  user_id     INT  NULL,                        -- petugas yang mencatat
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mut_barang   FOREIGN KEY (barang_id)   REFERENCES barang(id)   ON DELETE RESTRICT,
  CONSTRAINT fk_mut_supplier FOREIGN KEY (supplier_id) REFERENCES supplier(id) ON DELETE RESTRICT,
  CONSTRAINT fk_mut_user     FOREIGN KEY (user_id)     REFERENCES users(id)    ON DELETE SET NULL,
  INDEX idx_mut_barang_tgl (barang_id, tanggal),
  INDEX idx_mut_tanggal (tanggal)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Data contoh
-- Login petugas : petugas / petugas123
-- Login pemilik : pemilik / pemilik123
-- ---------------------------------------------------------------------
INSERT INTO users (nama, username, password, role) VALUES
('Petugas Fotokopi', 'petugas', '$2y$10$PDU4ybfjHdcIq49FIKHOT.1xcvlCDBeEHW3a/.vqN7budhzAGTTcC', 'petugas'),
('Pemilik Fotokopi', 'pemilik', '$2y$10$EcQ0t2SBQYBzqfBztzGJCe7J1frCLdD/fLzg4rxGJUR8P7s8DXBma', 'pemilik');

INSERT INTO supplier (nama, telepon, alamat) VALUES
('Supplier Kertas (contoh)', '0711-000001', 'Palembang'),
('Supplier Tinta (contoh)',  '0711-000002', 'Palembang'),
('Supplier ATK (contoh)',    '0711-000003', 'Palembang');

-- Kertas hanya satu jenis: A4. Nilai stok di bawah sudah sama dengan hasil mutasi contoh.
INSERT INTO barang (kode, nama, kategori, satuan, stok_minimum, harga_beli, harga_jual, stok, aktif) VALUES
('KB001', 'Kertas A4 HVS 80 gr', 'Kertas', 'Rim', 5, 48000, 55000, 10, 1),
('TB001', 'Tinta Printer', 'Tinta & Toner', 'Botol', 3, 70000, 85000, 5, 1),
('TN001', 'Toner Fotokopi', 'Tinta & Toner', 'Cartridge', 2, 650000, 780000, 1, 1),
('ST001', 'Staples', 'Alat Tulis', 'Kotak', 4, 3500, 5000, 12, 1),
('IS001', 'Isi Staples', 'Alat Tulis', 'Box', 5, 4000, 6000, 15, 1),
('MP001', 'Map Plastik', 'Alat Tulis', 'Pcs', 10, 2500, 4000, 30, 1),
('PL001', 'Plastik Laminating', 'Lainnya', 'Pak', 2, 75000, 95000, 4, 1);

INSERT INTO mutasi_stok (tanggal, barang_id, jenis, jumlah, supplier_id, catatan, user_id) VALUES
(CURDATE() - INTERVAL 14 DAY, 1, 'awal',   20, NULL, 'Stok awal',   1),
(CURDATE() - INTERVAL 8 DAY,  1, 'keluar',  6, NULL, 'Pemakaian',   1),
(CURDATE() - INTERVAL 3 DAY,  1, 'keluar',  4, NULL, 'Pemakaian',   1),
(CURDATE() - INTERVAL 14 DAY, 2, 'awal',   10, NULL, 'Stok awal',   1),
(CURDATE() - INTERVAL 6 DAY,  2, 'keluar',  3, NULL, 'Pemakaian',   1),
(CURDATE() - INTERVAL 1 DAY,  2, 'keluar',  2, NULL, 'Pemakaian',   1),
(CURDATE() - INTERVAL 14 DAY, 3, 'awal',    5, NULL, 'Stok awal',   1),
(CURDATE() - INTERVAL 5 DAY,  3, 'keluar',  3, NULL, 'Ganti toner', 1),
(CURDATE() - INTERVAL 2 DAY,  3, 'keluar',  1, NULL, 'Ganti toner', 1),
(CURDATE() - INTERVAL 14 DAY, 4, 'awal',   15, NULL, 'Stok awal',   1),
(CURDATE() - INTERVAL 4 DAY,  4, 'keluar',  3, NULL, 'Pemakaian',   1),
(CURDATE() - INTERVAL 14 DAY, 5, 'awal',   20, NULL, 'Stok awal',   1),
(CURDATE() - INTERVAL 4 DAY,  5, 'keluar',  5, NULL, 'Pemakaian',   1),
(CURDATE() - INTERVAL 14 DAY, 6, 'awal',   30, NULL, 'Stok awal',   1),
(CURDATE() - INTERVAL 10 DAY, 6, 'masuk',  20, 3,    'Pembelian',   1),
(CURDATE() - INTERVAL 7 DAY,  6, 'keluar', 20, NULL, 'Dijual',      1),
(CURDATE() - INTERVAL 14 DAY, 7, 'awal',    4, NULL, 'Stok awal',   1),
(CURDATE() - INTERVAL 11 DAY, 7, 'masuk',   2, 1,    'Pembelian',   1),
(CURDATE() - INTERVAL 9 DAY,  7, 'keluar',  2, NULL, 'Dijual',      1);
