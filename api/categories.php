<?php
/**
 * ENDPOINT: /api/categories.php   (tabel `kategori`)
 *   GET                  -> daftar kategori + jumlah produk aktif
 *   POST ?action=create  -> tambah kategori (manager)
 */

require __DIR__ . "/bootstrap.php";

$pdo = db();
$action = strtolower(teks("action", "list"));

if ($action === "create") {
    wajib_method("POST");
    wajib_minimal("manager");

    $nama = teks("name");
    if ($nama === "") {
        gagal("Nama kategori wajib diisi.");
    }

    $cek = $pdo->prepare("SELECT id_kategori FROM kategori WHERE nama_kategori = ? LIMIT 1");
    $cek->execute([$nama]);
    if ($cek->fetch()) {
        gagal("Kategori dengan nama itu sudah ada.", 409);
    }

    $pdo->prepare("INSERT INTO kategori (nama_kategori, deskripsi, ikon) VALUES (?, ?, ?)")
        ->execute([$nama, teks("description") ?: null, teks("icon") ?: "🍌"]);

    sukses(["id" => (int) $pdo->lastInsertId()], "Kategori \"$nama\" ditambahkan.", 201);
}

$rows = $pdo->query(
    "SELECT k.id_kategori, k.nama_kategori, k.deskripsi, k.ikon, k.is_aktif,
            COUNT(p.id_produk) AS jumlah_produk
     FROM kategori k
     LEFT JOIN produk p ON p.id_kategori = k.id_kategori AND p.is_aktif = 1
     GROUP BY k.id_kategori, k.nama_kategori, k.deskripsi, k.ikon, k.is_aktif
     ORDER BY k.id_kategori ASC"
)->fetchAll();

$data = array_map(static function (array $r): array {
    return [
        "id"            => (int) $r["id_kategori"],
        "name"          => $r["nama_kategori"],
        "slug"          => $r["nama_kategori"],
        "description"   => $r["deskripsi"],
        "icon"          => $r["ikon"] ?: "🍌",
        "is_active"     => (int) $r["is_aktif"] === 1,
        "jumlah_produk" => (int) $r["jumlah_produk"],
    ];
}, $rows);

sukses(["data" => $data]);
