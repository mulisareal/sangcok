<?php
/**
 * Konfigurasi koneksi database (PDO).
 * Ubah nilai di bawah kalau username / password MySQL kamu berbeda.
 */

const DB_HOST = "localhost";
const DB_NAME = "sangcok";
const DB_USER = "root";
const DB_PASS = "";
const DB_PORT = 3306;

/**
 * Mengembalikan satu instance PDO (singleton sederhana).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf("mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4", DB_HOST, DB_PORT, DB_NAME);

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        header("Content-Type: application/json");
        echo json_encode([
            "status"  => "error",
            "message" => "Koneksi database gagal. Pastikan MySQL menyala dan database `" . DB_NAME . "` sudah dibuat.",
            "detail"  => $e->getMessage(),
        ]);
        exit;
    }

    return $pdo;
}
