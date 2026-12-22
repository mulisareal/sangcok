import React, { useState } from "react";
import { esApi } from "../../api/client";
import { Modal } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { LencanaLapisan, LencanaTingkat, Kosong, Muat, PenjelasanModel } from "./komponen";
import { LAPISAN, desimalCf, useEs } from "./esUtil";

/**
 * Basis pengetahuan: gejala, diagnosa, dan aturan JIKA-MAKA.
 *
 * Semua peran boleh melihat supaya cara sistem berpikir tidak jadi kotak
 * hitam. Menambah, mengubah, dan menghapus aturan hanya untuk admin, dan
 * tombolnya mengikuti `boleh_ubah_aturan` dari server.
 */

const BAGIAN = [
  { kunci: "aturan", label: "Aturan" },
  { kunci: "diagnosa", label: "Diagnosa" },
  { kunci: "gejala", label: "Gejala" },
];

const FORM_KOSONG = { kode_diagnosa: "", kode_gejala: "", cf_pakar: 0.6, catatan: "" };

/* ------------------------------------------------------- form aturan */

const FormAturan = ({ basis, awal, tutup, tersimpan }) => {
  const { toast } = useApp();
  const [form, setForm] = useState(awal ?? FORM_KOSONG);
  const [menyimpan, setMenyimpan] = useState(false);
  const ubah = (e) => setForm((f) => ({ ...f, [e.target.name]: e.target.value }));

  const simpan = async (e) => {
    e.preventDefault();
    setMenyimpan(true);
    try {
      const res = await esApi.simpanAturan({ ...form, cf_pakar: Number(form.cf_pakar) });
      toast(res.message, "success");
      tersimpan();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMenyimpan(false);
    }
  };

  return (
    <Modal
      judul={awal ? "Ubah aturan" : "Tambah aturan"}
      deskripsi="JIKA gejala terjadi MAKA diagnosa, dengan bobot keyakinan pakar (CF)."
      onClose={tutup}
    >
      <form className="stack gap-16" onSubmit={simpan}>
        <label className="field">
          <span>JIKA gejala</span>
          <select name="kode_gejala" value={form.kode_gejala} onChange={ubah} required disabled={Boolean(awal)}>
            <option value="">Pilih gejala</option>
            {LAPISAN.map((l) => (
              <optgroup key={l.kode} label={`${l.ikon} ${l.kode} · ${l.label}`}>
                {basis.gejala
                  .filter((g) => g.lapisan === l.kode)
                  .map((g) => (
                    <option key={g.kode} value={g.kode}>
                      {g.kode} · {g.nama}
                    </option>
                  ))}
              </optgroup>
            ))}
          </select>
        </label>

        <label className="field">
          <span>MAKA diagnosa</span>
          <select name="kode_diagnosa" value={form.kode_diagnosa} onChange={ubah} required disabled={Boolean(awal)}>
            <option value="">Pilih diagnosa</option>
            {basis.diagnosa.map((d) => (
              <option key={d.kode} value={d.kode}>
                {d.kode} · {d.nama}
              </option>
            ))}
          </select>
        </label>

        <label className="field">
          <span>CF pakar: {desimalCf(form.cf_pakar)}</span>
          <input
            type="range"
            name="cf_pakar"
            min="0.05"
            max="1"
            step="0.05"
            value={form.cf_pakar}
            onChange={ubah}
          />
          <span className="tiny muted">
            0,2 lemah · 0,5 sedang · 0,8 kuat · 1 pasti. Seberapa yakin pakar bahwa gejala ini
            menunjukkan diagnosa tersebut.
          </span>
        </label>

        <label className="field">
          <span>Catatan pakar</span>
          <textarea name="catatan" rows={3} value={form.catatan ?? ""} onChange={ubah} placeholder="Kenapa bobotnya segini?" />
        </label>

        <div className="row gap-8" style={{ justifyContent: "flex-end" }}>
          <button type="button" className="btn btn-outline" onClick={tutup}>
            Batal
          </button>
          <button type="submit" className="btn" disabled={menyimpan}>
            {menyimpan ? "Menyimpan..." : "Simpan aturan"}
          </button>
        </div>
      </form>
    </Modal>
  );
};

/* ------------------------------------------------- modal penjelasan */

const ModalJelaskan = ({ kode, tutup }) => {
  const status = useEs(esApi.jelaskan, kode);

  return (
    <Modal judul="Penjelasan diagnosa" onClose={tutup} lebar>
      <Muat status={status} pesan="Memuat aturan...">
        {(data) => (
          <div className="stack gap-16">
            <div>
              <LencanaTingkat tingkat={data.diagnosa.tingkat} />
              <h3 className="mt-8">{data.diagnosa.nama}</h3>
              <p className="small muted mt-8" style={{ lineHeight: 1.75 }}>
                {data.diagnosa.penjelasan}
              </p>
            </div>
            {data.aturan.length ? (
              <ul className="es-bunyi">
                {data.aturan.map((a) => (
                  <li key={a.kode_gejala}>
                    <code>{a.bunyi}</code>
                    {a.catatan && <div className="tiny muted mt-8">{a.catatan}</div>}
                  </li>
                ))}
              </ul>
            ) : (
              <Kosong>Belum ada aturan untuk diagnosa ini.</Kosong>
            )}
          </div>
        )}
      </Muat>
    </Modal>
  );
};

/* ------------------------------------------------------------ halaman */

const Basis = () => {
  const { toast } = useApp();
  const status = useEs(esApi.basis);
  const [bagian, setBagian] = useState("aturan");
  const [form, setForm] = useState(null); // null | "baru" | baris aturan
  const [jelaskan, setJelaskan] = useState("");

  const hapus = async (a) => {
    if (!window.confirm(`Hapus aturan ${a.kode_gejala} → ${a.kode_diagnosa}?`)) return;
    try {
      const res = await esApi.hapusAturan(a.id);
      toast(res.message, "success");
      status.muatUlang();
    } catch (err) {
      toast(err.message, "error");
    }
  };

  return (
    <Muat status={status} pesan="Memuat basis pengetahuan...">
      {(data) => {
        const bolehUbah = data.saya.boleh_ubah_aturan;
        const gejalaMap = Object.fromEntries(data.gejala.map((g) => [g.kode, g]));

        return (
          <>
            <PenjelasanModel ikon="📖" judul="Basis pengetahuan">
              {data.gejala.length} gejala, {data.diagnosa.length} diagnosa, dan{" "}
              {data.aturan.length} aturan.{" "}
              {bolehUbah
                ? "Sebagai admin kamu bisa menambah, mengubah bobot, dan menghapus aturan."
                : "Hanya admin yang boleh mengubah aturan."}
            </PenjelasanModel>

            <div className="row between gap-12 wrap">
              <div className="dss-tabs" role="group" aria-label="Bagian basis pengetahuan">
                {BAGIAN.map((b) => (
                  <button
                    key={b.kunci}
                    type="button"
                    className={`dss-tab${bagian === b.kunci ? " aktif" : ""}`}
                    onClick={() => setBagian(b.kunci)}
                  >
                    {b.label}
                  </button>
                ))}
              </div>
              {bolehUbah && (
                <button type="button" className="btn btn-sm" onClick={() => setForm("baru")}>
                  + Tambah aturan
                </button>
              )}
            </div>

            {bagian === "aturan" &&
              data.diagnosa.map((d) => {
                const aturan = data.aturan.filter((a) => a.kode_diagnosa === d.kode);
                return (
                  <section key={d.kode} className="card">
                    <div className="row between gap-12 wrap mb-16">
                      <div className="row gap-8 wrap">
                        <LencanaTingkat tingkat={d.tingkat} />
                        <b>
                          {d.kode} · {d.nama}
                        </b>
                      </div>
                      <button type="button" className="link-btn small" onClick={() => setJelaskan(d.kode)}>
                        Penjelasan
                      </button>
                    </div>
                    {aturan.length ? (
                      <div className="table-wrap">
                        <table>
                          <thead>
                            <tr>
                              <th>JIKA</th>
                              <th className="right">CF pakar</th>
                              <th>Catatan</th>
                              {bolehUbah && <th className="right">Aksi</th>}
                            </tr>
                          </thead>
                          <tbody>
                            {aturan.map((a) => (
                              <tr key={a.id}>
                                <td>
                                  <div className="row gap-8 wrap">
                                    <LencanaLapisan kode={gejalaMap[a.kode_gejala]?.lapisan ?? "-"} />
                                    <span>{gejalaMap[a.kode_gejala]?.nama ?? a.kode_gejala}</span>
                                  </div>
                                </td>
                                <td className="right bold">{desimalCf(a.cf_pakar)}</td>
                                <td className="small muted">{a.catatan ?? "-"}</td>
                                {bolehUbah && (
                                  <td className="right">
                                    <div className="row gap-8" style={{ justifyContent: "flex-end" }}>
                                      <button type="button" className="btn btn-sm btn-outline" onClick={() => setForm(a)}>
                                        Ubah
                                      </button>
                                      <button type="button" className="btn btn-sm btn-danger" onClick={() => hapus(a)}>
                                        Hapus
                                      </button>
                                    </div>
                                  </td>
                                )}
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    ) : (
                      <Kosong>Belum ada aturan.</Kosong>
                    )}
                  </section>
                );
              })}

            {bagian === "diagnosa" && (
              <div className="grid grid-2">
                {data.diagnosa.map((d) => (
                  <article key={d.kode} className={`es-kesimpulan ${d.tingkat}`}>
                    <div className="row between gap-8">
                      <LencanaTingkat tingkat={d.tingkat} />
                      <span className="tiny muted">
                        {d.kode} · {d.jumlah_aturan} aturan
                      </span>
                    </div>
                    <h3 className="es-kesimpulan-judul">{d.nama}</h3>
                    <p className="small muted mt-8" style={{ lineHeight: 1.75 }}>
                      {d.penjelasan}
                    </p>
                    <button type="button" className="link-btn small mt-8" onClick={() => setJelaskan(d.kode)}>
                      Lihat aturan →
                    </button>
                  </article>
                ))}
              </div>
            )}

            {bagian === "gejala" &&
              LAPISAN.map((l) => {
                const gejala = data.gejala.filter((g) => g.lapisan === l.kode);
                if (!gejala.length) return null;
                return (
                  <section key={l.kode} className="card">
                    <h3 className="mb-16">
                      {l.ikon} {l.kode} · {l.nama}
                    </h3>
                    <div className="table-wrap">
                      <table>
                        <thead>
                          <tr>
                            <th>Kode</th>
                            <th>Gejala</th>
                            <th>Keterangan</th>
                            <th className="right">Dipakai</th>
                          </tr>
                        </thead>
                        <tbody>
                          {gejala.map((g) => (
                            <tr key={g.kode}>
                              <td className="muted">{g.kode}</td>
                              <td>
                                <b className="small">{g.nama}</b>
                                {g.pertanyaan && <div className="tiny muted mt-8">❓ {g.pertanyaan}</div>}
                              </td>
                              <td className="small muted">{g.keterangan}</td>
                              <td className="right">{g.dipakai} aturan</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </section>
                );
              })}

            {form && (
              <FormAturan
                basis={data}
                awal={form === "baru" ? null : form}
                tutup={() => setForm(null)}
                tersimpan={() => {
                  setForm(null);
                  status.muatUlang();
                }}
              />
            )}

            {jelaskan && <ModalJelaskan kode={jelaskan} tutup={() => setJelaskan("")} />}
          </>
        );
      }}
    </Muat>
  );
};

export default Basis;
