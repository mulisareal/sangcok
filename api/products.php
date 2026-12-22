<?php
/**
 * ENDPOINT: /api/products.php   (tabel `produk` + `kategori`)
 *   GET                          -> katalog produk aktif (publik)
 *   GET  ?action=detail&id=1     -> detail satu produk
 *   GET  ?action=kelola          -> termasuk produk nonaktif (staff/manager)
 *   POST ?action=create          -> tambah produk        (manager)
 *   POST ?action=update          -> ubah produk          (manager)
 *   POST ?action=toggle          -> tayang / sembunyikan (manager)
 *   POST ?action=delete          -> hapus produk         (manager)
 *   POST ?action=stock           -> tambah / koreksi stok (staff & manager)
 *
 * Nama kolom di database memakai bahasa Indonesia, sedangkan balasan JSON
 * memakai istilah Inggris supaya seragam dengan komponen React.
 */

require __DIR__ . "/bootstrap.php";

$pdo = db();
$action = strtolower(teks("action", "list"));

const SELECT_PRODUK = "SELECT p.*, k.nama_kategori
                       FROM produk p LEFT JOIN kategori k ON k.id_kategori = p.id_kategori";

function ambil_produk(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(SELECT_PRODUK . " WHERE p.id_produk = ? LIMIT 1");
    $stmt->execute([$id]);

    return $stmt->fetch() ?: null;
}

function bentuk_produk(array $r): array
{
    $stok = (int) $r["stok"];
    $min  = (int) $r["stok_minimum"];
    $harga = (int) round((float) $r["harga"]);
    $modal = (int) round((float) $r["harga_modal"]);

    return [
        "id"           => (int) $r["id_produk"],
        "name"         => $r["nama_produk"],
        "variant"      => $r["varian_rasa"],
        "weight"       => (int) $r["berat_gram"],
        "description"  => $r["deskripsi"],
        "price"        => $harga,
        "cost_price"   => $modal,
        "margin"       => $harga - $modal,
        "stock"        => $stok,
        "min_stock"    => $min,
        "sold"         => (int) $r["terjual"],
        "image"        => $r["gambar"],
        "is_active"    => (int) $r["is_aktif"] === 1,
        "category_id"  => (int) $r["id_kategori"],
        "category"     => $r["nama_kategori"] ?? "Lainnya",
        "stock_status" => $stok <= 0 ? "habis" : ($stok <= $min ? "menipis" : "aman"),
    ];
}

/* ------------------------------------------------------------ detail */
if ($action === "detail") {
    $row = ambil_produk($pdo, angka("id"));
    if (!$row) {
        gagal("Produk tidak ditemukan.", 404);
    }
    sukses(["data" => bentuk_produk($row)]);
}

/* -------------------------------------------- daftar publik / kelola */
if ($action === "list" || $action === "kelola") {
    $kelola = $action === "kelola";
    if ($kelola) {
        wajib_minimal("staff");
    }

    $where  = $kelola ? ["1=1"] : ["p.is_aktif = 1"];
    $params = [];

    $q = teks("q");
    if ($q !== "") {
        $where[]  = "(p.nama_produk LIKE ? OR p.varian_rasa LIKE ? OR p.deskripsi LIKE ?)";
        $params[] = "%$q%";
        $params[] = "%$q%";
        $params[] = "%$q%";
    }

    $kategori = teks("category");
    if ($kategori !== "" && strtolower($kategori) !== "all") {
        $where[]  = "(k.nama_kategori = ? OR p.id_kategori = ?)";
        $params[] = $kategori;
        $params[] = (int) $kategori;
    }

    if (teks("stok") === "menipis") {
        $where[] = "p.stok <= p.stok_minimum";
    }

    $urut = [
        "terbaru"  => "p.tanggal_input DESC",
        "termurah" => "p.harga ASC",
        "termahal" => "p.harga DESC",
        "terlaris" => "p.terjual DESC",
        "nama"     => "p.nama_produk ASC",
    ];
    $orderBy = $urut[teks("sort", "nama")] ?? "p.nama_produk ASC";

    $stmt = $pdo->prepare(SELECT_PRODUK . " WHERE " . implode(" AND ", $where) . " ORDER BY $orderBy");
    $stmt->execute($params);

    $data = array_map("bentuk_produk", $stmt->fetchAll());

    sukses(["data" => $data, "total" => count($data)]);
}

/* --------------------------------------------------- tambah / ubah */
if ($action === "create" || $action === "update") {
    wajib_method("POST");
    wajib_minimal("manager");

    $nama      = teks("name");
    $varian    = teks("variant");
    $berat     = angka("weight", 250);
    $harga     = angka("price");
    $modal     = angka("cost_price");
    $stok      = angka("stock");
    $stokMin   = angka("min_stock", 10);
    $kategori  = angka("category_id");
    $deskripsi = teks("description");
    $gambar    = teks("image");
    $aktif     = (int) !!input("is_active", 1);

    if ($nama === "") {
        gagal("Nama produk wajib diisi.");
    }
    if ($harga <= 0) {
        gagal("Harga jual harus lebih besar dari 0.");
    }
    if ($modal > $harga) {
        gagal("Harga modal tidak boleh lebih besar dari harga jual.");
    }
    if ($kategori <= 0) {
        gagal("Kategori produk wajib dipilih.");
    }

    if ($action === "create") {
        $pdo->prepare(
            "INSERT INTO produk (id_kategori, nama_produk, varian_rasa, berat_gram, deskripsi,
                                 harga, harga_modal, stok, stok_minimum, gambar, is_aktif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $kategori, $nama, $varian ?: null, $berat, $deskripsi ?: null,
            $harga, $modal, $stok, $stokMin, $gambar ?: null, $aktif,
        ]);

        $id = (int) $pdo->lastInsertId();

        if ($stok > 0) {
            catat_stok($pdo, $id, "masuk", $stok, $stok, null, "Stok awal produk baru", user_saat_ini()["id"]);
        }

        sukses(["data" => bentuk_produk(ambil_produk($pdo, $id))], "Produk \"$nama\" berhasil ditambahkan.", 201);
    }

    $id = angka("id");
    $lama = ambil_produk($pdo, $id);
    if (!$lama) {
        gagal("Produk tidak ditemukan.", 404);
    }

    $pdo->prepare(
        "UPDATE produk SET id_kategori = ?, nama_produk = ?, varian_rasa = ?, berat_gram = ?, deskripsi = ?,
                harga = ?, harga_modal = ?, stok = ?, stok_minimum = ?, gambar = ?, is_aktif = ?
         WHERE id_produk = ?"
    )->execute([
        $kategori, $nama, $varian ?: null, $berat, $deskripsi ?: null,
        $harga, $modal, $stok, $stokMin, $gambar ?: null, $aktif, $id,
    ]);

    $selisih = $stok - (int) $lama["stok"];
    if ($selisih !== 0) {
        catat_stok($pdo, $id, "penyesuaian", abs($selisih), $stok, null, "Penyesuaian lewat form edit produk", user_saat_ini()["id"]);
    }

    sukses(["data" => bentuk_produk(ambil_produk($pdo, $id))], "Produk \"$nama\" berhasil diperbarui.");
}

/* ------------------------------------------------------ tayang/sembunyi */
if ($action === "toggle") {
    wajib_method("POST");
    wajib_minimal("manager");

    $id = angka("id");
    $row = ambil_produk($pdo, $id);
    if (!$row) {
        gagal("Produk tidak ditemukan.", 404);
    }

    $baru = (int) $row["is_aktif"] === 1 ? 0 : 1;
    $pdo->prepare("UPDATE produk SET is_aktif = ? WHERE id_produk = ?")->execute([$baru, $id]);

    sukses(
        ["data" => bentuk_produk(ambil_produk($pdo, $id))],
        $baru === 1 ? "Produk ditayangkan kembali." : "Produk disembunyikan dari katalog."
    );
}

/* -------------------------------------------------------------- hapus */
if ($action === "delete") {
    wajib_method("POST");
    wajib_minimal("manager");

    $id = angka("id");
    $row = ambil_produk($pdo, $id);
    if (!$row) {
        gagal("Produk tidak ditemukan.", 404);
    }

    $cek = $pdo->prepare("SELECT COUNT(*) FROM detail_transaksi WHERE id_produk = ?");
    $cek->execute([$id]);

    if ((int) $cek->fetchColumn() > 0) {
        // Produk pernah dibeli, jangan dihapus supaya riwayat transaksi tetap utuh.
        $pdo->prepare("UPDATE produk SET is_aktif = 0 WHERE id_produk = ?")->execute([$id]);
        sukses([], "Produk pernah dibeli, jadi hanya dinonaktifkan agar riwayat transaksi tetap utuh.");
    }

    $pdo->prepare("DELETE FROM produk WHERE id_produk = ?")->execute([$id]);
    sukses([], "Produk \"" . $row["nama_produk"] . "\" dihapus.");
}

/* --------------------------------------------------------- ubah stok */
if ($action === "stock") {
    wajib_method("POST");
    $user = wajib_minimal("staff");

    $id      = angka("id");
    $jumlah  = angka("qty");
    $tipe    = teks("type", "in");
    $catatan = teks("note");

    $row = ambil_produk($pdo, $id);
    if (!$row) {
        gagal("Produk tidak ditemukan.", 404);
    }
    if ($jumlah <= 0) {
        gagal("Jumlah stok harus lebih besar dari 0.");
    }

    $penyesuaian = $tipe === "adjust";
    $stokBaru = $penyesuaian ? $jumlah : (int) $row["stok"] + $jumlah;

    $pdo->prepare("UPDATE produk SET stok = ? WHERE id_produk = ?")->execute([$stokBaru, $id]);
    catat_stok(
        $pdo,
        $id,
        $penyesuaian ? "penyesuaian" : "masuk",
        $jumlah,
        $stokBaru,
        null,
        $catatan ?: null,
        $user["id"]
    );

    sukses(
        ["data" => bentuk_produk(ambil_produk($pdo, $id))],
        "Stok " . $row["nama_produk"] . " sekarang $stokBaru pcs."
    );
}

gagal("Action tidak dikenal: $action", 404);
