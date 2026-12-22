<?php
/**
 * Helper standar untuk semua endpoint: CORS, baca body, kirim JSON.
 */

function kirim_cors(): void
{
    header("Access-Control-Allow-Origin: *");
    header("Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Content-Type: application/json; charset=utf-8");

    if (($_SERVER["REQUEST_METHOD"] ?? "") === "OPTIONS") {
        http_response_code(204);
        exit;
    }
}

/** Kirim JSON sukses lalu hentikan skrip. */
function sukses(array $data = [], string $pesan = "OK", int $code = 200): void
{
    http_response_code($code);
    echo json_encode(array_merge(["status" => "success", "message" => $pesan], $data));
    exit;
}

/** Kirim JSON error lalu hentikan skrip. */
function gagal(string $pesan, int $code = 400, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(array_merge(["status" => "error", "message" => $pesan], $extra));
    exit;
}

/** Ambil body JSON sebagai array. */
function body(): array
{
    $raw = file_get_contents("php://input");
    $parsed = json_decode($raw ?: "[]", true);

    return is_array($parsed) ? $parsed : [];
}

/** Ambil nilai dari body / query string dengan default. */
function input(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = array_merge($_GET, body());
    }

    return $cache[$key] ?? $default;
}

function teks(string $key, string $default = ""): string
{
    return trim((string) input($key, $default));
}

function angka(string $key, int $default = 0): int
{
    return (int) input($key, $default);
}

/** Pastikan method HTTP sesuai, kalau tidak balas 405. */
function wajib_method(string ...$methods): void
{
    if (!in_array($_SERVER["REQUEST_METHOD"] ?? "", $methods, true)) {
        gagal("Method tidak diizinkan untuk endpoint ini.", 405);
    }
}

/** Format angka rupiah untuk kebutuhan pesan. */
function rupiah(int $nilai): string
{
    return "Rp " . number_format($nilai, 0, ",", ".");
}
