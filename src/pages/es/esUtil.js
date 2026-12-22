/**
 * Perkakas bersama untuk tab-tab Sistem Pakar.
 *
 * Hook pengambil data dipakai ulang dari MIS, sama seperti DSS, karena
 * perilakunya persis sama: panggil endpoint, ulangi kalau parameternya
 * berubah, dan jangan tampilkan hasil permintaan lama.
 */

export { useMis as useEs, angka } from "../mis/misUtil";

/* --------------------------------------------------- lapisan sistem */

/**
 * Lima sistem asal fakta, ditambah TANYA untuk gejala yang hanya bisa
 * dijawab manusia. Urutannya dari bawah ke atas piramida sistem
 * informasi, sama dengan ES_LAPISAN di api/lib/es.php.
 */
export const LAPISAN = [
  {
    kode: "TPS",
    label: "Transaksi",
    nama: "Transaction Processing System",
    ikon: "🧾",
    arti: "Catatan pesanan, stok, dan pembayaran.",
  },
  {
    kode: "OAS",
    label: "Kerja Kantor",
    nama: "Office Automation System",
    ikon: "🗂️",
    arti: "Jejak aktivitas akun dan pembagian kerja tim.",
  },
  {
    kode: "KMS",
    label: "Pengetahuan",
    nama: "Knowledge Management System",
    ikon: "📚",
    arti: "Keadaan panduan kerja yang dirawat tim.",
  },
  {
    kode: "MIS",
    label: "Informasi",
    nama: "Management Information System",
    ikon: "🎯",
    arti: "Ringkasan dan perbandingan antar periode.",
  },
  {
    kode: "DSS",
    label: "Model",
    nama: "Decision Support System",
    ikon: "🧭",
    arti: "Hasil peramalan, EOQ, SAW, dan titik impas.",
  },
  {
    kode: "TANYA",
    label: "Ditanyakan",
    nama: "Jawaban pengguna",
    ikon: "💬",
    arti: "Dijawab sendiri oleh pengguna saat konsultasi.",
  },
];

export const infoLapisan = (kode) =>
  LAPISAN.find((l) => l.kode === kode) ?? { kode, label: kode, ikon: "•", nama: kode };

/** Hitung gejala per lapisan dari daftar fakta untuk PetaIntegrasi. */
export const hitungPerLapisan = (fakta = []) =>
  fakta.reduce((acc, f) => {
    const h = acc[f.lapisan] ?? { terdeteksi: 0, diperiksa: 0 };
    h.diperiksa += 1;
    if (f.ada) h.terdeteksi += 1;
    acc[f.lapisan] = h;
    return acc;
  }, {});

/* ------------------------------------------------- tingkat kegawatan */

export const LABEL_TINGKAT = {
  kritis: "Kritis",
  perhatian: "Perlu perhatian",
  info: "Informasi",
};

export const IKON_TINGKAT = {
  kritis: "🚨",
  perhatian: "⚠️",
  info: "💡",
};

/* ------------------------------------------------ faktor kepastian */

/** 0.734 -> "73%". CF dibaca orang awam sebagai persen keyakinan. */
export const persenCf = (cf) => `${Math.round(Math.abs(Number(cf) || 0) * 100)}%`;

/** 0.734 -> "0,73". Dipakai di tabel penalaran yang memperlihatkan rumus. */
export const desimalCf = (cf) =>
  cf === null || cf === undefined ? "-" : Number(cf).toFixed(2).replace(".", ",");

/** Warna meter mengikuti tingkat keyakinan dari es_tingkat_keyakinan(). */
export const nadaCf = (cf) => {
  if (cf >= 0.8) return "red";
  if (cf >= 0.6) return "amber";
  if (cf >= 0.4) return "blue";
  return "muted";
};

/**
 * Pilihan jawaban konsultasi terpandu.
 *
 * Pengguna jarang bisa menjawab "ya" atau "tidak" dengan pasti, jadi
 * tiap pilihan membawa nilai keyakinan sendiri yang dikirim sebagai cf.
 */
export const PILIHAN_JAWABAN = [
  { cf: 1, label: "Pasti ya", ikon: "✅" },
  { cf: 0.8, label: "Hampir pasti", ikon: "👍" },
  { cf: 0.6, label: "Kemungkinan besar", ikon: "🙂" },
  { cf: 0.4, label: "Mungkin", ikon: "🤔" },
  { cf: 0.2, label: "Kurang tahu", ikon: "🤷" },
  { cf: 0, label: "Tidak", ikon: "❌" },
];

/* ---------------------------------------------------- tautan panel */

/**
 * Basis pengetahuan menulis tautan panel untuk manager, mis.
 * "/manager/dss?tab=pengadaan". Tautan itu disesuaikan dengan peran
 * yang sedang membuka, supaya admin tetap di panel admin dan staff tidak
 * disodori halaman yang akan menolaknya.
 */
const PADANAN_ADMIN = { "/manager/tim": "/admin/akun" };

export const tautanUntukPeran = (tautan, peran) => {
  if (!tautan) return null;

  if (peran === "admin") {
    if (PADANAN_ADMIN[tautan]) return PADANAN_ADMIN[tautan];
    return tautan.replace(/^\/(manager|staff)(?=\/|$)/, "/admin");
  }

  if (peran === "manager") {
    if (tautan.startsWith("/admin")) return null;
    return tautan.replace(/^\/staff(?=\/|$)/, "/manager");
  }

  // Staff hanya punya halaman di bawah /staff.
  return tautan.startsWith("/staff") ? tautan : null;
};

/** Saran dari server bisa berupa teks berbaris atau array. */
export const pecahSaran = (saran) => {
  if (!saran) return [];
  if (Array.isArray(saran)) return saran;
  return String(saran)
    .split(/\n+/)
    .map((s) => s.replace(/^\s*(?:[-•*]|\d+[.)])\s*/, "").trim())
    .filter(Boolean);
};

export const waktuPendek = (nilai) =>
  nilai
    ? new Date(nilai.replace(" ", "T")).toLocaleString("id-ID", {
        day: "numeric",
        month: "short",
        hour: "2-digit",
        minute: "2-digit",
      })
    : "-";
