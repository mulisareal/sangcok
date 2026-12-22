<?php
/**
 * ENDPOINT: /api/dss.php   -  Sistem Pendukung Keputusan (DSS)
 *
 * Lapisan ini berdiri di atas data yang sama dengan MIS, tapi tujuannya
 * berbeda. MIS melaporkan apa yang terjadi. DSS menjalankan model di atas
 * data itu untuk menjawab pertanyaan yang jawabannya belum pasti, lalu
 * menyodorkan beberapa pilihan beserta akibat masing-masing.
 *
 *   GET  ?action=peramalan    -> ramalan permintaan + perbandingan 5 metode
 *   GET  ?action=pengadaan    -> kapan & berapa harus pesan stok (EOQ, ROP)
 *   GET  ?action=saw          -> INTI DSS: pembobotan SAW lengkap tiap langkahnya
 *                                ?keputusan=produk|pegawai, coba bobot: b_<kode>=persen
 *   POST ?action=kriteria_simpan -> simpan bobot kriteria { keputusan, bobot: {kode: persen} }
 *   POST ?action=kriteria_reset  -> kembalikan bobot ke nilai awal { keputusan }
 *   GET  ?action=simulasi     -> what-if perubahan harga terhadap laba
 *   GET  ?action=impas        -> titik impas dan jarak ke sana
 *   GET  ?action=ringkasan    -> gabungan semua model jadi daftar tindakan
 *
 *   GET  ?action=parameter        -> lihat asumsi model
 *   POST ?action=parameter_simpan -> ubah asumsi model
 *   POST ?action=parameter_reset  -> kembalikan ke nilai awal
 *
 *   GET  ?action=skenario         -> daftar simulasi tersimpan
 *   POST ?action=skenario_simpan  -> simpan satu simulasi
 *   POST ?action=skenario_hapus   -> hapus simulasi
 *
 * Semua untuk manager ke atas, sama seperti MIS.
 */

require __DIR__ . "/bootstrap.php";

$pdo  = db();
$saya = wajib_minimal("manager");

pastikan_tabel_dss($pdo);

$action    = strtolower(teks("action", "ringkasan"));
$parameter = dss_parameter($pdo);

/* Rentang data yang dipakai model, mengikuti asumsi hari_analisis. */
$hariAnalisis = max(14, (int) $parameter["hari_analisis"]);
$dari   = teks("dari", date("Y-m-d", strtotime("-" . ($hariAnalisis - 1) . " day")));
$sampai = teks("sampai", date("Y-m-d"));

if (!strtotime($dari) || !strtotime($sampai)) {
    gagal("Format tanggal harus YYYY-MM-DD.");
}
if (strtotime($dari) > strtotime($sampai)) {
    [$dari, $sampai] = [$sampai, $dari];
}

$jumlahHari = (int) ((strtotime($sampai) - strtotime($dari)) / 86400) + 1;

$periode = [
    "dari" => $dari,
    "sampai" => $sampai,
    "hari" => $jumlahHari,
];

/* ===================================================================
 *  PENGAMBIL DATA BERSAMA
 * =================================================================== */

/**
 * Deret permintaan harian satu produk, hari tanpa penjualan diisi nol.
 * Nol itu penting: kalau dilewati, model akan mengira permintaannya
 * lebih tinggi daripada kenyataan.
 */
function dss_deret_produk(PDO $pdo, ?int $idProduk, string $dari, string $sampai): array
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
    $tanggal = [];
    $kursor = strtotime($dari);
    $akhir  = strtotime($sampai);

    while ($kursor <= $akhir) {
        $t = date("Y-m-d", $kursor);
        $deret[] = $peta[$t] ?? 0.0;
        $tanggal[] = $t;
        $kursor = strtotime("+1 day", $kursor);
    }

    return ["nilai" => $deret, "tanggal" => $tanggal];
}

/**
 * Kapan transaksi terakhir tercatat, dan sudah berapa hari lalu.
 *
 * Model peramalan membaca beberapa hari terakhir. Kalau tidak ada
 * transaksi yang masuk belakangan ini, ramalannya jatuh ke nol. Angka itu
 * benar menurut datanya, tapi menyesatkan kalau pembaca tidak diberi tahu
 * bahwa datanya memang belum diperbarui.
 */
function dss_kesegaran_data(PDO $pdo): array
{
    $terakhir = $pdo->prepare(
        "SELECT MAX(DATE(tanggal_transaksi)) FROM transaksi WHERE status_transaksi <> ?"
    );
    $terakhir->execute([MIS_STATUS_BATAL]);
    $tanggal = $terakhir->fetchColumn();

    if (!$tanggal) {
        return ["tanggal" => null, "umur_hari" => null, "basi" => true];
    }

    $umur = (int) floor((strtotime(date("Y-m-d")) - strtotime($tanggal)) / 86400);

    return [
        "tanggal"   => $tanggal,
        "umur_hari" => $umur,
        // Dianggap basi kalau sudah lewat separuh minggu, karena rata-rata
        // bergerak 7 hari sudah mulai didominasi nol di titik itu.
        "basi"      => $umur > 3,
    ];
}

/** Data pokok tiap produk pada rentang terpilih. */
function dss_data_produk(PDO $pdo, string $dari, string $sampai): array
{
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
         WHERE p.is_aktif = 1
         GROUP BY p.id_produk, p.nama_produk, p.varian_rasa, p.harga, p.harga_modal,
                  p.stok, p.stok_minimum, p.is_aktif, kategori
         ORDER BY omzet DESC"
    );
    $stmt->execute([MIS_STATUS_BATAL, $dari, $sampai]);

    return $stmt->fetchAll();
}

/* ===================================================================
 *  1. PERAMALAN PERMINTAAN
 * =================================================================== */
if ($action === "peramalan") {
    $idProduk = angka("produk", 0) ?: null;
    $majuHari = max(1, min(30, angka("maju", 7)));

    $deret = dss_deret_produk($pdo, $idProduk, $dari, $sampai);
    $hasil = dss_bandingkan_peramalan($deret["nilai"], $majuHari);

    $namaProduk = "Semua produk";
    if ($idProduk) {
        $stmt = $pdo->prepare("SELECT nama_produk FROM produk WHERE id_produk = ?");
        $stmt->execute([$idProduk]);
        $namaProduk = $stmt->fetchColumn() ?: "Produk tidak dikenal";
    }

    // Riwayat ikut dikirim supaya frontend bisa menggambar garis aktual
    // dan garis ramalan dalam satu grafik.
    $riwayat = [];
    foreach ($deret["tanggal"] as $i => $t) {
        $riwayat[] = [
            "tanggal" => $t,
            "label"   => date("d/m", strtotime($t)),
            "aktual"  => $deret["nilai"][$i],
        ];
    }

    sukses([
        "periode"  => $periode,
        "kesegaran" => dss_kesegaran_data($pdo),
        "produk"   => ["id" => $idProduk, "nama" => $namaProduk],
        "riwayat"  => $riwayat,
        "peramalan" => $hasil,
        "daftar_produk" => $pdo->query(
            "SELECT id_produk AS id, nama_produk AS nama FROM produk WHERE is_aktif = 1 ORDER BY nama_produk"
        )->fetchAll(),
    ]);
}

/* ===================================================================
 *  2. SARAN PENGADAAN STOK
 * =================================================================== */
if ($action === "pengadaan") {
    $produk = dss_data_produk($pdo, $dari, $sampai);
    $daftar = [];

    foreach ($produk as $p) {
        $idProduk = (int) $p["id_produk"];
        $deret = dss_deret_produk($pdo, $idProduk, $dari, $sampai);

        $permintaanHarian = array_sum($deret["nilai"]) / max(1, count($deret["nilai"]));
        $simpangan = dss_simpangan_baku($deret["nilai"]);

        $saran = dss_saran_pengadaan(
            $permintaanHarian,
            $simpangan,
            (int) $p["stok"],
            (float) $p["harga_modal"],
            $parameter
        );

        $daftar[] = array_merge([
            "id"           => $idProduk,
            "nama"         => $p["nama_produk"],
            "kategori"     => $p["kategori"],
            "stok"         => (int) $p["stok"],
            "stok_minimum" => (int) $p["stok_minimum"],
            "harga_modal"  => (int) round((float) $p["harga_modal"]),
            "terjual"      => (int) $p["qty"],
        ], $saran);
    }

    // Urut dari yang paling genting.
    $bobotTingkat = ["kritis" => 4, "segera" => 3, "aman" => 2, "tidak_bergerak" => 1];
    usort($daftar, static function (array $a, array $b) use ($bobotTingkat): int {
        $selisih = $bobotTingkat[$b["tingkat"]] <=> $bobotTingkat[$a["tingkat"]];
        if ($selisih !== 0) {
            return $selisih;
        }
        return ($a["hari_sampai_habis"] ?? 9999) <=> ($b["hari_sampai_habis"] ?? 9999);
    });

    $perluPesan = array_values(array_filter($daftar, static fn($d) => $d["jumlah_disarankan"] > 0));

    sukses([
        "periode"   => $periode,
        "parameter" => [
            "lead_time_hari"      => $parameter["lead_time_hari"],
            "tingkat_layanan"     => $parameter["tingkat_layanan"],
            "nilai_z"             => dss_nilai_z($parameter["tingkat_layanan"]),
            "biaya_pesan"         => (int) $parameter["biaya_pesan"],
            "biaya_simpan_persen" => $parameter["biaya_simpan_persen"],
        ],
        "produk"    => $daftar,
        "ringkasan" => [
            "total_produk"     => count($daftar),
            "kritis"           => count(array_filter($daftar, static fn($d) => $d["tingkat"] === "kritis")),
            "segera"           => count(array_filter($daftar, static fn($d) => $d["tingkat"] === "segera")),
            "aman"             => count(array_filter($daftar, static fn($d) => $d["tingkat"] === "aman")),
            "tidak_bergerak"   => count(array_filter($daftar, static fn($d) => $d["tingkat"] === "tidak_bergerak")),
            "produk_perlu_pesan" => count($perluPesan),
            "total_biaya_pengadaan" => array_sum(array_column($perluPesan, "biaya_pengadaan")),
        ],
    ]);
}

/* ===================================================================
 *  3. PEMBOBOTAN SAW  -  INTI DSS
 *     ?action=saw&keputusan=produk|pegawai
 *     Bobot tersimpan dibaca dari tabel dss_kriteria. Untuk mencoba
 *     bobot lain tanpa menyimpan, kirim b_<kode>=<persen>.
 * =================================================================== */

/**
 * Alternatif keputusan "pegawai": nilai tiap kriteria kinerja per orang.
 * Sumbernya jejak kerja yang sudah tercatat sendiri oleh sistem, bukan
 * penilaian subjektif: siapa menangani pesanan, siapa memverifikasi
 * pembayaran, dan siapa menulis panduan yang disetujui.
 */
function dss_data_pegawai(PDO $pdo, string $dari, string $sampai): array
{
    $stmt = $pdo->prepare(
        "SELECT u.id_pengguna, u.nama_lengkap, u.role,
                COUNT(t.id_transaksi) AS ditangani,
                COALESCE(SUM(t.status_transaksi = 'selesai'), 0) AS selesai,
                COALESCE(SUM(t.status_transaksi = 'dibatalkan'), 0) AS batal,
                AVG(CASE WHEN t.status_transaksi = 'selesai' AND t.waktu_selesai IS NOT NULL
                    THEN TIMESTAMPDIFF(MINUTE, t.tanggal_transaksi, t.waktu_selesai) / 60 END) AS rata_jam
         FROM pengguna u
         LEFT JOIN transaksi t ON t.ditangani_oleh = u.id_pengguna
              AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         WHERE u.role IN ('staff','manager') AND u.status_akun = 'aktif'
         GROUP BY u.id_pengguna, u.nama_lengkap, u.role
         ORDER BY u.id_pengguna"
    );
    $stmt->execute([$dari, $sampai]);
    $pegawai = $stmt->fetchAll();

    $verif = $pdo->prepare(
        "SELECT p.diverifikasi_oleh AS id, COUNT(*) AS n
         FROM pembayaran p JOIN transaksi t ON t.id_transaksi = p.id_transaksi
         WHERE p.diverifikasi_oleh IS NOT NULL AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY p.diverifikasi_oleh"
    );
    $verif->execute([$dari, $sampai]);
    $petaVerif = array_column($verif->fetchAll(), "n", "id");

    // Panduan dihitung pada tanggal admin menyetujuinya.
    $panduan = $pdo->prepare(
        "SELECT dibuat_oleh AS id, COUNT(*) AS n FROM pengetahuan
         WHERE status IN ('terbit','internal') AND dibuat_oleh IS NOT NULL
           AND DATE(COALESCE(waktu_diputus, waktu_dibuat)) BETWEEN ? AND ?
         GROUP BY dibuat_oleh"
    );
    $panduan->execute([$dari, $sampai]);
    $petaPanduan = array_column($panduan->fetchAll(), "n", "id");

    $hasil = [];
    foreach ($pegawai as $p) {
        $id = (int) $p["id_pengguna"];
        $n = (int) $p["ditangani"];

        $hasil[] = [
            "id"            => $id,
            "nama"          => $p["nama_lengkap"],
            "sub"           => label_peran($p["role"]),
            "ditangani"     => $n,
            // Tanpa pesanan, rasio dan lama penyelesaian memang tidak ada.
            "rasio_selesai" => $n > 0 ? round(((int) $p["selesai"] / $n) * 100, 1) : null,
            "rata_jam"      => $p["rata_jam"] !== null ? round((float) $p["rata_jam"], 1) : null,
            "verifikasi"    => (int) ($petaVerif[$id] ?? 0),
            "tanpa_batal"   => $n > 0 ? round((1 - (int) $p["batal"] / $n) * 100, 1) : null,
            "panduan"       => (int) ($petaPanduan[$id] ?? 0),
        ];
    }

    return $hasil;
}

/** Alternatif keputusan "produk". */
function dss_alternatif_produk(PDO $pdo, string $dari, string $sampai): array
{
    $hasil = [];

    foreach (dss_data_produk($pdo, $dari, $sampai) as $p) {
        $harga = (float) $p["harga"];
        $modal = (float) $p["harga_modal"];
        $qty   = (int) $p["qty"];
        $stok  = (int) $p["stok"];

        $hasil[] = [
            "id"               => (int) $p["id_produk"],
            "nama"             => $p["nama_produk"],
            "sub"              => $p["kategori"],
            "harga"            => (int) round($harga),
            "stok"             => $stok,
            "volume"           => $qty,
            "margin_persen"    => $harga > 0 ? round((($harga - $modal) / $harga) * 100, 1) : 0.0,
            "kontribusi_omzet" => (int) round((float) $p["omzet"]),
            // Perputaran = unit terjual dibanding stok yang dipegang.
            "perputaran"       => round($stok > 0 ? $qty / $stok : ($qty > 0 ? $qty : 0), 3),
            "laba"             => (int) round((float) $p["laba"]),
        ];
    }

    // Kode A1, A2, ... mengikuti urutan id supaya tidak ikut berubah
    // tiap kali bobot digeser.
    usort($hasil, static fn(array $a, array $b): int => $a["id"] <=> $b["id"]);

    return $hasil;
}

/** Kriteria yang paling menarik turun skor satu alternatif. */
function dss_kelemahan(array $rincian, array $kriteria): ?array
{
    $terlemah = null;
    foreach ($rincian as $kode => $r) {
        if ($r["bobot"] <= 0) {
            continue;
        }
        // Kehilangan = bagian bobot yang tidak berhasil diraih.
        $hilang = $r["bobot"] - $r["sumbangan"];
        if ($terlemah === null || $hilang > $terlemah["hilang"]) {
            $terlemah = ["kode" => $kode, "label" => $kriteria[$kode]["label"], "hilang" => round($hilang, 4)];
        }
    }

    return $terlemah && $terlemah["hilang"] > 0.0001 ? $terlemah : null;
}

if ($action === "saw") {
    $keputusan = strtolower(teks("keputusan", "produk"));
    if (!isset(DSS_KRITERIA_AWAL[$keputusan])) {
        gagal("Keputusan tidak dikenal: $keputusan. Pilih produk atau pegawai.");
    }

    $kriteria = dss_kriteria($pdo, $keputusan);
    $info = DSS_KRITERIA_AWAL[$keputusan];

    // Bobot coba-coba dari layar, belum disimpan.
    $dicoba = false;
    foreach ($kriteria as $kode => $k) {
        $coba = input("b_$kode");
        $kriteria[$kode]["bobot_tersimpan"] = $k["bobot"];
        if ($coba !== null && $coba !== "") {
            $nilai = (float) $coba;
            if ($nilai < 0 || $nilai > 100) {
                gagal("Bobot " . $k["label"] . " harus antara 0 dan 100.");
            }
            if (abs($nilai - $k["bobot"]) > 0.001) {
                $dicoba = true;
            }
            $kriteria[$kode]["bobot"] = $nilai;
        }
    }

    if (array_sum(array_column($kriteria, "bobot")) <= 0) {
        gagal("Setidaknya satu kriteria harus punya bobot di atas nol.");
    }

    $alternatif = $keputusan === "pegawai"
        ? dss_data_pegawai($pdo, $dari, $sampai)
        : dss_alternatif_produk($pdo, $dari, $sampai);

    foreach ($alternatif as $i => $_) {
        $alternatif[$i]["a"] = "A" . ($i + 1);
    }

    $hitung = dss_saw_hitung($alternatif, $kriteria);
    $hasil = $hitung["hasil"];
    $jumlah = count($hasil);

    // Terjemahkan peringkat jadi golongan dan saran tindakan.
    $hasil = array_map(static function (array $h) use ($jumlah, $keputusan, $kriteria): array {
        $posisi = $h["peringkat"] / max(1, $jumlah);
        $lemah = dss_kelemahan($h["rincian_kriteria"], $kriteria);
        $h["kelemahan"] = $lemah;

        if ($keputusan === "pegawai") {
            if ($h["peringkat"] === 1) {
                $h["golongan"] = "terbaik";
                $h["tindakan"] = "Pegawai terbaik pada rentang ini. Layak diberi penghargaan atau bonus.";
            } elseif ($h["skor"] >= 0.6) {
                // Dinilai dari besarnya V, bukan posisi: di tim kecil,
                // peringkat dua dari tiga belum tentu berarti kinerjanya buruk.
                $h["golongan"] = "baik";
                $h["tindakan"] = "Kinerja baik"
                    . ($lemah ? ". Masih bisa ditingkatkan pada " . mb_strtolower($lemah["label"]) : "") . ".";
            } else {
                $h["golongan"] = "dibina";
                $h["tindakan"] = "Perlu pembinaan"
                    . ($lemah ? ", terutama pada " . mb_strtolower($lemah["label"]) : "") . ".";
            }
            return $h;
        }

        if ($posisi <= 0.3) {
            $h["golongan"] = "andalan";
            $h["tindakan"] = "Jaga ketersediaan stoknya dan jadikan produk utama saat promosi.";
        } elseif ($posisi <= 0.7) {
            $h["golongan"] = "pendukung";
            $h["tindakan"] = "Pertahankan. Coba dipaketkan dengan produk andalan untuk menaikkan nilainya.";
        } else {
            $h["golongan"] = "tinjau";
            $h["tindakan"] = $h["volume"] === 0
                ? "Belum terjual sama sekali pada rentang ini. Pertimbangkan dihentikan sementara."
                : "Sumbangannya kecil. Tinjau harga, kemasan, atau pertimbangkan dikurangi.";
        }
        return $h;
    }, $hasil);

    // Matriks X, R, dan V ditampilkan berurutan A1..An, bukan urutan peringkat.
    $urutA = $hasil;
    usort($urutA, static fn(array $x, array $y): int =>
        (int) substr($x["a"], 1) <=> (int) substr($y["a"], 1));

    $terbaik = $hasil[0] ?? null;
    $kesimpulan = null;
    if ($terbaik) {
        $kedua = $hasil[1] ?? null;
        $kesimpulan = "Dengan bobot " . ($dicoba ? "yang sedang dicoba" : "yang ditetapkan")
            . ", alternatif terbaik adalah " . $terbaik["a"] . " (" . $terbaik["nama"] . ") dengan nilai preferensi V = "
            . number_format($terbaik["skor"], 4, ",", ".")
            . ($kedua
                ? ", unggul " . number_format($terbaik["skor"] - $kedua["skor"], 4, ",", ".")
                    . " dari peringkat kedua " . $kedua["a"] . " (" . $kedua["nama"] . ")."
                : ".");
    }

    $terakhirDiubah = null;
    foreach ($kriteria as $k) {
        if ($k["waktu_diubah"] && (!$terakhirDiubah || $k["waktu_diubah"] > $terakhirDiubah["waktu"])) {
            $terakhirDiubah = ["waktu" => $k["waktu_diubah"], "oleh" => $k["diubah_oleh"]];
        }
    }

    sukses([
        "periode"   => $periode,
        "keputusan" => [
            "kode"       => $keputusan,
            "judul"      => $info["judul"],
            "pertanyaan" => $info["pertanyaan"],
            "alternatif" => $info["alternatif"],
        ],
        "kriteria" => array_values(array_map(static fn(array $k): array => [
            "c"               => $k["c"],
            "kode"            => $k["kode"],
            "label"           => $k["label"],
            "jenis"           => $k["jenis"],
            "satuan"          => $k["satuan"],
            "keterangan"      => $k["keterangan"],
            "bobot"           => round($k["bobot"], 2),
            "bobot_tersimpan" => round($k["bobot_tersimpan"], 2),
            "bobot_awal"      => round($k["bobot_awal"], 2),
            "w"               => round($hitung["pembagi"][$k["kode"]]["w"] ?? 0, 4),
            "maks"            => round($hitung["pembagi"][$k["kode"]]["maks"] ?? 0, 2),
            "min"             => round($hitung["pembagi"][$k["kode"]]["min"] ?? 0, 2),
            "rumus"           => $k["jenis"] === "cost" ? "min / x" : "x / max",
        ], $kriteria)),
        "total_bobot" => round(array_sum(array_column($kriteria, "bobot")), 2),
        "dicoba"      => $dicoba,
        "terakhir_diubah" => $terakhirDiubah,
        "matriks"     => array_map(static fn(array $h): array => [
            "a"       => $h["a"],
            "id"      => $h["id"],
            "nama"    => $h["nama"],
            "sub"     => $h["sub"],
            "rincian" => $h["rincian_kriteria"],
            "skor"    => $h["skor"],
            "peringkat" => $h["peringkat"],
        ], $urutA),
        "peringkat" => array_map(static function (array $h): array {
            unset($h["rincian_kriteria"]);
            return $h;
        }, $hasil),
        "kesimpulan" => $kesimpulan,
        "metode" => [
            "nama" => "Simple Additive Weighting (SAW)",
            "cara" => "Bobot dinormalisasi jadi W = w / Σw. Nilai tiap kriteria dinormalisasi jadi r (benefit: x / max, cost: min / x). Nilai preferensi V = Σ (W × r), lalu diurutkan dari yang terbesar.",
        ],
    ]);
}

if ($action === "kriteria_simpan") {
    wajib_method("POST");

    $keputusan = strtolower(teks("keputusan"));
    if (!isset(DSS_KRITERIA_AWAL[$keputusan])) {
        gagal("Keputusan tidak dikenal.");
    }

    $bobot = input("bobot");
    if (!is_array($bobot)) {
        gagal("Kirim bobot dalam bentuk { kode: persen }.");
    }

    $kriteria = DSS_KRITERIA_AWAL[$keputusan]["kriteria"];
    $baru = [];
    foreach ($kriteria as $kode => $k) {
        if (!isset($bobot[$kode]) || !is_numeric($bobot[$kode])) {
            gagal("Bobot " . $k["label"] . " belum diisi.");
        }
        $nilai = round((float) $bobot[$kode], 2);
        if ($nilai < 0 || $nilai > 100) {
            gagal("Bobot " . $k["label"] . " harus antara 0 dan 100.");
        }
        $baru[$kode] = $nilai;
    }

    // Bobot tersimpan wajib berjumlah 100% supaya mudah dibaca dan
    // dipertanggungjawabkan. Bobot coba-coba di layar boleh bebas.
    $total = array_sum($baru);
    if (abs($total - 100) > 0.01) {
        gagal("Jumlah bobot harus 100%, sekarang " . rtrim(rtrim(number_format($total, 2, ",", "."), "0"), ",") . "%.");
    }

    $ubah = $pdo->prepare(
        "UPDATE dss_kriteria SET bobot = ?, diubah_oleh = ? WHERE keputusan = ? AND kode = ?"
    );
    foreach ($baru as $kode => $nilai) {
        $ubah->execute([$nilai, $saya["id"], $keputusan, $kode]);
    }

    sukses(["bobot" => $baru], "Bobot " . DSS_KRITERIA_AWAL[$keputusan]["judul"] . " disimpan.");
}

if ($action === "kriteria_reset") {
    wajib_method("POST");

    $keputusan = strtolower(teks("keputusan"));
    if (!isset(DSS_KRITERIA_AWAL[$keputusan])) {
        gagal("Keputusan tidak dikenal.");
    }

    $ubah = $pdo->prepare(
        "UPDATE dss_kriteria SET bobot = ?, diubah_oleh = ? WHERE keputusan = ? AND kode = ?"
    );
    foreach (DSS_KRITERIA_AWAL[$keputusan]["kriteria"] as $kode => $k) {
        $ubah->execute([$k["bobot"], $saya["id"], $keputusan, $kode]);
    }

    sukses([], "Bobot " . DSS_KRITERIA_AWAL[$keputusan]["judul"] . " dikembalikan ke nilai awal.");
}

/* ===================================================================
 *  4. SIMULASI HARGA (WHAT-IF)
 * =================================================================== */
if ($action === "simulasi") {
    $idProduk = angka("produk", 0) ?: null;
    $elastisitas = (float) input("elastisitas", $parameter["elastisitas_harga"]);

    if ($elastisitas > 0) {
        gagal("Elastisitas harga biasanya bernilai negatif, karena harga naik membuat permintaan turun.");
    }

    // Daftar perubahan harga yang disimulasikan. Bisa diganti pemanggil.
    $daftarUbah = teks("ubah");
    $persenUji = $daftarUbah !== ""
        ? array_map("floatval", array_filter(explode(",", $daftarUbah), static fn($x) => trim($x) !== ""))
        : [-20, -15, -10, -5, 0, 5, 10, 15, 20];

    if (count($persenUji) > 20) {
        gagal("Maksimal 20 pilihan perubahan harga dalam satu simulasi.");
    }

    if ($idProduk) {
        $stmt = $pdo->prepare(
            "SELECT p.id_produk, p.nama_produk, p.harga, p.harga_modal,
                    COALESCE(SUM(CASE WHEN t.id_transaksi IS NOT NULL THEN d.jumlah END), 0) AS qty
             FROM produk p
             LEFT JOIN detail_transaksi d ON d.id_produk = p.id_produk
             LEFT JOIN transaksi t ON t.id_transaksi = d.id_transaksi
                  AND t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
             WHERE p.id_produk = ?
             GROUP BY p.id_produk, p.nama_produk, p.harga, p.harga_modal"
        );
        $stmt->execute([MIS_STATUS_BATAL, $dari, $sampai, $idProduk]);
        $p = $stmt->fetch();

        if (!$p) {
            gagal("Produk tidak ditemukan.", 404);
        }

        $nama   = $p["nama_produk"];
        $harga  = (float) $p["harga"];
        $modal  = (float) $p["harga_modal"];
        $volume = (float) $p["qty"];
    } else {
        // Tanpa produk tertentu, simulasi dijalankan pada rata-rata
        // tertimbang seluruh katalog.
        $r = $pdo->prepare(
            "SELECT COALESCE(SUM(d.jumlah), 0) AS qty,
                    COALESCE(SUM(d.subtotal), 0) AS omzet,
                    COALESCE(SUM(d.jumlah * p.harga_modal), 0) AS modal
             FROM detail_transaksi d
             JOIN transaksi t ON t.id_transaksi = d.id_transaksi
             JOIN produk p    ON p.id_produk = d.id_produk
             WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
        );
        $r->execute([MIS_STATUS_BATAL, $dari, $sampai]);
        $t = $r->fetch();

        $volume = (float) $t["qty"];
        $harga  = $volume > 0 ? (float) $t["omzet"] / $volume : 0.0;
        $modal  = $volume > 0 ? (float) $t["modal"] / $volume : 0.0;
        $nama   = "Seluruh katalog (rata-rata tertimbang)";
    }

    if ($volume <= 0) {
        gagal("Belum ada penjualan pada rentang ini, jadi simulasi harga tidak punya dasar hitungan.");
    }

    $skenario = [];
    foreach ($persenUji as $persen) {
        $skenario[] = dss_simulasi_harga($harga, $modal, $volume, (float) $persen, $elastisitas);
    }

    // Pilihan terbaik = laba paling besar.
    $terbaik = null;
    foreach ($skenario as $s) {
        if ($terbaik === null || $s["laba_baru"] > $terbaik["laba_baru"]) {
            $terbaik = $s;
        }
    }

    $sekarang = null;
    foreach ($skenario as $s) {
        if (abs($s["persen_ubah_harga"]) < 0.001) {
            $sekarang = $s;
        }
    }

    /*
     * Titik optimum dihitung dari rumus, bukan dicari dengan mencoba satu
     * per satu. Tanpa ini, jawabannya cuma "terbaik di antara yang dicoba",
     * yang menyesatkan kalau pilihan terbaik jatuh tepat di ujung daftar.
     */
    $persenOptimal = dss_harga_optimal($harga, $modal, $elastisitas);
    $optimal = null;

    if ($persenOptimal !== null) {
        $optimal = dss_simulasi_harga($harga, $modal, $volume, $persenOptimal, $elastisitas);
    }

    // Tandai kalau pilihan terbaik dari daftar ternyata mentok di ujung,
    // karena artinya rentang yang diuji kependekan.
    $nilaiUji = array_column($skenario, "persen_ubah_harga");
    $mentokDiUjung = $terbaik !== null && !empty($nilaiUji)
        && (abs($terbaik["persen_ubah_harga"] - max($nilaiUji)) < 0.001
            || abs($terbaik["persen_ubah_harga"] - min($nilaiUji)) < 0.001);

    sukses([
        "periode" => $periode,
        "dasar"   => [
            "produk"      => $nama,
            "id_produk"   => $idProduk,
            "harga"       => (int) round($harga),
            "harga_modal" => (int) round($modal),
            "volume"      => round($volume, 1),
            "elastisitas" => $elastisitas,
        ],
        "penjelasan_model" =>
            "Perubahan permintaan diperkirakan dari elastisitas harga: setiap kenaikan harga 1% "
            . "diperkirakan menurunkan permintaan " . abs($elastisitas) . "%. Angkanya perkiraan, "
            . "gunanya membandingkan pilihan secara berdampingan, bukan menebak hasil pasti. "
            . "Model ini juga menganggap elastisitasnya tetap pada semua tingkat harga, padahal "
            . "kenyataannya kenaikan yang terlalu jauh bisa membuat pembeli pindah sama sekali. "
            . "Pakai hasilnya sebagai bahan pertimbangan, bukan keputusan akhir.",
        "skenario" => $skenario,
        "terbaik"  => $terbaik,
        "sekarang" => $sekarang,
        "optimal"  => $optimal,
        "mentok_di_ujung" => $mentokDiUjung,
        "saran"    => $optimal && $sekarang
            ? "Laba tertinggi diperkirakan pada perubahan harga "
                . ($optimal["persen_ubah_harga"] > 0 ? "+" : "")
                . round($optimal["persen_ubah_harga"], 1) . "% (sekitar Rp"
                . number_format($optimal["harga_baru"], 0, ",", ".")
                . "), dengan tambahan laba Rp"
                . number_format($optimal["laba_baru"] - $sekarang["laba_baru"], 0, ",", ".")
                . " dibanding harga sekarang."
                . ($mentokDiUjung
                    ? " Pilihan terbaik dari daftar yang diuji jatuh tepat di ujung rentang, jadi"
                        . " angka optimum di atas lebih bisa dipegang daripada daftar itu."
                    : "")
            : "Elastisitas yang dipakai tidak memungkinkan mencari titik optimum.",
    ]);
}

/* ===================================================================
 *  5. TITIK IMPAS
 * =================================================================== */
if ($action === "impas") {
    $biayaTetap = (float) input("biaya_tetap", $parameter["biaya_tetap_bulanan"]);

    if ($biayaTetap < 0) {
        gagal("Biaya tetap tidak boleh negatif.");
    }

    $r = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah), 0) AS qty,
                COALESCE(SUM(d.subtotal), 0) AS omzet,
                COALESCE(SUM(d.jumlah * p.harga_modal), 0) AS modal
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p    ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
    );
    $r->execute([MIS_STATUS_BATAL, $dari, $sampai]);
    $t = $r->fetch();

    $volume = (float) $t["qty"];
    $hargaRata = $volume > 0 ? (float) $t["omzet"] / $volume : 0.0;
    $modalRata = $volume > 0 ? (float) $t["modal"] / $volume : 0.0;

    // Biaya tetap disetarakan ke panjang rentang yang dianalisis,
    // supaya volume dan biaya dibandingkan pada satuan waktu yang sama.
    $biayaSetara = $biayaTetap * ($jumlahHari / 30);

    $hasil = dss_titik_impas($biayaSetara, $hargaRata, $modalRata, $volume);

    // Berapa hari lagi sampai impas kalau kecepatan jual tetap.
    $hariLagi = null;
    if (($hasil["tercapai"] ?? false) === false && isset($hasil["bep_unit"]) && $volume > 0) {
        $perHari = $volume / max(1, $jumlahHari);
        $kurang  = $hasil["bep_unit"] - $volume;
        $hariLagi = $perHari > 0 ? (int) ceil($kurang / $perHari) : null;
    }

    sukses([
        "periode" => $periode,
        "asumsi"  => [
            "biaya_tetap_bulanan" => (int) round($biayaTetap),
            "biaya_tetap_periode" => (int) round($biayaSetara),
            "harga_jual_rata"     => (int) round($hargaRata),
            "harga_modal_rata"    => (int) round($modalRata),
        ],
        "hasil"     => $hasil,
        "hari_lagi" => $hariLagi,
        "penjelasan_model" =>
            "Titik impas = biaya tetap dibagi margin kontribusi per unit. Biaya tetap bulanan "
            . "disetarakan dulu ke panjang rentang yang dipilih, supaya sebanding dengan volume penjualannya.",
    ]);
}

/* ===================================================================
 *  6. RINGKASAN KEPUTUSAN
 *     Gabungan seluruh model jadi satu daftar tindakan berurutan.
 * =================================================================== */
if ($action === "ringkasan") {
    $tindakan = [];

    /* ----------------------------------------- pengadaan mendesak */
    $produk = dss_data_produk($pdo, $dari, $sampai);
    $kritis = [];
    $totalBiaya = 0;

    foreach ($produk as $p) {
        $deret = dss_deret_produk($pdo, (int) $p["id_produk"], $dari, $sampai);
        $harian = array_sum($deret["nilai"]) / max(1, count($deret["nilai"]));
        $saran = dss_saran_pengadaan(
            $harian,
            dss_simpangan_baku($deret["nilai"]),
            (int) $p["stok"],
            (float) $p["harga_modal"],
            $parameter
        );

        if ($saran["tingkat"] === "kritis" && $saran["jumlah_disarankan"] > 0) {
            $kritis[] = [
                "nama"   => $p["nama_produk"],
                "stok"   => (int) $p["stok"],
                "pesan"  => $saran["jumlah_disarankan"],
                "biaya"  => $saran["biaya_pengadaan"],
                "habis_dalam_hari" => $saran["hari_sampai_habis"],
            ];
            $totalBiaya += $saran["biaya_pengadaan"];
        }
    }

    if ($kritis) {
        $tindakan[] = [
            "kode"     => "pengadaan_mendesak",
            "tingkat"  => "kritis",
            "judul"    => count($kritis) . " produk perlu dipesan ulang sekarang",
            "pesan"    => "Stoknya sudah menyentuh titik pesan. Kalau menunggu lebih lama, barang akan kosong "
                . "sebelum pesanan dari pemasok datang.",
            "tindakan" => "Pesan total " . array_sum(array_column($kritis, "pesan"))
                . " unit, perkiraan biaya Rp" . number_format($totalBiaya, 0, ",", ".") . ".",
            "data"     => $kritis,
        ];
    }

    /* -------------------------------------------- ramalan permintaan */
    $deretSemua = dss_deret_produk($pdo, null, $dari, $sampai);
    $ramalan = dss_bandingkan_peramalan($deretSemua["nilai"], 7);

    if ($ramalan["cukup_data"] && $ramalan["terpilih"]) {
        $mingguDepan = $ramalan["total_proyeksi"];
        $mingguLalu  = array_sum(array_slice($deretSemua["nilai"], -7));
        $arah = $mingguDepan > $mingguLalu * 1.05 ? "naik"
            : ($mingguDepan < $mingguLalu * 0.95 ? "turun" : "mendatar");

        $tindakan[] = [
            "kode"     => "ramalan_permintaan",
            "tingkat"  => $arah === "turun" ? "perhatian" : "info",
            "judul"    => "Permintaan 7 hari ke depan diperkirakan " . $arah,
            "pesan"    => "Perkiraan " . round($mingguDepan) . " unit, sedangkan 7 hari terakhir "
                . round($mingguLalu) . " unit. Metode terpilih: " . $ramalan["terpilih"]["nama"]
                . " (rata-rata meleset " . $ramalan["terpilih"]["ketepatan"]["mae"] . " unit per hari).",
            "tindakan" => $arah === "naik"
                ? "Siapkan stok lebih banyak dan pastikan staff cukup di hari ramai."
                : ($arah === "turun"
                    ? "Tahan dulu pengadaan yang tidak mendesak, dan pertimbangkan promosi."
                    : "Pertahankan pola pengadaan yang sekarang."),
            "data"     => ["perkiraan" => $mingguDepan, "minggu_lalu" => $mingguLalu],
        ];
    }

    /* ----------------------------------------------- produk ditinjau */
    $alternatif = [];
    foreach ($produk as $p) {
        $harga = (float) $p["harga"];
        $modal = (float) $p["harga_modal"];
        $qty = (int) $p["qty"];
        $stok = (int) $p["stok"];

        $alternatif[] = [
            "id" => (int) $p["id_produk"],
            "nama" => $p["nama_produk"],
            "volume" => $qty,
            "margin_persen" => $harga > 0 ? (($harga - $modal) / $harga) * 100 : 0,
            "kontribusi_omzet" => (float) $p["omzet"],
            "perputaran" => $stok > 0 ? $qty / $stok : $qty,
        ];
    }

    // Bobot yang sama dengan yang ditetapkan manajer di tab Pembobotan SAW.
    $peringkat = dss_saw($alternatif, dss_kriteria($pdo, "produk"));

    $terbawah = array_slice($peringkat, -3);
    $tidakLaku = array_values(array_filter($terbawah, static fn($p) => $p["volume"] === 0));

    if ($tidakLaku) {
        $tindakan[] = [
            "kode"     => "produk_ditinjau",
            "tingkat"  => "perhatian",
            "judul"    => count($tidakLaku) . " produk tidak terjual sama sekali",
            "pesan"    => "Produk ini menempati peringkat terbawah pada penilaian SAW dan belum terjual "
                . "satu unit pun pada rentang ini.",
            "tindakan" => "Pertimbangkan dipaketkan dengan produk andalan, diturunkan harganya, "
                . "atau dihentikan sementara supaya modal tidak mengendap.",
            "data"     => array_map(static fn($p) => ["nama" => $p["nama"], "skor" => $p["skor"]], $tidakLaku),
        ];
    }

    if ($peringkat) {
        $teratas = array_slice($peringkat, 0, 3);
        $tindakan[] = [
            "kode"     => "produk_andalan",
            "tingkat"  => "info",
            "judul"    => "Tiga produk dengan skor tertinggi",
            "pesan"    => "Dinilai dari gabungan volume, margin, sumbangan omzet, dan perputaran stok.",
            "tindakan" => "Jadikan produk utama saat promosi, dan jangan sampai stoknya kosong.",
            "data"     => array_map(static fn($p) => [
                "nama" => $p["nama"], "skor" => $p["skor"], "peringkat" => $p["peringkat"],
            ], $teratas),
        ];
    }

    /* ----------------------------------------------------- titik impas */
    $r = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah),0) qty, COALESCE(SUM(d.subtotal),0) omzet,
                COALESCE(SUM(d.jumlah * p.harga_modal),0) modal
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
    );
    $r->execute([MIS_STATUS_BATAL, $dari, $sampai]);
    $tot = $r->fetch();

    $volume = (float) $tot["qty"];
    if ($volume > 0) {
        $hargaRata = (float) $tot["omzet"] / $volume;
        $modalRata = (float) $tot["modal"] / $volume;
        $biayaSetara = $parameter["biaya_tetap_bulanan"] * ($jumlahHari / 30);
        $impas = dss_titik_impas($biayaSetara, $hargaRata, $modalRata, $volume);

        if (isset($impas["bep_unit"])) {
            $tindakan[] = [
                "kode"     => "titik_impas",
                "tingkat"  => $impas["tercapai"] ? "info" : "kritis",
                "judul"    => $impas["tercapai"]
                    ? "Titik impas sudah terlampaui"
                    : "Titik impas belum tercapai",
                "pesan"    => "Butuh " . number_format($impas["bep_unit"], 0, ",", ".")
                    . " unit untuk menutup biaya tetap, terjual "
                    . number_format($impas["volume_sekarang"], 0, ",", ".")
                    . " unit (" . $impas["capaian_persen"] . "%).",
                "tindakan" => $impas["tercapai"]
                    ? "Sisa penjualan di atas titik ini langsung jadi laba. Pertahankan."
                    : "Kurang " . number_format(abs($impas["selisih_unit"]), 0, ",", ".")
                        . " unit lagi. Dorong penjualan produk bermargin tinggi, atau tekan biaya tetap.",
                "data"     => $impas,
            ];
        }
    }

    // Urut dari yang paling mendesak.
    $bobot = ["kritis" => 3, "perhatian" => 2, "info" => 1];
    usort($tindakan, static fn($a, $b) => $bobot[$b["tingkat"]] <=> $bobot[$a["tingkat"]]);

    $hitung = ["kritis" => 0, "perhatian" => 0, "info" => 0];
    foreach ($tindakan as $t) {
        $hitung[$t["tingkat"]]++;
    }

    sukses([
        "periode"  => $periode,
        "kesegaran" => dss_kesegaran_data($pdo),
        "tindakan" => $tindakan,
        "ringkasan" => [
            "total"     => count($tindakan),
            "kritis"    => $hitung["kritis"],
            "perhatian" => $hitung["perhatian"],
            "info"      => $hitung["info"],
        ],
        "model_dipakai" => [
            "Peramalan permintaan (5 metode dibandingkan)",
            "Titik pesan & EOQ untuk pengadaan stok",
            "Simple Additive Weighting untuk peringkat produk",
            "Analisis titik impas",
        ],
    ]);
}

/* ===================================================================
 *  7. PARAMETER MODEL
 * =================================================================== */
if ($action === "parameter") {
    $daftar = $pdo->query(
        "SELECT p.*, u.nama_lengkap AS nama_pengubah
         FROM dss_parameter p LEFT JOIN pengguna u ON u.id_pengguna = p.diubah_oleh
         ORDER BY p.kode"
    )->fetchAll();

    sukses([
        "data" => array_map(static fn(array $p): array => [
            "kode"         => $p["kode"],
            "nilai"        => (float) $p["nilai"],
            "nilai_awal"   => (float) (DSS_PARAMETER_AWAL[$p["kode"]]["nilai"] ?? 0),
            "satuan"       => $p["satuan"],
            "label"        => $p["label"],
            "keterangan"   => $p["keterangan"],
            "diubah_oleh"  => $p["nama_pengubah"],
            "waktu_diubah" => $p["waktu_diubah"],
        ], $daftar),
        "catatan" => "Mengubah asumsi di sini langsung mengubah hasil semua model DSS. "
            . "Itu memang maksudnya: modelnya mengikuti pertimbangan kamu, bukan sebaliknya.",
    ]);
}

if ($action === "parameter_simpan") {
    wajib_method("POST");

    $kode  = teks("kode");
    $nilai = (float) input("nilai", 0);

    if (!isset(DSS_PARAMETER_AWAL[$kode])) {
        gagal("Parameter tidak dikenal: $kode");
    }

    // Tiap parameter punya rentang masuk akal. Di luar itu modelnya
    // menghasilkan angka yang menyesatkan, jadi ditolak lebih awal.
    $batas = [
        "lead_time_hari"      => [1, 60],
        "tingkat_layanan"     => [50, 99.9],
        "biaya_pesan"         => [0, 100000000],
        "biaya_simpan_persen" => [0, 100],
        "elastisitas_harga"   => [-10, 0],
        "biaya_tetap_bulanan" => [0, 10000000000],
        "hari_analisis"       => [14, 730],
    ];

    [$min, $maks] = $batas[$kode];
    if ($nilai < $min || $nilai > $maks) {
        gagal(DSS_PARAMETER_AWAL[$kode]["label"] . " harus antara $min dan $maks.");
    }

    $pdo->prepare("UPDATE dss_parameter SET nilai = ?, diubah_oleh = ? WHERE kode = ?")
        ->execute([$nilai, $saya["id"], $kode]);

    sukses(
        ["kode" => $kode, "nilai" => $nilai],
        DSS_PARAMETER_AWAL[$kode]["label"] . " disetel ke $nilai. Semua model DSS ikut menyesuaikan."
    );
}

if ($action === "parameter_reset") {
    wajib_method("POST");

    $ubah = $pdo->prepare("UPDATE dss_parameter SET nilai = ?, diubah_oleh = ? WHERE kode = ?");
    foreach (DSS_PARAMETER_AWAL as $kode => $info) {
        $ubah->execute([$info["nilai"], $saya["id"], $kode]);
    }

    sukses([], "Semua asumsi model dikembalikan ke nilai awal.");
}

/* ===================================================================
 *  8. SKENARIO TERSIMPAN
 * =================================================================== */
if ($action === "skenario") {
    $daftar = $pdo->query(
        "SELECT s.*, u.nama_lengkap AS nama_pembuat
         FROM dss_skenario s LEFT JOIN pengguna u ON u.id_pengguna = s.dibuat_oleh
         ORDER BY s.waktu_dibuat DESC LIMIT 50"
    )->fetchAll();

    sukses([
        "data" => array_map(static fn(array $s): array => [
            "id"           => (int) $s["id_skenario"],
            "nama"         => $s["nama"],
            "jenis"        => $s["jenis"],
            "asumsi"       => $s["asumsi"] ? json_decode($s["asumsi"], true) : null,
            "hasil"        => $s["hasil"] ? json_decode($s["hasil"], true) : null,
            "catatan"      => $s["catatan"],
            "dibuat_oleh"  => $s["nama_pembuat"],
            "waktu_dibuat" => $s["waktu_dibuat"],
        ], $daftar),
    ]);
}

if ($action === "skenario_simpan") {
    wajib_method("POST");

    $nama = teks("nama");
    $jenis = strtolower(teks("jenis", "harga"));

    if ($nama === "") {
        gagal("Beri nama skenarionya supaya mudah dikenali nanti.");
    }
    if (!in_array($jenis, ["harga", "pengadaan", "prioritas", "impas", "campuran"], true)) {
        gagal("Jenis skenario tidak dikenal.");
    }

    $asumsi = input("asumsi");
    $hasil  = input("hasil");

    $pdo->prepare(
        "INSERT INTO dss_skenario (nama, jenis, asumsi, hasil, catatan, dibuat_oleh)
         VALUES (?, ?, ?, ?, ?, ?)"
    )->execute([
        $nama,
        $jenis,
        $asumsi !== null ? json_encode($asumsi, JSON_UNESCAPED_UNICODE) : null,
        $hasil !== null ? json_encode($hasil, JSON_UNESCAPED_UNICODE) : null,
        teks("catatan") ?: null,
        $saya["id"],
    ]);

    sukses(["id" => (int) $pdo->lastInsertId()], "Skenario \"$nama\" tersimpan.", 201);
}

if ($action === "skenario_hapus") {
    wajib_method("POST");

    $id = angka("id");
    $stmt = $pdo->prepare("SELECT nama, dibuat_oleh FROM dss_skenario WHERE id_skenario = ? LIMIT 1");
    $stmt->execute([$id]);
    $target = $stmt->fetch();

    if (!$target) {
        gagal("Skenario tidak ditemukan.", 404);
    }

    // Manager hanya boleh menghapus skenario buatannya sendiri, admin bebas.
    if ($saya["role"] !== "admin" && (int) $target["dibuat_oleh"] !== $saya["id"]) {
        gagal("Skenario ini dibuat orang lain. Hanya Admin yang bisa menghapusnya.", 403);
    }

    $pdo->prepare("DELETE FROM dss_skenario WHERE id_skenario = ?")->execute([$id]);

    sukses([], "Skenario \"" . $target["nama"] . "\" dihapus.");
}

gagal("Action tidak dikenal: $action", 404);
