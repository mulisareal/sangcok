<div align="center">

<img src="public/header_img.png" alt="Sangcok - Keripik Pisang Coklat Lumer" width="100%" />

# 🍌 Sangcok Web

**Toko online keripik pisang, lengkap dengan tujuh lapisan sistem informasi:**
**TPS · OAS · KMS · MIS · DSS · ES · EIS**

<p>
  <img alt="React" src="https://img.shields.io/badge/React-19-61DAFB?logo=react&logoColor=white" />
  <img alt="Vite" src="https://img.shields.io/badge/Vite-7-646CFF?logo=vite&logoColor=white" />
  <img alt="React Router" src="https://img.shields.io/badge/React_Router-7-CA4245?logo=reactrouter&logoColor=white" />
  <img alt="PHP" src="https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white" />
  <img alt="MariaDB" src="https://img.shields.io/badge/MariaDB-10.4+-003545?logo=mariadb&logoColor=white" />
  <img alt="XAMPP" src="https://img.shields.io/badge/XAMPP-Apache_+_MySQL-FB7A24?logo=xampp&logoColor=white" />
</p>

<p>
  <a href="#mulai-cepat">Mulai cepat</a> ·
  <a href="#fitur-per-peran">Fitur</a> ·
  <a href="#lapisan-sistem">Sistem informasi</a> ·
  <a href="#dss-saw">DSS SAW</a> ·
  <a href="#eis">EIS</a> ·
  <a href="#database">Database</a> ·
  <a href="#api">API</a> ·
  <a href="#pemecahan-masalah">Masalah umum</a>
</p>

</div>

---

## 📖 Tentang

Sangcok adalah web e-commerce keripik pisang dengan **satu sisi pembeli** dan **satu sisi kantor**. Di sisi kantor, data transaksi diolah bertingkat oleh tujuh lapisan sistem informasi: dari mencatat pesanan (TPS) sampai satu layar ringkas untuk pimpinan (EIS).

Semua orang masuk lewat **satu pintu login yang sama**: satu tabel `pengguna`, satu endpoint `auth.php`, satu mekanisme token. Kolom `role` menentukan ke panel mana seseorang diarahkan.

> [!NOTE]
> Proyek ini **tidak memakai API pihak ketiga**. Seluruh backend adalah REST API buatan sendiri dengan PHP native + PDO, dan grafik digambar sendiri dengan SVG tanpa library chart.

### Sorotan

| | |
|---|---|
| 🛒 **E-commerce lengkap** | Katalog, keranjang, checkout, konfirmasi pembayaran dengan kode referensi, lacak pesanan |
| 👥 **4 peran bertingkat** | Customer, Staff, Manager, Admin. Wewenang dicek di server, bukan hanya disembunyikan di UI |
| 🧮 **DSS dengan SAW** | Ranking produk dan kinerja pegawai. Bobot diatur manajer, dan setiap langkah perhitungan ditampilkan |
| 🧠 **Sistem pakar** | Runut maju dan runut balik dengan faktor kepastian (CF) MYCIN, plus fasilitas penjelas |
| 🛫 **Layar eksekutif** | Skor kesehatan bisnis, balanced scorecard, proyeksi akhir bulan, dan data pesaing/bahan baku |
| 📚 **Manajemen pengetahuan** | Tim menulis panduan, admin memutuskan mana yang tayang ke customer |

---

<a id="mulai-cepat"></a>

## 🚀 Mulai cepat

### Prasyarat

| Perangkat | Versi yang diuji |
|---|---|
| [XAMPP](https://www.apachefriends.org/) (Apache + MariaDB + PHP) | PHP 8.2, MariaDB 10.4 |
| [Node.js](https://nodejs.org/) | 18 ke atas (diuji di 22) |

> [!IMPORTANT]
> Skrip database memakai sintaks `ADD COLUMN IF NOT EXISTS` milik **MariaDB**. MariaDB bawaan XAMPP sudah cocok. Kalau memakai MySQL murni, sintaks itu perlu disesuaikan.

### Langkah 1: Clone

```bash
git clone https://github.com/<username>/<nama-repo>.git
cd <nama-repo>
```

### Langkah 2: Taruh folder `api` di htdocs

Frontend memanggil API di `http://localhost/sangcok/api`, jadi folder `api` harus bisa diakses Apache di alamat itu.

<details>
<summary><b>Pilihan A: Junction (disarankan, perubahan kode langsung terpakai)</b></summary>

Jalankan di PowerShell (sebagai Administrator kalau diminta):

```powershell
New-Item -ItemType Directory -Force "C:\xampp\htdocs\sangcok"
New-Item -ItemType Junction -Path "C:\xampp\htdocs\sangcok\api" -Target "<lokasi-repo>\api"
```

</details>

<details>
<summary><b>Pilihan B: Salin folder</b></summary>

Salin folder `api` ke `C:\xampp\htdocs\sangcok\api`. Kekurangannya: setiap kali kode API berubah, folder itu harus disalin ulang.

</details>

<details>
<summary><b>Pilihan C: API di alamat lain</b></summary>

Salin `.env.example` menjadi `.env`, lalu ubah alamatnya:

```env
VITE_API_BASE=http://localhost/folder-lain/api
```

</details>

### Langkah 3: Siapkan database

1. Nyalakan **Apache** dan **MySQL** di XAMPP Control Panel.
2. Buka phpMyAdmin (`http://localhost/phpmyadmin`) dan buat database bernama **`sangcok`**.
3. Pilih database `sangcok`, buka tab **Import**, lalu impor dua file ini **berurutan**:

| Urutan | File | Isi |
|---|---|---|
| 1 | `api/backup_sangcok_sebelum_migrasi.sql` | Tabel dasar (pengguna, produk, kategori, transaksi, pembayaran, dst.) beserta data contoh |
| 2 | `api/database.sql` | Kolom, tabel, dan view tambahan untuk multi-peran, KMS, MIS, dan ES. Aman dijalankan berulang, tanpa `DROP TABLE` |

### Langkah 4: Jalankan penyiap data

Buka alamat-alamat ini di browser **sekali**, berurutan:

| # | Alamat | Fungsi |
|---|---|---|
| 1 | `http://localhost/sangcok/api/seed_users.php` | Akun admin, manager, dan staff |
| 2 | `http://localhost/sangcok/api/seed_knowledge.php` | 13 contoh artikel panduan |
| 3 | `http://localhost/sangcok/api/seed_mis.php` | Tabel MIS, snapshot harian, target bulanan. Ada tombol **tambah transaksi contoh** (120 hari) supaya grafik ada isinya |
| 4 | `http://localhost/sangcok/api/seed_dss.php` | Tabel DSS, bobot SAW, asumsi model, sekaligus memeriksa kecukupan data |
| 5 | `http://localhost/sangcok/api/seed_es.php` | Basis pengetahuan sistem pakar: 25 gejala, 12 diagnosa, 37 aturan |
| 6 | `http://localhost/sangcok/api/seed_eis.php` | Contoh data eksternal: harga pesaing, bahan baku, kondisi pasar |

Semua penyiap aman dibuka ulang, dan **tidak menimpa** data yang sudah kamu ubah sendiri (misalnya bobot SAW atau aturan pakar).

### Langkah 5: Jalankan frontend

> [!WARNING]
> Jalankan perintah ini **di folder yang berisi `package.json`**. Kalau dijalankan dari folder induknya, npm akan menampilkan `Missing script: "dev"`.

```bash
npm install
npm run dev
```

Buka `http://localhost:5173`, lalu masuk dengan salah satu akun demo di bawah.

### 🔑 Akun demo

<details>
<summary><b>Klik untuk melihat akun demo</b></summary>

Semua akun masuk lewat halaman **`/masuk`** yang sama.

| Peran | Email | Password | Panel |
|---|---|---|---|
| 🛡️ Admin | `admin@sangcok.id` | `admin123` | `/admin` |
| 📊 Manager | `manager@sangcok.id` | `manager123` | `/manager` |
| 👨‍🍳 Staff | `staff@sangcok.id` | `staff123` | `/staff` |
| 👨‍🍳 Staff | `staff2@sangcok.id` | `staff123` | `/staff` |
| 🛍️ Customer | `nadia@gmail.com` | `pembeli123` | `/` |
| 🛍️ Customer | `rian@gmail.com` | `pembeli123` | `/` |
| 🛍️ Customer | `melati@yahoo.com` | `pembeli123` | `/` |

Password customer di data contoh lama memakai format SHA-256 atau teks polos. Formatnya otomatis diubah ke **bcrypt** saat login pertama. Untuk menyeragamkan semua password customer menjadi `pembeli123`, pakai tombol di `seed_users.php`.

> [!CAUTION]
> Akun dan password ini hanya untuk demo lokal. Ganti semuanya sebelum aplikasi dipasang di server yang bisa diakses orang lain.

</details>

---

<a id="fitur-per-peran"></a>

## 👥 Fitur per peran

```mermaid
flowchart TD
    A["🛡️ Admin<br/>wewenang penuh, mengurus akun manager,<br/>memutuskan artikel tayang, mengubah aturan pakar"]
    M["📊 Manager<br/>produk, laporan, akun staff,<br/>EIS · MIS · DSS"]
    S["👨‍🍳 Staff<br/>antrian pesanan, verifikasi bayar, stok"]
    C["🛍️ Customer<br/>belanja, bayar, lacak pesanan"]
    A --> M --> S
    C -.->|di luar struktur kantor| S
```

| Menu | 🛍️ Customer | 👨‍🍳 Staff | 📊 Manager | 🛡️ Admin |
|---|:---:|:---:|:---:|:---:|
| Katalog, keranjang, checkout, lacak pesanan | ✅ | | | |
| Baca panduan publik | ✅ | ✅ | ✅ | ✅ |
| Antrian pesanan dan verifikasi pembayaran | | ✅ | ✅ | ✅ |
| Ubah stok | | ✅ | ✅ | ✅ |
| Tulis dan ajukan artikel panduan | | ✅ | ✅ | ✅ |
| Sistem Pakar: diagnosa dan konsultasi | | ✅ | ✅ | ✅ |
| Kelola produk dan laporan penjualan | | | ✅ | ✅ |
| **Layar Eksekutif (EIS)**, **Pusat MIS**, **Pusat DSS** | | | ✅ | ✅ |
| Kelola akun staff | | | ✅ | ✅ |
| Kelola akun **manager dan admin** | | | | ✅ |
| **Memutuskan** artikel tayang, internal, atau ditolak | | | | ✅ |
| **Mengubah aturan** sistem pakar | | | | ✅ |

<details>
<summary><b>Aturan wewenang antar peran</b></summary>

Dijaga di server pada `api/lib/auth.php` dan diulang di UI pada `src/utils/peran.js`:

1. **Mengubah akun orang lain hanya boleh ke bawah.** Manager tidak bisa menonaktifkan manager lain apalagi admin. Sesama admin dikecualikan, karena tidak ada peran di atasnya. Tidak ada yang boleh mengubah peran akunnya sendiri.
2. **Memberi peran boleh sampai setinggi peran sendiri.** Manager boleh merekrut manager, tapi tidak bisa membuat admin.
3. **Admin aktif terakhir tidak bisa dinonaktifkan**, supaya panel admin tidak pernah terkunci.
4. Halaman bertingkat memakai `minimal=` (bukan daftar peran), jadi admin otomatis boleh membuka panel manager dan staff.

Memanggil endpoint secara langsung tanpa wewenang tetap dibalas **403**.

</details>

<details>
<summary><b>Dashboard manager vs admin</b></summary>

| | 📊 Manager: *Ringkasan Bisnis* | 🛡️ Admin: *Ringkasan Kantor* |
|---|---|---|
| Fokus | Jalannya toko | Organisasi dan sistem |
| Isi | Omzet 7 hari, status pesanan, produk terlaris, metode bayar, kinerja staff, pesanan tertahan, stok menipis | Jumlah akun per peran, artikel menunggu keputusan, aktivitas pegawai |

EIS, MIS, dan DSS **sama** untuk keduanya. Satu-satunya beda: manager hanya bisa menghapus skenario DSS buatannya sendiri, sedangkan admin bisa menghapus semuanya.

</details>

---

## 🏗️ Arsitektur

```mermaid
flowchart LR
    subgraph FE["Frontend · React 19 + Vite"]
        UI["Halaman per peran<br/>src/pages"]
        CL["src/api/client.js<br/>fetch + Bearer token"]
        UI --> CL
    end

    subgraph BE["Backend · PHP 8 di Apache"]
        EP["Endpoint<br/>auth · orders · products · users<br/>knowledge · mis · dss · es · eis"]
        LIB["api/lib<br/>auth · order_flow · mis · dss · es · eis"]
        EP --> LIB
    end

    DB[("MariaDB<br/>database sangcok")]

    CL -- "JSON over HTTP" --> EP
    LIB -- PDO --> DB
```

| Lapisan | Teknologi |
|---|---|
| Frontend | React 19, React Router 7, Vite. CSS buatan sendiri (`src/index.css`) |
| Backend | PHP 8 native, PDO, prepared statement |
| Database | MariaDB (XAMPP) |
| Autentikasi | Token acak, disimpan di `localStorage`, dikirim lewat `Authorization: Bearer <token>`, berlaku 7 hari |

---

<a id="lapisan-sistem"></a>

## 🧱 Tujuh lapisan sistem informasi

Setiap lapisan **membaca hasil lapisan di bawahnya**, sehingga data mengalir dari transaksi mentah sampai ringkasan untuk pimpinan.

```mermaid
flowchart BT
    TPS["🧾 TPS · mencatat kejadian<br/>orders.php, products.php"]
    OAS["🗂️ OAS · jejak kerja kantor<br/>users.php, tabel log"]
    KMS["📚 KMS · pengetahuan tim<br/>knowledge.php"]
    MIS["🎯 MIS · meringkas jadi informasi<br/>mis.php"]
    DSS["🧭 DSS · membantu memutuskan<br/>dss.php"]
    ES["🧠 ES · menyimpulkan seperti pakar<br/>es.php"]
    EIS["🛫 EIS · satu layar untuk mengarahkan<br/>eis.php"]

    TPS --> MIS
    OAS --> ES
    KMS --> ES
    MIS --> DSS
    TPS --> DSS
    DSS --> ES
    MIS --> ES
    TPS --> EIS
    MIS --> EIS
    DSS --> EIS
    ES --> EIS
    KMS --> EIS
```

| Lapisan | Menjawab pertanyaan | Contoh keluaran |
|---|---|---|
| **TPS** | Apa yang terjadi barusan? | "Pesanan SNG-001 masuk, dibayar, dikirim" |
| **KMS** | Bagaimana cara melakukannya? | "Begini cara menyimpan keripik supaya tetap renyah" |
| **MIS** | Bagaimana kondisi bisnis? | "Omzet turun 24% dari bulan lalu, 3 produk kehabisan stok" |
| **DSS** | Sebaiknya berbuat apa? | "Pesan 40 pcs sebelum 3 hari lagi" |
| **ES** | Apa masalahnya dan kenapa? | "Operasional tersendat di verifikasi pembayaran, keyakinan 96%" |
| **EIS** | Secara keseluruhan sehat atau tidak? | "Bisnis sehat 78/100, omzet diproyeksikan 104% target" |

---

### 🧾 TPS: transaksi

<details>
<summary><b>Alur status pesanan</b></summary>

```mermaid
stateDiagram-v2
    direction LR
    [*] --> menunggu_pembayaran: customer checkout
    menunggu_pembayaran --> dikonfirmasi: staff konfirmasi
    dikonfirmasi --> diproses: mulai kemas
    diproses --> siap_kirim
    siap_kirim --> dikirim: serahkan ke kurir
    dikirim --> selesai
    menunggu_pembayaran --> dibatalkan
    dikonfirmasi --> dibatalkan
    selesai --> [*]
    dibatalkan --> [*]: stok dikembalikan
```

- Perpindahan status divalidasi di `api/lib/order_flow.php`, jadi status tidak bisa melompat sembarangan.
- Setiap perpindahan dicatat di `log_status_transaksi`: siapa, kapan, dan catatannya.
- Harga, ongkir, dan stok **dihitung ulang di server** saat checkout. Data harga dari browser tidak dipercaya.
- Membatalkan pesanan otomatis mengembalikan stok.

</details>

### 📚 KMS: pusat pengetahuan

<details>
<summary><b>Alur satu artikel dan format menulis</b></summary>

```mermaid
flowchart LR
    W["Staff / Manager / Admin<br/>menulis"] --> D[draft]
    D -->|ajukan| P[diajukan]
    P -->|admin memutuskan| T["terbit<br/>dibaca customer"]
    P --> I["internal<br/>hanya tim kantor"]
    P --> R["ditolak<br/>+ alasan, kembali ke penulis"]
    T -.->|disunting staff/manager| P
```

Aturan yang dijaga server:

1. **Hanya status `terbit` yang tampil di halaman publik.** Membuka slug artikel internal lewat URL dibalas 404.
2. **Artikel tayang yang disunting staff atau manager otomatis kembali ke antrean admin**, supaya isi yang dibaca customer tidak berubah diam-diam.
3. Setiap perpindahan status tercatat di `log_pengetahuan`.

Penulis tidak perlu tahu HTML. Isi dirender sebagai teks, sehingga tidak ada markup atau skrip yang bisa diselipkan:

| Tulis | Hasil |
|---|---|
| `## Subjudul` | subjudul |
| `- poin` | daftar bertitik |
| `1. langkah` | daftar bernomor |
| `**penting**` | huruf tebal |

</details>

### 🎯 MIS: Sistem Informasi Manajemen

<details>
<summary><b>Enam laporan, analisis ABC dan RFM, snapshot harian</b></summary>

| Laporan | Menjawab | Isi utama |
|---|---|---|
| `eksekutif` | Naik atau turun? | 8 KPI dengan pembanding periode lalu dan capaian target |
| `penjualan` | Omzet datang dari mana? | Tren harian + rata-rata bergerak 7 hari, per kategori, per metode bayar, pola hari |
| `produk` | Produk mana yang menghidupi toko? | Klasifikasi **ABC/Pareto**, margin, produk tidak laku, perkiraan stok habis |
| `pelanggan` | Siapa yang bertahan? | Segmentasi **RFM**, pelanggan baru vs kembali, pelanggan yang mulai menjauh |
| `operasional` | Lancar atau tersendat? | Corong status, lama tiap tahap, kinerja tim |
| `peringatan` | Apa yang perlu ditindak? | Laporan pengecualian dengan tingkat gawat dan saran tindakan |

- **ABC/Pareto.** Kelas A menyumbang sampai 80% omzet kumulatif, B sampai 95%, sisanya C. Stok kelas A tidak boleh kosong.
- **RFM.** *Recency*, *Frequency*, *Monetary*. Hasilnya segmen juara, setia, baru, aktif, mulai menjauh, dan menghilang.
- **Sembilan peringatan.** Stok habis, stok menipis, pembayaran belum diverifikasi, pesanan menggantung > 2 hari, margin < 15%, produk tidak laku 60 hari, pelanggan langganan menghilang, omzet turun > 20%, target diperkirakan meleset.
- **Snapshot harian.** Tabel `mis_snapshot_harian` menyimpan angka harian yang dibekukan supaya laporan periodik cepat dan stabil.
- **Target bulanan.** Disimpan di `mis_target` dan dipakai juga oleh EIS.
- **Ekspor CSV** untuk diolah di Excel.

</details>

---

<a id="dss-saw"></a>

## 🧭 DSS: Pembobotan SAW

DSS memakai **Simple Additive Weighting (SAW)** untuk dua keputusan. Prinsipnya:

> **Manajer menentukan seberapa penting tiap kriteria (bobot). Sistem mengambil nilai tiap alternatif secara otomatis dari data transaksi.** Bobot berlaku sama untuk semua alternatif, jadi tidak ada penilaian subjektif per orang atau per produk.

```mermaid
flowchart LR
    W["① Manajer menetapkan<br/>bobot kriteria<br/>tabel dss_kriteria"] --> X
    T["Data kerja tercatat otomatis<br/>transaksi · pembayaran<br/>pengetahuan · produk"] --> X
    X["② Matriks keputusan X"] --> R["③ Normalisasi R<br/>benefit: x / max<br/>cost: min / x"]
    R --> V["④ V = Σ W × r"]
    V --> K["⑤ Ranking"]
```

<details open>
<summary><b>Keputusan 1: Peringkat Kinerja Pegawai</b></summary>

Alternatif: akun **staff dan manager** yang aktif. Admin tidak dinilai.

| Kode | Kriteria | Dicatat saat | Sumber data | Jenis | Bobot awal |
|---|---|---|---|---|---|
| C1 | Pesanan ditangani | Staff mengubah status pesanan | `transaksi.ditangani_oleh` | benefit | 25% |
| C2 | Tingkat penyelesaian (%) | Pesanan diberi status selesai | `status_transaksi = 'selesai'` | benefit | 20% |
| C3 | Lama penyelesaian (jam) | Pesanan selesai | `tanggal_transaksi` → `waktu_selesai` | **cost** | 20% |
| C4 | Pembayaran diverifikasi | Staff mengonfirmasi pembayaran | `pembayaran.diverifikasi_oleh` | benefit | 15% |
| C5 | Pesanan tanpa batal (%) | Pesanan dibatalkan | 100% − tingkat batal | benefit | 10% |
| C6 | Panduan disetujui | Admin menyetujui artikel | `pengetahuan.dibuat_oleh` | benefit | 10% |

Produktivitas diukur dari **output kerja**, bukan dari lama login. C5 sengaja ditulis sebagai benefit, karena rumus cost `min / x` tidak bisa memakai min = 0 untuk pegawai yang tidak pernah batal.

</details>

<details>
<summary><b>Keputusan 2: Prioritas Produk</b></summary>

Alternatif: produk dengan `is_aktif = 1`. Penjualan dari pesanan yang dibatalkan tidak dihitung.

| Kode | Kriteria | Rumus | Sumber data | Bobot awal |
|---|---|---|---|---|
| C1 | Volume penjualan | Jumlah unit terjual | `SUM(detail_transaksi.jumlah)` | 30% |
| C2 | Margin keuntungan | (harga − modal) ÷ harga | `produk.harga`, `produk.harga_modal` | 25% |
| C3 | Sumbangan omzet | Total rupiah | `SUM(detail_transaksi.subtotal)` | 25% |
| C4 | Perputaran stok | Unit terjual ÷ stok saat ini | `qty ÷ produk.stok` | 20% |

Semua kriteria produk berjenis benefit. Hasil ranking dipakai juga di tab **Ringkasan**: 3 produk teratas disarankan jadi produk utama promosi, dan produk terbawah yang tidak laku disarankan untuk dipaketkan atau ditinjau harganya.

</details>

<details>
<summary><b>🧮 Contoh perhitungan langkah demi langkah</b></summary>

Tiga pegawai dengan bobot awal (25, 20, 20, 15, 10, 10):

| | C1 | C2 % | C3 jam | C4 | C5 % | C6 |
|---|---|---|---|---|---|---|
| Budi | 40 | 90 | 20 | 30 | 95 | 2 |
| Sari | 30 | 95 | 15 | 25 | 100 | 1 |
| Dedi | 20 | 80 | 30 | 10 | 90 | 0 |

**Normalisasi.**
- C1 Budi (benefit): 40 ÷ 40 = **1**
- C3 Budi (cost): 15 ÷ 20 = **0,75**, karena Sari yang tercepat (15 jam)

**Nilai preferensi Budi:**

| | C1 | C2 | C3 | C4 | C5 | C6 | |
|---|---|---|---|---|---|---|---|
| r | 1 | 0,947 | 0,75 | 1 | 0,95 | 1 | |
| × W | 0,25 | 0,20 | 0,20 | 0,15 | 0,10 | 0,10 | |
| = | 0,25 | 0,189 | 0,15 | 0,15 | 0,095 | 0,10 | **V = 0,9345** |

**Ranking:** Budi 0,9345 → Sari 0,8625 → Dedi 0,5334.

**Kalau bobot diubah** menjadi C1 = 10, C2 = 35, C3 = 30, C4 = 10, C5 = 10, C6 = 5 (kecepatan lebih penting daripada jumlah), Sari naik ke peringkat 1 (0,9333), dan Budi turun ke peringkat 2 (0,9016).

**Kalau ada pegawai baru** yang lebih unggul, nilai pegawai lama bisa ikut turun walaupun datanya tidak berubah. Ini karena normalisasi memakai nilai max dan min **antar alternatif**, sehingga nilai SAW bersifat relatif.

</details>

<details>
<summary><b>Mengatur bobot di aplikasi</b></summary>

Buka **Pusat DSS → tab Pembobotan SAW**, lalu pilih *Prioritas Produk* atau *Peringkat Pegawai*.

| Aksi | Keterangan |
|---|---|
| **Coba** | Geser bobot dan lihat hasilnya langsung tanpa menyimpan. Total boleh bukan 100, karena W selalu dibagi total |
| **Simpan** | Total **wajib tepat 100%**. Pengubah dan waktunya tercatat di `dss_kriteria.diubah_oleh` dan `waktu_diubah` |
| **Reset** | Kembalikan ke bobot awal |

Hasil SAW **tidak disimpan**: setiap kali halaman dibuka, sistem menghitung ulang dari data terbaru. Pesanan baru, pembatalan, perubahan stok, atau bergesernya rentang tanggal langsung mengubah ranking.

> [!TIP]
> Menambah **pegawai** cukup dengan membuat akun staff/manager aktif, karena alternatif terbaca otomatis. Menambah **kriteria** baru membutuhkan perubahan kode: daftarkan di `DSS_KRITERIA_AWAL` (`api/lib/dss.php`), lalu hitung nilainya di `dss_data_pegawai()` atau `dss_alternatif_produk()` (`api/dss.php`).

</details>

<details>
<summary><b>Model pendukung dan asumsi yang bisa diubah</b></summary>

| Tab | Menjawab | Model |
|---|---|---|
| 🧭 Ringkasan | Hari ini harus apa dulu? | Gabungan semua model jadi daftar tindakan berurutan |
| 📉 Peramalan | Berapa yang akan terjual? | 5 metode (MA, WMA, eksponensial α 0,3 dan 0,6, regresi linear), dipilih yang MAE-nya terkecil |
| 📦 Pengadaan | Kapan dan berapa harus pesan stok? | Stok pengaman, titik pesan ulang, EOQ |
| 💸 Simulasi Harga | Kalau harga diubah, apa akibatnya? | Elastisitas harga + titik laba optimum `u* = (P + e(P − C)) / (−2eP)` |
| ⚖️ Titik Impas | Harus jual berapa supaya tidak rugi? | Analisis BEP |
| 🎛️ Asumsi & Skenario | Mengatur dasar perhitungan | Tabel `dss_parameter` dan `dss_skenario` |

| Asumsi | Nilai awal |
|---|---|
| Lama pengadaan stok | 3 hari |
| Tingkat layanan stok | 95% |
| Biaya sekali memesan | Rp25.000 |
| Biaya simpan per tahun | 20% dari harga modal |
| Elastisitas harga | −1,2 |
| Biaya tetap per bulan | Rp3.000.000 |
| Rentang data analisis | 90 hari |

Tiga bagian DSS menurut Sprague & Carlson: **basis data** (tabel transaksi dan snapshot MIS), **basis model** (`api/lib/dss.php`), dan **antarmuka** (`api/dss.php` + `src/pages/dss`).

</details>

---

### 🧠 ES: Sistem Pakar

<details>
<summary><b>Basis pengetahuan, runut maju/balik, faktor kepastian</b></summary>

| Bagian | Letak |
|---|---|
| Basis pengetahuan | Tabel `es_gejala` (25), `es_diagnosa` (12), `es_aturan` (37) |
| Basis fakta | Dikumpulkan otomatis dari TPS, MIS, DSS, KMS, dan OAS |
| Mesin inferensi | `api/lib/es.php` |
| Fasilitas penjelas | Setiap kesimpulan membawa rantai penalaran dan buktinya |

**Runut maju (forward chaining)** dipakai untuk diagnosa otomatis. Gejala yang menunjuk kesimpulan sama saling menguatkan dengan rumus CF MYCIN:

```
CF(gabungan) = CF1 + CF2 × (1 − CF1)
```

**Runut balik (backward chaining)** dipakai untuk konsultasi terpandu. Sistem hanya menanyakan gejala yang paling menentukan, dan berhenti begitu keyakinan melewati 90% atau jawaban sisanya tidak akan mengubah hasil.

Contoh keluaran fasilitas penjelas:

```
[KRITIS] Operasional tersendat di verifikasi pembayaran  (96% Sangat yakin)
   TPS  Ada pembayaran yang menunggu diverifikasi    CF 1 × 0,9 = 0,90  → 0,90
   TPS  Ada pesanan menggantung lebih dari dua hari  CF 1 × 0,6 = 0,60  → 0,96
   panduan KMS : SOP verifikasi pembayaran transfer
```

Aturan disimpan di database, sehingga **admin** bisa menambah, menyetel, dan menghapus aturan tanpa menyentuh kode.

</details>

---

<a id="eis"></a>

## 🛫 EIS: Layar Eksekutif

EIS menggabungkan data **dari dalam** toko (semua lapisan) dengan data **dari luar** toko (pesaing, bahan baku, pasar), lalu meringkasnya menjadi lampu 🟢🟡🔴 dan satu skor kesehatan.

<details open>
<summary><b>Empat tab</b></summary>

| Tab | Isi |
|---|---|
| **Kokpit** | Skor kesehatan 0–100, 4 KPI utama dengan banding bulan lalu dan tahun lalu, proyeksi akhir bulan, balanced scorecard, status tiap lapisan, kesimpulan sistem pakar |
| **Tren Bulanan** | Tahun berjalan vs tahun lalu, arah tren (regresi linear), bulan terbaik, grafik omzet dan laba |
| **Telusur** | Drill-down satu bulan per kategori → produk, per metode bayar, atau per pelanggan |
| **Pasar & Pesaing** | Posisi harga vs pesaing, tekanan bahan baku ke margin, pertumbuhan Sangcok vs pasar, formulir pencatatan |

</details>

<details>
<summary><b>Skor kesehatan dan balanced scorecard</b></summary>

| Sudut pandang | Indikator | Lapisan |
|---|---|---|
| 💰 Keuangan | Proyeksi omzet vs target, pertumbuhan omzet, margin kotor, capaian titik impas | MIS, DSS |
| 🙋 Pelanggan | Pelanggan baru, pelanggan yang kembali, tingkat pembatalan | MIS, TPS |
| ⚙️ Proses internal | Pesanan tertunda > 2 hari, lama pesanan sampai selesai, stok aman, masalah kritis sistem pakar | TPS, ES |
| 📚 Tim & pengetahuan | Pegawai aktif 7 hari, panduan tayang, panduan mengendap | OAS, KMS |
| 🌐 Posisi di pasar | Jarak harga dari pesaing, tekanan bahan baku, pertumbuhan vs pasar | Data eksternal |

**Perhitungan skor:** 🟢 = 1, 🟡 = 0,5, 🔴 = 0. Indikator ⚪ (datanya belum ada) tidak ikut dihitung.

```
skor = rata-rata nilai lampu × 100
≥ 80 Sehat · 60–79 Perlu diwaspadai · < 60 Butuh tindakan
```

Contoh: dari 10 indikator, 6 hijau, 2 kuning, 2 merah → (6 + 1 + 0) ÷ 10 × 100 = **70, Perlu diwaspadai**.

**Pembanding yang adil:** pada tanggal 10, omzet bulan ini dibandingkan dengan tanggal 1–10 bulan lalu, bukan sebulan penuh.

</details>

<details>
<summary><b>Data eksternal: cara input dan cara hitung</b></summary>

Data luar toko **tidak bisa diambil dari transaksi**, jadi dicatat manual oleh manager atau admin lewat **EIS → Pasar & Pesaing → ✍️ Catat data eksternal**, dan disimpan di tabel `eis_eksternal`.

| Jenis | Contoh isian | Dipakai untuk |
|---|---|---|
| `pesaing` | Kripik X - Coklat 200g, Rp20.000, pembanding: Keripik Pisang Coklat | Posisi harga Sangcok vs rata-rata pesaing |
| `bahan_baku` | Pisang kepok, Rp7.500/kg, porsi modal 45% | Dampak kenaikan bahan baku ke modal dan margin |
| `pasar` | Inflasi bahan makanan, indeks minat pencarian | Kondisi di luar kendali toko |
| `pertumbuhan_pasar` | Pertumbuhan penjualan camilan per bulan (%) | Pangsa pasar Sangcok membesar atau menyusut |

> [!TIP]
> Pakai **nama yang persis sama** untuk pengamatan berulang, karena tren dikelompokkan berdasarkan nama.

**Tekanan bahan baku** = kenaikan harga 3 bulan × porsi bahan di modal, lalu dijumlahkan untuk semua bahan:

| Bahan | Naik 3 bulan | Porsi modal | Dampak ke modal |
|---|---|---|---|
| Pisang kepok | 5,6% | 45% | 2,52% |
| Minyak goreng | 3,9% | 20% | 0,78% |
| Kemasan pouch | 4,2% | 15% | 0,63% |
| **Total** | | | **3,93% → 🟡** (≤ 2% hijau, ≤ 5% kuning) |

> [!NOTE]
> Isi bawaan dari `seed_eis.php` adalah **data rekaan** untuk demonstrasi. Ganti dengan pengamatan sungguhan sebelum dipakai mengambil keputusan. EIS memberi peringatan kalau catatan terakhir sudah lebih dari 45 hari.

</details>

---

<a id="database"></a>

## 🗄️ Database

```mermaid
erDiagram
    pengguna ||--o{ transaksi : "membeli (id_pengguna)"
    pengguna ||--o{ transaksi : "menangani (ditangani_oleh)"
    transaksi ||--|{ detail_transaksi : berisi
    produk ||--o{ detail_transaksi : terjual
    kategori ||--o{ produk : mengelompokkan
    transaksi ||--o| pembayaran : dibayar
    pengguna ||--o{ pembayaran : "memverifikasi"
    transaksi ||--o{ log_status_transaksi : "jejak status"
    produk ||--o{ mutasi_stok : "kartu stok"
    pengguna ||--o{ pengetahuan : menulis
    pengetahuan ||--o{ log_pengetahuan : "jejak status"
    es_diagnosa ||--o{ es_aturan : disimpulkan
    es_gejala ||--o{ es_aturan : memicu
    pengetahuan |o--o{ es_diagnosa : "panduan solusi"
    produk |o--o{ eis_eksternal : "pembanding pesaing"
    pengguna ||--o{ dss_kriteria : "mengubah bobot"
```

<details>
<summary><b>Daftar tabel per lapisan</b></summary>

| Lapisan | Tabel |
|---|---|
| Inti / TPS | `pengguna`, `produk`, `kategori`, `transaksi`, `detail_transaksi`, `pembayaran`, `log_status_transaksi`, `mutasi_stok`, `log_login` |
| KMS | `pengetahuan`, `log_pengetahuan` |
| MIS | `mis_snapshot_harian`, `mis_target` |
| DSS | `dss_kriteria` (bobot SAW), `dss_parameter` (asumsi model), `dss_skenario` (simulasi tersimpan) |
| ES | `es_gejala`, `es_diagnosa`, `es_aturan`, `es_konsultasi` |
| EIS | `eis_eksternal` (data luar toko). Membaca juga `mis_target` |

**View:** `v_performa_produk`, `v_omzet_harian`, `v_kinerja_staff`, `v_ringkasan_transaksi`, `v_pengetahuan_publik`, `v_riwayat_transaksi`.

Tabel DSS dan EIS dibuat oleh `seed_dss.php` dan `seed_eis.php`, bukan oleh `database.sql`.

Nama kolom di database berbahasa Indonesia, sedangkan balasan JSON memakai istilah Inggris (`name`, `price`, `stock`) supaya seragam dengan komponen React.

</details>

---

<a id="api"></a>

## 🔌 Referensi API

Alamat dasar: `http://localhost/sangcok/api`. Endpoint yang butuh login membaca header `Authorization: Bearer <token>`. Kolom *Akses* menyebut peran **minimal**, dan peran di atasnya otomatis ikut boleh.

<details>
<summary><b>TPS, akun, dan laporan</b></summary>

| Endpoint | Akses | Kegunaan |
|---|---|---|
| `POST auth.php` `{mode: login \| register \| logout \| profil}` | publik | Masuk, daftar, keluar, ubah profil |
| `GET auth.php?action=me` | login | Data user dari token |
| `GET products.php` | publik | Katalog produk aktif |
| `GET products.php?action=kelola` | staff | Termasuk produk nonaktif |
| `POST products.php?action=create \| update \| toggle \| delete` | manager | Kelola produk |
| `POST products.php?action=stock` | staff | Tambah atau koreksi stok |
| `GET categories.php` · `POST ?action=create` | publik · manager | Kategori |
| `POST orders.php?action=create` | customer | Buat pesanan |
| `GET orders.php?action=list \| detail` | login | Daftar pesanan sesuai peran |
| `POST orders.php?action=status` | staff | Majukan status pesanan |
| `POST orders.php?action=bayar` | customer | Klaim sudah membayar |
| `POST orders.php?action=konfirmasi` | staff | Sahkan pembayaran |
| `POST orders.php?action=cancel` | sesuai aturan | Batalkan + kembalikan stok |
| `GET dashboard.php` | login | Data dashboard sesuai peran |
| `GET users.php` · `POST ?action=create \| update \| toggle \| reset_password` | manager | Kelola akun |
| `GET reports.php?from=&to=` | manager | Laporan penjualan |

</details>

<details>
<summary><b>KMS dan MIS</b></summary>

| Endpoint | Akses | Kegunaan |
|---|---|---|
| `GET knowledge.php?action=publik \| baca` | publik | Panduan yang sudah tayang |
| `GET knowledge.php?action=list \| detail` | staff | Daftar kerja + antrean admin |
| `POST knowledge.php?action=create \| update \| ajukan \| hapus` | staff | Tulis dan ajukan artikel |
| `POST knowledge.php?action=putuskan \| visibilitas` | **admin** | Terbit / internal / ditolak, tarik atau tayangkan ulang |
| `GET mis.php?action=eksekutif \| penjualan \| produk \| pelanggan \| operasional \| peringatan` | manager | Enam laporan MIS |
| `GET mis.php?action=target` · `POST ?action=target_simpan` | manager | Target bulanan |
| `POST mis.php?action=snapshot` · `GET ?action=snapshot_lihat` | manager | Ringkasan harian |
| `GET mis.php?action=ekspor&laporan=` | manager | Unduh CSV |

</details>

<details>
<summary><b>DSS, ES, dan EIS</b></summary>

| Endpoint | Akses | Kegunaan |
|---|---|---|
| `GET dss.php?action=saw&keputusan=produk \| pegawai` | manager | Pembobotan SAW lengkap tiap langkah |
| `GET dss.php?action=saw&keputusan=pegawai&b_rata_jam=40` | manager | Coba bobot tanpa menyimpan |
| `POST dss.php?action=kriteria_simpan \| kriteria_reset` | manager | Simpan atau reset bobot |
| `GET dss.php?action=ringkasan \| peramalan \| pengadaan \| simulasi \| impas` | manager | Model pendukung |
| `GET dss.php?action=parameter` · `POST ?action=parameter_simpan \| parameter_reset` | manager | Asumsi model |
| `GET dss.php?action=skenario` · `POST ?action=skenario_simpan \| skenario_hapus` | manager | Skenario tersimpan |
| `GET es.php?action=diagnosa \| fakta \| jelaskan \| riwayat \| basis` | staff | Diagnosa dan basis pengetahuan |
| `POST es.php?action=mulai \| jawab` | staff | Konsultasi terpandu |
| `POST es.php?action=aturan_simpan \| aturan_hapus` | **admin** | Ubah aturan pakar |
| `GET eis.php?action=kokpit \| tren \| telusur \| pasar` | manager | Layar eksekutif |
| `POST eis.php?action=eksternal_simpan \| eksternal_hapus` | manager | Catat atau hapus data eksternal |

</details>

---

## 📁 Struktur proyek

<details>
<summary><b>Lihat struktur folder</b></summary>

```
.
├─ api/                          Backend PHP
│  ├─ config/database.php        Koneksi PDO (host, user, password, nama database)
│  ├─ lib/
│  │  ├─ response.php            CORS, baca body, kirim JSON
│  │  ├─ auth.php                Token login, tingkat peran, aturan wewenang
│  │  ├─ order_flow.php          Aturan alur status pesanan
│  │  ├─ knowledge.php           Alur dan wewenang artikel
│  │  ├─ mis.php                 Periode, perbandingan, ABC, RFM, snapshot
│  │  ├─ dss.php                 SAW, peramalan, EOQ, elastisitas, titik impas
│  │  ├─ es.php                  Mesin inferensi dan faktor kepastian
│  │  └─ eis.php                 Lampu, skor, proyeksi, analisis data eksternal
│  ├─ auth.php · products.php · categories.php · orders.php
│  ├─ dashboard.php · users.php · reports.php · knowledge.php
│  ├─ mis.php · dss.php · es.php · eis.php
│  ├─ seed_*.php                 Penyiap tabel dan data contoh
│  ├─ backup_sangcok_sebelum_migrasi.sql   Skema dasar + data contoh
│  └─ database.sql               Skema tambahan (aman, tanpa DROP)
├─ public/                       Gambar statis
└─ src/                          Frontend React
   ├─ api/client.js              Pembungkus fetch + token
   ├─ context/AppContext.jsx     State login, keranjang, notifikasi
   ├─ routes/ProtectedRoute.jsx  Penjaga halaman berdasarkan peran
   ├─ layouts/                   Kerangka dashboard kantor
   ├─ utils/peran.js             Sumber tunggal aturan peran dan menu
   ├─ components/                Navbar, kartu produk, tabel pesanan, UI
   └─ pages/
      ├─ (customer)              Home, Menu, Cart, Checkout, MyOrders, Pengetahuan
      ├─ staff/ · manager/ · admin/ · kerja/
      ├─ mis/                    Pusat MIS
      ├─ dss/                    Pusat DSS: SAW + model pendukung
      ├─ es/                     Sistem Pakar
      └─ eis/                    Layar Eksekutif
```

</details>

---

## 🔒 Keamanan

- Password disimpan dengan `password_hash()` (bcrypt). Format lama otomatis di-upgrade saat login.
- Semua query memakai **prepared statement PDO**.
- Harga, ongkir, dan stok dihitung ulang di server saat checkout.
- Token berlaku 7 hari dan langsung dicabut saat akun dinonaktifkan.
- Batas wewenang diperiksa di server. Endpoint yang dipanggil langsung tanpa izin dibalas **403**.
- Isi artikel dirender sebagai teks, bukan HTML, sehingga aman dari skrip sisipan.

---

<a id="pemecahan-masalah"></a>

## 🛠️ Pemecahan masalah

<details>
<summary><b><code>npm error Missing script: "dev"</code></b></summary>

Perintah dijalankan di folder yang salah. Pindah dulu ke folder yang berisi `package.json`, lalu jalankan ulang `npm run dev`.

</details>

<details>
<summary><b>Halaman kosong, produk tidak muncul, atau login selalu gagal</b></summary>

- Pastikan Apache dan MySQL sudah menyala di XAMPP.
- Buka `http://localhost/sangcok/api/products.php` di browser. Kalau muncul JSON daftar produk, API sudah jalan. Kalau 404, berarti folder `api` belum ada di htdocs (lihat [Langkah 2](#langkah-2-taruh-folder-api-di-htdocs)).
- Kalau API ada di alamat lain, atur `VITE_API_BASE` di `.env`, lalu jalankan ulang `npm run dev`.
- Kalau password MySQL-mu tidak kosong, ubah `api/config/database.php`.

</details>

<details>
<summary><b>Grafik MIS/DSS/EIS kosong atau ramalan bernilai nol</b></summary>

Data contoh punya tanggal akhir yang tetap. Setelah beberapa hari, hari-hari terakhir menjadi kosong. Buka `http://localhost/sangcok/api/seed_mis.php?lanjutkan=1` untuk menambal hari yang kosong tanpa menyentuh data lama.

</details>

<details>
<summary><b>Data EIS Pasar & Pesaing ditandai basi</b></summary>

Catatan eksternal terakhir sudah lebih dari 45 hari. Catat data baru di tab Pasar & Pesaing, atau segarkan data contoh dengan `http://localhost/sangcok/api/seed_eis.php?ulang=1`. Data yang kamu ketik sendiri tidak ikut terhapus.

</details>

<details>
<summary><b>Jumlah staff di dashboard berbeda dengan di SAW</b></summary>

Memang berbeda karena cakupannya tidak sama:

| | Kartu kinerja di dashboard | Pembobotan SAW |
|---|---|---|
| Peran | staff, manager, **admin** | staff dan manager **aktif** |
| Rentang | Sepanjang waktu | 30/60/90/180 hari (bisa dipilih) |

</details>

---

## ⚠️ Keterbatasan yang diketahui

| Bagian | Keterbatasan | Ide perbaikan |
|---|---|---|
| SAW pegawai, C1 | `ditangani_oleh` ditimpa staff yang **terakhir** mengubah status, sehingga kerja staff sebelumnya tidak terhitung | Hitung dari `log_status_transaksi` |
| SAW pegawai, C3 | Lama penyelesaian dihitung sejak pesanan dibuat, jadi ikut menghitung waktu tunggu pembayaran pembeli | Hitung sejak pembayaran terverifikasi |
| SAW produk, C4 | Perputaran memakai stok **saat ini**, bukan rata-rata persediaan | Pakai (stok awal + stok akhir) ÷ 2 dari `mutasi_stok` |
| SAW, kriteria | Menambah kriteria baru membutuhkan perubahan kode | Kriteria dinamis dengan rumus yang bisa dipilih |
| Model DSS | Peramalan mengikuti pola masa lalu, dan simulasi harga menganggap elastisitas tetap | Gunakan hasilnya sebagai bahan pertimbangan, bukan keputusan akhir |
| ES | Kesimpulan hanya sekuat aturan yang ditulis, dan CF adalah penilaian pakar, bukan statistik | Setel ulang aturan lewat halaman basis pengetahuan |

---

<div align="center">

Dibuat dengan 🍌 dan ☕ untuk **Sangcok - Keripik Pisang Coklat Lumer**

</div>
