import React, { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { dashboardApi, orderApi } from "../../api/client";
import OrderDetailModal from "../../components/OrderDetailModal";
import {
  EmptyState,
  Loading,
  PaymentBadge,
  StatCard,
  StatusBadge,
} from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import { LABEL_METODE, rupiah, sejak } from "../../utils/format";

const StaffDashboard = () => {
  const { user, toast } = useApp();
  const [data, setData] = useState(null);
  const [memuat, setMemuat] = useState(true);
  const [prosesId, setProsesId] = useState(null);
  const [detailId, setDetailId] = useState(null);

  const muat = useCallback(async () => {
    try {
      // Halaman ini selalu memakai bentuk data staff, walau yang membuka
      // manager atau admin.
      const res = await dashboardApi.load("staff");
      setData(res);
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  const majukan = async (order) => {
    setProsesId(order.id);
    try {
      const res = await orderApi.setStatus(order.id, order.next_action.status);
      toast(res.message, "success");
      await muat();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setProsesId(null);
    }
  };

  const sahkanBayar = async (order) => {
    setProsesId(order.id);
    try {
      const res = await orderApi.konfirmasi(order.id);
      toast(res.message, "success");
      await muat();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setProsesId(null);
    }
  };

  if (memuat || !data) {
    return (
      <>
        <DashboardHeader judul="Ringkasan staff" />
        <div className="dash-body">
          <Loading />
        </div>
      </>
    );
  }

  const r = data.ringkasan;

  return (
    <>
      <DashboardHeader
        judul={`Halo, ${user?.name?.split(" ")[0]}`}
        deskripsi="Semua yang perlu kamu kerjakan hari ini ada di halaman ini."
        aksi={
          <button type="button" className="btn btn-sm" onClick={muat}>
            Muat ulang
          </button>
        }
      />

      <div className="dash-body">
        {/* ------------------------------------------------ fokus kerja */}
        <div className="focus-banner">
          <div>
            <span className="eyebrow">Fokus sekarang</span>
            <h2>{data.fokus_hari_ini}</h2>
          </div>
          <Link to="/staff/pesanan" className="btn">
            Buka antrian pesanan
          </Link>
        </div>

        {/* ---------------------------------------------------- statistik */}
        <div className="grid grid-5">
          <StatCard
            icon="🔔"
            tone="amber"
            label="Pesanan baru"
            value={r.antrian_baru}
            foot="Menunggu dikonfirmasi"
          />
          <StatCard
            icon="👨‍🍳"
            tone="purple"
            label="Sedang diproses"
            value={r.sedang_diproses}
            foot="Dikonfirmasi + di dapur"
          />
          <StatCard
            icon="🛵"
            tone="blue"
            label="Siap / dikirim"
            value={r.siap_kirim}
            foot="Menunggu diantar"
          />
          <StatCard
            icon="✅"
            tone="green"
            label="Selesai hari ini"
            value={r.selesai_hari_ini}
            foot={`${r.porsi_hari_ini} bungkus diproses`}
          />
          <StatCard
            icon="💰"
            label="Omzet hari ini"
            value={rupiah(r.omzet_hari_ini)}
            foot={`${r.bayar_perlu_cek} pembayaran perlu dicek`}
          />
        </div>

        <div className="grid grid-main">
          {/* -------------------------------------------------- antrian */}
          <div className="card">
            <div className="card-head">
              <h3>Antrian kerja</h3>
              <Link to="/staff/pesanan" className="link-btn">
                Lihat semua →
              </Link>
            </div>

            {data.antrian.length === 0 ? (
              <EmptyState
                emoji="🎉"
                judul="Antrian kosong"
                pesan="Semua pesanan sudah selesai diproses."
              />
            ) : (
              <div className="stack gap-16">
                {data.antrian.slice(0, 6).map((o) => (
                  <div
                    key={o.id}
                    className={`queue-card${o.umur_menit > 30 && o.status === "menunggu_pembayaran" ? " urgent" : ""}`}
                  >
                    <div className="row between gap-12 wrap">
                      <div>
                        <div className="row gap-8 wrap">
                          <span className="bold">{o.order_code}</span>
                          <StatusBadge status={o.status} />
                          <PaymentBadge status={o.payment_status} />
                        </div>
                        <div className="small muted mt-8">
                          {o.customer_name} · {o.phone} · masuk {sejak(o.umur_menit)}
                        </div>
                      </div>
                      <div className="right">
                        <div className="price">{rupiah(o.total_price)}</div>
                        <div className="tiny muted">
                          {LABEL_METODE[o.payment_method] ?? o.payment_method}
                        </div>
                      </div>
                    </div>

                    <div className="queue-items">{o.ringkasan_item.join(" · ")}</div>

                    <div className="row between gap-12 wrap">
                      <span className="small muted">📍 {o.address}</span>

                      <div className="row gap-8 wrap">
                        <button
                          type="button"
                          className="btn btn-outline btn-sm"
                          onClick={() => setDetailId(o.id)}
                        >
                          Detail
                        </button>

                        {o.payment_status === "menunggu_verifikasi" && (
                          <button
                            type="button"
                            className="btn btn-success btn-sm"
                            disabled={prosesId === o.id}
                            onClick={() => sahkanBayar(o)}
                          >
                            Sahkan bayar
                          </button>
                        )}

                        {o.next_action && (
                          <button
                            type="button"
                            className="btn btn-sm"
                            disabled={prosesId === o.id}
                            onClick={() => majukan(o)}
                          >
                            {o.next_action.label}
                          </button>
                        )}
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>

          {/* ----------------------------------------------- stok menipis */}
          <div className="stack gap-16">
            <div className="card">
              <div className="card-head">
                <h3>Stok menipis</h3>
                <Link to="/staff/stok" className="link-btn">
                  Kelola →
                </Link>
              </div>

              {data.stok_menipis.length === 0 ? (
                <p className="small muted">Semua stok masih aman.</p>
              ) : (
                <div className="stack gap-12">
                  {data.stok_menipis.map((p) => (
                    <div key={p.id} className="row between gap-12">
                      <div>
                        <div className="small bold">{p.name}</div>
                        <div className="tiny muted">Batas aman {p.min_stock}</div>
                      </div>
                      <span className={`badge badge-${p.stock === 0 ? "habis" : "menipis"}`}>
                        sisa {p.stock}
                      </span>
                    </div>
                  ))}
                </div>
              )}
            </div>

            <div className="card">
              <h3 className="mb-16">Urutan kerja standar</h3>
              <ol className="stack gap-12 small" style={{ paddingLeft: 18 }}>
                <li>Konfirmasi pesanan baru maksimal 10 menit setelah masuk.</li>
                <li>Verifikasi bukti transfer sebelum dapur mulai memasak.</li>
                <li>Tandai <em>siap diantar</em> saat kemasan sudah ditutup.</li>
                <li>Ubah ke <em>dikirim</em> begitu kurir berangkat.</li>
                <li>Selesaikan pesanan setelah customer menerima.</li>
              </ol>
            </div>
          </div>
        </div>
      </div>

      {detailId && (
        <OrderDetailModal orderId={detailId} onClose={() => setDetailId(null)} />
      )}
    </>
  );
};

export default StaffDashboard;
