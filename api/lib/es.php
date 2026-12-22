<?php
/**
 * Pustaka ES (Expert System / Sistem Pakar).
 *
 * TEMPATNYA DI MANA
 * -----------------
 *   TPS  orders.php      mencatat kejadian        "pesanan masuk, stok berkurang"
 *   OAS  knowledge.php   dokumen & jejak kerja    "SOP tersimpan, siapa mengubah apa"
 *   KMS  knowledge.php   pengetahuan tim          "begini cara menyimpan keripik"
 *   MIS  mis.php         meringkas jadi informasi "omzet turun 24%"
 *   DSS  dss.php         model bantu memutuskan   "pesan 40 pcs, naikkan harga 24%"
 *   ES   es.php          menyimpulkan seperti pakar
 *                        "Toko sedang krisis stok. Ini sebabnya, ini buktinya,
 *                         ini yang harus dikerjakan, dan ini panduannya."
 *
 * BEDANYA DENGAN DSS
 * ------------------
 * DSS memberi model dan angka, manusianya yang menyimpulkan. ES menyimpan
 * cara berpikir seorang pakar dalam bentuk aturan JIKA-MAKA, lalu menarik
 * kesimpulan sendiri dan menjelaskan alasannya. Kalau DSS bilang "stok
 * Paket Oleh-oleh tinggal 8, titik pesan 8", ES bilang "Toko sedang krisis
 * ketersediaan stok, keyakinan 86%, karena tiga gejala berikut, dan
 * langkahnya begini".
 *
 * EMPAT BAGIAN SISTEM PAKAR, DAN LETAKNYA DI SINI
 *   1. Basis pengetahuan  -> tabel es_gejala, es_diagnosa, es_aturan
 *   2. Basis fakta        -> dikumpulkan otomatis dari TPS/OAS/KMS/MIS/DSS
 *   3. Mesin inferensi    -> berkas ini (runut maju & runut balik)
 *   4. Fasilitas penjelas -> tiap kesimpulan menyertakan rantai penalarannya
 */

/* ===================================================================
 *  FAKTOR KEPASTIAN (CERTAINTY FACTOR)
 * =================================================================== */

/**
 * Gabungkan dua faktor kepastian, rumus MYCIN.
 *
 * Dua gejala yang sama-sama menunjuk ke satu kesimpulan saling menguatkan,
 * tapi tidak pernah melewati 1. Gejala ketiga menambah lebih sedikit
 * daripada gejala kedua, persis seperti cara orang menambah keyakinan:
 * bukti pertama paling mengubah pikiran, bukti berikutnya sekadar
 * mempertegas.
 */
function es_gabung_cf(float $lama, float $baru): float
{
    if ($lama >= 0 && $baru >= 0) {
        return $lama + $baru * (1 - $lama);
    }
    if ($lama < 0 && $baru < 0) {
        return $lama + $baru * (1 + $lama);
    }

    $pembagi = 1 - min(abs($lama), abs($baru));

    return $pembagi > 0 ? ($lama + $baru) / $pembagi : 0.0;
}

/** Terjemahkan angka kepastian jadi kalimat yang bisa dibaca orang. */
function es_tingkat_keyakinan(float $cf): array
{
    $persen = (int) round(abs($cf) * 100);

    if ($cf >= 0.8) {
        return ["kode" => "sangat_yakin", "label" => "Sangat yakin", "persen" => $persen];
    }
    if ($cf >= 0.6) {
        return ["kode" => "yakin", "label" => "Yakin", "persen" => $persen];
    }
    if ($cf >= 0.4) {
        return ["kode" => "cukup_yakin", "label" => "Cukup yakin", "persen" => $persen];
    }
    if ($cf >= 0.2) {
        return ["kode" => "mungkin", "label" => "Mungkin", "persen" => $persen];
    }

    return ["kode" => "lemah", "label" => "Dugaan lemah", "persen" => $persen];
}

/** Ambang minimal supaya sebuah kesimpulan layak ditampilkan. */
const ES_AMBANG_TAMPIL = 0.2;

/* ===================================================================
 *  LAPISAN ASAL FAKTA
 * =================================================================== */

const ES_LAPISAN = [
    "TPS" => ["label" => "Transaksi", "ikon" => "🧾", "arti" => "Dari catatan pesanan, stok, dan pembayaran."],
    "OAS" => ["label" => "Kerja Kantor", "ikon" => "🗂️", "arti" => "Dari jejak aktivitas dan dokumen tim."],
    "KMS" => ["label" => "Pengetahuan", "ikon" => "📚", "arti" => "Dari keadaan panduan yang dirawat tim."],
    "MIS" => ["label" => "Informasi", "ikon" => "🎯", "arti" => "Dari ringkasan dan perbandingan periode."],
    "DSS" => ["label" => "Model", "ikon" => "🧭", "arti" => "Dari hasil peramalan, EOQ, SAW, dan titik impas."],
    "TANYA" => ["label" => "Ditanyakan", "ikon" => "💬", "arti" => "Dijawab sendiri oleh pengguna saat konsultasi."],
];

/* ===================================================================
 *  MESIN INFERENSI
 * =================================================================== */

/**
 * Runut maju (forward chaining).
 *
 * Berangkat dari fakta yang ada, lalu lihat kesimpulan apa saja yang
 * ditunjang. Dipakai untuk diagnosa otomatis: sistem memeriksa keadaan
 * toko tanpa ditanya lebih dulu.
 *
 * @param array $fakta   [kode_gejala => cf]  cf 0..1, seberapa pasti gejala itu ada
 * @param array $aturan  baris dari tabel es_aturan
 * @return array kesimpulan terurut dari yang paling diyakini
 */
function es_runut_maju(array $fakta, array $aturan): array
{
    $kumpul = [];

    foreach ($aturan as $a) {
        $kode = $a["kode_gejala"];

        // Gejala yang tidak ada di daftar fakta dianggap tidak terjadi,
        // jadi aturannya tidak ikut menyala.
        if (!isset($fakta[$kode]) || $fakta[$kode] <= 0) {
            continue;
        }

        $cfFakta = (float) $fakta[$kode];
        $cfPakar = (float) $a["cf_pakar"];
        $cfAturan = $cfFakta * $cfPakar;

        $diagnosa = $a["kode_diagnosa"];

        if (!isset($kumpul[$diagnosa])) {
            $kumpul[$diagnosa] = ["cf" => 0.0, "jejak" => []];
        }

        $sebelum = $kumpul[$diagnosa]["cf"];
        $kumpul[$diagnosa]["cf"] = es_gabung_cf($sebelum, $cfAturan);

        // Jejak disimpan supaya kesimpulan bisa dijelaskan, bukan cuma
        // diumumkan. Inilah fasilitas penjelas sebuah sistem pakar.
        $kumpul[$diagnosa]["jejak"][] = [
            "kode_gejala" => $kode,
            "cf_fakta"    => round($cfFakta, 3),
            "cf_pakar"    => round($cfPakar, 3),
            "cf_aturan"   => round($cfAturan, 3),
            "cf_sebelum"  => round($sebelum, 3),
            "cf_sesudah"  => round($kumpul[$diagnosa]["cf"], 3),
        ];
    }

    return $kumpul;
}

/**
 * Runut balik (backward chaining).
 *
 * Berangkat dari satu dugaan, lalu cari gejala apa yang perlu diperiksa
 * untuk membuktikannya. Dipakai pada konsultasi terpandu: sistem hanya
 * menanyakan hal yang benar-benar menentukan, bukan semua pertanyaan.
 *
 * Mengembalikan gejala berikutnya yang paling layak ditanyakan, yaitu yang
 * bobotnya paling besar di antara yang belum terjawab.
 */
function es_gejala_berikutnya(string $kodeDiagnosa, array $aturan, array $sudahDijawab): ?string
{
    $calon = [];

    foreach ($aturan as $a) {
        if ($a["kode_diagnosa"] !== $kodeDiagnosa) {
            continue;
        }
        if (array_key_exists($a["kode_gejala"], $sudahDijawab)) {
            continue;
        }
        $calon[$a["kode_gejala"]] = (float) $a["cf_pakar"];
    }

    if (!$calon) {
        return null;
    }

    arsort($calon);

    return array_key_first($calon);
}

/**
 * Hitung kepastian satu dugaan dari jawaban yang sudah terkumpul,
 * sekaligus kepastian tertinggi yang masih mungkin dicapai kalau semua
 * gejala sisa ternyata terbukti.
 *
 * Batas atas itu dipakai untuk berhenti bertanya lebih awal: kalau bahkan
 * jawaban "ya" untuk semua sisa pun tidak akan melewati ambang, tidak ada
 * gunanya meneruskan pertanyaan.
 */
function es_nilai_dugaan(string $kodeDiagnosa, array $aturan, array $jawaban): array
{
    $cf = 0.0;
    $batasAtas = 0.0;
    $jejak = [];
    $sisa = 0;

    foreach ($aturan as $a) {
        if ($a["kode_diagnosa"] !== $kodeDiagnosa) {
            continue;
        }

        $kode = $a["kode_gejala"];
        $cfPakar = (float) $a["cf_pakar"];

        if (array_key_exists($kode, $jawaban)) {
            $cfJawab = (float) $jawaban[$kode];
            if ($cfJawab > 0) {
                $cfAturan = $cfJawab * $cfPakar;
                $sebelum = $cf;
                $cf = es_gabung_cf($cf, $cfAturan);
                $jejak[] = [
                    "kode_gejala" => $kode,
                    "cf_fakta"    => round($cfJawab, 3),
                    "cf_pakar"    => round($cfPakar, 3),
                    "cf_aturan"   => round($cfAturan, 3),
                    "cf_sebelum"  => round($sebelum, 3),
                    "cf_sesudah"  => round($cf, 3),
                ];
            }
            $batasAtas = es_gabung_cf($batasAtas, $cfJawab > 0 ? $cfJawab * $cfPakar : 0.0);
        } else {
            $sisa++;
            // Seandainya nanti dijawab "ya" sepenuhnya.
            $batasAtas = es_gabung_cf($batasAtas, $cfPakar);
        }
    }

    return [
        "cf" => $cf,
        "batas_atas" => $batasAtas,
        "jejak" => $jejak,
        "gejala_sisa" => $sisa,
    ];
}

/* ===================================================================
 *  PENGUMPUL FAKTA DARI SELURUH LAPISAN
 * =================================================================== */

/**
 * Ubah hitungan jadi faktor kepastian bertingkat.
 *
 * Satu produk kehabisan stok berbeda dengan lima produk kehabisan stok.
 * Keduanya memang gejala yang sama, tapi keyakinan bahwa tokonya sedang
 * bermasalah tidak sama. Fungsi ini menerjemahkan jumlah jadi kepastian.
 */
function es_cf_dari_jumlah(int $jumlah, int $ringan = 1, int $berat = 5): float
{
    if ($jumlah <= 0) {
        return 0.0;
    }
    if ($jumlah >= $berat) {
        return 1.0;
    }

    $rentang = max(1, $berat - $ringan);

    return round(0.5 + 0.5 * (($jumlah - $ringan) / $rentang), 3);
}

/** Ubah besaran persen jadi faktor kepastian, mis. untuk penurunan omzet. */
function es_cf_dari_persen(float $nilai, float $ringan, float $berat): float
{
    if ($nilai < $ringan) {
        return 0.0;
    }
    if ($nilai >= $berat) {
        return 1.0;
    }

    return round(0.5 + 0.5 * (($nilai - $ringan) / max(0.001, $berat - $ringan)), 3);
}

/**
 * Bentuk satu baris fakta lengkap dengan asal dan buktinya.
 *
 * `bukti` penting: tanpa itu kesimpulan ES cuma klaim. Dengan itu, manajer
 * bisa memeriksa sendiri apakah sistemnya benar.
 */
function es_fakta(string $kode, string $lapisan, float $cf, string $bukti, array $rincian = []): array
{
    return [
        "kode"    => $kode,
        "lapisan" => $lapisan,
        "cf"      => round($cf, 3),
        "ada"     => $cf > 0,
        "bukti"   => $bukti,
        "rincian" => $rincian,
    ];
}

/* ===================================================================
 *  PENGUMPUL FAKTA  -  titik temu kelima lapisan
 * =================================================================== */

/**
 * Kumpulkan fakta dari TPS, OAS, KMS, MIS, dan DSS.
 *
 * Tiap fakta membawa tiga hal: dari lapisan mana asalnya, seberapa pasti
 * (faktor kepastian), dan bukti apa yang mendasarinya. Tanpa bukti,
 * kesimpulan sistem pakar cuma klaim yang tidak bisa diperiksa.
 */
function es_kumpulkan_fakta(PDO $pdo, string $dari, string $sampai, int $jumlahHari): array
{
    $f = [];

    /* ============================================ TPS: catatan kejadian */

    $habis = $pdo->query(
        "SELECT nama_produk, stok FROM produk WHERE is_aktif = 1 AND stok = 0 ORDER BY nama_produk"
    )->fetchAll();
    $f[] = es_fakta(
        "G01", "TPS", es_cf_dari_jumlah(count($habis), 1, 4),
        count($habis) . " produk aktif stoknya nol",
        array_column($habis, "nama_produk")
    );

    $menipis = $pdo->query(
        "SELECT nama_produk, stok, stok_minimum FROM produk
         WHERE is_aktif = 1 AND stok > 0 AND stok <= stok_minimum ORDER BY stok"
    )->fetchAll();
    $f[] = es_fakta(
        "G02", "TPS", es_cf_dari_jumlah(count($menipis), 1, 5),
        count($menipis) . " produk stoknya di bawah batas minimum",
        array_map(static fn($p) => $p["nama_produk"] . " (sisa " . $p["stok"] . ")", $menipis)
    );

    $bayar = $pdo->query(
        "SELECT t.kode_transaksi, TIMESTAMPDIFF(HOUR, t.tanggal_transaksi, NOW()) AS jam
         FROM transaksi t JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
         WHERE p.status_bayar = 'menunggu_verifikasi' ORDER BY t.tanggal_transaksi"
    )->fetchAll();
    $f[] = es_fakta(
        "G03", "TPS", es_cf_dari_jumlah(count($bayar), 1, 4),
        count($bayar) . " pembayaran menunggu diverifikasi",
        array_map(static fn($b) => $b["kode_transaksi"] . " (" . $b["jam"] . " jam)", $bayar)
    );

    $gantung = $pdo->query(
        "SELECT kode_transaksi, status_transaksi,
                TIMESTAMPDIFF(HOUR, tanggal_transaksi, NOW()) AS jam
         FROM transaksi
         WHERE status_transaksi NOT IN ('selesai','dibatalkan')
           AND TIMESTAMPDIFF(HOUR, tanggal_transaksi, NOW()) > 48
         ORDER BY tanggal_transaksi"
    )->fetchAll();
    $f[] = es_fakta(
        "G04", "TPS", es_cf_dari_jumlah(count($gantung), 2, 10),
        count($gantung) . " pesanan menggantung lebih dari dua hari",
        array_map(static fn($g) => $g["kode_transaksi"] . " · " . label_status($g["status_transaksi"]), $gantung)
    );

    /* =================================== MIS: ringkasan & perbandingan */

    $kini    = es_rekap_singkat($pdo, $dari, $sampai);
    $panjang = $jumlahHari;
    $sebelum = es_rekap_singkat(
        $pdo,
        date("Y-m-d", strtotime("$dari -$panjang day")),
        date("Y-m-d", strtotime("$dari -1 day"))
    );

    $turunPersen = $sebelum["omzet"] > 0
        ? max(0, (($sebelum["omzet"] - $kini["omzet"]) / $sebelum["omzet"]) * 100)
        : 0;
    $f[] = es_fakta(
        "G05", "MIS", es_cf_dari_persen($turunPersen, 10, 40),
        $turunPersen > 0
            ? "Omzet turun " . round($turunPersen, 1) . "% dibanding periode sebelumnya"
            : "Omzet tidak turun dibanding periode sebelumnya",
        ["periode ini" => $kini["omzet"], "sebelumnya" => $sebelum["omzet"]]
    );

    $totalPesanan = $kini["order"] + $kini["batal"];
    $rasioBatal = $totalPesanan > 0 ? ($kini["batal"] / $totalPesanan) * 100 : 0;
    $f[] = es_fakta(
        "G06", "MIS", es_cf_dari_persen($rasioBatal, 10, 30),
        "Tingkat pembatalan " . round($rasioBatal, 1) . "% (" . $kini["batal"] . " dari $totalPesanan)",
        []
    );

    $menjauh = $pdo->prepare(
        "SELECT u.nama_lengkap, DATEDIFF(CURDATE(), MAX(DATE(t.tanggal_transaksi))) AS hari
         FROM pengguna u
         JOIN transaksi t ON t.id_pengguna = u.id_pengguna AND t.status_transaksi <> ?
         WHERE u.role = 'pembeli'
         GROUP BY u.id_pengguna, u.nama_lengkap
         HAVING hari > 60 AND COUNT(t.id_transaksi) >= 2
         ORDER BY hari DESC"
    );
    $menjauh->execute([MIS_STATUS_BATAL]);
    $pelangganMenjauh = $menjauh->fetchAll();
    $f[] = es_fakta(
        "G07", "MIS", es_cf_dari_jumlah(count($pelangganMenjauh), 1, 5),
        count($pelangganMenjauh) . " pelanggan langganan lebih dari 60 hari tidak kembali",
        array_map(static fn($p) => $p["nama_lengkap"] . " (" . $p["hari"] . " hari)", $pelangganMenjauh)
    );

    $marginTipis = $pdo->query(
        "SELECT nama_produk, ROUND(((harga - harga_modal) / harga) * 100, 1) AS margin
         FROM produk WHERE is_aktif = 1 AND harga > 0
           AND ((harga - harga_modal) / harga) * 100 < 20 ORDER BY margin"
    )->fetchAll();
    $f[] = es_fakta(
        "G08", "MIS", es_cf_dari_jumlah(count($marginTipis), 1, 4),
        count($marginTipis) . " produk marginnya di bawah 20%",
        array_map(static fn($p) => $p["nama_produk"] . " (" . $p["margin"] . "%)", $marginTipis)
    );

    $diam = $pdo->prepare(
        "SELECT p.nama_produk, p.stok FROM produk p
         WHERE p.is_aktif = 1 AND p.stok > 0 AND NOT EXISTS (
            SELECT 1 FROM detail_transaksi d
            JOIN transaksi t ON t.id_transaksi = d.id_transaksi
            WHERE d.id_produk = p.id_produk AND t.status_transaksi <> ?
              AND DATE(t.tanggal_transaksi) >= ?
         ) ORDER BY p.stok DESC"
    );
    $diam->execute([MIS_STATUS_BATAL, date("Y-m-d", strtotime("-60 day"))]);
    $produkDiam = $diam->fetchAll();
    $f[] = es_fakta(
        "G09", "MIS", es_cf_dari_jumlah(count($produkDiam), 1, 5),
        count($produkDiam) . " produk tidak terjual sama sekali dalam 60 hari",
        array_map(static fn($p) => $p["nama_produk"] . " (stok " . $p["stok"] . ")", $produkDiam)
    );

    /* ================================================ DSS: hasil model */

    $parameter = dss_parameter($pdo);
    $deret = es_deret_harian($pdo, $dari, $sampai);
    $ramalan = dss_bandingkan_peramalan($deret, 7);

    $cfRamalan = 0.0;
    $buktiRamalan = "Data belum cukup untuk meramal.";
    if ($ramalan["cukup_data"] && $ramalan["terpilih"]) {
        $mingguDepan = $ramalan["total_proyeksi"];
        $mingguLalu  = array_sum(array_slice($deret, -7));
        if ($mingguLalu > 0) {
            $turun = max(0, (($mingguLalu - $mingguDepan) / $mingguLalu) * 100);
            $cfRamalan = es_cf_dari_persen($turun, 10, 40);
            $buktiRamalan = "Ramalan 7 hari ke depan " . round($mingguDepan)
                . " unit, 7 hari terakhir " . round($mingguLalu) . " unit";
        } else {
            $buktiRamalan = "Tujuh hari terakhir tidak ada penjualan, jadi penurunan tidak bisa diukur.";
        }
    }
    $f[] = es_fakta("G10", "DSS", $cfRamalan, $buktiRamalan, []);

    $lewatRop = [];
    foreach ($pdo->query(
        "SELECT id_produk, nama_produk, stok, harga_modal FROM produk WHERE is_aktif = 1"
    ) as $p) {
        $deretProduk = es_deret_harian($pdo, $dari, $sampai, (int) $p["id_produk"]);
        $harian = array_sum($deretProduk) / max(1, count($deretProduk));
        $saran = dss_saran_pengadaan(
            $harian,
            dss_simpangan_baku($deretProduk),
            (int) $p["stok"],
            (float) $p["harga_modal"],
            $parameter
        );
        if ($saran["tingkat"] === "kritis") {
            $lewatRop[] = $p["nama_produk"] . " (titik pesan " . $saran["titik_pesan"]
                . ", stok " . $p["stok"] . ")";
        }
    }
    $f[] = es_fakta(
        "G11", "DSS", es_cf_dari_jumlah(count($lewatRop), 1, 4),
        count($lewatRop) . " produk sudah menyentuh titik pesan",
        $lewatRop
    );

    $tot = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah),0) qty, COALESCE(SUM(d.subtotal),0) omzet,
                COALESCE(SUM(d.jumlah * p.harga_modal),0) modal
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p    ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
    );
    $tot->execute([MIS_STATUS_BATAL, $dari, $sampai]);
    $t = $tot->fetch();
    $volume = (float) $t["qty"];

    $cfImpas = 0.0;
    $buktiImpas = "Belum ada penjualan untuk dihitung.";
    $cfHarga = 0.0;
    $buktiHarga = "Harga sekarang sudah mendekati titik paling menguntungkan.";

    if ($volume > 0) {
        $hargaRata = (float) $t["omzet"] / $volume;
        $modalRata = (float) $t["modal"] / $volume;

        $impas = dss_titik_impas(
            $parameter["biaya_tetap_bulanan"] * ($jumlahHari / 30),
            $hargaRata,
            $modalRata,
            $volume
        );
        if (isset($impas["bep_unit"]) && !$impas["tercapai"]) {
            $kurang = 100 - (float) $impas["capaian_persen"];
            $cfImpas = es_cf_dari_persen($kurang, 2, 40);
            $buktiImpas = "Baru " . $impas["capaian_persen"] . "% dari titik impas ("
                . $impas["volume_sekarang"] . " dari " . $impas["bep_unit"] . " unit)";
        } elseif (isset($impas["bep_unit"])) {
            $buktiImpas = "Titik impas sudah terlampaui (" . $impas["capaian_persen"] . "%)";
        }

        $optimal = dss_harga_optimal($hargaRata, $modalRata, $parameter["elastisitas_harga"]);
        if ($optimal !== null && $optimal > 0) {
            $cfHarga = es_cf_dari_persen($optimal, 5, 25);
            $buktiHarga = "Model memperkirakan laba tertinggi pada harga "
                . round($optimal, 1) . "% di atas harga sekarang";
        }
    }

    $f[] = es_fakta("G12", "DSS", $cfImpas, $buktiImpas, []);
    $f[] = es_fakta("G13", "DSS", $cfHarga, $buktiHarga, []);

    /* ================================ KMS: keadaan panduan yang dirawat */

    $antre = $pdo->query(
        "SELECT judul, DATEDIFF(CURDATE(), DATE(waktu_diubah)) AS hari
         FROM pengetahuan WHERE status = 'diajukan' ORDER BY waktu_diubah"
    )->fetchAll();
    $lama = array_values(array_filter($antre, static fn($a) => (int) $a["hari"] >= 7));
    $f[] = es_fakta(
        "G14", "KMS", es_cf_dari_jumlah(count($lama), 1, 4),
        count($lama) . " panduan menunggu keputusan admin lebih dari seminggu",
        array_map(static fn($a) => $a["judul"] . " (" . $a["hari"] . " hari)", $lama)
    );

    $ditolak = (int) $pdo->query(
        "SELECT COUNT(*) FROM pengetahuan WHERE status = 'ditolak'"
    )->fetchColumn();
    $f[] = es_fakta(
        "G15", "KMS", es_cf_dari_jumlah($ditolak, 1, 3),
        "$ditolak panduan dikembalikan ke penulis dan belum diperbaiki",
        []
    );

    /* ============================ OAS: jejak kerja & keaktifan pegawai */

    $pegawai = $pdo->query(
        "SELECT nama_lengkap, role, terakhir_login,
                DATEDIFF(CURDATE(), DATE(terakhir_login)) AS hari
         FROM pengguna
         WHERE role IN ('staff','manager','admin') AND status_akun = 'aktif'"
    )->fetchAll();

    $pasif = array_values(array_filter(
        $pegawai,
        static fn($p) => $p["terakhir_login"] === null || (int) $p["hari"] > 14
    ));
    $f[] = es_fakta(
        "G16", "OAS", es_cf_dari_jumlah(count($pasif), 1, 3),
        count($pasif) . " akun pegawai aktif tapi sudah lama tidak masuk",
        array_map(
            static fn($p) => $p["nama_lengkap"] . " (" .
                ($p["terakhir_login"] === null ? "belum pernah login" : $p["hari"] . " hari lalu") . ")",
            $pasif
        )
    );

    $beban = $pdo->prepare(
        "SELECT u.nama_lengkap, COUNT(t.id_transaksi) AS jumlah
         FROM pengguna u
         LEFT JOIN transaksi t ON t.ditangani_oleh = u.id_pengguna
              AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         WHERE u.role IN ('staff','manager') AND u.status_akun = 'aktif'
         GROUP BY u.id_pengguna, u.nama_lengkap ORDER BY jumlah DESC"
    );
    $beban->execute([$dari, $sampai]);
    $bebanRows = $beban->fetchAll();

    $cfTimpang = 0.0;
    $buktiTimpang = "Beban kerja antar pegawai cukup merata.";
    if (count($bebanRows) >= 2) {
        $angka = array_map(static fn($b) => (int) $b["jumlah"], $bebanRows);
        $terbesar = max($angka);
        $terkecil = min($angka);
        if ($terbesar > 0) {
            $selisih = (($terbesar - $terkecil) / $terbesar) * 100;
            $cfTimpang = es_cf_dari_persen($selisih, 50, 95);
            if ($cfTimpang > 0) {
                $buktiTimpang = "Pegawai tersibuk menangani $terbesar pesanan, yang paling sepi $terkecil";
            }
        }
    }
    $f[] = es_fakta(
        "G17", "OAS", $cfTimpang, $buktiTimpang,
        array_map(static fn($b) => $b["nama_lengkap"] . ": " . $b["jumlah"], $bebanRows)
    );

    return $f;
}

/** Rekap singkat untuk pembanding periode, dipakai gejala dari MIS. */
function es_rekap_singkat(PDO $pdo, string $dari, string $sampai): array
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS jumlah, COALESCE(SUM(total_bayar), 0) AS omzet
         FROM transaksi
         WHERE status_transaksi <> ? AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
    );
    $stmt->execute([MIS_STATUS_BATAL, $dari, $sampai]);
    $r = $stmt->fetch();

    $batal = $pdo->prepare(
        "SELECT COUNT(*) FROM transaksi
         WHERE status_transaksi = ? AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
    );
    $batal->execute([MIS_STATUS_BATAL, $dari, $sampai]);

    return [
        "order" => (int) $r["jumlah"],
        "omzet" => (int) round((float) $r["omzet"]),
        "batal" => (int) $batal->fetchColumn(),
    ];
}

/** Deret penjualan harian, hari kosong diisi nol. Dipakai model DSS. */
function es_deret_harian(PDO $pdo, string $dari, string $sampai, ?int $idProduk = null): array
{
    $sql = "SELECT DATE(t.tanggal_transaksi) AS tanggal, SUM(d.jumlah) AS qty
            FROM detail_transaksi d
            JOIN transaksi t ON t.id_transaksi = d.id_transaksi
            WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?";
    $params = [MIS_STATUS_BATAL, $dari, $sampai];

    if ($idProduk !== null) {
        $sql .= " AND d.id_produk = ?";
        $params[] = $idProduk;
    }
    $sql .= " GROUP BY DATE(t.tanggal_transaksi)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $peta = [];
    foreach ($stmt->fetchAll() as $r) {
        $peta[$r["tanggal"]] = (float) $r["qty"];
    }

    $deret = [];
    $kursor = strtotime($dari);
    while ($kursor <= strtotime($sampai)) {
        $deret[] = $peta[date("Y-m-d", $kursor)] ?? 0.0;
        $kursor = strtotime("+1 day", $kursor);
    }

    return $deret;
}

/** Ambil seluruh basis pengetahuan sekaligus. */
function es_basis(PDO $pdo): array
{
    $gejala = [];
    foreach ($pdo->query("SELECT * FROM es_gejala ORDER BY kode") as $g) {
        $gejala[$g["kode"]] = $g;
    }

    $diagnosa = [];
    foreach ($pdo->query(
        "SELECT d.*, p.slug AS slug_panduan, p.judul AS judul_panduan, p.status AS status_panduan
         FROM es_diagnosa d LEFT JOIN pengetahuan p ON p.id_pengetahuan = d.id_pengetahuan
         ORDER BY FIELD(d.tingkat,'kritis','perhatian','info'), d.kode"
    ) as $d) {
        $diagnosa[$d["kode"]] = $d;
    }

    $aturan = $pdo->query("SELECT * FROM es_aturan ORDER BY kode_diagnosa, cf_pakar DESC")->fetchAll();

    return ["gejala" => $gejala, "diagnosa" => $diagnosa, "aturan" => $aturan];
}

/** Bentuk satu kesimpulan lengkap dengan penjelasannya. */
function es_bentuk_kesimpulan(array $d, float $cf, array $jejak, array $gejala): array
{
    $keyakinan = es_tingkat_keyakinan($cf);

    return [
        "kode"       => $d["kode"],
        "nama"       => $d["nama"],
        "tingkat"    => $d["tingkat"],
        "penjelasan" => $d["penjelasan"],
        "saran"      => $d["saran"],
        "cf"         => round($cf, 3),
        "keyakinan"  => $keyakinan,
        "panduan"    => $d["slug_panduan"] ?? null
            ? [
                "slug"   => $d["slug_panduan"],
                "judul"  => $d["judul_panduan"],
                "status" => $d["status_panduan"],
            ]
            : null,
        "tautan_panel" => $d["tautan_panel"],
        // Rantai penalaran: inilah yang membedakan sistem pakar dari
        // tebakan. Tiap langkah bisa ditelusuri ulang.
        "penalaran" => array_map(static function (array $j) use ($gejala): array {
            $g = $gejala[$j["kode_gejala"]] ?? null;
            return [
                "kode_gejala" => $j["kode_gejala"],
                "gejala"      => $g["nama"] ?? $j["kode_gejala"],
                "lapisan"     => $g["lapisan"] ?? "-",
                "cf_fakta"    => $j["cf_fakta"],
                "cf_pakar"    => $j["cf_pakar"],
                "cf_aturan"   => $j["cf_aturan"],
                "cf_sebelum"  => $j["cf_sebelum"],
                "cf_sesudah"  => $j["cf_sesudah"],
            ];
        }, $jejak),
    ];
}

/* ===================================================================
 *  TABEL PENUNJANG
 * =================================================================== */

/**
 * Buat tabel basis pengetahuan kalau belum ada.
 *
 * Aturan sengaja disimpan di database, bukan ditulis di dalam kode. Itu
 * syarat sebuah sistem pakar: pakarnya harus bisa menambah dan mengoreksi
 * aturan tanpa menyentuh program.
 */
function pastikan_tabel_es(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS es_gejala (
            kode        VARCHAR(10)  PRIMARY KEY,
            nama        VARCHAR(160) NOT NULL,
            pertanyaan  VARCHAR(255) DEFAULT NULL,
            lapisan     VARCHAR(10)  NOT NULL DEFAULT 'TANYA',
            keterangan  VARCHAR(255) DEFAULT NULL,
            INDEX idx_es_gejala_lapisan (lapisan)
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS es_diagnosa (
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
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS es_aturan (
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
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS es_konsultasi (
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
        ) ENGINE=InnoDB"
    );
}
