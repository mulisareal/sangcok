<?php
/**
 * File lama dipertahankan supaya kode/skrip yang masih memanggil
 * "koneksi.php" tetap jalan. Isinya sekarang cuma memuat bootstrap baru.
 *
 * $conn = koneksi PDO (pengganti mysqli).
 */

require_once __DIR__ . "/bootstrap.php";

$conn = db();
