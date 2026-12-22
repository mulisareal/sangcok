<?php
/**
 * Aturan main pusat pengetahuan (tabel `pengetahuan`).
 *
 * Satu artikel melewati alur:
 *   draft -> diajukan -> terbit   (dibaca customer)
 *                     -> internal (hanya tim kantor)
 *                     -> ditolak  (dikembalikan ke penulis + alasan)
 *
 * Yang boleh MENULIS dan MENGEDIT: staff, manager, admin.
 * Yang boleh MEMUTUSKAN tayang atau tidak ke customer: admin saja.
 * Customer hanya membaca yang berstatus `terbit`, tidak bisa mengubah apa pun.
 */

/** Status yang artinya artikel sudah disetujui admin. */
const STATUS_DISETUJUI = ["terbit", "internal"];

const SEMUA_STATUS_PENGETAHUAN = ["draft", "diajukan", "terbit", "internal", "ditolak"];

/** Kategori artikel. Kuncinya ikut tersimpan di kolom `kategori`. */
const KATEGORI_PENGETAHUAN = [
    "panduan_belanja" => ["label" => "Panduan Belanja", "ikon" => "🛍️"],
    "produk"          => ["label" => "Seputar Produk",  "ikon" => "🍌"],
    "penyimpanan"     => ["label" => "Penyimpanan",     "ikon" => "📦"],
    "pengiriman"      => ["label" => "Bayar & Kirim",   "ikon" => "🚚"],
    "operasional"     => ["label" => "Operasional Tim", "ikon" => "⚙️"],
];

function label_kategori_pengetahuan(string $kategori): string
{
    return KATEGORI_PENGETAHUAN[$kategori]["label"] ?? ucfirst($kategori);
}

function ikon_kategori_pengetahuan(string $kategori): string
{
    return KATEGORI_PENGETAHUAN[$kategori]["ikon"] ?? "📄";
}

function label_status_pengetahuan(string $status): string
{
    return match ($status) {
        "draft"    => "Draf",
        "diajukan" => "Menunggu keputusan admin",
        "terbit"   => "Tayang untuk customer",
        "internal" => "Khusus tim kantor",
        "ditolak"  => "Dikembalikan penulis",
        default    => ucfirst($status),
    };
}

/** Kalimat singkat yang menjelaskan apa arti status itu bagi penulis. */
function arahan_status_pengetahuan(string $status): string
{
    return match ($status) {
        "draft"    => "Masih tersimpan sebagai draf. Ajukan kalau sudah siap dinilai admin.",
        "diajukan" => "Sudah masuk antrean admin. Tunggu keputusan tayang atau tidak.",
        "terbit"   => "Sudah dibaca customer di halaman Panduan.",
        "internal" => "Disetujui, tapi hanya dibaca tim kantor. Admin bisa menayangkannya kapan saja.",
        "ditolak"  => "Dikembalikan admin. Perbaiki isinya lalu ajukan lagi.",
        default    => "",
    };
}

/** Buat slug unik dari judul, mis. "Cara Memilih Rasa" -> cara-memilih-rasa. */
function slug_pengetahuan(PDO $pdo, string $judul, ?int $abaikanId = null): string
{
    $dasar = strtolower(trim($judul));
    $dasar = preg_replace("/[^a-z0-9]+/", "-", $dasar);
    $dasar = trim((string) $dasar, "-");
    $dasar = substr($dasar ?: "artikel", 0, 150);

    $kandidat = $dasar;
    $urutan   = 1;

    $cek = $pdo->prepare(
        "SELECT 1 FROM pengetahuan WHERE slug = ? AND id_pengetahuan <> ? LIMIT 1"
    );

    while (true) {
        $cek->execute([$kandidat, $abaikanId ?? 0]);
        if (!$cek->fetchColumn()) {
            return $kandidat;
        }
        $kandidat = $dasar . "-" . (++$urutan);
    }
}

/**
 * Siapa boleh mengedit artikel milik siapa.
 * Penulis selalu boleh menyunting tulisannya sendiri. Selain itu berlaku
 * aturan yang sama dengan kelola akun: hanya boleh menyentuh tulisan orang
 * yang peringkatnya di bawah, dan admin boleh atas semuanya.
 */
function boleh_ubah_pengetahuan(array $saya, array $artikel): bool
{
    if ($saya["role"] === "admin") {
        return true;
    }
    if ((int) ($artikel["dibuat_oleh"] ?? 0) === $saya["id"]) {
        return true;
    }

    return tingkat_peran($saya["role"]) > tingkat_peran($artikel["peran_penulis"] ?? "staff");
}

/** Catat perubahan status supaya keputusan admin punya jejak. */
function catat_log_pengetahuan(PDO $pdo, int $idArtikel, string $status, ?string $catatan, int $olehId): void
{
    $pdo->prepare(
        "INSERT INTO log_pengetahuan (id_pengetahuan, status, catatan, diubah_oleh)
         VALUES (?, ?, ?, ?)"
    )->execute([$idArtikel, $status, $catatan ?: null, $olehId]);
}

/**
 * Bentuk satu baris artikel jadi JSON yang dipakai frontend.
 * `$isiPenuh` dimatikan untuk daftar supaya balasan tidak kebesaran.
 */
function bentuk_pengetahuan(array $row, bool $isiPenuh = false, ?array $saya = null): array
{
    $data = [
        "id"             => (int) $row["id_pengetahuan"],
        "title"          => $row["judul"],
        "slug"           => $row["slug"],
        "summary"        => $row["ringkasan"],
        "category"       => $row["kategori"],
        "category_label" => label_kategori_pengetahuan($row["kategori"]),
        "icon"           => $row["ikon"] ?: ikon_kategori_pengetahuan($row["kategori"]),
        "views"          => (int) ($row["dilihat"] ?? 0),
        "created_at"     => $row["waktu_dibuat"] ?? null,
        "updated_at"     => $row["waktu_diubah"] ?? null,
        "author_name"    => $row["nama_penulis"] ?? null,
    ];

    if (isset($row["status"])) {
        $data["status"]       = $row["status"];
        $data["status_label"] = label_status_pengetahuan($row["status"]);
        $data["status_hint"]  = arahan_status_pengetahuan($row["status"]);
        $data["for_customer"] = $row["status"] === "terbit";
    }

    if (array_key_exists("catatan_admin", $row)) {
        $data["admin_note"] = $row["catatan_admin"];
    }
    if (array_key_exists("peran_penulis", $row)) {
        $data["author_role"]       = $row["peran_penulis"] ? role_ke_web($row["peran_penulis"]) : null;
        $data["author_role_label"] = $row["peran_penulis"] ? label_peran($row["peran_penulis"]) : null;
    }
    if (array_key_exists("nama_pemutus", $row)) {
        $data["decided_by"] = $row["nama_pemutus"];
        $data["decided_at"] = $row["waktu_diputus"] ?? null;
    }
    if ($isiPenuh) {
        $data["body"] = $row["isi"];
    }
    if ($saya !== null) {
        $data["can_edit"] = boleh_ubah_pengetahuan($saya, $row);
    }

    return $data;
}

/** Bikin tabel kalau belum ada, dipakai seeder supaya cukup satu langkah. */
function pastikan_tabel_pengetahuan(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS pengetahuan (
            id_pengetahuan INT AUTO_INCREMENT PRIMARY KEY,
            judul          VARCHAR(160) NOT NULL,
            slug           VARCHAR(180) NOT NULL,
            ringkasan      VARCHAR(300) NOT NULL,
            isi            MEDIUMTEXT   NOT NULL,
            kategori       VARCHAR(40)  NOT NULL DEFAULT 'panduan_belanja',
            ikon           VARCHAR(16)  DEFAULT NULL,
            status         ENUM('draft','diajukan','terbit','internal','ditolak') NOT NULL DEFAULT 'draft',
            catatan_admin  VARCHAR(255) DEFAULT NULL,
            dibuat_oleh    INT          DEFAULT NULL,
            diputus_oleh   INT          DEFAULT NULL,
            dilihat        INT          NOT NULL DEFAULT 0,
            waktu_dibuat   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            waktu_diubah   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            waktu_diputus  DATETIME     DEFAULT NULL,
            UNIQUE KEY uq_pengetahuan_slug (slug),
            INDEX idx_pengetahuan_status   (status),
            INDEX idx_pengetahuan_kategori (kategori),
            CONSTRAINT fk_pengetahuan_penulis FOREIGN KEY (dibuat_oleh)  REFERENCES pengguna(id_pengguna) ON DELETE SET NULL,
            CONSTRAINT fk_pengetahuan_admin   FOREIGN KEY (diputus_oleh) REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS log_pengetahuan (
            id_log         INT AUTO_INCREMENT PRIMARY KEY,
            id_pengetahuan INT          NOT NULL,
            status         VARCHAR(20)  NOT NULL,
            catatan        VARCHAR(255) DEFAULT NULL,
            diubah_oleh    INT          DEFAULT NULL,
            waktu          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_logpengetahuan_artikel (id_pengetahuan),
            CONSTRAINT fk_logpengetahuan_artikel  FOREIGN KEY (id_pengetahuan) REFERENCES pengetahuan(id_pengetahuan) ON DELETE CASCADE,
            CONSTRAINT fk_logpengetahuan_pengguna FOREIGN KEY (diubah_oleh)    REFERENCES pengguna(id_pengguna)       ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE OR REPLACE VIEW v_pengetahuan_publik AS
         SELECT p.id_pengetahuan, p.judul, p.slug, p.ringkasan, p.isi, p.kategori, p.ikon,
                p.dilihat, p.waktu_diputus AS waktu_terbit, u.nama_lengkap AS nama_penulis
         FROM pengetahuan p
         LEFT JOIN pengguna u ON u.id_pengguna = p.dibuat_oleh
         WHERE p.status = 'terbit'"
    );
}
