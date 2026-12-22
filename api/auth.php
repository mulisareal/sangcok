<?php
/**
 * ENDPOINT: /api/auth.php   (tabel `pengguna`)
 *
 * SATU PINTU LOGIN. Pembeli dan pegawai kantor (staff / manager / admin)
 * memakai endpoint, tabel, dan mekanisme token yang sama. Yang berbeda
 * hanya kolom `role` pada balasan, yang dipakai frontend untuk memilih
 * halaman tujuan setelah login.
 *
 *   POST { mode: "register" }  -> daftar akun pembeli baru
 *   POST { mode: "login" }     -> login semua peran, balasannya berisi token
 *   POST { mode: "logout" }    -> hapus token
 *   POST { mode: "profil" }    -> ubah nama / no HP / alamat
 *   GET  ?action=me            -> data user dari token
 */

require __DIR__ . "/bootstrap.php";

$pdo = db();
$mode = strtolower(teks("mode", teks("action", "login")));

/* ---------------------------------------------------------------- me */
if ($mode === "me") {
    $user = wajib_login();
    sukses(["user" => $user], "Sesi aktif");
}

/* ------------------------------------------------------------ logout */
if ($mode === "logout") {
    $user = user_saat_ini();
    if ($user) {
        $pdo->prepare("UPDATE pengguna SET api_token = NULL, token_expired_at = NULL WHERE id_pengguna = ?")
            ->execute([$user["id"]]);
    }
    sukses([], "Berhasil keluar");
}

/* ------------------------------------------------------- ubah profil */
if ($mode === "profil") {
    wajib_method("POST");
    $user = wajib_login();

    $nama    = teks("name", $user["name"]);
    $noHp    = teks("phone", (string) $user["phone"]);
    $alamat  = teks("address", (string) $user["address"]);

    if ($nama === "") {
        gagal("Nama tidak boleh kosong.");
    }

    $pdo->prepare("UPDATE pengguna SET nama_lengkap = ?, no_hp = ?, alamat = ? WHERE id_pengguna = ?")
        ->execute([$nama, $noHp ?: null, $alamat ?: null, $user["id"]]);

    sukses([
        "user" => array_merge($user, ["name" => $nama, "phone" => $noHp, "address" => $alamat]),
    ], "Profil diperbarui");
}

/* ---------------------------------------------------------- register */
if ($mode === "register") {
    wajib_method("POST");

    $nama     = teks("name");
    $email    = strtolower(teks("email"));
    $password = (string) input("password", "");
    $noHp     = teks("phone");
    $alamat   = teks("address");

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
        gagal("Email sudah terdaftar. Silakan login.", 409);
    }

    $username = username_unik($pdo, $email);

    $pdo->prepare(
        "INSERT INTO pengguna (nama_lengkap, username, email, password, no_hp, alamat, role)
         VALUES (?, ?, ?, ?, ?, ?, 'pembeli')"
    )->execute([
        $nama, $username, $email, password_hash($password, PASSWORD_DEFAULT),
        $noHp ?: null, $alamat ?: null,
    ]);

    $id = (int) $pdo->lastInsertId();
    $token = buat_token($id);

    sukses([
        "user" => [
            "id" => $id, "name" => $nama, "username" => $username, "email" => $email,
            "phone" => $noHp, "address" => $alamat, "role" => "customer", "token" => $token,
        ],
    ], "Registrasi berhasil, selamat datang di Sangcok!", 201);
}

/* ------------------------------------------------------------- login */
wajib_method("POST");

$email    = strtolower(teks("email"));
$password = (string) input("password", "");

if ($email === "" || $password === "") {
    gagal("Email dan password wajib diisi.");
}

// Boleh login pakai email atau username.
$stmt = $pdo->prepare(
    "SELECT id_pengguna, nama_lengkap, username, email, password, no_hp, alamat, role, status_akun
     FROM pengguna WHERE email = ? OR username = ? LIMIT 1"
);
$stmt->execute([$email, $email]);
$row = $stmt->fetch();

if (!$row || !cek_password($password, $row["password"], (int) $row["id_pengguna"])) {
    gagal("Email atau password salah.", 401);
}
if ($row["status_akun"] !== "aktif") {
    gagal("Akun kamu dinonaktifkan. Hubungi manager.", 403);
}

$token = buat_token((int) $row["id_pengguna"]);

sukses([
    "user" => bentuk_user($row, $token),
], "Login berhasil sebagai " . label_peran($row["role"]) . ".");
