import React, { useState } from "react";
import { misApi } from "../../api/client";
import { StatCard } from "../../components/ui";
import { rupiah, tanggal } from "../../utils/format";
import { Muat, PeriodeInfo, TombolEkspor } from "./komponen";
import { angka, persen, useMis } from "./misUtil";

/* Urutan dari yang paling berharga sampai yang sudah hilang. */
const SEGMEN = {
  juara: { ikon: "🏆", warna: "badge-ungu" },
  setia: { ikon: "💚", warna: "badge-aktif" },
  aktif: { ikon: "🙂", warna: "badge-biru" },
  baru: { ikon: "🌱", warna: "badge-biru" },
  berisiko: { ikon: "⚠️", warna: "badge-menipis" },
  hilang: { ikon: "💤", warna: "badge-habis" },
};
const URUTAN_SEGMEN = Object.keys(SEGMEN);

const Pelanggan = ({ params }) => {
  const status = useMis(misApi.pelanggan, params);
  const [segmen, setSegmen] = useState("semua");

  return (
    <Muat status={status}>
      {(data) => {
        const r = data.ringkasan;
        const segmenUrut = [...data.segmen].sort(
          (a, b) => URUTAN_SEGMEN.indexOf(a.kode) - URUTAN_SEGMEN.indexOf(b.kode),
        );
        const daftar =
          segmen === "semua"
            ? data.pelanggan
            : segmen === "hubungi"
              ? data.perlu_dihubungi
              : data.pelanggan.filter((p) => p.segmen === segmen);

        return (
          <>
            <div className="row between gap-12 wrap">
              <PeriodeInfo periode={data.periode} banding={false} />
              <TombolEkspor href={misApi.urlEkspor("pelanggan", params)}>Unduh data pelanggan</TombolEkspor>
            </div>

            <div className="grid grid-4">
              <StatCard
                icon="👥"
                label="Pelanggan pernah belanja"
                value={angka(r.pelanggan_bertransaksi)}
                foot={`Rata-rata ${String(r.rata_frekuensi).replace(".", ",")}x belanja`}
              />
              <StatCard icon="🌱" tone="blue" label="Pelanggan baru (periode ini)" value={angka(r.pelanggan_baru)} />
              <StatCard
                icon="🔁"
                tone="green"
                label="Pelanggan kembali (periode ini)"
                value={angka(r.pelanggan_kembali)}
                foot={`${persen(r.rasio_kembali_persen)} dari pembeli periode ini`}
              />
              <StatCard
                icon="💎"
                tone="purple"
                label="Rata-rata nilai pelanggan"
                value={rupiah(r.rata_nilai_pelanggan)}
                foot="Total belanja seumur akun"
              />
            </div>

            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Segmentasi RFM</h3>
                  <p className="small muted">
                    Dinilai dari seluruh riwayat: kapan terakhir belanja, seberapa sering, dan seberapa
                    besar. Klik segmen untuk menyaring tabel.
                  </p>
                </div>
              </div>

              <div className="mis-segmen-grid">
                {segmenUrut.map((s) => (
                  <button
                    key={s.kode}
                    type="button"
                    className={`mis-segmen${segmen === s.kode ? " aktif" : ""}`}
                    onClick={() => setSegmen(segmen === s.kode ? "semua" : s.kode)}
                  >
                    <span className="mis-segmen-ikon">{SEGMEN[s.kode]?.ikon}</span>
                    <span className="bold small">{s.label}</span>
                    <span className="stat-value" style={{ fontSize: 22 }}>
                      {s.jumlah}
                    </span>
                    <span className="tiny muted">{rupiah(s.nilai)}</span>
                  </button>
                ))}
                {segmenUrut.length === 0 && (
                  <p className="small muted">Belum ada pelanggan yang bertransaksi.</p>
                )}
              </div>
            </div>

            <div className="card">
              <div className="card-head">
                <h3>Daftar pelanggan</h3>
                <div className="row gap-8 wrap">
                  <button
                    type="button"
                    className={segmen === "semua" ? "btn btn-sm" : "btn btn-sm btn-outline"}
                    onClick={() => setSegmen("semua")}
                  >
                    Semua
                  </button>
                  <button
                    type="button"
                    className={segmen === "hubungi" ? "btn btn-sm" : "btn btn-sm btn-outline"}
                    onClick={() => setSegmen("hubungi")}
                  >
                    Perlu dihubungi ({data.perlu_dihubungi.length})
                  </button>
                </div>
              </div>

              <div className="table-wrap">
                <table style={{ minWidth: 900 }}>
                  <thead>
                    <tr>
                      <th>Pelanggan</th>
                      <th>Segmen</th>
                      <th className="right">Frekuensi</th>
                      <th className="right">Total belanja</th>
                      <th className="right">Rata-rata</th>
                      <th>Terakhir belanja</th>
                      <th>Saran</th>
                    </tr>
                  </thead>
                  <tbody>
                    {daftar.map((p) => (
                      <tr key={p.id}>
                        <td>
                          <div className="strong">{p.nama}</div>
                          <div className="tiny muted">{p.email}</div>
                        </td>
                        <td>
                          <span className={`badge ${SEGMEN[p.segmen]?.warna ?? "badge-abu"}`}>
                            {SEGMEN[p.segmen]?.ikon} {p.segmen_label}
                          </span>
                        </td>
                        <td className="right">{p.frekuensi}x</td>
                        <td className="right">{rupiah(p.nilai)}</td>
                        <td className="right">{rupiah(p.rata_belanja)}</td>
                        <td>
                          {tanggal(p.terakhir)}
                          <div className="tiny muted">{p.hari_sejak} hari lalu</div>
                        </td>
                        <td className="small muted" style={{ maxWidth: 260 }}>
                          {p.saran}
                        </td>
                      </tr>
                    ))}
                    {daftar.length === 0 && (
                      <tr>
                        <td colSpan={7} className="center muted">
                          Tidak ada pelanggan di kelompok ini.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Pelanggan;
