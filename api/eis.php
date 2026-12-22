<?php
/**
 * ENDPOINT: /api/eis.php   -  Sistem Informasi Eksekutif (EIS)
 *
 * Lapisan untuk pimpinan. Tugasnya merangkum SEMUA lapisan di bawahnya
 * (TPS, OAS, KMS, MIS, DSS, ES) jadi sedikit angka yang bisa dibaca dalam
 * satu menit, lalu membiarkan pimpinan menelusur ke bawah kalau ada yang
 * janggal.
 *
 * Pembeda utamanya dari MIS: EIS juga membaca DATA EKSTERNAL (harga
 * pesaing, harga bahan baku, pertumbuhan pasar) dari tabel eis_eksternal,
 * lalu menyandingkannya dengan data internal. MIS tidak pernah melihat
 * apa yang terjadi di luar toko.
 *
 *   GET ?action=kokpit   -> satu layar: skor kesehatan, KPI utama + proyeksi,
 *                           kartu skor berimbang, status tiap lapisan,
 *                           dan sorotan dari sistem pakar
 *   GET ?action=tren     -> tren bulanan jangka panjang + banding tahun lalu
 *                           ?bulan=6|12|24
 *   GET ?action=telusur  -> drill-down satu bulan per dimensi
 *                           ?bulan=YYYY-MM&dimensi=kategori|produk|metode|pelanggan
 *                           &kategori=<id>   (menelusur produk dalam satu kategori)
 *   GET ?action=pasar    -> DATA EKSTERNAL: posisi harga vs pesaing, tekanan
 *                           harga bahan baku ke margin, pertumbuhan vs pasar
 *   POST ?action=eksternal_simpan -> catat satu pengamatan data luar
 *   POST ?action=eksternal_hapus  -> hapus catatan { id }
 *
 * Untuk manager ke atas. Di toko sekecil ini, manager dan admin adalah
 * "eksekutif"-nya: merekalah yang menentukan arah, bukan menjalankan
 * pesanan satu per satu.
 */

require __DIR__ . "/bootstrap.php";

$pdo  = db();
$saya = wajib_minimal("manager");

pastikan_tabel_mis($pdo);
pastikan_tabel_dss($pdo);
pastikan_tabel_es($pdo);
pastikan_tabel_eis($pdo);

$action = strtolower(teks("action", "kokpit"));

/* ===================================================================
 *  1. KOKPIT EKSEKUTIF
 *     Satu layar untuk menjawab: bisnis sehat atau tidak, dan apa
 *     satu-dua hal yang harus saya ketahui hari ini?
 * =================================================================== */
if ($action === "kokpit") {
    $P = eis_periode_berjalan();

    $kini      = eis_rekap($pdo, $P["from"], $P["to"]);
    $lalu      = eis_rekap($pdo, $P["bulan_lalu"]["from"], $P["bulan_lalu"]["to"]);
    $tahunLalu = eis_rekap($pdo, $P["tahun_lalu"]["from"], $P["tahun_lalu"]["to"]);

    $stmt = $pdo->prepare("SELECT * FROM mis_target WHERE periode = ? LIMIT 1");
    $stmt->execute([$P["bulan"]]);
    $target = $stmt->fetch() ?: null;

    $deret = array_values(eis_deret_bulanan($pdo, eis_daftar_bulan(12)));

    /* ------------------------------------------------ KPI utama */
    $kolomTarget = [
        "omzet"        => "target_omzet",
        "laba_kotor"   => "target_laba",
        "jumlah_order" => "target_order",
    ];

    $definisiKpi = [
        "omzet"        => ["label" => "Omzet", "satuan" => "rupiah", "ikon" => "💰", "jumlahan" => true],
        "laba_kotor"   => ["label" => "Laba kotor", "satuan" => "rupiah", "ikon" => "📈", "jumlahan" => true],
        "jumlah_order" => ["label" => "Pesanan", "satuan" => "angka", "ikon" => "🧾", "jumlahan" => true],
        // Jumlah pelanggan unik tidak bisa diproyeksikan dengan laju harian,
        // karena pelanggan yang sama bisa membeli berkali-kali.
        "pelanggan"    => ["label" => "Pelanggan aktif", "satuan" => "angka", "ikon" => "👥", "jumlahan" => false],
    ];

    $kpi = [];
    foreach ($definisiKpi as $kunci => $def) {
        $nilai = $kini[$kunci];
        $proyeksi = $def["jumlahan"]
            ? eis_proyeksi((float) $nilai, $P["hari_berjalan"], $P["hari_bulan"])
            : null;

        $nilaiTarget = ($target && isset($kolomTarget[$kunci])) ? (float) $target[$kolomTarget[$kunci]] : 0.0;
        $capaianProyeksi = ($proyeksi && $nilaiTarget > 0)
            ? round(($proyeksi["nilai"] / $nilaiTarget) * 100, 1)
            : null;

        $mom = mis_delta($nilai, $lalu[$kunci]);

        // Lampu: kalau ada target, nilai dari proyeksi terhadap target.
        // Tanpa target, cukup dibanding bulan lalu pada tanggal yang sama.
        if ($capaianProyeksi !== null) {
            $lampu = eis_lampu($capaianProyeksi, 100, 85);
            $dasarLampu = "proyeksi akhir bulan terhadap target";
        } elseif ($mom["persen"] !== null) {
            $lampu = eis_lampu($mom["persen"], 0, -10);
            $dasarLampu = "perubahan dari bulan lalu pada tanggal yang sama";
        } else {
            // Tanpa target dan tanpa pembanding, angka sebesar apa pun tidak
            // bisa dibilang baik atau buruk.
            $lampu = "abu";
            $dasarLampu = "bulan lalu belum ada data pembanding";
        }

        $kpi[] = [
            "kode"        => $kunci,
            "label"       => $def["label"],
            "ikon"        => $def["ikon"],
            "satuan"      => $def["satuan"],
            "nilai"       => $nilai,
            "lampu"       => $lampu,
            "dasar_lampu" => $dasarLampu,
            "mom"         => $mom,
            // Null artinya tahun lalu belum ada data, bukan nol persen.
            "yoy"         => $tahunLalu[$kunci] > 0 ? mis_delta($nilai, $tahunLalu[$kunci]) : null,
            "proyeksi"    => $proyeksi,
            "target"      => $nilaiTarget > 0 ? (int) round($nilaiTarget) : null,
            "pencapaian"  => $nilaiTarget > 0 ? mis_pencapaian($nilai, $nilaiTarget) : null,
            "capaian_proyeksi" => $capaianProyeksi,
            "spark"       => array_map(static fn($b) => $b[$kunci], $deret),
        ];
    }

    /* ---------------------------------------- bahan kartu skor */

    // Pelanggan baru bulan ini, dan berapa yang sudah pernah membeli sebelumnya.
    $baru = $pdo->prepare(
        "SELECT COUNT(*) FROM (
            SELECT id_pengguna, MIN(DATE(tanggal_transaksi)) AS pertama
            FROM transaksi WHERE status_transaksi <> ? GROUP BY id_pengguna
         ) a WHERE a.pertama BETWEEN ? AND ?"
    );
    $baru->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);
    $pelangganBaru = (int) $baru->fetchColumn();

    $baru->execute([MIS_STATUS_BATAL, $P["bulan_lalu"]["from"], $P["bulan_lalu"]["to"]]);
    $pelangganBaruLalu = (int) $baru->fetchColumn();

    $pelangganKembali = max(0, $kini["pelanggan"] - $pelangganBaru);
    $rasioKembali = $kini["pelanggan"] > 0 ? round(($pelangganKembali / $kini["pelanggan"]) * 100, 1) : null;

    // Pesanan yang menggantung lebih dari dua hari, sama dengan gejala G04 di ES.
    $tertunda = (int) $pdo->query(
        "SELECT COUNT(*) FROM transaksi
         WHERE status_transaksi NOT IN ('selesai','dibatalkan')
           AND TIMESTAMPDIFF(HOUR, tanggal_transaksi, NOW()) > 48"
    )->fetchColumn();

    $aktif = (int) $pdo->query(
        "SELECT COUNT(*) FROM transaksi WHERE status_transaksi NOT IN ('selesai','dibatalkan')"
    )->fetchColumn();

    // Lama proses dihitung 30 hari ke belakang supaya awal bulan tetap ada datanya.
    $lama = $pdo->prepare(
        "SELECT AVG(TIMESTAMPDIFF(HOUR, tanggal_transaksi, waktu_selesai)) AS jam, COUNT(*) AS n
         FROM transaksi
         WHERE status_transaksi = 'selesai' AND waktu_selesai IS NOT NULL
           AND DATE(waktu_selesai) >= ?"
    );
    $lama->execute([date("Y-m-d", strtotime("-29 day"))]);
    $l = $lama->fetch();
    $jamProses = (int) $l["n"] > 0 ? round((float) $l["jam"], 1) : null;

    $stok = $pdo->query(
        "SELECT COUNT(*) AS total, SUM(stok > stok_minimum) AS aman, SUM(stok = 0) AS habis
         FROM produk WHERE is_aktif = 1"
    )->fetch();
    $persenStokAman = (int) $stok["total"] > 0
        ? round(((int) $stok["aman"] / (int) $stok["total"]) * 100, 1)
        : null;

    // Titik impas bulan berjalan, memakai asumsi biaya tetap dari DSS.
    $parameter = dss_parameter($pdo);
    $jual = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah),0) qty, COALESCE(SUM(d.subtotal),0) omzet,
                COALESCE(SUM(d.jumlah * p.harga_modal),0) modal
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p    ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
    );
    $jual->execute([MIS_STATUS_BATAL, $P["from"], $P["to"]]);
    $j = $jual->fetch();

    $impas = null;
    if ((float) $j["qty"] > 0) {
        $volume = (float) $j["qty"];
        $impas = dss_titik_impas(
            $parameter["biaya_tetap_bulanan"] * ($P["hari_berjalan"] / $P["hari_bulan"]),
            (float) $j["omzet"] / $volume,
            (float) $j["modal"] / $volume,
            $volume
        );
    }

    // OAS: pegawai yang benar-benar memakai sistem seminggu terakhir.
    $pegawai = $pdo->query(
        "SELECT COUNT(*) AS total,
                SUM(terakhir_login IS NOT NULL AND terakhir_login >= NOW() - INTERVAL 7 DAY) AS aktif
         FROM pengguna
         WHERE role IN ('staff','manager','admin') AND status_akun = 'aktif'"
    )->fetch();
    $persenPegawaiAktif = (int) $pegawai["total"] > 0
        ? round(((int) $pegawai["aktif"] / (int) $pegawai["total"]) * 100, 1)
        : null;

    // KMS: panduan yang sudah boleh dipakai, dan antrean yang mengendap.
    $panduan = $pdo->query(
        "SELECT SUM(status IN ('terbit','internal')) AS tayang,
                SUM(status = 'diajukan' AND waktu_diubah < NOW() - INTERVAL 3 DAY) AS mengendap,
                SUM(status = 'diajukan') AS antre
         FROM pengetahuan"
    )->fetch();
    $panduanTayang = (int) $panduan["tayang"];
    $panduanMengendap = (int) $panduan["mengendap"];

    /* ---------------------------------- ES: sorotan sistem pakar */
    $es = ["siap" => false, "galat" => null, "hitung" => ["kritis" => 0, "perhatian" => 0, "info" => 0], "daftar" => []];

    try {
        $basis = es_basis($pdo);

        if ($basis["aturan"]) {
            $es["siap"] = true;
            $dariEs = date("Y-m-d", strtotime("-29 day"));
            $fakta = es_kumpulkan_fakta($pdo, $dariEs, date("Y-m-d"), 30);

            $peta = [];
            foreach ($fakta as $f) {
                $peta[$f["kode"]] = $f["cf"];
            }

            $kesimpulan = [];
            foreach (es_runut_maju($peta, $basis["aturan"]) as $kode => $hasil) {
                if ($hasil["cf"] < ES_AMBANG_TAMPIL || !isset($basis["diagnosa"][$kode])) {
                    continue;
                }
                $kesimpulan[] = es_bentuk_kesimpulan(
                    $basis["diagnosa"][$kode],
                    $hasil["cf"],
                    $hasil["jejak"],
                    $basis["gejala"]
                );
            }

            $bobot = ["kritis" => 3, "perhatian" => 2, "info" => 1];
            usort($kesimpulan, static function (array $a, array $b) use ($bobot): int {
                $s = $bobot[$b["tingkat"]] <=> $bobot[$a["tingkat"]];
                return $s !== 0 ? $s : ($b["cf"] <=> $a["cf"]);
            });

            foreach ($kesimpulan as $k) {
                $es["hitung"][$k["tingkat"]]++;
            }

            // Pimpinan cukup melihat kesimpulan dan langkah pertamanya.
            // Rantai penalaran lengkap ada di halaman Sistem Pakar.
            $es["daftar"] = array_map(static function (array $k): array {
                $langkah = preg_split('/\n+/', trim((string) $k["saran"]));
                return [
                    "kode"      => $k["kode"],
                    "nama"      => $k["nama"],
                    "tingkat"   => $k["tingkat"],
                    "keyakinan" => $k["keyakinan"],
                    "penjelasan" => $k["penjelasan"],
                    "langkah_pertama" => preg_replace('/^\s*(?:[-•*]|\d+[.)])\s*/u', "", $langkah[0] ?? ""),
                    "jumlah_bukti" => count($k["penalaran"]),
                    "tautan_panel" => $k["tautan_panel"],
                    "panduan"   => $k["panduan"],
                ];
            }, array_slice($kesimpulan, 0, 4));
        }
    } catch (Throwable $e) {
        // Sistem pakar yang gagal tidak boleh membuat seluruh kokpit gagal.
        $es["galat"] = $e->getMessage();
    }

    /* -------------------------- data eksternal (pembeda dari MIS) */
    $eks = null;
    try {
        $eks = eis_analisis_eksternal($pdo);
    } catch (Throwable $e) {
        // Data luar yang gagal dibaca tidak boleh membuat kokpit gagal.
        $eks = null;
    }
    $adaEks = $eks && $eks["jumlah_data"] > 0;
    $hargaEks = $eks["harga"] ?? null;
    $bahanEks = $eks["bahan_baku"] ?? null;
    $bandingEks = $eks["pasar"]["banding"] ?? null;

    /* ---------------------------------- kartu skor berimbang */

    $momOmzet = mis_delta($kini["omzet"], $lalu["omzet"]);
    $capaianOmzet = $kpi[0]["capaian_proyeksi"];

    if ($target && (int) $target["target_pelanggan_baru"] > 0) {
        $proyeksiBaru = eis_proyeksi($pelangganBaru, $P["hari_berjalan"], $P["hari_bulan"])["nilai"];
        $capaianBaru = round(($proyeksiBaru / (int) $target["target_pelanggan_baru"]) * 100, 1);
        $lampuBaru = eis_lampu($capaianBaru, 100, 85);
        $sasaranBaru = "Proyeksi >= target " . (int) $target["target_pelanggan_baru"] . " orang";
        $ketBaru = "Diproyeksikan $proyeksiBaru orang di akhir bulan ($capaianBaru% target).";
    } else {
        $deltaBaru = mis_delta($pelangganBaru, $pelangganBaruLalu);
        $lampuBaru = $deltaBaru["persen"] === null
            ? ($pelangganBaru > 0 ? "hijau" : "abu")
            : eis_lampu($deltaBaru["persen"], 0, -20);
        $sasaranBaru = "Tidak turun dari bulan lalu";
        $ketBaru = "Bulan lalu pada tanggal yang sama: $pelangganBaruLalu orang.";
    }

    $perspektif = [
        [
            "kode" => "keuangan",
            "label" => "Keuangan",
            "ikon" => "💰",
            "pertanyaan" => "Apakah toko menghasilkan uang sesuai rencana?",
            "indikator" => [
                eis_indikator(
                    "proyeksi_target", "Proyeksi omzet vs target", "MIS",
                    $capaianOmzet, "persen",
                    $capaianOmzet === null ? "abu" : eis_lampu($capaianOmzet, 100, 85),
                    ">= 100% target",
                    $capaianOmzet === null
                        ? "Target bulan ini belum ditetapkan, jadi belum bisa dinilai."
                        : "Akhir bulan diperkirakan " . rupiah($kpi[0]["proyeksi"]["nilai"])
                            . " dari target " . rupiah((int) $kpi[0]["target"]) . ".",
                    "/manager/mis?tab=target"
                ),
                eis_indikator(
                    "pertumbuhan_omzet", "Pertumbuhan omzet", "MIS",
                    $momOmzet["persen"], "persen",
                    $momOmzet["persen"] === null ? "abu" : eis_lampu($momOmzet["persen"], 0, -10),
                    "Tidak turun dari bulan lalu",
                    "Dibanding tanggal 1-" . $P["hari_berjalan"] . " bulan lalu ("
                        . rupiah((int) $lalu["omzet"]) . ").",
                    "/manager/mis?tab=penjualan"
                ),
                eis_indikator(
                    "margin", "Margin kotor", "MIS",
                    $kini["margin_persen"], "persen",
                    eis_lampu($kini["margin_persen"], 30, 20),
                    ">= 30%",
                    "Laba kotor dibagi omzet. Turun berarti harga modal naik atau banyak diskon.",
                    "/manager/mis?tab=produk"
                ),
                eis_indikator(
                    "titik_impas", "Capaian titik impas", "DSS",
                    $impas["capaian_persen"] ?? null, "persen",
                    isset($impas["capaian_persen"]) ? eis_lampu($impas["capaian_persen"], 100, 80) : "abu",
                    ">= 100%",
                    isset($impas["bep_unit"])
                        ? "Terjual " . $impas["volume_sekarang"] . " dari " . $impas["bep_unit"]
                            . " unit yang dibutuhkan untuk menutup biaya tetap bulan berjalan."
                        : ($impas["pesan"] ?? "Belum ada penjualan bulan ini."),
                    "/manager/dss?tab=impas"
                ),
            ],
        ],
        [
            "kode" => "pelanggan",
            "label" => "Pelanggan",
            "ikon" => "🙋",
            "pertanyaan" => "Apakah pelanggan datang, kembali, dan puas?",
            "indikator" => [
                eis_indikator(
                    "pelanggan_baru", "Pelanggan baru", "MIS",
                    $pelangganBaru, "angka", $lampuBaru, $sasaranBaru, $ketBaru,
                    "/manager/mis?tab=pelanggan"
                ),
                eis_indikator(
                    "pelanggan_kembali", "Pelanggan yang kembali", "MIS",
                    $rasioKembali, "persen",
                    eis_lampu($rasioKembali, 40, 20),
                    ">= 40% pembeli bulan ini",
                    "$pelangganKembali dari " . $kini["pelanggan"] . " pembeli bulan ini pernah membeli sebelumnya.",
                    "/manager/mis?tab=pelanggan"
                ),
                eis_indikator(
                    "pembatalan", "Tingkat pembatalan", "TPS",
                    $kini["rasio_batal"], "persen",
                    eis_lampu($kini["rasio_batal"], 5, 10, false),
                    "<= 5%",
                    $kini["order_batal"] . " pesanan batal bulan ini.",
                    "/manager/pesanan"
                ),
            ],
        ],
        [
            "kode" => "proses",
            "label" => "Proses internal",
            "ikon" => "⚙️",
            "pertanyaan" => "Apakah pesanan diproses cepat dan barang tersedia?",
            "indikator" => [
                eis_indikator(
                    "tertunda", "Pesanan tertunda > 2 hari", "TPS",
                    $tertunda, "angka",
                    eis_lampu($tertunda, 0, 2, false),
                    "0 pesanan",
                    "Dari $aktif pesanan yang sedang berjalan.",
                    "/manager/pesanan"
                ),
                eis_indikator(
                    "lama_proses", "Lama pesanan sampai selesai", "TPS",
                    $jamProses, "jam",
                    eis_lampu($jamProses, 48, 96, false),
                    "<= 2 hari",
                    $jamProses === null
                        ? "Belum ada pesanan selesai 30 hari terakhir."
                        : "Rata-rata dari " . (int) $l["n"] . " pesanan selesai 30 hari terakhir.",
                    "/manager/mis?tab=operasional"
                ),
                eis_indikator(
                    "stok_aman", "Produk dengan stok aman", "TPS",
                    $persenStokAman, "persen",
                    eis_lampu($persenStokAman, 90, 75),
                    ">= 90% produk aktif",
                    (int) $stok["aman"] . " dari " . (int) $stok["total"] . " produk aktif di atas stok minimum, "
                        . (int) $stok["habis"] . " habis.",
                    "/manager/produk"
                ),
                eis_indikator(
                    "diagnosa_kritis", "Masalah kritis menurut sistem pakar", "ES",
                    $es["siap"] ? (float) $es["hitung"]["kritis"] : null, "angka",
                    $es["siap"] ? eis_lampu($es["hitung"]["kritis"], 0, 1, false) : "abu",
                    "0 diagnosa kritis",
                    $es["siap"]
                        ? $es["hitung"]["kritis"] . " kritis, " . $es["hitung"]["perhatian"] . " perlu perhatian."
                        : "Basis pengetahuan sistem pakar belum diisi.",
                    "/manager/pakar"
                ),
            ],
        ],
        [
            "kode" => "pertumbuhan",
            "label" => "Tim & pengetahuan",
            "ikon" => "🌱",
            "pertanyaan" => "Apakah tim aktif dan pengetahuannya terawat?",
            "indikator" => [
                eis_indikator(
                    "pegawai_aktif", "Pegawai aktif 7 hari terakhir", "OAS",
                    $persenPegawaiAktif, "persen",
                    eis_lampu($persenPegawaiAktif, 80, 50),
                    ">= 80% pegawai",
                    (int) $pegawai["aktif"] . " dari " . (int) $pegawai["total"] . " akun pegawai login seminggu terakhir.",
                    "/manager/tim"
                ),
                eis_indikator(
                    "panduan_tayang", "Panduan kerja yang tayang", "KMS",
                    $panduanTayang, "angka",
                    eis_lampu($panduanTayang, 5, 2),
                    ">= 5 panduan",
                    "Panduan yang sudah disetujui admin, untuk publik maupun internal.",
                    "/manager/pengetahuan"
                ),
                eis_indikator(
                    "panduan_mengendap", "Panduan menunggu > 3 hari", "KMS",
                    $panduanMengendap, "angka",
                    eis_lampu($panduanMengendap, 0, 2, false),
                    "0 panduan",
                    (int) $panduan["antre"] . " panduan sedang menunggu keputusan admin.",
                    "/manager/pengetahuan"
                ),
            ],
        ],
    ];

    /*
     * Sudut pandang kelima: LINGKUNGAN LUAR. Tidak ada di MIS, karena
     * sumbernya bukan transaksi toko melainkan pengamatan pasar yang
     * dicatat pimpinan di tab Pasar & Pesaing.
     */
    $perspektif[] = [
        "kode" => "eksternal",
        "label" => "Posisi di pasar",
        "ikon" => "🌍",
        "pertanyaan" => "Bagaimana posisi toko dibanding pesaing dan pasar di luar sana?",
        "eksternal" => true,
        "indikator" => [
            eis_indikator(
                "harga_pesaing", "Jarak harga dari pesaing", "EXT",
                $hargaEks && $hargaEks["produk"] ? $hargaEks["rata_abs"] : null, "persen",
                $hargaEks && $hargaEks["produk"] ? $hargaEks["lampu"] : "abu",
                "rata-rata jarak <= 5%",
                $hargaEks && $hargaEks["produk"]
                    ? count($hargaEks["produk"]) . " produk dibandingkan: " . $hargaEks["lebih_mahal"]
                        . " lebih mahal, " . $hargaEks["setara"] . " setara, " . $hargaEks["lebih_murah"]
                        . " lebih murah dari pesaing."
                    : "Belum ada harga pesaing yang dicatat.",
                "/manager/eis?tab=pasar"
            ),
            eis_indikator(
                "tekanan_bahan", "Tekanan harga bahan baku", "EXT",
                $bahanEks["dampak_modal_persen"] ?? null, "persen",
                $bahanEks["lampu"] ?? "abu",
                "kenaikan modal <= 2%",
                isset($bahanEks["dampak_modal_persen"])
                    ? "Harga bahan 3 bulan terakhir mendorong modal naik sekitar " . $bahanEks["dampak_modal_persen"]
                        . "%. Margin " . ($bahanEks["margin_kini"] ?? "–") . "% bisa turun ke "
                        . ($bahanEks["margin_perkiraan"] ?? "–") . "% kalau harga jual tetap."
                    : "Belum ada harga bahan baku yang dicatat.",
                "/manager/eis?tab=pasar"
            ),
            eis_indikator(
                "tumbuh_vs_pasar", "Pertumbuhan vs pasar", "EXT",
                $bandingEks["selisih_poin"] ?? null, "persen",
                $bandingEks["lampu"] ?? "abu",
                "tumbuh >= pasar",
                $bandingEks && $bandingEks["kita_persen"] !== null
                    ? $bandingEks["bulan"] . ": Sangcok " . $bandingEks["kita_persen"] . "%, pasar "
                        . $bandingEks["pasar_persen"] . "%. " . $bandingEks["arti"]
                    : "Belum ada data pertumbuhan pasar.",
                "/manager/eis?tab=pasar"
            ),
        ],
    ];

    $semua = [];
    foreach ($perspektif as $i => $p) {
        $perspektif[$i]["skor"] = eis_skor($p["indikator"]);
        $perspektif[$i]["status"] = eis_status_skor($perspektif[$i]["skor"]);
        $semua = array_merge($semua, $p["indikator"]);
    }

    $skor = eis_skor($semua);
    $status = eis_status_skor($skor);

    /* ------------------------------------- status per lapisan */
    $infoLapisan = [
        "TPS" => ["label" => "Transaksi", "ikon" => "🧾", "tautan" => "/manager/pesanan",
                  "ringkas" => "$aktif pesanan berjalan, $tertunda tertunda lebih dari 2 hari."],
        "OAS" => ["label" => "Kerja kantor", "ikon" => "🗂️", "tautan" => "/manager/tim",
                  "ringkas" => (int) $pegawai["aktif"] . " dari " . (int) $pegawai["total"] . " pegawai aktif minggu ini."],
        "KMS" => ["label" => "Pengetahuan", "ikon" => "📚", "tautan" => "/manager/pengetahuan",
                  "ringkas" => "$panduanTayang panduan tayang, " . (int) $panduan["antre"] . " menunggu keputusan."],
        "MIS" => ["label" => "Informasi manajemen", "ikon" => "🎯", "tautan" => "/manager/mis",
                  "ringkas" => $capaianOmzet !== null
                      ? "Omzet diproyeksikan $capaianOmzet% dari target bulan ini."
                      : "Target bulan ini belum ditetapkan."],
        "DSS" => ["label" => "Pendukung keputusan", "ikon" => "🧭", "tautan" => "/manager/dss",
                  "ringkas" => isset($impas["capaian_persen"])
                      ? "Titik impas bulan berjalan tercapai " . $impas["capaian_persen"] . "%."
                      : "Belum ada penjualan untuk dihitung modelnya."],
        "ES"  => ["label" => "Sistem pakar", "ikon" => "🧠", "tautan" => "/manager/pakar",
                  "ringkas" => $es["siap"]
                      ? $es["hitung"]["kritis"] . " diagnosa kritis, " . $es["hitung"]["perhatian"] . " perlu perhatian."
                      : "Basis pengetahuan belum diisi."],
        "EXT" => ["label" => "Data eksternal", "ikon" => "🌍", "tautan" => "/manager/eis?tab=pasar",
                  "ringkas" => $adaEks
                      ? $eks["jumlah_data"] . " pengamatan pasar, terakhir " . date("d/m/Y", strtotime($eks["terakhir_dicatat"]))
                          . ($eks["basi"] ? " (sudah lama, perbarui)." : ".")
                      : "Belum ada data luar yang dicatat."],
    ];

    $lapisan = [];
    foreach ($infoLapisan as $kode => $info) {
        $milik = array_values(array_filter($semua, static fn($i) => $i["lapisan"] === $kode));
        $lapisan[] = array_merge($info, [
            "kode"   => $kode,
            "lampu"  => eis_lampu_terburuk(array_column($milik, "lampu")),
            "jumlah_indikator" => count($milik),
        ]);
    }

    /* --------------------------- ringkasan eksekutif dalam kalimat */
    $kalimat = [];
    $kalimat[] = "Omzet " . $P["label"] . " sejauh ini " . rupiah($kini["omzet"])
        . " dari " . $kini["jumlah_order"] . " pesanan"
        . ($momOmzet["persen"] !== null
            ? ", " . ($momOmzet["arah"] === "turun" ? "turun " : "naik ") . abs($momOmzet["persen"]) . "% dari bulan lalu pada tanggal yang sama"
            : "")
        . ".";

    if ($kpi[0]["proyeksi"]) {
        $kalimat[] = "Dengan laju " . rupiah($kpi[0]["proyeksi"]["laju_harian"]) . " per hari, akhir bulan diperkirakan "
            . rupiah($kpi[0]["proyeksi"]["nilai"])
            . ($capaianOmzet !== null ? " ($capaianOmzet% dari target)" : "")
            . ".";
    }

    $merah = array_values(array_filter($semua, static fn($i) => $i["lampu"] === "merah"));
    if ($merah) {
        $kalimat[] = "Perlu tindakan: " . implode(", ", array_map(
            static fn($i) => mb_strtolower($i["label"]),
            array_slice($merah, 0, 3)
        )) . ".";
    }

    // Kalimat dari luar toko: hal yang tidak mungkin muncul di laporan MIS.
    if ($bandingEks && $bandingEks["kita_persen"] !== null) {
        $kalimat[] = "Di luar toko: pasar tumbuh " . $bandingEks["pasar_persen"] . "% pada " . $bandingEks["bulan"]
            . ", Sangcok " . $bandingEks["kita_persen"] . "%"
            . ($bandingEks["selisih_poin"] >= 0 ? ", jadi pangsa pasar membesar." : ", jadi pangsa pasar menyusut.");
    }
    if (isset($bahanEks["dampak_modal_persen"]) && $bahanEks["dampak_modal_persen"] > 2) {
        $kalimat[] = "Harga bahan baku mendorong modal naik sekitar " . $bahanEks["dampak_modal_persen"]
            . "%; pertimbangkan penyesuaian harga jual.";
    }

    if ($es["daftar"] && $es["daftar"][0]["tingkat"] !== "info") {
        $kalimat[] = "Sistem pakar menyimpulkan: " . $es["daftar"][0]["nama"]
            . " (yakin " . $es["daftar"][0]["keyakinan"]["persen"] . "%).";
    }

    sukses([
        "periode"   => $P,
        "kesegaran" => eis_kesegaran($pdo),
        // Jangan dinamai "status": kunci itu dipakai sukses() untuk "success".
        "kesehatan" => array_merge($status, ["skor" => $skor]),
        "ringkasan_eksekutif" => $kalimat,
        "kpi"       => $kpi,
        "spark_label" => array_column($deret, "label"),
        "perspektif" => $perspektif,
        "lapisan"   => $lapisan,
        "sorotan"   => $es,
        "target"    => $target ? [
            "periode" => $target["periode"],
            "catatan" => $target["catatan"],
        ] : null,
    ]);
}

/* ===================================================================
 *  2. TREN JANGKA PANJANG
 *     Pimpinan tidak menilai dari satu minggu. Yang dilihat arah
 *     beberapa bulan, dan apakah tahun ini lebih baik dari tahun lalu.
 * =================================================================== */
if ($action === "tren") {
    $jumlah = angka("bulan", 12);
    if (!in_array($jumlah, [6, 12, 24], true)) {
        $jumlah = 12;
    }

    // Diambil 12 bulan lebih banyak supaya tiap bulan punya pembanding tahun lalu.
    $penuh = eis_deret_bulanan($pdo, eis_daftar_bulan($jumlah + 12));
    $bulanIni = date("Y-m");

    $tampil = [];
    foreach (array_slice($penuh, 12, null, true) as $ym => $b) {
        $sebelumnya = date("Y-m", strtotime("$ym-01 -1 month"));
        $tahunLalu  = date("Y-m", strtotime("$ym-01 -1 year"));

        $b["berjalan"] = $ym === $bulanIni;
        $b["mom"] = isset($penuh[$sebelumnya]) ? mis_delta($b["omzet"], $penuh[$sebelumnya]["omzet"]) : null;
        $b["yoy"] = ($penuh[$tahunLalu]["omzet"] ?? 0) > 0
            ? mis_delta($b["omzet"], $penuh[$tahunLalu]["omzet"])
            : null;
        $b["omzet_tahun_lalu"] = $penuh[$tahunLalu]["omzet"] ?? 0;
        $tampil[] = $b;
    }

    /* ------------------------------------- tahun berjalan (YTD) */
    $hariIni = date("Y-m-d");
    $ytdKini = eis_rekap($pdo, date("Y-01-01"), $hariIni);
    $ytdLalu = eis_rekap(
        $pdo,
        date("Y-01-01", strtotime("-1 year")),
        date("Y-m-d", strtotime("-1 year"))
    );

    $ytd = [];
    foreach (["omzet", "laba_kotor", "jumlah_order", "pelanggan"] as $k) {
        $ytd[$k] = [
            "nilai" => $ytdKini[$k],
            "tahun_lalu" => $ytdLalu[$k],
            "delta" => $ytdLalu[$k] > 0 ? mis_delta($ytdKini[$k], $ytdLalu[$k]) : null,
        ];
    }

    /* ----------------------------------------------- arah tren */
    // Hanya bulan yang sudah lengkap, dimulai dari bulan pertama yang ada
    // penjualan. Bulan kosong sebelum toko mulai berjualan bukan "tren turun".
    $lengkap = array_values(array_filter($tampil, static fn($b) => !$b["berjalan"]));
    while ($lengkap && $lengkap[0]["omzet"] === 0) {
        array_shift($lengkap);
    }

    // Kalau pencatatan berhenti (data basi), bulan sesudah transaksi terakhir
    // bukan bukti penjualan anjlok, melainkan belum diisi. Bulan itu tidak
    // ikut dihitung, dan pembaca diberi tahu.
    $kesegaran = eis_kesegaran($pdo);
    $dipotongSampai = null;
    if ($kesegaran["basi"] && $kesegaran["tanggal"]) {
        $bulanTerakhir = substr($kesegaran["tanggal"], 0, 7);
        $sebelumPotong = count($lengkap);
        $lengkap = array_values(array_filter($lengkap, static fn($b) => $b["bulan"] <= $bulanTerakhir));
        if (count($lengkap) < $sebelumPotong) {
            $dipotongSampai = eis_nama_bulan($bulanTerakhir);
        }
    }

    $arah = null;
    if (count($lengkap) >= 3) {
        $omzetLengkap = array_column($lengkap, "omzet");
        $reg = dss_regresi_linear($omzetLengkap);
        $rata = array_sum($omzetLengkap) / count($omzetLengkap);

        if ($reg && $rata > 0) {
            $perBulan = ($reg["b"] / $rata) * 100;
            $arah = [
                "kode"   => $perBulan > 2 ? "naik" : ($perBulan < -2 ? "turun" : "stabil"),
                "persen_per_bulan" => round($perBulan, 1),
                "rupiah_per_bulan" => (int) round($reg["b"]),
                "dasar_bulan" => count($lengkap),
                "dipotong_sampai" => $dipotongSampai,
                "metode" => "Regresi linear atas omzet bulanan yang sudah lengkap",
            ];
        }
    }

    $berisi = array_values(array_filter($tampil, static fn($b) => $b["omzet"] > 0));
    $terbaik = null;
    foreach ($berisi as $b) {
        if (!$terbaik || $b["omzet"] > $terbaik["omzet"]) {
            $terbaik = $b;
        }
    }

    $P = eis_periode_berjalan();
    $omzetBulanIni = end($tampil)["omzet"] ?? 0;

    sukses([
        "jumlah_bulan" => $jumlah,
        "deret"   => $tampil,
        "ytd"     => [
            "tahun"     => (int) date("Y"),
            "sampai"    => $hariIni,
            "ukuran"    => $ytd,
        ],
        "analisis" => [
            "arah"            => $arah,
            "bulan_terbaik"   => $terbaik ? ["bulan" => $terbaik["bulan"], "label" => eis_nama_bulan($terbaik["bulan"]), "omzet" => $terbaik["omzet"]] : null,
            "rata_rata_bulanan" => $berisi ? (int) round(array_sum(array_column($berisi, "omzet")) / count($berisi)) : 0,
            "bulan_berisi"    => count($berisi),
            "proyeksi_bulan_ini" => eis_proyeksi((float) $omzetBulanIni, $P["hari_berjalan"], $P["hari_bulan"]),
        ],
        "kesegaran" => $kesegaran,
    ]);
}

/* ===================================================================
 *  3. PENELUSURAN (DRILL-DOWN)
 *     Dari total satu bulan turun ke kategori, lalu ke produk di dalam
 *     kategori itu. Ciri khas EIS: angka ringkas yang bisa dibuka.
 * =================================================================== */
if ($action === "telusur") {
    $bulan = teks("bulan", date("Y-m"));
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
        gagal("Format bulan harus YYYY-MM.");
    }

    $dimensi = teks("dimensi", "kategori");
    if (!in_array($dimensi, ["kategori", "produk", "metode", "pelanggan"], true)) {
        gagal("Dimensi tidak dikenal. Pilih kategori, produk, metode, atau pelanggan.");
    }

    $idKategori = input("kategori");
    $idKategori = ($idKategori === null || $idKategori === "") ? null : (int) $idKategori;

    // Bulan berjalan dibanding bulan lalu pada tanggal yang sama.
    // Bulan yang sudah lewat dibanding bulan sebelumnya secara penuh.
    $from = "$bulan-01";
    if ($bulan === date("Y-m")) {
        $P = eis_periode_berjalan();
        $to = $P["to"];
        $bandingFrom = $P["bulan_lalu"]["from"];
        $bandingTo = $P["bulan_lalu"]["to"];
    } else {
        $to = date("Y-m-t", strtotime($from));
        $bandingFrom = date("Y-m-01", strtotime("$from -1 month"));
        $bandingTo = date("Y-m-t", strtotime($bandingFrom));
    }

    /** Satu query per dimensi, hasilnya dipetakan per kunci. */
    $ambil = static function (string $dari, string $sampai) use ($pdo, $dimensi, $idKategori): array {
        $dasar = "FROM detail_transaksi d
                  JOIN transaksi t ON t.id_transaksi = d.id_transaksi
                  JOIN produk p    ON p.id_produk = d.id_produk";
        $ukuran = "COALESCE(SUM(d.subtotal), 0) AS omzet,
                   COALESCE(SUM(d.jumlah * (d.harga_satuan - p.harga_modal)), 0) AS laba,
                   COALESCE(SUM(d.jumlah), 0) AS qty,
                   COUNT(DISTINCT t.id_transaksi) AS jumlah_order";
        $syarat = "WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?";
        $params = [MIS_STATUS_BATAL, $dari, $sampai];

        switch ($dimensi) {
            case "kategori":
                $sql = "SELECT COALESCE(k.id_kategori, 0) AS kunci,
                               COALESCE(k.nama_kategori, 'Tanpa kategori') AS nama,
                               k.ikon AS ikon, $ukuran
                        $dasar LEFT JOIN kategori k ON k.id_kategori = p.id_kategori
                        $syarat
                        GROUP BY kunci, nama, ikon";
                break;

            case "produk":
                if ($idKategori !== null) {
                    $syarat .= " AND COALESCE(p.id_kategori, 0) = ?";
                    $params[] = $idKategori;
                }
                $sql = "SELECT p.id_produk AS kunci, p.nama_produk AS nama,
                               p.varian_rasa AS keterangan, $ukuran
                        $dasar $syarat
                        GROUP BY p.id_produk, p.nama_produk, p.varian_rasa";
                break;

            case "metode":
                $sql = "SELECT COALESCE(pb.metode_bayar, 'lainnya') AS kunci,
                               COALESCE(pb.metode_bayar, 'lainnya') AS nama, $ukuran
                        $dasar LEFT JOIN pembayaran pb ON pb.id_transaksi = t.id_transaksi
                        $syarat
                        GROUP BY kunci, nama";
                break;

            default: // pelanggan
                $sql = "SELECT u.id_pengguna AS kunci, u.nama_lengkap AS nama, $ukuran
                        $dasar JOIN pengguna u ON u.id_pengguna = t.id_pengguna
                        $syarat
                        GROUP BY u.id_pengguna, u.nama_lengkap";
                break;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $peta = [];
        foreach ($stmt->fetchAll() as $r) {
            $peta[(string) $r["kunci"]] = $r;
        }

        return $peta;
    };

    $kini = $ambil($from, $to);
    $lalu = $ambil($bandingFrom, $bandingTo);

    // Yang bulan lalu laku tapi bulan ini tidak sama sekali tetap ditampilkan.
    // Justru itu yang paling perlu dilihat pimpinan.
    if ($dimensi !== "pelanggan") {
        foreach ($lalu as $kunci => $r) {
            if (!isset($kini[$kunci])) {
                $kini[$kunci] = array_merge($r, ["omzet" => 0, "laba" => 0, "qty" => 0, "jumlah_order" => 0]);
            }
        }
    }

    $totalOmzet = array_sum(array_map(static fn($r) => (float) $r["omzet"], $kini));
    $totalLalu  = array_sum(array_map(static fn($r) => (float) $r["omzet"], $lalu));

    $baris = [];
    foreach ($kini as $kunci => $r) {
        $omzet = (int) round((float) $r["omzet"]);
        $laba = (int) round((float) $r["laba"]);
        $omzetLalu = (int) round((float) ($lalu[$kunci]["omzet"] ?? 0));

        $baris[] = [
            "kunci"      => $kunci,
            "nama"       => $r["nama"],
            "ikon"       => $r["ikon"] ?? null,
            "keterangan" => $r["keterangan"] ?? null,
            "omzet"      => $omzet,
            "laba"       => $laba,
            "qty"        => (int) $r["qty"],
            "jumlah_order" => (int) $r["jumlah_order"],
            "margin_persen" => $omzet > 0 ? round(($laba / $omzet) * 100, 1) : null,
            "porsi"      => $totalOmzet > 0 ? round(($omzet / $totalOmzet) * 100, 1) : 0.0,
            "omzet_lalu" => $omzetLalu,
            "delta"      => mis_delta($omzet, $omzetLalu),
            // Hanya kategori yang bisa dibuka lagi ke tingkat produk.
            "bisa_dibuka" => $dimensi === "kategori",
        ];
    }

    usort($baris, static fn($a, $b) => $b["omzet"] <=> $a["omzet"]);

    $jumlahBaris = count($baris);
    if ($dimensi === "pelanggan") {
        $baris = array_slice($baris, 0, 15);
    }

    $namaKategori = null;
    if ($idKategori !== null) {
        if ($idKategori === 0) {
            $namaKategori = "Tanpa kategori";
        } else {
            $s = $pdo->prepare("SELECT nama_kategori FROM kategori WHERE id_kategori = ?");
            $s->execute([$idKategori]);
            $namaKategori = $s->fetchColumn() ?: "Kategori #$idKategori";
        }
    }

    sukses([
        "periode" => [
            "bulan"  => $bulan,
            "label"  => eis_nama_bulan($bulan),
            "from"   => $from,
            "to"     => $to,
            "banding_from" => $bandingFrom,
            "banding_to"   => $bandingTo,
        ],
        "dimensi"  => $dimensi,
        "kategori" => $idKategori !== null ? ["id" => $idKategori, "nama" => $namaKategori] : null,
        "total"    => [
            "omzet" => (int) round($totalOmzet),
            "laba"  => (int) round(array_sum(array_map(static fn($r) => (float) $r["laba"], $kini))),
            "qty"   => (int) array_sum(array_map(static fn($r) => (int) $r["qty"], $kini)),
            "delta" => mis_delta($totalOmzet, $totalLalu),
        ],
        "baris"        => $baris,
        "jumlah_baris" => $jumlahBaris,
        "daftar_bulan" => array_map(
            static fn($ym) => ["bulan" => $ym, "label" => eis_nama_bulan($ym)],
            array_reverse(eis_daftar_bulan(12))
        ),
    ]);
}

/* ===================================================================
 *  4. PASAR & PESAING  -  DATA EKSTERNAL
 *     Yang tidak dimiliki MIS: posisi toko dibanding dunia luar.
 * =================================================================== */
if ($action === "pasar") {
    $analisis = eis_analisis_eksternal($pdo);

    $catatan = $pdo->query(
        "SELECT e.*, p.nama_produk, u.nama_lengkap AS pencatat
         FROM eis_eksternal e
         LEFT JOIN produk p   ON p.id_produk = e.id_produk
         LEFT JOIN pengguna u ON u.id_pengguna = e.dicatat_oleh
         ORDER BY e.tanggal DESC, e.id_eksternal DESC
         LIMIT 60"
    )->fetchAll();

    $produk = $pdo->query(
        "SELECT id_produk, nama_produk, harga FROM produk WHERE is_aktif = 1 ORDER BY nama_produk"
    )->fetchAll();

    // Nama yang sudah pernah dicatat, supaya pengamatan lanjutan memakai
    // nama yang persis sama dan tersambung jadi satu deret.
    $nama = $pdo->query(
        "SELECT jenis, nama, MAX(satuan) AS satuan, MAX(id_produk) AS id_produk,
                MAX(porsi_modal) AS porsi_modal, MAX(sumber) AS sumber
         FROM eis_eksternal GROUP BY jenis, nama ORDER BY jenis, nama"
    )->fetchAll();

    sukses([
        "analisis" => $analisis,
        "jenis"    => EIS_JENIS_EKSTERNAL,
        "catatan"  => array_map(static fn(array $e): array => [
            "id"          => (int) $e["id_eksternal"],
            "jenis"       => $e["jenis"],
            "nama"        => $e["nama"],
            "produk"      => $e["nama_produk"],
            "nilai"       => (float) $e["nilai"],
            "satuan"      => $e["satuan"],
            "porsi_modal" => $e["porsi_modal"] !== null ? (float) $e["porsi_modal"] : null,
            "sumber"      => $e["sumber"],
            "tanggal"     => $e["tanggal"],
            "catatan"     => $e["catatan"],
            "dicatat_oleh" => $e["pencatat"],
        ], $catatan),
        "produk" => array_map(static fn(array $p): array => [
            "id"    => (int) $p["id_produk"],
            "nama"  => $p["nama_produk"],
            "harga" => (int) round((float) $p["harga"]),
        ], $produk),
        "nama_tercatat" => array_map(static fn(array $n): array => [
            "jenis"       => $n["jenis"],
            "nama"        => $n["nama"],
            "satuan"      => $n["satuan"],
            "id_produk"   => $n["id_produk"] !== null ? (int) $n["id_produk"] : null,
            "porsi_modal" => $n["porsi_modal"] !== null ? (float) $n["porsi_modal"] : null,
            "sumber"      => $n["sumber"],
        ], $nama),
    ]);
}

if ($action === "eksternal_simpan") {
    wajib_method("POST");

    $jenis   = teks("jenis");
    $nama    = teks("nama");
    $nilai   = input("nilai");
    $tanggal = teks("tanggal", date("Y-m-d"));
    $satuan  = teks("satuan", "rupiah");
    $idProduk = input("id_produk");
    $porsi   = input("porsi_modal");

    if (!isset(EIS_JENIS_EKSTERNAL[$jenis])) {
        gagal("Jenis data eksternal tidak dikenal.");
    }
    if ($nama === "" || mb_strlen($nama) > 120) {
        gagal("Nama wajib diisi, paling panjang 120 huruf.");
    }
    if (!is_numeric($nilai)) {
        gagal("Nilai harus berupa angka.");
    }
    if (!strtotime($tanggal) || $tanggal > date("Y-m-d")) {
        gagal("Tanggal pengamatan tidak boleh kosong atau di masa depan.");
    }
    if (!in_array($satuan, ["rupiah", "rupiah/kg", "rupiah/liter", "rupiah/pcs", "persen", "indeks"], true)) {
        gagal("Satuan tidak dikenal.");
    }

    if ($jenis === "pesaing") {
        if (!$idProduk) {
            gagal("Pilih produk Sangcok yang dibandingkan dengan produk pesaing ini.");
        }
        $cek = $pdo->prepare("SELECT 1 FROM produk WHERE id_produk = ?");
        $cek->execute([(int) $idProduk]);
        if (!$cek->fetchColumn()) {
            gagal("Produk pembanding tidak ditemukan.");
        }
        if ((float) $nilai <= 0) {
            gagal("Harga pesaing harus lebih dari nol.");
        }
    } else {
        $idProduk = null;
    }

    if ($jenis === "bahan_baku") {
        if ($porsi === null || $porsi === "" || !is_numeric($porsi) || (float) $porsi < 0 || (float) $porsi > 100) {
            gagal("Isi porsi bahan ini terhadap harga modal, antara 0 dan 100 persen.");
        }
    } else {
        $porsi = null;
    }

    $pdo->prepare(
        "INSERT INTO eis_eksternal (jenis, nama, id_produk, nilai, satuan, porsi_modal, sumber, tanggal, catatan, dicatat_oleh)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    )->execute([
        $jenis,
        $nama,
        $idProduk !== null ? (int) $idProduk : null,
        (float) $nilai,
        $satuan,
        $porsi !== null ? (float) $porsi : null,
        teks("sumber") ?: null,
        date("Y-m-d", strtotime($tanggal)),
        teks("catatan") ?: null,
        $saya["id"],
    ]);

    sukses(["id" => (int) $pdo->lastInsertId()], EIS_JENIS_EKSTERNAL[$jenis] . " \"$nama\" tercatat.", 201);
}

if ($action === "eksternal_hapus") {
    wajib_method("POST");

    $id = angka("id");
    $stmt = $pdo->prepare("SELECT nama, dicatat_oleh FROM eis_eksternal WHERE id_eksternal = ?");
    $stmt->execute([$id]);
    $target = $stmt->fetch();

    if (!$target) {
        gagal("Catatan tidak ditemukan.", 404);
    }
    // Sama seperti skenario DSS: manager menghapus catatannya sendiri, admin bebas.
    if ($saya["role"] !== "admin" && (int) $target["dicatat_oleh"] !== $saya["id"]) {
        gagal("Catatan ini dibuat orang lain. Hanya Admin yang bisa menghapusnya.", 403);
    }

    $pdo->prepare("DELETE FROM eis_eksternal WHERE id_eksternal = ?")->execute([$id]);

    sukses([], "Catatan \"" . $target["nama"] . "\" dihapus.");
}

gagal("Action tidak dikenal.", 404);
