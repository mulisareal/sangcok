/**
 * Istilah dan aturan tampilan untuk pusat pengetahuan.
 * Nilainya harus sejalan dengan api/lib/knowledge.php.
 */

export const KATEGORI = {
  panduan_belanja: { label: "Panduan Belanja", ikon: "🛍️" },
  produk: { label: "Seputar Produk", ikon: "🍌" },
  penyimpanan: { label: "Penyimpanan", ikon: "📦" },
  pengiriman: { label: "Bayar & Kirim", ikon: "🚚" },
  operasional: { label: "Operasional Tim", ikon: "⚙️" },
};

export const DAFTAR_KATEGORI = Object.entries(KATEGORI).map(([value, info]) => ({
  value,
  ...info,
}));

export const labelKategori = (kategori) => KATEGORI[kategori]?.label ?? kategori;
export const ikonKategori = (kategori) => KATEGORI[kategori]?.ikon ?? "📄";

/**
 * Status artikel. `warna` dipakai sebagai kelas badge, dan `publik`
 * menandai satu-satunya status yang isinya sampai ke customer.
 */
export const STATUS = {
  draft: { label: "Draf", warna: "abu", ikon: "📝", publik: false },
  diajukan: { label: "Menunggu admin", warna: "menunggu", ikon: "⏳", publik: false },
  terbit: { label: "Tayang untuk customer", warna: "aktif", ikon: "🌐", publik: true },
  internal: { label: "Khusus tim kantor", warna: "internal", ikon: "🔒", publik: false },
  ditolak: { label: "Dikembalikan", warna: "nonaktif", ikon: "↩️", publik: false },
};

export const labelStatus = (status) => STATUS[status]?.label ?? status;
export const ikonStatus = (status) => STATUS[status]?.ikon ?? "•";
export const warnaStatus = (status) => STATUS[status]?.warna ?? "abu";

/** Urutan tampil di panel kerja: yang butuh tindakan didahulukan. */
export const URUTAN_STATUS = ["diajukan", "ditolak", "draft", "terbit", "internal"];

/**
 * Ubah isi artikel menjadi potongan siap render.
 *
 * Format tulisannya sengaja sederhana supaya penulis tidak perlu belajar
 * apa pun: baris "## Judul" jadi subjudul, baris diawali "- " jadi daftar
 * bertitik, baris diawali "1." jadi daftar bernomor, sisanya paragraf.
 * Tidak ada HTML yang diselipkan, jadi isi artikel aman dirender apa adanya.
 */
export const uraikanIsi = (teks = "") => {
  const baris = String(teks).replace(/\r\n/g, "\n").split("\n");
  const blok = [];
  let daftar = null;

  const tutupDaftar = () => {
    if (daftar) {
      blok.push(daftar);
      daftar = null;
    }
  };

  baris.forEach((mentah) => {
    const isi = mentah.trim();

    if (isi === "") {
      tutupDaftar();
      return;
    }

    if (isi.startsWith("## ")) {
      tutupDaftar();
      blok.push({ tipe: "judul", isi: isi.slice(3).trim() });
      return;
    }

    if (isi.startsWith("- ")) {
      if (daftar?.tipe !== "poin") {
        tutupDaftar();
        daftar = { tipe: "poin", item: [] };
      }
      daftar.item.push(isi.slice(2).trim());
      return;
    }

    const bernomor = isi.match(/^(\d+)\.\s+(.*)$/);
    if (bernomor) {
      if (daftar?.tipe !== "nomor") {
        tutupDaftar();
        daftar = { tipe: "nomor", item: [] };
      }
      daftar.item.push(bernomor[2].trim());
      return;
    }

    tutupDaftar();
    blok.push({ tipe: "paragraf", isi });
  });

  tutupDaftar();

  return blok;
};

/** Perkiraan lama baca, dipakai sebagai keterangan kecil di kartu artikel. */
export const lamaBaca = (teks = "") => {
  const kata = String(teks).trim().split(/\s+/).filter(Boolean).length;
  return Math.max(1, Math.round(kata / 200));
};
