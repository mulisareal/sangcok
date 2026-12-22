import React from "react";
import { eisApi } from "../../api/client";
import { LABEL_METODE, rupiah, rupiahSingkat } from "../../utils/format";
import { Delta, Muat } from "./komponen";
import { angka, persen, useEis } from "./eisUtil";

/**
 * Penelusuran (drill-down): dari total satu bulan turun ke kategori,
 * lalu ke produk di dalam kategori itu. Bisa juga dilihat per metode
 * bayar atau per pelanggan.
 */

const DIMENSI = [
  { kunci: "kategori", label: "Kategori", ikon: "🗂️" },
  { kunci: "produk", label: "Produk", ikon: "🍌" },
  { kunci: "metode", label: "Metode bayar", ikon: "💳" },
  { kunci: "pelanggan", label: "Pelanggan", ikon: "👤" },
];

const namaBaris = (dimensi, b) => (dimensi === "metode" ? (LABEL_METODE[b.nama] ?? b.nama) : b.nama);

const Telusur = ({ bulan, dimensi, kategori, ubah }) => {
  const params = { bulan, dimensi, ...(kategori !== "" ? { kategori } : {}) };
  const status = useEis(eisApi.telusur, params);

  return (
    <Muat status={status} pesan="Membuka rincian...">
      {(data) => {
        const maks = Math.max(...data.baris.map((b) => b.omzet), 1);

        return (
          <>
            <div className="card mis-filter">
              <div className="row between gap-12 wrap">
                <div className="row gap-8 wrap">
                  <label className="small muted" htmlFor="eis-bulan">
                    Bulan
                  </label>
                  <select
                    id="eis-bulan"
                    className="input"
                    style={{ width: "auto" }}
                    value={data.periode.bulan}
                    onChange={(e) => ubah({ bulan: e.target.value })}
                  >
                    {data.daftar_bulan.map((b) => (
                      <option key={b.bulan} value={b.bulan}>
                        {b.label}
                      </option>
                    ))}
                    {!data.daftar_bulan.some((b) => b.bulan === data.periode.bulan) && (
                      <option value={data.periode.bulan}>{data.periode.label}</option>
                    )}
                  </select>
                </div>

                <div className="mis-periode" role="group" aria-label="Telusuri berdasarkan">
                  {DIMENSI.map((d) => (
                    <button
                      key={d.kunci}
                      type="button"
                      className={dimensi === d.kunci ? "aktif" : ""}
                      onClick={() => ubah({ dimensi: d.kunci, kategori: "" })}
                    >
                      {d.ikon} {d.label}
                    </button>
                  ))}
                </div>
              </div>
            </div>

            {/* ------------------------------------- jejak telusur */}
            <nav className="eis-jejak small" aria-label="Jejak penelusuran">
              <button type="button" className="link-btn" onClick={() => ubah({ dimensi: "kategori", kategori: "" })}>
                {data.periode.label}
              </button>
              <span className="muted">›</span>
              {data.kategori ? (
                <>
                  <button type="button" className="link-btn" onClick={() => ubah({ dimensi: "kategori", kategori: "" })}>
                    Semua kategori
                  </button>
                  <span className="muted">›</span>
                  <strong>{data.kategori.nama}</strong>
                </>
              ) : (
                <strong>Per {DIMENSI.find((d) => d.kunci === data.dimensi)?.label.toLowerCase()}</strong>
              )}
            </nav>

            {/* -------------------------------------------- total */}
            <div className="grid grid-3">
              <div className="card eis-ytd">
                <div className="stat-label">Penjualan produk</div>
                <div className="eis-kpi-nilai">{rupiahSingkat(data.total.omzet)}</div>
                <div className="row gap-8 wrap tiny">
                  <span className="muted">vs {rupiahSingkat(data.total.delta.sebelum)} bulan sebelumnya</span>
                  <Delta delta={data.total.delta} />
                </div>
              </div>
              <div className="card eis-ytd">
                <div className="stat-label">Laba kotor</div>
                <div className="eis-kpi-nilai">{rupiahSingkat(data.total.laba)}</div>
                <div className="tiny muted">
                  margin {persen(data.total.omzet > 0 ? Math.round((data.total.laba / data.total.omzet) * 1000) / 10 : null)}
                </div>
              </div>
              <div className="card eis-ytd">
                <div className="stat-label">Unit terjual</div>
                <div className="eis-kpi-nilai">{angka(data.total.qty)}</div>
                <div className="tiny muted">
                  {data.periode.from} s/d {data.periode.to}
                </div>
              </div>
            </div>

            {/* -------------------------------------------- baris */}
            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Sumbangan tiap {DIMENSI.find((d) => d.kunci === data.dimensi)?.label.toLowerCase()}</h3>
                  <p className="small muted">
                    Dibanding {data.periode.banding_from} s/d {data.periode.banding_to}.
                    {data.dimensi === "kategori" && " Klik kategori untuk melihat produk di dalamnya."}
                  </p>
                </div>
              </div>

              {data.baris.length === 0 ? (
                <p className="small muted">Belum ada penjualan pada bulan ini.</p>
              ) : (
                <div className="table-wrap">
                  <table className="eis-tabel" style={{ minWidth: 680 }}>
                    <thead>
                      <tr>
                        <th>{DIMENSI.find((d) => d.kunci === data.dimensi)?.label}</th>
                        <th style={{ width: "28%" }}>Porsi omzet</th>
                        <th className="right">Omzet</th>
                        <th className="right">Perubahan</th>
                        <th className="right">Margin</th>
                        <th className="right">Unit</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.baris.map((b) => (
                        <tr
                          key={b.kunci}
                          className={b.bisa_dibuka ? "eis-baris-buka" : ""}
                          onClick={b.bisa_dibuka ? () => ubah({ dimensi: "produk", kategori: b.kunci }) : undefined}
                        >
                          <td className="strong">
                            {b.ikon ? `${b.ikon} ` : ""}
                            {namaBaris(data.dimensi, b)}
                            {b.keterangan && <div className="tiny muted">{b.keterangan}</div>}
                            {b.omzet === 0 && <div className="tiny eis-teks-merah">tidak terjual bulan ini</div>}
                          </td>
                          <td>
                            <div className="eis-porsi">
                              <span style={{ width: `${(b.omzet / maks) * 100}%` }} />
                            </div>
                            <span className="tiny muted">{persen(b.porsi)}</span>
                          </td>
                          <td className="right">{rupiah(b.omzet)}</td>
                          <td className="right">
                            <Delta delta={b.delta} />
                          </td>
                          <td className="right">{persen(b.margin_persen)}</td>
                          <td className="right">
                            {angka(b.qty)}
                            {b.bisa_dibuka && <span className="muted"> ›</span>}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}

              {data.dimensi === "pelanggan" && data.jumlah_baris > data.baris.length && (
                <p className="tiny muted mt-8">
                  Menampilkan 15 pelanggan teratas dari {data.jumlah_baris}.
                </p>
              )}
              <p className="tiny muted mt-8">
                Penjualan di sini dihitung dari harga produk tanpa ongkos kirim, jadi bisa sedikit
                berbeda dari omzet di Kokpit.
              </p>
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Telusur;
