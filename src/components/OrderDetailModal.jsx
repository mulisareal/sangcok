import React, { useEffect, useState } from "react";
import { orderApi } from "../api/client";
import { useApp } from "../context/AppContext";
import { LABEL_METODE, rupiah, tanggalJam } from "../utils/format";
import { Loading, Modal, PaymentBadge, StatusBadge } from "./ui";

/** Modal detail pesanan, dipakai halaman staff dan manager. */
const OrderDetailModal = ({ orderId, onClose }) => {
  const { toast } = useApp();
  const [data, setData] = useState(null);

  useEffect(() => {
    let aktif = true;

    orderApi
      .detail(orderId)
      .then((res) => aktif && setData(res.data))
      .catch((err) => {
        toast(err.message, "error");
        onClose();
      });

    return () => {
      aktif = false;
    };
  }, [orderId, toast, onClose]);

  return (
    <Modal
      lebar
      judul={data ? `Pesanan ${data.order_code}` : "Memuat pesanan"}
      deskripsi={data ? tanggalJam(data.created_at) : ""}
      onClose={onClose}
    >
      {!data ? (
        <Loading />
      ) : (
        <>
          <div className="row gap-8 wrap mb-16">
            <StatusBadge status={data.status} />
            <PaymentBadge status={data.payment_status} />
            <span className="badge plain">
              {LABEL_METODE[data.payment_method] ?? data.payment_method}
            </span>
            {data.staff_name && (
              <span className="badge plain">Ditangani {data.staff_name}</span>
            )}
          </div>

          <div className="grid grid-2 mb-16">
            <div className="card" style={{ background: "var(--brand-softer)" }}>
              <div className="small muted">Customer</div>
              <div className="bold">{data.customer_name}</div>
              <div className="small">{data.phone}</div>
              <div className="small mt-8">{data.address}</div>
              {data.note && (
                <div className="small muted mt-8">Catatan: {data.note}</div>
              )}
            </div>

            <div className="card" style={{ background: "var(--brand-softer)" }}>
              <div className="small muted">Nilai transaksi</div>
              <div className="price">{rupiah(data.total_price)}</div>
              <div className="small mt-8">
                Subtotal {rupiah(data.subtotal)} · Ongkir{" "}
                {data.shipping_fee === 0 ? "gratis" : rupiah(data.shipping_fee)}
              </div>
              <div className="small muted mt-8">{data.total_item} bungkus</div>
            </div>
          </div>

          <h4 className="mb-8">Item pesanan</h4>
          <div className="table-wrap mb-16">
            <table style={{ minWidth: 380 }}>
              <thead>
                <tr>
                  <th>Menu</th>
                  <th>Harga</th>
                  <th>Qty</th>
                  <th className="right">Subtotal</th>
                </tr>
              </thead>
              <tbody>
                {data.items.map((item) => (
                  <tr key={item.name}>
                    <td className="strong">{item.name}</td>
                    <td>{rupiah(item.price)}</td>
                    <td>{item.qty}</td>
                    <td className="right">{rupiah(item.subtotal)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <h4 className="mb-16">Riwayat status</h4>
          <div className="timeline">
            {data.timeline.map((t, i) => (
              <div
                key={`${t.status}-${i}`}
                className={`timeline-item ${i === data.timeline.length - 1 ? "current" : "done"}`}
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
        </>
      )}
    </Modal>
  );
};

export default OrderDetailModal;
