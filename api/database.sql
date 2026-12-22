-- =====================================================================
--  SANGCOK - PENAMBAHAN SKEMA UNTUK SISTEM MULTI ROLE
--  (Customer / Staff / Manager / Admin)
--
--  Satu tabel `pengguna` dipakai bersama oleh pembeli dan seluruh orang
--  kantor, sehingga semuanya login lewat pintu yang sama. Yang membedakan
--  hanya kolom `role`:
--      pembeli -> pelanggan toko
--      staff   -> mengerjakan antrian pesanan dan stok
--      manager -> mengatur produk, laporan, dan akun staff
--      admin   -> wewenang penuh, termasuk mengatur akun manager
--
--  File ini MENAMBAH kolom, tabel, dan view ke database `sangcok`
--  yang sudah ada. Tidak ada DROP TABLE dan tidak ada data yang dihapus.
--  Aman dijalankan berulang kali karena memakai IF NOT EXISTS.
--
--  Cara pakai:
--    phpMyAdmin -> pilih database `sangcok` -> tab SQL -> tempel isi file
--    (atau tab Import -> pilih file ini)
--
--  Setelah itu buka:
--    http://localhost/sangcok/api/seed_users.php     (akun admin/manager/staff)
--    http://localhost/sangcok/api/seed_knowledge.php (contoh artikel panduan)
--    http://localhost/sangcok/api/seed_mis.php       (ringkasan harian MIS)
--    http://localhost/sangcok/api/seed_dss.php       (asumsi model DSS)
--    http://localhost/sangcok/api/seed_es.php        (basis pengetahuan ES)
-- =====================================================================

USE sangcok;

-- Pastikan emoji dan huruf beraksen tersimpan benar.
SET NAMES utf8mb4;

-- =====================================================================
--  1. PENGGUNA  -  tambah peran staff, manager, admin, plus token login
-- =====================================================================

-- Peran lama: pembeli, admin. Peran baru: staff, manager.
-- Nilai lama tetap valid, jadi baris yang sudah ada tidak terganggu.
ALTER TABLE pengguna
  MODIFY COLUMN role ENUM('pembeli','staff','manager','admin') NOT NULL DEFAULT 'pembeli';

ALTER TABLE pengguna
  ADD COLUMN IF NOT EXISTS api_token        VARCHAR(80) DEFAULT NULL AFTER status_akun,
  ADD COLUMN IF NOT EXISTS token_expired_at DATETIME    DEFAULT NULL AFTER api_token,
  ADD COLUMN IF NOT EXISTS terakhir_login   DATETIME    DEFAULT NULL AFTER token_expired_at;

ALTER TABLE pengguna ADD INDEX IF NOT EXISTS idx_pengguna_role  (role);
ALTER TABLE pengguna ADD INDEX IF NOT EXISTS idx_pengguna_token (api_token);

-- Peran `admin` adalah tingkat tertinggi dan TIDAK diubah menjadi manager.
-- Akun admin lama dari versi sebelumnya langsung menjadi admin sistem baru.
-- (Versi awal file ini sempat menaikkannya jadi manager; kalau kamu sudah
--  terlanjur menjalankannya, seed_users.php akan menyiapkan akun admin.)

-- =====================================================================
--  2. PRODUK  -  tambah data yang dibutuhkan katalog & dashboard
-- =====================================================================
ALTER TABLE produk
  ADD COLUMN IF NOT EXISTS harga_modal  DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER harga,
  ADD COLUMN IF NOT EXISTS stok_minimum INT           NOT NULL DEFAULT 10 AFTER stok,
  ADD COLUMN IF NOT EXISTS terjual      INT           NOT NULL DEFAULT 0 AFTER stok_minimum,
  ADD COLUMN IF NOT EXISTS gambar       VARCHAR(255)  DEFAULT NULL AFTER terjual,
  ADD COLUMN IF NOT EXISTS is_aktif     TINYINT(1)    NOT NULL DEFAULT 1 AFTER gambar;

ALTER TABLE produk ADD INDEX IF NOT EXISTS idx_produk_aktif (is_aktif);

-- Perkiraan harga modal 65% dari harga jual, boleh diubah manager lewat web.
UPDATE produk SET harga_modal = ROUND(harga * 0.65) WHERE harga_modal = 0;

-- Isi kolom terjual dari transaksi yang sudah ada.
UPDATE produk p
SET p.terjual = (
  SELECT COALESCE(SUM(d.jumlah), 0)
  FROM detail_transaksi d
  JOIN transaksi t ON t.id_transaksi = d.id_transaksi
  WHERE d.id_produk = p.id_produk AND t.status_transaksi <> 'dibatalkan'
);

-- =====================================================================
--  3. KATEGORI  -  ikon dan status tayang
-- =====================================================================
ALTER TABLE kategori
  ADD COLUMN IF NOT EXISTS ikon     VARCHAR(16) DEFAULT NULL AFTER deskripsi,
  ADD COLUMN IF NOT EXISTS is_aktif TINYINT(1)  NOT NULL DEFAULT 1 AFTER ikon;

UPDATE kategori SET ikon = '🍫' WHERE nama_kategori = 'Rasa Manis'     AND ikon IS NULL;
UPDATE kategori SET ikon = '🧀' WHERE nama_kategori = 'Rasa Gurih'     AND ikon IS NULL;
UPDATE kategori SET ikon = '🌶️' WHERE nama_kategori = 'Rasa Pedas'     AND ikon IS NULL;
UPDATE kategori SET ikon = '🎁' WHERE nama_kategori = 'Paket Bundling' AND ikon IS NULL;
UPDATE kategori SET ikon = '🍌' WHERE ikon IS NULL;

-- =====================================================================
--  4. TRANSAKSI  -  status kerja staff, penanggung jawab, rincian biaya
-- =====================================================================

-- Status lama tetap ada, ditambah dua tahap kerja dapur/gudang.
ALTER TABLE transaksi
  MODIFY COLUMN status_transaksi
    ENUM('menunggu_pembayaran','dikonfirmasi','diproses','siap_kirim','dikirim','selesai','dibatalkan')
    NOT NULL DEFAULT 'menunggu_pembayaran';

ALTER TABLE transaksi
  ADD COLUMN IF NOT EXISTS no_hp          VARCHAR(20)   DEFAULT NULL AFTER alamat_kirim,
  ADD COLUMN IF NOT EXISTS catatan        VARCHAR(255)  DEFAULT NULL AFTER no_hp,
  ADD COLUMN IF NOT EXISTS subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER catatan,
  ADD COLUMN IF NOT EXISTS diskon         DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER ongkir,
  ADD COLUMN IF NOT EXISTS ditangani_oleh INT           DEFAULT NULL AFTER status_transaksi,
  ADD COLUMN IF NOT EXISTS alasan_batal   VARCHAR(255)  DEFAULT NULL AFTER ditangani_oleh,
  ADD COLUMN IF NOT EXISTS waktu_selesai  DATETIME      DEFAULT NULL AFTER alasan_batal;

ALTER TABLE transaksi ADD INDEX IF NOT EXISTS idx_transaksi_status  (status_transaksi);
ALTER TABLE transaksi ADD INDEX IF NOT EXISTS idx_transaksi_tanggal (tanggal_transaksi);

-- Kolom ditangani_oleh menyimpan id staff, jadi perlu dikunci ke tabel
-- pengguna. ON DELETE SET NULL dipilih supaya menghapus akun staff tidak
-- ikut menghapus riwayat pesanannya, hanya nama penanggung jawabnya hilang.
-- Catatan sintaks: di MariaDB, IF NOT EXISTS ditulis SESUDAH FOREIGN KEY,
-- bukan sesudah CONSTRAINT. Dengan begitu baris ini aman dijalankan berulang.
ALTER TABLE transaksi
  ADD CONSTRAINT fk_transaksi_penangan FOREIGN KEY IF NOT EXISTS (ditangani_oleh)
  REFERENCES pengguna(id_pengguna) ON DELETE SET NULL;

-- Subtotal transaksi lama dihitung ulang dari rinciannya.
UPDATE transaksi t
SET t.subtotal = (
  SELECT COALESCE(SUM(d.subtotal), 0) FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi
)
WHERE t.subtotal = 0;

-- Transaksi yang sudah selesai diberi waktu selesai perkiraan.
UPDATE transaksi
SET waktu_selesai = tanggal_transaksi
WHERE status_transaksi = 'selesai' AND waktu_selesai IS NULL;

-- =====================================================================
--  5. PEMBAYARAN  -  tahap verifikasi oleh staff
-- =====================================================================
ALTER TABLE pembayaran
  MODIFY COLUMN status_bayar
    ENUM('belum_bayar','menunggu_verifikasi','lunas','gagal','dikembalikan')
    NOT NULL DEFAULT 'belum_bayar';

ALTER TABLE pembayaran
  ADD COLUMN IF NOT EXISTS kode_referensi    VARCHAR(60) DEFAULT NULL AFTER jumlah_bayar,
  ADD COLUMN IF NOT EXISTS diverifikasi_oleh INT         DEFAULT NULL AFTER status_bayar;

-- Sama seperti ditangani_oleh: kolom ini menyimpan id pengguna yang
-- menyahkan pembayaran, jadi ikut dikunci ke tabel pengguna.
ALTER TABLE pembayaran
  ADD CONSTRAINT fk_pembayaran_verifikator FOREIGN KEY IF NOT EXISTS (diverifikasi_oleh)
  REFERENCES pengguna(id_pengguna) ON DELETE SET NULL;

-- =====================================================================
--  6. TABEL BARU  -  jejak audit status dan kartu stok
-- =====================================================================
CREATE TABLE IF NOT EXISTS log_status_transaksi (
  id_log        INT AUTO_INCREMENT PRIMARY KEY,
  id_transaksi  INT          NOT NULL,
  status        VARCHAR(30)  NOT NULL,
  catatan       VARCHAR(255) DEFAULT NULL,
  diubah_oleh   INT          DEFAULT NULL,
  waktu         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_log_transaksi (id_transaksi),
  CONSTRAINT fk_logstatus_transaksi FOREIGN KEY (id_transaksi) REFERENCES transaksi(id_transaksi) ON DELETE CASCADE,
  CONSTRAINT fk_logstatus_pengguna FOREIGN KEY (diubah_oleh)  REFERENCES pengguna(id_pengguna)   ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mutasi_stok (
  id_mutasi    INT AUTO_INCREMENT PRIMARY KEY,
  id_produk    INT          NOT NULL,
  tipe         ENUM('masuk','keluar','penyesuaian') NOT NULL,
  jumlah       INT          NOT NULL,
  stok_akhir   INT          NOT NULL,
  id_transaksi INT          DEFAULT NULL,
  catatan      VARCHAR(255) DEFAULT NULL,
  dibuat_oleh  INT          DEFAULT NULL,
  waktu        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_mutasi_produk (id_produk),
  CONSTRAINT fk_mutasi_produk    FOREIGN KEY (id_produk)    REFERENCES produk(id_produk)       ON DELETE CASCADE,
  CONSTRAINT fk_mutasi_transaksi FOREIGN KEY (id_transaksi) REFERENCES transaksi(id_transaksi) ON DELETE SET NULL,
  CONSTRAINT fk_mutasi_pengguna  FOREIGN KEY (dibuat_oleh)  REFERENCES pengguna(id_pengguna)   ON DELETE SET NULL
) ENGINE=InnoDB;

-- Riwayat status untuk transaksi lama supaya timeline tidak kosong.
INSERT INTO log_status_transaksi (id_transaksi, status, catatan, diubah_oleh, waktu)
SELECT t.id_transaksi, t.status_transaksi, 'Data awal sebelum sistem multi role', NULL, t.tanggal_transaksi
FROM transaksi t
WHERE NOT EXISTS (
  SELECT 1 FROM log_status_transaksi l WHERE l.id_transaksi = t.id_transaksi
);

-- =====================================================================
--  7. VIEW BARU  -  sumber angka dashboard manager
--     (view lama v_riwayat_transaksi tidak diubah)
-- =====================================================================

-- Performa tiap produk: jumlah terjual, omzet, estimasi laba
CREATE OR REPLACE VIEW v_performa_produk AS
SELECT
  p.id_produk,
  p.nama_produk,
  p.varian_rasa,
  k.nama_kategori,
  p.harga,
  p.stok,
  p.stok_minimum,
  COALESCE(SUM(d.jumlah), 0)                                AS qty_terjual,
  COALESCE(SUM(d.subtotal), 0)                              AS omzet,
  COALESCE(SUM(d.jumlah * (p.harga - p.harga_modal)), 0)    AS estimasi_laba
FROM produk p
LEFT JOIN kategori k         ON k.id_kategori = p.id_kategori
LEFT JOIN detail_transaksi d ON d.id_produk = p.id_produk
LEFT JOIN transaksi t        ON t.id_transaksi = d.id_transaksi AND t.status_transaksi <> 'dibatalkan'
GROUP BY p.id_produk, p.nama_produk, p.varian_rasa, k.nama_kategori, p.harga, p.stok, p.stok_minimum;

-- Omzet harian
CREATE OR REPLACE VIEW v_omzet_harian AS
SELECT
  DATE(t.tanggal_transaksi) AS tanggal,
  COUNT(*)                  AS jumlah_transaksi,
  SUM(t.total_bayar)        AS omzet,
  SUM(CASE WHEN t.status_transaksi = 'selesai' THEN 1 ELSE 0 END) AS transaksi_selesai
FROM transaksi t
WHERE t.status_transaksi <> 'dibatalkan'
GROUP BY DATE(t.tanggal_transaksi);

-- Kinerja tim kantor (staff, manager, admin): transaksi ditangani & selesai
CREATE OR REPLACE VIEW v_kinerja_staff AS
SELECT
  u.id_pengguna,
  u.nama_lengkap,
  u.email,
  u.role,
  u.status_akun,
  COUNT(t.id_transaksi)                                            AS transaksi_ditangani,
  SUM(CASE WHEN t.status_transaksi = 'selesai' THEN 1 ELSE 0 END)  AS transaksi_selesai,
  COALESCE(SUM(CASE WHEN t.status_transaksi <> 'dibatalkan' THEN t.total_bayar ELSE 0 END), 0) AS total_omzet
FROM pengguna u
LEFT JOIN transaksi t ON t.ditangani_oleh = u.id_pengguna
WHERE u.role IN ('staff','manager','admin')
GROUP BY u.id_pengguna, u.nama_lengkap, u.email, u.role, u.status_akun;

-- Ringkasan transaksi + nama staff + jumlah item
CREATE OR REPLACE VIEW v_ringkasan_transaksi AS
SELECT
  t.id_transaksi,
  t.kode_transaksi,
  t.tanggal_transaksi,
  t.status_transaksi,
  t.total_bayar,
  b.nama_lengkap AS nama_pembeli,
  s.nama_lengkap AS nama_staff,
  p.status_bayar,
  p.metode_bayar,
  (SELECT COALESCE(SUM(d.jumlah), 0) FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi) AS total_item
FROM transaksi t
LEFT JOIN pengguna b   ON b.id_pengguna = t.id_pengguna
LEFT JOIN pengguna s   ON s.id_pengguna = t.ditangani_oleh
LEFT JOIN pembayaran p ON p.id_transaksi = t.id_transaksi;

-- =====================================================================
--  8. PENGETAHUAN  -  pusat panduan yang ditulis tim, disetujui admin
-- =====================================================================
--
--  Alur kerjanya:
--    staff/manager/admin menulis  -> draft
--    penulis mengajukan           -> diajukan
--    admin memutuskan             -> terbit   (dibaca customer)
--                                 -> internal (hanya tim kantor)
--                                 -> ditolak  (dikembalikan + alasan)
--
--  Hanya status `terbit` yang keluar di halaman publik, dan hanya admin
--  yang boleh memindahkan artikel ke status itu.
CREATE TABLE IF NOT EXISTS pengetahuan (
  id_pengetahuan INT AUTO_INCREMENT PRIMARY KEY,
  judul          VARCHAR(160) NOT NULL,
  slug           VARCHAR(180) NOT NULL,
  ringkasan      VARCHAR(300) NOT NULL,
  isi            MEDIUMTEXT   NOT NULL,
  kategori       VARCHAR(40)  NOT NULL DEFAULT 'panduan_belanja',
  ikon           VARCHAR(16)  DEFAULT NULL,
  status         ENUM('draft','diajukan','terbit','internal','ditolak') NOT NULL DEFAULT 'draft',
  catatan_admin  VARCHAR(255) DEFAULT NULL,
  dibuat_oleh    INT          DEFAULT NULL,
  diputus_oleh   INT          DEFAULT NULL,
  dilihat        INT          NOT NULL DEFAULT 0,
  waktu_dibuat   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  waktu_diubah   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  waktu_diputus  DATETIME     DEFAULT NULL,
  UNIQUE KEY uq_pengetahuan_slug (slug),
  INDEX idx_pengetahuan_status   (status),
  INDEX idx_pengetahuan_kategori (kategori),
  CONSTRAINT fk_pengetahuan_penulis FOREIGN KEY (dibuat_oleh)  REFERENCES pengguna(id_pengguna) ON DELETE SET NULL,
  CONSTRAINT fk_pengetahuan_admin   FOREIGN KEY (diputus_oleh) REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Jejak siapa mengubah status artikel apa, supaya keputusan admin terlacak.
CREATE TABLE IF NOT EXISTS log_pengetahuan (
  id_log         INT AUTO_INCREMENT PRIMARY KEY,
  id_pengetahuan INT          NOT NULL,
  status         VARCHAR(20)  NOT NULL,
  catatan        VARCHAR(255) DEFAULT NULL,
  diubah_oleh    INT          DEFAULT NULL,
  waktu          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_logpengetahuan_artikel (id_pengetahuan),
  CONSTRAINT fk_logpengetahuan_artikel FOREIGN KEY (id_pengetahuan) REFERENCES pengetahuan(id_pengetahuan) ON DELETE CASCADE,
  CONSTRAINT fk_logpengetahuan_pengguna FOREIGN KEY (diubah_oleh)   REFERENCES pengguna(id_pengguna)       ON DELETE SET NULL
) ENGINE=InnoDB;

-- Artikel siap tayang beserta nama penulisnya, dipakai halaman publik.
CREATE OR REPLACE VIEW v_pengetahuan_publik AS
SELECT
  p.id_pengetahuan,
  p.judul,
  p.slug,
  p.ringkasan,
  p.isi,
  p.kategori,
  p.ikon,
  p.dilihat,
  p.waktu_diputus AS waktu_terbit,
  u.nama_lengkap  AS nama_penulis
FROM pengetahuan p
LEFT JOIN pengguna u ON u.id_pengguna = p.dibuat_oleh
WHERE p.status = 'terbit';

-- =====================================================================
--  9. MIS  -  tabel penunjang Sistem Informasi Manajemen
-- =====================================================================
--
--  Lapisan MIS tidak mencatat transaksi baru. Tugasnya meringkas apa yang
--  sudah tercatat supaya manajemen bisa mengambil keputusan.
--
--  mis_snapshot_harian : angka harian yang sudah dibekukan. Tabel transaksi
--                        terus berubah, sedangkan laporan periodik butuh
--                        angka yang stabil dan cepat dibaca tanpa menghitung
--                        ulang seluruh riwayat setiap kali halaman dibuka.
--  mis_target          : target bulanan, supaya realisasi bisa dibandingkan
--                        dengan rencana, bukan cuma dengan bulan lalu.
CREATE TABLE IF NOT EXISTS mis_snapshot_harian (
  tanggal        DATE PRIMARY KEY,
  jumlah_order   INT           NOT NULL DEFAULT 0,
  order_batal    INT           NOT NULL DEFAULT 0,
  order_selesai  INT           NOT NULL DEFAULT 0,
  omzet          DECIMAL(14,2) NOT NULL DEFAULT 0,
  ongkir         DECIMAL(14,2) NOT NULL DEFAULT 0,
  laba_kotor     DECIMAL(14,2) NOT NULL DEFAULT 0,
  produk_terjual INT           NOT NULL DEFAULT 0,
  pelanggan_unik INT           NOT NULL DEFAULT 0,
  pelanggan_baru INT           NOT NULL DEFAULT 0,
  nilai_batal    DECIMAL(14,2) NOT NULL DEFAULT 0,
  dihitung_pada  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS mis_target (
  id_target             INT AUTO_INCREMENT PRIMARY KEY,
  periode               CHAR(7)       NOT NULL,          -- format YYYY-MM
  target_omzet          DECIMAL(14,2) NOT NULL DEFAULT 0,
  target_order          INT           NOT NULL DEFAULT 0,
  target_laba           DECIMAL(14,2) NOT NULL DEFAULT 0,
  target_pelanggan_baru INT           NOT NULL DEFAULT 0,
  catatan               VARCHAR(255)  DEFAULT NULL,
  dibuat_oleh           INT           DEFAULT NULL,
  waktu_diubah          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mis_target_periode (periode),
  CONSTRAINT fk_mistarget_pengguna FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
--  10. DSS  -  tabel penunjang Sistem Pendukung Keputusan
-- =====================================================================
--
--  DSS berdiri di atas data yang sama dengan MIS, tapi menjalankan model
--  perhitungan untuk membantu memutuskan langkah berikutnya. Dua tabel
--  ini yang membedakannya dari sekadar laporan:
--
--  dss_parameter : asumsi model yang boleh diubah manajer. Lama pengadaan,
--                  tingkat layanan stok, elastisitas harga, dan seterusnya.
--                  Mengubahnya langsung mengubah hasil semua model, dan itu
--                  memang maksudnya. Model mengikuti pertimbangan orang yang
--                  memutuskan, bukan sebaliknya.
--  dss_skenario  : simulasi yang pernah dijalankan lalu disimpan, supaya
--                  beberapa pilihan bisa dibandingkan lintas waktu.
CREATE TABLE IF NOT EXISTS dss_parameter (
  kode         VARCHAR(40)   PRIMARY KEY,
  nilai        DECIMAL(16,4) NOT NULL DEFAULT 0,
  satuan       VARCHAR(20)   DEFAULT NULL,
  label        VARCHAR(120)  NOT NULL,
  keterangan   VARCHAR(255)  DEFAULT NULL,
  diubah_oleh  INT           DEFAULT NULL,
  waktu_diubah DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_dssparam_pengguna FOREIGN KEY (diubah_oleh)
    REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS dss_skenario (
  id_skenario  INT AUTO_INCREMENT PRIMARY KEY,
  nama         VARCHAR(120) NOT NULL,
  jenis        ENUM('harga','pengadaan','prioritas','impas','campuran') NOT NULL DEFAULT 'harga',
  asumsi       TEXT         DEFAULT NULL,
  hasil        TEXT         DEFAULT NULL,
  catatan      VARCHAR(255) DEFAULT NULL,
  dibuat_oleh  INT          DEFAULT NULL,
  waktu_dibuat DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_dss_skenario_jenis (jenis),
  CONSTRAINT fk_dsskenario_pengguna FOREIGN KEY (dibuat_oleh)
    REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Nilai awal tiap asumsi. INSERT IGNORE dipakai supaya nilai yang sudah
-- pernah diubah manajer tidak tertimpa saat file ini dijalankan ulang.
INSERT IGNORE INTO dss_parameter (kode, nilai, satuan, label, keterangan) VALUES
  ('lead_time_hari',      3,       'hari',      'Lama pengadaan stok',
   'Berapa hari dari pesan ke pemasok sampai barang siap dijual lagi.'),
  ('tingkat_layanan',     95,      'persen',    'Tingkat layanan stok',
   'Seberapa sering kita mau stok tetap tersedia. Makin tinggi, makin tebal stok pengaman.'),
  ('biaya_pesan',         25000,   'rupiah',    'Biaya sekali memesan',
   'Ongkos kirim pemasok, administrasi, dan waktu yang terpakai tiap kali memesan.'),
  ('biaya_simpan_persen', 20,      'persen',    'Biaya simpan per tahun',
   'Perkiraan biaya menyimpan satu barang selama setahun, dihitung dari harga modalnya.'),
  ('elastisitas_harga',   -1.2,    'koefisien', 'Elastisitas harga',
   'Kalau harga naik 1%, permintaan turun berapa %. Nilai -1,2 berarti turun 1,2%.'),
  ('biaya_tetap_bulanan', 3000000, 'rupiah',    'Biaya tetap per bulan',
   'Sewa, listrik, gaji tetap. Dipakai menghitung titik impas.'),
  ('hari_analisis',       90,      'hari',      'Rentang data analisis',
   'Berapa hari ke belakang yang dipakai model sebagai dasar perhitungan.');

-- =====================================================================
--  11. ES  -  basis pengetahuan Sistem Pakar
-- =====================================================================
--
--  Lapisan paling atas. Mengumpulkan fakta dari TPS, OAS, KMS, MIS, dan
--  DSS, lalu menarik kesimpulan memakai aturan JIKA-MAKA yang ditulis
--  pakar beserta faktor kepastiannya.
--
--  Aturan sengaja disimpan di database, bukan ditulis di dalam kode.
--  Itu syarat sebuah sistem pakar: pakarnya harus bisa menambah dan
--  mengoreksi aturan tanpa menyentuh program.
--
--  es_gejala     : apa saja yang bisa diamati, dan dari lapisan mana
--  es_diagnosa   : kesimpulan yang bisa ditarik, boleh menunjuk artikel KMS
--  es_aturan     : JIKA gejala MAKA diagnosa, dengan CF pakar
--  es_konsultasi : jejak tiap diagnosa dan konsultasi yang pernah dijalankan
CREATE TABLE IF NOT EXISTS es_gejala (
  kode       VARCHAR(10)  PRIMARY KEY,
  nama       VARCHAR(160) NOT NULL,
  pertanyaan VARCHAR(255) DEFAULT NULL,
  lapisan    VARCHAR(10)  NOT NULL DEFAULT 'TANYA',
  keterangan VARCHAR(255) DEFAULT NULL,
  INDEX idx_es_gejala_lapisan (lapisan)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS es_diagnosa (
  kode           VARCHAR(10)  PRIMARY KEY,
  nama           VARCHAR(160) NOT NULL,
  tingkat        ENUM('kritis','perhatian','info') NOT NULL DEFAULT 'perhatian',
  penjelasan     TEXT         NOT NULL,
  saran          TEXT         NOT NULL,
  id_pengetahuan INT          DEFAULT NULL,
  tautan_panel   VARCHAR(120) DEFAULT NULL,
  INDEX idx_es_diagnosa_tingkat (tingkat),
  CONSTRAINT fk_esdiagnosa_pengetahuan FOREIGN KEY (id_pengetahuan)
    REFERENCES pengetahuan(id_pengetahuan) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS es_aturan (
  id_aturan     INT AUTO_INCREMENT PRIMARY KEY,
  kode_diagnosa VARCHAR(10)  NOT NULL,
  kode_gejala   VARCHAR(10)  NOT NULL,
  cf_pakar      DECIMAL(4,3) NOT NULL DEFAULT 0.600,
  catatan       VARCHAR(255) DEFAULT NULL,
  diubah_oleh   INT          DEFAULT NULL,
  waktu_diubah  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_es_aturan (kode_diagnosa, kode_gejala),
  CONSTRAINT fk_esaturan_diagnosa FOREIGN KEY (kode_diagnosa)
    REFERENCES es_diagnosa(kode) ON DELETE CASCADE,
  CONSTRAINT fk_esaturan_gejala FOREIGN KEY (kode_gejala)
    REFERENCES es_gejala(kode) ON DELETE CASCADE,
  CONSTRAINT fk_esaturan_pengguna FOREIGN KEY (diubah_oleh)
    REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS es_konsultasi (
  id_konsultasi INT AUTO_INCREMENT PRIMARY KEY,
  jenis         ENUM('otomatis','terpandu') NOT NULL DEFAULT 'otomatis',
  tujuan        VARCHAR(10)  DEFAULT NULL,
  fakta         TEXT         DEFAULT NULL,
  hasil         TEXT         DEFAULT NULL,
  cf_tertinggi  DECIMAL(4,3) DEFAULT NULL,
  selesai       TINYINT(1)   NOT NULL DEFAULT 0,
  dibuat_oleh   INT          DEFAULT NULL,
  waktu_dibuat  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  waktu_diubah  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_es_konsultasi_jenis (jenis),
  CONSTRAINT fk_eskonsultasi_pengguna FOREIGN KEY (dibuat_oleh)
    REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Isi basis pengetahuannya dibuat lewat seed_es.php, bukan di sini, karena
-- kalimat penjelasan dan tautan ke artikel KMS lebih mudah dirawat di PHP.

-- =====================================================================
--  Selesai. Cek hasilnya:
--    SELECT role, COUNT(*) FROM pengguna GROUP BY role;
--    SELECT * FROM v_performa_produk ORDER BY qty_terjual DESC LIMIT 5;
--    SELECT status, COUNT(*) FROM pengetahuan GROUP BY status;
--
--  Isi contoh artikel pengetahuan dibuat lewat:
--    http://localhost/sangcok/api/seed_knowledge.php
--
--  Ringkasan harian MIS dihitung lewat:
--    http://localhost/sangcok/api/seed_mis.php
--
--  Asumsi model DSS disiapkan lewat:
--    http://localhost/sangcok/api/seed_dss.php
--
--  Basis pengetahuan Sistem Pakar diisi lewat:
--    http://localhost/sangcok/api/seed_es.php
-- =====================================================================
