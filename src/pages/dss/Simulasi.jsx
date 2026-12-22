import React, { useState } from "react";
import { dssApi } from "../../api/client";
import { StatCard } from "../../components/ui";
import { rupiah } from "../../utils/format";
import { AngkaBesar, Kosong, Muat, PenjelasanModel } from "./komponen";
import { desimal, persenBertanda, rupiahBertanda, useDss } from "./dssUtil";

/**
 * Simulasi harga (what-if).
 *
 * Selain mencoba beberapa pilihan perubahan harga, titik laba tertinggi
 * dihitung langsung dari rumusnya. Tanpa itu jawabannya cuma "terbaik di
 * antara yang dicoba", yang menyesatkan kalau pilihan terbaik kebetulan
 * jatuh di ujung daftar.
 */

const Simulasi = ({ params }) => {
  const [produk, setProduk] = useState("");
  const [elastisitas, setElastisitas] = useState("");
  const [draftElastisitas, setDraftElastisitas] = useState("");

  const status = useDss(dssApi.simulasi, {
    ...params,
    produk: produk || undefined,
    elastisitas: elastisitas || undefined,
  });

  // Daftar produk diambil dari endpoint peramalan, yang memang menyediakannya.
  const daftar = useDss(dssApi.peramalan, { ...params, maju: 1 });

  const terapkanElastisitas = (e) => {
    e.preventDefault();
    setElastisitas(draftElastisitas);
  };

  return (
    <Muat status={status} pesan="Menjalankan simulasi harga...">
      {(data) => {
        const d = data.dasar;
        const optimal = data.optimal;
        const sekarang = data.sekarang;

        return (
          <>
            <PenjelasanModel ikon="💸" judul="Cara simulasi ini bekerja">
              {data.penjelasan_model}
            </PenjelasanModel>

            <div className="card">
              <div className="row between gap-12 wrap">
                <label className="field" style={{ margin: 0, minWidth: 260 }}>
                  <span>Produk yang disimulasikan</span>
                  <select value={produk} onChange={(e) => setProduk(e.target.value)}>
                    <option value="">Seluruh katalog (rata-rata tertimbang)</option>
                    {(daftar.data?.daftar_produk ?? []).map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.nama}
                      </option>
                    ))}
                  </select>
                </label>

                <form className="row gap-8 wrap" onSubmit={terapkanElastisitas}>
                  <label className="field" style={{ margin: 0, maxWidth: 190 }}>
                    <span>Elastisitas harga</span>
                    <input
                      type="number"
                      step="0.1"
                      max="0"
                      value={draftElastisitas}
                      onChange={(e) => setDraftElastisitas(e.target.value)}
                      placeholder={String(d.elastisitas)}
                    />
                    <span className="tiny muted">
                      Harga naik 1% membuat permintaan turun segini persen. Harus negatif.
                    </span>
                  </label>
                  <button type="submit" className="btn btn-sm" style={{ alignSelf: "flex-start", marginTop: 22 }}>
                    Terapkan
                  </button>
                </form>
              </div>
            </div>

            <div className="grid grid-4">
              <StatCard
                icon="🏷️"
                label="Harga sekarang"
                value={rupiah(d.harga)}
                foot={`modal ${rupiah(d.harga_modal)} · ${desimal(d.volume)} unit terjual`}
              />
              <StatCard
                icon="💰"
                tone="blue"
                label="Laba pada harga sekarang"
                value={rupiah(sekarang?.laba_baru ?? 0)}
                foot={`margin ${desimal(sekarang?.margin_baru_persen)}%`}
              />
              {optimal ? (
                <>
                  <StatCard
                    icon="🎯"
                    tone="green"
                    label="Harga paling menguntungkan"
                    value={rupiah(optimal.harga_baru)}
                    foot={`ubah ${persenBertanda(optimal.persen_ubah_harga)} dari sekarang`}
                  />
                  <StatCard
                    icon="📈"
                    tone="purple"
                    label="Tambahan laba"
                    value={rupiahBertanda(optimal.laba_baru - (sekarang?.laba_baru ?? 0))}
                    foot={`volume jadi ${desimal(optimal.volume_baru)} unit`}
                  />
                </>
              ) : (
                <StatCard icon="🎯" label="Titik optimum" value="-" foot="Tidak bisa dihitung" />
              )}
            </div>

            {optimal && (
              <div className="card">
                <div className="card-head">
                  <h3>Rekomendasi</h3>
                </div>
                <div className="row gap-24 wrap" style={{ alignItems: "flex-start" }}>
                  <AngkaBesar
                    label="Ubah harga sebesar"
                    nilai={persenBertanda(optimal.persen_ubah_harga)}
                    nada="brand"
                  />
                  <AngkaBesar label="Harga baru" nilai={rupiah(optimal.harga_baru)} nada="green" />
                  <AngkaBesar
                    label="Perkiraan volume"
                    nilai={`${desimal(optimal.volume_baru)} unit`}
                    nada="blue"
                  />
                  <AngkaBesar
                    label="Perkiraan laba"
                    nilai={rupiah(optimal.laba_baru)}
                    nada="purple"
                  />
                </div>
                <p className="small muted mt-16" style={{ maxWidth: "76ch", lineHeight: 1.8 }}>
                  {data.saran}
                </p>
              </div>
            )}

            <div className="card">
              <div className="card-head">
                <h3>Perbandingan pilihan harga</h3>
              </div>
              <p className="small muted mb-16">
                Tiap baris memperkirakan apa yang terjadi kalau harga diubah sebesar itu.
                Volume ikut bergerak mengikuti elastisitas.
              </p>

              {data.skenario.length === 0 ? (
                <Kosong />
              ) : (
                <div className="table-wrap">
                  <table style={{ minWidth: 860 }}>
                    <thead>
                      <tr>
                        <th className="right">Ubah harga</th>
                        <th className="right">Harga baru</th>
                        <th className="right">Perkiraan volume</th>
                        <th className="right">Omzet</th>
                        <th className="right">Laba</th>
                        <th className="right">Selisih laba</th>
                        <th />
                      </tr>
                    </thead>
                    <tbody>
                      {data.skenario.map((s) => {
                        const kini = Math.abs(s.persen_ubah_harga) < 0.001;
                        const terbaik =
                          data.terbaik && s.persen_ubah_harga === data.terbaik.persen_ubah_harga;

                        return (
                          <tr
                            key={s.persen_ubah_harga}
                            className={
                              kini
                                ? "dss-baris-sekarang"
                                : terbaik
                                  ? "dss-baris-terbaik"
                                  : undefined
                            }
                          >
                            <td className="right bold">{persenBertanda(s.persen_ubah_harga)}</td>
                            <td className="right">{rupiah(s.harga_baru)}</td>
                            <td className="right">
                              {desimal(s.volume_baru)}
                              <div className="tiny muted">
                                {persenBertanda(s.persen_ubah_volume)}
                              </div>
                            </td>
                            <td className="right">{rupiah(s.omzet_baru)}</td>
                            <td className="right bold">{rupiah(s.laba_baru)}</td>
                            <td
                              className="right"
                              style={{
                                color:
                                  s.selisih_laba > 0
                                    ? "var(--green)"
                                    : s.selisih_laba < 0
                                      ? "var(--red)"
                                      : undefined,
                              }}
                            >
                              {rupiahBertanda(s.selisih_laba)}
                            </td>
                            <td>
                              {kini && <span className="dss-tanda sekarang">sekarang</span>}
                              {!kini && terbaik && (
                                <span className="dss-tanda terbaik">terbaik di daftar</span>
                              )}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}

              {data.mentok_di_ujung && (
                <p className="alert alert-error mt-16" style={{ lineHeight: 1.75 }}>
                  Pilihan terbaik di daftar ini jatuh tepat di ujung rentang yang diuji.
                  Artinya daftarnya kependekan, bukan berarti makin naik makin untung
                  tanpa batas. Pakai angka titik optimum di atas, yang dihitung langsung
                  dari rumusnya.
                </p>
              )}
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Simulasi;
