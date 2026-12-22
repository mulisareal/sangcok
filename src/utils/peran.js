/**
 * Satu sumber kebenaran untuk urusan peran (role) di frontend.
 *
 * SATU SISTEM LOGIN UNTUK SEMUA ORANG.
 * Pembeli dan pegawai kantor memakai halaman, form, endpoint, dan token
 * yang sama persis. Yang membedakan hanya nilai `user.role` yang dikirim
 * balik server, lalu file ini yang menentukan:
 *   - ke mana orang itu diarahkan setelah login
 *   - menu apa yang muncul di sidebar dashboard
 *   - halaman mana yang boleh dibuka
 *
 * Urutan wewenang: admin > manager > staff > customer.
 */

export const PERAN = {
  CUSTOMER: "customer",
  STAFF: "staff",
  MANAGER: "manager",
  ADMIN: "admin",
};

/** Peran orang kantor, dari yang paling rendah wewenangnya. */
export const PERAN_PEGAWAI = [PERAN.STAFF, PERAN.MANAGER, PERAN.ADMIN];

/** Angka lebih besar = wewenang lebih luas. Dipakai untuk membandingkan. */
export const TINGKAT_PERAN = {
  [PERAN.CUSTOMER]: 0,
  [PERAN.STAFF]: 1,
  [PERAN.MANAGER]: 2,
  [PERAN.ADMIN]: 3,
};

export const INFO_PERAN = {
  [PERAN.CUSTOMER]: {
    label: "Customer",
    jabatan: "Pembeli",
    ikon: "🛍️",
    warna: "green",
    beranda: "/",
    deskripsi: "Belanja keripik, bayar, dan lacak pesanan sendiri.",
  },
  [PERAN.STAFF]: {
    label: "Staff",
    jabatan: "Staff Operasional",
    ikon: "👨‍🍳",
    warna: "blue",
    beranda: "/staff",
    deskripsi: "Memproses antrian pesanan, verifikasi pembayaran, dan stok.",
  },
  [PERAN.MANAGER]: {
    label: "Manager",
    jabatan: "Manager Toko",
    ikon: "📊",
    warna: "purple",
    beranda: "/manager",
    deskripsi: "Mengatur produk, memantau omzet, dan mengelola akun staff.",
  },
  [PERAN.ADMIN]: {
    label: "Admin",
    jabatan: "Admin Sistem",
    ikon: "🛡️",
    warna: "red",
    beranda: "/admin",
    deskripsi: "Wewenang penuh atas seluruh akun kantor, termasuk manager.",
  },
};

export const labelPeran = (peran) => INFO_PERAN[peran]?.label ?? "Pengguna";

export const jabatanPeran = (peran) => INFO_PERAN[peran]?.jabatan ?? "Pengguna";

export const ikonPeran = (peran) => INFO_PERAN[peran]?.ikon ?? "👤";

export const tingkatPeran = (peran) => TINGKAT_PERAN[peran] ?? 0;

export const adalahPegawai = (peran) => PERAN_PEGAWAI.includes(peran);

/** Wewenang minimal: admin otomatis lolos syarat "manager", dan seterusnya. */
export const punyaWewenang = (peran, peranMinimal) =>
  adalahPegawai(peran) && tingkatPeran(peran) >= tingkatPeran(peranMinimal);

/**
 * Mengubah akun orang lain hanya boleh ke bawah: manager tidak bisa
 * menyentuh manager lain apalagi admin. Sesama admin dikecualikan, karena
 * tidak ada peran di atas admin yang bisa membereskannya.
 * Aturan yang sama dijaga ulang di server (api/lib/auth.php).
 */
export const bolehKelolaAkun = (peranSaya, peranTarget) =>
  peranSaya === PERAN.ADMIN || tingkatPeran(peranSaya) > tingkatPeran(peranTarget);

/**
 * Memberi peran boleh sampai setinggi peran sendiri, jadi admin bisa
 * mengangkat admin baru dan manager bisa merekrut manager.
 */
export const bolehBeriPeran = (peranSaya, peranBaru) =>
  tingkatPeran(peranSaya) >= tingkatPeran(peranBaru);

/** Halaman tujuan sesudah login, sesuai peran. */
export const berandaPeran = (peran) => INFO_PERAN[peran]?.beranda ?? "/";

/* ------------------------------------------------- menu dashboard -- */

const MENU_STAFF = [
  { to: "/staff", label: "Ringkasan", icon: "📋", end: true },
  { to: "/staff/pesanan", label: "Antrian Pesanan", icon: "🧾" },
  { to: "/staff/stok", label: "Stok Menu", icon: "📦" },
  { to: "/staff/pengetahuan", label: "Pengetahuan", icon: "📚" },
  { to: "/staff/pakar", label: "Sistem Pakar", icon: "🧠" },
];

const MENU_MANAGER = [
  { to: "/manager", label: "Ringkasan Bisnis", icon: "📈", end: true },
  { to: "/manager/eis", label: "Layar Eksekutif", icon: "🛫" },
  { to: "/manager/mis", label: "Pusat MIS", icon: "🎯" },
  { to: "/manager/dss", label: "Pusat DSS", icon: "🧭" },
  { to: "/manager/pakar", label: "Sistem Pakar", icon: "🧠" },
  { to: "/manager/pesanan", label: "Semua Pesanan", icon: "🧾" },
  { to: "/manager/produk", label: "Kelola Produk", icon: "🍔" },
  { to: "/manager/tim", label: "Akun & Tim", icon: "👥" },
  { to: "/manager/pengetahuan", label: "Pengetahuan", icon: "📚" },
  { to: "/manager/laporan", label: "Laporan Penjualan", icon: "📊" },
];

const MENU_ADMIN = [
  { to: "/admin", label: "Ringkasan Kantor", icon: "🛡️", end: true },
  { to: "/admin/eis", label: "Layar Eksekutif", icon: "🛫" },
  { to: "/admin/mis", label: "Pusat MIS", icon: "🎯" },
  { to: "/admin/dss", label: "Pusat DSS", icon: "🧭" },
  { to: "/admin/pakar", label: "Sistem Pakar", icon: "🧠" },
  { to: "/admin/akun", label: "Kelola Akun", icon: "👥" },
  { to: "/admin/pengetahuan", label: "Pengetahuan", icon: "📚" },
  { to: "/admin/pesanan", label: "Semua Pesanan", icon: "🧾" },
  { to: "/admin/produk", label: "Kelola Produk", icon: "🍔" },
  { to: "/admin/laporan", label: "Laporan Penjualan", icon: "📊" },
];

export const MENU_PERAN = {
  [PERAN.STAFF]: MENU_STAFF,
  [PERAN.MANAGER]: MENU_MANAGER,
  [PERAN.ADMIN]: MENU_ADMIN,
};

export const menuPeran = (peran) => MENU_PERAN[peran] ?? [];
