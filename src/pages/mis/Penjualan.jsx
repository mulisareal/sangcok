import React from "react";
import { misApi } from "../../api/client";
import { BarChart, BarRow } from "../../components/ui";
import { LABEL_METODE, rupiah } from "../../utils/format";
import { Kosong, Muat, PeriodeInfo, TrendChart } from "./komponen";
import { angka, persen, useMis } from "./misUtil";

const Penjualan = ({ params }) => {
  const status = useMis(misApi.penjualan, params);

  return (
    <Muat status={status}>
      {(data) => {
        const totalOmzet = data.tren.reduce((s, d) => s + d.omzet, 0);
        const totalOrder = data.tren.reduce((s, d) => s + d.jumlah_order, 0);
        const hariAktif = data.tren.filter((d) => d.jumlah_order > 0).length;
        const maksKategori = Math.max(...data.per_kategori.map((k) => k.omzet), 1);
        const maksMetode = Math.max(...data.per_metode.map((m) => m.nilai), 1);

        return (
          <>
            <PeriodeInfo periode={data.periode} banding={false} />

            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Tren omzet harian</h3>
                  <p className="small muted">
                    {rupiah(totalOmzet)} dari {angka(totalOrder)} pesanan · ada transaksi di{" "}
                    {hariAktif} dari {data.tren.length} hari
                  </p>
                </div>
              </div>
              <TrendChart data={data.tren} />
            </div>

            <div className="grid grid-2">
              <div className="card">
                <div className="card-head">
                  <h3>Omzet per kategori</h3>
                </div>
                <div className="stack gap-4">
                  {data.per_kategori.map((k) => (
                    <BarRow
                      key={k.kategori}
                      label={`${k.ikon} ${k.kategori}`}
                      nilai={k.omzet}
                      maks={maksKategori}
                      keterangan={`${persen(k.porsi_persen)} · ${rupiah(k.omzet)}`}
                    />
                  ))}
                  {data.per_kategori.length === 0 && <Kosong />}
                </div>

                {data.per_kategori.length > 0 && (
                  <div className="table-wrap mt-16">
                    <table style={{ minWidth: 380 }}>
                      <thead>
                        <tr>
                          <th>Kategori</th>
                          <th className="right">Qty</th>
                          <th className="right">Laba kotor</th>
                        </tr>
                      </thead>
                      <tbody>
                        {data.per_kategori.map((k) => (
                          <tr key={k.kategori}>
                            <td>{k.kategori}</td>
                            <td className="right">{angka(k.qty)}</td>
                            <td className="right">{rupiah(k.laba)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </div>

              <div className="card">
                <div className="card-head">
                  <h3>Metode pembayaran</h3>
                </div>
                <div className="stack gap-4">
                  {data.per_metode.map((m) => (
                    <BarRow
                      key={m.metode}
                      label={LABEL_METODE[m.metode] ?? m.metode}
                      nilai={m.nilai}
                      maks={maksMetode}
                      keterangan={`${m.jumlah}x · ${rupiah(m.nilai)}`}
                    />
                  ))}
                  {data.per_metode.length === 0 && <Kosong />}
                </div>
              </div>
            </div>

            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Pola hari dalam seminggu</h3>
                  <p className="small muted">
                    {data.hari_terbaik
                      ? `Hari paling ramai: ${data.hari_terbaik}. Siapkan stok dan staff lebih banyak di hari itu.`
                      : "Belum cukup data untuk melihat pola."}
                  </p>
                </div>
              </div>
              <BarChart
                data={data.pola_hari.map((h) => ({ ...h, label: h.hari.slice(0, 3) }))}
                tinggi={200}
              />
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Penjualan;
