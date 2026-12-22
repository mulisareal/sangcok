<?php
/**
 * ENDPOINT: /api/orders.php
 * Tabel: transaksi, detail_transaksi, pembayaran, log_status_transaksi, mutasi_stok
 *
 *   POST                       -> buat pesanan baru        (customer)
 *   GET  ?action=list          -> daftar pesanan sesuai peran
 *   GET  ?action=detail&id=1   -> detail + item + timeline
 *   POST ?action=status        -> ubah status              (staff / manager)
 *   POST ?action=bayar         -> customer klaim sudah bayar
 *   POST ?action=konfirmasi    -> staff / manager sahkan pembayaran
 *   POST ?action=cancel        -> batalkan pesanan, stok dikembalikan
 */

require __DIR__ . "/bootstrap.php";

$pdo    = db();
$action = strtolower(teks("action", $_SERVER["REQUEST_METHOD"] === "POST" ? "create" : "list"));

const ONGKIR_FLAT         = 15000;
const BATAS_GRATIS_ONGKIR = 150000;

/* ---------------------------------------------------------- helper */
function bentuk_transaksi(array $r): array
{
    $status = $r["status_transaksi"];

    return [
        "id"             => (int) $r["id_transaksi"],
        "order_code"     => $r["kode_transaksi"],
        "customer_name"  => $r["nama_pembeli"] ?? "",
        "phone"          => $r["no_hp"] ?? "",
        "address"        => $r["alamat_kirim"],
        "note"           => $r["catatan"],
        "payment_method" => $r["metode_bayar"] ?? "transfer_bank",
        "payment_status" => $r["status_bayar"] ?? "belum_bayar",
        "subtotal"       => (int) round((float) $r["subtotal"]),
        "shipping_fee"   => (int) round((float) $r["ongkir"]),
        "discount"       => (int) round((float) $r["diskon"]),
        "total_price"    => (int) round((float) $r["total_bayar"]),
        "status"         => $status,
        "status_label"   => label_status($status),
        "staff_name"     => $r["nama_staff"] ?? null,
        "total_item"     => isset($r["total_item"]) ? (int) $r["total_item"] : 0,
        "created_at"     => $r["tanggal_transaksi"],
        "completed_at"   => $r["waktu_selesai"] ?? null,
        "cancel_reason"  => $r["alasan_batal"] ?? null,
        "next_action"    => aksi_berikutnya_staff($status),
        "customer_hint"  => aksi_customer($status),
    ];
}

/** SELECT standar berisi semua kolom yang dipakai bentuk_transaksi(). */
function sql_transaksi(string $where, string $order = "", string $limit = ""): string
{
    return "SELECT t.*, b.nama_lengkap AS nama_pembeli, s.nama_lengkap AS nama_staff,
                   p.metode_bayar, p.status_bayar,
                   (SELECT COALESCE(SUM(d.jumlah), 0) FROM detail_transaksi d
                     WHERE d.id_transaksi = t.id_transaksi) AS total_item
            FROM transaksi t
            LEFT JOIN pengguna b   ON b.id_pengguna = t.id_pengguna
            LEFT JOIN pengguna s   ON s.id_pengguna = t.ditangani_oleh
            LEFT JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
            WHERE $where $order $limit";
}

function kode_transaksi(PDO $pdo): string
{
    $prefix = "SNG-" . date("Ymd") . "-";
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM transaksi WHERE kode_transaksi LIKE ?");
    $stmt->execute([$prefix . "%"]);

    return $prefix . str_pad((string) ((int) $stmt->fetchColumn() + 1), 3, "0", STR_PAD_LEFT);
}

/** Ringkasan nama item per transaksi, untuk tabel staff. */
function ringkasan_item(PDO $pdo, array $ids): array
{
    if (!$ids) {
        return [];
    }

    $in = implode(",", array_fill(0, count($ids), "?"));
    $stmt = $pdo->prepare(
        "SELECT d.id_transaksi, p.nama_produk, d.jumlah
         FROM detail_transaksi d JOIN produk p ON p.id_produk = d.id_produk
         WHERE d.id_transaksi IN ($in)"
    );
    $stmt->execute($ids);

    $peta = [];
    foreach ($stmt->fetchAll() as $row) {
        $peta[(int) $row["id_transaksi"]][] = $row["nama_produk"] . " x" . $row["jumlah"];
    }

    return $peta;
}

/* ================================================== BUAT PESANAN === */
if ($action === "create") {
    wajib_method("POST");
    $user = wajib_login();

    if ($user["role"] !== "customer") {
        gagal("Akun staff / manager tidak dipakai untuk berbelanja.", 403);
    }

    $noHp   = teks("phone", (string) $user["phone"]);
    $alamat = teks("address", (string) $user["address"]);
    $metode = teks("payment_method", teks("payment", "transfer_bank"));
    $catatan = teks("note");
    $items  = input("items", []);

    if (!in_array($metode, METODE_BAYAR, true)) {
        gagal("Metode pembayaran tidak dikenal.");
    }
    if ($noHp === "" || $alamat === "") {
        gagal("Nomor HP dan alamat pengiriman wajib diisi.");
    }
    if (!is_array($items) || count($items) === 0) {
        gagal("Keranjang kosong, tidak ada yang bisa dipesan.");
    }

    $pdo->beginTransaction();

    try {
        // Harga dan stok diambil ulang dari database, tidak percaya kiriman browser.
        $baris = [];
        $subtotal = 0;

        foreach ($items as $item) {
            $idProduk = (int) ($item["id"] ?? $item["product_id"] ?? 0);
            $jumlah   = (int) ($item["qty"] ?? 0);

            if ($idProduk <= 0 || $jumlah <= 0) {
                throw new RuntimeException("Ada item pesanan yang tidak valid.");
            }

            $stmt = $pdo->prepare(
                "SELECT id_produk, nama_produk, harga, stok, is_aktif FROM produk WHERE id_produk = ? FOR UPDATE"
            );
            $stmt->execute([$idProduk]);
            $p = $stmt->fetch();

            if (!$p || (int) $p["is_aktif"] !== 1) {
                throw new RuntimeException("Produk tidak tersedia lagi.");
            }
            if ((int) $p["stok"] < $jumlah) {
                throw new RuntimeException("Stok " . $p["nama_produk"] . " tinggal " . $p["stok"] . " pcs.");
            }

            $harga = (int) round((float) $p["harga"]);
            $subtotal += $harga * $jumlah;

            $baris[] = [
                "id"    => $idProduk,
                "nama"  => $p["nama_produk"],
                "harga" => $harga,
                "qty"   => $jumlah,
                "stok"  => (int) $p["stok"] - $jumlah,
            ];
        }

        $ongkir = $subtotal >= BATAS_GRATIS_ONGKIR ? 0 : ONGKIR_FLAT;
        $total  = $subtotal + $ongkir;
        $kode   = kode_transaksi($pdo);

        $pdo->prepare(
            "INSERT INTO transaksi (kode_transaksi, id_pengguna, alamat_kirim, no_hp, catatan,
                                    subtotal, ongkir, total_bayar, status_transaksi)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'menunggu_pembayaran')"
        )->execute([$kode, $user["id"], $alamat, $noHp, $catatan ?: null, $subtotal, $ongkir, $total]);

        $idTransaksi = (int) $pdo->lastInsertId();

        // Kolom subtotal di detail_transaksi dihitung otomatis oleh MySQL.
        $stmtItem = $pdo->prepare(
            "INSERT INTO detail_transaksi (id_transaksi, id_produk, jumlah, harga_satuan) VALUES (?, ?, ?, ?)"
        );
        $stmtStok = $pdo->prepare("UPDATE produk SET stok = ?, terjual = terjual + ? WHERE id_produk = ?");

        foreach ($baris as $b) {
            $stmtItem->execute([$idTransaksi, $b["id"], $b["qty"], $b["harga"]]);
            $stmtStok->execute([$b["stok"], $b["qty"], $b["id"]]);
            catat_stok($pdo, $b["id"], "keluar", $b["qty"], $b["stok"], $idTransaksi, "Pesanan $kode", $user["id"]);
        }

        $pdo->prepare(
            "INSERT INTO pembayaran (id_transaksi, metode_bayar, jumlah_bayar, status_bayar)
             VALUES (?, ?, ?, 'belum_bayar')"
        )->execute([$idTransaksi, $metode, $total]);

        catat_log_status($pdo, $idTransaksi, "menunggu_pembayaran", "Pesanan dibuat oleh customer", $user["id"]);

        $pdo->commit();

        sukses([
            "order" => [
                "id"           => $idTransaksi,
                "order_code"   => $kode,
                "subtotal"     => $subtotal,
                "shipping_fee" => $ongkir,
                "total_price"  => $total,
                "status"       => "menunggu_pembayaran",
            ],
        ], "Pesanan $kode berhasil dibuat. Total " . rupiah($total) . ".", 201);
    } catch (Throwable $e) {
        $pdo->rollBack();
        gagal($e->getMessage(), 400);
    }
}

/* ==================================================== DAFTAR ======= */
if ($action === "list") {
    $user = wajib_login();

    $where  = ["1=1"];
    $params = [];

    if ($user["role"] === "customer") {
        $where[]  = "t.id_pengguna = ?";
        $params[] = $user["id"];
    }

    $status = teks("status");
    if ($status !== "" && strtolower($status) !== "all") {
        if ($status === "aktif") {
            $where[] = "t.status_transaksi NOT IN ('selesai','dibatalkan')";
        } else {
            $where[]  = "t.status_transaksi = ?";
            $params[] = $status;
        }
    }

    $q = teks("q");
    if ($q !== "") {
        $where[]  = "(t.kode_transaksi LIKE ? OR b.nama_lengkap LIKE ? OR t.no_hp LIKE ?)";
        $params[] = "%$q%";
        $params[] = "%$q%";
        $params[] = "%$q%";
    }

    if (teks("periode") === "hari_ini") {
        $where[] = "DATE(t.tanggal_transaksi) = CURDATE()";
    }

    $limit = min(max(angka("limit", 100), 1), 500);

    $sql = sql_transaksi(
        implode(" AND ", $where),
        "ORDER BY FIELD(t.status_transaksi,'menunggu_pembayaran','dikonfirmasi','diproses','siap_kirim','dikirim','selesai','dibatalkan'),
                  t.tanggal_transaksi DESC",
        "LIMIT $limit"
    );

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $peta = ringkasan_item($pdo, array_map(static fn($r) => (int) $r["id_transaksi"], $rows));

    $data = [];
    foreach ($rows as $r) {
        $o = bentuk_transaksi($r);
        $o["ringkasan_item"] = $peta[(int) $r["id_transaksi"]] ?? [];
        $data[] = $o;
    }

    sukses(["data" => $data, "total" => count($data)]);
}

/* ==================================================== DETAIL ======= */
if ($action === "detail") {
    $user = wajib_login();
    $id   = angka("id");

    $stmt = $pdo->prepare(sql_transaksi("t.id_transaksi = ?", "", "LIMIT 1"));
    $stmt->execute([$id]);
    $order = $stmt->fetch();

    if (!$order) {
        gagal("Pesanan tidak ditemukan.", 404);
    }
    if ($user["role"] === "customer" && (int) $order["id_pengguna"] !== $user["id"]) {
        gagal("Pesanan ini bukan milik akun kamu.", 403);
    }

    $itemStmt = $pdo->prepare(
        "SELECT d.id_produk, p.nama_produk, p.varian_rasa, d.harga_satuan, d.jumlah, d.subtotal
         FROM detail_transaksi d LEFT JOIN produk p ON p.id_produk = d.id_produk
         WHERE d.id_transaksi = ?"
    );
    $itemStmt->execute([$id]);

    $logStmt = $pdo->prepare(
        "SELECT l.status, l.catatan, l.waktu, u.nama_lengkap AS oleh
         FROM log_status_transaksi l LEFT JOIN pengguna u ON u.id_pengguna = l.diubah_oleh
         WHERE l.id_transaksi = ? ORDER BY l.id_log ASC"
    );
    $logStmt->execute([$id]);

    $detail = bentuk_transaksi($order);
    $detail["items"] = array_map(static function (array $i): array {
        return [
            "product_id" => $i["id_produk"] !== null ? (int) $i["id_produk"] : null,
            "name"       => $i["nama_produk"] ?? "Produk dihapus",
            "variant"    => $i["varian_rasa"],
            "price"      => (int) round((float) $i["harga_satuan"]),
            "qty"        => (int) $i["jumlah"],
            "subtotal"   => (int) round((float) $i["subtotal"]),
        ];
    }, $itemStmt->fetchAll());

    $detail["timeline"] = array_map(static function (array $l): array {
        return [
            "status"     => $l["status"],
            "label"      => label_status($l["status"]),
            "note"       => $l["catatan"],
            "oleh"       => $l["oleh"],
            "created_at" => $l["waktu"],
        ];
    }, $logStmt->fetchAll());

    sukses(["data" => $detail]);
}

/* ============================================== UBAH STATUS ======== */
if ($action === "status") {
    wajib_method("POST");
    $user = wajib_minimal("staff");

    $id      = angka("id");
    $tujuan  = teks("status");
    $catatan = teks("note");

    $stmt = $pdo->prepare("SELECT * FROM transaksi WHERE id_transaksi = ? LIMIT 1");
    $stmt->execute([$id]);
    $order = $stmt->fetch();

    if (!$order) {
        gagal("Pesanan tidak ditemukan.", 404);
    }
    if (!status_valid($tujuan)) {
        gagal("Status \"$tujuan\" tidak dikenal.");
    }
    if ($tujuan === "dibatalkan") {
        gagal("Gunakan aksi batalkan agar stok produk ikut dikembalikan.");
    }
    if (!boleh_pindah_status($order["status_transaksi"], $tujuan)) {
        gagal(
            "Status tidak bisa langsung berpindah dari " . label_status($order["status_transaksi"]) .
            " ke " . label_status($tujuan) . "."
        );
    }

    $pdo->beginTransaction();

    try {
        if ($tujuan === "selesai") {
            // Pesanan selesai berarti uang sudah diterima, termasuk untuk COD.
            $pdo->prepare(
                "UPDATE transaksi SET status_transaksi = ?, ditangani_oleh = ?, waktu_selesai = NOW()
                 WHERE id_transaksi = ?"
            )->execute([$tujuan, $user["id"], $id]);

            $pdo->prepare(
                "UPDATE pembayaran SET status_bayar = 'lunas', tanggal_bayar = COALESCE(tanggal_bayar, NOW()),
                        diverifikasi_oleh = ? WHERE id_transaksi = ?"
            )->execute([$user["id"], $id]);
        } else {
            $pdo->prepare("UPDATE transaksi SET status_transaksi = ?, ditangani_oleh = ? WHERE id_transaksi = ?")
                ->execute([$tujuan, $user["id"], $id]);
        }

        catat_log_status($pdo, $id, $tujuan, $catatan ?: null, $user["id"]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    // Kunci "status" sudah dipakai pembungkus sukses() untuk menandai
    // berhasil atau gagal, jadi status pesanan dikirim dengan nama lain.
    // Kalau ditumpuk, frontend membaca balasan sukses ini sebagai error.
    sukses([
        "status_baru"  => $tujuan,
        "status_label" => label_status($tujuan),
        "next_action"  => aksi_berikutnya_staff($tujuan),
    ], "Pesanan " . $order["kode_transaksi"] . " sekarang " . label_status($tujuan) . ".");
}

/* ======================================= CUSTOMER KLAIM BAYAR ====== */
if ($action === "bayar") {
    wajib_method("POST");
    $user = wajib_login();

    $id  = angka("id");
    $ref = teks("reference_code");

    $stmt = $pdo->prepare(
        "SELECT t.*, p.status_bayar FROM transaksi t
         LEFT JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
         WHERE t.id_transaksi = ? LIMIT 1"
    );
    $stmt->execute([$id]);
    $order = $stmt->fetch();

    if (!$order) {
        gagal("Pesanan tidak ditemukan.", 404);
    }
    if ($user["role"] === "customer" && (int) $order["id_pengguna"] !== $user["id"]) {
        gagal("Pesanan ini bukan milik akun kamu.", 403);
    }
    if ($order["status_bayar"] === "lunas") {
        gagal("Pesanan ini sudah lunas.");
    }

    $pdo->prepare(
        "UPDATE pembayaran SET status_bayar = 'menunggu_verifikasi', kode_referensi = ? WHERE id_transaksi = ?"
    )->execute([$ref ?: null, $id]);

    catat_log_status($pdo, $id, $order["status_transaksi"], "Customer menyatakan sudah membayar", $user["id"]);

    sukses(["payment_status" => "menunggu_verifikasi"], "Terima kasih. Pembayaran menunggu verifikasi staff.");
}

/* ================================= STAFF KONFIRMASI PEMBAYARAN ==== */
if ($action === "konfirmasi") {
    wajib_method("POST");
    $user = wajib_minimal("staff");

    $id = angka("id");
    $stmt = $pdo->prepare("SELECT * FROM transaksi WHERE id_transaksi = ? LIMIT 1");
    $stmt->execute([$id]);
    $order = $stmt->fetch();

    if (!$order) {
        gagal("Pesanan tidak ditemukan.", 404);
    }

    $pdo->prepare(
        "UPDATE pembayaran SET status_bayar = 'lunas', tanggal_bayar = NOW(), diverifikasi_oleh = ?
         WHERE id_transaksi = ?"
    )->execute([$user["id"], $id]);

    catat_log_status($pdo, $id, $order["status_transaksi"], "Pembayaran diverifikasi " . $user["name"], $user["id"]);

    sukses(["payment_status" => "lunas"], "Pembayaran " . $order["kode_transaksi"] . " sudah diverifikasi.");
}

/* ==================================================== BATALKAN ==== */
if ($action === "cancel") {
    wajib_method("POST");
    $user = wajib_login();

    $id     = angka("id");
    $alasan = teks("reason", "Dibatalkan");

    $stmt = $pdo->prepare("SELECT * FROM transaksi WHERE id_transaksi = ? LIMIT 1");
    $stmt->execute([$id]);
    $order = $stmt->fetch();

    if (!$order) {
        gagal("Pesanan tidak ditemukan.", 404);
    }
    if ($order["status_transaksi"] === "dibatalkan") {
        gagal("Pesanan sudah dibatalkan sebelumnya.");
    }
    if ($order["status_transaksi"] === "selesai") {
        gagal("Pesanan yang sudah selesai tidak bisa dibatalkan.");
    }

    if ($user["role"] === "customer") {
        if ((int) $order["id_pengguna"] !== $user["id"]) {
            gagal("Pesanan ini bukan milik akun kamu.", 403);
        }
        if ($order["status_transaksi"] !== "menunggu_pembayaran") {
            gagal("Pesanan sudah diproses staff, hubungi kami untuk pembatalan.");
        }
    } elseif ($user["role"] === "staff"
        && !in_array($order["status_transaksi"], ["menunggu_pembayaran", "dikonfirmasi"], true)) {
        gagal("Staff hanya boleh membatalkan pesanan yang belum dikemas. Minta bantuan manager.");
    }

    $pdo->beginTransaction();

    try {
        $items = $pdo->prepare("SELECT id_produk, jumlah FROM detail_transaksi WHERE id_transaksi = ?");
        $items->execute([$id]);

        $kembalikan = $pdo->prepare(
            "UPDATE produk SET stok = stok + ?, terjual = GREATEST(terjual - ?, 0) WHERE id_produk = ?"
        );
        $bacaStok = $pdo->prepare("SELECT stok FROM produk WHERE id_produk = ?");

        foreach ($items->fetchAll() as $it) {
            $idProduk = (int) $it["id_produk"];
            $jumlah   = (int) $it["jumlah"];

            $kembalikan->execute([$jumlah, $jumlah, $idProduk]);
            $bacaStok->execute([$idProduk]);

            catat_stok(
                $pdo,
                $idProduk,
                "masuk",
                $jumlah,
                (int) $bacaStok->fetchColumn(),
                $id,
                "Pengembalian stok pembatalan " . $order["kode_transaksi"],
                $user["id"]
            );
        }

        $pdo->prepare("UPDATE transaksi SET status_transaksi = 'dibatalkan', alasan_batal = ? WHERE id_transaksi = ?")
            ->execute([$alasan, $id]);

        $pdo->prepare(
            "UPDATE pembayaran
             SET status_bayar = CASE WHEN status_bayar = 'lunas' THEN 'dikembalikan' ELSE 'gagal' END
             WHERE id_transaksi = ?"
        )->execute([$id]);

        catat_log_status($pdo, $id, "dibatalkan", $alasan . " (oleh " . $user["name"] . ")", $user["id"]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    sukses([], "Pesanan " . $order["kode_transaksi"] . " dibatalkan dan stok dikembalikan.");
}

gagal("Action tidak dikenal: $action", 404);
