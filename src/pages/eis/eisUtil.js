import { useCallback } from "react";
import { useApp } from "../../context/AppContext";
import { tautanUntukPeran } from "../es/esUtil";
import { durasiJam, formatNilai } from "../mis/misUtil";

/**
 * Hook dan format bersama untuk halaman EIS.
 * Pemanggil data memakai hook yang sama dengan MIS, DSS, dan ES.
 */
export { useMis as useEis, angka, persen } from "../mis/misUtil";

/** Sama seperti formatNilai MIS, ditambah satuan jam dan nilai kosong. */
export const formatEis = (nilai, satuan) => {
  if (nilai === null || nilai === undefined) return "–";
  if (satuan === "jam") return durasiJam(nilai);
  return formatNilai(nilai, satuan);
};

/**
 * Tautan dari server selalu ditulis untuk panel manager. Hook ini
 * menyesuaikannya dengan peran yang sedang login (admin -> /admin/...).
 */
export const useTautanPeran = () => {
  const { user } = useApp();
  return useCallback((tautan) => tautanUntukPeran(tautan, user?.role), [user?.role]);
};

export const LAMPU = {
  hijau: { ikon: "✓", label: "Baik" },
  kuning: { ikon: "!", label: "Waspada" },
  merah: { ikon: "✕", label: "Buruk" },
  abu: { ikon: "–", label: "Belum ada data" },
};
