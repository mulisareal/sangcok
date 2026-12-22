import React, { useCallback, useEffect, useState } from "react";
import { reportApi } from "../../api/client";
import { BarChart, BarRow, Loading, StatCard } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import { LABEL_METODE, rupiah, tanggal } from "../../utils/format";

const hariLalu = (n) => {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return d.toISOString().slice(0, 10);
};

const PRESET = [
  { label: "7 hari", from: hariLalu(6) },
  { label: "30 hari", from: hariLalu(29) },
  { label: "90 hari", from: hariLalu(89) },
];

const ManagerReports = () => {
  const { toast } = useApp();
  const [from, setFrom] = useState(hariLalu(29));
  const [to, setTo] = useState(hariLalu(0));
  const [data, setData] = useState(null);
  const [memuat, setMemuat] = useState(true);

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      setData(await reportApi.load(from, to));
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [from, to, toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  const unduhCsv = () => {
    if (!data) return;

    const baris = [
      ["Tanggal", "Jumlah Order", "Omzet"],
      ...data.harian.map((h) => [h.tanggal, h.jumlah_order, h.omzet]),
    ];
    const isi = baris.map((b) => b.join(",")).join("\n");
    const url = URL.createObjectURL(new Blob([isi], { type: "text/csv;charset=utf-8" }));

    const a = document.createElement("a");
    a.href = url;
    a.download = `laporan-sangcok-${from}-sampai-${to}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  };

  return (
    <>
      <DashboardHeader
        judul="Laporan penjualan"
        deskripsi="Bandingkan periode berjalan dengan periode sebelumnya yang sama panjang."
        aksi={
          <button type="button" className="btn btn-sm btn-outline" onClick={unduhCsv}>
            Unduh CSV
          </button>
        }
      />

      <div className="dash-body">
        <div className="card">
          <div className="row between gap-16 wrap">
            <div className="row gap-12 wrap">
              <label className="field">
                <span className="tiny">Dari tanggal</span>
                <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
              </label>
              <label className="field">
                <span className="tiny">Sampai tanggal</span>
                <input type="date" value={to} onChange={(e) => setTo(e.target.value)} />
              </label>
            </div>

            <div className="row gap-8 wrap">
              {PRESET.map((p) => (
                <button
                  key={p.label}
                  type="button"
                  className="btn btn-sm btn-outline"
                  onClick={() => {
                    setFrom(p.from);
                    setTo(hariLalu(0));
                  }}
                >
                  {p.label} terakhir
                </button>
              ))}
            </div>
          </div>
        </div>

        {memuat || !data ? (
          <Loading pesan="Menghitung laporan..." />
        ) : (
          <>
            <div className="grid grid-4">
              <StatCard
                icon="💰"
                label="Omzet periode ini"
                value={rupiah(data.ringkasan.omzet)}
                delta={data.ringkasan.pertumbuhan_persen}
                foot={`Periode sebelumnya ${rupiah(data.ringkasan.omzet_sebelumnya)}`}
              />
              <StatCard
                icon="🧾"
                tone="blue"
                label="Jumlah pesanan"
                value={data.ringkasan.jumlah_order}
                foot={`Rata-rata ${rupiah(data.ringkasan.rata_rata_order)} per pesanan`}
              />
              <StatCard
                icon="🍱"
                tone="green"
                label="Produk terjual"
                value={data.ringkasan.produk_terjual}
                foot={`Selama ${data.periode.hari} hari`}
              />
              <StatCard
                icon="🚫"
                tone="red"
                label="Pesanan batal"
                value={data.ringkasan.order_batal}
                foot={`Nilai ${rupiah(data.ringkasan.nilai_batal)}`}
              />
            </div>

            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Tren omzet harian</h3>
                  <p className="small muted">
                    {tanggal(data.periode.from)} sampai {tanggal(data.periode.to)}
                  </p>
                </div>
              </div>

              {data.harian.length === 0 ? (
                <p className="small muted">Belum ada transaksi pada rentang ini.</p>
              ) : (
                <BarChart data={data.harian} tinggi={220} />
              )}
            </div>

            <div className="grid grid-2">
              <div className="card">
                <div className="card-head">
                  <h3>Penjualan per kategori</h3>
                </div>
                <div className="stack gap-4">
                  {data.per_kategori.map((k) => (
                    <BarRow
                      key={k.kategori}
                      label={k.kategori}
                      nilai={k.omzet}
                      maks={Math.max(...data.per_kategori.map((x) => x.omzet), 1)}
                      keterangan={`${k.qty} bungkus`}
                    />
                  ))}
                  {data.per_kategori.length === 0 && (
                    <p className="small muted">Belum ada data.</p>
                  )}
                </div>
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
                      maks={Math.max(...data.per_metode.map((x) => x.nilai), 1)}
                      keterangan={`${m.jumlah}x`}
                    />
                  ))}
                  {data.per_metode.length === 0 && (
                    <p className="small muted">Belum ada data.</p>
                  )}
                </div>
              </div>
            </div>

            <div className="card">
              <div className="card-head">
                <h3>Produk terjual pada periode ini</h3>
              </div>

              <div className="table-wrap">
                <table style={{ minWidth: 480 }}>
                  <thead>
                    <tr>
                      <th>#</th>
                      <th>Produk</th>
                      <th>Qty terjual</th>
                      <th className="right">Omzet</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.per_produk.map((p, i) => (
                      <tr key={p.nama}>
                        <td className="muted">{i + 1}</td>
                        <td className="strong">{p.nama}</td>
                        <td>{p.qty}</td>
                        <td className="right">{rupiah(p.omzet)}</td>
                      </tr>
                    ))}
                    {data.per_produk.length === 0 && (
                      <tr>
                        <td colSpan={4} className="center muted">
                          Belum ada penjualan pada rentang tanggal ini.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>
          </>
        )}
      </div>
    </>
  );
};

export default ManagerReports;
