<?php
/**
 * PENYIAP DSS  -  buka di browser:
 *   http://localhost/sangcok/api/seed_dss.php
 *
 * Membuat tabel dss_parameter dan dss_skenario, lalu mengisi asumsi awal
 * tiap model. Aman dijalankan berulang kali: nilai yang sudah pernah
 * diubah manajer tidak ditimpa.
 *
 * Halaman ini juga menjalankan seluruh model satu kali sebagai pemeriksaan,
 * supaya kamu langsung tahu apakah datanya cukup untuk DSS bekerja.
 */

declare(strict_types=1);

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/lib/response.php";
require_once __DIR__ . "/lib/auth.php";
require_once __DIR__ . "/lib/mis.php";
require_once __DIR__ . "/lib/dss.php";

$pdo   = db();
$pesan = [];

pastikan_tabel_dss($pdo);
$pesan[] = "Tabel <code>dss_parameter</code>, <code>dss_skenario</code>, dan <code>dss_kriteria</code> siap.";

$jumlahParam = (int) $pdo->query("SELECT COUNT(*) FROM dss_parameter")->fetchColumn();
$pesan[] = "<b>$jumlahParam</b> asumsi model tersedia dan bisa diubah manajer lewat halaman DSS.";

/* ------------------------------------------- periksa kecukupan data */
$parameter = dss_parameter($pdo);
$hari   = max(14, (int) $parameter["hari_analisis"]);
$dari   = date("Y-m-d", strtotime("-" . ($hari - 1) . " day"));
$sampai = date("Y-m-d");

$stmt = $pdo->prepare(
    "SELECT DATE(t.tanggal_transaksi) AS tanggal, SUM(d.jumlah) AS qty
     FROM detail_transaksi d
     JOIN transaksi t ON t.id_transaksi = d.id_transaksi
     WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
     GROUP BY DATE(t.tanggal_transaksi)"
);
$stmt->execute([MIS_STATUS_BATAL, $dari, $sampai]);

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

$hariAdaPenjualan = count(array_filter($deret, static fn($x) => $x > 0));

/* ---------------------------------------- jalankan semua model sekali */
$uji = [];

$ramalan = dss_bandingkan_peramalan($deret, 7);
$uji["Peramalan permintaan"] = $ramalan["cukup_data"]
    ? "jalan, metode terpilih <b>" . $ramalan["terpilih"]["nama"] . "</b>, perkiraan 7 hari ke depan "
        . round($ramalan["total_proyeksi"]) . " unit"
    : "data belum cukup (" . $ramalan["pesan"] . ")";

$produk = $pdo->query(
    "SELECT p.id_produk, p.nama_produk, p.harga, p.harga_modal, p.stok
     FROM produk p WHERE p.is_aktif = 1"
)->fetchAll();

$perluPesan = 0;
foreach ($produk as $p) {
    $s = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah),0) FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         WHERE d.id_produk = ? AND t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
    );
    $s->execute([(int) $p["id_produk"], MIS_STATUS_BATAL, $dari, $sampai]);
    $qty = (float) $s->fetchColumn();

    $saran = dss_saran_pengadaan(
        $qty / max(1, count($deret)),
        0.0,
        (int) $p["stok"],
        (float) $p["harga_modal"],
        $parameter
    );
    if ($saran["jumlah_disarankan"] > 0) {
        $perluPesan++;
    }
}
$uji["Saran pengadaan stok"] = "jalan, <b>$perluPesan</b> produk disarankan dipesan ulang";

$uji["Pembobotan SAW: prioritas produk"] = count($produk) > 1
    ? "jalan, " . count($produk) . " produk siap diperingkat dengan " . count(dss_kriteria($pdo, "produk")) . " kriteria berbobot"
    : "butuh minimal 2 produk aktif";

$pegawai = (int) $pdo->query(
    "SELECT COUNT(*) FROM pengguna WHERE role IN ('staff','manager') AND status_akun = 'aktif'"
)->fetchColumn();
$uji["Pembobotan SAW: peringkat pegawai"] = $pegawai > 1
    ? "jalan, $pegawai pegawai siap diperingkat dengan " . count(dss_kriteria($pdo, "pegawai")) . " kriteria berbobot"
    : "butuh minimal 2 pegawai aktif (staff/manager)";

$tot = $pdo->prepare(
    "SELECT COALESCE(SUM(d.jumlah),0) qty, COALESCE(SUM(d.subtotal),0) omzet,
            COALESCE(SUM(d.jumlah * p.harga_modal),0) modal
     FROM detail_transaksi d
     JOIN transaksi t ON t.id_transaksi = d.id_transaksi
     JOIN produk p ON p.id_produk = d.id_produk
     WHERE t.status_transaksi <> ? AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
);
$tot->execute([MIS_STATUS_BATAL, $dari, $sampai]);
$t = $tot->fetch();

$volume = (float) $t["qty"];
$uji["Simulasi harga"] = $volume > 0
    ? "jalan, dasar hitungan " . round($volume) . " unit terjual"
    : "belum ada penjualan pada rentang ini";

if ($volume > 0) {
    $hargaRata = (float) $t["omzet"] / $volume;
    $modalRata = (float) $t["modal"] / $volume;
    $impas = dss_titik_impas(
        $parameter["biaya_tetap_bulanan"] * (count($deret) / 30),
        $hargaRata,
        $modalRata,
        $volume
    );
    $uji["Titik impas"] = isset($impas["bep_unit"])
        ? "jalan, butuh <b>" . number_format($impas["bep_unit"], 0, ",", ".") . "</b> unit, tercapai "
            . $impas["capaian_persen"] . "%"
        : $impas["pesan"];
} else {
    $uji["Titik impas"] = "belum ada penjualan pada rentang ini";
}

$daftarParam = $pdo->query("SELECT * FROM dss_parameter ORDER BY kode")->fetchAll();

?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Penyiap DSS Sangcok</title>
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
    td.angka { text-align: right; white-space: nowrap; }
    code { background: #fff1e8; padding: 2px 6px; border-radius: 6px; }
    .lapis { display: flex; gap: 10px; flex-wrap: wrap; margin: 16px 0 24px; }
    .lapis div { flex: 1; min-width: 150px; border: 1px solid #f0e2d8; border-radius: 12px; padding: 12px 14px; background: #fff8f4; }
    .lapis b { display: block; font-size: 13px; }
    .lapis span { font-size: 12px; color: #8b7566; }
    .lapis .aktif { background: #e6f7ed; border-color: #16a34a; }
    a.btn { display: inline-block; margin: 8px 8px 0 0; background: #f2622a; color: #fff; padding: 10px 18px; border-radius: 10px; text-decoration: none; font-size: 14px; }
    a.btn.abu { background: #fff1e8; color: #b3400f; }
    .catatan { background: #fff3e0; border-left: 4px solid #d97706; padding: 14px 16px; border-radius: 8px; margin-top: 20px; line-height: 1.7; font-size: 14px; }
  </style>
</head>
<body>
  <div class="box">
    <h1>DSS Sangcok siap</h1>
    <p class="sub">
      DSS tidak melaporkan apa yang terjadi, itu tugas MIS. DSS menjalankan
      model perhitungan di atas data yang sama untuk membantu memutuskan
      langkah berikutnya: berapa yang akan terjual, kapan harus memesan stok,
      produk mana yang layak diprioritaskan, dan apa akibatnya kalau harga diubah.
    </p>

    <div class="lapis">
      <div><b>TPS</b><span>mencatat kejadian</span></div>
      <div><b>KMS</b><span>menyimpan pengetahuan</span></div>
      <div><b>MIS</b><span>meringkas jadi informasi</span></div>
      <div class="aktif"><b>DSS</b><span>membantu memutuskan</span></div>
    </div>

    <ul>
      <?php foreach ($pesan as $p) : ?>
        <li><?= $p ?></li>
      <?php endforeach; ?>
      <li>Rentang data yang dipakai: <code><?= $dari ?></code> sampai <code><?= $sampai ?></code>
          (<?= count($deret) ?> hari, <?= $hariAdaPenjualan ?> hari di antaranya ada penjualan).</li>
    </ul>

    <h2>Pemeriksaan tiap model</h2>
    <table>
      <tr><th>Model</th><th>Hasil pemeriksaan</th></tr>
      <?php foreach ($uji as $nama => $hasil) : ?>
        <tr><td><?= htmlspecialchars($nama) ?></td><td><?= $hasil ?></td></tr>
      <?php endforeach; ?>
    </table>

    <h2>Asumsi model yang bisa diubah manajer</h2>
    <p class="sub" style="margin-bottom:0">
      Inilah yang membedakan DSS dari laporan biasa: dasar perhitungannya
      mengikuti pertimbangan orang yang memutuskan, bukan dipaku di dalam kode.
    </p>
    <table>
      <tr><th>Asumsi</th><th class="angka">Nilai</th><th>Artinya</th></tr>
      <?php foreach ($daftarParam as $p) : ?>
        <tr>
          <td><?= htmlspecialchars($p["label"]) ?><div style="color:#8b7566;font-size:12px"><code><?= $p["kode"] ?></code></div></td>
          <td class="angka"><?= rtrim(rtrim(number_format((float) $p["nilai"], 2, ",", "."), "0"), ",") ?>
              <div style="color:#8b7566;font-size:12px"><?= htmlspecialchars($p["satuan"] ?? "") ?></div></td>
          <td style="color:#6b5848"><?= htmlspecialchars($p["keterangan"] ?? "") ?></td>
        </tr>
      <?php endforeach; ?>
    </table>

    <?php if ($hariAdaPenjualan < 8) : ?>
      <div class="catatan">
        <b>Data masih tipis.</b> Model peramalan butuh setidaknya 8 hari yang ada
        penjualannya untuk bisa membandingkan metode secara jujur. Sekarang baru
        <?= $hariAdaPenjualan ?> hari. Kamu bisa menambah transaksi contoh lewat
        <a href="seed_mis.php">seed_mis.php</a>.
      </div>
    <?php endif; ?>

    <h2>Tindakan</h2>
    <a class="btn" href="?">Periksa ulang</a>
    <a class="btn abu" href="seed_mis.php">Penyiap MIS</a>
    <a class="btn abu" href="seed_knowledge.php">Penyiap Pengetahuan</a>
    <a class="btn abu" href="seed_users.php">Akun</a>

    <p class="sub" style="margin-top:20px">
      Endpoint <code>dss.php</code> butuh login manager atau admin, jadi membukanya
      langsung di browser akan dibalas "Sesi tidak valid". Itu wajar.
    </p>
  </div>
</body>
</html>
