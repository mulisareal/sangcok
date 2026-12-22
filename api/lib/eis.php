<?php
/**
 * Pustaka EIS (Executive Information System / Sistem Informasi Eksekutif).
 *
 * TEMPATNYA DI MANA
 * -----------------
 *   TPS  orders.php      mencatat kejadian
 *   OAS  users.php, log  jejak kerja kantor
 *   KMS  knowledge.php   pengetahuan tim
 *   MIS  mis.php         meringkas jadi laporan untuk manajer
 *   DSS  dss.php         model untuk membantu memutuskan
 *   ES   es.php          menyimpulkan seperti pakar
 *   EIS  eis.php         SATU LAYAR UNTUK PIMPINAN
 *                        "Bisnis sehat 78%. Omzet bulan ini diproyeksikan
 *                         Rp 9,4 jt (104% target). Yang perlu Anda tahu:
 *                         operasional tersendat di verifikasi pembayaran."
 *
 * BEDANYA DENGAN MIS
 * ------------------
 * MIS dibaca manajer untuk mengelola: banyak laporan, banyak rincian,
 * periode bebas. EIS dibaca pimpinan untuk mengarahkan: sedikit angka,
 * sangat diringkas, tren jangka panjang, lampu lalu lintas, dan bisa
 * ditelusuri (drill-down) ke rincian kalau ada yang janggal.
 *
 * CIRI EIS YANG DIPENUHI DI SINI
 *   1. Indikator kunci (KPI) dengan lampu hijau / kuning / merah
 *   2. Kartu skor berimbang: keuangan, pelanggan, proses, pertumbuhan
 *   3. Tren jangka panjang per bulan, banding bulan lalu & tahun lalu
 *   4. Proyeksi akhir bulan dari laju penjualan sekarang
 *   5. Penelusuran dari total -> kategori -> produk
 *   6. Merangkum semua lapisan di bawahnya (TPS sampai ES) jadi satu layar
 *   7. DATA EKSTERNAL: harga pesaing, harga bahan baku, dan kondisi pasar
 *
 * Nomor 7 adalah pembeda paling tegas dari MIS. MIS hanya membaca data
 * dari dalam toko. EIS menyandingkan data dalam dengan data LUAR toko,
 * karena arah bisnis ditentukan juga oleh pesaing dan pasar. Data luar
 * dicatat manajer/pimpinan ke tabel eis_eksternal (satu-satunya tabel
 * milik EIS); selebihnya EIS membaca tabel yang diisi lapisan lain.
 */

/* ===================================================================
 *  LAMPU LALU LINTAS
 * =================================================================== */

/**
 * Ubah satu angka jadi warna lampu berdasarkan dua ambang.
 *
 * Untuk angka yang makin besar makin baik (omzet, margin), hijau kalau
 * nilainya >= ambang hijau. Untuk angka yang makin kecil makin baik
 * (pembatalan, pesanan tertunda), logikanya dibalik.
 */
function eis_lampu(?float $nilai, float $hijau, float $kuning, bool $besarItuBaik = true): string
{
    if ($nilai === null) {
        return "abu";
    }

    if ($besarItuBaik) {
        if ($nilai >= $hijau) {
            return "hijau";
        }
        return $nilai >= $kuning ? "kuning" : "merah";
    }

    if ($nilai <= $hijau) {
        return "hijau";
    }
    return $nilai <= $kuning ? "kuning" : "merah";
}

/** Bentuk satu indikator kartu skor, supaya semua indikator seragam. */
function eis_indikator(
    string $kode,
    string $label,
    string $lapisan,
    ?float $nilai,
    string $satuan,
    string $lampu,
    string $sasaran,
    string $keterangan,
    ?string $tautan = null
): array {
    return [
        "kode"       => $kode,
        "label"      => $label,
        "lapisan"    => $lapisan,       // asal datanya: TPS, OAS, KMS, MIS, DSS, ES
        "nilai"      => $nilai,
        "satuan"     => $satuan,        // rupiah | persen | angka | jam
        "lampu"      => $lampu,         // hijau | kuning | merah | abu
        "sasaran"    => $sasaran,       // teks ambang hijau, mis. ">= 30%"
        "keterangan" => $keterangan,
        "tautan"     => $tautan,        // halaman untuk menelusuri lebih dalam
    ];
}

/**
 * Nilai kesehatan 0-100 dari sekumpulan lampu.
 * Hijau dapat nilai penuh, kuning setengah, merah nol. Indikator abu
 * (datanya belum ada) tidak ikut dihitung, supaya tidak menghukum
 * toko yang memang belum menetapkan target.
 */
function eis_skor(array $indikator): ?int
{
    $nilai = ["hijau" => 1.0, "kuning" => 0.5, "merah" => 0.0];
    $dihitung = array_values(array_filter($indikator, static fn($i) => isset($nilai[$i["lampu"]])));

    if (!$dihitung) {
        return null;
    }

    $total = array_sum(array_map(static fn($i) => $nilai[$i["lampu"]], $dihitung));

    return (int) round(($total / count($dihitung)) * 100);
}

/** Arti skor bagi pimpinan. */
function eis_status_skor(?int $skor): array
{
    if ($skor === null) {
        return ["kode" => "abu", "label" => "Belum bisa dinilai"];
    }
    if ($skor >= 80) {
        return ["kode" => "hijau", "label" => "Sehat"];
    }
    if ($skor >= 60) {
        return ["kode" => "kuning", "label" => "Perlu diwaspadai"];
    }

    return ["kode" => "merah", "label" => "Butuh tindakan"];
}

/** Lampu terburuk dari beberapa lampu, dipakai untuk status per lapisan. */
function eis_lampu_terburuk(array $lampu): string
{
    foreach (["merah", "kuning", "hijau"] as $l) {
        if (in_array($l, $lampu, true)) {
            return $l;
        }
    }

    return "abu";
}

/* ===================================================================
 *  PERIODE
 * =================================================================== */

/**
 * Periode berjalan untuk kokpit: awal bulan sampai hari ini, ditambah
 * dua pembanding yang adil:
 *   - bulan lalu pada tanggal yang sama (1-2 Nov lawan 1-2 Des)
 *   - bulan yang sama tahun lalu pada tanggal yang sama
 *
 * Membandingkan 2 hari bulan ini dengan sebulan penuh bulan lalu akan
 * selalu terlihat anjlok, jadi pembandingnya ikut dipotong.
 */
function eis_periode_berjalan(?string $hariIni = null): array
{
    $hariIni = $hariIni ?? date("Y-m-d");
    $t = strtotime($hariIni);

    $tanggalKe   = (int) date("j", $t);
    $hariBulan   = (int) date("t", $t);
    $awalBulan   = date("Y-m-01", $t);

    $awalLalu = date("Y-m-01", strtotime("$awalBulan -1 month"));
    $hariLalu = (int) date("t", strtotime($awalLalu));

    $awalTahunLalu = date("Y-m-01", strtotime("$awalBulan -1 year"));
    $hariTahunLalu = (int) date("t", strtotime($awalTahunLalu));

    $potong = static function (string $awal, int $jumlahHari) use ($tanggalKe): string {
        return date("Y-m-d", strtotime($awal . " +" . (min($tanggalKe, $jumlahHari) - 1) . " day"));
    };

    return [
        "bulan"         => date("Y-m", $t),
        "label"         => eis_nama_bulan(date("Y-m", $t)),
        "from"          => $awalBulan,
        "to"            => $hariIni,
        "hari_berjalan" => $tanggalKe,
        "hari_bulan"    => $hariBulan,
        "bulan_lalu"    => ["from" => $awalLalu, "to" => $potong($awalLalu, $hariLalu)],
        "tahun_lalu"    => ["from" => $awalTahunLalu, "to" => $potong($awalTahunLalu, $hariTahunLalu)],
    ];
}

/** "2026-12" -> "Desember 2026" */
function eis_nama_bulan(string $ym, bool $pendek = false): string
{
    $panjang = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli",
                "Agustus", "September", "Oktober", "November", "Desember"];
    $singkat = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];

    [$tahun, $bulan] = array_map("intval", explode("-", $ym));
    $nama = ($pendek ? $singkat : $panjang)[$bulan - 1] ?? $ym;

    return $pendek ? $nama . " " . substr((string) $tahun, 2) : "$nama $tahun";
}

/** Daftar bulan Y-m dari yang paling lama ke yang paling baru. */
function eis_daftar_bulan(int $jumlah, ?string $bulanAkhir = null): array
{
    $akhir = strtotime(($bulanAkhir ?? date("Y-m")) . "-01");
    $daftar = [];

    for ($i = $jumlah - 1; $i >= 0; $i--) {
        $daftar[] = date("Y-m", strtotime("-$i month", $akhir));
    }

    return $daftar;
}

/* ===================================================================
 *  PENGAMBIL DATA
 * =================================================================== */

/** Angka pokok penjualan untuk satu rentang tanggal. */
function eis_rekap(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS jumlah_order,
                COALESCE(SUM(total_bayar), 0) AS omzet,
                COUNT(DISTINCT id_pengguna)   AS pelanggan
         FROM transaksi
         WHERE status_transaksi <> ? AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
    );
    $stmt->execute([MIS_STATUS_BATAL, $from, $to]);
    $r = $stmt->fetch();

    $laba = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah), 0) AS qty,
                COALESCE(SUM(d.jumlah * (d.harga_satuan - p.harga_modal)), 0) AS laba
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p    ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
    );
    $laba->execute([MIS_STATUS_BATAL, $from, $to]);
    $d = $laba->fetch();

    $batal = $pdo->prepare(
        "SELECT COUNT(*) FROM transaksi
         WHERE status_transaksi = ? AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
    );
    $batal->execute([MIS_STATUS_BATAL, $from, $to]);

    $order = (int) $r["jumlah_order"];
    $omzet = (int) round((float) $r["omzet"]);
    $labaKotor = (int) round((float) $d["laba"]);
    $jumlahBatal = (int) $batal->fetchColumn();

    return [
        "omzet"         => $omzet,
        "laba_kotor"    => $labaKotor,
        "jumlah_order"  => $order,
        "pelanggan"     => (int) $r["pelanggan"],
        "produk_terjual" => (int) $d["qty"],
        "order_batal"   => $jumlahBatal,
        "margin_persen" => $omzet > 0 ? round(($labaKotor / $omzet) * 100, 1) : null,
        "rata_rata_order" => $order > 0 ? (int) round($omzet / $order) : 0,
        "rasio_batal"   => ($order + $jumlahBatal) > 0
            ? round(($jumlahBatal / ($order + $jumlahBatal)) * 100, 1)
            : null,
    ];
}

/**
 * Deret bulanan untuk tren jangka panjang. Bulan tanpa transaksi tetap
 * muncul sebagai nol, supaya grafik tidak memampatkan sumbu waktu.
 */
function eis_deret_bulanan(PDO $pdo, array $daftarBulan): array
{
    if (!$daftarBulan) {
        return [];
    }

    $from = $daftarBulan[0] . "-01";
    $to   = date("Y-m-t", strtotime(end($daftarBulan) . "-01"));

    $utama = $pdo->prepare(
        "SELECT DATE_FORMAT(tanggal_transaksi, '%Y-%m') AS bulan,
                SUM(status_transaksi <> ?) AS jumlah_order,
                SUM(status_transaksi = ?)  AS order_batal,
                COALESCE(SUM(CASE WHEN status_transaksi <> ? THEN total_bayar END), 0) AS omzet,
                COUNT(DISTINCT CASE WHEN status_transaksi <> ? THEN id_pengguna END) AS pelanggan
         FROM transaksi
         WHERE DATE(tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY bulan"
    );
    $b = MIS_STATUS_BATAL;
    $utama->execute([$b, $b, $b, $b, $from, $to]);

    $laba = $pdo->prepare(
        "SELECT DATE_FORMAT(t.tanggal_transaksi, '%Y-%m') AS bulan,
                COALESCE(SUM(d.jumlah), 0) AS qty,
                COALESCE(SUM(d.jumlah * (d.harga_satuan - p.harga_modal)), 0) AS laba
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p    ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
         GROUP BY bulan"
    );
    $laba->execute([$b, $from, $to]);

    // Pelanggan baru = bulan transaksi pertamanya jatuh di bulan itu.
    $baru = $pdo->prepare(
        "SELECT DATE_FORMAT(pertama, '%Y-%m') AS bulan, COUNT(*) AS jumlah
         FROM (
            SELECT id_pengguna, MIN(tanggal_transaksi) AS pertama
            FROM transaksi WHERE status_transaksi <> ?
            GROUP BY id_pengguna
         ) a
         WHERE DATE(pertama) BETWEEN ? AND ?
         GROUP BY bulan"
    );
    $baru->execute([$b, $from, $to]);

    $petaUtama = [];
    foreach ($utama->fetchAll() as $r) {
        $petaUtama[$r["bulan"]] = $r;
    }
    $petaLaba = [];
    foreach ($laba->fetchAll() as $r) {
        $petaLaba[$r["bulan"]] = $r;
    }
    $petaBaru = [];
    foreach ($baru->fetchAll() as $r) {
        $petaBaru[$r["bulan"]] = (int) $r["jumlah"];
    }

    $deret = [];
    foreach ($daftarBulan as $ym) {
        $omzet = (int) round((float) ($petaUtama[$ym]["omzet"] ?? 0));
        $order = (int) ($petaUtama[$ym]["jumlah_order"] ?? 0);
        $labaKotor = (int) round((float) ($petaLaba[$ym]["laba"] ?? 0));

        $deret[$ym] = [
            "bulan"          => $ym,
            "label"          => eis_nama_bulan($ym, true),
            "omzet"          => $omzet,
            "laba_kotor"     => $labaKotor,
            "jumlah_order"   => $order,
            "order_batal"    => (int) ($petaUtama[$ym]["order_batal"] ?? 0),
            "pelanggan"      => (int) ($petaUtama[$ym]["pelanggan"] ?? 0),
            "pelanggan_baru" => $petaBaru[$ym] ?? 0,
            "produk_terjual" => (int) ($petaLaba[$ym]["qty"] ?? 0),
            "margin_persen"  => $omzet > 0 ? round(($labaKotor / $omzet) * 100, 1) : null,
            "rata_rata_order" => $order > 0 ? (int) round($omzet / $order) : 0,
        ];
    }

    return $deret;
}

/**
 * Proyeksi akhir bulan dengan laju harian (run rate).
 *
 * Sederhana tapi jujur: kalau 10 hari pertama menghasilkan 3 juta,
 * sebulan penuh diperkirakan 3 juta / 10 x 30. Di awal bulan proyeksinya
 * masih goyah, jadi ikut dikirim tingkat keyakinannya.
 */
function eis_proyeksi(float $nilaiSejauhIni, int $hariBerjalan, int $hariBulan): array
{
    $hariBerjalan = max(1, $hariBerjalan);
    $proyeksi = ($nilaiSejauhIni / $hariBerjalan) * $hariBulan;

    $keyakinan = "rendah";
    if ($hariBerjalan >= 20) {
        $keyakinan = "tinggi";
    } elseif ($hariBerjalan >= 10) {
        $keyakinan = "sedang";
    }

    return [
        "nilai"      => (int) round($proyeksi),
        "laju_harian" => (int) round($nilaiSejauhIni / $hariBerjalan),
        "keyakinan"  => $keyakinan,
        "dasar_hari" => $hariBerjalan,
    ];
}

/** Kapan transaksi terakhir tercatat. Pimpinan perlu tahu kalau datanya basi. */
function eis_kesegaran(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT MAX(DATE(tanggal_transaksi)) FROM transaksi WHERE status_transaksi <> ?");
    $stmt->execute([MIS_STATUS_BATAL]);
    $tanggal = $stmt->fetchColumn();

    if (!$tanggal) {
        return ["tanggal" => null, "umur_hari" => null, "basi" => true];
    }

    $umur = (int) floor((strtotime(date("Y-m-d")) - strtotime($tanggal)) / 86400);

    return ["tanggal" => $tanggal, "umur_hari" => $umur, "basi" => $umur > 3];
}

/* ===================================================================
 *  DATA EKSTERNAL  -  PEMBEDA UTAMA EIS DARI MIS
 *
 *  MIS hanya membaca data dari dalam toko (transaksi, stok, pelanggan).
 *  Pimpinan juga perlu tahu apa yang terjadi DI LUAR toko: harga
 *  pesaing, harga bahan baku, dan kondisi pasar. Data itu tidak pernah
 *  tercatat oleh TPS, jadi dicatat sendiri oleh manajer/pimpinan ke
 *  tabel eis_eksternal, lalu disandingkan dengan data internal.
 * =================================================================== */

const EIS_JENIS_EKSTERNAL = [
    "pesaing"           => "Harga pesaing",
    "bahan_baku"        => "Harga bahan baku",
    "pasar"             => "Indikator pasar",
    "pertumbuhan_pasar" => "Pertumbuhan pasar",
];

function pastikan_tabel_eis(PDO $pdo): void
{
    /*
     * Satu baris = satu pengamatan pada satu tanggal. Pengamatan yang
     * sama dicatat berulang dari waktu ke waktu, sehingga trennya terlihat.
     *
     *   pesaing           : harga produk pesaing, id_produk = produk Sangcok pembandingnya
     *   bahan_baku        : harga bahan, porsi_modal = berapa persen harga modal kita
     *   pasar             : indikator umum (inflasi, minat pencarian, dll.)
     *   pertumbuhan_pasar : pertumbuhan penjualan pasar camilan per bulan (%)
     */
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS eis_eksternal (
            id_eksternal  INT AUTO_INCREMENT PRIMARY KEY,
            jenis         ENUM('pesaing','bahan_baku','pasar','pertumbuhan_pasar') NOT NULL,
            nama          VARCHAR(120)  NOT NULL,
            id_produk     INT           DEFAULT NULL,
            nilai         DECIMAL(14,2) NOT NULL,
            satuan        VARCHAR(20)   NOT NULL DEFAULT 'rupiah',
            porsi_modal   DECIMAL(5,2)  DEFAULT NULL,
            sumber        VARCHAR(120)  DEFAULT NULL,
            tanggal       DATE          NOT NULL,
            catatan       VARCHAR(255)  DEFAULT NULL,
            dicatat_oleh  INT           DEFAULT NULL,
            waktu_dicatat DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_eis_eksternal (jenis, nama, tanggal),
            CONSTRAINT fk_eiseks_produk FOREIGN KEY (id_produk)
                REFERENCES produk(id_produk) ON DELETE SET NULL,
            CONSTRAINT fk_eiseks_pengguna FOREIGN KEY (dicatat_oleh)
                REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );
}

/** Persentase perubahan, null kalau pembandingnya nol atau tidak ada. */
function eis_persen_ubah(?float $kini, ?float $lalu): ?float
{
    if ($kini === null || $lalu === null || abs($lalu) < 1e-9) {
        return null;
    }

    return round((($kini - $lalu) / abs($lalu)) * 100, 1);
}

/**
 * Analisis seluruh data eksternal terhadap data internal toko.
 * Dipakai tab "Pasar & Pesaing" dan kartu skor di Kokpit.
 */
function eis_analisis_eksternal(PDO $pdo): array
{
    $baris = $pdo->query(
        "SELECT e.*, p.nama_produk, p.harga AS harga_kita, p.harga_modal AS modal_kita
         FROM eis_eksternal e
         LEFT JOIN produk p ON p.id_produk = e.id_produk
         ORDER BY e.tanggal ASC, e.id_eksternal ASC"
    )->fetchAll();

    // Kelompokkan pengamatan per seri: jenis + nama (+ produk untuk pesaing).
    $seri = [];
    foreach ($baris as $b) {
        $kunci = $b["jenis"] . "|" . $b["nama"] . "|" . ($b["id_produk"] ?? "");
        $seri[$kunci][] = $b;
    }

    /* ---------------------------------------- 1. posisi harga */
    $perProduk = [];
    foreach ($seri as $daftar) {
        $akhir = end($daftar);
        if ($akhir["jenis"] !== "pesaing" || !$akhir["id_produk"]) {
            continue;
        }
        $sebelum = count($daftar) > 1 ? $daftar[count($daftar) - 2] : null;
        $id = (int) $akhir["id_produk"];

        $perProduk[$id]["produk"] ??= [
            "id"    => $id,
            "nama"  => $akhir["nama_produk"],
            "harga" => (int) round((float) $akhir["harga_kita"]),
        ];
        $perProduk[$id]["pesaing"][] = [
            "nama"      => $akhir["nama"],
            "harga"     => (int) round((float) $akhir["nilai"]),
            "tanggal"   => $akhir["tanggal"],
            "sumber"    => $akhir["sumber"],
            "sebelum"   => $sebelum ? (int) round((float) $sebelum["nilai"]) : null,
            "perubahan_persen" => $sebelum ? eis_persen_ubah((float) $akhir["nilai"], (float) $sebelum["nilai"]) : null,
        ];
    }

    $posisi = [];
    foreach ($perProduk as $p) {
        $hargaPesaing = array_column($p["pesaing"], "harga");
        $rata = array_sum($hargaPesaing) / count($hargaPesaing);
        $selisih = eis_persen_ubah((float) $p["produk"]["harga"], $rata);

        if ($selisih > 5) {
            $arti = "Lebih mahal " . abs($selisih) . "% dari rata-rata pesaing. Pastikan kualitas dan kemasan sepadan, atau tinjau harga.";
        } elseif ($selisih < -5) {
            $arti = "Lebih murah " . abs($selisih) . "% dari rata-rata pesaing. Ada ruang untuk menaikkan harga.";
        } else {
            $arti = "Setara dengan harga pasar.";
        }

        // Pesaing yang baru saja memotong harga perlu diwaspadai.
        $memotong = array_values(array_filter(
            $p["pesaing"],
            static fn($x) => $x["perubahan_persen"] !== null && $x["perubahan_persen"] <= -5
        ));

        $posisi[] = [
            "produk"         => $p["produk"],
            "pesaing"        => $p["pesaing"],
            "rata_pesaing"   => (int) round($rata),
            "termurah"       => min($hargaPesaing),
            "termahal"       => max($hargaPesaing),
            "selisih_persen" => $selisih,
            "lampu"          => eis_lampu(abs((float) $selisih), 5, 15, false),
            "arti"           => $arti,
            "pesaing_memotong_harga" => array_column($memotong, "nama"),
        ];
    }
    usort($posisi, static fn($a, $b) => abs((float) $b["selisih_persen"]) <=> abs((float) $a["selisih_persen"]));

    $selisihSemua = array_map(static fn($p) => (float) $p["selisih_persen"], $posisi);
    $rataSelisih = $selisihSemua ? round(array_sum($selisihSemua) / count($selisihSemua), 1) : null;
    $rataAbs = $selisihSemua
        ? round(array_sum(array_map("abs", $selisihSemua)) / count($selisihSemua), 1)
        : null;

    /* -------------------------------------- 2. bahan baku */
    $bahan = [];
    foreach ($seri as $daftar) {
        $akhir = end($daftar);
        if ($akhir["jenis"] !== "bahan_baku") {
            continue;
        }

        // Pembanding strategis: pengamatan paling awal dalam 3 bulan
        // sebelum pengamatan terakhir.
        $batas = date("Y-m-d", strtotime($akhir["tanggal"] . " -3 month"));
        $awal = null;
        foreach ($daftar as $d) {
            if ($d["tanggal"] >= $batas && $d !== $akhir) {
                $awal = $d;
                break;
            }
        }
        $sebelum = count($daftar) > 1 ? $daftar[count($daftar) - 2] : null;

        $ubah3 = $awal ? eis_persen_ubah((float) $akhir["nilai"], (float) $awal["nilai"]) : null;
        $porsi = $akhir["porsi_modal"] !== null ? (float) $akhir["porsi_modal"] : null;

        $bahan[] = [
            "nama"        => $akhir["nama"],
            "satuan"      => $akhir["satuan"],
            "nilai"       => (float) $akhir["nilai"],
            "tanggal"     => $akhir["tanggal"],
            "sumber"      => $akhir["sumber"],
            "sebelum"     => $sebelum ? (float) $sebelum["nilai"] : null,
            "ubah_terakhir_persen" => $sebelum ? eis_persen_ubah((float) $akhir["nilai"], (float) $sebelum["nilai"]) : null,
            "tanggal_pembanding" => $awal["tanggal"] ?? null,
            "ubah_3bulan_persen" => $ubah3,
            "porsi_modal" => $porsi,
            // Kalau bahan ini naik X% dan porsinya Y% dari modal, modal naik X*Y/100 %.
            "dampak_modal_persen" => ($ubah3 !== null && $porsi !== null) ? round($ubah3 * $porsi / 100, 2) : null,
            "deret"       => array_map(static fn($d) => ["tanggal" => $d["tanggal"], "nilai" => (float) $d["nilai"]], array_slice($daftar, -12)),
        ];
    }

    $dampakTotal = null;
    foreach ($bahan as $b) {
        if ($b["dampak_modal_persen"] !== null) {
            $dampakTotal = ($dampakTotal ?? 0) + $b["dampak_modal_persen"];
        }
    }
    $dampakTotal = $dampakTotal !== null ? round($dampakTotal, 2) : null;

    // Margin produk 30 hari terakhir, lalu perkiraannya kalau modal ikut naik.
    $jual = $pdo->prepare(
        "SELECT COALESCE(SUM(d.subtotal),0) omzet, COALESCE(SUM(d.jumlah * p.harga_modal),0) modal
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p ON p.id_produk = d.id_produk
         WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) >= ?"
    );
    $jual->execute([MIS_STATUS_BATAL, date("Y-m-d", strtotime("-29 day"))]);
    $j = $jual->fetch();
    $omzet = (float) $j["omzet"];
    $modal = (float) $j["modal"];

    $marginKini = $omzet > 0 ? round((($omzet - $modal) / $omzet) * 100, 1) : null;
    $marginNanti = ($omzet > 0 && $dampakTotal !== null)
        ? round((($omzet - $modal * (1 + $dampakTotal / 100)) / $omzet) * 100, 1)
        : null;

    /* ----------------------------------------- 3. pasar */
    $indikator = [];
    $pertumbuhan = null;
    foreach ($seri as $daftar) {
        $akhir = end($daftar);
        if (!in_array($akhir["jenis"], ["pasar", "pertumbuhan_pasar"], true)) {
            continue;
        }
        $sebelum = count($daftar) > 1 ? $daftar[count($daftar) - 2] : null;

        $item = [
            "jenis"   => $akhir["jenis"],
            "nama"    => $akhir["nama"],
            "satuan"  => $akhir["satuan"],
            "nilai"   => (float) $akhir["nilai"],
            "tanggal" => $akhir["tanggal"],
            "sumber"  => $akhir["sumber"],
            "catatan" => $akhir["catatan"],
            "sebelum" => $sebelum ? (float) $sebelum["nilai"] : null,
            "deret"   => array_map(static fn($d) => ["tanggal" => $d["tanggal"], "nilai" => (float) $d["nilai"]], array_slice($daftar, -12)),
        ];
        $indikator[] = $item;

        if ($akhir["jenis"] === "pertumbuhan_pasar" && (!$pertumbuhan || $akhir["tanggal"] > $pertumbuhan["tanggal"])) {
            $pertumbuhan = $item;
        }
    }

    // Pertumbuhan Sangcok pada bulan yang sama dengan data pasar terakhir.
    $banding = null;
    if ($pertumbuhan) {
        $bulan = substr($pertumbuhan["tanggal"], 0, 7);
        $awal = "$bulan-01";
        $akhirBulan = date("Y-m-t", strtotime($awal));
        $awalLalu = date("Y-m-01", strtotime("$awal -1 month"));
        $akhirLalu = date("Y-m-t", strtotime($awalLalu));

        $kini = eis_rekap($pdo, $awal, $akhirBulan)["omzet"];
        $lalu = eis_rekap($pdo, $awalLalu, $akhirLalu)["omzet"];
        $tumbuhKita = eis_persen_ubah((float) $kini, (float) $lalu);

        $selisihPoin = $tumbuhKita !== null ? round($tumbuhKita - $pertumbuhan["nilai"], 1) : null;

        $banding = [
            "bulan"          => eis_nama_bulan($bulan),
            "pasar_persen"   => $pertumbuhan["nilai"],
            "pasar_nama"     => $pertumbuhan["nama"],
            "kita_persen"    => $tumbuhKita,
            "omzet_bulan"    => $kini,
            "omzet_sebelum"  => $lalu,
            "selisih_poin"   => $selisihPoin,
            "lampu"          => eis_lampu($selisihPoin, 0, -5),
            "arti"           => $selisihPoin === null
                ? "Omzet bulan sebelumnya nol, pertumbuhan belum bisa dihitung."
                : ($selisihPoin >= 0
                    ? "Sangcok tumbuh lebih cepat dari pasar: pangsa pasar membesar."
                    : ($tumbuhKita >= 0
                        ? "Omzet naik, tapi lebih lambat dari pasar: pangsa pasar menyusut."
                        : "Omzet turun saat pasar tumbuh: pangsa pasar menyusut.")),
        ];
    }

    $jumlahData = count($baris);
    $terakhir = $jumlahData ? max(array_column($baris, "tanggal")) : null;

    return [
        "jumlah_data" => $jumlahData,
        "terakhir_dicatat" => $terakhir,
        // Data luar yang sudah lebih dari 45 hari tidak lagi mewakili pasar.
        "basi" => $terakhir ? (strtotime($terakhir) < strtotime("-45 day")) : false,
        "harga" => [
            "produk"        => $posisi,
            "rata_selisih"  => $rataSelisih,
            "rata_abs"      => $rataAbs,
            "lebih_mahal"   => count(array_filter($selisihSemua, static fn($x) => $x > 5)),
            "lebih_murah"   => count(array_filter($selisihSemua, static fn($x) => $x < -5)),
            "setara"        => count(array_filter($selisihSemua, static fn($x) => abs($x) <= 5)),
            "lampu"         => eis_lampu($rataAbs, 5, 15, false),
        ],
        "bahan_baku" => [
            "daftar"            => $bahan,
            "dampak_modal_persen" => $dampakTotal,
            "margin_kini"       => $marginKini,
            "margin_perkiraan"  => $marginNanti,
            "lampu"             => eis_lampu($dampakTotal, 2, 5, false),
        ],
        "pasar" => [
            "indikator" => $indikator,
            "banding"   => $banding,
        ],
    ];
}
