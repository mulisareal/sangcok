import React, { useState } from "react";
import { dssApi } from "../../api/client";
import { StatCard } from "../../components/ui";
import { rupiah, tanggal } from "../../utils/format";
import { Kosong, LencanaTingkat, Muat, PenjelasanModel } from "./komponen";
import { IKON_TINGKAT, LABEL_TINGKAT, angka, desimal, useDss } from "./dssUtil";

/**
 * Saran pengadaan stok.
 *
 * Menjawab dua pertanyaan sekaligus: kapan harus memesan, dan berapa
 * banyak. Titik pesan menjawab yang pertama, EOQ menjawab yang kedua.
 */

const SARING = [
  { kunci: "semua", label: "Semua produk" },
  { kunci: "kritis", label: "Pesan sekarang" },
  { kunci: "segera", label: "Siapkan pesanan" },
  { kunci: "aman", label: "Stok cukup" },
  { kunci: "tidak_bergerak", label: "Tidak bergerak" },
];

const Pengadaan = ({ params }) => {
  const status = useDss(dssApi.pengadaan, params);
  const [saring, setSaring] = useState("semua");

  return (
    <Muat status={status} pesan="Menghitung titik pesan dan jumlah pemesanan...">
      {(data) => {
        const r = data.ringkasan;
        const pa = data.parameter;
        const daftar =
          saring === "semua" ? data.produk : data.produk.filter((p) => p.tingkat === saring);

        return (
          <>
            <PenjelasanModel ikon="📦" judul="Cara angka ini dihitung">
              <b>Titik pesan</b> = (permintaan harian × lama pengadaan) + stok pengaman.
              Begitu stok menyentuh angka itu, barang harus dipesan supaya tidak kosong
              saat kiriman datang. <b>Stok pengaman</b> = Z × simpangan baku × √lama
              pengadaan, jadi produk yang permintaannya naik-turun dapat bantalan lebih
              tebal. <b>EOQ</b> mencari jumlah pesanan yang paling hemat, titik tengah
              antara terlalu sering memesan dan memborong sekaligus.
            </PenjelasanModel>

            <div className="card">
              <div className="row gap-16 wrap small">
                <span>
                  Lama pengadaan <b>{desimal(pa.lead_time_hari, 0)} hari</b>
                </span>
                <span>
                  Tingkat layanan <b>{desimal(pa.tingkat_layanan, 0)}%</b> (Z = {desimal(pa.nilai_z)})
                </span>
                <span>
                  Biaya sekali pesan <b>{rupiah(pa.biaya_pesan)}</b>
                </span>
                <span>
                  Biaya simpan <b>{desimal(pa.biaya_simpan_persen, 0)}%</b> per tahun
                </span>
              </div>
              <p className="tiny muted mt-8">
                Keempat asumsi ini bisa kamu ubah di tab Asumsi, dan seluruh angka di
                halaman ini akan ikut menyesuaikan.
              </p>
            </div>

            <div className="grid grid-4">
              <StatCard
                icon="🔴"
                tone="red"
                label="Pesan sekarang"
                value={r.kritis}
                foot="Stok sudah menyentuh titik pesan"
              />
              <StatCard
                icon="🟠"
                tone="amber"
                label="Siapkan pesanan"
                value={r.segera}
                foot="Akan menyentuh titik pesan sebentar lagi"
              />
              <StatCard
                icon="🟢"
                tone="green"
                label="Stok cukup"
                value={r.aman}
                foot={`${r.tidak_bergerak} produk tidak bergerak`}
              />
              <StatCard
                icon="💰"
                tone="purple"
                label="Perkiraan biaya pengadaan"
                value={rupiah(r.total_biaya_pengadaan)}
                foot={`untuk ${r.produk_perlu_pesan} produk`}
              />
            </div>

            <div className="card">
              <div className="row gap-8 wrap">
                {SARING.map((s) => (
                  <button
                    key={s.kunci}
                    type="button"
                    className={`btn btn-sm ${saring === s.kunci ? "" : "btn-outline"}`}
                    onClick={() => setSaring(s.kunci)}
                  >
                    {s.label}
                  </button>
                ))}
              </div>
            </div>

            {daftar.length === 0 ? (
              <div className="card">
                <Kosong>Tidak ada produk pada golongan ini.</Kosong>
              </div>
            ) : (
              <div className="table-wrap">
                <table style={{ minWidth: 1000 }}>
                  <thead>
                    <tr>
                      <th>Produk</th>
                      <th>Status</th>
                      <th className="right">Stok</th>
                      <th className="right">Permintaan/hari</th>
                      <th className="right">Stok pengaman</th>
                      <th className="right">Titik pesan</th>
                      <th className="right">EOQ</th>
                      <th className="right">Disarankan pesan</th>
                      <th>Paling lambat</th>
                    </tr>
                  </thead>
                  <tbody>
                    {daftar.map((p) => (
                      <tr key={p.id}>
                        <td>
                          <div className="strong">{p.nama}</div>
                          <div className="tiny muted">{p.kategori}</div>
                        </td>
                        <td>
                          <LencanaTingkat
                            tingkat={p.tingkat}
                            label={`${IKON_TINGKAT[p.tingkat]} ${LABEL_TINGKAT[p.tingkat]}`}
                          />
                          <div className="tiny muted mt-8" style={{ maxWidth: "30ch" }}>
                            {p.saran}
                          </div>
                        </td>
                        <td className="right">
                          <b>{angka(p.stok)}</b>
                          {p.hari_sampai_habis !== null && (
                            <div className="tiny muted">±{p.hari_sampai_habis} hari lagi</div>
                          )}
                        </td>
                        <td className="right">{desimal(p.permintaan_harian)}</td>
                        <td className="right">{angka(p.stok_pengaman)}</td>
                        <td className="right bold">{angka(p.titik_pesan)}</td>
                        <td className="right muted">{p.eoq === null ? "-" : angka(p.eoq)}</td>
                        <td className="right">
                          {p.jumlah_disarankan > 0 ? (
                            <>
                              <b style={{ color: "var(--brand-dark)" }}>
                                {angka(p.jumlah_disarankan)}
                              </b>
                              <div className="tiny muted">{rupiah(p.biaya_pengadaan)}</div>
                            </>
                          ) : (
                            <span className="muted">-</span>
                          )}
                        </td>
                        <td className="small muted">
                          {p.pesan_sebelum ? tanggal(p.pesan_sebelum) : "-"}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </>
        );
      }}
    </Muat>
  );
};

export default Pengadaan;
