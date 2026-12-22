import React, { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { dashboardApi } from "../../api/client";
import {
  BarChart,
  BarRow,
  DonutChart,
  Loading,
  PaymentBadge,
  StatCard,
  StatusBadge,
} from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import { LABEL_METODE, rupiah, rupiahSingkat, sejak } from "../../utils/format";

const WARNA_STATUS = {
  menunggu_pembayaran: "#d97706",
  dikonfirmasi: "#2563eb",
  diproses: "#7c3aed",
  siap_kirim: "#0369a1",
  dikirim: "#f2622a",
  selesai: "#16a34a",
  dibatalkan: "#dc2626",
};

const LABEL_RINGKAS = {
  menunggu_pembayaran: "Menunggu",
  dikonfirmasi: "Dikonfirmasi",
  diproses: "Dikemas",
  siap_kirim: "Siap kirim",
  dikirim: "Dikirim",
  selesai: "Selesai",
  dibatalkan: "Batal",
};

const ManagerDashboard = () => {
  const { user, toast } = useApp();
  const [data, setData] = useState(null);
  const [memuat, setMemuat] = useState(true);

  const muat = useCallback(async () => {
    try {
      // Admin yang membuka panel manager tetap melihat angka bisnis,
      // bukan ringkasan kantor miliknya sendiri.
      setData(await dashboardApi.load("manager"));
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  if (memuat || !data) {
    return (
      <>
        <DashboardHeader judul="Ringkasan bisnis" />
        <div className="dash-body">
          <Loading />
        </div>
      </>
    );
  }

  const r = data.ringkasan;
  const donut = Object.entries(data.distribusi_status)
    .filter(([, nilai]) => nilai > 0)
    .map(([status, nilai]) => ({
      label: LABEL_RINGKAS[status] ?? status,
      nilai,
      warna: WARNA_STATUS[status],
    }));

  const maksTop = Math.max(...data.top_produk.map((p) => p.qty_terjual), 1);
  const maksMetode = Math.max(...data.metode_pembayaran.map((m) => m.nilai), 1);
  const marginPersen =
    r.omzet_total > 0 ? Math.round((r.estimasi_laba / r.omzet_total) * 100) : 0;

  return (
    <>
      <DashboardHeader
        judul={`Ringkasan bisnis`}
        deskripsi={`Selamat datang kembali, ${user?.name}. Data diperbarui setiap kali halaman dibuka.`}
        aksi={
          <button type="button" className="btn btn-sm" onClick={muat}>
            Muat ulang
          </button>
        }
      />

      <div className="dash-body">
        {/* --------------------------------------------- kartu utama */}
        <div className="grid grid-4">
          <StatCard
            icon="💰"
            label="Omzet hari ini"
            value={rupiah(r.omzet_hari_ini)}
            foot={`${r.order_hari_ini} pesanan masuk hari ini`}
          />
          <StatCard
            icon="🍱"
            tone="blue"
            label="Produk terjual"
            value={r.produk_terjual}
            foot={`${r.produk_terjual_hari_ini} bungkus terjual hari ini`}
          />
          <StatCard
            icon="📈"
            tone="green"
            label="Omzet bulan ini"
            value={rupiah(r.omzet_bulan_ini)}
            foot={`Rata-rata ${rupiah(r.rata_rata_order)} per pesanan`}
          />
          <StatCard
            icon="🧮"
            tone="purple"
            label="Estimasi laba kotor"
            value={rupiahSingkat(r.estimasi_laba)}
            foot={`Sekitar ${marginPersen}% dari total omzet`}
          />
        </div>

        <div className="grid grid-4">
          <StatCard
            icon="🧾"
            tone="amber"
            label="Total pesanan"
            value={r.total_order}
            foot={`${data.distribusi_status.selesai} selesai · ${data.distribusi_status.dibatalkan} batal`}
          />
          <StatCard
            icon="🍔"
            label="Produk aktif"
            value={`${r.produk_aktif} / ${r.produk_total}`}
            foot={`${r.produk_stok_menipis} produk perlu restock`}
          />
          <StatCard
            icon="👥"
            tone="blue"
            label="Staff aktif"
            value={`${r.staff_aktif} / ${r.staff_total}`}
            foot="Yang bisa memproses pesanan"
          />
          <StatCard
            icon="🙋"
            tone="green"
            label="Customer terdaftar"
            value={r.jumlah_customer}
            foot="Akun pembeli di sistem"
          />
        </div>

        {/* ----------------------------------------------- grafik */}
        <div className="grid grid-main">
          <div className="card">
            <div className="card-head">
              <div>
                <h3>Omzet 7 hari terakhir</h3>
                <p className="small muted">Batang tertinggi adalah hari terbaik.</p>
              </div>
              <Link to="/manager/laporan" className="link-btn">
                Laporan lengkap →
              </Link>
            </div>
            <BarChart data={data.grafik_7_hari} />
          </div>

          <div className="card">
            <div className="card-head">
              <h3>Sebaran status pesanan</h3>
            </div>
            <DonutChart data={donut} />
          </div>
        </div>

        {/* ------------------------------------ produk & pembayaran */}
        <div className="grid grid-2">
          <div className="card">
            <div className="card-head">
              <h3>Produk terlaris</h3>
              <Link to="/manager/produk" className="link-btn">
                Kelola produk →
              </Link>
            </div>

            <div className="stack gap-4">
              {data.top_produk.map((p) => (
                <BarRow
                  key={p.id}
                  label={p.name}
                  nilai={p.qty_terjual}
                  maks={maksTop}
                  keterangan={`${p.qty_terjual} bungkus`}
                />
              ))}
            </div>

            <div className="alert alert-info small mt-16">
              Total omzet dari enam produk ini{" "}
              {rupiah(data.top_produk.reduce((s, p) => s + p.omzet, 0))}.
            </div>
          </div>

          <div className="card">
            <div className="card-head">
              <h3>Metode pembayaran</h3>
            </div>

            <div className="stack gap-4">
              {data.metode_pembayaran.map((m) => (
                <BarRow
                  key={m.metode}
                  label={LABEL_METODE[m.metode] ?? m.metode}
                  nilai={m.nilai}
                  maks={maksMetode}
                  keterangan={`${m.jumlah}x`}
                />
              ))}
            </div>

            <h3 className="mt-24 mb-16" style={{ fontSize: 16 }}>
              Kinerja staff
            </h3>
            <div className="table-wrap">
              <table style={{ minWidth: 320 }}>
                <thead>
                  <tr>
                    <th>Staff</th>
                    <th>Ditangani</th>
                    <th>Selesai</th>
                    <th className="right">Omzet</th>
                  </tr>
                </thead>
                <tbody>
                  {data.kinerja_staff.map((s) => (
                    <tr key={s.id}>
                      <td className="strong">{s.name}</td>
                      <td>{s.order_ditangani}</td>
                      <td>{s.order_selesai}</td>
                      <td className="right">{rupiahSingkat(s.total_omzet)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>

        {/* ------------------------------------------ perlu perhatian */}
        <div className="grid grid-2">
          <div className="card">
            <div className="card-head">
              <h3>Perlu perhatian</h3>
              <Link to="/manager/pesanan" className="link-btn">
                Buka pesanan →
              </Link>
            </div>

            {data.perlu_perhatian.length === 0 ? (
              <p className="small muted">
                Tidak ada pesanan yang tertahan. Operasional berjalan lancar.
              </p>
            ) : (
              <div className="stack gap-12">
                {data.perlu_perhatian.map((o) => (
                  <div key={o.id} className="row between gap-12 wrap">
                    <div>
                      <div className="small bold">
                        {o.order_code} · {o.customer_name}
                      </div>
                      <div className="tiny muted">
                        {rupiah(o.total_price)} · masuk {sejak(o.umur_menit)}
                      </div>
                    </div>
                    <div className="row gap-8">
                      <StatusBadge status={o.status} />
                      <PaymentBadge status={o.payment_status} />
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>

          <div className="card">
            <div className="card-head">
              <h3>Stok menipis</h3>
              <Link to="/manager/produk" className="link-btn">
                Tambah stok →
              </Link>
            </div>

            {data.stok_menipis.length === 0 ? (
              <p className="small muted">Semua menu masih punya stok aman.</p>
            ) : (
              <div className="stack gap-12">
                {data.stok_menipis.map((p) => (
                  <div key={p.id} className="row between gap-12">
                    <div>
                      <div className="small bold">{p.name}</div>
                      <div className="tiny muted">
                        {rupiah(p.price)} · batas aman {p.min_stock}
                      </div>
                    </div>
                    <span className={`badge badge-${p.stock === 0 ? "habis" : "menipis"}`}>
                      sisa {p.stock}
                    </span>
                  </div>
                ))}
              </div>
            )}
          </div>
        </div>
      </div>
    </>
  );
};

export default ManagerDashboard;
