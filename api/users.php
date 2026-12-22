<?php
/**
 * ENDPOINT: /api/users.php   (manager & admin, tabel `pengguna`)
 *
 * Semua akun kantor dan akun pembeli ada di satu tabel yang sama,
 * jadi halaman ini mengelola keduanya sekaligus.
 *
 *   GET  ?role=staff|manager|admin|customer|pegawai|all -> daftar akun + statistik
 *   POST ?action=create                                 -> buat akun pegawai baru
 *   POST ?action=update                                 -> ubah nama, no HP, peran
 *   POST ?action=toggle                                 -> aktifkan / nonaktifkan akun
 *   POST ?action=reset_password                         -> ganti password akun
 *
 * Aturan wewenang (lihat lib/auth.php):
 *   admin   -> boleh mengurus manager, staff, dan customer
 *   manager -> boleh mengurus staff dan customer saja
 * Membuat akun dan memberi peran boleh sampai setinggi peran sendiri,
 * tapi mengubah akun yang sudah setingkat atau lebih tinggi tidak boleh,
 * termasuk akunnya sendiri.
 */

require __DIR__ . "/bootstrap.php";

$pdo  = db();
$saya = wajib_minimal("manager");
$action = strtolower(teks("action", "list"));

/* -------------------------------------------------------- daftar */
if ($action === "list") {
    $role   = teks("role", "all");
    $where  = "1=1";
    $params = [];

    if ($role === "pegawai") {
        // Semua orang kantor, tanpa pembeli.
        $where = "u.role IN ('staff','manager','admin')";
    } elseif ($role !== "all") {
        $roleDb = role_ke_db($role);
        if (in_array($roleDb, ["pembeli", "staff", "manager", "admin"], true)) {
            $where = "u.role = ?";
            $params[] = $roleDb;
        }
    }

    $sql = "SELECT u.id_pengguna, u.nama_lengkap, u.username, u.email, u.no_hp, u.role,
                   u.status_akun, u.tanggal_daftar, u.terakhir_login,
                   COUNT(DISTINCT t.id_transaksi) AS jumlah_order,
                   COALESCE(SUM(CASE WHEN t.status_transaksi <> 'dibatalkan' THEN t.total_bayar ELSE 0 END), 0) AS nilai_order,
                   COUNT(DISTINCT h.id_transaksi) AS order_ditangani
            FROM pengguna u
            LEFT JOIN transaksi t ON t.id_pengguna = u.id_pengguna
            LEFT JOIN transaksi h ON h.ditangani_oleh = u.id_pengguna
            WHERE $where
            GROUP BY u.id_pengguna, u.nama_lengkap, u.username, u.email, u.no_hp, u.role,
                     u.status_akun, u.tanggal_daftar, u.terakhir_login
            ORDER BY FIELD(u.role,'admin','manager','staff','pembeli'), u.nama_lengkap ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $data = array_map(static function (array $u) use ($saya): array {
        $peran = role_ke_web($u["role"]);

        return [
            "id"              => (int) $u["id_pengguna"],
            "name"            => $u["nama_lengkap"],
            "username"        => $u["username"],
            "email"           => $u["email"],
            "phone"           => $u["no_hp"],
            "role"            => $peran,
            "role_label"      => label_peran($peran),
            "is_staff"        => adalah_pegawai($peran),
            // Dipakai frontend untuk mematikan tombol yang memang tidak diizinkan.
            "dapat_dikelola"  => boleh_kelola_akun($saya, $peran),
            "is_active"       => $u["status_akun"] === "aktif",
            "created_at"      => $u["tanggal_daftar"],
            "last_login_at"   => $u["terakhir_login"],
            "jumlah_order"    => (int) $u["jumlah_order"],
            "nilai_order"     => (int) round((float) $u["nilai_order"]),
            "order_ditangani" => (int) $u["order_ditangani"],
        ];
    }, $stmt->fetchAll());

    sukses([
        "data"  => $data,
        "total" => count($data),
        "saya"  => [
            "id"           => $saya["id"],
            "role"         => $saya["role"],
            // Peran yang boleh dia buat / berikan ke akun lain.
            "peran_diizinkan" => array_values(array_filter(
                ["customer", "staff", "manager", "admin"],
                static fn(string $r): bool => boleh_beri_peran($saya, $r)
            )),
        ],
    ]);
}

/* -------------------------------------------------------- create */
if ($action === "create") {
    wajib_method("POST");

    $nama     = teks("name");
    $email    = strtolower(teks("email"));
    $password = (string) input("password", "");
    $noHp     = teks("phone");
    $role     = role_ke_db(teks("role", "staff"));

    if (!in_array($role, ["staff", "manager", "admin"], true)) {
        gagal("Lewat halaman ini hanya bisa membuat akun staff, manager, atau admin.");
    }
    // Boleh merekrut sampai setinggi peran sendiri: admin boleh menambah
    // admin, manager boleh menambah manager, tapi tidak lebih tinggi.
    wajib_boleh_beri_peran($saya, $role);
    if ($nama === "" || $email === "" || $password === "") {
        gagal("Nama, email, dan password wajib diisi.");
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        gagal("Format email tidak valid.");
    }
    if (strlen($password) < 6) {
        gagal("Password minimal 6 karakter.");
    }

    $cek = $pdo->prepare("SELECT id_pengguna FROM pengguna WHERE email = ? LIMIT 1");
    $cek->execute([$email]);
    if ($cek->fetch()) {
        gagal("Email sudah dipakai akun lain.", 409);
    }

    $pdo->prepare(
        "INSERT INTO pengguna (nama_lengkap, username, email, password, no_hp, role)
         VALUES (?, ?, ?, ?, ?, ?)"
    )->execute([
        $nama, username_unik($pdo, $email), $email,
        password_hash($password, PASSWORD_DEFAULT), $noHp ?: null, $role,
    ]);

    sukses(
        ["id" => (int) $pdo->lastInsertId()],
        "Akun " . label_peran($role) . " untuk $nama berhasil dibuat.",
        201
    );
}

/* -------------------------------------------------------- update */
if ($action === "update") {
    wajib_method("POST");

    $id = angka("id");
    $stmt = $pdo->prepare("SELECT * FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    $stmt->execute([$id]);
    $target = $stmt->fetch();

    if (!$target) {
        gagal("Akun tidak ditemukan.", 404);
    }

    $nama      = teks("name", $target["nama_lengkap"]);
    $noHp      = teks("phone", (string) $target["no_hp"]);
    $role      = role_ke_db(teks("role", $target["role"]));
    $peranLama = role_ke_web($target["role"]);

    if (!in_array($role, ["pembeli", "staff", "manager", "admin"], true)) {
        gagal("Peran tidak dikenal.");
    }
    if ((int) $target["id_pengguna"] === $saya["id"]) {
        gagal("Kamu tidak bisa mengubah peran akun sendiri. Minta " . label_peran("admin") . " lain yang melakukannya.");
    }

    // Akun yang diubah harus di bawah saya, dan peran barunya paling tinggi
    // sejajar dengan peran saya.
    wajib_boleh_kelola($saya, $peranLama, "akun " . $target["nama_lengkap"]);
    wajib_boleh_beri_peran($saya, $role);

    $pdo->prepare("UPDATE pengguna SET nama_lengkap = ?, no_hp = ?, role = ? WHERE id_pengguna = ?")
        ->execute([$nama, $noHp ?: null, $role, $id]);

    $pesan = $peranLama === role_ke_web($role)
        ? "Data akun $nama diperbarui."
        : "Peran $nama diubah dari " . label_peran($peranLama) . " menjadi " . label_peran($role) . ".";

    sukses([], $pesan);
}

/* -------------------------------------------------------- toggle */
if ($action === "toggle") {
    wajib_method("POST");

    $id = angka("id");
    if ($id === $saya["id"]) {
        gagal("Kamu tidak bisa menonaktifkan akun sendiri.");
    }

    $stmt = $pdo->prepare("SELECT nama_lengkap, status_akun, role FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    $stmt->execute([$id]);
    $target = $stmt->fetch();

    if (!$target) {
        gagal("Akun tidak ditemukan.", 404);
    }

    wajib_boleh_kelola($saya, role_ke_web($target["role"]), "akun " . $target["nama_lengkap"]);

    // Admin terakhir yang masih aktif tidak boleh dimatikan, nanti tidak ada
    // yang bisa masuk ke panel admin sama sekali.
    if (role_ke_web($target["role"]) === "admin" && $target["status_akun"] === "aktif") {
        $sisa = (int) $pdo->query(
            "SELECT COUNT(*) FROM pengguna WHERE role = 'admin' AND status_akun = 'aktif'"
        )->fetchColumn();

        if ($sisa <= 1) {
            gagal("Ini satu-satunya akun Admin yang aktif. Angkat admin lain dulu sebelum menonaktifkannya.");
        }
    }

    $aktif = $target["status_akun"] === "aktif" ? "nonaktif" : "aktif";

    // Akun nonaktif langsung dipaksa keluar dengan menghapus tokennya.
    $pdo->prepare("UPDATE pengguna SET status_akun = ?, api_token = NULL WHERE id_pengguna = ?")
        ->execute([$aktif, $id]);

    sukses(
        ["is_active" => $aktif === "aktif"],
        $aktif === "aktif" ? $target["nama_lengkap"] . " diaktifkan kembali." : $target["nama_lengkap"] . " dinonaktifkan."
    );
}

/* ------------------------------------------------ reset password */
if ($action === "reset_password") {
    wajib_method("POST");

    $id       = angka("id");
    $password = (string) input("password", "");

    $stmt = $pdo->prepare("SELECT nama_lengkap, role FROM pengguna WHERE id_pengguna = ? LIMIT 1");
    $stmt->execute([$id]);
    $target = $stmt->fetch();

    if (!$target) {
        gagal("Akun tidak ditemukan.", 404);
    }
    // Wewenang diperiksa lebih dulu, supaya akun yang tidak boleh disentuh
    // tidak membocorkan apa pun lewat pesan validasi.
    if ($id !== $saya["id"]) {
        wajib_boleh_kelola($saya, role_ke_web($target["role"]), "password akun " . $target["nama_lengkap"]);
    }
    if (strlen($password) < 6) {
        gagal("Password minimal 6 karakter.");
    }

    $pdo->prepare("UPDATE pengguna SET password = ?, api_token = NULL WHERE id_pengguna = ?")
        ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);

    sukses([], "Password " . $target["nama_lengkap"] . " berhasil diganti.");
}

gagal("Action tidak dikenal: $action", 404);
