import React, { useEffect, useState } from "react";
import { dssApi } from "../../api/client";
import { EmptyState, Loading } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { rupiah, tanggalJam } from "../../utils/format";
import { BatangSkor, PenjelasanModel } from "./komponen";
import { LABEL_GOLONGAN, WARNA_GOLONGAN, angka, desimal, persen, useDss } from "./dssUtil";

/**
 * Pembobotan SAW (Simple Additive Weighting): inti Pusat DSS.
 *
 * Halaman ini sengaja memperlihatkan SETIAP langkah perhitungan, bukan
 * cuma hasil akhirnya, supaya jelas di mana bobot dipakai:
 *
 *   Langkah 1  kriteria + bobot (W)          <- diatur manajer, disimpan di dss_kriteria
 *   Langkah 2  matriks keputusan (X)         <- data asli dari transaksi
 *   Langkah 3  matriks normalisasi (R)       <- benefit x/max, cost min/x
 *   Langkah 4  nilai preferensi V = Σ W × r  <- di sinilah bobot mengubah hasil
 *   Langkah 5  perankingan
 *
 * Ada dua keputusan: prioritas produk dan peringkat kinerja pegawai.
 */

const KEPUTUSAN = [
  { kode: "produk", label: "Prioritas Produk", ikon: "🏆" },
  { kode: "pegawai", label: "Peringkat Pegawai", ikon: "👷" },
];

/** Gaya pengambilan keputusan yang sering dipakai, dalam persen. */
const PRASETEL = {
  produk: [
    { nama: "Kejar laba", bobot: { volume: 10, margin_persen: 60, kontribusi_omzet: 20, perputaran: 10 } },
    { nama: "Kejar omzet", bobot: { volume: 30, margin_persen: 10, kontribusi_omzet: 50, perputaran: 10 } },
    { nama: "Percepat perputaran", bobot: { volume: 25, margin_persen: 10, kontribusi_omzet: 10, perputaran: 55 } },
  ],
  pegawai: [
    {
      nama: "Utamakan produktivitas",
      bobot: { ditangani: 40, rasio_selesai: 15, rata_jam: 15, verifikasi: 20, tanpa_batal: 5, panduan: 5 },
    },
    {
      nama: "Utamakan kecepatan",
      bobot: { ditangani: 15, rasio_selesai: 20, rata_jam: 40, verifikasi: 10, tanpa_batal: 10, panduan: 5 },
    },
    {
      nama: "Utamakan kualitas",
      bobot: { ditangani: 10, rasio_selesai: 30, rata_jam: 15, verifikasi: 10, tanpa_batal: 25, panduan: 10 },
    },
  ],
};

/* ---------------------------------------------------------- format */

const empat = (n) => (n === null || n === undefined ? "–" : Number(n).toFixed(4).replace(".", ","));

const formatNilai = (nilai, satuan) => {
  if (nilai === null || nilai === undefined) return "–";
  if (satuan === "rupiah") return rupiah(nilai);
  if (satuan === "persen") return persen(nilai);
  if (satuan === "kali") return `${desimal(nilai, 3)}×`;
  if (satuan === "jam") return `${desimal(nilai, 1)} jam`;
  return angka(nilai);
};

const sama = (a, b) =>
  Object.keys(a).length === Object.keys(b).length &&
  Object.keys(a).every((k) => Math.abs(Number(a[k]) - Number(b[k])) < 0.001);

/* --------------------------------------------------- judul langkah */

const JudulLangkah = ({ nomor, judul, children }) => (
  <div className="dss-langkah-kepala">
    <span className="dss-langkah-nomor">{nomor}</span>
    <div>
      <h3>{judul}</h3>
      {children && <p className="small muted mt-8">{children}</p>}
    </div>
  </div>
);

/** Kepala kolom kriteria: kode C1 di atas, nama di bawah. */
const KepalaKriteria = ({ k, bawah }) => (
  <th className="right" title={k.keterangan}>
    <div>{k.c}</div>
    <div className="tiny muted dss-kepala-sub">{k.label}</div>
    {bawah && <div className="tiny dss-kepala-rumus">{bawah}</div>}
  </th>
);

/* ------------------------------------------------- isi satu keputusan */

const IsiSaw = ({ keputusan, params }) => {
  const { toast } = useApp();

  // draf: bobot yang sedang diketik (null = pakai yang tersimpan).
  // coba: draf yang sudah ditahan sebentar, inilah yang dikirim ke server.
  const [draf, setDraf] = useState(null);
  const [coba, setCoba] = useState(null);
  const [menyimpan, setMenyimpan] = useState(false);

  useEffect(() => {
    const timer = setTimeout(() => setCoba(draf), 300);
    return () => clearTimeout(timer);
  }, [draf]);

  const kirim = { ...params, keputusan };
  if (coba) {
    Object.entries(coba).forEach(([kode, nilai]) => {
      kirim[`b_${kode}`] = nilai === "" ? 0 : nilai;
    });
  }

  const status = useDss(dssApi.saw, kirim);
  const data = status.data;

  if (!data) {
    if (status.error) {
      return (
        <EmptyState
          emoji="⚠️"
          judul="Perhitungan SAW tidak bisa dimuat"
          pesan={status.error}
          aksi={
            <button type="button" className="btn btn-sm btn-outline" onClick={status.muatUlang}>
              Coba lagi
            </button>
          }
        />
      );
    }
    return <Loading pesan="Menghitung pembobotan SAW..." />;
  }

  const tersimpan = Object.fromEntries(data.kriteria.map((k) => [k.kode, k.bobot_tersimpan]));
  const awal = Object.fromEntries(data.kriteria.map((k) => [k.kode, k.bobot_awal]));
  const bobot = draf ?? tersimpan;
  const total = Object.values(bobot).reduce((a, b) => a + Number(b || 0), 0);
  const totalPas = Math.abs(total - 100) < 0.01;
  const berubah = !sama(bobot, tersimpan);

  const ubah = (kode, nilai) => setDraf({ ...bobot, [kode]: nilai });

  const simpan = async () => {
    setMenyimpan(true);
    try {
      const bersih = Object.fromEntries(Object.entries(bobot).map(([k, v]) => [k, Number(v || 0)]));
      const res = await dssApi.simpanKriteria(keputusan, bersih);
      toast(res.message, "success");
      setDraf(null);
      setCoba(null);
      status.muatUlang();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMenyimpan(false);
    }
  };

  const terbaik = data.peringkat[0];
  const kosong = data.matriks.length === 0;

  return (
    <div className={`stack gap-24 dss-saw${status.memuat ? " memuat" : ""}`}>
      <PenjelasanModel ikon="🧮" judul={data.metode.nama}>
        {data.keputusan.pertanyaan} Setiap alternatif dinilai dengan beberapa kriteria
        sekaligus. Karena satuannya berbeda-beda (unit, persen, rupiah, jam), tiap kriteria
        disetarakan dulu ke rentang 0 sampai 1, lalu dikalikan <b>bobot</b> yang kamu tetapkan.
        Bobot inilah yang menentukan hasil akhirnya.
      </PenjelasanModel>

      {/* ------------------------------------------------ hasil */}
      {terbaik && (
        <div className="card dss-hasil-saw">
          <div className="row between gap-12 wrap">
            <div style={{ flex: 1, minWidth: 260 }}>
              <div className="tiny muted dss-eyebrow">Hasil keputusan</div>
              <h2 className="dss-hasil-judul">
                🥇 {terbaik.a} · {terbaik.nama}
              </h2>
              <p className="small mt-8" style={{ lineHeight: 1.75 }}>
                {data.kesimpulan}
              </p>
            </div>
            <div className="dss-hasil-v">
              <span className="tiny muted">Nilai preferensi</span>
              <strong>{empat(terbaik.skor)}</strong>
              {data.dicoba && <span className="badge badge-menipis">Bobot coba-coba</span>}
            </div>
          </div>
        </div>
      )}

      {/* ------------------------------------------- langkah 1 */}
      <div className="card">
        <JudulLangkah nomor="1" judul="Tentukan kriteria dan bobotnya (W)">
          Bobot ditetapkan manajer dalam persen dan tersimpan di tabel <code>dss_kriteria</code>.
          Ubah angkanya untuk mencoba; hasil di bawah langsung dihitung ulang. Tekan simpan
          kalau bobot itu mau dijadikan ketetapan.
        </JudulLangkah>

        <div className="row gap-8 wrap mt-16">
          <span className="tiny muted" style={{ alignSelf: "center" }}>
            Contoh gaya keputusan:
          </span>
          {PRASETEL[keputusan].map((p) => (
            <button
              key={p.nama}
              type="button"
              className={`btn btn-sm ${sama(bobot, p.bobot) ? "" : "btn-outline"}`}
              onClick={() => setDraf(p.bobot)}
            >
              {p.nama}
            </button>
          ))}
          {!sama(bobot, awal) && (
            <button type="button" className="btn btn-sm btn-outline" onClick={() => setDraf(awal)}>
              Bobot awal
            </button>
          )}
        </div>

        <div className="table-wrap mt-16">
          <table className="dss-matriks" style={{ minWidth: 720 }}>
            <thead>
              <tr>
                <th style={{ width: 56 }}>Kode</th>
                <th>Kriteria</th>
                <th>Jenis</th>
                <th className="right" style={{ width: 130 }}>
                  Bobot w (%)
                </th>
                <th className="right" style={{ width: 120 }}>
                  W = w / Σw
                </th>
              </tr>
            </thead>
            <tbody>
              {data.kriteria.map((k) => {
                const w = total > 0 ? Number(bobot[k.kode] || 0) / total : 0;
                return (
                  <tr key={k.kode}>
                    <td className="bold">{k.c}</td>
                    <td>
                      <div className="strong">{k.label}</div>
                      <div className="tiny muted">{k.keterangan}</div>
                    </td>
                    <td>
                      <span className={`badge ${k.jenis === "cost" ? "badge-menipis" : "badge-aktif"}`}>
                        {k.jenis === "cost" ? "Cost" : "Benefit"}
                      </span>
                      <div className="tiny muted mt-8">
                        {k.jenis === "cost" ? "makin kecil makin baik" : "makin besar makin baik"}
                      </div>
                    </td>
                    <td className="right">
                      <input
                        type="number"
                        min="0"
                        max="100"
                        step="1"
                        className="input dss-input-bobot"
                        value={bobot[k.kode]}
                        onChange={(e) => ubah(k.kode, e.target.value)}
                        aria-label={`Bobot ${k.label} dalam persen`}
                      />
                      <div className="dss-bobot-bar" aria-hidden="true">
                        <i style={{ width: `${Math.min(100, w * 100)}%` }} />
                      </div>
                    </td>
                    <td className="right bold">{empat(w)}</td>
                  </tr>
                );
              })}
            </tbody>
            <tfoot>
              <tr>
                <td colSpan={3} className="bold">
                  Jumlah
                </td>
                <td className={`right bold ${totalPas ? "" : "dss-teks-merah"}`}>
                  {desimal(total, 2)}%
                </td>
                <td className="right bold">{total > 0 ? "1,0000" : "–"}</td>
              </tr>
            </tfoot>
          </table>
        </div>

        {!totalPas && (
          <p className="alert alert-info mt-16">
            Jumlah bobot {desimal(total, 2)}%. Perhitungan tetap berjalan karena tiap bobot dibagi
            jumlahnya (W = w / Σw), tapi untuk <b>disimpan</b> jumlahnya harus tepat 100%.
          </p>
        )}

        <div className="row between gap-12 wrap mt-16">
          <span className="tiny muted">
            {data.terakhir_diubah?.oleh
              ? `Bobot tersimpan terakhir diubah ${data.terakhir_diubah.oleh} · ${tanggalJam(data.terakhir_diubah.waktu)}`
              : "Masih memakai bobot awal."}
          </span>
          <div className="row gap-8">
            {berubah && (
              <button type="button" className="btn btn-sm btn-outline" onClick={() => setDraf(null)}>
                Batalkan perubahan
              </button>
            )}
            <button
              type="button"
              className="btn btn-sm"
              disabled={!berubah || !totalPas || menyimpan}
              onClick={simpan}
            >
              {menyimpan ? "Menyimpan..." : "Simpan bobot"}
            </button>
          </div>
        </div>
      </div>

      {kosong ? (
        <div className="card">
          <EmptyState emoji="📭" judul="Belum ada alternatif" pesan={`Tidak ada ${data.keputusan.alternatif.toLowerCase()} untuk dinilai.`} />
        </div>
      ) : (
        <>
          {/* --------------------------------------- langkah 2 */}
          <div className="card">
            <JudulLangkah nomor="2" judul="Matriks keputusan (X)">
              Nilai asli tiap alternatif ({data.keputusan.alternatif.toLowerCase()}) pada setiap
              kriteria, diambil dari data {data.periode.hari} hari terakhir. Baris paling bawah
              adalah pembagi yang dipakai di langkah 3.
            </JudulLangkah>

            <div className="table-wrap mt-16">
              <table className="dss-matriks">
                <thead>
                  <tr>
                    <th>Alternatif</th>
                    {data.kriteria.map((k) => (
                      <KepalaKriteria key={k.kode} k={k} />
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {data.matriks.map((m) => (
                    <tr key={m.a}>
                      <td>
                        <span className="bold">{m.a}</span> <span className="strong">{m.nama}</span>
                        <div className="tiny muted">{m.sub}</div>
                      </td>
                      {data.kriteria.map((k) => (
                        <td key={k.kode} className="right">
                          {formatNilai(m.rincian[k.kode]?.nilai, k.satuan)}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
                <tfoot>
                  <tr>
                    <td className="bold">Pembagi</td>
                    {data.kriteria.map((k) => (
                      <td key={k.kode} className="right">
                        <span className="tiny muted">{k.jenis === "cost" ? "min " : "max "}</span>
                        <b>{formatNilai(k.jenis === "cost" ? k.min : k.maks, k.satuan)}</b>
                      </td>
                    ))}
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>

          {/* --------------------------------------- langkah 3 */}
          <div className="card">
            <JudulLangkah nomor="3" judul="Normalisasi matriks (R)">
              Supaya bisa dibandingkan, tiap nilai diubah ke rentang 0–1. Kriteria benefit memakai{" "}
              <code>r = x / max</code>, kriteria cost memakai <code>r = min / x</code>. Nilai 1
              berarti terbaik pada kriteria itu.
            </JudulLangkah>

            <div className="table-wrap mt-16">
              <table className="dss-matriks">
                <thead>
                  <tr>
                    <th>Alternatif</th>
                    {data.kriteria.map((k) => (
                      <KepalaKriteria key={k.kode} k={k} bawah={`r = ${k.rumus}`} />
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {data.matriks.map((m) => (
                    <tr key={m.a}>
                      <td>
                        <span className="bold">{m.a}</span> <span className="strong">{m.nama}</span>
                      </td>
                      {data.kriteria.map((k) => {
                        const r = m.rincian[k.kode]?.ternormalisasi;
                        return (
                          <td key={k.kode} className={`right${r === 1 ? " dss-sel-terbaik" : ""}`}>
                            {empat(r)}
                          </td>
                        );
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {data.kriteria.some((k) => k.jenis === "cost") && (
              <p className="tiny muted mt-8">
                Alternatif yang tidak punya data pada suatu kriteria (ditulis “–” di langkah 2) diberi
                r = 0, supaya tidak adanya data tidak dianggap sebagai nilai terbaik.
              </p>
            )}
          </div>

          {/* --------------------------------------- langkah 4 */}
          <div className="card">
            <JudulLangkah nomor="4" judul="Kalikan dengan bobot: V = Σ (W × r)">
              Di langkah inilah bobot bekerja. Tiap nilai r dikalikan bobot W kriterianya, lalu
              dijumlahkan menjadi satu nilai preferensi V untuk tiap alternatif.
            </JudulLangkah>

            <div className="table-wrap mt-16">
              <table className="dss-matriks">
                <thead>
                  <tr>
                    <th>Alternatif</th>
                    {data.kriteria.map((k) => (
                      <KepalaKriteria key={k.kode} k={k} bawah={`W = ${empat(k.w)}`} />
                    ))}
                    <th className="right dss-kolom-v">
                      <div>V</div>
                      <div className="tiny muted dss-kepala-sub">jumlah</div>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {data.matriks.map((m) => (
                    <tr key={m.a}>
                      <td>
                        <span className="bold">{m.a}</span> <span className="strong">{m.nama}</span>
                      </td>
                      {data.kriteria.map((k) => (
                        <td key={k.kode} className="right">
                          {empat(m.rincian[k.kode]?.sumbangan)}
                        </td>
                      ))}
                      <td className="right bold dss-kolom-v">{empat(m.skor)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            {data.matriks[0] && (
              <p className="tiny muted mt-8">
                Contoh {data.matriks[0].a}: V ={" "}
                {data.kriteria
                  .map((k) => `(${empat(k.w)} × ${empat(data.matriks[0].rincian[k.kode]?.ternormalisasi)})`)
                  .join(" + ")}{" "}
                = <b>{empat(data.matriks[0].skor)}</b>
              </p>
            )}
          </div>

          {/* --------------------------------------- langkah 5 */}
          <div className="card">
            <JudulLangkah nomor="5" judul="Perankingan">
              Alternatif diurutkan dari nilai V terbesar. Peringkat teratas adalah pilihan terbaik
              menurut bobot yang dipakai.
            </JudulLangkah>

            <div className="table-wrap mt-16">
              <table style={{ minWidth: 860 }}>
                <thead>
                  <tr>
                    <th style={{ width: 56 }}>Rank</th>
                    <th>Alternatif</th>
                    <th style={{ minWidth: 170 }}>Nilai V</th>
                    <th>Keputusan</th>
                    <th>Paling menurunkan skor</th>
                  </tr>
                </thead>
                <tbody>
                  {data.peringkat.map((p) => (
                    <tr key={p.a} className={p.peringkat === 1 ? "dss-baris-juara" : ""}>
                      <td className="bold">{p.peringkat === 1 ? "🥇" : p.peringkat === 2 ? "🥈" : p.peringkat === 3 ? "🥉" : p.peringkat}</td>
                      <td>
                        <span className="bold">{p.a}</span> <span className="strong">{p.nama}</span>
                        <div className="tiny muted">{p.sub}</div>
                      </td>
                      <td>
                        <BatangSkor skor={p.skor} />
                      </td>
                      <td>
                        <span className={`badge ${WARNA_GOLONGAN[p.golongan]}`}>{LABEL_GOLONGAN[p.golongan]}</span>
                        <div className="tiny muted mt-8" style={{ maxWidth: "36ch" }}>
                          {p.tindakan}
                        </div>
                      </td>
                      <td className="small">
                        {p.kelemahan ? (
                          <>
                            {p.kelemahan.label}
                            <div className="tiny muted">kehilangan {empat(p.kelemahan.hilang)} poin</div>
                          </>
                        ) : (
                          <span className="muted">–</span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}
    </div>
  );
};

/* ------------------------------------------------------- halaman */

const Saw = ({ params, keputusan = "produk", pilihKeputusan }) => {
  const aktif = KEPUTUSAN.some((k) => k.kode === keputusan) ? keputusan : "produk";

  return (
    <>
      <div className="dss-tabs" role="group" aria-label="Keputusan yang dinilai">
        {KEPUTUSAN.map((k) => (
          <button
            key={k.kode}
            type="button"
            className={`dss-tab${k.kode === aktif ? " aktif" : ""}`}
            onClick={() => pilihKeputusan?.(k.kode)}
          >
            <span>{k.ikon}</span>
            {k.label}
          </button>
        ))}
      </div>

      {/* key: ganti keputusan = mulai dari bobot tersimpan keputusan itu. */}
      <IsiSaw key={aktif} keputusan={aktif} params={params} />
    </>
  );
};

export default Saw;
