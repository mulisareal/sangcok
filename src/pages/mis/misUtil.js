import { useEffect, useState } from "react";
import { rupiah } from "../../utils/format";

/**
 * Hook dan fungsi format bersama untuk tab-tab MIS.
 * Komponennya ada di komponen.jsx.
 */

/* ------------------------------------------------------ ambil data */

/**
 * Panggil satu endpoint MIS dan ulangi tiap kali parameternya berubah.
 *
 * Status memuat diturunkan dari "tanda" hasil terakhir, bukan di-set di
 * awal effect, supaya hasil dari periode lama tidak pernah tampil sebagai
 * hasil periode baru.
 */
export const useMis = (ambil, params) => {
  const kunci = JSON.stringify(params ?? {});
  const [ulang, setUlang] = useState(0);
  const [hasil, setHasil] = useState({ tanda: null, data: null, error: "" });

  const tanda = `${kunci}#${ulang}`;

  useEffect(() => {
    let batal = false;

    ambil(JSON.parse(kunci)).then(
      (data) => !batal && setHasil({ tanda, data, error: "" }),
      (err) => !batal && setHasil({ tanda, data: null, error: err.message }),
    );

    return () => {
      batal = true;
    };
  }, [ambil, kunci, tanda]);

  return {
    data: hasil.data,
    error: hasil.error,
    memuat: hasil.tanda !== tanda,
    muatUlang: () => setUlang((n) => n + 1),
  };
};

/* ---------------------------------------------------------- format */

export const angka = (nilai = 0) => Number(nilai || 0).toLocaleString("id-ID");

export const persen = (nilai) =>
  nilai === null || nilai === undefined ? "-" : `${String(nilai).replace(".", ",")}%`;

export const formatNilai = (nilai, satuan) => {
  if (satuan === "rupiah") return rupiah(nilai);
  if (satuan === "persen") return persen(nilai);
  return angka(nilai);
};

/** 95 -> "1 jam 35 mnt", 3000 -> "2 hari 2 jam" */
export const durasiMenit = (menit) => {
  if (menit === null || menit === undefined) return "-";
  const m = Math.round(menit);
  if (m < 60) return `${m} mnt`;
  if (m < 1440) return `${Math.floor(m / 60)} jam${m % 60 ? ` ${m % 60} mnt` : ""}`;
  const jamSisa = Math.floor((m % 1440) / 60);
  return `${Math.floor(m / 1440)} hari${jamSisa ? ` ${jamSisa} jam` : ""}`;
};

/** 5 -> "5 jam", 50 -> "2,1 hari" */
export const durasiJam = (jam) => {
  if (jam === null || jam === undefined) return "-";
  if (jam < 24) return `${String(jam).replace(".", ",")} jam`;
  return `${(jam / 24).toFixed(1).replace(".", ",")} hari`;
};
