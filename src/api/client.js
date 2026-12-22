/**
 * Satu pintu untuk semua panggilan ke API PHP.
 * Token login otomatis ditempel di header Authorization.
 */

export const API_BASE =
  import.meta.env.VITE_API_BASE ?? "http://localhost/sangcok/api";

const TOKEN_KEY = "sangcok_token";

export const getToken = () => {
  try {
    return localStorage.getItem(TOKEN_KEY) || "";
  } catch {
    return "";
  }
};

export const setToken = (token) => {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
  } catch {
    /* localStorage bisa diblokir browser, abaikan saja */
  }
};

const buildUrl = (path, params = {}) => {
  const url = new URL(`${API_BASE}/${path}`.replace(/([^:]\/)\/+/g, "$1"));
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== "") {
      url.searchParams.set(key, value);
    }
  });
  return url.toString();
};

const request = async (path, { method = "GET", params, body } = {}) => {
  const token = getToken();

  const response = await fetch(buildUrl(path, params), {
    method,
    headers: {
      "Content-Type": "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    ...(body ? { body: JSON.stringify(body) } : {}),
  });

  let result;
  try {
    result = await response.json();
  } catch {
    throw new Error(
      "Server tidak mengembalikan JSON. Pastikan Apache & MySQL di XAMPP menyala.",
    );
  }

  if (!response.ok || result.status !== "success") {
    const error = new Error(result.message || "Permintaan gagal diproses.");
    error.status = response.status;
    throw error;
  }

  return result;
};

export const api = {
  get: (path, params) => request(path, { params }),
  post: (path, body, params) => request(path, { method: "POST", body, params }),
};

/* ------------------------------------------------- endpoint helper */
export const authApi = {
  login: (email, password) => api.post("auth.php", { mode: "login", email, password }),
  register: (payload) => api.post("auth.php", { mode: "register", ...payload }),
  me: () => api.get("auth.php", { action: "me" }),
  logout: () => api.post("auth.php", { mode: "logout" }),
  updateProfile: (payload) => api.post("auth.php", { mode: "profil", ...payload }),
};

export const productApi = {
  list: (params) => api.get("products.php", { action: "list", ...params }),
  kelola: (params) => api.get("products.php", { action: "kelola", ...params }),
  detail: (id) => api.get("products.php", { action: "detail", id }),
  create: (payload) => api.post("products.php", payload, { action: "create" }),
  update: (payload) => api.post("products.php", payload, { action: "update" }),
  toggle: (id) => api.post("products.php", { id }, { action: "toggle" }),
  remove: (id) => api.post("products.php", { id }, { action: "delete" }),
  stock: (payload) => api.post("products.php", payload, { action: "stock" }),
};

export const categoryApi = {
  list: () => api.get("categories.php"),
  create: (payload) => api.post("categories.php", payload, { action: "create" }),
};

export const orderApi = {
  create: (payload) => api.post("orders.php", payload, { action: "create" }),
  list: (params) => api.get("orders.php", { action: "list", ...params }),
  detail: (id) => api.get("orders.php", { action: "detail", id }),
  setStatus: (id, status, note) =>
    api.post("orders.php", { id, status, note }, { action: "status" }),
  bayar: (id, reference_code) =>
    api.post("orders.php", { id, reference_code }, { action: "bayar" }),
  konfirmasi: (id) => api.post("orders.php", { id }, { action: "konfirmasi" }),
  cancel: (id, reason) => api.post("orders.php", { id, reason }, { action: "cancel" }),
};

export const dashboardApi = {
  // `panel` dipakai saat manager/admin membuka halaman milik peran di
  // bawahnya, supaya bentuk datanya sesuai halaman yang sedang dibuka.
  load: (panel) => api.get("dashboard.php", panel ? { panel } : undefined),
};

export const userApi = {
  list: (role) => api.get("users.php", { action: "list", role }),
  create: (payload) => api.post("users.php", payload, { action: "create" }),
  update: (payload) => api.post("users.php", payload, { action: "update" }),
  toggle: (id) => api.post("users.php", { id }, { action: "toggle" }),
  resetPassword: (id, password) =>
    api.post("users.php", { id, password }, { action: "reset_password" }),
};

export const reportApi = {
  load: (from, to) => api.get("reports.php", { from, to }),
};

/**
 * Pusat pengetahuan. Dua bagian pertama boleh dipanggil tanpa login
 * karena memang untuk dibaca customer. Sisanya butuh peran staff ke atas,
 * dan keputusan tayang dikunci untuk admin di sisi server.
 */
/**
 * MIS (Sistem Informasi Manajemen).
 *
 * Lapisan ini tidak mencatat apa pun, hanya meringkas transaksi yang sudah
 * ada menjadi bahan keputusan. Seluruhnya minimal untuk manager, jadi admin
 * otomatis boleh dan staff ditolak server.
 *
 * `periode` boleh diisi harian | mingguan | bulanan | tahunan. Kalau kamu
 * mengirim `dari` dan `sampai`, rentang itu yang dipakai dan `periode`
 * tidak perlu ikut dikirim.
 */
export const misApi = {
  eksekutif: (params) => api.get("mis.php", { action: "eksekutif", ...params }),
  penjualan: (params) => api.get("mis.php", { action: "penjualan", ...params }),
  produk: (params) => api.get("mis.php", { action: "produk", ...params }),
  pelanggan: (params) => api.get("mis.php", { action: "pelanggan", ...params }),
  operasional: (params) => api.get("mis.php", { action: "operasional", ...params }),
  peringatan: (params) => api.get("mis.php", { action: "peringatan", ...params }),

  target: () => api.get("mis.php", { action: "target" }),
  simpanTarget: (payload) => api.post("mis.php", payload, { action: "target_simpan" }),

  snapshot: (dari, sampai) =>
    api.post("mis.php", { dari, sampai }, { action: "snapshot" }),
  snapshotLihat: (params) => api.get("mis.php", { action: "snapshot_lihat", ...params }),

  /**
   * Ekspor menghasilkan berkas CSV, bukan JSON, jadi tidak lewat request()
   * biasa. URL-nya dibuka langsung oleh browser supaya unduhannya berjalan.
   * Token ikut lewat query karena tautan unduhan tidak bisa membawa header.
   */
  urlEkspor: (laporan, params = {}) =>
    buildUrl("mis.php", {
      action: "ekspor",
      laporan,
      token: getToken(),
      ...params,
    }),
};

/**
 * DSS (Sistem Pendukung Keputusan).
 *
 * Kalau MIS menjawab "apa yang terjadi", DSS menjawab "sebaiknya berbuat
 * apa". Tiap laporan menjalankan model di atas data yang sama lalu
 * menyodorkan beberapa pilihan beserta akibatnya.
 *
 * Semua minimal untuk manager, sama seperti MIS. Rentang tanggal memakai
 * `dari` dan `sampai`; kalau tidak diisi, mengikuti asumsi hari_analisis.
 */
export const dssApi = {
  ringkasan: (params) => api.get("dss.php", { action: "ringkasan", ...params }),
  peramalan: (params) => api.get("dss.php", { action: "peramalan", ...params }),
  pengadaan: (params) => api.get("dss.php", { action: "pengadaan", ...params }),
  // Inti DSS: pembobotan SAW. keputusan = "produk" | "pegawai".
  saw: (params) => api.get("dss.php", { action: "saw", ...params }),
  simpanKriteria: (keputusan, bobot) =>
    api.post("dss.php", { keputusan, bobot }, { action: "kriteria_simpan" }),
  simulasi: (params) => api.get("dss.php", { action: "simulasi", ...params }),
  impas: (params) => api.get("dss.php", { action: "impas", ...params }),

  // Asumsi model. Mengubahnya mengubah hasil seluruh laporan DSS.
  parameter: () => api.get("dss.php", { action: "parameter" }),
  simpanParameter: (kode, nilai) =>
    api.post("dss.php", { kode, nilai }, { action: "parameter_simpan" }),
  resetParameter: () => api.post("dss.php", {}, { action: "parameter_reset" }),

  skenario: () => api.get("dss.php", { action: "skenario" }),
  simpanSkenario: (payload) =>
    api.post("dss.php", payload, { action: "skenario_simpan" }),
  hapusSkenario: (id) => api.post("dss.php", { id }, { action: "skenario_hapus" }),
};

/**
 * ES (Sistem Pakar).
 *
 * Lapisan paling atas: mengumpulkan fakta dari TPS, OAS, KMS, MIS, dan DSS,
 * lalu menarik kesimpulan memakai aturan JIKA-MAKA beserta faktor kepastian.
 *
 * Diagnosa dan konsultasi terbuka untuk staff ke atas. Mengubah basis
 * pengetahuan dikunci untuk admin, karena itu menyangkut cara sistem berpikir.
 */
export const esApi = {
  diagnosa: (params) => api.get("es.php", { action: "diagnosa", ...params }),
  fakta: (params) => api.get("es.php", { action: "fakta", ...params }),
  jelaskan: (diagnosa) => api.get("es.php", { action: "jelaskan", diagnosa }),

  // Konsultasi terpandu: runut balik, hanya menanyakan yang menentukan.
  mulai: (tujuan) => api.post("es.php", { tujuan }, { action: "mulai" }),
  jawab: (idKonsultasi, kodeGejala, cf = 1) =>
    api.post(
      "es.php",
      { id_konsultasi: idKonsultasi, kode_gejala: kodeGejala, cf },
      { action: "jawab" },
    ),

  riwayat: () => api.get("es.php", { action: "riwayat" }),

  basis: () => api.get("es.php", { action: "basis" }),
  simpanAturan: (payload) => api.post("es.php", payload, { action: "aturan_simpan" }),
  hapusAturan: (id) => api.post("es.php", { id }, { action: "aturan_hapus" }),
};

/**
 * EIS (Sistem Informasi Eksekutif).
 *
 * Layar pimpinan di atas semua lapisan. Tidak mencatat apa pun, hanya
 * merangkum TPS sampai ES jadi skor, KPI, tren bulanan, dan penelusuran.
 * Untuk manager ke atas.
 */
export const eisApi = {
  kokpit: () => api.get("eis.php", { action: "kokpit" }),
  // bulan: 6 | 12 | 24
  tren: (params) => api.get("eis.php", { action: "tren", ...params }),
  // { bulan: "YYYY-MM", dimensi: kategori|produk|metode|pelanggan, kategori?: id }
  telusur: (params) => api.get("eis.php", { action: "telusur", ...params }),
  // Data eksternal: pembeda utama EIS dari MIS.
  pasar: () => api.get("eis.php", { action: "pasar" }),
  simpanEksternal: (payload) => api.post("eis.php", payload, { action: "eksternal_simpan" }),
  hapusEksternal: (id) => api.post("eis.php", { id }, { action: "eksternal_hapus" }),
};

export const knowledgeApi = {
  publik: (params) => api.get("knowledge.php", { action: "publik", ...params }),
  baca: (slug) => api.get("knowledge.php", { action: "baca", slug }),
  list: (params) => api.get("knowledge.php", { action: "list", ...params }),
  detail: (id) => api.get("knowledge.php", { action: "detail", id }),
  create: (payload) => api.post("knowledge.php", payload, { action: "create" }),
  update: (payload) => api.post("knowledge.php", payload, { action: "update" }),
  ajukan: (id) => api.post("knowledge.php", { id }, { action: "ajukan" }),
  hapus: (id) => api.post("knowledge.php", { id }, { action: "hapus" }),
  putuskan: (id, keputusan, note) =>
    api.post("knowledge.php", { id, keputusan, note }, { action: "putuskan" }),
  visibilitas: (id) => api.post("knowledge.php", { id }, { action: "visibilitas" }),
};
