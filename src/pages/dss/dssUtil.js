/**
 * Perkakas bersama untuk tab-tab DSS.
 *
 * Hook pengambil data dan beberapa pemformat angka dipakai ulang dari
 * MIS, karena perilakunya persis sama: panggil satu endpoint, ulangi
 * kalau parameternya berubah, dan jangan pernah menampilkan hasil
 * permintaan lama sebagai hasil permintaan baru.
 */

export { useMis as useDss, angka, persen, formatNilai } from "../mis/misUtil";

/** -1.2 -> "-1,2" ; 24.17 -> "24,17". Koma karena pembacanya orang Indonesia. */
export const desimal = (nilai, digit = 2) =>
  nilai === null || nilai === undefined
    ? "-"
    : Number(nilai).toFixed(digit).replace(".", ",").replace(/,?0+$/, (s) => (s.includes(",") ? "" : s));

/** +12,5% / -8% / 0%. Tanda plus ditulis supaya arahnya kelihatan. */
export const persenBertanda = (nilai, digit = 1) => {
  if (nilai === null || nilai === undefined) return "-";
  const n = Number(nilai);
  const teks = n.toFixed(digit).replace(".", ",").replace(/,0+$/, "");
  return `${n > 0 ? "+" : ""}${teks}%`;
};

/** Rupiah bertanda, dipakai pada kolom selisih laba. */
export const rupiahBertanda = (nilai) => {
  const n = Number(nilai || 0);
  const teks = Math.abs(n).toLocaleString("id-ID");
  return `${n > 0 ? "+" : n < 0 ? "-" : ""}Rp${teks}`;
};

/* ----------------------------------------------------- istilah DSS */

export const LABEL_TINGKAT = {
  kritis: "Pesan sekarang",
  segera: "Siapkan pesanan",
  aman: "Stok cukup",
  tidak_bergerak: "Tidak bergerak",
};

export const IKON_TINGKAT = {
  kritis: "🔴",
  segera: "🟠",
  aman: "🟢",
  tidak_bergerak: "⚪",
};

export const LABEL_GOLONGAN = {
  andalan: "Andalan",
  pendukung: "Pendukung",
  tinjau: "Perlu ditinjau",
  terbaik: "Pegawai terbaik",
  baik: "Baik",
  dibina: "Perlu pembinaan",
};

export const WARNA_GOLONGAN = {
  andalan: "badge-aktif",
  pendukung: "badge-internal",
  tinjau: "badge-menipis",
  terbaik: "badge-aktif",
  baik: "badge-internal",
  dibina: "badge-menipis",
};

export const IKON_TINDAKAN = {
  kritis: "🚨",
  perhatian: "⚠️",
  info: "💡",
};

/**
 * Ukuran ketepatan peramalan, dijelaskan dalam bahasa sehari-hari.
 * Dipakai sebagai tooltip di tabel perbandingan metode.
 */
export const ARTI_UKURAN = {
  mae: "Rata-rata meleset berapa unit per hari. Makin kecil makin tepat.",
  mape: "Rata-rata meleset berapa persen. Enak dipakai membandingkan antar produk.",
  rmse: "Mirip MAE, tapi kesalahan besar dihukum lebih berat.",
};

/** Hitung titik untuk garis grafik dari deret angka. */
export const titikGaris = (nilai, lebar, tinggi, maks, mulaiX = 0, lebarPerTitik = null) => {
  if (!nilai.length) return "";

  const jarak = lebarPerTitik ?? (nilai.length > 1 ? lebar / (nilai.length - 1) : 0);

  return nilai
    .map((v, i) => {
      const x = mulaiX + i * jarak;
      const y = tinggi - (maks > 0 ? (v / maks) * tinggi : 0);
      return `${x.toFixed(1)},${y.toFixed(1)}`;
    })
    .join(" ");
};
