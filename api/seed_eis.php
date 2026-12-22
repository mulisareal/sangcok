<?php
/**
 * PENYIAP EIS  -  buka di browser:
 *   http://localhost/sangcok/api/seed_eis.php
 *
 * Membuat tabel eis_eksternal lalu mengisinya dengan CONTOH data luar
 * toko: harga pesaing, harga bahan baku, dan indikator pasar selama
 * enam bulan terakhir. Data inilah yang membedakan EIS dari MIS.
 *
 * Nama pesaing dan angkanya rekaan untuk keperluan contoh. Ganti dengan
 * pengamatan sungguhan lewat tab "Pasar & Pesaing" di Layar Eksekutif.
 *
 * Aman dijalankan berulang kali: contoh hanya diisi kalau tabelnya masih
 * kosong. Tambahkan ?ulang=1 untuk menghapus contoh lama dan mengisinya
 * lagi dengan tanggal yang disesuaikan ke hari ini. Catatan yang kamu
 * tulis sendiri tidak ikut terhapus.
 */

declare(strict_types=1);

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/lib/response.php";
require_once __DIR__ . "/lib/auth.php";
require_once __DIR__ . "/lib/mis.php";
require_once __DIR__ . "/lib/dss.php";
require_once __DIR__ . "/lib/eis.php";

const TANDA_CONTOH = "Data contoh dari seed_eis.php";

$pdo   = db();
$pesan = [];

pastikan_tabel_eis($pdo);
$pesan[] = "Tabel <code>eis_eksternal</code> siap.";

if (($_GET["ulang"] ?? "") === "1") {
    $hapus = $pdo->prepare("DELETE FROM eis_eksternal WHERE catatan = ?");
    $hapus->execute([TANDA_CONTOH]);
    $pesan[] = "<b>" . $hapus->rowCount() . "</b> catatan contoh lama dihapus.";
}

$sudahAda = (int) $pdo->query("SELECT COUNT(*) FROM eis_eksternal")->fetchColumn();

if ($sudahAda === 0) {
    $pencatat = $pdo->query(
        "SELECT id_pengguna FROM pengguna WHERE role = 'manager' AND status_akun = 'aktif' ORDER BY id_pengguna LIMIT 1"
    )->fetchColumn() ?: null;

    $produk = [];
    foreach ($pdo->query("SELECT id_produk, nama_produk FROM produk WHERE is_aktif = 1") as $p) {
        $produk[$p["nama_produk"]] = (int) $p["id_produk"];
    }

    /** Tanggal ke-$hari pada $mundur bulan lalu, tidak pernah melewati hari ini. */
    $tanggal = static function (int $mundur, int $hari = 5): string {
        $awal = strtotime(date("Y-m-01") . " -$mundur month");
        $t = date("Y-m-", $awal) . str_pad((string) min($hari, (int) date("t", $awal)), 2, "0", STR_PAD_LEFT);
        return min($t, date("Y-m-d"));
    };

    $simpan = $pdo->prepare(
        "INSERT INTO eis_eksternal (jenis, nama, id_produk, nilai, satuan, porsi_modal, sumber, tanggal, catatan, dicatat_oleh)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $jumlah = 0;
    $isi = static function (string $jenis, string $nama, ?int $idProduk, float $nilai, string $satuan,
                            ?float $porsi, string $sumber, string $tgl) use ($simpan, $pencatat, &$jumlah): void {
        $simpan->execute([$jenis, $nama, $idProduk, $nilai, $satuan, $porsi, $sumber, $tgl, TANDA_CONTOH, $pencatat]);
        $jumlah++;
    };

    /* ---------------------------------------------- harga pesaing */
    // [produk Sangcok, nama pesaing, sumber, harga 2 bulan lalu, harga bulan ini]
    $pesaing = [
        ["Keripik Pisang Coklat", "Kripik Bu Sari - Coklat 200g", "Marketplace", 20000, 20000],
        ["Keripik Pisang Coklat", "Keripik Lumer Nusantara - Coklat 200g", "Marketplace", 23500, 23500],
        ["Keripik Pisang Original Asin", "Kripik Bu Sari - Asin 200g", "Marketplace", 17000, 15000],
        ["Keripik Pisang Original Asin", "Pisang Garing Pak Darto - Asin 200g", "Toko oleh-oleh", 16000, 16000],
        ["Keripik Pisang Keju", "Keripik Lumer Nusantara - Keju 200g", "Marketplace", 26000, 26000],
        ["Keripik Pisang Keju", "Pisang Garing Pak Darto - Keju 200g", "Toko oleh-oleh", 24000, 24500],
        ["Keripik Pisang Balado", "Pisang Garing Pak Darto - Balado 200g", "Toko oleh-oleh", 22000, 22000],
        ["Keripik Pisang Balado", "Kripik Bu Sari - Balado 200g", "Marketplace", 21000, 21500],
        ["Keripik Pisang Karamel", "Keripik Lumer Nusantara - Karamel 200g", "Marketplace", 23000, 23000],
        ["Paket Oleh-oleh 5 Rasa", "Pisang Garing Pak Darto - Paket 5 Rasa", "Toko oleh-oleh", 105000, 110000],
    ];
    foreach ($pesaing as [$namaProduk, $nama, $sumber, $lalu, $kini]) {
        if (!isset($produk[$namaProduk])) {
            continue;
        }
        $isi("pesaing", $nama, $produk[$namaProduk], $lalu, "rupiah", null, "$sumber (contoh)", $tanggal(2, 8));
        $isi("pesaing", $nama, $produk[$namaProduk], $kini, "rupiah", null, "$sumber (contoh)", $tanggal(0, 5));
    }

    /* -------------------------------------------- harga bahan baku */
    // [nama, satuan, porsi dari harga modal, harga 5 bulan lalu .. bulan ini]
    $bahan = [
        ["Pisang kepok mentah", "rupiah/kg", 45, [7000, 7000, 7100, 7250, 7400, 7500]],
        ["Minyak goreng", "rupiah/liter", 20, [15000, 15200, 15200, 15500, 15800, 15800]],
        ["Gula & bumbu", "rupiah/kg", 10, [14000, 14000, 14000, 14000, 14000, 14000]],
        ["Kemasan standing pouch", "rupiah/pcs", 15, [1200, 1200, 1200, 1250, 1250, 1250]],
    ];
    foreach ($bahan as [$nama, $satuan, $porsi, $deret]) {
        foreach ($deret as $i => $nilai) {
            $isi("bahan_baku", $nama, null, $nilai, $satuan, $porsi, "Pemasok & pasar induk (contoh)", $tanggal(5 - $i, 5));
        }
    }

    /* ------------------------------------------------ kondisi pasar */
    $pasar = [
        ["pasar", "Inflasi bahan makanan (tahunan)", "persen", "Rilis ekonomi (contoh)", [2.1, 2.3, 2.6, 2.8, 3.0, 3.1]],
        ["pasar", "Indeks minat pencarian \"keripik pisang\"", "indeks", "Tren pencarian (contoh)", [55, 58, 61, 60, 66, 72]],
    ];
    foreach ($pasar as [$jenis, $nama, $satuan, $sumber, $deret]) {
        foreach ($deret as $i => $nilai) {
            $isi($jenis, $nama, null, $nilai, $satuan, null, $sumber, $tanggal(5 - $i, 5));
        }
    }

    // Pertumbuhan pasar dicatat di akhir bulan yang diukur, jadi bulan
    // berjalan belum punya angka.
    foreach ([2.0, 1.5, 3.2, 4.0, 5.5] as $i => $nilai) {
        $isi("pertumbuhan_pasar", "Pertumbuhan penjualan camilan di marketplace", null, $nilai, "persen", null,
             "Laporan marketplace (contoh)", $tanggal(5 - $i, 28));
    }

    $pesan[] = "<b>$jumlah</b> pengamatan contoh dicatat: harga pesaing, harga bahan baku, dan kondisi pasar.";
} else {
    $pesan[] = "Tabel sudah berisi <b>$sudahAda</b> catatan, jadi contoh tidak diisi ulang. "
        . "Buka <code>?ulang=1</code> kalau ingin mengganti contoh lama dengan tanggal terbaru.";
}

/* ------------------------------------------ jalankan analisisnya sekali */
$analisis = eis_analisis_eksternal($pdo);
$h = $analisis["harga"];
$b = $analisis["bahan_baku"];
$k = $analisis["pasar"]["banding"];

$uji = [
    "Posisi harga vs pesaing" => $h["produk"]
        ? count($h["produk"]) . " produk dibandingkan, rata-rata selisih <b>" . $h["rata_selisih"] . "%</b> ("
            . $h["lebih_mahal"] . " lebih mahal, " . $h["setara"] . " setara, " . $h["lebih_murah"] . " lebih murah)"
        : "belum ada data pesaing",
    "Tekanan bahan baku" => $b["dampak_modal_persen"] !== null
        ? "modal terdorong naik <b>" . $b["dampak_modal_persen"] . "%</b>, margin " . ($b["margin_kini"] ?? "–")
            . "% bisa jadi " . ($b["margin_perkiraan"] ?? "–") . "%"
        : "belum ada data bahan baku",
    "Pertumbuhan vs pasar" => $k
        ? $k["bulan"] . ": pasar " . $k["pasar_persen"] . "%, Sangcok "
            . ($k["kita_persen"] !== null ? $k["kita_persen"] . "%" : "belum bisa dihitung") . ". " . $k["arti"]
        : "belum ada data pertumbuhan pasar",
];

$sangcokNol = $k && $k["kita_persen"] !== null && $k["omzet_bulan"] === 0;

?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Penyiap EIS Sangcok</title>
  <style>
    body { font-family: system-ui, "Segoe UI", sans-serif; background: #fdf7f3; margin: 0; padding: 40px 20px; color: #241a14; }
    .box { max-width: 900px; margin: auto; background: #fff; border-radius: 18px; padding: 32px; box-shadow: 0 18px 40px rgba(214,86,32,.12); }
    h1 { margin: 0 0 6px; font-size: 24px; }
    h2 { font-size: 16px; margin: 30px 0 10px; }
    p.sub { margin: 0 0 20px; color: #8b7566; line-height: 1.75; }
    li { margin-bottom: 8px; line-height: 1.6; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 14px; }
    th, td { text-align: left; padding: 9px 12px; border-bottom: 1px solid #f0e2d8; vertical-align: top; }
    th { background: #fff1e8; }
    code { background: #fff1e8; padding: 2px 6px; border-radius: 6px; }
    a.btn { display: inline-block; margin: 8px 8px 0 0; background: #f2622a; color: #fff; padding: 10px 18px; border-radius: 10px; text-decoration: none; font-size: 14px; }
    a.btn.abu { background: #fff1e8; color: #b3400f; }
    .catatan { background: #fff3e0; border-left: 4px solid #d97706; padding: 14px 16px; border-radius: 8px; margin-top: 20px; line-height: 1.7; font-size: 14px; }
  </style>
</head>
<body>
  <div class="box">
    <h1>EIS Sangcok: data eksternal siap</h1>
    <p class="sub">
      MIS hanya membaca data dari dalam toko. EIS menyandingkannya dengan data
      dari <b>luar</b> toko: harga pesaing, harga bahan baku, dan pertumbuhan
      pasar. Pimpinan jadi tahu posisi toko di pasar, bukan cuma angka penjualannya sendiri.
    </p>

    <ul>
      <?php foreach ($pesan as $p) : ?>
        <li><?= $p ?></li>
      <?php endforeach; ?>
    </ul>

    <h2>Pemeriksaan analisis</h2>
    <table>
      <tr><th>Analisis</th><th>Hasil</th></tr>
      <?php foreach ($uji as $nama => $hasil) : ?>
        <tr><td><?= htmlspecialchars($nama) ?></td><td><?= $hasil ?></td></tr>
      <?php endforeach; ?>
    </table>

    <?php if ($sangcokNol) : ?>
      <div class="catatan">
        <b>Omzet Sangcok pada <?= htmlspecialchars($k["bulan"]) ?> masih nol</b>, jadi
        pertumbuhannya terbaca -100%. Itu karena transaksi contoh belum mencakup bulan
        tersebut, bukan salah hitung. Tambal hari yang kosong lewat
        <a href="seed_mis.php?lanjutkan=1">seed_mis.php?lanjutkan=1</a>.
      </div>
    <?php endif; ?>

    <div class="catatan">
      Nama pesaing dan angka di atas adalah <b>contoh rekaan</b>. Sebelum dipakai
      sungguhan, catat pengamatan asli lewat <b>Layar Eksekutif → Pasar &amp; Pesaing</b>,
      lalu hapus contohnya.
    </div>

    <h2>Tindakan</h2>
    <a class="btn" href="?">Periksa ulang</a>
    <a class="btn abu" href="?ulang=1">Isi ulang contoh</a>
    <a class="btn abu" href="seed_mis.php">Penyiap MIS</a>
    <a class="btn abu" href="seed_dss.php">Penyiap DSS</a>
  </div>
</body>
</html>
