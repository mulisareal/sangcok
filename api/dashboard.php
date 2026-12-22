<?php
/**
 * ENDPOINT: /api/dashboard.php
 * Satu endpoint, empat bentuk data, ditentukan dari peran user yang login.
 *   customer -> ringkasan belanja pribadi + status pesanan berjalan
 *   staff    -> antrian kerja hari ini + aksi berikutnya + stok menipis
 *   manager  -> omzet, produk terjual, grafik, kinerja tim, peringatan
 *   admin    -> semua data manager + kondisi organisasi (akun & peran)
 */

require __DIR__ . "/bootstrap.php";

$pdo  = db();
$user = wajib_login();
$role = $user["role"];

/**
 * Orang kantor boleh melihat panel milik peran di bawahnya, misalnya admin
 * yang membuka halaman /staff untuk ikut memantau antrian. Supaya bentuk
 * datanya cocok dengan halaman yang dibuka, frontend menyebut panel yang
 * diminta lewat ?panel=staff. Menaikkan diri sendiri tetap tidak bisa:
 * staff yang meminta ?panel=manager akan diabaikan.
 */
$panel = strtolower(teks("panel", ""));

if ($panel !== "" && adalah_pegawai($panel) && adalah_pegawai($role)
    && tingkat_peran($role) >= tingkat_peran($panel)) {
    $role = $panel;
}

/* =================================================== CUSTOMER ===== */
if ($role === "customer") {
    $uid = $user["id"];

    $ringkas = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_pesanan,
            SUM(CASE WHEN status_transaksi NOT IN ('selesai','dibatalkan') THEN 1 ELSE 0 END) AS pesanan_aktif,
            SUM(CASE WHEN status_transaksi = 'selesai' THEN 1 ELSE 0 END) AS pesanan_selesai,
            COALESCE(SUM(CASE WHEN status_transaksi <> 'dibatalkan' THEN total_bayar ELSE 0 END), 0) AS total_belanja
         FROM transaksi WHERE id_pengguna = ?"
    );
    $ringkas->execute([$uid]);
    $r = $ringkas->fetch();

    $porsi = $pdo->prepare(
        "SELECT COALESCE(SUM(d.jumlah), 0) FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         WHERE t.id_pengguna = ? AND t.status_transaksi <> 'dibatalkan'"
    );
    $porsi->execute([$uid]);

    $terakhir = $pdo->prepare(
        "SELECT t.id_transaksi, t.kode_transaksi, t.status_transaksi, t.total_bayar, t.tanggal_transaksi,
                p.status_bayar,
                (SELECT COALESCE(SUM(d.jumlah),0) FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi) AS total_item
         FROM transaksi t LEFT JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
         WHERE t.id_pengguna = ? ORDER BY t.tanggal_transaksi DESC LIMIT 4"
    );
    $terakhir->execute([$uid]);

    $pesanan = array_map(static function (array $o): array {
        return [
            "id"             => (int) $o["id_transaksi"],
            "order_code"     => $o["kode_transaksi"],
            "status"         => $o["status_transaksi"],
            "status_label"   => label_status($o["status_transaksi"]),
            "payment_status" => $o["status_bayar"] ?? "belum_bayar",
            "total_price"    => (int) round((float) $o["total_bayar"]),
            "total_item"     => (int) $o["total_item"],
            "created_at"     => $o["tanggal_transaksi"],
            "customer_hint"  => aksi_customer($o["status_transaksi"]),
        ];
    }, $terakhir->fetchAll());

    $favorit = $pdo->prepare(
        "SELECT d.id_produk, p.nama_produk, SUM(d.jumlah) AS total_qty
         FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         JOIN produk p    ON p.id_produk = d.id_produk
         WHERE t.id_pengguna = ? AND t.status_transaksi <> 'dibatalkan'
         GROUP BY d.id_produk, p.nama_produk ORDER BY total_qty DESC LIMIT 3"
    );
    $favorit->execute([$uid]);

    $terlaris = $pdo->query(
        "SELECT id_produk, nama_produk, varian_rasa, harga, gambar, terjual, id_kategori
         FROM produk WHERE is_aktif = 1 AND stok > 0 ORDER BY terjual DESC LIMIT 4"
    )->fetchAll();

    sukses([
        "role" => "customer",
        "ringkasan" => [
            "total_pesanan"   => (int) $r["total_pesanan"],
            "pesanan_aktif"   => (int) $r["pesanan_aktif"],
            "pesanan_selesai" => (int) $r["pesanan_selesai"],
            "total_belanja"   => (int) round((float) $r["total_belanja"]),
            "total_porsi"     => (int) $porsi->fetchColumn(),
        ],
        "pesanan_terakhir" => $pesanan,
        "menu_favorit"     => array_map(static fn(array $f): array => [
            "product_id" => (int) $f["id_produk"],
            "name"       => $f["nama_produk"],
            "total_qty"  => (int) $f["total_qty"],
        ], $favorit->fetchAll()),
        "rekomendasi" => array_map(static fn(array $p): array => [
            "id"      => (int) $p["id_produk"],
            "name"    => $p["nama_produk"],
            "variant" => $p["varian_rasa"],
            "price"   => (int) round((float) $p["harga"]),
            "image"   => $p["gambar"],
            "sold"    => (int) $p["terjual"],
        ], $terlaris),
    ]);
}

/* ====================================================== STAFF ===== */
if ($role === "staff") {
    $stat = $pdo->query(
        "SELECT
            SUM(CASE WHEN t.status_transaksi = 'menunggu_pembayaran' THEN 1 ELSE 0 END) AS antrian_baru,
            SUM(CASE WHEN t.status_transaksi IN ('dikonfirmasi','diproses') THEN 1 ELSE 0 END) AS sedang_diproses,
            SUM(CASE WHEN t.status_transaksi IN ('siap_kirim','dikirim') THEN 1 ELSE 0 END) AS siap_kirim,
            SUM(CASE WHEN t.status_transaksi = 'selesai' AND DATE(t.waktu_selesai) = CURDATE() THEN 1 ELSE 0 END) AS selesai_hari_ini,
            SUM(CASE WHEN p.status_bayar = 'menunggu_verifikasi' THEN 1 ELSE 0 END) AS bayar_perlu_cek
         FROM transaksi t LEFT JOIN pembayaran p ON p.id_transaksi = t.id_transaksi"
    )->fetch();

    $porsiHariIni = (int) $pdo->query(
        "SELECT COALESCE(SUM(d.jumlah),0) FROM detail_transaksi d
         JOIN transaksi t ON t.id_transaksi = d.id_transaksi
         WHERE DATE(t.tanggal_transaksi) = CURDATE() AND t.status_transaksi <> 'dibatalkan'"
    )->fetchColumn();

    $omzetHariIni = (int) $pdo->query(
        "SELECT COALESCE(SUM(total_bayar),0) FROM transaksi
         WHERE DATE(tanggal_transaksi) = CURDATE() AND status_transaksi <> 'dibatalkan'"
    )->fetchColumn();

    $rows = $pdo->query(
        "SELECT t.*, b.nama_lengkap AS nama_pembeli, s.nama_lengkap AS nama_staff,
                p.metode_bayar, p.status_bayar,
                (SELECT COALESCE(SUM(d.jumlah),0) FROM detail_transaksi d WHERE d.id_transaksi = t.id_transaksi) AS total_item,
                TIMESTAMPDIFF(MINUTE, t.tanggal_transaksi, NOW()) AS umur_menit
         FROM transaksi t
         LEFT JOIN pengguna b   ON b.id_pengguna = t.id_pengguna
         LEFT JOIN pengguna s   ON s.id_pengguna = t.ditangani_oleh
         LEFT JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
         WHERE t.status_transaksi NOT IN ('selesai','dibatalkan')
         ORDER BY FIELD(t.status_transaksi,'menunggu_pembayaran','dikonfirmasi','diproses','siap_kirim','dikirim'),
                  t.tanggal_transaksi ASC
         LIMIT 25"
    )->fetchAll();

    $ids = array_map(static fn($r) => (int) $r["id_transaksi"], $rows);
    $peta = [];

    if ($ids) {
        $in = implode(",", array_fill(0, count($ids), "?"));
        $q = $pdo->prepare(
            "SELECT d.id_transaksi, p.nama_produk, d.jumlah FROM detail_transaksi d
             JOIN produk p ON p.id_produk = d.id_produk WHERE d.id_transaksi IN ($in)"
        );
        $q->execute($ids);
        foreach ($q->fetchAll() as $it) {
            $peta[(int) $it["id_transaksi"]][] = $it["nama_produk"] . " x" . $it["jumlah"];
        }
    }

    $antrian = array_map(static function (array $o) use ($peta): array {
        return [
            "id"             => (int) $o["id_transaksi"],
            "order_code"     => $o["kode_transaksi"],
            "customer_name"  => $o["nama_pembeli"],
            "phone"          => $o["no_hp"],
            "address"        => $o["alamat_kirim"],
            "status"         => $o["status_transaksi"],
            "status_label"   => label_status($o["status_transaksi"]),
            "payment_status" => $o["status_bayar"] ?? "belum_bayar",
            "payment_method" => $o["metode_bayar"] ?? "transfer_bank",
            "total_price"    => (int) round((float) $o["total_bayar"]),
            "total_item"     => (int) $o["total_item"],
            "umur_menit"     => (int) $o["umur_menit"],
            "created_at"     => $o["tanggal_transaksi"],
            "staff_name"     => $o["nama_staff"],
            "ringkasan_item" => $peta[(int) $o["id_transaksi"]] ?? [],
            "next_action"    => aksi_berikutnya_staff($o["status_transaksi"]),
        ];
    }, $rows);

    $stokMenipis = $pdo->query(
        "SELECT id_produk, nama_produk, stok, stok_minimum FROM produk
         WHERE is_aktif = 1 AND stok <= stok_minimum ORDER BY stok ASC LIMIT 10"
    )->fetchAll();

    $fokus = "Semua pesanan sudah tertangani. Waktunya cek stok di gudang.";
    if ((int) $stat["antrian_baru"] > 0) {
        $fokus = "Ada " . (int) $stat["antrian_baru"] . " pesanan baru yang menunggu dikonfirmasi.";
    } elseif ((int) $stat["bayar_perlu_cek"] > 0) {
        $fokus = (int) $stat["bayar_perlu_cek"] . " pembayaran menunggu verifikasi kamu.";
    } elseif ((int) $stat["sedang_diproses"] > 0) {
        $fokus = (int) $stat["sedang_diproses"] . " pesanan sedang dikemas, tandai siap kirim kalau sudah rapi.";
    } elseif ((int) $stat["siap_kirim"] > 0) {
        $fokus = (int) $stat["siap_kirim"] . " paket siap diserahkan ke kurir.";
    }

    sukses([
        "role" => "staff",
        "ringkasan" => [
            "antrian_baru"     => (int) $stat["antrian_baru"],
            "sedang_diproses"  => (int) $stat["sedang_diproses"],
            "siap_kirim"       => (int) $stat["siap_kirim"],
            "selesai_hari_ini" => (int) $stat["selesai_hari_ini"],
            "bayar_perlu_cek"  => (int) $stat["bayar_perlu_cek"],
            "porsi_hari_ini"   => $porsiHariIni,
            "omzet_hari_ini"   => $omzetHariIni,
        ],
        "fokus_hari_ini" => $fokus,
        "antrian"        => $antrian,
        "stok_menipis"   => array_map(static fn(array $p): array => [
            "id"        => (int) $p["id_produk"],
            "name"      => $p["nama_produk"],
            "stock"     => (int) $p["stok"],
            "min_stock" => (int) $p["stok_minimum"],
        ], $stokMenipis),
    ]);
}

/* ========================================= MANAGER & ADMIN ======== */
/* Admin melihat semua yang dilihat manager, ditambah blok "organisasi".
   Datanya dihitung dari query yang sama, jadi tidak ada pekerjaan ganda. */
$stat = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN DATE(tanggal_transaksi) = CURDATE() THEN total_bayar ELSE 0 END), 0) AS omzet_hari_ini,
        COALESCE(SUM(CASE WHEN YEARWEEK(tanggal_transaksi, 1) = YEARWEEK(CURDATE(), 1) THEN total_bayar ELSE 0 END), 0) AS omzet_minggu_ini,
        COALESCE(SUM(CASE WHEN MONTH(tanggal_transaksi) = MONTH(CURDATE()) AND YEAR(tanggal_transaksi) = YEAR(CURDATE()) THEN total_bayar ELSE 0 END), 0) AS omzet_bulan_ini,
        COALESCE(SUM(total_bayar), 0) AS omzet_total,
        COUNT(*) AS total_order,
        SUM(CASE WHEN DATE(tanggal_transaksi) = CURDATE() THEN 1 ELSE 0 END) AS order_hari_ini
     FROM transaksi WHERE status_transaksi <> 'dibatalkan'"
)->fetch();

$statusRow = $pdo->query(
    "SELECT
        SUM(CASE WHEN status_transaksi = 'menunggu_pembayaran' THEN 1 ELSE 0 END) AS menunggu_pembayaran,
        SUM(CASE WHEN status_transaksi = 'dikonfirmasi' THEN 1 ELSE 0 END)        AS dikonfirmasi,
        SUM(CASE WHEN status_transaksi = 'diproses' THEN 1 ELSE 0 END)            AS diproses,
        SUM(CASE WHEN status_transaksi = 'siap_kirim' THEN 1 ELSE 0 END)          AS siap_kirim,
        SUM(CASE WHEN status_transaksi = 'dikirim' THEN 1 ELSE 0 END)             AS dikirim,
        SUM(CASE WHEN status_transaksi = 'selesai' THEN 1 ELSE 0 END)             AS selesai,
        SUM(CASE WHEN status_transaksi = 'dibatalkan' THEN 1 ELSE 0 END)          AS dibatalkan
     FROM transaksi"
)->fetch();

$produkTerjual = (int) $pdo->query(
    "SELECT COALESCE(SUM(d.jumlah),0) FROM detail_transaksi d
     JOIN transaksi t ON t.id_transaksi = d.id_transaksi WHERE t.status_transaksi <> 'dibatalkan'"
)->fetchColumn();

$produkTerjualHariIni = (int) $pdo->query(
    "SELECT COALESCE(SUM(d.jumlah),0) FROM detail_transaksi d
     JOIN transaksi t ON t.id_transaksi = d.id_transaksi
     WHERE t.status_transaksi <> 'dibatalkan' AND DATE(t.tanggal_transaksi) = CURDATE()"
)->fetchColumn();

$estimasiLaba = (int) round((float) $pdo->query(
    "SELECT COALESCE(SUM(d.jumlah * (d.harga_satuan - p.harga_modal)), 0)
     FROM detail_transaksi d
     JOIN transaksi t ON t.id_transaksi = d.id_transaksi
     JOIN produk p    ON p.id_produk = d.id_produk
     WHERE t.status_transaksi <> 'dibatalkan'"
)->fetchColumn());

$hitungUser = $pdo->query(
    "SELECT
        SUM(CASE WHEN role = 'pembeli' THEN 1 ELSE 0 END) AS customer,
        SUM(CASE WHEN role = 'staff' AND status_akun = 'aktif' THEN 1 ELSE 0 END) AS staff_aktif,
        SUM(CASE WHEN role = 'staff' THEN 1 ELSE 0 END) AS staff_total,
        SUM(CASE WHEN role = 'manager' THEN 1 ELSE 0 END) AS manager_total,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admin_total,
        SUM(CASE WHEN role IN ('staff','manager','admin') THEN 1 ELSE 0 END) AS pegawai_total,
        SUM(CASE WHEN role IN ('staff','manager','admin') AND status_akun = 'aktif' THEN 1 ELSE 0 END) AS pegawai_aktif,
        SUM(CASE WHEN status_akun <> 'aktif' THEN 1 ELSE 0 END) AS akun_nonaktif
     FROM pengguna"
)->fetch();

$hitungProduk = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(CASE WHEN is_aktif = 1 THEN 1 ELSE 0 END) AS aktif,
            SUM(CASE WHEN stok <= stok_minimum THEN 1 ELSE 0 END) AS stok_menipis
     FROM produk"
)->fetch();

// Grafik 7 hari terakhir, hari tanpa transaksi tetap muncul sebagai 0.
$grafikRaw = $pdo->query(
    "SELECT DATE(tanggal_transaksi) AS tanggal, COALESCE(SUM(total_bayar),0) AS omzet, COUNT(*) AS jumlah
     FROM transaksi
     WHERE status_transaksi <> 'dibatalkan' AND tanggal_transaksi >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(tanggal_transaksi)"
)->fetchAll();

$peta = [];
foreach ($grafikRaw as $g) {
    $peta[$g["tanggal"]] = $g;
}

$grafik = [];
for ($i = 6; $i >= 0; $i--) {
    $tgl = date("Y-m-d", strtotime("-$i day"));
    $grafik[] = [
        "tanggal" => $tgl,
        "label"   => date("d/m", strtotime($tgl)),
        "omzet"   => (int) round((float) ($peta[$tgl]["omzet"] ?? 0)),
        "jumlah"  => (int) ($peta[$tgl]["jumlah"] ?? 0),
    ];
}

$topProduk = $pdo->query(
    "SELECT p.id_produk, p.nama_produk, p.gambar, p.harga, p.stok,
            COALESCE(SUM(d.jumlah),0) AS qty_terjual,
            COALESCE(SUM(d.subtotal),0) AS omzet
     FROM produk p
     JOIN detail_transaksi d ON d.id_produk = p.id_produk
     JOIN transaksi t ON t.id_transaksi = d.id_transaksi AND t.status_transaksi <> 'dibatalkan'
     GROUP BY p.id_produk, p.nama_produk, p.gambar, p.harga, p.stok
     ORDER BY qty_terjual DESC LIMIT 6"
)->fetchAll();

$kinerjaStaff = $pdo->query("SELECT * FROM v_kinerja_staff ORDER BY transaksi_selesai DESC")->fetchAll();

$metode = $pdo->query(
    "SELECT p.metode_bayar, COUNT(*) AS jumlah, COALESCE(SUM(t.total_bayar),0) AS nilai
     FROM transaksi t JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
     WHERE t.status_transaksi <> 'dibatalkan'
     GROUP BY p.metode_bayar ORDER BY jumlah DESC"
)->fetchAll();

$perluPerhatian = $pdo->query(
    "SELECT t.id_transaksi, t.kode_transaksi, b.nama_lengkap AS nama_pembeli, t.status_transaksi,
            p.status_bayar, t.total_bayar, TIMESTAMPDIFF(MINUTE, t.tanggal_transaksi, NOW()) AS umur_menit
     FROM transaksi t
     LEFT JOIN pengguna b   ON b.id_pengguna = t.id_pengguna
     LEFT JOIN pembayaran p ON p.id_transaksi = t.id_transaksi
     WHERE (t.status_transaksi = 'menunggu_pembayaran' AND TIMESTAMPDIFF(MINUTE, t.tanggal_transaksi, NOW()) > 60)
        OR p.status_bayar = 'menunggu_verifikasi'
     ORDER BY t.tanggal_transaksi ASC LIMIT 10"
)->fetchAll();

$stokMenipis = $pdo->query(
    "SELECT id_produk, nama_produk, stok, stok_minimum, harga FROM produk
     WHERE is_aktif = 1 AND stok <= stok_minimum ORDER BY stok ASC LIMIT 10"
)->fetchAll();

$totalOrder = (int) $stat["total_order"];
$omzetTotal = (int) round((float) $stat["omzet_total"]);
$rataOrder  = $totalOrder > 0 ? (int) round($omzetTotal / $totalOrder) : 0;

/* ------------------------------------ tambahan khusus panel admin - */
$organisasi = null;

if ($role === "admin") {
    // Daftar seluruh orang kantor beserta beban kerjanya.
    $pegawai = $pdo->query(
        "SELECT u.id_pengguna, u.nama_lengkap, u.email, u.no_hp, u.role, u.status_akun,
                u.tanggal_daftar, u.terakhir_login,
                COUNT(t.id_transaksi) AS order_ditangani,
                SUM(CASE WHEN t.status_transaksi = 'selesai' THEN 1 ELSE 0 END) AS order_selesai
         FROM pengguna u
         LEFT JOIN transaksi t ON t.ditangani_oleh = u.id_pengguna
         WHERE u.role IN ('staff','manager','admin')
         GROUP BY u.id_pengguna, u.nama_lengkap, u.email, u.no_hp, u.role, u.status_akun,
                  u.tanggal_daftar, u.terakhir_login
         ORDER BY FIELD(u.role,'admin','manager','staff'), u.nama_lengkap"
    )->fetchAll();

    // Jejak audit terbaru: siapa mengubah status pesanan apa.
    $aktivitas = $pdo->query(
        "SELECT l.id_log, l.status, l.catatan, l.waktu,
                t.kode_transaksi, u.nama_lengkap AS nama_pegawai, u.role
         FROM log_status_transaksi l
         LEFT JOIN transaksi t ON t.id_transaksi = l.id_transaksi
         LEFT JOIN pengguna  u ON u.id_pengguna  = l.diubah_oleh
         WHERE l.diubah_oleh IS NOT NULL
         ORDER BY l.waktu DESC LIMIT 12"
    )->fetchAll();

    // Artikel yang menunggu keputusan admin. Ditaruh di dashboard supaya
    // antrean tidak terlewat hanya karena admin belum membuka menunya.
    $adaPengetahuan = (bool) $pdo->query("SHOW TABLES LIKE 'pengetahuan'")->fetch();
    $pengetahuan = ["diajukan" => 0, "terbit" => 0, "internal" => 0, "antre" => []];

    if ($adaPengetahuan) {
        $hitungArtikel = $pdo->query(
            "SELECT
                SUM(CASE WHEN status = 'diajukan' THEN 1 ELSE 0 END) AS diajukan,
                SUM(CASE WHEN status = 'terbit'   THEN 1 ELSE 0 END) AS terbit,
                SUM(CASE WHEN status = 'internal' THEN 1 ELSE 0 END) AS internal,
                COALESCE(SUM(dilihat), 0)                            AS dibaca
             FROM pengetahuan"
        )->fetch();

        $antre = $pdo->query(
            "SELECT p.id_pengetahuan, p.judul, p.ringkasan, p.kategori, p.ikon, p.waktu_diubah,
                    u.nama_lengkap AS nama_penulis, u.role AS peran_penulis
             FROM pengetahuan p
             LEFT JOIN pengguna u ON u.id_pengguna = p.dibuat_oleh
             WHERE p.status = 'diajukan'
             ORDER BY p.waktu_diubah ASC LIMIT 5"
        )->fetchAll();

        $pengetahuan = [
            "diajukan" => (int) $hitungArtikel["diajukan"],
            "terbit"   => (int) $hitungArtikel["terbit"],
            "internal" => (int) $hitungArtikel["internal"],
            "dibaca"   => (int) $hitungArtikel["dibaca"],
            "antre"    => array_map(static fn(array $a): array => [
                "id"             => (int) $a["id_pengetahuan"],
                "title"          => $a["judul"],
                "summary"        => $a["ringkasan"],
                "category_label" => label_kategori_pengetahuan($a["kategori"]),
                "icon"           => $a["ikon"] ?: ikon_kategori_pengetahuan($a["kategori"]),
                "author_name"    => $a["nama_penulis"],
                "author_role"    => $a["peran_penulis"] ? label_peran($a["peran_penulis"]) : null,
                "updated_at"     => $a["waktu_diubah"],
            ], $antre),
        ];
    }

    $organisasi = [
        "pengetahuan" => $pengetahuan,
        "jumlah_akun" => [
            "admin"         => (int) $hitungUser["admin_total"],
            "manager"       => (int) $hitungUser["manager_total"],
            "staff"         => (int) $hitungUser["staff_total"],
            "customer"      => (int) $hitungUser["customer"],
            "pegawai_total" => (int) $hitungUser["pegawai_total"],
            "pegawai_aktif" => (int) $hitungUser["pegawai_aktif"],
            "nonaktif"      => (int) $hitungUser["akun_nonaktif"],
        ],
        "pegawai" => array_map(static fn(array $u): array => [
            "id"              => (int) $u["id_pengguna"],
            "name"            => $u["nama_lengkap"],
            "email"           => $u["email"],
            "phone"           => $u["no_hp"],
            "role"            => role_ke_web($u["role"]),
            "role_label"      => label_peran($u["role"]),
            "is_active"       => $u["status_akun"] === "aktif",
            "joined_at"       => $u["tanggal_daftar"],
            "last_login_at"   => $u["terakhir_login"],
            "order_ditangani" => (int) $u["order_ditangani"],
            "order_selesai"   => (int) $u["order_selesai"],
        ], $pegawai),
        "aktivitas" => array_map(static fn(array $a): array => [
            "id"           => (int) $a["id_log"],
            "order_code"   => $a["kode_transaksi"],
            "status"       => $a["status"],
            "status_label" => label_status($a["status"]),
            "note"         => $a["catatan"],
            "by_name"      => $a["nama_pegawai"],
            "by_role"      => $a["role"] ? role_ke_web($a["role"]) : null,
            "at"           => $a["waktu"],
        ], $aktivitas),
    ];
}

$keluaran = [
    "role" => $role,
    "ringkasan" => [
        "omzet_hari_ini"          => (int) round((float) $stat["omzet_hari_ini"]),
        "omzet_minggu_ini"        => (int) round((float) $stat["omzet_minggu_ini"]),
        "omzet_bulan_ini"         => (int) round((float) $stat["omzet_bulan_ini"]),
        "omzet_total"             => $omzetTotal,
        "estimasi_laba"           => $estimasiLaba,
        "total_order"             => $totalOrder,
        "order_hari_ini"          => (int) $stat["order_hari_ini"],
        "rata_rata_order"         => $rataOrder,
        "produk_terjual"          => $produkTerjual,
        "produk_terjual_hari_ini" => $produkTerjualHariIni,
        "produk_total"            => (int) $hitungProduk["total"],
        "produk_aktif"            => (int) $hitungProduk["aktif"],
        "produk_stok_menipis"     => (int) $hitungProduk["stok_menipis"],
        "jumlah_customer"         => (int) $hitungUser["customer"],
        "staff_aktif"             => (int) $hitungUser["staff_aktif"],
        "staff_total"             => (int) $hitungUser["staff_total"],
        "pegawai_total"           => (int) $hitungUser["pegawai_total"],
        "pegawai_aktif"           => (int) $hitungUser["pegawai_aktif"],
    ],
    "distribusi_status" => [
        "menunggu_pembayaran" => (int) $statusRow["menunggu_pembayaran"],
        "dikonfirmasi"        => (int) $statusRow["dikonfirmasi"],
        "diproses"            => (int) $statusRow["diproses"],
        "siap_kirim"          => (int) $statusRow["siap_kirim"],
        "dikirim"             => (int) $statusRow["dikirim"],
        "selesai"             => (int) $statusRow["selesai"],
        "dibatalkan"          => (int) $statusRow["dibatalkan"],
    ],
    "grafik_7_hari" => $grafik,
    "top_produk"    => array_map(static fn(array $p): array => [
        "id"          => (int) $p["id_produk"],
        "name"        => $p["nama_produk"],
        "image"       => $p["gambar"],
        "price"       => (int) round((float) $p["harga"]),
        "stock"       => (int) $p["stok"],
        "qty_terjual" => (int) $p["qty_terjual"],
        "omzet"       => (int) round((float) $p["omzet"]),
    ], $topProduk),
    "kinerja_staff" => array_map(static fn(array $s): array => [
        "id"              => (int) $s["id_pengguna"],
        "name"            => $s["nama_lengkap"],
        "email"           => $s["email"],
        "role"            => role_ke_web($s["role"] ?? "staff"),
        "role_label"      => label_peran($s["role"] ?? "staff"),
        "order_ditangani" => (int) $s["transaksi_ditangani"],
        "order_selesai"   => (int) $s["transaksi_selesai"],
        "total_omzet"     => (int) round((float) $s["total_omzet"]),
    ], $kinerjaStaff),
    "metode_pembayaran" => array_map(static fn(array $m): array => [
        "metode" => $m["metode_bayar"],
        "jumlah" => (int) $m["jumlah"],
        "nilai"  => (int) round((float) $m["nilai"]),
    ], $metode),
    "perlu_perhatian" => array_map(static fn(array $o): array => [
        "id"             => (int) $o["id_transaksi"],
        "order_code"     => $o["kode_transaksi"],
        "customer_name"  => $o["nama_pembeli"],
        "status"         => $o["status_transaksi"],
        "status_label"   => label_status($o["status_transaksi"]),
        "payment_status" => $o["status_bayar"] ?? "belum_bayar",
        "total_price"    => (int) round((float) $o["total_bayar"]),
        "umur_menit"     => (int) $o["umur_menit"],
    ], $perluPerhatian),
    "stok_menipis" => array_map(static fn(array $p): array => [
        "id"        => (int) $p["id_produk"],
        "name"      => $p["nama_produk"],
        "stock"     => (int) $p["stok"],
        "min_stock" => (int) $p["stok_minimum"],
        "price"     => (int) round((float) $p["harga"]),
    ], $stokMenipis),
];

if ($organisasi !== null) {
    $keluaran["organisasi"] = $organisasi;
}

sukses($keluaran);
