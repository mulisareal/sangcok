/**
 * Produk keripik belum punya foto sendiri di database.
 * Kolom `gambar` boleh diisi URL atau nama berkas di folder assets,
 * dan kalau kosong kartu produk memakai kartu warna dengan emoji kategori.
 */

const berkas = import.meta.glob(
  "../assets/assets/frontend_assets/*.png",
  { eager: true, import: "default" },
);

const peta = new Map();

Object.entries(berkas).forEach(([path, url]) => {
  const nama = path.split("/").pop();
  peta.set(nama, url);
  peta.set(nama.replace(".png", ""), url);
});

/** Daftar nama berkas gambar yang tersedia di folder assets. */
export const daftarGambar = Object.keys(berkas)
  .map((path) => path.split("/").pop())
  .sort();

/** URL gambar produk, atau null kalau tidak ada. */
export const gambarProduk = (namaBerkas) => {
  if (!namaBerkas) return null;
  if (/^(https?:)?\/\//i.test(namaBerkas)) return namaBerkas;
  return peta.get(namaBerkas) ?? peta.get(namaBerkas.split("/").pop()) ?? null;
};

/** Emoji sesuai kategori keripik. */
export const emojiKategori = (kategori = "") => {
  const key = String(kategori).toLowerCase();
  if (key.includes("manis")) return "🍫";
  if (key.includes("gurih")) return "🧀";
  if (key.includes("pedas")) return "🌶️";
  if (key.includes("bundling") || key.includes("paket")) return "🎁";
  return "🍌";
};

/** Warna latar kartu produk supaya katalog tetap enak dilihat tanpa foto. */
export const warnaKategori = (kategori = "") => {
  const key = String(kategori).toLowerCase();
  if (key.includes("manis")) return "linear-gradient(135deg, #f7d9b6, #f3b47a)";
  if (key.includes("gurih")) return "linear-gradient(135deg, #ffe9b0, #f6c76a)";
  if (key.includes("pedas")) return "linear-gradient(135deg, #ffc9bb, #f58d76)";
  if (key.includes("bundling") || key.includes("paket"))
    return "linear-gradient(135deg, #e5d4f7, #bfa4ea)";
  return "linear-gradient(135deg, #ffe6cf, #ffc59a)";
};
