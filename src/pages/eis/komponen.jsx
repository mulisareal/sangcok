import React from "react";
import { rupiahSingkat } from "../../utils/format";
import { LAMPU } from "./eisUtil";

/**
 * Bagian bersama halaman EIS.
 *
 * Lampu selalu tampil dengan ikon DAN tulisan, bukan warna saja, supaya
 * tetap terbaca oleh pembaca buta warna dan saat dicetak hitam putih.
 */

export { Muat, Delta } from "../mis/komponen";

/* ------------------------------------------------------- lampu */

export const Lampu = ({ lampu = "abu", label = true, kecil = false }) => {
  const info = LAMPU[lampu] ?? LAMPU.abu;
  return (
    <span className={`eis-lampu eis-lampu-${lampu}${kecil ? " kecil" : ""}`} title={info.label}>
      <i aria-hidden="true">{info.ikon}</i>
      {label ? info.label : <span className="sr-only">{info.label}</span>}
    </span>
  );
};

/* ------------------------------------------------ cincin skor */

/** Skor kesehatan 0-100 sebagai cincin. Null berarti belum bisa dinilai. */
export const CincinSkor = ({ skor, kode = "abu", ukuran = 132 }) => {
  const tebal = 12;
  const r = (ukuran - tebal) / 2;
  const keliling = 2 * Math.PI * r;
  const isi = skor === null || skor === undefined ? 0 : Math.max(0, Math.min(100, skor));

  return (
    <svg
      width={ukuran}
      height={ukuran}
      viewBox={`0 0 ${ukuran} ${ukuran}`}
      role="img"
      aria-label={skor === null ? "Skor belum bisa dihitung" : `Skor kesehatan ${skor} dari 100`}
      className="eis-cincin"
    >
      <circle cx={ukuran / 2} cy={ukuran / 2} r={r} className="eis-cincin-jalur" strokeWidth={tebal} fill="none" />
      <circle
        cx={ukuran / 2}
        cy={ukuran / 2}
        r={r}
        className={`eis-cincin-isi eis-isi-${kode}`}
        strokeWidth={tebal}
        fill="none"
        strokeLinecap="round"
        strokeDasharray={`${(isi / 100) * keliling} ${keliling}`}
        transform={`rotate(-90 ${ukuran / 2} ${ukuran / 2})`}
      />
      <text x="50%" y="48%" textAnchor="middle" className="eis-cincin-angka">
        {skor ?? "–"}
      </text>
      <text x="50%" y="66%" textAnchor="middle" className="eis-cincin-sub">
        dari 100
      </text>
    </svg>
  );
};

/* ------------------------------------------------- sparkline */

/**
 * Batang mini 12 bulan di kartu KPI. Batang terakhir (bulan berjalan)
 * diberi warna penuh; tiap batang punya judul untuk dibaca saat disorot.
 */
export const Sparkline = ({ data = [], label = [], format = rupiahSingkat, tinggi = 36 }) => {
  if (!data.length) return null;

  const lebar = 160;
  const maks = Math.max(...data, 1);
  const kolom = lebar / data.length;
  const celah = 2;

  return (
    <svg
      viewBox={`0 0 ${lebar} ${tinggi}`}
      width="100%"
      height={tinggi}
      preserveAspectRatio="none"
      role="img"
      aria-label="Tren 12 bulan terakhir"
      className="eis-spark"
    >
      {data.map((v, i) => {
        const h = v > 0 ? Math.max((v / maks) * (tinggi - 2), 2) : 1;
        return (
          <g key={i}>
            <rect
              x={i * kolom + celah / 2}
              y={tinggi - h}
              width={Math.max(kolom - celah, 1)}
              height={h}
              rx={1.5}
              className={i === data.length - 1 ? "eis-spark-kini" : v > 0 ? "eis-spark-batang" : "eis-spark-nol"}
            />
            {/* Area sorot selebar kolom, lebih mudah dikenai daripada batangnya. */}
            <rect x={i * kolom} y={0} width={kolom} height={tinggi} fill="transparent">
              <title>{`${label[i] ?? ""}: ${format(v)}`}</title>
            </rect>
          </g>
        );
      })}
    </svg>
  );
};

/* ---------------------------------------------------- data basi */

export const PeringatanDataBasi = ({ kesegaran }) => {
  if (!kesegaran || !kesegaran.basi) return null;

  return (
    <div className="alert alert-error" style={{ lineHeight: 1.75 }}>
      <b>Data penjualan belum diperbarui.</b>{" "}
      {kesegaran.tanggal
        ? `Transaksi terakhir tercatat ${kesegaran.umur_hari} hari lalu (${kesegaran.tanggal}).`
        : "Belum ada transaksi sama sekali di database."}{" "}
      Angka bulan berjalan akan terlihat nol atau anjlok karena datanya belum masuk, bukan karena
      toko berhenti berjualan. Untuk data contoh, buka{" "}
      <code>api/seed_mis.php?lanjutkan=1</code> supaya hari yang kosong terisi.
    </div>
  );
};
