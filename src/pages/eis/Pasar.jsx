import React, { useState } from "react";
import { Link } from "react-router-dom";
import { eisApi } from "../../api/client";
import { useApp } from "../../context/AppContext";
import { rupiah, tanggal } from "../../utils/format";
import { Lampu, Muat, Sparkline } from "./komponen";
import { angka, persen, useEis, useTautanPeran } from "./eisUtil";

/**
 * Pasar & Pesaing: DATA EKSTERNAL, pembeda paling tegas EIS dari MIS.
 *
 * MIS hanya melihat ke dalam: transaksi, stok, pelanggan Sangcok sendiri.
 * Pimpinan butuh melihat ke luar juga, karena arah bisnis ditentukan
 * pesaing dan pasar. Tab ini menyandingkan keduanya:
 *
 *   1. harga Sangcok vs harga pesaing          -> perlu ubah harga?
 *   2. harga bahan baku -> dampak ke margin     -> modal akan naik berapa?
 *   3. pertumbuhan Sangcok vs pertumbuhan pasar -> pangsa pasar membesar/menyusut?
 *
 * Data luar tidak tercatat otomatis oleh transaksi, jadi dicatat sendiri
 * lewat formulir di bagian bawah.
 */

const SATUAN_JENIS = {
  pesaing: ["rupiah"],
  bahan_baku: ["rupiah/kg", "rupiah/liter", "rupiah/pcs", "rupiah"],
  pasar: ["persen", "indeks", "rupiah"],
  pertumbuhan_pasar: ["persen"],
};

const CONTOH_NAMA = {
  pesaing: "mis. Kripik Bu Sari - Coklat 200g",
  bahan_baku: "mis. Pisang kepok mentah",
  pasar: "mis. Inflasi bahan makanan",
  pertumbuhan_pasar: "mis. Pertumbuhan penjualan camilan",
};

const hariIni = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
};

const formatNilaiEks = (nilai, satuan) => {
  if (nilai === null || nilai === undefined) return "–";
  if (satuan === "persen") return persen(nilai);
  if (satuan === "indeks") return angka(nilai);
  if (satuan?.startsWith("rupiah")) {
    const per = satuan.split("/")[1];
    return `${rupiah(nilai)}${per ? `/${per}` : ""}`;
  }
  return angka(nilai);
};

const Bertanda = ({ nilai, naikBuruk = false, akhiran = "%" }) => {
  if (nilai === null || nilai === undefined) return <span className="muted">–</span>;
  const n = Number(nilai);
  const buruk = naikBuruk ? n > 0 : n < 0;
  const kelas = n === 0 ? "" : buruk ? "eis-arah-turun" : "eis-arah-naik";
  return (
    <span className={`bold ${kelas}`}>
      {n > 0 ? "+" : ""}
      {String(n).replace(".", ",")}
      {akhiran}
    </span>
  );
};

/* ------------------------------------------------ formulir catat */

const FormEksternal = ({ data, onTersimpan }) => {
  const { toast } = useApp();
  const kosong = {
    jenis: "pesaing",
    nama: "",
    id_produk: "",
    nilai: "",
    satuan: "rupiah",
    porsi_modal: "",
    sumber: "",
    tanggal: hariIni(),
    catatan: "",
  };
  const [form, setForm] = useState(kosong);
  const [kirim, setKirim] = useState(false);

  const namaSejenis = data.nama_tercatat.filter((n) => n.jenis === form.jenis);

  const ubah = (kunci, nilai) => {
    setForm((f) => {
      const baru = { ...f, [kunci]: nilai };
      if (kunci === "jenis") {
        baru.satuan = SATUAN_JENIS[nilai][0];
        baru.nama = "";
      }
      // Memilih nama yang sudah pernah dicatat = pengamatan lanjutan.
      // Isian lain disamakan supaya tersambung jadi satu deret.
      if (kunci === "nama") {
        const lama = data.nama_tercatat.find((n) => n.jenis === f.jenis && n.nama === nilai);
        if (lama) {
          baru.satuan = lama.satuan;
          baru.id_produk = lama.id_produk ? String(lama.id_produk) : f.id_produk;
          baru.porsi_modal = lama.porsi_modal !== null ? String(lama.porsi_modal) : f.porsi_modal;
          baru.sumber = lama.sumber ?? f.sumber;
        }
      }
      return baru;
    });
  };

  const simpan = async (e) => {
    e.preventDefault();
    setKirim(true);
    try {
      const res = await eisApi.simpanEksternal({
        ...form,
        nilai: Number(form.nilai),
        id_produk: form.jenis === "pesaing" ? Number(form.id_produk) || null : null,
        porsi_modal: form.jenis === "bahan_baku" ? form.porsi_modal : null,
      });
      toast(res.message, "success");
      setForm({ ...kosong, jenis: form.jenis, satuan: form.satuan });
      onTersimpan();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setKirim(false);
    }
  };

  return (
    <form onSubmit={simpan} className="stack gap-16">
      <div className="grid grid-4 eis-form-grid">
        <label className="field">
          <span>Jenis data</span>
          <select value={form.jenis} onChange={(e) => ubah("jenis", e.target.value)}>
            {Object.entries(data.jenis).map(([kode, label]) => (
              <option key={kode} value={kode}>
                {label}
              </option>
            ))}
          </select>
        </label>

        <label className="field eis-form-lebar">
          <span>Nama yang diamati</span>
          <input
            list="eis-nama-tercatat"
            value={form.nama}
            onChange={(e) => ubah("nama", e.target.value)}
            placeholder={CONTOH_NAMA[form.jenis]}
            maxLength={120}
            required
          />
          <datalist id="eis-nama-tercatat">
            {namaSejenis.map((n) => (
              <option key={n.nama} value={n.nama} />
            ))}
          </datalist>
        </label>

        <label className="field">
          <span>Tanggal pengamatan</span>
          <input
            type="date"
            value={form.tanggal}
            max={hariIni()}
            onChange={(e) => ubah("tanggal", e.target.value)}
            required
          />
        </label>

        {form.jenis === "pesaing" && (
          <label className="field">
            <span>Dibandingkan dengan produk</span>
            <select value={form.id_produk} onChange={(e) => ubah("id_produk", e.target.value)} required>
              <option value="">Pilih produk Sangcok</option>
              {data.produk.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.nama} ({rupiah(p.harga)})
                </option>
              ))}
            </select>
          </label>
        )}

        <label className="field">
          <span>Nilai</span>
          <input
            type="number"
            step="any"
            value={form.nilai}
            onChange={(e) => ubah("nilai", e.target.value)}
            required
          />
        </label>

        <label className="field">
          <span>Satuan</span>
          <select value={form.satuan} onChange={(e) => ubah("satuan", e.target.value)}>
            {SATUAN_JENIS[form.jenis].map((s) => (
              <option key={s} value={s}>
                {s}
              </option>
            ))}
          </select>
        </label>

        {form.jenis === "bahan_baku" && (
          <label className="field">
            <span>Porsi dari harga modal (%)</span>
            <input
              type="number"
              min="0"
              max="100"
              step="any"
              value={form.porsi_modal}
              onChange={(e) => ubah("porsi_modal", e.target.value)}
              placeholder="mis. 45"
              required
            />
          </label>
        )}

        <label className="field">
          <span>Sumber</span>
          <input
            value={form.sumber}
            onChange={(e) => ubah("sumber", e.target.value)}
            placeholder="mis. Marketplace, pasar induk"
            maxLength={120}
          />
        </label>
      </div>

      <div className="row between gap-12 wrap">
        <p className="tiny muted" style={{ maxWidth: "70ch", lineHeight: 1.7 }}>
          Catat pengamatan yang sama berulang kali (pakai nama yang persis sama) supaya trennya
          terlihat. Untuk bahan baku, porsi modal dipakai menghitung seberapa jauh kenaikan
          harganya mendorong harga modal Sangcok.
        </p>
        <button type="submit" className="btn" disabled={kirim}>
          {kirim ? "Mencatat..." : "Catat data"}
        </button>
      </div>
    </form>
  );
};

/* ------------------------------------------------------- halaman */

const Pasar = () => {
  const { toast } = useApp();
  const status = useEis(eisApi.pasar);
  const tautan = useTautanPeran();
  const [semuaCatatan, setSemuaCatatan] = useState(false);

  const hapus = async (c) => {
    if (!window.confirm(`Hapus catatan "${c.nama}" tanggal ${tanggal(c.tanggal)}?`)) return;
    try {
      const res = await eisApi.hapusEksternal(c.id);
      toast(res.message, "success");
      status.muatUlang();
    } catch (err) {
      toast(err.message, "error");
    }
  };

  return (
    <Muat status={status} pesan="Menyandingkan data toko dengan data pasar...">
      {(data) => {
        const a = data.analisis;
        const h = a.harga;
        const b = a.bahan_baku;
        const k = a.pasar.banding;
        const keSimulasi = tautan("/manager/dss?tab=simulasi");

        return (
          <>
            <div className="card eis-luar-intro">
              <div className="row gap-12" style={{ alignItems: "flex-start" }}>
                <span style={{ fontSize: 28, lineHeight: 1 }}>🌍</span>
                <div>
                  <h3>Melihat ke luar toko</h3>
                  <p className="small muted mt-8" style={{ lineHeight: 1.75, maxWidth: "80ch" }}>
                    Inilah yang tidak dimiliki MIS. MIS hanya membaca data dari dalam Sangcok:
                    transaksi, stok, dan pelanggan. EIS menyandingkannya dengan data <b>dari luar</b>:
                    harga pesaing, harga bahan baku, dan pertumbuhan pasar. Jadi pimpinan tahu bukan cuma
                    "omzet kita naik", tapi juga "apakah kita tertinggal dari pasar".
                  </p>
                </div>
              </div>
              {a.jumlah_data === 0 && (
                <p className="alert alert-info mt-16">
                  Belum ada data eksternal. Catat lewat formulir di bawah, atau isi contoh dengan
                  membuka <code>api/seed_eis.php</code>.
                </p>
              )}
              {a.basi && (
                <p className="alert alert-error mt-16">
                  Data luar terakhir dicatat {tanggal(a.terakhir_dicatat)}, sudah lebih dari 45 hari.
                  Kondisi pasar mungkin sudah berubah; perbarui pengamatannya.
                </p>
              )}
            </div>

            {/* ------------------------------------- tiga angka kunci */}
            <div className="grid grid-3">
              <div className={`card eis-kpi eis-kpi-${h.produk.length ? h.lampu : "abu"}`}>
                <div className="row between gap-8">
                  <span className="stat-label">🏷️ Jarak harga dari pesaing</span>
                  <Lampu lampu={h.produk.length ? h.lampu : "abu"} kecil />
                </div>
                <div className="eis-kpi-nilai">{h.produk.length ? persen(h.rata_abs) : "–"}</div>
                <div className="tiny muted">
                  {h.produk.length
                    ? `${h.produk.length} produk: ${h.lebih_mahal} lebih mahal, ${h.setara} setara, ${h.lebih_murah} lebih murah.`
                    : "Belum ada harga pesaing."}
                </div>
              </div>

              <div className={`card eis-kpi eis-kpi-${b.dampak_modal_persen !== null ? b.lampu : "abu"}`}>
                <div className="row between gap-8">
                  <span className="stat-label">🍌 Tekanan bahan baku</span>
                  <Lampu lampu={b.dampak_modal_persen !== null ? b.lampu : "abu"} kecil />
                </div>
                <div className="eis-kpi-nilai">
                  {b.dampak_modal_persen !== null ? `+${persen(b.dampak_modal_persen)}` : "–"}
                </div>
                <div className="tiny muted">
                  {b.dampak_modal_persen !== null
                    ? `Perkiraan kenaikan harga modal. Margin ${persen(b.margin_kini)} → ${persen(b.margin_perkiraan)} kalau harga jual tetap.`
                    : "Belum ada harga bahan baku."}
                </div>
              </div>

              <div className={`card eis-kpi eis-kpi-${k?.lampu ?? "abu"}`}>
                <div className="row between gap-8">
                  <span className="stat-label">📈 Tumbuh vs pasar</span>
                  <Lampu lampu={k?.lampu ?? "abu"} kecil />
                </div>
                {k ? (
                  <>
                    <div className="eis-banding">
                      <span className="muted">Sangcok</span>
                      <Bertanda nilai={k.kita_persen} />
                      <span className="muted">Pasar</span>
                      <Bertanda nilai={k.pasar_persen} />
                    </div>
                    <div className="tiny muted">
                      {k.bulan}. {k.arti}
                    </div>
                  </>
                ) : (
                  <>
                    <div className="eis-kpi-nilai">–</div>
                    <div className="tiny muted">Belum ada data pertumbuhan pasar.</div>
                  </>
                )}
              </div>
            </div>

            {/* ------------------------------------- posisi harga */}
            <div className="card">
              <div className="card-head">
                <div>
                  <h3>🏷️ Posisi harga terhadap pesaing</h3>
                  <p className="small muted">
                    Harga terakhir tiap pesaing dibanding harga jual Sangcok. Selisih di atas 15% ditandai
                    merah, karena pembeli mudah berpindah.
                  </p>
                </div>
                {keSimulasi && (
                  <Link to={keSimulasi} className="link-btn">
                    Uji ubah harga di DSS →
                  </Link>
                )}
              </div>

              {h.produk.length === 0 ? (
                <p className="small muted">Belum ada harga pesaing yang dicatat.</p>
              ) : (
                <div className="table-wrap">
                  <table className="eis-tabel" style={{ minWidth: 860 }}>
                    <thead>
                      <tr>
                        <th>Produk Sangcok</th>
                        <th className="right">Harga kita</th>
                        <th>Harga pesaing terakhir</th>
                        <th className="right">Rata-rata pesaing</th>
                        <th className="right">Selisih</th>
                        <th>Artinya</th>
                      </tr>
                    </thead>
                    <tbody>
                      {h.produk.map((p) => (
                        <tr key={p.produk.id}>
                          <td>
                            <div className="row gap-8">
                              <Lampu lampu={p.lampu} label={false} kecil />
                              <span className="strong">{p.produk.nama}</span>
                            </div>
                          </td>
                          <td className="right bold">{rupiah(p.produk.harga)}</td>
                          <td>
                            {p.pesaing.map((x) => (
                              <div key={x.nama} className="small">
                                {x.nama}: <b>{rupiah(x.harga)}</b>
                                {x.perubahan_persen !== null && x.perubahan_persen !== 0 && (
                                  <span className="tiny">
                                    {" "}
                                    (<Bertanda nilai={x.perubahan_persen} naikBuruk={false} />)
                                  </span>
                                )}
                              </div>
                            ))}
                            {p.pesaing_memotong_harga.length > 0 && (
                              <div className="tiny eis-teks-merah mt-8">
                                ⚠️ Pesaing baru memotong harga
                              </div>
                            )}
                          </td>
                          <td className="right">{rupiah(p.rata_pesaing)}</td>
                          <td className="right">
                            <Bertanda nilai={p.selisih_persen} naikBuruk />
                          </td>
                          <td className="tiny" style={{ maxWidth: "34ch" }}>
                            {p.arti}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>

            {/* ------------------------------------- bahan baku */}
            <div className="card">
              <div className="card-head">
                <div>
                  <h3>🍌 Harga bahan baku dan dampaknya ke margin</h3>
                  <p className="small muted">
                    Dampak ke modal = perubahan harga 3 bulan × porsi bahan itu dalam harga modal.
                    Ini peringatan dini sebelum kenaikan modal benar-benar terlihat di laporan laba MIS.
                  </p>
                </div>
              </div>

              {b.daftar.length === 0 ? (
                <p className="small muted">Belum ada harga bahan baku yang dicatat.</p>
              ) : (
                <div className="table-wrap">
                  <table className="eis-tabel" style={{ minWidth: 860 }}>
                    <thead>
                      <tr>
                        <th>Bahan</th>
                        <th className="right">Harga terakhir</th>
                        <th className="right">Ubah 3 bulan</th>
                        <th className="right">Porsi modal</th>
                        <th className="right">Dampak ke modal</th>
                        <th style={{ width: 150 }}>Tren</th>
                      </tr>
                    </thead>
                    <tbody>
                      {b.daftar.map((x) => (
                        <tr key={x.nama}>
                          <td>
                            <div className="strong">{x.nama}</div>
                            <div className="tiny muted">
                              {x.sumber ?? "–"} · {tanggal(x.tanggal)}
                            </div>
                          </td>
                          <td className="right bold">{formatNilaiEks(x.nilai, x.satuan)}</td>
                          <td className="right">
                            <Bertanda nilai={x.ubah_3bulan_persen} naikBuruk />
                            {x.tanggal_pembanding && (
                              <div className="tiny muted">sejak {tanggal(x.tanggal_pembanding)}</div>
                            )}
                          </td>
                          <td className="right">{persen(x.porsi_modal)}</td>
                          <td className="right">
                            <Bertanda nilai={x.dampak_modal_persen} naikBuruk />
                          </td>
                          <td>
                            <Sparkline
                              data={x.deret.map((d) => d.nilai)}
                              label={x.deret.map((d) => tanggal(d.tanggal))}
                              format={(v) => formatNilaiEks(v, x.satuan)}
                              tinggi={28}
                            />
                          </td>
                        </tr>
                      ))}
                    </tbody>
                    <tfoot>
                      <tr>
                        <td colSpan={4} className="bold">
                          Perkiraan kenaikan harga modal
                        </td>
                        <td className="right">
                          <Bertanda nilai={b.dampak_modal_persen} naikBuruk />
                        </td>
                        <td className="tiny">
                          Margin {persen(b.margin_kini)} → <b>{persen(b.margin_perkiraan)}</b>
                        </td>
                      </tr>
                    </tfoot>
                  </table>
                </div>
              )}
            </div>

            {/* ------------------------------------- kondisi pasar */}
            <div className="card">
              <div className="card-head">
                <div>
                  <h3>📊 Kondisi pasar</h3>
                  <p className="small muted">
                    Indikator di luar kendali toko yang memengaruhi permintaan dan biaya.
                  </p>
                </div>
              </div>

              {a.pasar.indikator.length === 0 ? (
                <p className="small muted">Belum ada indikator pasar yang dicatat.</p>
              ) : (
                <div className="grid grid-3">
                  {a.pasar.indikator.map((i) => (
                    <div key={i.nama} className="eis-pasar-kartu">
                      <div className="small bold">{i.nama}</div>
                      <div className="row between gap-8 mt-8" style={{ alignItems: "baseline" }}>
                        <span className="eis-analisis-nilai">{formatNilaiEks(i.nilai, i.satuan)}</span>
                        {i.sebelum !== null && (
                          <span className="tiny muted">
                            sebelumnya {formatNilaiEks(i.sebelum, i.satuan)}
                          </span>
                        )}
                      </div>
                      <Sparkline
                        data={i.deret.map((d) => d.nilai)}
                        label={i.deret.map((d) => tanggal(d.tanggal))}
                        format={(v) => formatNilaiEks(v, i.satuan)}
                        tinggi={32}
                      />
                      <div className="tiny muted">
                        {i.sumber ?? "–"} · {tanggal(i.tanggal)}
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>

            {/* ------------------------------------- catat */}
            <div className="card">
              <div className="card-head">
                <div>
                  <h3>✍️ Catat data eksternal</h3>
                  <p className="small muted">
                    Data luar tidak tercatat otomatis oleh transaksi. Pimpinan atau manajer mencatatnya
                    dari hasil pengamatan: cek marketplace, tanya pemasok, atau baca rilis ekonomi.
                  </p>
                </div>
              </div>
              <FormEksternal data={data} onTersimpan={status.muatUlang} />
            </div>

            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Catatan terbaru</h3>
                  <p className="small muted">Pengamatan terakhir, dari yang paling baru.</p>
                </div>
              </div>
              {data.catatan.length === 0 ? (
                <p className="small muted">Belum ada catatan.</p>
              ) : (
                <div className="table-wrap">
                  <table className="eis-tabel" style={{ minWidth: 820 }}>
                    <thead>
                      <tr>
                        <th>Tanggal</th>
                        <th>Jenis</th>
                        <th>Nama</th>
                        <th className="right">Nilai</th>
                        <th>Sumber</th>
                        <th>Dicatat</th>
                        <th />
                      </tr>
                    </thead>
                    <tbody>
                      {(semuaCatatan ? data.catatan : data.catatan.slice(0, 12)).map((c) => (
                        <tr key={c.id}>
                          <td className="small">{tanggal(c.tanggal)}</td>
                          <td>
                            <span className="badge badge-internal">{data.jenis[c.jenis]}</span>
                          </td>
                          <td>
                            <div className="strong small">{c.nama}</div>
                            {c.produk && <div className="tiny muted">vs {c.produk}</div>}
                            {c.porsi_modal !== null && (
                              <div className="tiny muted">porsi modal {persen(c.porsi_modal)}</div>
                            )}
                          </td>
                          <td className="right bold">{formatNilaiEks(c.nilai, c.satuan)}</td>
                          <td className="tiny muted">{c.sumber ?? "–"}</td>
                          <td className="tiny muted">{c.dicatat_oleh ?? "–"}</td>
                          <td className="right">
                            <button type="button" className="link-btn tiny" onClick={() => hapus(c)}>
                              Hapus
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
              {data.catatan.length > 12 && (
                <button
                  type="button"
                  className="btn btn-sm btn-outline mt-16"
                  onClick={() => setSemuaCatatan((s) => !s)}
                >
                  {semuaCatatan ? "Ringkas" : `Tampilkan semua (${data.catatan.length})`}
                </button>
              )}
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Pasar;
