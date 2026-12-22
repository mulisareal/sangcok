<?php
/**
 * ENDPOINT: /api/mis.php   -  Sistem Informasi Manajemen (MIS)
 *
 * Semua laporan di sini untuk manager ke atas. Staff tidak perlu melihatnya
 * karena isinya bahan keputusan, bukan daftar kerja harian.
 *
 *   GET  ?action=eksekutif    -> KPI utama + target + banding periode lalu
 *   GET  ?action=penjualan    -> tren omzet, kategori, metode bayar, pola hari
 *   GET  ?action=produk       -> analisis ABC, margin, produk lambat, risiko stok
 *   GET  ?action=pelanggan    -> segmentasi RFM, baru vs kembali, pelanggan teratas
 *   GET  ?action=operasional  -> corong status, lama tiap tahap, kinerja tim
 *   GET  ?action=peringatan   -> laporan pengecualian + saran tindakan
 *   GET  ?action=target       -> lihat target periode berjalan
 *   POST ?action=target_simpan-> tetapkan target bulanan (manager/admin)
 *   POST ?action=snapshot     -> hitung ulang ringkasan harian
 *   GET  ?action=ekspor&laporan=... -> unduh CSV untuk diolah di Excel
 *
 * Parameter periode dipakai hampir semua laporan:
 *   ?periode=harian|mingguan|bulanan|tahunan   (otomatis)
 *   ?dari=YYYY-MM-DD&sampai=YYYY-MM-DD         (rentang bebas)
 */

require __DIR__ . "/bootstrap.php";

$pdo  = db();
$saya = wajib_minimal("manager");

pastikan_tabel_mis($pdo);

$action = strtolower(teks("action", "eksekutif"));

$dari   = teks("dari");
$sampai = teks("sampai");

// Kalau pemanggil menyebut tanggal sendiri, itu yang dipakai. Tanpa itu,
// laporan jatuh ke periode bulan berjalan.
$jenisPeriode = teks("periode", ($dari !== "" || $sampai !== "") ? "custom" : "bulanan");

$P = mis_periode($jenisPeriode, $dari, $sampai);

/* ===================================================================
 *  FUNGSI HITUNG BERSAMA
 * =================================================================== */

/** Angka pokok penjualan untuk satu rentang tanggal. */
function mis_rekap(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS jumlah_order,
                COALESCE(SUM(total_bayar), 0) AS omzet,
                COALESCE(SUM(ongkir), 0)      AS ongkir,
                COUNT(DISTINCT id_pengguna)   AS pelanggan
         FROM transaksi
         WHERE status_transaksi <> ? AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
    );
    $stmt->execute([MIS_STATUS_BATAL, $from, $to]);
    $r = $stmt->fetch();

    $rinci = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah), 0) AS item,
                COALESCE(SUM(d.jumlah * (d.harga_satuan - p.harga_modal)), 0) AS laba
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p    ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
    );
    $rinci->execute([MIS_STATUS_BATAL, $from, $to]);
    $d = $rinci->fetch();

    $batal = $pdo->prepare(
        "SELECT COUNT(*) AS jumlah, COALESCE(SUM(total_bayar), 0) AS nilai
         FROM transaksi
         WHERE status_transaksi = ? AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
    );
    $batal->execute([MIS_STATUS_BATAL, $from, $to]);
    $b = $batal->fetch();

    $order = (int) $r["jumlah_order"];
    $omzet = (int) round((float) $r["omzet"]);
    $laba  = (int) round((float) $d["laba"]);

    return [
        "jumlah_order"    => $order,
        "omzet"           => $omzet,
        "ongkir"          => (int) round((float) $r["ongkir"]),
        "laba_kotor"      => $laba,
        "produk_terjual"  => (int) $d["item"],
        "pelanggan"       => (int) $r["pelanggan"],
        "order_batal"     => (int) $b["jumlah"],
        "nilai_batal"     => (int) round((float) $b["nilai"]),
        "rata_rata_order" => $order > 0 ? (int) round($omzet / $order) : 0,
        "margin_persen"   => $omzet > 0 ? round(($laba / $omzet) * 100, 1) : 0.0,
    ];
}

/** Pelanggan yang transaksi pertamanya jatuh di rentang ini. */
function mis_pelanggan_baru(PDO $pdo, string $from, string $to): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM (
            SELECT id_pengguna, MIN(DATE(tanggal_transaksi)) AS pertama
            FROM transaksi WHERE status_transaksi <> ?
            GROUP BY id_pengguna
         ) a WHERE a.pertama BETWEEN ? AND ?"
    );
    $stmt->execute([MIS_STATUS_BATAL, $from, $to]);

    return (int) $stmt->fetchColumn();
}

/** Target bulan yang memuat tanggal akhir periode. */
function mis_ambil_target(PDO $pdo, string $tanggal): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM mis_target WHERE periode = ? LIMIT 1");
    $stmt->execute([date("Y-m", strtotime($tanggal))]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/* ===================================================================
 *  1. LAPORAN EKSEKUTIF
 *     Satu layar untuk menjawab: bisnis sedang naik atau turun?
 * =================================================================== */
if ($action === "eksekutif") {
    $kini    = mis_rekap($pdo, $P["from"], $P["to"]);
    $sebelum = mis_rekap($pdo, $P["banding_from"], $P["banding_to"]);

    $baruKini    = mis_pelanggan_baru($pdo, $P["from"], $P["to"]);
    $baruSebelum = mis_pelanggan_baru($pdo, $P["banding_from"], $P["banding_to"]);

    $target = mis_ambil_target($pdo, $P["to"]);

    // Tingkat pembatalan dihitung dari seluruh pesanan termasuk yang batal.
    $totalPesanan = $kini["jumlah_order"] + $kini["order_batal"];
    $rasioBatal   = $totalPesanan > 0 ? round(($kini["order_batal"] / $totalPesanan) * 100, 1) : 0.0;

    $totalSebelum  = $sebelum["jumlah_order"] + $sebelum["order_batal"];
    $rasioSebelum  = $totalSebelum > 0 ? round(($sebelum["order_batal"] / $totalSebelum) * 100, 1) : 0.0;

    // Tiap KPI dibungkus bersama pembandingnya, jadi frontend tinggal
    // menampilkan tanpa menghitung apa pun.
    $kpi = [
        "omzet" => [
            "label" => "Omzet",
            "nilai" => $kini["omzet"],
            "satuan" => "rupiah",
            "delta" => mis_delta($kini["omzet"], $sebelum["omzet"]),
            "pencapaian" => $target ? mis_pencapaian($kini["omzet"], $target["target_omzet"]) : null,
        ],
        "laba_kotor" => [
            "label" => "Laba kotor",
            "nilai" => $kini["laba_kotor"],
            "satuan" => "rupiah",
            "delta" => mis_delta($kini["laba_kotor"], $sebelum["laba_kotor"]),
            "pencapaian" => $target ? mis_pencapaian($kini["laba_kotor"], $target["target_laba"]) : null,
        ],
        "jumlah_order" => [
            "label" => "Jumlah pesanan",
            "nilai" => $kini["jumlah_order"],
            "satuan" => "angka",
            "delta" => mis_delta($kini["jumlah_order"], $sebelum["jumlah_order"]),
            "pencapaian" => $target ? mis_pencapaian($kini["jumlah_order"], $target["target_order"]) : null,
        ],
        "rata_rata_order" => [
            "label" => "Rata-rata nilai pesanan",
            "nilai" => $kini["rata_rata_order"],
            "satuan" => "rupiah",
            "delta" => mis_delta($kini["rata_rata_order"], $sebelum["rata_rata_order"]),
            "pencapaian" => null,
        ],
        "margin_persen" => [
            "label" => "Margin kotor",
            "nilai" => $kini["margin_persen"],
            "satuan" => "persen",
            "delta" => mis_delta($kini["margin_persen"], $sebelum["margin_persen"]),
            "pencapaian" => null,
        ],
        "produk_terjual" => [
            "label" => "Produk terjual",
            "nilai" => $kini["produk_terjual"],
            "satuan" => "angka",
            "delta" => mis_delta($kini["produk_terjual"], $sebelum["produk_terjual"]),
            "pencapaian" => null,
        ],
        "pelanggan_baru" => [
            "label" => "Pelanggan baru",
            "nilai" => $baruKini,
            "satuan" => "angka",
            "delta" => mis_delta($baruKini, $baruSebelum),
            "pencapaian" => $target ? mis_pencapaian($baruKini, $target["target_pelanggan_baru"]) : null,
        ],
        // Pembatalan naik itu kabar buruk, jadi penilaian arahnya dibalik.
        "rasio_batal" => [
            "label" => "Tingkat pembatalan",
            "nilai" => $rasioBatal,
            "satuan" => "persen",
            "delta" => mis_delta($rasioBatal, $rasioSebelum, false),
            "pencapaian" => null,
        ],
    ];

    sukses([
        "periode"   => $P,
        "kpi"       => $kpi,
        "ringkasan" => $kini,
        "pembanding" => $sebelum,
        "target"    => $target ? [
            "periode"               => $target["periode"],
            "target_omzet"          => (int) round((float) $target["target_omzet"]),
            "target_laba"           => (int) round((float) $target["target_laba"]),
            "target_order"          => (int) $target["target_order"],
            "target_pelanggan_baru" => (int) $target["target_pelanggan_baru"],
            "catatan"               => $target["catatan"],
        ] : null,
    ]);
}

/* ===================================================================
 *  2. ANALISIS PENJUALAN
 *     Dari mana omzet datang, dan kapan ramainya?
 * =================================================================== */
if ($action === "penjualan") {
    // Deret harian lengkap: hari tanpa transaksi tetap muncul sebagai nol,
    // supaya grafik tidak memampatkan sumbu waktu dan tren terbaca jujur.
    $stmt = $pdo->prepare(
        "SELECT DATE(t.tanggal_transaksi) AS tanggal,
                COUNT(*) AS jumlah_order,
                COALESCE(SUM(t.total_bayar), 0) AS omzet
         FROM transaksi t
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY DATE(t.tanggal_transaksi)"
    );
    $stmt->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);

    $peta = [];
    foreach ($stmt->fetchAll() as $h) {
        $peta[$h["tanggal"]] = $h;
    }

    $deret = [];
    $kursor = strtotime($P["from"]);
    $akhir  = strtotime($P["to"]);

    // Rentang panjang dibatasi supaya balasan tidak membengkak.
    if ($P["hari"] > 180) {
        gagal("Rentang terlalu panjang untuk grafik harian. Maksimal 180 hari.");
    }

    while ($kursor <= $akhir) {
        $tgl = date("Y-m-d", $kursor);
        $deret[] = [
            "tanggal"      => $tgl,
            "label"        => date("d/m", $kursor),
            "jumlah_order" => (int) ($peta[$tgl]["jumlah_order"] ?? 0),
            "omzet"        => (int) round((float) ($peta[$tgl]["omzet"] ?? 0)),
        ];
        $kursor = strtotime("+1 day", $kursor);
    }

    // Rata-rata bergerak 7 hari untuk meredam naik-turun harian.
    foreach ($deret as $i => $d) {
        $mulai = max(0, $i - 6);
        $potong = array_slice($deret, $mulai, $i - $mulai + 1);
        $deret[$i]["rata_7hari"] = (int) round(
            array_sum(array_column($potong, "omzet")) / max(1, count($potong))
        );
    }

    $perKategori = $pdo->prepare(
        "SELECT COALESCE(k.nama_kategori, 'Tanpa Kategori') AS kategori,
                COALESCE(k.ikon, '🍌') AS ikon,
                SUM(d.jumlah) AS qty,
                SUM(d.subtotal) AS omzet,
                SUM(d.jumlah * (d.harga_satuan - p.harga_modal)) AS laba
         FROM detail_transaksi d
         JOIN transaksi t     ON t.id_transaksi = d.id_transaksi AND t.status_transaksi <> ?
         LEFT JOIN produk p   ON p.id_produk = d.id_produk
         LEFT JOIN kategori k ON k.id_kategori = p.id_kategori
         WHERE DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY kategori, ikon ORDER BY omzet DESC"
    );
    $perKategori->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);
    $kategoriRows = $perKategori->fetchAll();
    $totalKategori = array_sum(array_map(static fn($k) => (float) $k["omzet"], $kategoriRows));

    $perMetode = $pdo->prepare(
        "SELECT b.metode_bayar AS metode, COUNT(*) AS jumlah,
                COALESCE(SUM(t.total_bayar), 0) AS nilai
         FROM transaksi t JOIN pembayaran b ON b.id_transaksi = t.id_transaksi
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY b.metode_bayar ORDER BY nilai DESC"
    );
    $perMetode->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);

    // Pola hari dalam seminggu: untuk menentukan kapan stok & staff disiapkan.
    $perHari = $pdo->prepare(
        "SELECT DAYOFWEEK(t.tanggal_transaksi) AS nomor_hari,
                COUNT(*) AS jumlah_order,
                COALESCE(SUM(t.total_bayar), 0) AS omzet
         FROM transaksi t
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY DAYOFWEEK(t.tanggal_transaksi)"
    );
    $perHari->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);

    $namaHari = [1 => "Minggu", 2 => "Senin", 3 => "Selasa", 4 => "Rabu",
                 5 => "Kamis", 6 => "Jumat", 7 => "Sabtu"];
    $petaHari = [];
    foreach ($perHari->fetchAll() as $h) {
        $petaHari[(int) $h["nomor_hari"]] = $h;
    }

    $polaHari = [];
    foreach ($namaHari as $no => $nama) {
        $polaHari[] = [
            "hari"         => $nama,
            "jumlah_order" => (int) ($petaHari[$no]["jumlah_order"] ?? 0),
            "omzet"        => (int) round((float) ($petaHari[$no]["omzet"] ?? 0)),
        ];
    }

    $omzetHari = array_column($polaHari, "omzet");
    $hariTerbaik = $omzetHari && max($omzetHari) > 0
        ? $polaHari[array_search(max($omzetHari), $omzetHari, true)]["hari"]
        : null;

    sukses([
        "periode"   => $P,
        "tren"      => $deret,
        "per_kategori" => array_map(static function (array $k) use ($totalKategori): array {
            $omzet = (int) round((float) $k["omzet"]);
            return [
                "kategori" => $k["kategori"],
                "ikon"     => $k["ikon"],
                "qty"      => (int) $k["qty"],
                "omzet"    => $omzet,
                "laba"     => (int) round((float) $k["laba"]),
                "porsi_persen" => $totalKategori > 0 ? round(($omzet / $totalKategori) * 100, 1) : 0.0,
            ];
        }, $kategoriRows),
        "per_metode" => array_map(static fn(array $m): array => [
            "metode" => $m["metode"],
            "jumlah" => (int) $m["jumlah"],
            "nilai"  => (int) round((float) $m["nilai"]),
        ], $perMetode->fetchAll()),
        "pola_hari"    => $polaHari,
        "hari_terbaik" => $hariTerbaik,
    ]);
}

/* ===================================================================
 *  3. ANALISIS PRODUK
 *     Produk mana yang menghidupi toko, mana yang cuma menuhin gudang?
 * =================================================================== */
if ($action === "produk") {
    $stmt = $pdo->prepare(
        "SELECT p.id_produk, p.nama_produk, p.varian_rasa, p.harga, p.harga_modal,
                p.stok, p.stok_minimum, p.is_aktif,
                COALESCE(k.nama_kategori, 'Tanpa Kategori') AS kategori,
                COALESCE(SUM(CASE WHEN t.id_transaksi IS NOT NULL THEN d.jumlah   END), 0) AS qty,
                COALESCE(SUM(CASE WHEN t.id_transaksi IS NOT NULL THEN d.subtotal END), 0) AS omzet,
                COALESCE(SUM(CASE WHEN t.id_transaksi IS NOT NULL
                                  THEN d.jumlah * (d.harga_satuan - p.harga_modal) END), 0) AS laba
         FROM produk p
         LEFT JOIN kategori k ON k.id_kategori = p.id_kategori
         LEFT JOIN detail_transaksi d ON d.id_produk = p.id_produk
         LEFT JOIN transaksi t ON t.id_transaksi = d.id_transaksi
              AND t.status_transaksi <> ?
              AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY p.id_produk, p.nama_produk, p.varian_rasa, p.harga, p.harga_modal,
                  p.stok, p.stok_minimum, p.is_aktif, kategori
         ORDER BY omzet DESC"
    );
    $stmt->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);
    $rows = $stmt->fetchAll();

    $hari = max(1, $P["hari"]);

    $produk = array_map(static function (array $p) use ($hari): array {
        $qty   = (int) $p["qty"];
        $omzet = (int) round((float) $p["omzet"]);
        $laba  = (int) round((float) $p["laba"]);
        $harga = (float) $p["harga"];
        $modal = (float) $p["harga_modal"];
        $stok  = (int) $p["stok"];

        // Kecepatan jual dipakai memperkirakan stok habis dalam berapa hari.
        $lajuHarian = $qty / $hari;
        $hariHabis  = $lajuHarian > 0 ? (int) floor($stok / $lajuHarian) : null;

        return [
            "id"            => (int) $p["id_produk"],
            "nama"          => $p["nama_produk"],
            "varian"        => $p["varian_rasa"],
            "kategori"      => $p["kategori"],
            "harga"         => (int) round($harga),
            "harga_modal"   => (int) round($modal),
            "margin_satuan" => (int) round($harga - $modal),
            "margin_persen" => $harga > 0 ? round((($harga - $modal) / $harga) * 100, 1) : 0.0,
            "qty"           => $qty,
            "omzet"         => $omzet,
            "laba"          => $laba,
            "stok"          => $stok,
            "stok_minimum"  => (int) $p["stok_minimum"],
            "is_aktif"      => (bool) $p["is_aktif"],
            "laju_harian"   => round($lajuHarian, 2),
            "perkiraan_hari_habis" => $hariHabis,
        ];
    }, $rows);

    // Klasifikasi ABC dijalankan setelah daftar terurut dari omzet terbesar.
    $produk = mis_klasifikasi_abc($produk, "omzet");

    $produk = array_map(static function (array $p): array {
        $p["arti_kelas"] = mis_arti_kelas($p["kelas"]);
        return $p;
    }, $produk);

    $terjual   = array_values(array_filter($produk, static fn($p) => $p["qty"] > 0));
    $tidakLaku = array_values(array_filter(
        $produk,
        static fn($p) => $p["qty"] === 0 && $p["is_aktif"]
    ));

    $ringkasKelas = ["A" => 0, "B" => 0, "C" => 0];
    foreach ($produk as $p) {
        $ringkasKelas[$p["kelas"]]++;
    }

    sukses([
        "periode" => $P,
        "produk"  => $produk,
        "ringkasan" => [
            "produk_total"    => count($produk),
            "produk_terjual"  => count($terjual),
            "produk_tidak_laku" => count($tidakLaku),
            "kelas"           => $ringkasKelas,
            "omzet_total"     => array_sum(array_column($produk, "omzet")),
            "laba_total"      => array_sum(array_column($produk, "laba")),
        ],
        // Dipisah supaya frontend tidak perlu menyaring ulang.
        "terlaris"   => array_slice($terjual, 0, 10),
        "tidak_laku" => $tidakLaku,
        "margin_tipis" => array_values(array_filter(
            $produk,
            static fn($p) => $p["margin_persen"] < 20 && $p["qty"] > 0
        )),
    ]);
}

/* ===================================================================
 *  4. ANALISIS PELANGGAN
 *     Siapa yang bertahan, siapa yang mulai menghilang?
 * =================================================================== */
if ($action === "pelanggan") {
    // RFM dihitung dari seluruh riwayat, bukan hanya periode terpilih,
    // karena "sudah berapa lama tidak belanja" memang soal sejarah penuh.
    $stmt = $pdo->prepare(
        "SELECT u.id_pengguna, u.nama_lengkap, u.email, u.tanggal_daftar,
                COUNT(t.id_transaksi) AS frekuensi,
                COALESCE(SUM(t.total_bayar), 0) AS nilai,
                MAX(DATE(t.tanggal_transaksi))  AS terakhir,
                MIN(DATE(t.tanggal_transaksi))  AS pertama,
                DATEDIFF(CURDATE(), MAX(DATE(t.tanggal_transaksi))) AS hari_sejak
         FROM pengguna u
         JOIN transaksi t ON t.id_pengguna = u.id_pengguna AND t.status_transaksi <> ?
         WHERE u.role = 'pembeli'
         GROUP BY u.id_pengguna, u.nama_lengkap, u.email, u.tanggal_daftar
         ORDER BY nilai DESC"
    );
    $stmt->execute([MIS_STATUS_BATAL]);
    $rows = $stmt->fetchAll();

    $nilaiSemua = array_map(static fn($r) => (float) $r["nilai"], $rows);
    $rataNilai  = $nilaiSemua ? array_sum($nilaiSemua) / count($nilaiSemua) : 0.0;

    $pelanggan = array_map(static function (array $r) use ($rataNilai): array {
        $frekuensi = (int) $r["frekuensi"];
        $nilai     = (float) $r["nilai"];
        $hari      = (int) $r["hari_sejak"];
        $segmen    = mis_segmen_rfm($hari, $frekuensi, $nilai, $rataNilai);

        return [
            "id"             => (int) $r["id_pengguna"],
            "nama"           => $r["nama_lengkap"],
            "email"          => $r["email"],
            "frekuensi"      => $frekuensi,
            "nilai"          => (int) round($nilai),
            "rata_belanja"   => $frekuensi > 0 ? (int) round($nilai / $frekuensi) : 0,
            "terakhir"       => $r["terakhir"],
            "pertama"        => $r["pertama"],
            "hari_sejak"     => $hari,
            "segmen"         => $segmen["kode"],
            "segmen_label"   => $segmen["label"],
            "saran"          => $segmen["saran"],
        ];
    }, $rows);

    // Rekap jumlah pelanggan per segmen.
    $segmen = [];
    foreach ($pelanggan as $p) {
        if (!isset($segmen[$p["segmen"]])) {
            $segmen[$p["segmen"]] = [
                "kode"   => $p["segmen"],
                "label"  => $p["segmen_label"],
                "jumlah" => 0,
                "nilai"  => 0,
            ];
        }
        $segmen[$p["segmen"]]["jumlah"]++;
        $segmen[$p["segmen"]]["nilai"] += $p["nilai"];
    }

    $baru = mis_pelanggan_baru($pdo, $P["from"], $P["to"]);

    // Pelanggan yang belanja di periode ini tapi bukan pembeli pertama kali.
    $kembali = $pdo->prepare(
        "SELECT COUNT(DISTINCT t.id_pengguna) FROM transaksi t
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
           AND t.id_pengguna IN (
               SELECT id_pengguna FROM transaksi
               WHERE status_transaksi <> ? AND DATE(tanggal_transaksi) < ?
           )"
    );
    $kembali->execute([MIS_STATUS_BATAL, $P["from"], $P["to"], MIS_STATUS_BATAL, $P["from"]]);
    $jumlahKembali = (int) $kembali->fetchColumn();

    $totalAktifPeriode = $baru + $jumlahKembali;

    sukses([
        "periode"   => $P,
        "pelanggan" => $pelanggan,
        "segmen"    => array_values($segmen),
        "ringkasan" => [
            "pelanggan_bertransaksi" => count($pelanggan),
            "pelanggan_baru"         => $baru,
            "pelanggan_kembali"      => $jumlahKembali,
            "rasio_kembali_persen"   => $totalAktifPeriode > 0
                ? round(($jumlahKembali / $totalAktifPeriode) * 100, 1) : 0.0,
            "rata_nilai_pelanggan"   => (int) round($rataNilai),
            "rata_frekuensi"         => $pelanggan
                ? round(array_sum(array_column($pelanggan, "frekuensi")) / count($pelanggan), 1) : 0.0,
        ],
        "teratas" => array_slice($pelanggan, 0, 10),
        "perlu_dihubungi" => array_values(array_filter(
            $pelanggan,
            static fn($p) => in_array($p["segmen"], ["berisiko", "hilang"], true)
        )),
    ]);
}

/* ===================================================================
 *  5. ANALISIS OPERASIONAL
 *     Seberapa lancar pesanan mengalir, dan siapa yang mengerjakannya?
 * =================================================================== */
if ($action === "operasional") {
    // Corong status: berapa pesanan tersangkut di tiap tahap saat ini.
    $corong = $pdo->query(
        "SELECT status_transaksi AS status, COUNT(*) AS jumlah,
                COALESCE(SUM(total_bayar), 0) AS nilai
         FROM transaksi GROUP BY status_transaksi"
    )->fetchAll();

    $urutan = ["menunggu_pembayaran", "dikonfirmasi", "diproses", "siap_kirim",
               "dikirim", "selesai", "dibatalkan"];
    $petaCorong = [];
    foreach ($corong as $c) {
        $petaCorong[$c["status"]] = $c;
    }

    $tahap = [];
    foreach ($urutan as $s) {
        $tahap[] = [
            "status"       => $s,
            "status_label" => label_status($s),
            "jumlah"       => (int) ($petaCorong[$s]["jumlah"] ?? 0),
            "nilai"        => (int) round((float) ($petaCorong[$s]["nilai"] ?? 0)),
        ];
    }

    /*
     * Lama tiap tahap dihitung dari jejak log_status_transaksi: selisih
     * waktu antara satu status dan status berikutnya pada pesanan yang sama.
     * Ini yang menunjukkan di mana pesanan paling lama menggantung.
     */
    $log = $pdo->prepare(
        "SELECT l.id_transaksi, l.status, l.waktu
         FROM log_status_transaksi l
         JOIN transaksi t ON t.id_transaksi = l.id_transaksi
         WHERE DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         ORDER BY l.id_transaksi, l.waktu ASC, l.id_log ASC"
    );
    $log->execute([$P["from"], $P["to"]]);

    $durasi = [];
    $sebelumnya = null;

    foreach ($log->fetchAll() as $baris) {
        if ($sebelumnya && (int) $sebelumnya["id_transaksi"] === (int) $baris["id_transaksi"]) {
            $menit = (strtotime($baris["waktu"]) - strtotime($sebelumnya["waktu"])) / 60;
            if ($menit >= 0) {
                $kunci = $sebelumnya["status"] . " → " . $baris["status"];
                $durasi[$kunci][] = $menit;
            }
        }
        $sebelumnya = $baris;
    }

    $lamaTahap = [];
    foreach ($durasi as $kunci => $daftar) {
        sort($daftar);
        $tengah = count($daftar) % 2 === 1
            ? $daftar[intdiv(count($daftar), 2)]
            : ($daftar[count($daftar) / 2 - 1] + $daftar[count($daftar) / 2]) / 2;

        $lamaTahap[] = [
            "perpindahan"  => $kunci,
            "jumlah"       => count($daftar),
            "rata_menit"   => (int) round(array_sum($daftar) / count($daftar)),
            "median_menit" => (int) round($tengah),
            "paling_lama_menit" => (int) round(max($daftar)),
        ];
    }

    usort($lamaTahap, static fn($a, $b) => $b["rata_menit"] <=> $a["rata_menit"]);

    // Waktu penyelesaian pesanan, dari masuk sampai selesai.
    $siklus = $pdo->prepare(
        "SELECT AVG(TIMESTAMPDIFF(HOUR, tanggal_transaksi, waktu_selesai)) AS rata_jam,
                MIN(TIMESTAMPDIFF(HOUR, tanggal_transaksi, waktu_selesai)) AS tercepat,
                MAX(TIMESTAMPDIFF(HOUR, tanggal_transaksi, waktu_selesai)) AS terlama,
                COUNT(*) AS jumlah
         FROM transaksi
         WHERE status_transaksi = 'selesai' AND waktu_selesai IS NOT NULL
           AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
    );
    $siklus->execute([$P["from"], $P["to"]]);
    $s = $siklus->fetch();

    $kinerja = $pdo->prepare(
        "SELECT u.id_pengguna, u.nama_lengkap, u.role,
                COUNT(t.id_transaksi) AS ditangani,
                SUM(CASE WHEN t.status_transaksi = 'selesai' THEN 1 ELSE 0 END) AS selesai,
                COALESCE(SUM(CASE WHEN t.status_transaksi <> ? THEN t.total_bayar ELSE 0 END), 0) AS nilai,
                AVG(CASE WHEN t.status_transaksi = 'selesai' AND t.waktu_selesai IS NOT NULL
                    THEN TIMESTAMPDIFF(HOUR, t.tanggal_transaksi, t.waktu_selesai) END) AS rata_jam
         FROM pengguna u
         LEFT JOIN transaksi t ON t.ditangani_oleh = u.id_pengguna
              AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         WHERE u.role IN ('staff','manager','admin')
         GROUP BY u.id_pengguna, u.nama_lengkap, u.role
         ORDER BY ditangani DESC"
    );
    $kinerja->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);

    sukses([
        "periode" => $P,
        "corong"  => $tahap,
        "lama_tahap" => $lamaTahap,
        "siklus_pesanan" => [
            "jumlah_dinilai" => (int) $s["jumlah"],
            "rata_jam"       => $s["rata_jam"] !== null ? round((float) $s["rata_jam"], 1) : null,
            "tercepat_jam"   => $s["tercepat"] !== null ? (int) $s["tercepat"] : null,
            "terlama_jam"    => $s["terlama"] !== null ? (int) $s["terlama"] : null,
        ],
        "kinerja_tim" => array_map(static fn(array $k): array => [
            "id"        => (int) $k["id_pengguna"],
            "nama"      => $k["nama_lengkap"],
            "peran"     => role_ke_web($k["role"]),
            "peran_label" => label_peran($k["role"]),
            "ditangani" => (int) $k["ditangani"],
            "selesai"   => (int) $k["selesai"],
            "nilai"     => (int) round((float) $k["nilai"]),
            "rata_jam"  => $k["rata_jam"] !== null ? round((float) $k["rata_jam"], 1) : null,
            "rasio_selesai_persen" => (int) $k["ditangani"] > 0
                ? round(((int) $k["selesai"] / (int) $k["ditangani"]) * 100, 1) : 0.0,
        ], $kinerja->fetchAll()),
    ]);
}

/* ===================================================================
 *  6. LAPORAN PENGECUALIAN
 *     Inti MIS: manajer tidak perlu membaca semua angka, cukup yang
 *     menyimpang dari normal dan butuh tindakan.
 * =================================================================== */
if ($action === "peringatan") {
    $daftar = [];

    /* -------------------------------------------------- stok habis */
    $habis = $pdo->query(
        "SELECT nama_produk, stok, stok_minimum FROM produk
         WHERE is_aktif = 1 AND stok = 0 ORDER BY nama_produk"
    )->fetchAll();

    if ($habis) {
        $daftar[] = mis_peringatan(
            "stok_habis",
            "kritis",
            count($habis) . " produk kehabisan stok",
            "Produk ini masih tayang di katalog tapi stoknya nol, jadi pesanan yang masuk akan gagal.",
            "Isi ulang stok hari ini, atau nonaktifkan sementara dari katalog.",
            array_map(static fn($p) => ["nama" => $p["nama_produk"], "stok" => (int) $p["stok"]], $habis)
        );
    }

    /* ------------------------------------------------ stok menipis */
    $menipis = $pdo->query(
        "SELECT nama_produk, stok, stok_minimum FROM produk
         WHERE is_aktif = 1 AND stok > 0 AND stok <= stok_minimum ORDER BY stok ASC"
    )->fetchAll();

    if ($menipis) {
        $daftar[] = mis_peringatan(
            "stok_menipis",
            "perhatian",
            count($menipis) . " produk stoknya menipis",
            "Sisa stok sudah di bawah batas minimum yang kamu tetapkan.",
            "Jadwalkan pengisian ulang sebelum benar-benar habis.",
            array_map(static fn($p) => [
                "nama" => $p["nama_produk"],
                "stok" => (int) $p["stok"],
                "minimum" => (int) $p["stok_minimum"],
            ], $menipis)
        );
    }

    /* -------------------------------- pembayaran menunggu verifikasi */
    $verifikasi = $pdo->query(
        "SELECT t.kode_transaksi, t.total_bayar,
                TIMESTAMPDIFF(HOUR, t.tanggal_transaksi, NOW()) AS umur_jam
         FROM transaksi t JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
         WHERE p.status_bayar = 'menunggu_verifikasi'
         ORDER BY t.tanggal_transaksi ASC"
    )->fetchAll();

    if ($verifikasi) {
        $daftar[] = mis_peringatan(
            "bayar_belum_dicek",
            "kritis",
            count($verifikasi) . " pembayaran menunggu diverifikasi",
            "Pembeli sudah mengaku membayar dan sedang menunggu kepastian dari kita.",
            "Minta staff memeriksa mutasi rekening dan menyahkan pembayarannya.",
            array_map(static fn($t) => [
                "kode"  => $t["kode_transaksi"],
                "nilai" => (int) round((float) $t["total_bayar"]),
                "umur_jam" => (int) $t["umur_jam"],
            ], $verifikasi)
        );
    }

    /* ------------------------------------ pesanan menggantung lama */
    $menggantung = $pdo->query(
        "SELECT kode_transaksi, status_transaksi, total_bayar,
                TIMESTAMPDIFF(HOUR, tanggal_transaksi, NOW()) AS umur_jam
         FROM transaksi
         WHERE status_transaksi NOT IN ('selesai','dibatalkan')
           AND TIMESTAMPDIFF(HOUR, tanggal_transaksi, NOW()) > 48
         ORDER BY tanggal_transaksi ASC"
    )->fetchAll();

    if ($menggantung) {
        $daftar[] = mis_peringatan(
            "pesanan_menggantung",
            "perhatian",
            count($menggantung) . " pesanan menggantung lebih dari 2 hari",
            "Pesanan belum selesai dan belum dibatalkan, stoknya ikut terkunci selama itu.",
            "Hubungi pembelinya, atau batalkan supaya stok kembali bisa dijual.",
            array_map(static fn($t) => [
                "kode"   => $t["kode_transaksi"],
                "status" => label_status($t["status_transaksi"]),
                "nilai"  => (int) round((float) $t["total_bayar"]),
                "umur_jam" => (int) $t["umur_jam"],
            ], $menggantung)
        );
    }

    /* --------------------------------------------- margin terlalu tipis */
    $marginTipis = $pdo->query(
        "SELECT nama_produk, harga, harga_modal,
                ROUND(((harga - harga_modal) / harga) * 100, 1) AS margin
         FROM produk
         WHERE is_aktif = 1 AND harga > 0 AND ((harga - harga_modal) / harga) * 100 < 15
         ORDER BY margin ASC"
    )->fetchAll();

    if ($marginTipis) {
        $daftar[] = mis_peringatan(
            "margin_tipis",
            "perhatian",
            count($marginTipis) . " produk marginnya di bawah 15%",
            "Selisih harga jual dan harga modalnya tipis, jadi untungnya kecil sekali per penjualan.",
            "Tinjau harga jualnya, atau cari pemasok bahan yang lebih murah.",
            array_map(static fn($p) => [
                "nama"   => $p["nama_produk"],
                "harga"  => (int) round((float) $p["harga"]),
                "modal"  => (int) round((float) $p["harga_modal"]),
                "margin" => (float) $p["margin"],
            ], $marginTipis)
        );
    }

    /* ------------------------------------- produk diam tidak terjual */
    $diam = $pdo->prepare(
        "SELECT p.nama_produk, p.stok, p.harga
         FROM produk p
         WHERE p.is_aktif = 1 AND p.stok > 0 AND NOT EXISTS (
             SELECT 1 FROM detail_transaksi d
             JOIN transaksi t ON t.id_transaksi = d.id_transaksi
             WHERE d.id_produk = p.id_produk
               AND t.status_transaksi <> ?
               AND DATE(t.tanggal_transaksi) >= ?
         )
         ORDER BY p.stok DESC"
    );
    $batasDiam = date("Y-m-d", strtotime("-60 day"));
    $diam->execute([MIS_STATUS_BATAL, $batasDiam]);
    $produkDiam = $diam->fetchAll();

    if ($produkDiam) {
        $nilaiTertahan = array_sum(array_map(
            static fn($p) => (int) $p["stok"] * (float) $p["harga"],
            $produkDiam
        ));

        $daftar[] = mis_peringatan(
            "produk_diam",
            "info",
            count($produkDiam) . " produk tidak laku 60 hari terakhir",
            "Stoknya ada dan masih tayang, tapi belum ada yang membeli dalam dua bulan. "
                . "Nilai modal yang tertahan sekitar Rp" . number_format($nilaiTertahan, 0, ",", ".") . ".",
            "Coba promosikan, jadikan paket bundling, atau hentikan sementara.",
            array_map(static fn($p) => [
                "nama" => $p["nama_produk"],
                "stok" => (int) $p["stok"],
            ], $produkDiam)
        );
    }

    /* ---------------------------------- pelanggan yang mulai menjauh */
    $menjauh = $pdo->prepare(
        "SELECT u.nama_lengkap, u.email,
                MAX(DATE(t.tanggal_transaksi)) AS terakhir,
                DATEDIFF(CURDATE(), MAX(DATE(t.tanggal_transaksi))) AS hari_sejak,
                COUNT(t.id_transaksi) AS frekuensi
         FROM pengguna u
         JOIN transaksi t ON t.id_pengguna = u.id_pengguna AND t.status_transaksi <> ?
         WHERE u.role = 'pembeli'
         GROUP BY u.id_pengguna, u.nama_lengkap, u.email
         HAVING hari_sejak > ? AND frekuensi >= 2
         ORDER BY frekuensi DESC"
    );
    $menjauh->execute([MIS_STATUS_BATAL, MIS_HARI_BERISIKO]);
    $pelangganMenjauh = $menjauh->fetchAll();

    if ($pelangganMenjauh) {
        $daftar[] = mis_peringatan(
            "pelanggan_menjauh",
            "perhatian",
            count($pelangganMenjauh) . " pelanggan langganan sudah lama tidak kembali",
            "Mereka pernah belanja berulang kali, tapi sudah lewat "
                . MIS_HARI_BERISIKO . " hari sejak pembelian terakhir.",
            "Hubungi dan tawarkan sesuatu. Menahan pelanggan lama lebih murah daripada mencari yang baru.",
            array_map(static fn($p) => [
                "nama"       => $p["nama_lengkap"],
                "email"      => $p["email"],
                "terakhir"   => $p["terakhir"],
                "hari_sejak" => (int) $p["hari_sejak"],
                "frekuensi"  => (int) $p["frekuensi"],
            ], $pelangganMenjauh)
        );
    }

    /* ------------------------------- omzet turun dibanding periode lalu */
    $kini    = mis_rekap($pdo, $P["from"], $P["to"]);
    $sebelum = mis_rekap($pdo, $P["banding_from"], $P["banding_to"]);
    $delta   = mis_delta($kini["omzet"], $sebelum["omzet"]);

    if ($delta["persen"] !== null && $delta["persen"] <= -20) {
        $daftar[] = mis_peringatan(
            "omzet_turun",
            "kritis",
            "Omzet turun " . abs($delta["persen"]) . "% dibanding periode sebelumnya",
            "Periode ini Rp" . number_format($kini["omzet"], 0, ",", ".")
                . ", periode sebelumnya Rp" . number_format($sebelum["omzet"], 0, ",", ".") . ".",
            "Telusuri laporan penjualan dan produk untuk melihat kategori mana yang paling turun.",
            ["omzet_kini" => $kini["omzet"], "omzet_sebelum" => $sebelum["omzet"]]
        );
    }

    /* ------------------------------------- pembatalan di atas kewajaran */
    $totalPesanan = $kini["jumlah_order"] + $kini["order_batal"];
    $rasioBatal   = $totalPesanan > 0 ? round(($kini["order_batal"] / $totalPesanan) * 100, 1) : 0.0;

    if ($rasioBatal >= 15) {
        $daftar[] = mis_peringatan(
            "batal_tinggi",
            "perhatian",
            "Tingkat pembatalan $rasioBatal% pada periode ini",
            $kini["order_batal"] . " dari $totalPesanan pesanan dibatalkan.",
            "Periksa alasan pembatalan di daftar pesanan. Biasanya soal stok kosong atau pembeli menunggu terlalu lama.",
            ["batal" => $kini["order_batal"], "total" => $totalPesanan, "rasio" => $rasioBatal]
        );
    }

    /* ----------------------------- target bulan berjalan sulit tercapai */
    $target = mis_ambil_target($pdo, $P["to"]);

    if ($target && (float) $target["target_omzet"] > 0) {
        $awalBulan  = date("Y-m-01", strtotime($P["to"]));
        $akhirBulan = date("Y-m-t", strtotime($P["to"]));
        $bulanIni   = mis_rekap($pdo, $awalBulan, min($akhirBulan, date("Y-m-d")));

        $hariLewat = (int) date("j", strtotime(min($akhirBulan, date("Y-m-d"))));
        $hariTotal = (int) date("t", strtotime($P["to"]));

        // Proyeksi lurus: kecepatan sejauh ini diteruskan sampai akhir bulan.
        $proyeksi = $hariLewat > 0
            ? (int) round(($bulanIni["omzet"] / $hariLewat) * $hariTotal)
            : 0;

        $capaian = mis_pencapaian($proyeksi, $target["target_omzet"]);

        if ($capaian && $capaian["persen"] < 80 && $hariLewat >= 7) {
            $daftar[] = mis_peringatan(
                "target_meleset",
                "perhatian",
                "Target omzet bulan ini diperkirakan tidak tercapai",
                "Sampai hari ke-$hariLewat terkumpul Rp" . number_format($bulanIni["omzet"], 0, ",", ".")
                    . ". Kalau kecepatannya tetap, akhir bulan sekitar Rp"
                    . number_format($proyeksi, 0, ",", ".") . " dari target Rp"
                    . number_format((float) $target["target_omzet"], 0, ",", ".") . ".",
                "Masih ada " . max(0, $hariTotal - $hariLewat) . " hari tersisa. Pertimbangkan promosi untuk mengejar.",
                ["terkumpul" => $bulanIni["omzet"], "proyeksi" => $proyeksi,
                 "target" => (int) round((float) $target["target_omzet"]),
                 "capaian_persen" => $capaian["persen"]]
            );
        }
    }

    $daftar = mis_urutkan_peringatan($daftar);

    $hitung = ["kritis" => 0, "perhatian" => 0, "info" => 0];
    foreach ($daftar as $p) {
        $hitung[$p["tingkat"]]++;
    }

    sukses([
        "periode"    => $P,
        "peringatan" => $daftar,
        "ringkasan"  => [
            "total"     => count($daftar),
            "kritis"    => $hitung["kritis"],
            "perhatian" => $hitung["perhatian"],
            "info"      => $hitung["info"],
            "status_umum" => $hitung["kritis"] > 0
                ? "perlu tindakan hari ini"
                : ($hitung["perhatian"] > 0 ? "perlu dipantau" : "semua terkendali"),
        ],
    ]);
}

/* ===================================================================
 *  7. TARGET
 * =================================================================== */
if ($action === "target") {
    $daftar = $pdo->query(
        "SELECT t.*, u.nama_lengkap AS nama_pembuat
         FROM mis_target t LEFT JOIN pengguna u ON u.id_pengguna = t.dibuat_oleh
         ORDER BY t.periode DESC LIMIT 24"
    )->fetchAll();

    sukses([
        "data" => array_map(static fn(array $t): array => [
            "periode"               => $t["periode"],
            "target_omzet"          => (int) round((float) $t["target_omzet"]),
            "target_laba"           => (int) round((float) $t["target_laba"]),
            "target_order"          => (int) $t["target_order"],
            "target_pelanggan_baru" => (int) $t["target_pelanggan_baru"],
            "catatan"               => $t["catatan"],
            "dibuat_oleh"           => $t["nama_pembuat"],
            "waktu_diubah"          => $t["waktu_diubah"],
        ], $daftar),
        "periode_berjalan" => date("Y-m"),
    ]);
}

if ($action === "target_simpan") {
    wajib_method("POST");

    $periode = teks("periode", date("Y-m"));

    if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
        gagal("Periode harus berformat YYYY-MM, misalnya 2026-10.");
    }

    $omzet     = max(0, (int) input("target_omzet", 0));
    $laba      = max(0, (int) input("target_laba", 0));
    $order     = max(0, (int) input("target_order", 0));
    $pelanggan = max(0, (int) input("target_pelanggan_baru", 0));
    $catatan   = teks("catatan");

    if ($omzet === 0 && $laba === 0 && $order === 0 && $pelanggan === 0) {
        gagal("Isi setidaknya satu target.");
    }

    $pdo->prepare(
        "INSERT INTO mis_target
            (periode, target_omzet, target_laba, target_order, target_pelanggan_baru, catatan, dibuat_oleh)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            target_omzet = VALUES(target_omzet), target_laba = VALUES(target_laba),
            target_order = VALUES(target_order),
            target_pelanggan_baru = VALUES(target_pelanggan_baru),
            catatan = VALUES(catatan), dibuat_oleh = VALUES(dibuat_oleh)"
    )->execute([$periode, $omzet, $laba, $order, $pelanggan, $catatan ?: null, $saya["id"]]);

    sukses(["periode" => $periode], "Target periode $periode tersimpan.");
}

/* ===================================================================
 *  8. SNAPSHOT
 * =================================================================== */
if ($action === "snapshot") {
    wajib_method("POST");

    $dari   = teks("dari", date("Y-m-d", strtotime("-365 day")));
    $sampai = teks("sampai", date("Y-m-d"));

    $jumlah = mis_bangun_snapshot($pdo, $dari, $sampai);

    sukses(
        ["hari_dihitung" => $jumlah, "dari" => $dari, "sampai" => $sampai],
        "Ringkasan harian dihitung ulang untuk $jumlah hari yang ada transaksinya."
    );
}

if ($action === "snapshot_lihat") {
    $stmt = $pdo->prepare(
        "SELECT * FROM mis_snapshot_harian WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal ASC"
    );
    $stmt->execute([$P["from"], $P["to"]]);

    sukses([
        "periode" => $P,
        "data" => array_map(static fn(array $s): array => [
            "tanggal"        => $s["tanggal"],
            "jumlah_order"   => (int) $s["jumlah_order"],
            "order_batal"    => (int) $s["order_batal"],
            "order_selesai"  => (int) $s["order_selesai"],
            "omzet"          => (int) round((float) $s["omzet"]),
            "laba_kotor"     => (int) round((float) $s["laba_kotor"]),
            "produk_terjual" => (int) $s["produk_terjual"],
            "pelanggan_unik" => (int) $s["pelanggan_unik"],
            "pelanggan_baru" => (int) $s["pelanggan_baru"],
            "dihitung_pada"  => $s["dihitung_pada"],
        ], $stmt->fetchAll()),
    ]);
}

/* ===================================================================
 *  9. EKSPOR CSV
 *     Laporan MIS sering perlu diolah lagi di Excel.
 * =================================================================== */
if ($action === "ekspor") {
    $laporan = strtolower(teks("laporan", "harian"));

    // Diperiksa sebelum header terkirim. Begitu header CSV keluar, balasan
    // error tidak bisa lagi dikirim sebagai JSON.
    if (!in_array($laporan, ["harian", "produk", "pelanggan"], true)) {
        gagal("Laporan tidak dikenal. Pilihannya: harian, produk, pelanggan.", 404);
    }

    $berkas = "mis-$laporan-{$P['from']}-sampai-{$P['to']}.csv";

    // Keluar dari format JSON: ini unduhan berkas, bukan balasan API biasa.
    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$berkas\"");

    $keluar = fopen("php://output", "w");
    // BOM supaya Excel di Windows membaca huruf beraksen dengan benar.
    fwrite($keluar, "\xEF\xBB\xBF");

    if ($laporan === "harian") {
        fputcsv($keluar, ["Tanggal", "Jumlah Pesanan", "Batal", "Selesai", "Omzet",
                          "Laba Kotor", "Produk Terjual", "Pelanggan Unik", "Pelanggan Baru"]);

        $stmt = $pdo->prepare(
            "SELECT * FROM mis_snapshot_harian WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal ASC"
        );
        $stmt->execute([$P["from"], $P["to"]]);

        foreach ($stmt->fetchAll() as $s) {
            fputcsv($keluar, [
                $s["tanggal"], $s["jumlah_order"], $s["order_batal"], $s["order_selesai"],
                (int) round((float) $s["omzet"]), (int) round((float) $s["laba_kotor"]),
                $s["produk_terjual"], $s["pelanggan_unik"], $s["pelanggan_baru"],
            ]);
        }
    } elseif ($laporan === "produk") {
        fputcsv($keluar, ["Produk", "Kategori", "Kelas ABC", "Qty Terjual", "Omzet",
                          "Laba", "Margin %", "Stok", "Kontribusi %"]);

        $stmt = $pdo->prepare(
            "SELECT p.nama_produk, COALESCE(k.nama_kategori,'Tanpa Kategori') AS kategori,
                    p.harga, p.harga_modal, p.stok,
                    COALESCE(SUM(CASE WHEN t.id_transaksi IS NOT NULL THEN d.jumlah   END), 0) AS qty,
                    COALESCE(SUM(CASE WHEN t.id_transaksi IS NOT NULL THEN d.subtotal END), 0) AS omzet,
                    COALESCE(SUM(CASE WHEN t.id_transaksi IS NOT NULL
                                      THEN d.jumlah * (d.harga_satuan - p.harga_modal) END), 0) AS laba
             FROM produk p
             LEFT JOIN kategori k ON k.id_kategori = p.id_kategori
             LEFT JOIN detail_transaksi d ON d.id_produk = p.id_produk
             LEFT JOIN transaksi t ON t.id_transaksi = d.id_transaksi
                  AND t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
             GROUP BY p.id_produk, p.nama_produk, kategori, p.harga, p.harga_modal, p.stok
             ORDER BY omzet DESC"
        );
        $stmt->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);

        $baris = array_map(static fn(array $r): array => [
            "nama" => $r["nama_produk"],
            "kategori" => $r["kategori"],
            "qty" => (int) $r["qty"],
            "omzet" => (int) round((float) $r["omzet"]),
            "laba" => (int) round((float) $r["laba"]),
            "margin" => (float) $r["harga"] > 0
                ? round((((float) $r["harga"] - (float) $r["harga_modal"]) / (float) $r["harga"]) * 100, 1) : 0,
            "stok" => (int) $r["stok"],
        ], $stmt->fetchAll());

        foreach (mis_klasifikasi_abc($baris, "omzet") as $b) {
            fputcsv($keluar, [
                $b["nama"], $b["kategori"], $b["kelas"], $b["qty"], $b["omzet"],
                $b["laba"], $b["margin"], $b["stok"], $b["kontribusi_persen"],
            ]);
        }
    } elseif ($laporan === "pelanggan") {
        fputcsv($keluar, ["Nama", "Email", "Frekuensi", "Total Belanja",
                          "Rata-rata", "Terakhir Belanja", "Hari Sejak", "Segmen"]);

        $stmt = $pdo->prepare(
            "SELECT u.nama_lengkap, u.email, COUNT(t.id_transaksi) AS frekuensi,
                    COALESCE(SUM(t.total_bayar),0) AS nilai,
                    MAX(DATE(t.tanggal_transaksi)) AS terakhir,
                    DATEDIFF(CURDATE(), MAX(DATE(t.tanggal_transaksi))) AS hari_sejak
             FROM pengguna u
             JOIN transaksi t ON t.id_pengguna = u.id_pengguna AND t.status_transaksi <> ?
             WHERE u.role = 'pembeli'
             GROUP BY u.id_pengguna, u.nama_lengkap, u.email
             ORDER BY nilai DESC"
        );
        $stmt->execute([MIS_STATUS_BATAL]);
        $rows = $stmt->fetchAll();

        $rata = $rows
            ? array_sum(array_map(static fn($r) => (float) $r["nilai"], $rows)) / count($rows) : 0;

        foreach ($rows as $r) {
            $frekuensi = (int) $r["frekuensi"];
            $nilai = (float) $r["nilai"];
            $segmen = mis_segmen_rfm((int) $r["hari_sejak"], $frekuensi, $nilai, $rata);

            fputcsv($keluar, [
                $r["nama_lengkap"], $r["email"], $frekuensi, (int) round($nilai),
                $frekuensi > 0 ? (int) round($nilai / $frekuensi) : 0,
                $r["terakhir"], (int) $r["hari_sejak"], $segmen["label"],
            ]);
        }
    }

    fclose($keluar);
    exit;
}

gagal("Action tidak dikenal: $action", 404);
