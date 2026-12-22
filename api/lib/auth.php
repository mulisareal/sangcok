<?php
/**
 * Autentikasi berbasis token sederhana, memakai tabel `pengguna`.
 * Token dibuat saat login, disimpan di kolom pengguna.api_token,
 * dan dikirim frontend lewat header:  Authorization: Bearer <token>
 *
 * SATU PINTU LOGIN UNTUK SEMUA ORANG.
 * Pembeli (customer) dan pegawai kantor (staff / manager / admin) memakai
 * endpoint, tabel, kolom password, dan mekanisme token yang sama persis.
 * Yang membedakan hanya kolom `role`, yang dipakai untuk menentukan
 * halaman tujuan dan hak akses tiap endpoint.
 */

const TOKEN_MASA_BERLAKU_HARI = 7;

/** Peran pegawai kantor, urut dari paling rendah ke paling tinggi. */
const PERAN_PEGAWAI = ["staff", "manager", "admin"];

/**
 * Tingkat wewenang. Angka lebih besar = wewenang lebih luas.
 *   customer -> pembeli di luar kantor
 *   staff    -> mengerjakan antrian pesanan dan stok
 *   manager  -> mengatur produk, laporan, dan akun staff
 *   admin    -> wewenang penuh, termasuk mengatur akun manager
 */
const TINGKAT_PERAN = [
    "customer" => 0,
    "staff"    => 1,
    "manager"  => 2,
    "admin"    => 3,
];

/**
 * Peran di database memakai istilah Indonesia untuk pembeli,
 * sedangkan peran kantor memakai istilah yang sama di kedua sisi.
 */
function role_ke_web(string $role): string
{
    return match ($role) {
        "pembeli" => "customer",
        default   => $role,
    };
}

function role_ke_db(string $role): string
{
    return $role === "customer" ? "pembeli" : $role;
}

/** Tingkat wewenang sebuah peran (istilah frontend). */
function tingkat_peran(string $role): int
{
    return TINGKAT_PERAN[role_ke_web($role)] ?? 0;
}

/** Nama peran yang enak dibaca manusia, dipakai di pesan error dan UI. */
function label_peran(string $role): string
{
    return match (role_ke_web($role)) {
        "customer" => "Customer",
        "staff"    => "Staff",
        "manager"  => "Manager",
        "admin"    => "Admin",
        default    => ucfirst($role),
    };
}

/** True kalau peran ini bagian dari tim kantor, bukan pembeli. */
function adalah_pegawai(string $role): bool
{
    return in_array(role_ke_web($role), PERAN_PEGAWAI, true);
}

/** Buat token acak dan simpan ke pengguna. */
function buat_token(int $idPengguna): string
{
    $token = bin2hex(random_bytes(32));
    $expired = date("Y-m-d H:i:s", strtotime("+" . TOKEN_MASA_BERLAKU_HARI . " days"));

    $stmt = db()->prepare(
        "UPDATE pengguna SET api_token = ?, token_expired_at = ?, terakhir_login = NOW() WHERE id_pengguna = ?"
    );
    $stmt->execute([$token, $expired, $idPengguna]);

    return $token;
}

/**
 * Cocokkan password dengan berbagai format yang pernah dipakai:
 *   1. bcrypt  (password_hash, format baru)
 *   2. SHA-256 hex 64 karakter (data lama praktikum)
 *   3. teks polos (akun contoh paling lama)
 * Kalau yang cocok format lama, password langsung diubah jadi bcrypt.
 */
function cek_password(string $password, string $tersimpan, int $idPengguna): bool
{
    if (str_starts_with($tersimpan, "$2y$") || str_starts_with($tersimpan, "$2a$")) {
        return password_verify($password, $tersimpan);
    }

    $cocok = (strlen($tersimpan) === 64 && hash_equals(strtolower($tersimpan), hash("sha256", $password)))
        || hash_equals($tersimpan, $password);

    if ($cocok) {
        db()->prepare("UPDATE pengguna SET password = ? WHERE id_pengguna = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $idPengguna]);
    }

    return $cocok;
}

/** Ambil token dari header Authorization atau query ?token= */
function token_dari_request(): ?string
{
    $header = "";

    if (isset($_SERVER["HTTP_AUTHORIZATION"])) {
        $header = $_SERVER["HTTP_AUTHORIZATION"];
    } elseif (isset($_SERVER["REDIRECT_HTTP_AUTHORIZATION"])) {
        $header = $_SERVER["REDIRECT_HTTP_AUTHORIZATION"];
    } elseif (function_exists("apache_request_headers")) {
        $headers = array_change_key_case(apache_request_headers(), CASE_LOWER);
        $header = $headers["authorization"] ?? "";
    }

    if (preg_match("/Bearer\s+(\S+)/i", $header, $m)) {
        return $m[1];
    }

    $fromQuery = $_GET["token"] ?? null;

    return $fromQuery ? (string) $fromQuery : null;
}

/** User yang sedang login, atau null kalau token tidak valid. */
function user_saat_ini(): ?array
{
    static $user = null;
    static $sudahDicek = false;

    if ($sudahDicek) {
        return $user;
    }
    $sudahDicek = true;

    $token = token_dari_request();
    if (!$token) {
        return null;
    }

    $stmt = db()->prepare(
        "SELECT id_pengguna, nama_lengkap, username, email, no_hp, alamat, role, status_akun, token_expired_at
         FROM pengguna WHERE api_token = ? LIMIT 1"
    );
    $stmt->execute([$token]);
    $row = $stmt->fetch();

    if (!$row || $row["status_akun"] !== "aktif") {
        return null;
    }
    if (!empty($row["token_expired_at"]) && strtotime($row["token_expired_at"]) < time()) {
        return null;
    }

    $user = [
        "id"      => (int) $row["id_pengguna"],
        "name"    => $row["nama_lengkap"],
        "username" => $row["username"],
        "email"   => $row["email"],
        "phone"   => $row["no_hp"] ?? "",
        "address" => $row["alamat"] ?? "",
        "role"    => role_ke_web($row["role"]),
    ];

    return $user;
}

/** Wajib login, kalau tidak balas 401. */
function wajib_login(): array
{
    $user = user_saat_ini();
    if (!$user) {
        gagal("Sesi tidak valid. Silakan login ulang.", 401);
    }

    return $user;
}

/** Wajib login dengan salah satu role tertentu (pakai istilah frontend). */
function wajib_role(string ...$roles): array
{
    $user = wajib_login();
    if (!in_array($user["role"], $roles, true)) {
        $daftar = implode(", ", array_map("label_peran", $roles));
        gagal("Akses ditolak. Menu ini hanya untuk: $daftar.", 403);
    }

    return $user;
}

/**
 * Wajib login sebagai pegawai kantor dengan wewenang minimal tertentu.
 * Karena admin > manager > staff, cukup tulis wewenang paling rendah
 * yang boleh masuk, mis. wajib_minimal("manager") otomatis mengizinkan admin.
 */
function wajib_minimal(string $peranMinimal): array
{
    $user = wajib_login();

    if (!adalah_pegawai($user["role"]) || tingkat_peran($user["role"]) < tingkat_peran($peranMinimal)) {
        gagal("Akses ditolak. Menu ini minimal untuk " . label_peran($peranMinimal) . ".", 403);
    }

    return $user;
}

/**
 * Dua aturan wewenang yang dipakai halaman kelola akun.
 *
 * 1. MENGUBAH AKUN ORANG LAIN hanya boleh ke bawah.
 *    Manager tidak bisa menonaktifkan manager lain apalagi admin, dan
 *    tidak ada yang boleh mengubah akunnya sendiri lewat halaman itu.
 *    Pengecualiannya admin: karena tidak ada peran di atasnya, sesama
 *    admin boleh saling mengurus. Kalau tidak, admin yang keliru dibuat
 *    tidak akan pernah bisa dinonaktifkan siapa pun. Yang menjaga sistem
 *    tetap bisa dimasuki adalah aturan "admin aktif terakhir" di
 *    users.php, bukan larangan sesama admin.
 *
 * 2. MEMBERI PERAN boleh sampai setinggi peran sendiri.
 *    Jadi admin boleh mengangkat admin baru dan manager boleh merekrut
 *    manager, tapi manager tidak bisa membuat admin.
 *
 * Gabungan keduanya: manager boleh menaikkan staff menjadi manager,
 * tapi begitu orang itu sudah jadi manager, manager lain tidak bisa
 * lagi mengutak-atik akunnya. Hanya admin yang bisa.
 */
function boleh_kelola_akun(array $saya, string $peranTarget): bool
{
    // Admin adalah peran tertinggi, jadi boleh mengurus sesama admin juga.
    if ($saya["role"] === "admin") {
        return true;
    }

    return tingkat_peran($saya["role"]) > tingkat_peran($peranTarget);
}

function boleh_beri_peran(array $saya, string $peranBaru): bool
{
    return tingkat_peran($saya["role"]) >= tingkat_peran($peranBaru);
}

/** Versi boleh_kelola_akun yang langsung membalas 403 kalau tidak boleh. */
function wajib_boleh_kelola(array $saya, string $peranTarget, string $namaTarget = "akun ini"): void
{
    if (!boleh_kelola_akun($saya, $peranTarget)) {
        gagal(
            "Sebagai " . label_peran($saya["role"]) . " kamu tidak berwenang mengubah "
                . $namaTarget . " yang berperan " . label_peran($peranTarget) . ".",
            403
        );
    }
}

/** Versi boleh_beri_peran yang langsung membalas 403 kalau tidak boleh. */
function wajib_boleh_beri_peran(array $saya, string $peranBaru): void
{
    if (!boleh_beri_peran($saya, $peranBaru)) {
        gagal(
            "Sebagai " . label_peran($saya["role"]) . " kamu tidak bisa memberikan peran "
                . label_peran($peranBaru) . " yang wewenangnya di atas kamu.",
            403
        );
    }
}

/** Bentuk data user yang dikirim ke frontend. */
function bentuk_user(array $row, ?string $token = null): array
{
    $data = [
        "id"       => (int) ($row["id_pengguna"] ?? $row["id"]),
        "name"     => $row["nama_lengkap"] ?? $row["name"],
        "username" => $row["username"] ?? "",
        "email"    => $row["email"],
        "phone"    => $row["no_hp"] ?? $row["phone"] ?? "",
        "address"  => $row["alamat"] ?? $row["address"] ?? "",
        "role"     => role_ke_web($row["role"] ?? "pembeli"),
    ];

    if ($token !== null) {
        $data["token"] = $token;
    }

    return $data;
}

/** Buat username unik dari email, dipakai saat registrasi customer baru. */
function username_unik(PDO $pdo, string $email): string
{
    $dasar = preg_replace("/[^a-z0-9]/", "", strtolower(strstr($email, "@", true) ?: $email));
    $dasar = substr($dasar ?: "pengguna", 0, 40);
    $kandidat = $dasar;
    $urutan = 1;

    $cek = $pdo->prepare("SELECT 1 FROM pengguna WHERE username = ? LIMIT 1");

    while (true) {
        $cek->execute([$kandidat]);
        if (!$cek->fetchColumn()) {
            return $kandidat;
        }
        $kandidat = $dasar . (++$urutan);
    }
}
