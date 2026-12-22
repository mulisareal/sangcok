<?php
/**
 * Pustaka MIS (Management Information System / Sistem Informasi Manajemen).
 *
 * BEDANYA DENGAN ENDPOINT LAIN DI PROYEK INI
 * ------------------------------------------
 * orders.php, products.php, dan kawan-kawannya adalah lapisan TPS
 * (Transaction Processing System): tugasnya MENCATAT kejadian satu per satu.
 * Pesanan masuk, pembayaran disahkan, stok berkurang.
 *
 * Lapisan MIS tidak mencatat apa pun. Tugasnya MERINGKAS kejadian yang sudah
 * tercatat itu menjadi informasi yang bisa dipakai manajemen mengambil
 * keputusan: bagaimana tren bulan ini dibanding bulan lalu, produk mana yang
 * menyumbang paling banyak omzet, pelanggan mana yang mulai menghilang, dan
 * hal apa yang menyimpang dari normal sehingga perlu ditindak hari ini juga.
 *
 * Empat bentuk laporan MIS yang dipakai di sini:
 *   1. Laporan periodik   -> ringkasan harian / mingguan / bulanan
 *   2. Laporan perbandingan -> periode ini lawan periode sebelumnya & target
 *   3. Laporan pengecualian -> hanya yang menyimpang, lihat mis.php action=peringatan
 *   4. Laporan atas permintaan -> rentang tanggal bebas lewat parameter
 */

/** Status yang dianggap batal dan tidak dihitung sebagai penjualan. */
const MIS_STATUS_BATAL = "dibatalkan";

/** Ambang klasifikasi ABC (analisis Pareto) berdasarkan sumbangan omzet. */
const MIS_AMBANG_A = 80;   // produk penyumbang sampai 80% omzet kumulatif
const MIS_AMBANG_B = 95;   // sampai 95% kumulatif

/** Batas hari untuk menilai pelanggan masih aktif atau mulai menghilang. */
const MIS_HARI_AKTIF   = 30;
const MIS_HARI_BERISIKO = 60;

/* ===================================================================
 *  PERIODE
 * =================================================================== */

/**
 * Terjemahkan parameter periode jadi rentang tanggal yang pasti,
 * lengkap dengan rentang pembanding yang sama panjangnya.
 *
 * Laporan MIS selalu punya pembanding. Angka "omzet 5 juta" tidak berarti
 * apa-apa sampai kita tahu bulan lalu berapa.
 */
function mis_periode(string $jenis, string $dari = "", string $sampai = ""): array
{
    $hariIni = date("Y-m-d");

    switch ($jenis) {
        case "harian":
            $from = $to = $hariIni;
            $label = "Hari ini";
            break;

        case "mingguan":
            // Minggu berjalan, dihitung mulai Senin.
            $from  = date("Y-m-d", strtotime("monday this week"));
            $to    = $hariIni;
            $label = "Minggu ini";
            break;

        case "bulanan":
            $from  = date("Y-m-01");
            $to    = $hariIni;
            $label = "Bulan ini";
            break;

        case "tahunan":
            $from  = date("Y-01-01");
            $to    = $hariIni;
            $label = "Tahun ini";
            break;

        default: // rentang bebas
            $to   = $sampai !== "" ? $sampai : $hariIni;
            $from = $dari !== "" ? $dari : date("Y-m-d", strtotime("$to -29 day"));

            if (!strtotime($from) || !strtotime($to)) {
                gagal("Format tanggal harus YYYY-MM-DD.");
            }
            if (strtotime($from) > strtotime($to)) {
                [$from, $to] = [$to, $from];
            }
            $label = "Rentang pilihan";
            break;
    }

    $hari = (int) ((strtotime($to) - strtotime($from)) / 86400) + 1;

    return [
        "jenis" => $jenis,
        "label" => $label,
        "from"  => $from,
        "to"    => $to,
        "hari"  => $hari,
        // Periode pembanding: sama panjang, persis sebelum periode ini.
        "banding_from" => date("Y-m-d", strtotime("$from -$hari day")),
        "banding_to"   => date("Y-m-d", strtotime("$from -1 day")),
    ];
}

/**
 * Hitung perubahan antara angka sekarang dan angka pembanding.
 * Mengembalikan persen, arah, dan apakah perubahan itu kabar baik.
 *
 * `$naikItuBaik` dibalik untuk angka yang justru buruk kalau naik,
 * misalnya jumlah pembatalan.
 */
function mis_delta($sekarang, $sebelum, bool $naikItuBaik = true): array
{
    $sekarang = (float) $sekarang;
    $sebelum  = (float) $sebelum;
    $selisih  = $sekarang - $sebelum;

    // Pembagian dengan nol dihindari: kalau sebelumnya nol, persennya tidak
    // bisa dihitung dan ditandai null supaya frontend menampilkan "baru".
    $persen = $sebelum > 0 ? round(($selisih / $sebelum) * 100, 1) : null;

    $arah = "tetap";
    if ($selisih > 0) {
        $arah = "naik";
    } elseif ($selisih < 0) {
        $arah = "turun";
    }

    $baik = null;
    if ($arah !== "tetap") {
        $baik = $arah === "naik" ? $naikItuBaik : !$naikItuBaik;
    }

    return [
        "sebelum" => $sebelum == (int) $sebelum ? (int) $sebelum : round($sebelum, 2),
        "selisih" => $selisih == (int) $selisih ? (int) $selisih : round($selisih, 2),
        "persen"  => $persen,
        "arah"    => $arah,
        "baik"    => $baik,
    ];
}

/** Hitung pencapaian terhadap target, dipakai di laporan eksekutif. */
function mis_pencapaian($realisasi, $target): ?array
{
    $target = (float) $target;
    if ($target <= 0) {
        return null;
    }

    $persen = round(((float) $realisasi / $target) * 100, 1);

    return [
        "target"  => (int) round($target),
        "persen"  => $persen,
        "sisa"    => max(0, (int) round($target - (float) $realisasi)),
        "tercapai" => $persen >= 100,
        "status"  => $persen >= 100 ? "tercapai" : ($persen >= 75 ? "mendekati" : "jauh"),
    ];
}

/* ===================================================================
 *  KLASIFIKASI
 * =================================================================== */

/**
 * Analisis ABC / Pareto.
 *
 * Aturan 80/20: biasanya sebagian kecil produk menyumbang sebagian besar
 * omzet. Produk kelas A itulah yang stoknya tidak boleh sampai kosong.
 *
 * `$baris` harus sudah terurut dari omzet terbesar.
 */
function mis_klasifikasi_abc(array $baris, string $kolomNilai = "omzet"): array
{
    $total = array_sum(array_map(static fn(array $b): float => (float) $b[$kolomNilai], $baris));

    if ($total <= 0) {
        return array_map(static function (array $b): array {
            $b["kelas"] = "C";
            $b["kontribusi_persen"] = 0.0;
            $b["kumulatif_persen"] = 0.0;
            return $b;
        }, $baris);
    }

    $kumulatif = 0.0;

    return array_map(static function (array $b) use ($total, &$kumulatif, $kolomNilai): array {
        $kontribusi = ((float) $b[$kolomNilai] / $total) * 100;
        $kumulatif += $kontribusi;

        $b["kontribusi_persen"] = round($kontribusi, 1);
        $b["kumulatif_persen"]  = round($kumulatif, 1);
        $b["kelas"] = $kumulatif <= MIS_AMBANG_A ? "A" : ($kumulatif <= MIS_AMBANG_B ? "B" : "C");

        return $b;
    }, $baris);
}

/** Penjelasan kelas ABC dalam bahasa manusia. */
function mis_arti_kelas(string $kelas): string
{
    return match ($kelas) {
        "A" => "Penyumbang utama omzet. Stok jangan sampai kosong.",
        "B" => "Penyumbang menengah. Cukup dipantau berkala.",
        default => "Sumbangannya kecil. Pertimbangkan dikurangi atau dipromosikan.",
    };
}

/**
 * Segmentasi pelanggan RFM sederhana.
 *   R (Recency)   : berapa hari sejak belanja terakhir
 *   F (Frequency) : berapa kali belanja
 *   M (Monetary)  : total nilai belanja
 */
function mis_segmen_rfm(int $hariTerakhir, int $frekuensi, float $nilai, float $rataNilai): array
{
    $aktif = $hariTerakhir <= MIS_HARI_AKTIF;
    $sering = $frekuensi >= 3;
    $besar = $nilai >= $rataNilai && $rataNilai > 0;

    if ($aktif && $sering && $besar) {
        return ["kode" => "juara", "label" => "Pelanggan juara",
                "saran" => "Pertahankan. Beri akses lebih dulu ke produk baru."];
    }
    if ($aktif && $sering) {
        return ["kode" => "setia", "label" => "Pelanggan setia",
                "saran" => "Sering belanja. Tawarkan paket bundling supaya nilainya naik."];
    }
    if ($aktif && $frekuensi === 1) {
        return ["kode" => "baru", "label" => "Pelanggan baru",
                "saran" => "Baru sekali belanja. Dorong pembelian kedua."];
    }
    if ($aktif) {
        return ["kode" => "aktif", "label" => "Pelanggan aktif",
                "saran" => "Masih belanja. Jaga kualitas layanan."];
    }
    if ($hariTerakhir <= MIS_HARI_BERISIKO) {
        return ["kode" => "berisiko", "label" => "Mulai menjauh",
                "saran" => "Sudah lama tidak belanja. Waktunya dihubungi."];
    }

    return ["kode" => "hilang", "label" => "Sudah menghilang",
            "saran" => "Lama tidak kembali. Butuh tawaran khusus untuk menarik lagi."];
}

/* ===================================================================
 *  PERINGATAN (LAPORAN PENGECUALIAN)
 * =================================================================== */

/**
 * Bentuk satu baris peringatan.
 *
 * Inti "management by exception": manajer tidak perlu membaca semua data,
 * cukup hal yang menyimpang dari normal. Tiap peringatan wajib menyebut
 * apa masalahnya, seberapa gawat, dan apa tindakan yang disarankan.
 */
function mis_peringatan(
    string $kode,
    string $tingkat,
    string $judul,
    string $pesan,
    string $saran,
    array $data = []
): array {
    return [
        "kode"    => $kode,
        "tingkat" => $tingkat,                  // kritis | perhatian | info
        "bobot"   => match ($tingkat) {         // untuk pengurutan
            "kritis"    => 3,
            "perhatian" => 2,
            default     => 1,
        },
        "judul" => $judul,
        "pesan" => $pesan,
        "saran" => $saran,
        "data"  => $data,
    ];
}

/** Urutkan peringatan dari yang paling gawat. */
function mis_urutkan_peringatan(array $daftar): array
{
    usort($daftar, static fn(array $a, array $b): int => $b["bobot"] <=> $a["bobot"]);

    return $daftar;
}

/* ===================================================================
 *  TABEL PENUNJANG
 * =================================================================== */

/**
 * Buat tabel MIS kalau belum ada.
 *
 * `mis_snapshot_harian` adalah ringkasan harian yang dibekukan. Tabel
 * transaksi terus berubah, sedangkan laporan periodik butuh angka yang
 * stabil dan cepat dibaca tanpa menghitung ulang seluruh riwayat.
 *
 * `mis_target` menyimpan target bulanan supaya laporan eksekutif bisa
 * membandingkan realisasi dengan rencana, bukan cuma dengan bulan lalu.
 */
function pastikan_tabel_mis(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS mis_snapshot_harian (
            tanggal          DATE PRIMARY KEY,
            jumlah_order     INT           NOT NULL DEFAULT 0,
            order_batal      INT           NOT NULL DEFAULT 0,
            order_selesai    INT           NOT NULL DEFAULT 0,
            omzet            DECIMAL(14,2) NOT NULL DEFAULT 0,
            ongkir           DECIMAL(14,2) NOT NULL DEFAULT 0,
            laba_kotor       DECIMAL(14,2) NOT NULL DEFAULT 0,
            produk_terjual   INT           NOT NULL DEFAULT 0,
            pelanggan_unik   INT           NOT NULL DEFAULT 0,
            pelanggan_baru   INT           NOT NULL DEFAULT 0,
            nilai_batal      DECIMAL(14,2) NOT NULL DEFAULT 0,
            dihitung_pada    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS mis_target (
            id_target     INT AUTO_INCREMENT PRIMARY KEY,
            periode       CHAR(7)       NOT NULL,          -- format YYYY-MM
            target_omzet  DECIMAL(14,2) NOT NULL DEFAULT 0,
            target_order  INT           NOT NULL DEFAULT 0,
            target_laba   DECIMAL(14,2) NOT NULL DEFAULT 0,
            target_pelanggan_baru INT   NOT NULL DEFAULT 0,
            catatan       VARCHAR(255)  DEFAULT NULL,
            dibuat_oleh   INT           DEFAULT NULL,
            waktu_diubah  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_mis_target_periode (periode),
            CONSTRAINT fk_mistarget_pengguna FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );
}

/**
 * Hitung ulang snapshot untuk satu rentang tanggal.
 *
 * Dijalankan ulang kapan saja dan hasilnya selalu sama (idempoten), karena
 * tiap tanggal ditimpa dengan hasil hitungan terbaru dari tabel transaksi.
 */
function mis_bangun_snapshot(PDO $pdo, string $from, string $to): int
{
    pastikan_tabel_mis($pdo);

    // Angka pokok per hari dari tabel transaksi.
    $pokok = $pdo->prepare(
        "SELECT DATE(t.tanggal_transaksi) AS tanggal,
                SUM(CASE WHEN t.status_transaksi <> ? THEN 1 ELSE 0 END)            AS jumlah_order,
                SUM(CASE WHEN t.status_transaksi = ?  THEN 1 ELSE 0 END)            AS order_batal,
                SUM(CASE WHEN t.status_transaksi = 'selesai' THEN 1 ELSE 0 END)     AS order_selesai,
                COALESCE(SUM(CASE WHEN t.status_transaksi <> ? THEN t.total_bayar ELSE 0 END), 0) AS omzet,
                COALESCE(SUM(CASE WHEN t.status_transaksi <> ? THEN t.ongkir      ELSE 0 END), 0) AS ongkir,
                COALESCE(SUM(CASE WHEN t.status_transaksi =  ? THEN t.total_bayar ELSE 0 END), 0) AS nilai_batal,
                COUNT(DISTINCT CASE WHEN t.status_transaksi <> ? THEN t.id_pengguna END) AS pelanggan_unik
         FROM transaksi t
         WHERE DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY DATE(t.tanggal_transaksi)"
    );
    $pokok->execute([
        MIS_STATUS_BATAL, MIS_STATUS_BATAL, MIS_STATUS_BATAL,
        MIS_STATUS_BATAL, MIS_STATUS_BATAL, MIS_STATUS_BATAL,
        $from, $to,
    ]);

    // Laba dan jumlah item perlu menengok detail transaksi.
    $rinci = $pdo->prepare(
        "SELECT DATE(t.tanggal_transaksi) AS tanggal,
                COALESCE(SUM(d.jumlah), 0) AS produk_terjual,
                COALESCE(SUM(d.jumlah * (d.harga_satuan - p.harga_modal)), 0) AS laba_kotor
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p    ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY DATE(t.tanggal_transaksi)"
    );
    $rinci->execute([MIS_STATUS_BATAL, $from, $to]);

    $petaRinci = [];
    foreach ($rinci->fetchAll() as $r) {
        $petaRinci[$r["tanggal"]] = $r;
    }

    // Pelanggan baru: tanggal transaksi pertama seorang pembeli.
    $baru = $pdo->prepare(
        "SELECT tanggal_pertama AS tanggal, COUNT(*) AS jumlah FROM (
            SELECT id_pengguna, MIN(DATE(tanggal_transaksi)) AS tanggal_pertama
            FROM transaksi WHERE status_transaksi <> ?
            GROUP BY id_pengguna
         ) awal
         WHERE tanggal_pertama BETWEEN ? AND ?
         GROUP BY tanggal_pertama"
    );
    $baru->execute([MIS_STATUS_BATAL, $from, $to]);

    $petaBaru = [];
    foreach ($baru->fetchAll() as $b) {
        $petaBaru[$b["tanggal"]] = (int) $b["jumlah"];
    }

    $simpan = $pdo->prepare(
        "INSERT INTO mis_snapshot_harian
            (tanggal, jumlah_order, order_batal, order_selesai, omzet, ongkir,
             laba_kotor, produk_terjual, pelanggan_unik, pelanggan_baru, nilai_batal, dihitung_pada)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE
            jumlah_order = VALUES(jumlah_order), order_batal = VALUES(order_batal),
            order_selesai = VALUES(order_selesai), omzet = VALUES(omzet),
            ongkir = VALUES(ongkir), laba_kotor = VALUES(laba_kotor),
            produk_terjual = VALUES(produk_terjual), pelanggan_unik = VALUES(pelanggan_unik),
            pelanggan_baru = VALUES(pelanggan_baru), nilai_batal = VALUES(nilai_batal),
            dihitung_pada = NOW()"
    );

    $jumlah = 0;

    foreach ($pokok->fetchAll() as $p) {
        $tgl = $p["tanggal"];
        $r   = $petaRinci[$tgl] ?? ["produk_terjual" => 0, "laba_kotor" => 0];

        $simpan->execute([
            $tgl,
            (int) $p["jumlah_order"],
            (int) $p["order_batal"],
            (int) $p["order_selesai"],
            (float) $p["omzet"],
            (float) $p["ongkir"],
            (float) $r["laba_kotor"],
            (int) $r["produk_terjual"],
            (int) $p["pelanggan_unik"],
            $petaBaru[$tgl] ?? 0,
            (float) $p["nilai_batal"],
        ]);

        $jumlah++;
    }

    return $jumlah;
}
