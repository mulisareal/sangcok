/** Format angka jadi rupiah, contoh: 32000 -> "Rp 32.000" */
export const rupiah = (nilai = 0) =>
  `Rp ${Number(nilai || 0).toLocaleString("id-ID")}`;

/** Versi ringkas untuk kartu statistik, contoh: 1250000 -> "Rp 1,25 jt" */
export const rupiahSingkat = (nilai = 0) => {
  const angka = Number(nilai || 0);
  if (angka >= 1_000_000_000) return `Rp ${(angka / 1_000_000_000).toFixed(1).replace(".", ",")} M`;
  if (angka >= 1_000_000) return `Rp ${(angka / 1_000_000).toFixed(1).replace(".", ",")} jt`;
  if (angka >= 1_000) return `Rp ${Math.round(angka / 1_000)} rb`;
  return rupiah(angka);
};

/** Tanggal panjang: 9 September 2026 */
export const tanggal = (nilai) => {
  if (!nilai) return "-";
  const d = new Date(String(nilai).replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return String(nilai);
  return d.toLocaleDateString("id-ID", {
    day: "numeric",
    month: "long",
    year: "numeric",
  });
};

/** Tanggal + jam: 9 Sep 2026, 14:05 */
export const tanggalJam = (nilai) => {
  if (!nilai) return "-";
  const d = new Date(String(nilai).replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return String(nilai);
  return `${d.toLocaleDateString("id-ID", {
    day: "numeric",
    month: "short",
    year: "numeric",
  })}, ${d.toLocaleTimeString("id-ID", { hour: "2-digit", minute: "2-digit" })}`;
};

/** "12 menit lalu", "3 jam lalu", "2 hari lalu" */
export const sejak = (menit = 0) => {
  const m = Number(menit) || 0;
  if (m < 1) return "baru saja";
  if (m < 60) return `${m} menit lalu`;
  if (m < 1440) return `${Math.floor(m / 60)} jam lalu`;
  return `${Math.floor(m / 1440)} hari lalu`;
};

/* Nilainya sama persis dengan ENUM di tabel transaksi dan pembayaran. */
export const LABEL_STATUS = {
  menunggu_pembayaran: "Menunggu Konfirmasi",
  dikonfirmasi: "Dikonfirmasi",
  diproses: "Sedang Dikemas",
  siap_kirim: "Siap Dikirim",
  dikirim: "Dalam Pengiriman",
  selesai: "Selesai",
  dibatalkan: "Dibatalkan",
};

export const LABEL_BAYAR = {
  belum_bayar: "Belum Dibayar",
  menunggu_verifikasi: "Menunggu Verifikasi",
  lunas: "Lunas",
  gagal: "Gagal",
  dikembalikan: "Dikembalikan",
};

export const LABEL_METODE = {
  transfer_bank: "Transfer Bank",
  e_wallet: "E-Wallet",
  qris: "QRIS",
  cod: "Bayar di Tempat",
};

export const URUTAN_STATUS = [
  "menunggu_pembayaran",
  "dikonfirmasi",
  "diproses",
  "siap_kirim",
  "dikirim",
  "selesai",
];

export const inisial = (nama = "") =>
  nama
    .split(" ")
    .filter(Boolean)
    .slice(0, 2)
    .map((kata) => kata[0])
    .join("")
    .toUpperCase() || "U";
