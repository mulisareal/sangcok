<?php
/**
 * PENYIAP MIS  -  buka di browser:
 *   http://localhost/sangcok/api/seed_mis.php
 *
 * Yang dikerjakan halaman ini:
 *   1. membuat tabel mis_snapshot_harian dan mis_target kalau belum ada
 *   2. menghitung ulang ringkasan harian dari seluruh transaksi yang ada
 *   3. mengisi target bulan berjalan kalau belum pernah ditetapkan
 *
 * Dua tombol tambahan, keduanya HARUS diklik sendiri dan tidak pernah
 * jalan otomatis:
 *   ?contoh_transaksi=1  menambah transaksi contoh 120 hari ke belakang,
 *                        supaya grafik dan analisis MIS ada isinya
 *   ?lanjutkan=1         mengisi hari-hari kosong sejak transaksi contoh
 *                        terakhir sampai hari ini, tanpa menyentuh yang lama
 *   ?hapus_contoh=1      menghapus kembali transaksi contoh itu saja
 *
 * Transaksi contoh ditandai lewat kolom `catatan` sehingga bisa dibedakan
 * dari transaksi aslimu dan dihapus tanpa menyentuh data yang lain.
 */

declare(strict_types=1);

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/lib/response.php";
require_once __DIR__ . "/lib/auth.php";
require_once __DIR__ . "/lib/mis.php";

$pdo   = db();
$pesan = [];

/** Penanda yang ditulis di kolom catatan tiap transaksi contoh. */
const TANDA_CONTOH = "[contoh-mis]";

pastikan_tabel_mis($pdo);
$pesan[] = "Tabel <code>mis_snapshot_harian</code> dan <code>mis_target</code> siap.";

/* ===================================================================
 *  HAPUS DATA CONTOH
 * =================================================================== */
if (isset($_GET["hapus_contoh"])) {
    $ids = $pdo->query(
        "SELECT id_transaksi FROM transaksi WHERE catatan LIKE '" . TANDA_CONTOH . "%'"
    )->fetchAll(PDO::FETCH_COLUMN);

    if ($ids) {
        $in = implode(",", array_fill(0, count($ids), "?"));

        // Kembalikan dulu angka terjual pada produk sebelum detailnya hilang.
        $pulihkan = $pdo->prepare(
            "UPDATE produk p
             JOIN (SELECT d.id_produk, SUM(d.jumlah) AS total
                   FROM detail_transaksi d WHERE d.id_transaksi IN ($in)
                   GROUP BY d.id_produk) x ON x.id_produk = p.id_produk
             SET p.terjual = GREATEST(p.terjual - x.total, 0)"
        );
        $pulihkan->execute($ids);

        // Tabel anak ikut terhapus lewat ON DELETE CASCADE.
        $pdo->prepare("DELETE FROM transaksi WHERE id_transaksi IN ($in)")->execute($ids);

        $pesan[] = "<b>" . count($ids) . "</b> transaksi contoh dihapus, angka terjual produk dikembalikan.";
    } else {
        $pesan[] = "Tidak ada transaksi contoh yang perlu dihapus.";
    }
}

/* ===================================================================
 *  BUAT DATA CONTOH
 * =================================================================== */
$modeBaru      = isset($_GET["contoh_transaksi"]);
$modeLanjutkan = isset($_GET["lanjutkan"]);

if ($modeBaru || $modeLanjutkan) {
    $sudahAda = (int) $pdo->query(
        "SELECT COUNT(*) FROM transaksi WHERE catatan LIKE '" . TANDA_CONTOH . "%'"
    )->fetchColumn();

    /*
     * Mode "lanjutkan" hanya mengisi hari yang benar-benar kosong sejak
     * transaksi contoh terakhir. Tanpa ini, data contoh ikut menua dan
     * model DSS yang membaca 7 hari terakhir akan menghasilkan nol terus.
     */
    $mulaiHariLalu = 120;
    if ($modeLanjutkan) {
        $terakhir = $pdo->query(
            "SELECT MAX(DATE(tanggal_transaksi)) FROM transaksi
             WHERE catatan LIKE '" . TANDA_CONTOH . "%'"
        )->fetchColumn();

        if (!$terakhir) {
            $pesan[] = "Belum ada transaksi contoh untuk dilanjutkan. Pakai tombol "
                . "<b>Tambah transaksi contoh</b> lebih dulu.";
            $mulaiHariLalu = -1;
        } else {
            $selisih = (int) floor((strtotime(date("Y-m-d")) - strtotime($terakhir)) / 86400);
            if ($selisih <= 0) {
                $pesan[] = "Data contoh sudah sampai hari ini, tidak ada yang perlu dilanjutkan.";
                $mulaiHariLalu = -1;
            } else {
                $mulaiHariLalu = $selisih - 1;
                $pesan[] = "Melanjutkan data contoh dari <b>$terakhir</b> sampai hari ini "
                    . "(<b>$selisih</b> hari kosong).";
            }
        }
    }

    if ($modeBaru && $sudahAda > 0) {
        $pesan[] = "Sudah ada <b>$sudahAda</b> transaksi contoh. Pakai tombol "
            . "<b>Lanjutkan sampai hari ini</b> kalau cuma mau menambal hari yang kosong.";
    } elseif ($mulaiHariLalu < 0) {
        // Tidak ada yang perlu dikerjakan, pesannya sudah disiapkan di atas.
    } else {
        $pembeli = $pdo->query(
            "SELECT id_pengguna, nama_lengkap, no_hp, alamat FROM pengguna WHERE role = 'pembeli'"
        )->fetchAll();

        $produk = $pdo->query(
            "SELECT id_produk, nama_produk, harga FROM produk WHERE is_aktif = 1"
        )->fetchAll();

        $petugas = $pdo->query(
            "SELECT id_pengguna FROM pengguna WHERE role IN ('staff','manager') ORDER BY id_pengguna"
        )->fetchAll(PDO::FETCH_COLUMN);

        if (!$pembeli || !$produk) {
            $pesan[] = "Belum ada akun pembeli atau produk aktif, jadi data contoh tidak dibuat.";
        } else {
            $metode = ["transfer_bank", "e_wallet", "qris", "cod"];
            $dibuat = 0;

            $pdo->beginTransaction();

            try {
                $simpanTransaksi = $pdo->prepare(
                    "INSERT INTO transaksi
                        (kode_transaksi, id_pengguna, tanggal_transaksi, alamat_kirim, no_hp,
                         catatan, subtotal, ongkir, diskon, total_bayar, status_transaksi,
                         ditangani_oleh, waktu_selesai)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)"
                );
                // Kolom subtotal dihitung sendiri oleh MySQL (STORED GENERATED),
                // jadi tidak ikut disebut di sini.
                $simpanDetail = $pdo->prepare(
                    "INSERT INTO detail_transaksi (id_transaksi, id_produk, jumlah, harga_satuan)
                     VALUES (?, ?, ?, ?)"
                );

                /*
                 * Database ini punya trigger trg_kurangi_stok yang otomatis
                 * memotong stok setiap satu baris detail masuk. Untuk data
                 * contoh, stok tidak boleh ikut tergerus: 120 hari pesanan
                 * akan membuatnya minus dan ditolak CHECK (stok >= 0).
                 * Jadi potongan dari trigger langsung dikembalikan di sini.
                 */
                $kembalikanStok = $pdo->prepare(
                    "UPDATE produk SET stok = stok + ? WHERE id_produk = ?"
                );

                // Trigger juga menyusun total_bayar sendiri. Nilainya ditegaskan
                // ulang setelah semua detail masuk supaya tidak bergantung pada
                // ada atau tidaknya trigger di database tujuan.
                $tegaskanTotal = $pdo->prepare(
                    "UPDATE transaksi SET total_bayar = ? WHERE id_transaksi = ?"
                );
                $simpanBayar = $pdo->prepare(
                    "INSERT INTO pembayaran
                        (id_transaksi, metode_bayar, jumlah_bayar, kode_referensi, tanggal_bayar,
                         status_bayar, diverifikasi_oleh)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $simpanLog = $pdo->prepare(
                    "INSERT INTO log_status_transaksi (id_transaksi, status, catatan, diubah_oleh, waktu)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $tambahTerjual = $pdo->prepare(
                    "UPDATE produk SET terjual = terjual + ? WHERE id_produk = ?"
                );

                // 120 hari ke belakang. Akhir pekan sengaja dibuat lebih ramai
                // supaya analisis pola hari ada bedanya.
                for ($hariLalu = $mulaiHariLalu; $hariLalu >= 0; $hariLalu--) {
                    $tanggal = date("Y-m-d", strtotime("-$hariLalu day"));
                    $namaHari = (int) date("N", strtotime($tanggal));

                    $jumlahPesanan = random_int(0, 2);
                    if ($namaHari >= 6) {
                        $jumlahPesanan += random_int(1, 2);
                    }
                    // Sedikit tren naik ke arah hari ini.
                    if ($hariLalu < 40 && random_int(1, 100) <= 35) {
                        $jumlahPesanan++;
                    }

                    for ($n = 0; $n < $jumlahPesanan; $n++) {
                        $p = $pembeli[array_rand($pembeli)];
                        $jam = sprintf("%02d:%02d:00", random_int(8, 20), random_int(0, 59));
                        $waktu = "$tanggal $jam";

                        // Pilih 1 sampai 3 produk berbeda.
                        $pilihan = (array) array_rand($produk, min(count($produk), random_int(1, 3)));
                        $subtotal = 0;
                        $baris = [];

                        foreach ($pilihan as $idx) {
                            $pr = $produk[$idx];
                            $qty = random_int(1, 4);
                            $harga = (float) $pr["harga"];
                            $sub = $harga * $qty;
                            $subtotal += $sub;
                            $baris[] = ["id" => (int) $pr["id_produk"], "qty" => $qty,
                                        "harga" => $harga, "sub" => $sub];
                        }

                        // Aturan ongkir sama persis dengan orders.php.
                        $ongkir = $subtotal >= 150000 ? 0 : 15000;
                        $total  = $subtotal + $ongkir;

                        // Sebagian besar selesai, sebagian kecil batal atau
                        // masih berjalan, supaya corong status ada isinya.
                        $undi = random_int(1, 100);
                        if ($hariLalu <= 3) {
                            $status = $undi <= 40 ? "menunggu_pembayaran"
                                : ($undi <= 70 ? "diproses" : "dikirim");
                        } elseif ($undi <= 85) {
                            $status = "selesai";
                        } elseif ($undi <= 93) {
                            $status = "dikirim";
                        } else {
                            $status = "dibatalkan";
                        }

                        $selesai = $status === "selesai"
                            ? date("Y-m-d H:i:s", strtotime($waktu) + random_int(6, 72) * 3600)
                            : null;

                        $staff = $petugas && $status !== "menunggu_pembayaran"
                            ? $petugas[array_rand($petugas)] : null;

                        $kode = "SNG-" . date("Ymd", strtotime($tanggal))
                            . "-" . str_pad((string) random_int(1, 9999), 4, "0", STR_PAD_LEFT);

                        $simpanTransaksi->execute([
                            $kode, (int) $p["id_pengguna"], $waktu,
                            $p["alamat"] ?: "Alamat contoh, Bandar Lampung",
                            $p["no_hp"] ?: "0812000000",
                            TANDA_CONTOH . " data pembelajaran MIS",
                            $subtotal, $ongkir, $total, $status, $staff, $selesai,
                        ]);

                        $idTransaksi = (int) $pdo->lastInsertId();

                        foreach ($baris as $b) {
                            $simpanDetail->execute([
                                $idTransaksi, $b["id"], $b["qty"], $b["harga"],
                            ]);

                            // Batalkan potongan stok yang baru saja dilakukan trigger.
                            $kembalikanStok->execute([$b["qty"], $b["id"]]);

                            if ($status !== "dibatalkan") {
                                $tambahTerjual->execute([$b["qty"], $b["id"]]);
                            }
                        }

                        $tegaskanTotal->execute([$total, $idTransaksi]);

                        $statusBayar = match ($status) {
                            "menunggu_pembayaran" => "belum_bayar",
                            "dibatalkan"          => "gagal",
                            "diproses"            => "menunggu_verifikasi",
                            default               => "lunas",
                        };

                        $simpanBayar->execute([
                            $idTransaksi,
                            $metode[array_rand($metode)],
                            $statusBayar === "lunas" ? $total : 0,
                            $statusBayar === "belum_bayar" ? null : "REF" . random_int(100000, 999999),
                            $statusBayar === "belum_bayar" ? null : $waktu,
                            $statusBayar,
                            $statusBayar === "lunas" ? $staff : null,
                        ]);

                        // Jejak status dibuat bertahap supaya analisis lama
                        // tiap tahap di laporan operasional ada datanya.
                        $alur = match ($status) {
                            "selesai"    => ["menunggu_pembayaran", "dikonfirmasi", "diproses", "siap_kirim", "dikirim", "selesai"],
                            "dikirim"    => ["menunggu_pembayaran", "dikonfirmasi", "diproses", "siap_kirim", "dikirim"],
                            "diproses"   => ["menunggu_pembayaran", "dikonfirmasi", "diproses"],
                            "dibatalkan" => ["menunggu_pembayaran", "dibatalkan"],
                            default      => ["menunggu_pembayaran"],
                        };

                        $jamLog = strtotime($waktu);
                        foreach ($alur as $s) {
                            $simpanLog->execute([
                                $idTransaksi, $s, null, $staff,
                                date("Y-m-d H:i:s", $jamLog),
                            ]);
                            $jamLog += random_int(30, 900) * 60; // 0,5 - 15 jam
                        }

                        $dibuat++;
                    }
                }

                $pdo->commit();
                $pesan[] = $modeLanjutkan
                    ? "<b>$dibuat</b> transaksi contoh ditambahkan untuk hari-hari yang tadinya kosong."
                    : "<b>$dibuat</b> transaksi contoh dibuat untuk " . ($mulaiHariLalu + 1) . " hari terakhir.";
                $pesan[] = "Stok produk sengaja <b>tidak</b> dikurangi supaya tidak ada yang jadi minus. "
                    . "Yang bertambah hanya angka <code>terjual</code>. Database ini punya trigger "
                    . "<code>trg_kurangi_stok</code>, dan potongannya sudah dikembalikan otomatis.";
            } catch (Throwable $e) {
                $pdo->rollBack();
                $pesan[] = "<b>Gagal membuat data contoh:</b> " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

/* ===================================================================
 *  HITUNG SNAPSHOT
 * =================================================================== */
$batas = $pdo->query("SELECT MIN(DATE(tanggal_transaksi)) FROM transaksi")->fetchColumn();
$mulai = $batas ?: date("Y-m-d");

$hariDihitung = mis_bangun_snapshot($pdo, $mulai, date("Y-m-d"));
$pesan[] = "Ringkasan harian dihitung untuk <b>$hariDihitung</b> hari yang ada transaksinya "
    . "(sejak $mulai).";

/* ===================================================================
 *  TARGET BULAN BERJALAN
 * =================================================================== */
$periodeIni = date("Y-m");
$adaTarget = $pdo->prepare("SELECT COUNT(*) FROM mis_target WHERE periode = ?");
$adaTarget->execute([$periodeIni]);

if (!(int) $adaTarget->fetchColumn()) {
    /*
     * Target awal diturunkan dari kenyataan, bukan angka karangan:
     * rata-rata omzet harian 90 hari terakhir, dinaikkan 15%, dikali
     * jumlah hari dalam bulan ini. Manager bisa menggantinya kapan saja.
     */
    $rata = $pdo->query(
        "SELECT AVG(omzet) AS omzet, AVG(laba_kotor) AS laba, AVG(jumlah_order) AS orderan
         FROM mis_snapshot_harian WHERE tanggal >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)"
    )->fetch();

    $hariBulan = (int) date("t");
    $targetOmzet = (int) round(((float) ($rata["omzet"] ?? 0)) * 1.15 * $hariBulan);
    $targetLaba  = (int) round(((float) ($rata["laba"] ?? 0)) * 1.15 * $hariBulan);
    $targetOrder = (int) round(((float) ($rata["orderan"] ?? 0)) * 1.15 * $hariBulan);

    if ($targetOmzet > 0) {
        $pdo->prepare(
            "INSERT INTO mis_target
                (periode, target_omzet, target_laba, target_order, target_pelanggan_baru, catatan)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([
            $periodeIni, $targetOmzet, $targetLaba, max(1, $targetOrder), 3,
            "Target awal otomatis: rata-rata 90 hari terakhir + 15%. Silakan disesuaikan.",
        ]);

        $pesan[] = "Target bulan <b>$periodeIni</b> dibuat otomatis: omzet Rp"
            . number_format($targetOmzet, 0, ",", ".") . ".";
    } else {
        $pesan[] = "Target belum dibuat karena belum ada data penjualan untuk dijadikan dasar.";
    }
} else {
    $pesan[] = "Target bulan <b>$periodeIni</b> sudah ada, tidak ditimpa.";
}

/* ===================================================================
 *  TAMPILAN
 * =================================================================== */
$rekap = $pdo->query(
    "SELECT COUNT(*) AS hari,
            COALESCE(SUM(jumlah_order), 0) AS orderan,
            COALESCE(SUM(omzet), 0) AS omzet,
            COALESCE(SUM(laba_kotor), 0) AS laba,
            MIN(tanggal) AS dari, MAX(tanggal) AS sampai
     FROM mis_snapshot_harian"
)->fetch();

$contoh = (int) $pdo->query(
    "SELECT COUNT(*) FROM transaksi WHERE catatan LIKE '" . TANDA_CONTOH . "%'"
)->fetchColumn();

$asli = (int) $pdo->query(
    "SELECT COUNT(*) FROM transaksi WHERE catatan IS NULL OR catatan NOT LIKE '" . TANDA_CONTOH . "%'"
)->fetchColumn();

$terbaru = $pdo->query(
    "SELECT * FROM mis_snapshot_harian ORDER BY tanggal DESC LIMIT 14"
)->fetchAll();

?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Penyiap MIS Sangcok</title>
  <style>
    body { font-family: system-ui, "Segoe UI", sans-serif; background: #fdf7f3; margin: 0; padding: 40px 20px; color: #241a14; }
    .box { max-width: 880px; margin: auto; background: #fff; border-radius: 18px; padding: 32px; box-shadow: 0 18px 40px rgba(214,86,32,.12); }
    h1 { margin: 0 0 6px; font-size: 24px; }
    h2 { font-size: 16px; margin: 28px 0 10px; }
    p.sub { margin: 0 0 20px; color: #8b7566; line-height: 1.7; }
    li { margin-bottom: 8px; line-height: 1.6; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 14px; }
    th, td { text-align: left; padding: 9px 12px; border-bottom: 1px solid #f0e2d8; }
    th { background: #fff1e8; }
    td.angka, th.angka { text-align: right; }
    code { background: #fff1e8; padding: 2px 6px; border-radius: 6px; }
    .kartu { display: flex; gap: 14px; flex-wrap: wrap; margin-top: 16px; }
    .kartu div { flex: 1; min-width: 150px; background: #fff8f4; border: 1px solid #f0e2d8; border-radius: 12px; padding: 14px 16px; }
    .kartu span { display: block; color: #8b7566; font-size: 12px; }
    .kartu b { font-size: 19px; }
    a.btn { display: inline-block; margin: 8px 8px 0 0; background: #f2622a; color: #fff; padding: 10px 18px; border-radius: 10px; text-decoration: none; font-size: 14px; }
    a.btn.abu { background: #fff1e8; color: #b3400f; }
    .catatan { background: #fff3e0; border-left: 4px solid #d97706; padding: 14px 16px; border-radius: 8px; margin-top: 20px; line-height: 1.7; font-size: 14px; }
  </style>
</head>
<body>
  <div class="box">
    <h1>MIS Sangcok siap</h1>
    <p class="sub">
      MIS meringkas transaksi yang sudah tercatat menjadi informasi untuk
      mengambil keputusan. Halaman ini menyiapkan tabel ringkasannya dan
      menghitung ulang angka harian dari seluruh transaksi yang ada.
    </p>

    <ul>
      <?php foreach ($pesan as $p) : ?>
        <li><?= $p ?></li>
      <?php endforeach; ?>
    </ul>

    <div class="kartu">
      <div><span>Hari tercatat</span><b><?= (int) $rekap["hari"] ?></b></div>
      <div><span>Total pesanan</span><b><?= (int) $rekap["orderan"] ?></b></div>
      <div><span>Total omzet</span><b>Rp<?= number_format((float) $rekap["omzet"], 0, ",", ".") ?></b></div>
      <div><span>Laba kotor</span><b>Rp<?= number_format((float) $rekap["laba"], 0, ",", ".") ?></b></div>
    </div>

    <p class="sub" style="margin-top:16px">
      Rentang data: <code><?= $rekap["dari"] ?? "-" ?></code> sampai
      <code><?= $rekap["sampai"] ?? "-" ?></code>.
      Transaksi asli: <b><?= $asli ?></b>. Transaksi contoh: <b><?= $contoh ?></b>.
    </p>

    <h2>14 hari terakhir</h2>
    <table>
      <tr>
        <th>Tanggal</th><th class="angka">Pesanan</th><th class="angka">Batal</th>
        <th class="angka">Omzet</th><th class="angka">Laba</th><th class="angka">Item</th>
      </tr>
      <?php if (!$terbaru) : ?>
        <tr><td colspan="6" style="color:#8b7566">Belum ada data.</td></tr>
      <?php endif; ?>
      <?php foreach ($terbaru as $t) : ?>
        <tr>
          <td><?= $t["tanggal"] ?></td>
          <td class="angka"><?= (int) $t["jumlah_order"] ?></td>
          <td class="angka"><?= (int) $t["order_batal"] ?></td>
          <td class="angka">Rp<?= number_format((float) $t["omzet"], 0, ",", ".") ?></td>
          <td class="angka">Rp<?= number_format((float) $t["laba_kotor"], 0, ",", ".") ?></td>
          <td class="angka"><?= (int) $t["produk_terjual"] ?></td>
        </tr>
      <?php endforeach; ?>
    </table>

    <?php if ($contoh === 0) : ?>
      <div class="catatan">
        <b>Datamu masih sedikit.</b> Dengan <?= $asli ?> transaksi saja, grafik tren
        dan analisis pelanggan akan tampak kosong walaupun perhitungannya benar.
        Kalau ini untuk belajar atau demo, kamu bisa menambah transaksi contoh
        120 hari ke belakang. Transaksi aslimu tidak disentuh dan data contoh
        bisa dihapus lagi kapan saja.
      </div>
    <?php endif; ?>

    <h2>Tindakan</h2>
    <a class="btn" href="?">Hitung ulang ringkasan</a>
    <a class="btn abu" href="?contoh_transaksi=1">Tambah transaksi contoh</a>
    <a class="btn abu" href="?lanjutkan=1">Lanjutkan sampai hari ini</a>
    <a class="btn abu" href="?hapus_contoh=1">Hapus transaksi contoh</a>
    <br>
    <a class="btn abu" href="mis.php?action=eksekutif&amp;periode=bulanan">Lihat JSON laporan eksekutif</a>
    <a class="btn abu" href="seed_users.php">Akun</a>
    <a class="btn abu" href="seed_knowledge.php">Pengetahuan</a>

    <p class="sub" style="margin-top:20px">
      Endpoint MIS butuh login manager atau admin, jadi membuka
      <code>mis.php</code> langsung di browser akan dibalas
      "Sesi tidak valid". Itu wajar: aksesnya lewat frontend yang sudah
      membawa token login.
    </p>
  </div>
</body>
</html>
