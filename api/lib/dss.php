<?php
/**
 * Pustaka DSS (Decision Support System / Sistem Pendukung Keputusan).
 *
 * TEMPATNYA DI MANA
 * -----------------
 *   TPS  orders.php      mencatat kejadian          "pesanan masuk"
 *   KMS  knowledge.php   menyimpan pengetahuan      "begini cara menyimpan keripik"
 *   MIS  mis.php         meringkas jadi informasi   "omzet turun 24%"
 *   DSS  dss.php         membantu memutuskan        "pesan 40 pcs sebelum 3 hari lagi"
 *
 * Bedanya dengan MIS: MIS menjawab APA YANG TERJADI dari data yang sudah
 * pasti. DSS menjawab SEBAIKNYA BERBUAT APA untuk keputusan yang belum
 * pasti jawabannya, dengan cara menjalankan model perhitungan di atas data
 * yang sama lalu menyodorkan beberapa alternatif beserta akibatnya.
 *
 * Tiga bagian DSS menurut Sprague & Carlson, dan di mana letaknya di sini:
 *   1. Basis data    -> tabel transaksi & snapshot MIS yang sudah ada
 *   2. Basis model   -> berkas ini
 *   3. Antarmuka     -> dss.php (API) lalu halaman frontend
 *
 * Semua model di bawah berdiri di atas ASUMSI yang bisa diubah manajer
 * lewat tabel dss_parameter. Itu ciri khas DSS: modelnya tidak memaksakan
 * satu jawaban, tapi mengikuti pertimbangan orang yang memutuskan.
 *
 * INTI DSS: PEMBOBOTAN (SAW)
 * --------------------------
 * Keputusan utama diambil dengan Simple Additive Weighting: beberapa
 * kriteria, masing-masing diberi BOBOT oleh manajer (tabel dss_kriteria),
 * lalu tiap alternatif dinilai dan diperingkat. Ada dua keputusan:
 *   - produk  : produk mana yang diutamakan untuk stok & promosi
 *   - pegawai : pegawai mana yang kinerjanya terbaik
 * Model lain (peramalan, EOQ, simulasi harga, titik impas) adalah
 * pendukung yang menjawab pertanyaan turunan setelah prioritas ditetapkan.
 */

/* ===================================================================
 *  PARAMETER (ASUMSI YANG BISA DIATUR MANAJER)
 * =================================================================== */

/**
 * Nilai awal tiap parameter. Dipakai saat tabel dss_parameter belum
 * diisi, dan jadi acuan kalau manajer ingin mengembalikan ke semula.
 */
const DSS_PARAMETER_AWAL = [
    "lead_time_hari" => [
        "nilai" => 3,
        "satuan" => "hari",
        "label" => "Lama pengadaan stok",
        "keterangan" => "Berapa hari dari pesan ke pemasok sampai barang siap dijual lagi.",
    ],
    "tingkat_layanan" => [
        "nilai" => 95,
        "satuan" => "persen",
        "label" => "Tingkat layanan stok",
        "keterangan" => "Seberapa sering kita mau stok tetap tersedia. Makin tinggi, makin tebal stok pengaman.",
    ],
    "biaya_pesan" => [
        "nilai" => 25000,
        "satuan" => "rupiah",
        "label" => "Biaya sekali memesan",
        "keterangan" => "Ongkos kirim pemasok, administrasi, dan waktu yang terpakai tiap kali memesan.",
    ],
    "biaya_simpan_persen" => [
        "nilai" => 20,
        "satuan" => "persen",
        "label" => "Biaya simpan per tahun",
        "keterangan" => "Perkiraan biaya menyimpan satu barang selama setahun, dihitung dari harga modalnya.",
    ],
    "elastisitas_harga" => [
        "nilai" => -1.2,
        "satuan" => "koefisien",
        "label" => "Elastisitas harga",
        "keterangan" => "Kalau harga naik 1%, permintaan turun berapa %. Nilai -1,2 berarti turun 1,2%.",
    ],
    "biaya_tetap_bulanan" => [
        "nilai" => 3000000,
        "satuan" => "rupiah",
        "label" => "Biaya tetap per bulan",
        "keterangan" => "Sewa, listrik, gaji tetap. Dipakai menghitung titik impas.",
    ],
    "hari_analisis" => [
        "nilai" => 90,
        "satuan" => "hari",
        "label" => "Rentang data analisis",
        "keterangan" => "Berapa hari ke belakang yang dipakai model sebagai dasar perhitungan.",
    ],
];

/** Nilai Z untuk tingkat layanan yang umum dipakai pada rumus stok pengaman. */
const DSS_NILAI_Z = [
    80 => 0.84, 85 => 1.04, 90 => 1.28, 95 => 1.65, 97 => 1.88, 99 => 2.33,
];

/** Ambil nilai Z terdekat untuk tingkat layanan yang diminta. */
function dss_nilai_z(float $tingkatLayanan): float
{
    $terdekat = 95;
    $jarak = PHP_INT_MAX;

    foreach (array_keys(DSS_NILAI_Z) as $t) {
        if (abs($t - $tingkatLayanan) < $jarak) {
            $jarak = abs($t - $tingkatLayanan);
            $terdekat = $t;
        }
    }

    return DSS_NILAI_Z[$terdekat];
}

/** Baca semua parameter dari database, lengkapi yang belum ada dengan nilai awal. */
function dss_parameter(PDO $pdo): array
{
    $hasil = [];

    foreach (DSS_PARAMETER_AWAL as $kode => $info) {
        $hasil[$kode] = (float) $info["nilai"];
    }

    try {
        foreach ($pdo->query("SELECT kode, nilai FROM dss_parameter") as $r) {
            if (isset($hasil[$r["kode"]])) {
                $hasil[$r["kode"]] = (float) $r["nilai"];
            }
        }
    } catch (PDOException $e) {
        // Tabel belum dibuat, pakai nilai awal saja.
    }

    return $hasil;
}

/* ===================================================================
 *  MODEL 1  -  PERAMALAN PERMINTAAN
 * =================================================================== */

/**
 * Rata-rata bergerak sederhana.
 * Ramalan periode berikutnya = rata-rata n periode terakhir.
 * Cocok untuk permintaan yang naik-turunnya acak tanpa tren jelas.
 */
function dss_rata_bergerak(array $deret, int $n = 7): ?float
{
    $potong = array_slice($deret, -$n);
    if (!$potong) {
        return null;
    }

    return array_sum($potong) / count($potong);
}

/**
 * Rata-rata bergerak tertimbang.
 * Periode yang lebih baru diberi bobot lebih besar, karena biasanya
 * lebih mencerminkan keadaan sekarang.
 */
function dss_rata_bergerak_tertimbang(array $deret, array $bobot = [0.4, 0.3, 0.2, 0.1]): ?float
{
    $n = count($bobot);
    $potong = array_slice($deret, -$n);

    if (count($potong) < $n) {
        return dss_rata_bergerak($deret, max(1, count($potong)));
    }

    // Bobot pertama untuk data paling baru, jadi deretnya dibalik.
    $potong = array_reverse($potong);
    $jumlah = 0.0;
    $totalBobot = array_sum($bobot);

    foreach ($bobot as $i => $w) {
        $jumlah += $potong[$i] * $w;
    }

    return $totalBobot > 0 ? $jumlah / $totalBobot : null;
}

/**
 * Pemulusan eksponensial tunggal (Single Exponential Smoothing).
 * F(t+1) = alfa * A(t) + (1 - alfa) * F(t)
 *
 * Alfa besar berarti model cepat mengikuti perubahan terbaru,
 * alfa kecil berarti model lebih kalem dan tidak gampang terpancing.
 */
function dss_pemulusan_eksponensial(array $deret, float $alfa = 0.3): ?float
{
    if (!$deret) {
        return null;
    }

    $ramalan = $deret[0];
    foreach ($deret as $nilai) {
        $ramalan = $alfa * $nilai + (1 - $alfa) * $ramalan;
    }

    return $ramalan;
}

/**
 * Regresi linear sederhana terhadap waktu, untuk menangkap tren naik
 * atau turun. Mengembalikan kemiringan (b), titik potong (a), dan
 * fungsi untuk meramal periode ke berapa pun.
 */
function dss_regresi_linear(array $deret): ?array
{
    $n = count($deret);
    if ($n < 2) {
        return null;
    }

    $sumX = $sumY = $sumXY = $sumX2 = 0.0;

    foreach ($deret as $i => $y) {
        $x = $i + 1;
        $sumX  += $x;
        $sumY  += $y;
        $sumXY += $x * $y;
        $sumX2 += $x * $x;
    }

    $pembagi = ($n * $sumX2) - ($sumX * $sumX);
    if (abs($pembagi) < 1e-9) {
        return null;
    }

    $b = (($n * $sumXY) - ($sumX * $sumY)) / $pembagi;
    $a = ($sumY - ($b * $sumX)) / $n;

    return ["a" => $a, "b" => $b, "n" => $n];
}

/** Ramalkan nilai pada periode ke-$periode memakai hasil regresi. */
function dss_ramal_regresi(array $regresi, int $periode): float
{
    return $regresi["a"] + ($regresi["b"] * $periode);
}

/**
 * Ukur ketepatan sebuah metode dengan cara menguji ulang ke belakang:
 * untuk tiap titik, metode diberi data SEBELUMNYA saja lalu ramalannya
 * dibandingkan dengan kenyataan.
 *
 *   MAE  rata-rata selisih mutlak, satuannya sama dengan datanya
 *   MAPE rata-rata selisih dalam persen, enak dibandingkan antar produk
 *   RMSE menghukum kesalahan besar lebih berat daripada kesalahan kecil
 */
function dss_ukur_ketepatan(array $aktual, array $ramalan): array
{
    $n = min(count($aktual), count($ramalan));
    if ($n === 0) {
        return ["mae" => null, "mape" => null, "rmse" => null, "titik" => 0];
    }

    $totalAbs = 0.0;
    $totalKuadrat = 0.0;
    $totalPersen = 0.0;
    $titikPersen = 0;

    for ($i = 0; $i < $n; $i++) {
        $selisih = $aktual[$i] - $ramalan[$i];
        $totalAbs += abs($selisih);
        $totalKuadrat += $selisih * $selisih;

        // MAPE tidak bisa dihitung kalau nilai aktualnya nol,
        // titik seperti itu dilewati supaya tidak membagi dengan nol.
        if (abs($aktual[$i]) > 1e-9) {
            $totalPersen += abs($selisih / $aktual[$i]);
            $titikPersen++;
        }
    }

    return [
        "mae"   => round($totalAbs / $n, 2),
        "mape"  => $titikPersen > 0 ? round(($totalPersen / $titikPersen) * 100, 1) : null,
        "rmse"  => round(sqrt($totalKuadrat / $n), 2),
        "titik" => $n,
    ];
}

/**
 * Jalankan semua metode peramalan pada satu deret, bandingkan
 * ketepatannya, lalu pilih yang paling kecil kesalahannya.
 *
 * Ini inti DSS: tidak memaksakan satu metode, tapi menunjukkan beberapa
 * pilihan beserta seberapa bisa dipercaya masing-masing.
 */
function dss_bandingkan_peramalan(array $deret, int $majuHari = 7): array
{
    $n = count($deret);

    if ($n < 8) {
        return [
            "cukup_data" => false,
            "pesan" => "Butuh minimal 8 hari data untuk membandingkan metode peramalan. Yang tersedia baru $n hari.",
            "metode" => [],
            "terpilih" => null,
        ];
    }

    // Uji ulang dimulai setelah beberapa titik pertama, supaya tiap metode
    // punya cukup data awal untuk bekerja.
    $mulaiUji = max(4, (int) floor($n * 0.3));

    $metode = [];

    $definisi = [
        "rata_bergerak_7" => [
            "nama" => "Rata-rata bergerak 7 hari",
            "jelas" => "Ramalan = rata-rata 7 hari terakhir. Sederhana, bagus kalau permintaan datar.",
            "hitung" => static fn(array $d): ?float => dss_rata_bergerak($d, 7),
        ],
        "rata_bergerak_tertimbang" => [
            "nama" => "Rata-rata bergerak tertimbang",
            "jelas" => "Sama seperti di atas, tapi hari yang lebih baru diberi bobot lebih besar.",
            "hitung" => static fn(array $d): ?float => dss_rata_bergerak_tertimbang($d),
        ],
        "pemulusan_03" => [
            "nama" => "Pemulusan eksponensial (alfa 0,3)",
            "jelas" => "Menimbang seluruh riwayat, makin lama makin kecil pengaruhnya.",
            "hitung" => static fn(array $d): ?float => dss_pemulusan_eksponensial($d, 0.3),
        ],
        "pemulusan_06" => [
            "nama" => "Pemulusan eksponensial (alfa 0,6)",
            "jelas" => "Versi yang lebih cepat mengikuti perubahan terbaru.",
            "hitung" => static fn(array $d): ?float => dss_pemulusan_eksponensial($d, 0.6),
        ],
        "regresi" => [
            "nama" => "Regresi linear (tren)",
            "jelas" => "Menarik garis lurus pada data untuk menangkap kecenderungan naik atau turun.",
            "hitung" => static function (array $d): ?float {
                $r = dss_regresi_linear($d);
                return $r ? dss_ramal_regresi($r, count($d) + 1) : null;
            },
        ],
    ];

    foreach ($definisi as $kode => $def) {
        $aktual = [];
        $ramal  = [];

        for ($i = $mulaiUji; $i < $n; $i++) {
            $sebelumnya = array_slice($deret, 0, $i);
            $hasil = ($def["hitung"])($sebelumnya);

            if ($hasil !== null) {
                $aktual[] = $deret[$i];
                $ramal[]  = max(0.0, $hasil);
            }
        }

        $ketepatan = dss_ukur_ketepatan($aktual, $ramal);
        $berikutnya = ($def["hitung"])($deret);

        $metode[$kode] = [
            "kode"       => $kode,
            "nama"       => $def["nama"],
            "penjelasan" => $def["jelas"],
            "ramalan_harian" => $berikutnya !== null ? round(max(0.0, $berikutnya), 2) : null,
            "ketepatan"  => $ketepatan,
        ];
    }

    // Metode terbaik = MAE terkecil. MAE dipilih karena selalu bisa
    // dihitung, sedangkan MAPE gugur kalau ada hari bernilai nol.
    $terbaik = null;
    foreach ($metode as $kode => $m) {
        if ($m["ketepatan"]["mae"] === null || $m["ramalan_harian"] === null) {
            continue;
        }
        if ($terbaik === null || $m["ketepatan"]["mae"] < $metode[$terbaik]["ketepatan"]["mae"]) {
            $terbaik = $kode;
        }
    }

    $proyeksi = [];
    if ($terbaik !== null) {
        $harian = $metode[$terbaik]["ramalan_harian"];
        $regresi = dss_regresi_linear($deret);

        for ($h = 1; $h <= $majuHari; $h++) {
            // Metode regresi punya tren, jadi tiap hari nilainya bergerak.
            // Metode lain menghasilkan satu angka datar.
            $nilai = $terbaik === "regresi" && $regresi
                ? max(0.0, dss_ramal_regresi($regresi, $n + $h))
                : $harian;

            $proyeksi[] = [
                "hari_ke" => $h,
                "tanggal" => date("Y-m-d", strtotime("+$h day")),
                "ramalan" => round($nilai, 2),
            ];
        }
    }

    return [
        "cukup_data"    => true,
        "titik_data"    => $n,
        "titik_diuji"   => $n - $mulaiUji,
        "metode"        => array_values($metode),
        "terpilih"      => $terbaik ? $metode[$terbaik] : null,
        "proyeksi"      => $proyeksi,
        "total_proyeksi" => round(array_sum(array_column($proyeksi, "ramalan")), 2),
    ];
}

/* ===================================================================
 *  MODEL 2  -  PENGADAAN STOK
 * =================================================================== */

/**
 * Simpangan baku permintaan, dipakai menghitung stok pengaman.
 * Semakin tidak menentu permintaannya, semakin tebal stok pengaman
 * yang dibutuhkan supaya tidak kehabisan.
 */
function dss_simpangan_baku(array $deret): float
{
    $n = count($deret);
    if ($n < 2) {
        return 0.0;
    }

    $rata = array_sum($deret) / $n;
    $jumlah = 0.0;

    foreach ($deret as $x) {
        $jumlah += ($x - $rata) ** 2;
    }

    return sqrt($jumlah / ($n - 1));
}

/**
 * Hitung saran pengadaan untuk satu produk.
 *
 *   Stok pengaman = Z x simpangan baku x akar(lead time)
 *   Titik pesan   = (permintaan harian x lead time) + stok pengaman
 *   EOQ           = akar(2 x permintaan setahun x biaya pesan / biaya simpan)
 *
 * EOQ (Economic Order Quantity) mencari titik tengah antara memesan
 * terlalu sering (boros biaya pesan) dan memesan terlalu banyak
 * sekaligus (boros biaya simpan).
 */
function dss_saran_pengadaan(
    float $permintaanHarian,
    float $simpanganBaku,
    int $stokSekarang,
    float $hargaModal,
    array $parameter
): array {
    $leadTime = max(1.0, $parameter["lead_time_hari"]);
    $z = dss_nilai_z($parameter["tingkat_layanan"]);

    $stokPengaman = $z * $simpanganBaku * sqrt($leadTime);
    $titikPesan   = ($permintaanHarian * $leadTime) + $stokPengaman;

    // Biaya simpan per unit per tahun, diturunkan dari harga modalnya.
    $biayaSimpan = $hargaModal * ($parameter["biaya_simpan_persen"] / 100);
    $permintaanTahunan = $permintaanHarian * 365;

    $eoq = null;
    if ($permintaanTahunan > 0 && $biayaSimpan > 0) {
        $eoq = sqrt((2 * $permintaanTahunan * $parameter["biaya_pesan"]) / $biayaSimpan);
    }

    $hariSampaiHabis = $permintaanHarian > 0
        ? (int) floor($stokSekarang / $permintaanHarian)
        : null;

    // Tingkat kegentingan dinilai dari sisa waktu dibanding lama pengadaan.
    if ($permintaanHarian <= 0) {
        $tingkat = "tidak_bergerak";
        $saran = "Belum ada permintaan pada rentang ini. Jangan tambah stok dulu.";
    } elseif ($stokSekarang <= 0) {
        $tingkat = "kritis";
        $saran = "Stok sudah habis. Pesan sekarang juga.";
    } elseif ($stokSekarang <= $titikPesan) {
        $tingkat = "kritis";
        $saran = "Stok sudah menyentuh titik pesan. Pesan hari ini supaya tidak kosong saat barang datang.";
    } elseif ($hariSampaiHabis !== null && $hariSampaiHabis <= $leadTime * 2) {
        $tingkat = "segera";
        $saran = "Stok masih ada, tapi akan menyentuh titik pesan dalam beberapa hari. Siapkan pemesanan.";
    } else {
        $tingkat = "aman";
        $saran = "Stok cukup untuk sementara. Cukup dipantau berkala.";
    }

    // Jumlah yang disarankan: kembalikan ke titik pesan, minimal sebesar EOQ.
    $kekurangan = max(0.0, $titikPesan - $stokSekarang);
    $jumlahPesan = 0;
    if ($kekurangan > 0) {
        $jumlahPesan = (int) ceil(max($kekurangan, $eoq ?? $kekurangan));
    }

    return [
        "permintaan_harian" => round($permintaanHarian, 2),
        "simpangan_baku"    => round($simpanganBaku, 2),
        "stok_pengaman"     => (int) ceil($stokPengaman),
        "titik_pesan"       => (int) ceil($titikPesan),
        "eoq"               => $eoq !== null ? (int) ceil($eoq) : null,
        "hari_sampai_habis" => $hariSampaiHabis,
        "jumlah_disarankan" => $jumlahPesan,
        "biaya_pengadaan"   => $jumlahPesan > 0 ? (int) round($jumlahPesan * $hargaModal) : 0,
        "tingkat"           => $tingkat,
        "saran"             => $saran,
        "pesan_sebelum"     => $hariSampaiHabis !== null
            ? date("Y-m-d", strtotime("+" . max(0, $hariSampaiHabis - (int) ceil($leadTime)) . " day"))
            : null,
    ];
}

/* ===================================================================
 *  MODEL 3  -  PEMBOBOTAN BANYAK KRITERIA (SAW)
 *  Inti DSS: keputusan diambil dari beberapa kriteria yang masing-masing
 *  diberi bobot oleh orang yang memutuskan.
 * =================================================================== */

/**
 * Kriteria dan bobot awal tiap keputusan yang dinilai dengan SAW.
 *
 * Bobot ditulis dalam PERSEN dan jumlahnya 100. Nilai ini hanya titik
 * awal: yang dipakai model adalah bobot yang tersimpan di tabel
 * dss_kriteria, yang boleh diubah manajer lewat halaman DSS.
 *
 *   benefit = makin besar makin baik   -> r = x / max
 *   cost    = makin kecil makin baik   -> r = min / x
 */
const DSS_KRITERIA_AWAL = [
    "produk" => [
        "judul"      => "Prioritas Produk",
        "pertanyaan" => "Produk mana yang paling layak diutamakan untuk stok dan promosi?",
        "alternatif" => "Produk aktif",
        "kriteria"   => [
            "volume" => [
                "label" => "Volume penjualan", "jenis" => "benefit", "bobot" => 30, "satuan" => "unit",
                "keterangan" => "Jumlah unit terjual pada rentang ini. Makin banyak makin baik.",
            ],
            "margin_persen" => [
                "label" => "Margin keuntungan", "jenis" => "benefit", "bobot" => 25, "satuan" => "persen",
                "keterangan" => "Persentase untung per unit dari harga jual. Makin besar makin baik.",
            ],
            "kontribusi_omzet" => [
                "label" => "Sumbangan omzet", "jenis" => "benefit", "bobot" => 25, "satuan" => "rupiah",
                "keterangan" => "Berapa rupiah yang disumbang produk ini. Makin besar makin baik.",
            ],
            "perputaran" => [
                "label" => "Perputaran stok", "jenis" => "benefit", "bobot" => 20, "satuan" => "kali",
                "keterangan" => "Unit terjual dibagi stok yang dipegang. Makin cepat berputar makin baik.",
            ],
        ],
    ],
    "pegawai" => [
        "judul"      => "Peringkat Kinerja Pegawai",
        "pertanyaan" => "Pegawai mana yang kinerjanya paling baik dan layak diberi penghargaan?",
        "alternatif" => "Pegawai kantor (staff & manager) yang aktif",
        "kriteria"   => [
            "ditangani" => [
                "label" => "Pesanan ditangani", "jenis" => "benefit", "bobot" => 25, "satuan" => "pesanan",
                "keterangan" => "Banyaknya pesanan yang ditangani pada rentang ini. Mengukur produktivitas.",
            ],
            "rasio_selesai" => [
                "label" => "Tingkat penyelesaian", "jenis" => "benefit", "bobot" => 20, "satuan" => "persen",
                "keterangan" => "Persentase pesanan yang ditangani sampai berstatus selesai.",
            ],
            "rata_jam" => [
                "label" => "Lama penyelesaian", "jenis" => "cost", "bobot" => 20, "satuan" => "jam",
                "keterangan" => "Rata-rata jam dari pesanan masuk sampai selesai. Makin cepat makin baik.",
            ],
            "verifikasi" => [
                "label" => "Pembayaran diverifikasi", "jenis" => "benefit", "bobot" => 15, "satuan" => "pembayaran",
                "keterangan" => "Banyaknya pembayaran pelanggan yang diperiksa dan disahkan pegawai ini.",
            ],
            /*
             * Sengaja ditulis sebagai benefit (100% - tingkat batal), bukan
             * cost "tingkat batal". Pegawai yang tidak pernah batal punya
             * nilai 0, dan rumus cost min / x tidak bisa memakai min = 0.
             */
            "tanpa_batal" => [
                "label" => "Pesanan tanpa batal", "jenis" => "benefit", "bobot" => 10, "satuan" => "persen",
                "keterangan" => "Persentase pesanan yang ditangani dan tidak berakhir batal. Makin tinggi makin baik.",
            ],
            "panduan" => [
                "label" => "Panduan disetujui", "jenis" => "benefit", "bobot" => 10, "satuan" => "artikel",
                "keterangan" => "Panduan kerja yang ditulis pegawai ini dan disetujui admin (sumbangan ke KMS).",
            ],
        ],
    ],
];

/**
 * Baca kriteria satu keputusan beserta bobot yang tersimpan.
 *
 * Hasilnya sudah berurutan dan diberi kode C1, C2, ... seperti penulisan
 * di buku teks, supaya tabel di layar bisa langsung dicocokkan dengan
 * rumus yang dijelaskan saat presentasi.
 */
function dss_kriteria(PDO $pdo, string $keputusan): array
{
    if (!isset(DSS_KRITERIA_AWAL[$keputusan])) {
        return [];
    }

    $tersimpan = [];
    try {
        $stmt = $pdo->prepare(
            "SELECT k.kode, k.bobot, k.waktu_diubah, u.nama_lengkap AS pengubah
             FROM dss_kriteria k LEFT JOIN pengguna u ON u.id_pengguna = k.diubah_oleh
             WHERE k.keputusan = ?"
        );
        $stmt->execute([$keputusan]);
        foreach ($stmt->fetchAll() as $r) {
            $tersimpan[$r["kode"]] = $r;
        }
    } catch (PDOException $e) {
        // Tabel belum ada, pakai bobot awal.
    }

    $hasil = [];
    $nomor = 1;
    foreach (DSS_KRITERIA_AWAL[$keputusan]["kriteria"] as $kode => $k) {
        $hasil[$kode] = [
            "c"            => "C" . $nomor++,
            "kode"         => $kode,
            "label"        => $k["label"],
            "jenis"        => $k["jenis"],
            "satuan"       => $k["satuan"],
            "keterangan"   => $k["keterangan"],
            "bobot"        => isset($tersimpan[$kode]) ? (float) $tersimpan[$kode]["bobot"] : (float) $k["bobot"],
            "bobot_awal"   => (float) $k["bobot"],
            "diubah_oleh"  => $tersimpan[$kode]["pengubah"] ?? null,
            "waktu_diubah" => $tersimpan[$kode]["waktu_diubah"] ?? null,
        ];
    }

    return $hasil;
}

/**
 * Simple Additive Weighting, lengkap dengan setiap langkah antaranya.
 *
 * Langkahnya:
 *   1. Bobot tiap kriteria dibagi jumlah seluruh bobot, jadi W = w / Σw
 *   2. Matriks keputusan X dinormalisasi jadi matriks R
 *        kriteria benefit (makin besar makin baik) : r = x / max(x)
 *        kriteria cost    (makin kecil makin baik) : r = min(x) / x
 *   3. Nilai preferensi tiap alternatif  V = Σ (W × r)
 *   4. Alternatif diurutkan dari V terbesar
 *
 * Gunanya: membandingkan hal-hal yang satuannya berbeda-beda (rupiah,
 * persen, jam) secara adil dalam satu angka, dengan bobot yang
 * mencerminkan apa yang sedang dianggap penting oleh pengambil keputusan.
 *
 * Nilai null berarti datanya tidak ada (misalnya pegawai yang belum
 * pernah menyelesaikan pesanan tidak punya "lama penyelesaian"). Nilai
 * itu diberi r = 0, karena tidak adil kalau tidak ada data malah
 * dianggap paling cepat.
 *
 * @param array $alternatif daftar baris, tiap baris memuat nilai tiap kriteria
 * @param array $kriteria   [kode => ["bobot" => 30, "jenis" => "benefit"|"cost"]]
 * @return array ["pembagi" => [kode => [maks, min, w]], "hasil" => baris terurut]
 */
function dss_saw_hitung(array $alternatif, array $kriteria): array
{
    // Bobot dinormalisasi dulu supaya totalnya selalu 1, berapa pun
    // angka yang diisi manajer.
    $totalBobot = array_sum(array_map(static fn(array $k): float => (float) $k["bobot"], $kriteria));
    if (!$alternatif || $totalBobot <= 0) {
        return ["pembagi" => [], "hasil" => [], "total_bobot" => $totalBobot];
    }

    $pembagi = [];
    foreach ($kriteria as $kode => $k) {
        $kolom = [];
        foreach ($alternatif as $a) {
            if (isset($a[$kode]) && $a[$kode] !== null) {
                $kolom[] = (float) $a[$kode];
            }
        }

        /*
         * Pembagi kriteria cost memakai nilai positif terkecil. Kalau ada
         * nilai nol (misalnya tidak ada pembatalan sama sekali), rumus
         * min / x tidak bisa dipakai, jadi nilai nol itu langsung diberi
         * r = 1 karena memang yang terbaik. Kalau seluruh kolom kosong,
         * array_filter mengembalikan daftar kosong dan min() pada PHP 8
         * melempar error, jadi kasus itu dijaga di sini.
         */
        $positif = array_filter($kolom, static fn(float $v): bool => $v > 0);

        $pembagi[$kode] = [
            "maks" => $kolom ? max($kolom) : 0.0,
            "min"  => $positif ? min($positif) : 0.0,
            "w"    => (float) $k["bobot"] / $totalBobot,
        ];
    }

    $hasil = [];

    foreach ($alternatif as $a) {
        $skor = 0.0;
        $rincian = [];

        foreach ($kriteria as $kode => $k) {
            $mentah = $a[$kode] ?? null;
            $bobot = $pembagi[$kode]["w"];

            if ($mentah === null) {
                $ternormalisasi = 0.0;
            } elseif (($k["jenis"] ?? "benefit") === "cost") {
                $nilai = (float) $mentah;
                $ternormalisasi = $nilai > 0
                    ? ($pembagi[$kode]["min"] > 0 ? $pembagi[$kode]["min"] / $nilai : 0.0)
                    : 1.0;
            } else {
                $nilai = (float) $mentah;
                $ternormalisasi = $pembagi[$kode]["maks"] > 0
                    ? $nilai / $pembagi[$kode]["maks"]
                    : 0.0;
            }

            $ternormalisasi = max(0.0, min(1.0, $ternormalisasi));
            $sumbangan = $ternormalisasi * $bobot;
            $skor += $sumbangan;

            $rincian[$kode] = [
                "nilai"          => $mentah === null ? null : round((float) $mentah, 2),
                "ternormalisasi" => round($ternormalisasi, 4),
                "bobot"          => round($bobot, 4),
                "sumbangan"      => round($sumbangan, 4),
            ];
        }

        $a["skor"] = round($skor, 4);
        $a["rincian_kriteria"] = $rincian;
        $hasil[] = $a;
    }

    usort($hasil, static fn(array $x, array $y): int => $y["skor"] <=> $x["skor"]);

    foreach ($hasil as $i => $_) {
        $hasil[$i]["peringkat"] = $i + 1;
    }

    return ["pembagi" => $pembagi, "hasil" => $hasil, "total_bobot" => $totalBobot];
}

/** Bentuk ringkas: hanya daftar alternatif yang sudah diperingkat. */
function dss_saw(array $alternatif, array $kriteria): array
{
    return dss_saw_hitung($alternatif, $kriteria)["hasil"];
}

/* ===================================================================
 *  MODEL 4  -  SIMULASI HARGA
 * =================================================================== */

/**
 * Perkirakan akibat perubahan harga memakai elastisitas permintaan.
 *
 *   persen perubahan permintaan = elastisitas x persen perubahan harga
 *
 * Elastisitas bernilai negatif karena harga naik biasanya membuat
 * permintaan turun. Nilai -1,2 berarti setiap kenaikan harga 1%
 * menurunkan permintaan sekitar 1,2%.
 *
 * Model ini perkiraan, bukan ramalan pasti. Gunanya membandingkan
 * beberapa pilihan harga secara berdampingan sebelum memutuskan.
 */
function dss_simulasi_harga(
    float $hargaLama,
    float $hargaModal,
    float $volumeLama,
    float $persenUbahHarga,
    float $elastisitas
): array {
    $hargaBaru = $hargaLama * (1 + $persenUbahHarga / 100);
    $persenUbahVolume = $elastisitas * $persenUbahHarga;
    $volumeBaru = max(0.0, $volumeLama * (1 + $persenUbahVolume / 100));

    $omzetLama = $hargaLama * $volumeLama;
    $omzetBaru = $hargaBaru * $volumeBaru;

    $labaLama = ($hargaLama - $hargaModal) * $volumeLama;
    $labaBaru = ($hargaBaru - $hargaModal) * $volumeBaru;

    return [
        "persen_ubah_harga"  => round($persenUbahHarga, 1),
        "harga_lama"         => (int) round($hargaLama),
        "harga_baru"         => (int) round($hargaBaru),
        "persen_ubah_volume" => round($persenUbahVolume, 1),
        "volume_lama"        => round($volumeLama, 1),
        "volume_baru"        => round($volumeBaru, 1),
        "omzet_lama"         => (int) round($omzetLama),
        "omzet_baru"         => (int) round($omzetBaru),
        "selisih_omzet"      => (int) round($omzetBaru - $omzetLama),
        "laba_lama"          => (int) round($labaLama),
        "laba_baru"          => (int) round($labaBaru),
        "selisih_laba"       => (int) round($labaBaru - $labaLama),
        "margin_baru_persen" => $hargaBaru > 0
            ? round((($hargaBaru - $hargaModal) / $hargaBaru) * 100, 1) : 0.0,
        "layak"              => $labaBaru > $labaLama,
    ];
}

/**
 * Cari persentase perubahan harga yang memberi laba tertinggi, dihitung
 * langsung dari rumusnya, bukan dengan mencoba satu per satu.
 *
 * Laba(u) = Q(1 + e*u) * (P(1+u) - C),  dengan u = perubahan harga pecahan
 * Turunannya nol saat:
 *     u* = (P + e(P - C)) / (-2 e P)
 *
 * Ini bentuk parabola terbuka ke bawah, jadi titik itu memang puncaknya.
 * Tanpa perhitungan ini, simulasi hanya bisa bilang "yang terbaik di
 * antara yang dicoba", dan itu menyesatkan kalau yang terbaik kebetulan
 * jatuh di ujung daftar.
 */
function dss_harga_optimal(float $harga, float $modal, float $elastisitas): ?float
{
    // Elastisitas nol berarti permintaan tidak terpengaruh harga sama
    // sekali, sehingga laba naik terus dan puncaknya tidak ada.
    if ($elastisitas >= 0 || abs($elastisitas) < 1e-9 || $harga <= 0) {
        return null;
    }

    $pembilang = $harga + $elastisitas * ($harga - $modal);
    $penyebut  = -2 * $elastisitas * $harga;

    if (abs($penyebut) < 1e-9) {
        return null;
    }

    return ($pembilang / $penyebut) * 100;
}

/* ===================================================================
 *  MODEL 5  -  TITIK IMPAS
 * =================================================================== */

/**
 * Titik impas (break-even point): berapa yang harus terjual supaya
 * seluruh biaya tetap tertutup dan toko mulai untung.
 *
 *   Margin kontribusi per unit = harga jual rata-rata - harga modal rata-rata
 *   BEP unit   = biaya tetap / margin kontribusi per unit
 *   BEP rupiah = BEP unit x harga jual rata-rata
 */
function dss_titik_impas(float $biayaTetap, float $hargaRata, float $modalRata, float $volumeSekarang): array
{
    $marginKontribusi = $hargaRata - $modalRata;

    if ($marginKontribusi <= 0) {
        return [
            "tercapai" => false,
            "pesan" => "Harga jual rata-rata belum menutup harga modal, jadi titik impas tidak bisa dihitung.",
            "margin_kontribusi" => (int) round($marginKontribusi),
        ];
    }

    $bepUnit  = $biayaTetap / $marginKontribusi;
    $bepRupiah = $bepUnit * $hargaRata;
    $labaSekarang = ($volumeSekarang * $marginKontribusi) - $biayaTetap;

    return [
        "tercapai"           => $volumeSekarang >= $bepUnit,
        "margin_kontribusi"  => (int) round($marginKontribusi),
        "margin_persen"      => $hargaRata > 0 ? round(($marginKontribusi / $hargaRata) * 100, 1) : 0.0,
        "bep_unit"           => (int) ceil($bepUnit),
        "bep_rupiah"         => (int) round($bepRupiah),
        "volume_sekarang"    => (int) round($volumeSekarang),
        "selisih_unit"       => (int) round($volumeSekarang - $bepUnit),
        "capaian_persen"     => $bepUnit > 0 ? round(($volumeSekarang / $bepUnit) * 100, 1) : 0.0,
        "laba_perkiraan"     => (int) round($labaSekarang),
    ];
}

/* ===================================================================
 *  TABEL PENUNJANG
 * =================================================================== */

/**
 * Buat tabel DSS kalau belum ada.
 *
 * dss_parameter : asumsi model yang boleh diubah manajer. Ini yang
 *                 membedakan DSS dari laporan biasa, karena orang yang
 *                 memutuskan boleh mengatur sendiri dasar perhitungannya.
 * dss_skenario  : simulasi yang pernah dijalankan dan disimpan, supaya
 *                 beberapa pilihan bisa dibandingkan lintas waktu.
 */
function pastikan_tabel_dss(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS dss_parameter (
            kode         VARCHAR(40)   PRIMARY KEY,
            nilai        DECIMAL(16,4) NOT NULL DEFAULT 0,
            satuan       VARCHAR(20)   DEFAULT NULL,
            label        VARCHAR(120)  NOT NULL,
            keterangan   VARCHAR(255)  DEFAULT NULL,
            diubah_oleh  INT           DEFAULT NULL,
            waktu_diubah DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_dssparam_pengguna FOREIGN KEY (diubah_oleh)
                REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS dss_skenario (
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
        ) ENGINE=InnoDB"
    );

    /*
     * dss_kriteria : kriteria dan BOBOT tiap keputusan SAW. Bobot ditulis
     *                dalam persen dan jumlahnya 100. Bobot di sini yang
     *                dipakai model, bukan angka yang dipaku di kode.
     */
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS dss_kriteria (
            keputusan    VARCHAR(20)  NOT NULL,
            kode         VARCHAR(40)  NOT NULL,
            urutan       TINYINT      NOT NULL DEFAULT 0,
            label        VARCHAR(120) NOT NULL,
            jenis        ENUM('benefit','cost') NOT NULL DEFAULT 'benefit',
            bobot        DECIMAL(6,2) NOT NULL DEFAULT 0,
            satuan       VARCHAR(20)  DEFAULT NULL,
            keterangan   VARCHAR(255) DEFAULT NULL,
            diubah_oleh  INT          DEFAULT NULL,
            waktu_diubah DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (keputusan, kode),
            CONSTRAINT fk_dsskriteria_pengguna FOREIGN KEY (diubah_oleh)
                REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    // Bobot yang pernah diubah manajer tidak ditimpa.
    $kriteria = $pdo->prepare(
        "INSERT IGNORE INTO dss_kriteria (keputusan, kode, urutan, label, jenis, bobot, satuan, keterangan)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    foreach (DSS_KRITERIA_AWAL as $keputusan => $info) {
        $urutan = 1;
        foreach ($info["kriteria"] as $kode => $k) {
            $kriteria->execute([
                $keputusan, $kode, $urutan++, $k["label"], $k["jenis"], $k["bobot"],
                $k["satuan"], $k["keterangan"],
            ]);
        }
    }

    // Isi parameter awal untuk kode yang belum ada.
    $simpan = $pdo->prepare(
        "INSERT IGNORE INTO dss_parameter (kode, nilai, satuan, label, keterangan)
         VALUES (?, ?, ?, ?, ?)"
    );

    foreach (DSS_PARAMETER_AWAL as $kode => $info) {
        $simpan->execute([
            $kode, $info["nilai"], $info["satuan"], $info["label"], $info["keterangan"],
        ]);
    }
}
