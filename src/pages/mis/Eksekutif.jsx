import React from "react";
import { misApi } from "../../api/client";
import { rupiah } from "../../utils/format";
import { Delta, KpiCard, Muat, PeriodeInfo } from "./komponen";
import { angka, persen, useMis } from "./misUtil";

const KPI = [
  { kunci: "omzet", ikon: "💰", tone: "brand" },
  { kunci: "laba_kotor", ikon: "📈", tone: "green" },
  { kunci: "jumlah_order", ikon: "🧾", tone: "blue" },
  { kunci: "rata_rata_order", ikon: "🛒", tone: "purple" },
  { kunci: "margin_persen", ikon: "➗", tone: "green" },
  { kunci: "produk_terjual", ikon: "🍱", tone: "amber" },
  { kunci: "pelanggan_baru", ikon: "🙋", tone: "blue" },
  { kunci: "rasio_batal", ikon: "🚫", tone: "red" },
];

/* Baris tabel perbandingan: angka mentah periode ini lawan periode lalu. */
const BANDING = [
  { kunci: "omzet", label: "Omzet", rupiah: true },
  { kunci: "laba_kotor", label: "Laba kotor", rupiah: true },
  { kunci: "ongkir", label: "Ongkos kirim terkumpul", rupiah: true },
  { kunci: "jumlah_order", label: "Pesanan sah" },
  { kunci: "produk_terjual", label: "Produk terjual" },
  { kunci: "pelanggan", label: "Pelanggan bertransaksi" },
  { kunci: "order_batal", label: "Pesanan batal", naikBuruk: true },
  { kunci: "nilai_batal", label: "Nilai pesanan batal", rupiah: true, naikBuruk: true },
];

const deltaLokal = (kini, lalu, naikBuruk) => {
  const selisih = kini - lalu;
  const arah = selisih > 0 ? "naik" : selisih < 0 ? "turun" : "tetap";
  return {
    sebelum: lalu,
    selisih,
    persen: lalu > 0 ? Math.round((selisih / lalu) * 1000) / 10 : null,
    arah,
    baik: arah === "tetap" ? null : (arah === "naik") !== Boolean(naikBuruk),
  };
};

const Eksekutif = ({ params, pindahTab }) => {
  const status = useMis(misApi.eksekutif, params);
  const alarm = useMis(misApi.peringatan, params);

  return (
    <Muat status={status}>
      {(data) => (
        <>
          <div className="row between gap-12 wrap">
            <PeriodeInfo periode={data.periode} />
            {alarm.data && (
              <button
                type="button"
                className={`mis-status mis-status-${
                  alarm.data.ringkasan.kritis > 0
                    ? "kritis"
                    : alarm.data.ringkasan.perhatian > 0
                      ? "perhatian"
                      : "aman"
                }`}
                onClick={() => pindahTab("peringatan")}
              >
                {alarm.data.ringkasan.kritis > 0 ? "🔴" : alarm.data.ringkasan.perhatian > 0 ? "🟠" : "🟢"}{" "}
                Kondisi: {alarm.data.ringkasan.status_umum}
                {alarm.data.ringkasan.total > 0 && ` · ${alarm.data.ringkasan.total} peringatan →`}
              </button>
            )}
          </div>

          <div className="grid grid-4">
            {KPI.map((k) => (
              <KpiCard key={k.kunci} kpi={data.kpi[k.kunci]} icon={k.ikon} tone={k.tone} />
            ))}
          </div>

          {!data.target && (
            <div className="alert alert-info row between gap-12 wrap">
              <span>
                Belum ada target untuk bulan ini, jadi pencapaian belum bisa dinilai. Laporan hanya
                membandingkan dengan periode sebelumnya.
              </span>
              <button type="button" className="btn btn-sm" onClick={() => pindahTab("target")}>
                Tetapkan target
              </button>
            </div>
          )}

          <div className="grid grid-main">
            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Periode ini lawan periode lalu</h3>
                  <p className="small muted">Rentang pembanding selalu sama panjang.</p>
                </div>
              </div>

              <div className="table-wrap">
                <table style={{ minWidth: 520 }}>
                  <thead>
                    <tr>
                      <th>Ukuran</th>
                      <th className="right">Periode ini</th>
                      <th className="right">Periode lalu</th>
                      <th className="right">Perubahan</th>
                    </tr>
                  </thead>
                  <tbody>
                    {BANDING.map((b) => {
                      const kini = data.ringkasan[b.kunci];
                      const lalu = data.pembanding[b.kunci];
                      const tampil = b.rupiah ? rupiah : angka;
                      return (
                        <tr key={b.kunci}>
                          <td className="strong">{b.label}</td>
                          <td className="right">{tampil(kini)}</td>
                          <td className="right muted">{tampil(lalu)}</td>
                          <td className="right">
                            <Delta delta={deltaLokal(kini, lalu, b.naikBuruk)} />
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>

            <div className="card">
              <div className="card-head">
                <h3>Perlu perhatian</h3>
                <button type="button" className="link-btn" onClick={() => pindahTab("peringatan")}>
                  Lihat semua
                </button>
              </div>

              {alarm.memuat && <p className="small muted">Memeriksa...</p>}
              {alarm.data && alarm.data.peringatan.length === 0 && (
                <p className="small muted">Tidak ada yang menyimpang. Semua terkendali. 👍</p>
              )}
              <div className="stack gap-12">
                {alarm.data?.peringatan.slice(0, 4).map((p) => (
                  <div key={p.kode} className={`mis-alert-mini ${p.tingkat}`}>
                    <div className="bold small">{p.judul}</div>
                    <div className="tiny muted mt-8">{p.saran}</div>
                  </div>
                ))}
              </div>

              {data.target && (
                <div className="mt-24">
                  <h4 className="small bold mb-8">Target {data.target.periode}</h4>
                  <div className="stack gap-4 small">
                    <div className="row between">
                      <span className="muted">Omzet</span>
                      <span>{rupiah(data.target.target_omzet)}</span>
                    </div>
                    <div className="row between">
                      <span className="muted">Laba kotor</span>
                      <span>{rupiah(data.target.target_laba)}</span>
                    </div>
                    <div className="row between">
                      <span className="muted">Pesanan</span>
                      <span>{angka(data.target.target_order)}</span>
                    </div>
                    <div className="row between">
                      <span className="muted">Pelanggan baru</span>
                      <span>{angka(data.target.target_pelanggan_baru)}</span>
                    </div>
                    {data.target.catatan && (
                      <p className="tiny muted mt-8">“{data.target.catatan}”</p>
                    )}
                  </div>
                </div>
              )}

              <p className="tiny muted mt-16">
                Margin kotor periode ini {persen(data.ringkasan.margin_persen)}.
              </p>
            </div>
          </div>
        </>
      )}
    </Muat>
  );
};

export default Eksekutif;
