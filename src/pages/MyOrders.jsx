import React, { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { dashboardApi, orderApi } from "../api/client";
import {
  EmptyState,
  Loading,
  Modal,
  PaymentBadge,
  StatCard,
  StatusBadge,
} from "../components/ui";
import { useApp } from "../context/AppContext";
import {
  LABEL_METODE,
  LABEL_STATUS,
  URUTAN_STATUS,
  rupiah,
  tanggalJam,
} from "../utils/format";

const FILTER = [
  { value: "all", label: "Semua" },
  { value: "aktif", label: "Sedang berjalan" },
  { value: "selesai", label: "Selesai" },
  { value: "dibatalkan", label: "Dibatalkan" },
];

const MyOrders = () => {
  const { toast } = useApp();
  const navigate = useNavigate();

  const [ringkasan, setRingkasan] = useState(null);
  const [pesanan, setPesanan] = useState([]);
  const [filter, setFilter] = useState("all");
  const [memuat, setMemuat] = useState(true);
  const [detail, setDetail] = useState(null);
  const [prosesId, setProsesId] = useState(null);

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      const [dash, list] = await Promise.all([
        dashboardApi.load(),
        orderApi.list({ status: filter }),
      ]);
      setRingkasan(dash.ringkasan);
      setPesanan(list.data ?? []);
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [filter, toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  const bukaDetail = async (id) => {
    try {
      const res = await orderApi.detail(id);
      setDetail(res.data);
    } catch (err) {
      toast(err.message, "error");
    }
  };

  const sudahBayar = async (order) => {
    setProsesId(order.id);
    try {
      const res = await orderApi.bayar(order.id);
      toast(res.message, "success");
      await muat();
      if (detail?.id === order.id) bukaDetail(order.id);
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setProsesId(null);
    }
  };

  const batalkan = async (order) => {
    if (!window.confirm(`Batalkan pesanan ${order.order_code}?`)) return;

    setProsesId(order.id);
    try {
      const res = await orderApi.cancel(order.id, "Dibatalkan customer");
      toast(res.message, "success");
      setDetail(null);
      await muat();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setProsesId(null);
    }
  };

  return (
    <div className="container page">
      <div className="page-head">
        <div>
          <span className="eyebrow">Langkah 3 dari 3</span>
          <h1>Pesanan saya</h1>
          <p>Pantau setiap pesanan dari konfirmasi sampai tiba di rumah.</p>
        </div>
        <button type="button" className="btn btn-outline btn-sm" onClick={muat}>
          Muat ulang
        </button>
      </div>

      {ringkasan && (
        <div className="grid grid-4 mb-24">
          <StatCard
            icon="🧾"
            label="Total pesanan"
            value={ringkasan.total_pesanan}
            foot={`${ringkasan.pesanan_selesai} sudah selesai`}
          />
          <StatCard
            icon="⏳"
            label="Sedang berjalan"
            tone="amber"
            value={ringkasan.pesanan_aktif}
            foot="Masih diproses tim dapur"
          />
          <StatCard
            icon="🍱"
            label="Bungkus dibeli"
            tone="blue"
            value={ringkasan.total_porsi}
            foot="Akumulasi semua pesanan"
          />
          <StatCard
            icon="💳"
            label="Total belanja"
            tone="green"
            value={rupiah(ringkasan.total_belanja)}
            foot="Di luar pesanan yang dibatalkan"
          />
        </div>
      )}

      <div className="row gap-8 wrap mb-16">
        {FILTER.map((f) => (
          <button
            key={f.value}
            type="button"
            className={`btn btn-sm ${filter === f.value ? "" : "btn-outline"}`}
            onClick={() => setFilter(f.value)}
          >
            {f.label}
          </button>
        ))}
      </div>

      {memuat ? (
        <Loading />
      ) : pesanan.length === 0 ? (
        <EmptyState
          emoji="📭"
          judul="Belum ada pesanan di kategori ini"
          pesan="Yuk pilih menu, pesanannya akan muncul di sini."
          aksi={
            <button type="button" className="btn" onClick={() => navigate("/menu")}>
              Lihat menu
            </button>
          }
        />
      ) : (
        <div className="stack gap-16">
          {pesanan.map((o) => (
            <div key={o.id} className="card">
              <div className="row between gap-12 wrap mb-16">
                <div>
                  <div className="row gap-8 wrap">
                    <span className="bold">{o.order_code}</span>
                    <StatusBadge status={o.status} />
                    <PaymentBadge status={o.payment_status} />
                  </div>
                  <div className="small muted mt-8">
                    {tanggalJam(o.created_at)} · {o.total_item} bungkus ·{" "}
                    {LABEL_METODE[o.payment_method] ?? o.payment_method}
                  </div>
                </div>
                <div className="right">
                  <div className="price">{rupiah(o.total_price)}</div>
                </div>
              </div>

              {o.ringkasan_item?.length > 0 && (
                <div className="queue-items mb-16">{o.ringkasan_item.join(" · ")}</div>
              )}

              {/* progres status */}
              {o.status !== "dibatalkan" && (
                <div className="row gap-4 mb-16" style={{ alignItems: "stretch" }}>
                  {URUTAN_STATUS.map((s) => {
                    const posisi = URUTAN_STATUS.indexOf(o.status);
                    const lewat = URUTAN_STATUS.indexOf(s) <= posisi;
                    return (
                      <div key={s} style={{ flex: 1 }} title={LABEL_STATUS[s]}>
                        <div
                          style={{
                            height: 6,
                            borderRadius: 999,
                            background: lewat ? "var(--brand)" : "var(--line)",
                          }}
                        />
                      </div>
                    );
                  })}
                </div>
              )}

              <div className="row between gap-12 wrap">
                <span className="small muted">{o.customer_hint}</span>

                <div className="row gap-8 wrap">
                  <button
                    type="button"
                    className="btn btn-outline btn-sm"
                    onClick={() => bukaDetail(o.id)}
                  >
                    Lihat detail
                  </button>

                  {o.payment_status === "belum_bayar" &&
                    o.payment_method !== "cod" &&
                    o.status !== "dibatalkan" && (
                      <button
                        type="button"
                        className="btn btn-sm"
                        disabled={prosesId === o.id}
                        onClick={() => sudahBayar(o)}
                      >
                        Saya sudah bayar
                      </button>
                    )}

                  {o.status === "menunggu_pembayaran" && (
                    <button
                      type="button"
                      className="btn btn-outline btn-sm"
                      disabled={prosesId === o.id}
                      onClick={() => batalkan(o)}
                    >
                      Batalkan
                    </button>
                  )}
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {detail && (
        <Modal
          lebar
          judul={`Pesanan ${detail.order_code}`}
          deskripsi={`Dibuat ${tanggalJam(detail.created_at)}`}
          onClose={() => setDetail(null)}
        >
          <div className="row gap-8 wrap mb-16">
            <StatusBadge status={detail.status} />
            <PaymentBadge status={detail.payment_status} />
            <span className="badge plain">
              {LABEL_METODE[detail.payment_method] ?? detail.payment_method}
            </span>
          </div>

          <div className="card mb-16" style={{ background: "var(--brand-softer)" }}>
            <div className="small muted">Dikirim ke</div>
            <div className="bold">{detail.customer_name} · {detail.phone}</div>
            <div className="small">{detail.address}</div>
            {detail.note && <div className="small muted mt-8">Catatan: {detail.note}</div>}
          </div>

          <h4 className="mb-8">Rincian item</h4>
          <div className="stack gap-8 mb-16">
            {detail.items.map((item) => (
              <div key={item.name} className="row between small">
                <span>
                  {item.name} <span className="muted">×{item.qty}</span>
                </span>
                <span className="bold">{rupiah(item.subtotal)}</span>
              </div>
            ))}
            <div className="summary-row">
              <span className="muted">Ongkos kirim</span>
              <span>{detail.shipping_fee === 0 ? "Gratis" : rupiah(detail.shipping_fee)}</span>
            </div>
            <div className="summary-total">
              <span>Total</span>
              <span>{rupiah(detail.total_price)}</span>
            </div>
          </div>

          <h4 className="mb-16">Riwayat proses</h4>
          <div className="timeline">
            {detail.timeline.map((t, i) => (
              <div
                key={`${t.status}-${i}`}
                className={`timeline-item ${i === detail.timeline.length - 1 ? "current" : "done"}`}
              >
                <div className="bold small">{t.label}</div>
                <div className="tiny muted">
                  {tanggalJam(t.created_at)}
                  {t.oleh ? ` · ${t.oleh}` : ""}
                </div>
                {t.note && <div className="tiny muted">{t.note}</div>}
              </div>
            ))}
          </div>

          {detail.status === "dibatalkan" && detail.cancel_reason && (
            <div className="alert alert-error mt-16">
              Alasan pembatalan: {detail.cancel_reason}
            </div>
          )}
        </Modal>
      )}
    </div>
  );
};

export default MyOrders;
