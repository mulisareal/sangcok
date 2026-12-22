import React from "react";
import { angka, titikGaris } from "./dssUtil";

/**
 * Bagian bersama tab-tab DSS.
 *
 * Seluruh perhitungan sudah dikerjakan server (peramalan, EOQ, skor SAW,
 * titik optimum harga), jadi komponen di sini hanya menampilkan.
 */

// Muat dan Kosong murni memakai komponen ui biasa, jadi dipakai ulang
// apa adanya dari MIS daripada ditulis dua kali.
export { Muat, Kosong } from "../mis/komponen";

/* -------------------------------------------------- penjelasan model */

/**
 * Kotak penjelasan di tiap laporan.
 *
 * DSS mengeluarkan angka hasil perkiraan, bukan catatan kejadian. Pembaca
 * berhak tahu model apa yang dipakai dan apa batasnya sebelum mengambil
 * keputusan berdasarkan angka itu.
 */
export const PenjelasanModel = ({ ikon = "🧮", judul, children }) => (
  <div className="dss-model">
    <span className="dss-model-ikon">{ikon}</span>
    <span>
      {judul && (
        <>
          <b>{judul}.</b>{" "}
        </>
      )}
      {children}
    </span>
  </div>
);

/* -------------------------------------------------------- tindakan */

/** Satu kartu saran tindakan pada tab Ringkasan. */
export const KartuTindakan = ({ tingkat, ikon, judul, pesan, langkah, children }) => (
  <article className={`dss-tindakan ${tingkat}`}>
    <div className="row gap-12 wrap" style={{ alignItems: "flex-start" }}>
      <span style={{ fontSize: 22, lineHeight: 1.2 }}>{ikon}</span>
      <div style={{ flex: 1, minWidth: 220 }}>
        <div className="dss-tindakan-judul">{judul}</div>
        <p className="small muted mt-8" style={{ lineHeight: 1.75 }}>
          {pesan}
        </p>
      </div>
    </div>

    {children}

    {langkah && (
      <div className="dss-langkah">
        <span>👉</span>
        <span>{langkah}</span>
      </div>
    )}
  </article>
);

/* ----------------------------------------------------------- skor */

/** Batang kecil untuk skor SAW yang nilainya 0 sampai 1. */
export const BatangSkor = ({ skor }) => (
  <div className="row gap-8" style={{ alignItems: "center" }}>
    <span className="dss-skor" style={{ flex: 1 }}>
      <i style={{ width: `${Math.max(2, Math.min(100, skor * 100))}%` }} />
    </span>
    <b style={{ fontVariantNumeric: "tabular-nums", minWidth: 46, textAlign: "right" }}>
      {skor.toFixed(3).replace(".", ",")}
    </b>
  </div>
);

/* --------------------------------------------------- tingkat stok */

export const LencanaTingkat = ({ tingkat, label }) => (
  <span className={`dss-tingkat ${tingkat}`}>{label}</span>
);

/* ---------------------------------------------------- grafik ramalan */

/**
 * Grafik garis riwayat penjualan disambung garis putus-putus ramalan.
 *
 * Sengaja dibedakan: garis tegas untuk yang sudah terjadi, garis putus
 * untuk yang masih perkiraan. Pembaca jangan sampai mengira keduanya
 * sama-sama pasti.
 */
export const GrafikRamalan = ({ riwayat = [], proyeksi = [], tinggi = 240 }) => {
  const nilaiRiwayat = riwayat.map((r) => Number(r.aktual) || 0);
  const nilaiRamalan = proyeksi.map((p) => Number(p.ramalan) || 0);

  if (!nilaiRiwayat.length) {
    return <p className="small muted">Belum ada data untuk digambar.</p>;
  }

  const LEBAR = 820;
  const PAD_KIRI = 44;
  const PAD_BAWAH = 26;
  const PAD_ATAS = 12;
  const tinggiPlot = tinggi - PAD_BAWAH - PAD_ATAS;
  const lebarPlot = LEBAR - PAD_KIRI - 12;

  const semua = [...nilaiRiwayat, ...nilaiRamalan];
  const maks = Math.max(...semua, 1);

  const totalTitik = nilaiRiwayat.length + nilaiRamalan.length;
  const jarak = totalTitik > 1 ? lebarPlot / (totalTitik - 1) : 0;

  const garisRiwayat = titikGaris(nilaiRiwayat, lebarPlot, tinggiPlot, maks, PAD_KIRI, jarak);

  // Ramalan disambung dari titik terakhir riwayat supaya garisnya menyatu.
  const garisRamalan = nilaiRamalan.length
    ? titikGaris(
        [nilaiRiwayat[nilaiRiwayat.length - 1], ...nilaiRamalan],
        lebarPlot,
        tinggiPlot,
        maks,
        PAD_KIRI + (nilaiRiwayat.length - 1) * jarak,
        jarak,
      )
    : "";

  const batasX = PAD_KIRI + (nilaiRiwayat.length - 1) * jarak;

  // Beberapa label sumbu saja, supaya tidak tumpang tindih.
  const langkahLabel = Math.max(1, Math.ceil(riwayat.length / 7));

  return (
    <div className="dss-chart">
      <svg viewBox={`0 0 ${LEBAR} ${tinggi}`} role="img" aria-label="Grafik penjualan dan ramalan">
        {/* garis bantu mendatar */}
        {[0, 0.25, 0.5, 0.75, 1].map((f) => {
          const y = PAD_ATAS + tinggiPlot * (1 - f);
          return (
            <g key={f}>
              <line
                x1={PAD_KIRI}
                x2={LEBAR - 12}
                y1={y}
                y2={y}
                stroke="var(--line)"
                strokeWidth="1"
              />
              <text x={PAD_KIRI - 8} y={y + 4} textAnchor="end" fontSize="11" fill="var(--muted)">
                {Math.round(maks * f)}
              </text>
            </g>
          );
        })}

        {/* batas antara yang sudah terjadi dan yang diramalkan */}
        {nilaiRamalan.length > 0 && (
          <>
            <line
              x1={batasX}
              x2={batasX}
              y1={PAD_ATAS}
              y2={PAD_ATAS + tinggiPlot}
              stroke="var(--brand)"
              strokeWidth="1"
              strokeDasharray="3 3"
              opacity="0.6"
            />
            <text
              x={batasX + 6}
              y={PAD_ATAS + 12}
              fontSize="11"
              fill="var(--brand-dark)"
              fontWeight="700"
            >
              hari ini
            </text>
          </>
        )}

        <g transform={`translate(0 ${PAD_ATAS})`}>
          <polyline
            points={garisRiwayat}
            fill="none"
            stroke="var(--brand)"
            strokeWidth="2"
            strokeLinejoin="round"
          />
          {garisRamalan && (
            <polyline
              points={garisRamalan}
              fill="none"
              stroke="var(--blue)"
              strokeWidth="2.5"
              strokeDasharray="6 5"
              strokeLinejoin="round"
            />
          )}
        </g>

        {/* label tanggal */}
        {riwayat.map((r, i) =>
          i % langkahLabel === 0 ? (
            <text
              key={r.tanggal}
              x={PAD_KIRI + i * jarak}
              y={tinggi - 8}
              textAnchor="middle"
              fontSize="11"
              fill="var(--muted)"
            >
              {r.label}
            </text>
          ) : null,
        )}
      </svg>

      <div className="dss-legend mt-8">
        <span>
          <i className="dss-swatch" style={{ background: "var(--brand)" }} /> Penjualan sebenarnya
        </span>
        <span style={{ color: "var(--blue)" }}>
          <i className="dss-swatch putus" /> Ramalan
        </span>
      </div>
    </div>
  );
};

/* --------------------------------------------------- data kedaluwarsa */

/**
 * Peringatan kalau transaksi terakhir sudah lama.
 *
 * Tanpa ini, model yang meramal nol terlihat seperti "permintaan berhenti",
 * padahal yang sebenarnya terjadi datanya belum masuk. Angka boleh saja
 * nol, tapi pembacanya harus tahu kenapa.
 */
export const PeringatanDataBasi = ({ kesegaran }) => {
  if (!kesegaran || !kesegaran.basi) return null;

  return (
    <div className="alert alert-error" style={{ lineHeight: 1.75 }}>
      <b>Data penjualan belum diperbarui.</b>{" "}
      {kesegaran.tanggal
        ? `Transaksi terakhir tercatat ${kesegaran.umur_hari} hari lalu (${kesegaran.tanggal}).`
        : "Belum ada transaksi sama sekali di database."}{" "}
      Model membaca beberapa hari terakhir, jadi selama hari-hari itu kosong
      ramalannya akan mendekati nol. Angkanya benar menurut data yang ada,
      tapi belum tentu menggambarkan keadaan toko yang sebenarnya.
    </div>
  );
};

/* -------------------------------------------------- meter capaian */

/** Batang capaian untuk titik impas. */
export const MeterCapaian = ({ persenCapai, keterangan }) => (
  <div>
    <div className="dss-meter">
      <i style={{ width: `${Math.max(0, Math.min(100, persenCapai))}%` }} />
      <b>{String(persenCapai).replace(".", ",")}%</b>
    </div>
    {keterangan && <p className="tiny muted mt-8">{keterangan}</p>}
  </div>
);

/* ------------------------------------------------------ angka besar */

/** Angka tunggal yang ingin ditonjolkan, mis. jumlah unit yang disarankan. */
export const AngkaBesar = ({ label, nilai, satuan, nada = "brand" }) => (
  <div>
    <div className="tiny muted">{label}</div>
    <div
      style={{
        fontSize: 26,
        fontWeight: 800,
        letterSpacing: "-0.6px",
        color: `var(--${nada})`,
        lineHeight: 1.2,
      }}
    >
      {typeof nilai === "number" ? angka(nilai) : nilai}
      {satuan && <span style={{ fontSize: 14, fontWeight: 600 }}> {satuan}</span>}
    </div>
  </div>
);
