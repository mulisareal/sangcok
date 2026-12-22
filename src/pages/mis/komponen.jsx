import React, { useState } from "react";
import { EmptyState, Loading } from "../../components/ui";
import { rupiah, rupiahSingkat, tanggal } from "../../utils/format";
import { formatNilai, persen } from "./misUtil";

/**
 * Bagian bersama untuk semua tab MIS.
 *
 * Backend MIS sudah menghitung semuanya (delta, pencapaian, kelas ABC,
 * segmen RFM), jadi komponen di sini cuma bertugas menampilkan.
 */

/** Pembungkus standar: loading, error, lalu isi. */
export const Muat = ({ status, pesan = "Menghitung laporan...", children }) => {
  if (status.memuat) return <Loading pesan={pesan} />;

  if (status.error) {
    return (
      <EmptyState
        emoji="⚠️"
        judul="Laporan tidak bisa dimuat"
        pesan={status.error}
        aksi={
          <button type="button" className="btn btn-sm btn-outline" onClick={status.muatUlang}>
            Coba lagi
          </button>
        }
      />
    );
  }

  return status.data ? children(status.data) : null;
};

const tanggalPendek = (nilai) =>
  new Date(`${nilai}T00:00:00`).toLocaleDateString("id-ID", { day: "numeric", month: "short" });

/* --------------------------------------------------- info periode */

export const PeriodeInfo = ({ periode, banding = true }) => {
  if (!periode) return null;

  return (
    <p className="small muted">
      <strong className="mis-periode-label">{periode.label}</strong>{" "}
      {periode.from === periode.to
        ? tanggal(periode.from)
        : `${tanggalPendek(periode.from)} – ${tanggal(periode.to)}`}{" "}
      ({periode.hari} hari)
      {banding && (
        <>
          {" · dibanding "}
          {tanggalPendek(periode.banding_from)} – {tanggal(periode.banding_to)}
        </>
      )}
    </p>
  );
};

/* ------------------------------------------------- delta & target */

/**
 * Warna mengikuti `baik` dari server, bukan arah panahnya. Tingkat
 * pembatalan yang turun tampil hijau walau panahnya ke bawah.
 */
export const Delta = ({ delta, satuan }) => {
  if (!delta) return null;

  if (delta.persen === null) {
    if (delta.arah === "naik") return <span className="delta up">baru</span>;
    return <span className="delta flat">–</span>;
  }

  const kelas = delta.baik === true ? "up" : delta.baik === false ? "down" : "flat";
  const panah = delta.arah === "naik" ? "▲" : delta.arah === "turun" ? "▼" : "■";

  // Untuk angka persen, selisih poin lebih jujur daripada persen-dari-persen.
  const isi =
    satuan === "persen"
      ? `${delta.selisih > 0 ? "+" : ""}${String(delta.selisih).replace(".", ",")} poin`
      : `${Math.abs(delta.persen).toString().replace(".", ",")}%`;

  return (
    <span className={`delta ${kelas}`}>
      {panah} {isi}
    </span>
  );
};

const LABEL_CAPAIAN = {
  tercapai: "Target tercapai",
  mendekati: "Mendekati target",
  jauh: "Masih jauh",
};

export const Pencapaian = ({ data, satuan }) => {
  if (!data) return null;

  return (
    <div className="mis-capaian">
      <div className="row between tiny">
        <span className={`mis-capaian-${data.status}`}>{LABEL_CAPAIAN[data.status]}</span>
        <span className="muted">
          {persen(data.persen)} dari {formatNilai(data.target, satuan)}
        </span>
      </div>
      <div className={`progress mis-progress-${data.status}`}>
        <span style={{ width: `${Math.min(data.persen, 100)}%` }} />
      </div>
      {!data.tercapai && (
        <div className="tiny muted">Kurang {formatNilai(data.sisa, satuan)}</div>
      )}
    </div>
  );
};

export const KpiCard = ({ kpi, icon, tone = "brand" }) => (
  <div className={`stat tone-${tone}`}>
    {icon && <div className="stat-icon">{icon}</div>}
    <div className="stat-label">{kpi.label}</div>
    <div className="row gap-8 wrap">
      <div className="stat-value">{formatNilai(kpi.nilai, kpi.satuan)}</div>
      <Delta delta={kpi.delta} satuan={kpi.satuan} />
    </div>
    <div className="stat-foot">
      Periode lalu {formatNilai(kpi.delta?.sebelum, kpi.satuan)}
    </div>
    <Pencapaian data={kpi.pencapaian} satuan={kpi.satuan} />
  </div>
);

/* --------------------------------------------------- grafik tren */

/** Batas atas sumbu yang bulat, supaya garis bantunya enak dibaca. */
const batasAtas = (nilai) => {
  if (nilai <= 0) return 1;
  const pangkat = 10 ** Math.floor(Math.log10(nilai));
  for (const kali of [1, 2, 2.5, 5, 10]) {
    if (kali * pangkat >= nilai) return kali * pangkat;
  }
  return 10 * pangkat;
};

/**
 * Batang = omzet harian, garis = rata-rata bergerak 7 hari.
 * Arahkan kursor (atau ketuk) batang untuk melihat angka hari itu.
 */
export const TrendChart = ({ data = [], tinggi = 260 }) => {
  const [pilih, setPilih] = useState(null);

  if (data.length === 0) {
    return <p className="small muted">Belum ada data pada periode ini.</p>;
  }

  const lebar = 820;
  const pad = { kiri: 60, kanan: 12, atas: 12, bawah: 28 };
  const w = lebar - pad.kiri - pad.kanan;
  const h = tinggi - pad.atas - pad.bawah;

  const maks = batasAtas(Math.max(...data.map((d) => Math.max(d.omzet, d.rata_7hari ?? 0))));
  const kolom = w / data.length;
  const tengah = (i) => pad.kiri + kolom * i + kolom / 2;
  const y = (v) => pad.atas + h - (v / maks) * h;

  const garis = data
    .map((d, i) => `${i ? "L" : "M"}${tengah(i).toFixed(1)},${y(d.rata_7hari ?? 0).toFixed(1)}`)
    .join("");

  const lompat = Math.ceil(data.length / 10);
  const aktif = data[pilih ?? data.length - 1];

  return (
    <div className="mis-chart">
      <div className="mis-readout">
        <strong>{tanggal(aktif.tanggal)}</strong>
        <span>
          <i className="mis-swatch batang" /> Omzet {rupiah(aktif.omzet)} · {aktif.jumlah_order} pesanan
        </span>
        {aktif.rata_7hari !== undefined && (
          <span>
            <i className="mis-swatch garis" /> Rata-rata 7 hari {rupiah(aktif.rata_7hari)}
          </span>
        )}
      </div>

      <svg
        viewBox={`0 0 ${lebar} ${tinggi}`}
        width="100%"
        role="img"
        aria-label="Grafik omzet harian"
        onMouseLeave={() => setPilih(null)}
      >
        {[0, 0.25, 0.5, 0.75, 1].map((f) => (
          <g key={f}>
            <line
              x1={pad.kiri}
              x2={lebar - pad.kanan}
              y1={y(maks * f)}
              y2={y(maks * f)}
              className="mis-grid"
            />
            <text x={pad.kiri - 8} y={y(maks * f) + 4} textAnchor="end" className="mis-axis">
              {f === 0 ? "0" : rupiahSingkat(maks * f).replace("Rp ", "")}
            </text>
          </g>
        ))}

        {data.map((d, i) => {
          const tinggiBatang = Math.max((d.omzet / maks) * h, d.omzet > 0 ? 2 : 0);
          return (
            <g key={d.tanggal}>
              <rect
                x={pad.kiri + kolom * i + kolom * 0.15}
                y={pad.atas + h - tinggiBatang}
                width={Math.max(kolom * 0.7, 1)}
                height={tinggiBatang}
                rx={Math.min(4, kolom * 0.2)}
                className={`mis-batang${pilih === i ? " aktif" : ""}`}
              />
              {i % lompat === 0 && (
                <text x={tengah(i)} y={tinggi - 8} textAnchor="middle" className="mis-axis">
                  {d.label}
                </text>
              )}
              {/* Area sentuh selebar kolom, lebih mudah dikenai daripada batangnya. */}
              <rect
                x={pad.kiri + kolom * i}
                y={pad.atas}
                width={kolom}
                height={h}
                fill="transparent"
                onMouseEnter={() => setPilih(i)}
                onClick={() => setPilih(i)}
              />
            </g>
          );
        })}

        {data[0].rata_7hari !== undefined && (
          <path d={garis} className="mis-garis" fill="none" pointerEvents="none" />
        )}
      </svg>
    </div>
  );
};

/* ---------------------------------------------------------- lain */

export const Kosong = ({ children = "Belum ada data pada periode ini." }) => (
  <p className="small muted">{children}</p>
);

export const TombolEkspor = ({ href, children = "Unduh CSV" }) => (
  <a className="btn btn-sm btn-outline" href={href} rel="noreferrer">
    ⬇ {children}
  </a>
);
