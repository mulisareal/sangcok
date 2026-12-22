import React, { useState } from "react";
import { dssApi } from "../../api/client";
import { StatCard } from "../../components/ui";
import { tanggal } from "../../utils/format";
import { GrafikRamalan, Kosong, Muat, PenjelasanModel, PeringatanDataBasi } from "./komponen";
import { ARTI_UKURAN, angka, desimal, persen, useDss } from "./dssUtil";

/**
 * Peramalan permintaan.
 *
 * Lima metode dijalankan berdampingan dan diuji ulang ke belakang, lalu
 * yang kesalahannya paling kecil dipakai untuk proyeksi. Tabel
 * perbandingannya sengaja ditampilkan supaya pembaca bisa menilai sendiri
 * seberapa bisa dipercaya ramalannya, bukan cuma menerima satu angka.
 */

const HORIZON = [7, 14, 30];

const Peramalan = ({ params }) => {
  const [produk, setProduk] = useState("");
  const [maju, setMaju] = useState(7);

  const status = useDss(dssApi.peramalan, { ...params, produk: produk || undefined, maju });

  return (
    <Muat status={status} pesan="Menghitung dan membandingkan metode peramalan...">
      {(data) => {
        const p = data.peramalan;

        return (
          <>
            <PeringatanDataBasi kesegaran={data.kesegaran} />

            <PenjelasanModel ikon="📉" judul="Cara ramalan ini dibuat">
              Lima metode dijalankan berdampingan, lalu masing-masing <b>diuji ulang ke
              belakang</b>: diberi data lama saja, ramalannya dibandingkan dengan yang
              benar-benar terjadi. Metode yang paling kecil kesalahannya dipakai untuk
              proyeksi. Model ini mengikuti pola masa lalu, jadi kejadian yang belum
              pernah ada di data seperti promosi besar atau musim liburan tidak akan
              tertangkap.
            </PenjelasanModel>

            <div className="card">
              <div className="row between gap-12 wrap">
                <label className="field" style={{ margin: 0, minWidth: 260 }}>
                  <span>Produk yang diramal</span>
                  <select value={produk} onChange={(e) => setProduk(e.target.value)}>
                    <option value="">Semua produk digabung</option>
                    {data.daftar_produk.map((d) => (
                      <option key={d.id} value={d.id}>
                        {d.nama}
                      </option>
                    ))}
                  </select>
                </label>

                <div>
                  <span className="tiny muted">Diramal berapa hari ke depan</span>
                  <div className="row gap-8 mt-8">
                    {HORIZON.map((h) => (
                      <button
                        key={h}
                        type="button"
                        className={`btn btn-sm ${maju === h ? "" : "btn-outline"}`}
                        onClick={() => setMaju(h)}
                      >
                        {h} hari
                      </button>
                    ))}
                  </div>
                </div>
              </div>
            </div>

            {!p.cukup_data ? (
              <div className="card">
                <Kosong>{p.pesan}</Kosong>
              </div>
            ) : (
              <>
                <div className="grid grid-4">
                  <StatCard
                    icon="🔮"
                    label={`Perkiraan ${maju} hari ke depan`}
                    value={`${angka(Math.round(p.total_proyeksi))} unit`}
                    foot={`${desimal(p.terpilih.ramalan_harian)} unit per hari`}
                  />
                  <StatCard
                    icon="🏅"
                    tone="green"
                    label="Metode terpilih"
                    value={p.terpilih.nama.split("(")[0].trim()}
                    foot="Kesalahan paling kecil saat diuji ulang"
                  />
                  <StatCard
                    icon="🎯"
                    tone="blue"
                    label="Rata-rata meleset"
                    value={`${desimal(p.terpilih.ketepatan.mae)} unit`}
                    foot={
                      p.terpilih.ketepatan.mape !== null
                        ? `atau sekitar ${persen(p.terpilih.ketepatan.mape)}`
                        : "per hari"
                    }
                  />
                  <StatCard
                    icon="🧾"
                    label="Dasar perhitungan"
                    value={`${p.titik_data} hari`}
                    foot={`diuji ulang pada ${p.titik_diuji} titik`}
                  />
                </div>

                <div className="card">
                  <div className="card-head">
                    <h3>
                      Penjualan {data.produk.nama.toLowerCase()} dan ramalannya
                    </h3>
                  </div>
                  <GrafikRamalan riwayat={data.riwayat} proyeksi={p.proyeksi} />
                </div>

                <div className="card">
                  <div className="card-head">
                    <h3>Perbandingan kelima metode</h3>
                  </div>
                  <p className="small muted mb-16">
                    Baris bertanda adalah yang dipakai. Kolom MAE, MAPE, dan RMSE
                    mengukur seberapa jauh ramalan meleset saat diuji ulang pada data
                    yang sudah ada.
                  </p>

                  <div className="table-wrap">
                    <table style={{ minWidth: 720 }}>
                      <thead>
                        <tr>
                          <th>Metode</th>
                          <th className="right" title={ARTI_UKURAN.mae}>
                            MAE
                          </th>
                          <th className="right" title={ARTI_UKURAN.mape}>
                            MAPE
                          </th>
                          <th className="right" title={ARTI_UKURAN.rmse}>
                            RMSE
                          </th>
                          <th className="right">Ramalan/hari</th>
                        </tr>
                      </thead>
                      <tbody>
                        {p.metode.map((m) => {
                          const terpilih = m.kode === p.terpilih.kode;
                          return (
                            <tr key={m.kode} className={terpilih ? "dss-baris-terbaik" : undefined}>
                              <td>
                                <div className="row gap-8 wrap">
                                  <span className="strong">{m.nama}</span>
                                  {terpilih && <span className="dss-tanda terbaik">dipakai</span>}
                                </div>
                                <div className="tiny muted mt-8" style={{ maxWidth: "52ch" }}>
                                  {m.penjelasan}
                                </div>
                              </td>
                              <td className="right">{desimal(m.ketepatan.mae)}</td>
                              <td className="right">{persen(m.ketepatan.mape)}</td>
                              <td className="right">{desimal(m.ketepatan.rmse)}</td>
                              <td className="right bold">{desimal(m.ramalan_harian)}</td>
                            </tr>
                          );
                        })}
                      </tbody>
                    </table>
                  </div>
                </div>

                <div className="card">
                  <div className="card-head">
                    <h3>Rincian proyeksi harian</h3>
                  </div>
                  <div className="table-wrap">
                    <table style={{ minWidth: 420 }}>
                      <thead>
                        <tr>
                          <th>Hari ke</th>
                          <th>Tanggal</th>
                          <th className="right">Perkiraan terjual</th>
                        </tr>
                      </thead>
                      <tbody>
                        {p.proyeksi.map((x) => (
                          <tr key={x.tanggal}>
                            <td className="muted">{x.hari_ke}</td>
                            <td>{tanggal(x.tanggal)}</td>
                            <td className="right bold">{desimal(x.ramalan)} unit</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              </>
            )}
          </>
        );
      }}
    </Muat>
  );
};

export default Peramalan;
