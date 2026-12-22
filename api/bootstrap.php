<?php
/**
 * Titik masuk bersama semua endpoint API.
 * Cukup panggil: require __DIR__ . "/bootstrap.php";
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set("display_errors", "0");   // error tampil sebagai JSON, bukan HTML

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/lib/response.php";
require_once __DIR__ . "/lib/auth.php";
require_once __DIR__ . "/lib/order_flow.php";
require_once __DIR__ . "/lib/knowledge.php";
require_once __DIR__ . "/lib/mis.php";
require_once __DIR__ . "/lib/dss.php";
require_once __DIR__ . "/lib/es.php";
require_once __DIR__ . "/lib/eis.php";

kirim_cors();

set_exception_handler(function (Throwable $e) {
    gagal("Terjadi kesalahan server: " . $e->getMessage(), 500);
});
