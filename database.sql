-- =====================================================================
-- Database: Sistem Informasi Manajemen Stok Kertas dan Perlengkapan Fotokopi
-- Cara pakai: buka phpMyAdmin > tab "Import" > pilih file ini > Go.
-- PERHATIAN: file ini menghapus tabel lama lalu membuatnya ulang,
-- jadi jangan di-import lagi kalau datamu sudah terisi.
-- =====================================================================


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
-- Data awal: hanya dua akun login. Data barang, supplier, dan mutasi masih KOSONG.
-- Login petugas : petugas / petugas123
-- Login pemilik : pemilik / pemilik123
-- (Untuk demo dengan data contoh, import database_contoh.sql sebagai gantinya.)
-- ---------------------------------------------------------------------
INSERT INTO users (nama, username, password, role) VALUES
('Petugas Fotokopi', 'petugas', '$2y$10$PDU4ybfjHdcIq49FIKHOT.1xcvlCDBeEHW3a/.vqN7budhzAGTTcC', 'petugas'),
('Pemilik Fotokopi', 'pemilik', '$2y$10$EcQ0t2SBQYBzqfBztzGJCe7J1frCLdD/fLzg4rxGJUR8P7s8DXBma', 'pemilik');
