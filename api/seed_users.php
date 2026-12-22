<?php
/**
 * PEMBUAT AKUN KANTOR (ADMIN / MANAGER / STAFF)  -  buka di browser:
 *   http://localhost/sangcok/api/seed_users.php
 *
 * Skrip ini hanya MENAMBAH akun kantor kalau belum ada.
 * Akun pembeli dan data transaksi yang sudah ada tidak diubah sama sekali.
 *
 * Semua akun ini masuk lewat halaman login yang sama dengan pembeli
 * (POST auth.php), karena memang satu tabel `pengguna` yang sama.
 *
 * Password baru di-hash pakai password_hash() sehingga tidak bisa ditulis
 * langsung di file .sql. Karena itu pembuatan akun dipisah ke sini.
 */

declare(strict_types=1);

require_once __DIR__ . "/config/database.php";

$pdo = db();
$pesan = [];

/* -------------------------------------- pastikan kolom sudah ditambah */
$kolom = $pdo->query("SHOW COLUMNS FROM pengguna LIKE 'api_token'")->fetch();

if (!$kolom) {
    http_response_code(500);
    echo "<h2>Jalankan dulu api/database.sql</h2>";
    echo "<p>Kolom <code>api_token</code> belum ada di tabel <code>pengguna</code>. ";
    echo "Import file <code>api/database.sql</code> lewat phpMyAdmin, lalu buka halaman ini lagi.</p>";
    exit;
}

/* --------------------------- akun kantor: admin, manager, staff */
$akun = [
    ["Budi Santoso",   "budi_admin",   "admin@sangcok.id",   "admin123",   "admin",   "081200000000"],
    ["Rina Wijaya",    "rina_manager", "manager@sangcok.id", "manager123", "manager", "081200000001"],
    ["Doni Prasetyo",  "doni_staff",   "staff@sangcok.id",   "staff123",   "staff",   "081200000002"],
    ["Sinta Maharani", "sinta_staff",  "staff2@sangcok.id",  "staff123",   "staff",   "081200000003"],
];

foreach ($akun as [$nama, $username, $email, $password, $role, $noHp]) {
    $cek = $pdo->prepare("SELECT id_pengguna FROM pengguna WHERE email = ? LIMIT 1");
    $cek->execute([$email]);
    $id = $cek->fetchColumn();

    $hash = password_hash($password, PASSWORD_DEFAULT);

    if ($id) {
        $pdo->prepare(
            "UPDATE pengguna SET nama_lengkap = ?, password = ?, role = ?, no_hp = ?, status_akun = 'aktif'
             WHERE id_pengguna = ?"
        )->execute([$nama, $hash, $role, $noHp, $id]);
        $pesan[] = "Akun <b>$email</b> sudah ada, peran disetel <b>$role</b> dan password direset ke <code>$password</code>.";
    } else {
        $pdo->prepare(
            "INSERT INTO pengguna (nama_lengkap, username, email, password, no_hp, alamat, role)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([$nama, $username, $email, $hash, $noHp, "Jl. Merdeka No. 10, Yogyakarta", $role]);
        $pesan[] = "Akun <b>$email</b> dibuat sebagai <b>$role</b>.";
    }
}

/* --------------------------- pastikan selalu ada admin yang aktif */
// Peran admin sekarang adalah tingkat tertinggi, bukan alias manager lagi.
$jumlahAdmin = (int) $pdo->query(
    "SELECT COUNT(*) FROM pengguna WHERE role = 'admin' AND status_akun = 'aktif'"
)->fetchColumn();

if ($jumlahAdmin === 0) {
    // Tidak seharusnya terjadi karena daftar di atas sudah memuat admin,
    // tapi kalau akunnya sempat dinonaktifkan manual, aktifkan lagi.
    $pdo->exec("UPDATE pengguna SET status_akun = 'aktif' WHERE role = 'admin'");
    $pesan[] = "Tidak ada admin aktif, akun admin diaktifkan kembali.";
}

$pesan[] = "Urutan wewenang: <b>Admin</b> &gt; <b>Manager</b> &gt; <b>Staff</b>. "
    . "Pembeli (customer) memakai halaman login yang sama.";

/* --------------------- opsional: samakan password semua akun pembeli */
if (isset($_GET["reset_pembeli"])) {
    $baru = password_hash("pembeli123", PASSWORD_DEFAULT);
    $jml = $pdo->prepare("UPDATE pengguna SET password = ? WHERE role = 'pembeli'");
    $jml->execute([$baru]);
    $pesan[] = "Password <b>" . $jml->rowCount() . " akun pembeli</b> disamakan menjadi <code>pembeli123</code>.";
}

/* --------------------------------------- daftar akun untuk ditampilkan */
$daftar = $pdo->query(
    "SELECT nama_lengkap, email, role, status_akun FROM pengguna
     ORDER BY FIELD(role,'admin','manager','staff','pembeli'), nama_lengkap"
)->fetchAll();

$tebakPassword = [
    "admin@sangcok.id"   => "admin123",
    "manager@sangcok.id" => "manager123",
    "staff@sangcok.id"   => "staff123",
    "staff2@sangcok.id"  => "staff123",
    "nadia@gmail.com"    => "nadia123",
    "rian@gmail.com"     => "rian123",
    "melati@yahoo.com"   => "melati123",
    "fajar@gmail.com"    => "fajar123",
    "anisa@gmail.com"    => "anisa123",
];

?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Akun Sangcok</title>
  <style>
    body { font-family: system-ui, "Segoe UI", sans-serif; background: #fdf7f3; margin: 0; padding: 40px 20px; color: #241a14; }
    .box { max-width: 780px; margin: auto; background: #fff; border-radius: 18px; padding: 32px; box-shadow: 0 18px 40px rgba(214,86,32,.12); }
    h1 { margin: 0 0 6px; font-size: 24px; }
    p.sub { margin: 0 0 24px; color: #8b7566; }
    li { margin-bottom: 6px; }
    table { width: 100%; border-collapse: collapse; margin-top: 18px; font-size: 14px; }
    th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #f0e2d8; }
    th { background: #fff1e8; }
    code { background: #fff1e8; padding: 2px 6px; border-radius: 6px; }
    .tag { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .admin { background: #fee2e2; color: #b91c1c; }
    .manager { background: #ede9fe; color: #5b21b6; }
    .staff { background: #dbeafe; color: #1d4ed8; }
    .pembeli { background: #dcfce7; color: #15803d; }
    a.btn { display: inline-block; margin: 20px 8px 0 0; background: #f2622a; color: #fff; padding: 10px 20px; border-radius: 10px; text-decoration: none; }
    a.btn.abu { background: #fff1e8; color: #b3400f; }
  </style>
</head>
<body>
  <div class="box">
    <h1>Akun Sangcok siap dipakai</h1>
    <p class="sub">
      Satu halaman login untuk semua: pembeli maupun orang kantor
      (admin, manager, staff). Data produk, transaksi, dan akun pembeli tidak diubah.
    </p>

    <ul>
      <?php foreach ($pesan as $p) : ?>
        <li><?= $p ?></li>
      <?php endforeach; ?>
    </ul>

    <table>
      <tr><th>Nama</th><th>Email</th><th>Peran</th><th>Password</th></tr>
      <?php foreach ($daftar as $d) : ?>
        <tr>
          <td><?= htmlspecialchars($d["nama_lengkap"]) ?></td>
          <td><code><?= htmlspecialchars($d["email"]) ?></code></td>
          <td><span class="tag <?= $d["role"] ?>"><?= $d["role"] ?></span></td>
          <td>
            <?php if (isset($tebakPassword[$d["email"]])) : ?>
              <code><?= $tebakPassword[$d["email"]] ?></code>
            <?php else : ?>
              <span style="color:#8b7566">password sendiri</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>

    <p class="sub" style="margin-top:20px">
      Password akun pembeli lama masih format lama (SHA-256). Sistem tetap menerimanya
      dan otomatis mengubahnya ke bcrypt saat login pertama.
    </p>

    <a class="btn" href="http://localhost:5173">Buka website</a>
    <a class="btn abu" href="?reset_pembeli=1">Samakan password pembeli jadi pembeli123</a>
  </div>
</body>
</html>
