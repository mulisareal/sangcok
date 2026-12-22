<?php
/**
 * ENDPOINT: /api/reports.php   (khusus manager)
 *   GET ?from=2026-08-01&to=2026-09-09
 * Laporan penjualan: rekap harian, per kategori, per produk, per metode bayar,
 * plus perbandingan dengan periode sebelumnya yang sama panjangnya.
 */

require __DIR__ . "/bootstrap.php";

$pdo = db();
wajib_minimal("manager");

$to   = teks("to", date("Y-m-d"));
$from = teks("from", date("Y-m-d", strtotime("-29 day")));

if (!strtotime($from) || !strtotime($to)) {
    gagal("Format tanggal harus YYYY-MM-DD.");
}
if (strtotime($from) > strtotime($to)) {
    [$from, $to] = [$to, $from];
}

$hari        = (int) ((strtotime($to) - strtotime($from)) / 86400) + 1;
$fromSebelum = date("Y-m-d", strtotime("$from -$hari day"));
$toSebelum   = date("Y-m-d", strtotime("$from -1 day"));

/** Rekap total pada rentang tanggal tertentu. */
function rekap(PDO $pdo, string $from, string $to): array
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS jumlah_order,
                COALESCE(SUM(total_bayar), 0) AS omzet,
                COALESCE(SUM(ongkir), 0) AS ongkir
         FROM transaksi
         WHERE status_transaksi <> 'dibatalkan' AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
    );
    $stmt->execute([$from, $to]);
    $r = $stmt->fetch();

    $item = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah), 0) FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         WHERE t.status_transaksi <> 'dibatalkan' AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?"
    );
    $item->execute([$from, $to]);

    return [
        "jumlah_order"   => (int) $r["jumlah_order"],
        "omzet"          => (int) round((float) $r["omzet"]),
        "ongkir"         => (int) round((float) $r["ongkir"]),
        "produk_terjual" => (int) $item->fetchColumn(),
    ];
}

$sekarang = rekap($pdo, $from, $to);
$sebelum  = rekap($pdo, $fromSebelum, $toSebelum);
$selisih  = $sebelum["omzet"] > 0
    ? round((($sekarang["omzet"] - $sebelum["omzet"]) / $sebelum["omzet"]) * 100, 1)
    : null;

$harian = $pdo->prepare(
    "SELECT DATE(tanggal_transaksi) AS tanggal, COUNT(*) AS jumlah_order,
            COALESCE(SUM(total_bayar),0) AS omzet
     FROM transaksi
     WHERE status_transaksi <> 'dibatalkan' AND DATE(tanggal_transaksi) BETWEEN ? AND ?
     GROUP BY DATE(tanggal_transaksi) ORDER BY tanggal ASC"
);
$harian->execute([$from, $to]);

$perKategori = $pdo->prepare(
    "SELECT COALESCE(k.nama_kategori, 'Tanpa Kategori') AS kategori,
            SUM(d.jumlah) AS qty, SUM(d.subtotal) AS omzet
     FROM detail_transaksi d
     JOIN transaksi t      ON t.id_transaksi = d.id_transaksi AND t.status_transaksi <> 'dibatalkan'
     LEFT JOIN produk p    ON p.id_produk = d.id_produk
     LEFT JOIN kategori k  ON k.id_kategori = p.id_kategori
     WHERE DATE(t.tanggal_transaksi) BETWEEN ? AND ?
     GROUP BY kategori ORDER BY omzet DESC"
);
$perKategori->execute([$from, $to]);

$perProduk = $pdo->prepare(
    "SELECT p.nama_produk AS nama, SUM(d.jumlah) AS qty, SUM(d.subtotal) AS omzet
     FROM detail_transaksi d
     JOIN transaksi t ON t.id_transaksi = d.id_transaksi AND t.status_transaksi <> 'dibatalkan'
     JOIN produk p    ON p.id_produk = d.id_produk
     WHERE DATE(t.tanggal_transaksi) BETWEEN ? AND ?
     GROUP BY p.nama_produk ORDER BY qty DESC LIMIT 15"
);
$perProduk->execute([$from, $to]);

$perMetode = $pdo->prepare(
    "SELECT p.metode_bayar AS metode, COUNT(*) AS jumlah, COALESCE(SUM(t.total_bayar),0) AS nilai
     FROM transaksi t JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
     WHERE t.status_transaksi <> 'dibatalkan' AND DATE(t.tanggal_transaksi) BETWEEN ? AND ?
     GROUP BY p.metode_bayar ORDER BY nilai DESC"
);
$perMetode->execute([$from, $to]);

$pembatalan = $pdo->prepare(
    "SELECT COUNT(*) AS jumlah, COALESCE(SUM(total_bayar),0) AS nilai
     FROM transaksi
     WHERE status_transaksi = 'dibatalkan' AND DATE(tanggal_transaksi) BETWEEN ? AND ?"
);
$pembatalan->execute([$from, $to]);
$batal = $pembatalan->fetch();

sukses([
    "periode" => [
        "from"       => $from,
        "to"         => $to,
        "hari"       => $hari,
        "pembanding" => ["from" => $fromSebelum, "to" => $toSebelum],
    ],
    "ringkasan" => array_merge($sekarang, [
        "rata_rata_order" => $sekarang["jumlah_order"] > 0
            ? (int) round($sekarang["omzet"] / $sekarang["jumlah_order"]) : 0,
        "order_batal"        => (int) $batal["jumlah"],
        "nilai_batal"        => (int) round((float) $batal["nilai"]),
        "omzet_sebelumnya"   => $sebelum["omzet"],
        "pertumbuhan_persen" => $selisih,
    ]),
    "harian" => array_map(static fn(array $h): array => [
        "tanggal"      => $h["tanggal"],
        "label"        => date("d/m", strtotime($h["tanggal"])),
        "jumlah_order" => (int) $h["jumlah_order"],
        "omzet"        => (int) round((float) $h["omzet"]),
    ], $harian->fetchAll()),
    "per_kategori" => array_map(static fn(array $k): array => [
        "kategori" => $k["kategori"],
        "qty"      => (int) $k["qty"],
        "omzet"    => (int) round((float) $k["omzet"]),
    ], $perKategori->fetchAll()),
    "per_produk" => array_map(static fn(array $p): array => [
        "nama"  => $p["nama"],
        "qty"   => (int) $p["qty"],
        "omzet" => (int) round((float) $p["omzet"]),
    ], $perProduk->fetchAll()),
    "per_metode" => array_map(static fn(array $m): array => [
        "metode" => $m["metode"],
        "jumlah" => (int) $m["jumlah"],
        "nilai"  => (int) round((float) $m["nilai"]),
    ], $perMetode->fetchAll()),
]);
