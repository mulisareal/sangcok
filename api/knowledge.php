<?php
/**
 * ENDPOINT: /api/knowledge.php   (tabel `pengetahuan`)
 *
 * Bagian publik (boleh tanpa login, dipakai customer):
 *   GET  ?action=publik            -> daftar artikel berstatus `terbit`
 *   GET  ?action=baca&slug=...     -> isi satu artikel terbit (+hitung dibaca)
 *
 * Bagian tim kantor (staff ke atas):
 *   GET  ?action=list              -> daftar kerja + statistik + antrean admin
 *   GET  ?action=detail&id=...     -> satu artikel lengkap + riwayat statusnya
 *   POST ?action=create            -> tulis artikel baru (masuk sebagai draf)
 *   POST ?action=update            -> sunting artikel
 *   POST ?action=ajukan            -> kirim ke admin untuk dinilai
 *   POST ?action=hapus             -> hapus artikel
 *
 * Bagian admin saja:
 *   POST ?action=putuskan          -> terbit / internal / ditolak (+catatan)
 *   POST ?action=visibilitas       -> cabut atau tayangkan lagi ke customer
 *
 * Customer TIDAK punya jalan untuk mengubah apa pun di sini. Semua aksi
 * tulis memakai wajib_minimal("staff"), dan keputusan tayang dikunci admin.
 */

require __DIR__ . "/bootstrap.php";

$pdo    = db();
$action = strtolower(teks("action", "publik"));

/* Kolom yang selalu diambil bersama nama penulis & pemutusnya. */
const PILIH_PENGETAHUAN = "p.*, penulis.nama_lengkap AS nama_penulis, penulis.role AS peran_penulis,
                           pemutus.nama_lengkap AS nama_pemutus";
const GABUNG_PENGETAHUAN = "FROM pengetahuan p
     LEFT JOIN pengguna penulis ON penulis.id_pengguna = p.dibuat_oleh
     LEFT JOIN pengguna pemutus ON pemutus.id_pengguna = p.diputus_oleh";

/** Ambil satu artikel lengkap dengan data penulisnya, atau balas 404. */
function ambil_artikel(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare(
        "SELECT " . PILIH_PENGETAHUAN . " " . GABUNG_PENGETAHUAN . " WHERE p.id_pengetahuan = ? LIMIT 1"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        gagal("Artikel pengetahuan tidak ditemukan.", 404);
    }

    return $row;
}

/* ============================================ BAGIAN PUBLIK (CUSTOMER) === */

if ($action === "publik") {
    $kategori = teks("kategori");
    $cari     = teks("q");

    $where  = ["p.status = 'terbit'"];
    $params = [];

    if ($kategori !== "" && $kategori !== "all" && isset(KATEGORI_PENGETAHUAN[$kategori])) {
        $where[]  = "p.kategori = ?";
        $params[] = $kategori;
    }
    if ($cari !== "") {
        $where[]  = "(p.judul LIKE ? OR p.ringkasan LIKE ?)";
        $params[] = "%$cari%";
        $params[] = "%$cari%";
    }

    $stmt = $pdo->prepare(
        "SELECT " . PILIH_PENGETAHUAN . " " . GABUNG_PENGETAHUAN . "
         WHERE " . implode(" AND ", $where) . "
         ORDER BY p.waktu_diputus DESC, p.waktu_diubah DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Jumlah artikel per kategori supaya tombol filter bisa menampilkan angka.
    $hitung = [];
    foreach ($pdo->query(
        "SELECT kategori, COUNT(*) AS jumlah FROM pengetahuan WHERE status = 'terbit' GROUP BY kategori"
    ) as $k) {
        $hitung[$k["kategori"]] = (int) $k["jumlah"];
    }

    $kategoriKeluar = [];
    foreach (KATEGORI_PENGETAHUAN as $kunci => $info) {
        if (($hitung[$kunci] ?? 0) > 0) {
            $kategoriKeluar[] = [
                "value"  => $kunci,
                "label"  => $info["label"],
                "icon"   => $info["ikon"],
                "jumlah" => $hitung[$kunci],
            ];
        }
    }

    sukses([
        "data"      => array_map(static fn(array $r): array => bentuk_pengetahuan($r), $rows),
        "total"     => count($rows),
        "kategori"  => $kategoriKeluar,
    ]);
}

if ($action === "baca") {
    $slug = teks("slug");

    $stmt = $pdo->prepare(
        "SELECT " . PILIH_PENGETAHUAN . " " . GABUNG_PENGETAHUAN . "
         WHERE p.slug = ? AND p.status = 'terbit' LIMIT 1"
    );
    $stmt->execute([$slug]);
    $row = $stmt->fetch();

    if (!$row) {
        gagal("Artikel tidak ditemukan atau belum ditayangkan.", 404);
    }

    $pdo->prepare("UPDATE pengetahuan SET dilihat = dilihat + 1 WHERE id_pengetahuan = ?")
        ->execute([(int) $row["id_pengetahuan"]]);
    $row["dilihat"] = (int) $row["dilihat"] + 1;

    // Bacaan lain di kategori yang sama, sebagai saran lanjutan.
    $lain = $pdo->prepare(
        "SELECT " . PILIH_PENGETAHUAN . " " . GABUNG_PENGETAHUAN . "
         WHERE p.status = 'terbit' AND p.kategori = ? AND p.id_pengetahuan <> ?
         ORDER BY p.dilihat DESC LIMIT 3"
    );
    $lain->execute([$row["kategori"], (int) $row["id_pengetahuan"]]);

    sukses([
        "artikel" => bentuk_pengetahuan($row, true),
        "lainnya" => array_map(static fn(array $r): array => bentuk_pengetahuan($r), $lain->fetchAll()),
    ]);
}

/* =========================================== BAGIAN TIM KANTOR =========== */

$saya = wajib_minimal("staff");

/* ------------------------------------------------------------- daftar */
if ($action === "list") {
    $status   = teks("status", "all");
    $kategori = teks("kategori", "all");

    $where  = ["1=1"];
    $params = [];

    if ($status === "milik_saya") {
        $where[]  = "p.dibuat_oleh = ?";
        $params[] = $saya["id"];
    } elseif ($status !== "all" && in_array($status, SEMUA_STATUS_PENGETAHUAN, true)) {
        $where[]  = "p.status = ?";
        $params[] = $status;
    }

    if ($kategori !== "all" && isset(KATEGORI_PENGETAHUAN[$kategori])) {
        $where[]  = "p.kategori = ?";
        $params[] = $kategori;
    }

    $stmt = $pdo->prepare(
        "SELECT " . PILIH_PENGETAHUAN . " " . GABUNG_PENGETAHUAN . "
         WHERE " . implode(" AND ", $where) . "
         ORDER BY FIELD(p.status,'diajukan','ditolak','draft','terbit','internal'), p.waktu_diubah DESC"
    );
    $stmt->execute($params);

    $ringkas = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'draft'    THEN 1 ELSE 0 END) AS draft,
            SUM(CASE WHEN status = 'diajukan' THEN 1 ELSE 0 END) AS diajukan,
            SUM(CASE WHEN status = 'terbit'   THEN 1 ELSE 0 END) AS terbit,
            SUM(CASE WHEN status = 'internal' THEN 1 ELSE 0 END) AS internal,
            SUM(CASE WHEN status = 'ditolak'  THEN 1 ELSE 0 END) AS ditolak,
            COALESCE(SUM(dilihat), 0) AS total_dibaca
         FROM pengetahuan"
    )->fetch();

    $milikSaya = $pdo->prepare("SELECT COUNT(*) FROM pengetahuan WHERE dibuat_oleh = ?");
    $milikSaya->execute([$saya["id"]]);

    sukses([
        "data" => array_map(
            static fn(array $r): array => bentuk_pengetahuan($r, false, $saya),
            $stmt->fetchAll()
        ),
        "ringkasan" => [
            "total"        => (int) $ringkas["total"],
            "draft"        => (int) $ringkas["draft"],
            "diajukan"     => (int) $ringkas["diajukan"],
            "terbit"       => (int) $ringkas["terbit"],
            "internal"     => (int) $ringkas["internal"],
            "ditolak"      => (int) $ringkas["ditolak"],
            "total_dibaca" => (int) $ringkas["total_dibaca"],
            "milik_saya"   => (int) $milikSaya->fetchColumn(),
        ],
        "saya" => [
            "id"            => $saya["id"],
            "role"          => $saya["role"],
            // Hanya admin yang boleh memutuskan artikel tayang ke customer.
            "boleh_putuskan" => $saya["role"] === "admin",
        ],
        "kategori" => array_map(
            static fn(string $k): array => [
                "value" => $k,
                "label" => KATEGORI_PENGETAHUAN[$k]["label"],
                "icon"  => KATEGORI_PENGETAHUAN[$k]["ikon"],
            ],
            array_keys(KATEGORI_PENGETAHUAN)
        ),
    ]);
}

/* ------------------------------------------------------------- detail */
if ($action === "detail") {
    $row = ambil_artikel($pdo, angka("id"));

    $log = $pdo->prepare(
        "SELECT l.status, l.catatan, l.waktu, u.nama_lengkap, u.role
         FROM log_pengetahuan l
         LEFT JOIN pengguna u ON u.id_pengguna = l.diubah_oleh
         WHERE l.id_pengetahuan = ? ORDER BY l.waktu DESC, l.id_log DESC"
    );
    $log->execute([(int) $row["id_pengetahuan"]]);

    sukses([
        "artikel" => bentuk_pengetahuan($row, true, $saya),
        "riwayat" => array_map(static fn(array $l): array => [
            "status"       => $l["status"],
            "status_label" => label_status_pengetahuan($l["status"]),
            "note"         => $l["catatan"],
            "by_name"      => $l["nama_lengkap"],
            "by_role"      => $l["role"] ? label_peran($l["role"]) : null,
            "at"           => $l["waktu"],
        ], $log->fetchAll()),
    ]);
}

/* ------------------------------------------------- baca & bersihkan isian */
function isian_artikel(): array
{
    $judul     = teks("title");
    $ringkasan = teks("summary");
    $isi       = trim((string) input("body", ""));
    $kategori  = teks("category", "panduan_belanja");
    $ikon      = teks("icon");

    if ($judul === "" || $ringkasan === "" || $isi === "") {
        gagal("Judul, ringkasan, dan isi artikel wajib diisi.");
    }
    if (mb_strlen($judul) > 160) {
        gagal("Judul terlalu panjang, maksimal 160 karakter.");
    }
    if (mb_strlen($ringkasan) > 300) {
        gagal("Ringkasan terlalu panjang, maksimal 300 karakter.");
    }
    if (!isset(KATEGORI_PENGETAHUAN[$kategori])) {
        gagal("Kategori tidak dikenal.");
    }

    return [
        "judul"     => $judul,
        "ringkasan" => $ringkasan,
        "isi"       => $isi,
        "kategori"  => $kategori,
        "ikon"      => $ikon !== "" ? mb_substr($ikon, 0, 8) : null,
    ];
}

/* ------------------------------------------------------------- create */
if ($action === "create") {
    wajib_method("POST");

    $f = isian_artikel();

    // Semua tulisan baru masuk sebagai draf, termasuk tulisan admin sendiri.
    // Admin boleh langsung mengajukan dan memutuskan setelahnya.
    $pdo->prepare(
        "INSERT INTO pengetahuan (judul, slug, ringkasan, isi, kategori, ikon, status, dibuat_oleh)
         VALUES (?, ?, ?, ?, ?, ?, 'draft', ?)"
    )->execute([
        $f["judul"], slug_pengetahuan($pdo, $f["judul"]), $f["ringkasan"],
        $f["isi"], $f["kategori"], $f["ikon"], $saya["id"],
    ]);

    $id = (int) $pdo->lastInsertId();
    catat_log_pengetahuan($pdo, $id, "draft", "Artikel dibuat", $saya["id"]);

    sukses(["id" => $id], "Artikel \"" . $f["judul"] . "\" tersimpan sebagai draf.", 201);
}

/* ------------------------------------------------------------- update */
if ($action === "update") {
    wajib_method("POST");

    $row = ambil_artikel($pdo, angka("id"));

    if (!boleh_ubah_pengetahuan($saya, $row)) {
        gagal("Artikel ini ditulis " . label_peran($row["peran_penulis"] ?? "staff")
            . " lain, jadi kamu tidak berwenang menyuntingnya.", 403);
    }

    $f = isian_artikel();

    /*
     * Kalau artikel yang sudah disetujui disunting orang selain admin,
     * statusnya dikembalikan ke antrean. Isi yang dibaca customer tidak
     * boleh berubah diam-diam tanpa admin melihatnya lagi.
     */
    $status = $row["status"];
    $pesan  = "Artikel diperbarui.";

    if ($saya["role"] !== "admin" && in_array($status, STATUS_DISETUJUI, true)) {
        $status = "diajukan";
        $pesan  = "Artikel diperbarui dan dikirim ulang ke admin untuk dinilai.";
    }

    $pdo->prepare(
        "UPDATE pengetahuan
         SET judul = ?, slug = ?, ringkasan = ?, isi = ?, kategori = ?, ikon = ?, status = ?
         WHERE id_pengetahuan = ?"
    )->execute([
        $f["judul"], slug_pengetahuan($pdo, $f["judul"], (int) $row["id_pengetahuan"]),
        $f["ringkasan"], $f["isi"], $f["kategori"], $f["ikon"], $status,
        (int) $row["id_pengetahuan"],
    ]);

    if ($status !== $row["status"]) {
        catat_log_pengetahuan(
            $pdo,
            (int) $row["id_pengetahuan"],
            $status,
            "Disunting ulang, perlu ditinjau admin",
            $saya["id"]
        );
    }

    sukses([], $pesan);
}

/* ------------------------------------------------------------- ajukan */
if ($action === "ajukan") {
    wajib_method("POST");

    $row = ambil_artikel($pdo, angka("id"));

    if (!boleh_ubah_pengetahuan($saya, $row)) {
        gagal("Kamu tidak berwenang mengajukan artikel milik orang lain.", 403);
    }
    if ($row["status"] === "diajukan") {
        gagal("Artikel ini sudah ada di antrean admin.");
    }
    if (in_array($row["status"], STATUS_DISETUJUI, true)) {
        gagal("Artikel ini sudah disetujui admin. Sunting isinya kalau ingin diperiksa ulang.");
    }

    $pdo->prepare("UPDATE pengetahuan SET status = 'diajukan', catatan_admin = NULL WHERE id_pengetahuan = ?")
        ->execute([(int) $row["id_pengetahuan"]]);

    catat_log_pengetahuan($pdo, (int) $row["id_pengetahuan"], "diajukan", "Diajukan ke admin", $saya["id"]);

    sukses([], "Artikel dikirim ke admin. Tunggu keputusan tayang atau tidak.");
}

/* -------------------------------------------------------------- hapus */
if ($action === "hapus") {
    wajib_method("POST");

    $row = ambil_artikel($pdo, angka("id"));

    // Selain admin, artikel yang sudah pernah disetujui tidak boleh dihapus
    // sepihak karena mungkin sedang dibaca customer.
    if ($saya["role"] !== "admin") {
        if (!boleh_ubah_pengetahuan($saya, $row)) {
            gagal("Kamu tidak berwenang menghapus artikel ini.", 403);
        }
        if (in_array($row["status"], STATUS_DISETUJUI, true)) {
            gagal("Artikel yang sudah disetujui hanya bisa dihapus admin.", 403);
        }
    }

    $pdo->prepare("DELETE FROM pengetahuan WHERE id_pengetahuan = ?")
        ->execute([(int) $row["id_pengetahuan"]]);

    sukses([], "Artikel \"" . $row["judul"] . "\" dihapus.");
}

/* ============================================= KEPUTUSAN ADMIN =========== */

if ($action === "putuskan") {
    wajib_method("POST");
    wajib_role("admin");

    $row      = ambil_artikel($pdo, angka("id"));
    $keputusan = strtolower(teks("keputusan"));
    $catatan   = teks("note");

    if (!in_array($keputusan, ["terbit", "internal", "ditolak"], true)) {
        gagal("Keputusan harus salah satu dari: terbit, internal, ditolak.");
    }
    if ($keputusan === "ditolak" && $catatan === "") {
        gagal("Tulis alasannya supaya penulis tahu apa yang perlu diperbaiki.");
    }

    $pdo->prepare(
        "UPDATE pengetahuan
         SET status = ?, catatan_admin = ?, diputus_oleh = ?, waktu_diputus = NOW()
         WHERE id_pengetahuan = ?"
    )->execute([$keputusan, $catatan ?: null, $saya["id"], (int) $row["id_pengetahuan"]]);

    catat_log_pengetahuan($pdo, (int) $row["id_pengetahuan"], $keputusan, $catatan ?: null, $saya["id"]);

    $pesan = match ($keputusan) {
        "terbit"   => "\"" . $row["judul"] . "\" sekarang tayang untuk customer.",
        "internal" => "\"" . $row["judul"] . "\" disetujui, tapi hanya untuk tim kantor.",
        default    => "\"" . $row["judul"] . "\" dikembalikan ke penulis.",
    };

    // Jangan pakai kunci "status" di sini: pembungkus sukses() sudah memakai
    // nama itu untuk menandai berhasil atau gagal.
    sukses([
        "status_baru"  => $keputusan,
        "status_label" => label_status_pengetahuan($keputusan),
    ], $pesan);
}

if ($action === "visibilitas") {
    wajib_method("POST");
    wajib_role("admin");

    $row = ambil_artikel($pdo, angka("id"));

    if (!in_array($row["status"], STATUS_DISETUJUI, true)) {
        gagal("Artikel ini belum disetujui, jadi belum ada yang bisa ditayangkan.");
    }

    $baru = $row["status"] === "terbit" ? "internal" : "terbit";

    $pdo->prepare(
        "UPDATE pengetahuan SET status = ?, diputus_oleh = ?, waktu_diputus = NOW() WHERE id_pengetahuan = ?"
    )->execute([$baru, $saya["id"], (int) $row["id_pengetahuan"]]);

    catat_log_pengetahuan(
        $pdo,
        (int) $row["id_pengetahuan"],
        $baru,
        $baru === "terbit" ? "Ditayangkan ke customer" : "Ditarik dari halaman customer",
        $saya["id"]
    );

    sukses(
        ["status_baru" => $baru, "status_label" => label_status_pengetahuan($baru)],
        $baru === "terbit"
            ? "\"" . $row["judul"] . "\" kembali tayang untuk customer."
            : "\"" . $row["judul"] . "\" ditarik dari halaman customer."
    );
}

gagal("Action tidak dikenal: $action", 404);
