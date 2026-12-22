import React, { useState } from "react";
import { misApi } from "../../api/client";
import { useApp } from "../../context/AppContext";
import { rupiah, tanggalJam } from "../../utils/format";
import { Muat, TombolEkspor } from "./komponen";
import { angka, useMis } from "./misUtil";

const KOSONG = {
  target_omzet: "",
  target_laba: "",
  target_order: "",
  target_pelanggan_baru: "",
  catatan: "",
};

const bulanIni = () => new Date().toISOString().slice(0, 7);
const hariIni = () => new Date().toISOString().slice(0, 10);
const hariLalu = (n) => {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return d.toISOString().slice(0, 10);
};

const namaBulan = (periode) =>
  new Date(`${periode}-01T00:00:00`).toLocaleDateString("id-ID", { month: "long", year: "numeric" });

const Target = ({ params }) => {
  const { toast } = useApp();
  const status = useMis(misApi.target);

  const [periode, setPeriode] = useState(bulanIni());
  const [form, setForm] = useState(KOSONG);
  const [menyimpan, setMenyimpan] = useState(false);

  const [snapDari, setSnapDari] = useState(hariLalu(89));
  const [snapSampai, setSnapSampai] = useState(hariIni());
  const [menghitung, setMenghitung] = useState(false);

  const ubah = (kunci) => (e) => setForm({ ...form, [kunci]: e.target.value });

  /* Isi form dengan target yang sudah ada untuk bulan itu, kalau ada. */
  const pilihPeriode = (nilai, daftar) => {
    setPeriode(nilai);
    const ada = daftar?.find((t) => t.periode === nilai);
    setForm(
      ada
        ? {
            target_omzet: String(ada.target_omzet || ""),
            target_laba: String(ada.target_laba || ""),
            target_order: String(ada.target_order || ""),
            target_pelanggan_baru: String(ada.target_pelanggan_baru || ""),
            catatan: ada.catatan ?? "",
          }
        : KOSONG,
    );
  };

  const simpan = async (e) => {
    e.preventDefault();
    setMenyimpan(true);
    try {
      const res = await misApi.simpanTarget({
        periode,
        target_omzet: Number(form.target_omzet) || 0,
        target_laba: Number(form.target_laba) || 0,
        target_order: Number(form.target_order) || 0,
        target_pelanggan_baru: Number(form.target_pelanggan_baru) || 0,
        catatan: form.catatan,
      });
      toast(res.message, "success");
      status.muatUlang();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMenyimpan(false);
    }
  };

  const hitungUlang = async () => {
    setMenghitung(true);
    try {
      const res = await misApi.snapshot(snapDari, snapSampai);
      toast(res.message, "success");
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMenghitung(false);
    }
  };

  return (
    <div className="grid grid-main">
      <div className="stack gap-16">
        <form className="card" onSubmit={simpan}>
          <div className="card-head">
            <div>
              <h3>Tetapkan target bulanan</h3>
              <p className="small muted">
                Target dipakai laporan eksekutif untuk menilai pencapaian, bukan cuma membandingkan
                dengan bulan lalu.
              </p>
            </div>
          </div>

          <div className="form-grid">
            <label className="field">
              <span>Bulan</span>
              <input
                type="month"
                value={periode}
                onChange={(e) => pilihPeriode(e.target.value, status.data?.data)}
                required
              />
            </label>
            <label className="field">
              <span>Target omzet (Rp)</span>
              <input type="number" min="0" step="1000" value={form.target_omzet} onChange={ubah("target_omzet")} />
            </label>
            <label className="field">
              <span>Target laba kotor (Rp)</span>
              <input type="number" min="0" step="1000" value={form.target_laba} onChange={ubah("target_laba")} />
            </label>
            <label className="field">
              <span>Target jumlah pesanan</span>
              <input type="number" min="0" value={form.target_order} onChange={ubah("target_order")} />
            </label>
            <label className="field">
              <span>Target pelanggan baru</span>
              <input
                type="number"
                min="0"
                value={form.target_pelanggan_baru}
                onChange={ubah("target_pelanggan_baru")}
              />
            </label>
            <label className="field">
              <span>Catatan (opsional)</span>
              <input
                maxLength={255}
                value={form.catatan}
                onChange={ubah("catatan")}
                placeholder="Misal: ada promo Ramadan"
              />
            </label>
          </div>

          <div className="row gap-12 mt-16">
            <button type="submit" className="btn" disabled={menyimpan}>
              {menyimpan ? "Menyimpan..." : `Simpan target ${namaBulan(periode)}`}
            </button>
          </div>
        </form>

        <div className="card">
          <div className="card-head">
            <h3>Riwayat target</h3>
          </div>
          <Muat status={status} pesan="Memuat target...">
            {(data) =>
              data.data.length === 0 ? (
                <p className="small muted">Belum ada target yang ditetapkan.</p>
              ) : (
                <div className="table-wrap">
                  <table style={{ minWidth: 720 }}>
                    <thead>
                      <tr>
                        <th>Bulan</th>
                        <th className="right">Omzet</th>
                        <th className="right">Laba</th>
                        <th className="right">Pesanan</th>
                        <th className="right">Pelanggan baru</th>
                        <th>Diubah</th>
                        <th />
                      </tr>
                    </thead>
                    <tbody>
                      {data.data.map((t) => (
                        <tr key={t.periode}>
                          <td>
                            <div className="strong">{namaBulan(t.periode)}</div>
                            {t.catatan && <div className="tiny muted">{t.catatan}</div>}
                            {t.periode === data.periode_berjalan && (
                              <span className="badge badge-aktif mt-8">Berjalan</span>
                            )}
                          </td>
                          <td className="right">{rupiah(t.target_omzet)}</td>
                          <td className="right">{rupiah(t.target_laba)}</td>
                          <td className="right">{angka(t.target_order)}</td>
                          <td className="right">{angka(t.target_pelanggan_baru)}</td>
                          <td className="tiny muted">
                            {tanggalJam(t.waktu_diubah)}
                            {t.dibuat_oleh && <div>oleh {t.dibuat_oleh}</div>}
                          </td>
                          <td className="right">
                            <button
                              type="button"
                              className="btn btn-sm btn-outline"
                              onClick={() => pilihPeriode(t.periode, data.data)}
                            >
                              Ubah
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )
            }
          </Muat>
        </div>
      </div>

      <div className="stack gap-16">
        <div className="card">
          <div className="card-head">
            <div>
              <h3>Ringkasan harian</h3>
              <p className="small muted">
                Angka harian dibekukan ke tabel ringkasan supaya laporan periodik cepat dan stabil.
                Hitung ulang setelah ada koreksi transaksi.
              </p>
            </div>
          </div>
          <div className="stack gap-12">
            <label className="field">
              <span className="tiny">Dari tanggal</span>
              <input type="date" value={snapDari} onChange={(e) => setSnapDari(e.target.value)} />
            </label>
            <label className="field">
              <span className="tiny">Sampai tanggal</span>
              <input type="date" value={snapSampai} onChange={(e) => setSnapSampai(e.target.value)} />
            </label>
            <button type="button" className="btn btn-ghost" onClick={hitungUlang} disabled={menghitung}>
              {menghitung ? "Menghitung..." : "🔄 Hitung ulang ringkasan"}
            </button>
          </div>
        </div>

        <div className="card">
          <div className="card-head">
            <div>
              <h3>Ekspor ke Excel</h3>
              <p className="small muted">Mengikuti periode yang dipilih di atas.</p>
            </div>
          </div>
          <div className="stack gap-8">
            <TombolEkspor href={misApi.urlEkspor("harian", params)}>Ringkasan harian</TombolEkspor>
            <TombolEkspor href={misApi.urlEkspor("produk", params)}>Analisis produk (ABC)</TombolEkspor>
            <TombolEkspor href={misApi.urlEkspor("pelanggan", params)}>Segmen pelanggan</TombolEkspor>
          </div>
          <p className="tiny muted mt-16">
            Ekspor ringkasan harian membaca tabel ringkasan, jadi hitung ulang dulu kalau datanya
            kosong.
          </p>
        </div>
      </div>
    </div>
  );
};

export default Target;
