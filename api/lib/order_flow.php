<?php
/**
 * Aturan alur status transaksi.
 * Nilai status persis sama dengan ENUM di kolom transaksi.status_transaksi,
 * jadi tidak ada penerjemahan yang bisa salah.
 */

const ALUR_STATUS = [
    "menunggu_pembayaran" => ["dikonfirmasi", "dibatalkan"],
    "dikonfirmasi"        => ["diproses", "dibatalkan"],
    "diproses"            => ["siap_kirim"],
    "siap_kirim"          => ["dikirim"],
    "dikirim"             => ["selesai"],
    "selesai"             => [],
    "dibatalkan"          => [],
];

const LABEL_STATUS = [
    "menunggu_pembayaran" => "Menunggu Konfirmasi",
    "dikonfirmasi"        => "Dikonfirmasi",
    "diproses"            => "Sedang Dikemas",
    "siap_kirim"          => "Siap Dikirim",
    "dikirim"             => "Dalam Pengiriman",
    "selesai"             => "Selesai",
    "dibatalkan"          => "Dibatalkan",
];

/** Aksi yang perlu dilakukan staff pada tiap status. */
const AKSI_STAFF = [
    "menunggu_pembayaran" => ["status" => "dikonfirmasi", "label" => "Konfirmasi pesanan"],
    "dikonfirmasi"        => ["status" => "diproses",     "label" => "Mulai kemas"],
    "diproses"            => ["status" => "siap_kirim",   "label" => "Tandai siap kirim"],
    "siap_kirim"          => ["status" => "dikirim",      "label" => "Serahkan ke kurir"],
    "dikirim"             => ["status" => "selesai",      "label" => "Selesaikan pesanan"],
];

/** Penjelasan untuk customer di tiap status. */
const AKSI_CUSTOMER = [
    "menunggu_pembayaran" => "Selesaikan pembayaran, lalu tunggu konfirmasi staff.",
    "dikonfirmasi"        => "Pesanan diterima dan masuk antrian pengemasan.",
    "diproses"            => "Pesanan sedang dikemas oleh staff.",
    "siap_kirim"          => "Paket sudah siap, menunggu kurir menjemput.",
    "dikirim"             => "Paket sedang dalam perjalanan ke alamat kamu.",
    "selesai"             => "Pesanan selesai. Terima kasih sudah membeli.",
    "dibatalkan"          => "Pesanan dibatalkan.",
];

const STATUS_AKTIF = ["menunggu_pembayaran", "dikonfirmasi", "diproses", "siap_kirim", "dikirim"];

const METODE_BAYAR = ["transfer_bank", "e_wallet", "qris", "cod"];

function status_valid(string $status): bool
{
    return array_key_exists($status, ALUR_STATUS);
}

function boleh_pindah_status(string $dari, string $ke): bool
{
    return in_array($ke, ALUR_STATUS[$dari] ?? [], true);
}

function label_status(string $status): string
{
    return LABEL_STATUS[$status] ?? $status;
}

function aksi_berikutnya_staff(string $status): ?array
{
    return AKSI_STAFF[$status] ?? null;
}

function aksi_customer(string $status): string
{
    return AKSI_CUSTOMER[$status] ?? "";
}

/** Catat perubahan status ke tabel log_status_transaksi. */
function catat_log_status(PDO $pdo, int $idTransaksi, string $status, ?string $catatan, ?int $idPengguna): void
{
    $pdo->prepare(
        "INSERT INTO log_status_transaksi (id_transaksi, status, catatan, diubah_oleh) VALUES (?, ?, ?, ?)"
    )->execute([$idTransaksi, $status, $catatan, $idPengguna]);
}

/** Catat pergerakan stok ke tabel mutasi_stok. */
function catat_stok(
    PDO $pdo,
    int $idProduk,
    string $tipe,
    int $jumlah,
    int $stokAkhir,
    ?int $idTransaksi,
    ?string $catatan,
    ?int $idPengguna
): void {
    $pdo->prepare(
        "INSERT INTO mutasi_stok (id_produk, tipe, jumlah, stok_akhir, id_transaksi, catatan, dibuat_oleh)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    )->execute([$idProduk, $tipe, $jumlah, $stokAkhir, $idTransaksi, $catatan, $idPengguna]);
}
