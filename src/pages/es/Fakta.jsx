import React, { useState } from "react";
import { esApi } from "../../api/client";
import { Kosong, MeterCf, Muat, PenjelasanModel } from "./komponen";
import { LAPISAN, useEs } from "./esUtil";

/**
 * Basis fakta: semua yang dibaca sistem pakar dari sistem lain, dikelompokkan
 * menurut asalnya. Halaman ini yang membuktikan sistem pakar benar-benar
 * terhubung ke TPS, OAS, KMS, MIS, dan DSS, bukan sekadar daftar aturan.
 */

const BarisFakta = ({ f }) => {
  const [buka, setBuka] = useState(false);
  const adaRincian = f.rincian && f.rincian.length > 0;

  return (
    <div className={`es-fakta${f.ada ? " ada" : ""}`}>
      <div className="row between gap-12 wrap">
        <div style={{ flex: 1, minWidth: 220 }}>
          <div className="row gap-8 wrap">
            <span className="tiny muted">{f.kode}</span>
            <b className="small">{f.nama}</b>
          </div>
          <div className="tiny muted mt-8">{f.bukti}</div>
        </div>
        <div style={{ minWidth: 170 }}>
          {f.ada ? (
            <MeterCf cf={f.cf} />
          ) : (
            <span className="badge badge-aman">Tidak terdeteksi</span>
          )}
        </div>
      </div>

      {adaRincian && (
        <>
          <button type="button" className="link-btn tiny mt-8" onClick={() => setBuka((v) => !v)}>
            {buka ? "Sembunyikan rincian" : `Lihat ${f.rincian.length} rincian`}
          </button>
          {buka && (
            <ul className="es-rincian">
              {f.rincian.map((r) => (
                <li key={r}>{r}</li>
              ))}
            </ul>
          )}
        </>
      )}
    </div>
  );
};

const Fakta = ({ params }) => {
  const status = useEs(esApi.fakta, params);
  const [hanyaAda, setHanyaAda] = useState(false);

  return (
    <Muat status={status} pesan="Membaca fakta dari kelima sistem...">
      {(data) => {
        const fakta = hanyaAda ? data.fakta.filter((f) => f.ada) : data.fakta;

        return (
          <>
            <PenjelasanModel ikon="🔗" judul="Dari mana fakta ini">
              Setiap gejala dibaca langsung dari tabel dan model di sistem lain. Angka keyakinan
              (CF) naik sesuai seberapa parah gejalanya, misalnya makin banyak produk habis makin
              tinggi CF-nya. Gejala yang tidak terdeteksi tidak ikut menyalakan aturan.
            </PenjelasanModel>

            <div className="row between gap-12 wrap">
              <span className="small muted">
                {data.ringkasan.gejala_terdeteksi} dari {data.ringkasan.gejala_diperiksa} gejala
                terdeteksi · periode {data.periode.dari} s.d. {data.periode.sampai}
              </span>
              <label className="row gap-8 small">
                <input type="checkbox" checked={hanyaAda} onChange={(e) => setHanyaAda(e.target.checked)} />
                Hanya yang terdeteksi
              </label>
            </div>

            {LAPISAN.filter((l) => l.kode !== "TANYA").map((l) => {
              const isi = fakta.filter((f) => f.lapisan === l.kode);
              const menyala = data.fakta.filter((f) => f.lapisan === l.kode && f.ada).length;

              return (
                <section key={l.kode} className="card">
                  <div className="row between gap-12 wrap mb-16">
                    <div className="row gap-12">
                      <span style={{ fontSize: 24 }}>{l.ikon}</span>
                      <div>
                        <h3>
                          {l.kode} · {l.nama}
                        </h3>
                        <p className="tiny muted mt-8">{l.arti}</p>
                      </div>
                    </div>
                    <span className={`badge ${menyala ? "badge-menipis" : "badge-aman"}`}>
                      {menyala} gejala menyala
                    </span>
                  </div>

                  {isi.length ? (
                    <div className="stack gap-8">
                      {isi.map((f) => (
                        <BarisFakta key={f.kode} f={f} />
                      ))}
                    </div>
                  ) : (
                    <Kosong>Tidak ada gejala terdeteksi dari lapisan ini.</Kosong>
                  )}
                </section>
              );
            })}
          </>
        );
      }}
    </Muat>
  );
};

export default Fakta;
