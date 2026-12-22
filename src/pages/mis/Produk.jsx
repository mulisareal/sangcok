import React, { useState } from "react";
import { misApi } from "../../api/client";
import { StatCard } from "../../components/ui";
import { rupiah } from "../../utils/format";
import { Kosong, Muat, PeriodeInfo, TombolEkspor } from "./komponen";
import { angka, persen, useMis } from "./misUtil";

const WARNA_KELAS = { A: "badge-aktif", B: "badge-menipis", C: "badge-abu" };

const SisaHari = ({ p }) => {
  if (p.stok === 0) return <span className="badge badge-habis">Habis</span>;
  if (p.perkiraan_hari_habis === null) return <span className="tiny muted">tidak bergerak</span>;
  const gawat = p.perkiraan_hari_habis <= 7;
  return (
    <span className={gawat ? "bold" : "muted"} style={gawat ? { color: "var(--red)" } : undefined}>
      ±{p.perkiraan_hari_habis} hari
    </span>
  );
};

const Produk = ({ params }) => {
  const status = useMis(misApi.produk, params);
  const [kelas, setKelas] = useState("semua");
  const [cari, setCari] = useState("");

  return (
    <Muat status={status}>
      {(data) => {
        const r = data.ringkasan;
        const kataKunci = cari.trim().toLowerCase();
        const daftar = data.produk.filter(
          (p) =>
            (kelas === "semua" || p.kelas === kelas) &&
            (!kataKunci || `${p.nama} ${p.varian ?? ""} ${p.kategori}`.toLowerCase().includes(kataKunci)),
        );

        return (
          <>
            <div className="row between gap-12 wrap">
              <PeriodeInfo periode={data.periode} banding={false} />
              <TombolEkspor href={misApi.urlEkspor("produk", params)}>Unduh analisis produk</TombolEkspor>
            </div>

            <div className="grid grid-4">
              <StatCard
                icon="📦"
                label="Produk terjual"
                value={`${r.produk_terjual} / ${r.produk_total}`}
                foot={`${r.produk_tidak_laku} produk aktif belum laku`}
              />
              <StatCard icon="💰" tone="green" label="Omzet produk" value={rupiah(r.omzet_total)} />
              <StatCard icon="📈" tone="blue" label="Laba kotor produk" value={rupiah(r.laba_total)} />
              <StatCard
                icon="🅰️"
                tone="purple"
                label="Komposisi kelas ABC"
                value={`${r.kelas.A} · ${r.kelas.B} · ${r.kelas.C}`}
                foot="Kelas A menyumbang ±80% omzet"
              />
            </div>

            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Analisis ABC (Pareto)</h3>
                  <p className="small muted">
                    Diurutkan dari penyumbang omzet terbesar. Kelas A stoknya jangan sampai kosong.
                  </p>
                </div>
              </div>

              <div className="row between gap-12 wrap mb-16">
                <div className="row gap-8 wrap">
                  {["semua", "A", "B", "C"].map((k) => (
                    <button
                      key={k}
                      type="button"
                      className={kelas === k ? "btn btn-sm" : "btn btn-sm btn-outline"}
                      onClick={() => setKelas(k)}
                    >
                      {k === "semua" ? "Semua" : `Kelas ${k}`}
                    </button>
                  ))}
                </div>
                <input
                  className="input"
                  placeholder="Cari produk..."
                  value={cari}
                  onChange={(e) => setCari(e.target.value)}
                  style={{ maxWidth: 240 }}
                />
              </div>

              <div className="table-wrap">
                <table style={{ minWidth: 960 }}>
                  <thead>
                    <tr>
                      <th>Produk</th>
                      <th>Kelas</th>
                      <th className="right">Qty</th>
                      <th className="right">Omzet</th>
                      <th className="right">Kontribusi</th>
                      <th className="right">Laba</th>
                      <th className="right">Margin</th>
                      <th className="right">Stok</th>
                      <th className="right">Perkiraan habis</th>
                    </tr>
                  </thead>
                  <tbody>
                    {daftar.map((p) => (
                      <tr key={p.id} style={p.is_aktif ? undefined : { opacity: 0.55 }}>
                        <td>
                          <div className="strong">{p.nama}</div>
                          <div className="tiny muted">
                            {p.kategori}
                            {p.varian ? ` · ${p.varian}` : ""}
                            {!p.is_aktif && " · nonaktif"}
                          </div>
                        </td>
                        <td>
                          <span className={`badge ${WARNA_KELAS[p.kelas]}`} title={p.arti_kelas}>
                            {p.kelas}
                          </span>
                        </td>
                        <td className="right">{angka(p.qty)}</td>
                        <td className="right">{rupiah(p.omzet)}</td>
                        <td className="right">
                          {persen(p.kontribusi_persen)}
                          <div className="tiny muted">kum. {persen(p.kumulatif_persen)}</div>
                        </td>
                        <td className="right">{rupiah(p.laba)}</td>
                        <td
                          className="right"
                          style={p.margin_persen < 20 ? { color: "var(--red)", fontWeight: 700 } : undefined}
                        >
                          {persen(p.margin_persen)}
                        </td>
                        <td className="right">
                          {angka(p.stok)}
                          {p.stok <= p.stok_minimum && p.stok > 0 && (
                            <div className="tiny" style={{ color: "var(--amber)" }}>
                              min {p.stok_minimum}
                            </div>
                          )}
                        </td>
                        <td className="right">
                          <SisaHari p={p} />
                        </td>
                      </tr>
                    ))}
                    {daftar.length === 0 && (
                      <tr>
                        <td colSpan={9} className="center muted">
                          Tidak ada produk yang cocok.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>

            <div className="grid grid-2">
              <div className="card">
                <div className="card-head">
                  <div>
                    <h3>Margin tipis (&lt; 20%)</h3>
                    <p className="small muted">Laku, tapi untungnya kecil per penjualan.</p>
                  </div>
                </div>
                <div className="stack gap-8">
                  {data.margin_tipis.map((p) => (
                    <div key={p.id} className="row between small">
                      <span>{p.nama}</span>
                      <span className="muted">
                        jual {rupiah(p.harga)} · modal {rupiah(p.harga_modal)} ·{" "}
                        <strong style={{ color: "var(--red)" }}>{persen(p.margin_persen)}</strong>
                      </span>
                    </div>
                  ))}
                  {data.margin_tipis.length === 0 && <Kosong>Semua produk yang laku marginnya sehat.</Kosong>}
                </div>
              </div>

              <div className="card">
                <div className="card-head">
                  <div>
                    <h3>Belum laku di periode ini</h3>
                    <p className="small muted">Produk aktif tanpa satu pun penjualan.</p>
                  </div>
                </div>
                <div className="stack gap-8">
                  {data.tidak_laku.map((p) => (
                    <div key={p.id} className="row between small">
                      <span>{p.nama}</span>
                      <span className="muted">stok {angka(p.stok)}</span>
                    </div>
                  ))}
                  {data.tidak_laku.length === 0 && <Kosong>Semua produk aktif terjual. 🎉</Kosong>}
                </div>
              </div>
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Produk;
