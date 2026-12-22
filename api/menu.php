<?php
/**
 * Endpoint lama. Sekarang tabel `menus` sudah diganti `products`,
 * jadi file ini hanya meneruskan ke products.php agar link lama tetap hidup.
 */

$_GET["action"] = "list";

require __DIR__ . "/products.php";
