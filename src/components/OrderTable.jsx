import React, { useState } from "react";
import { orderApi } from "../api/client";
import { useApp } from "../context/AppContext";
import { LABEL_METODE, rupiah, sejak, tanggalJam } from "../utils/format";
import OrderDetailModal from "./OrderDetailModal";
import { EmptyState, PaymentBadge, StatusBadge } from "./ui";

/**
 * Tabel pesanan dengan tombol aksi.
 * Dipakai halaman staff dan manager, jadi logika aksinya hanya ditulis sekali.
 */
const OrderTable = ({ pesanan = [], onRefresh, bolehBatal = true }) => {
  const { toast } = useApp();
  const [prosesId, setProsesId] = useState(null);
  const [detailId, setDetailId] = useState(null);

  const jalankan = async (id, fn) => {
    setProsesId(id);
    try {
      const res = await fn();
      toast(res.message, "success");
      await onRefresh?.();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setProsesId(null);
    }
  };

  if (pesanan.length === 0) {
    return (
      <EmptyState
        emoji="✅"
        judul="Tidak ada pesanan di filter ini"
        pesan="Coba ganti filter status atau kata kunci pencarian."
      />
    );
  }

  return (
    <>
      <div className="table-wrap">
        <table style={{ minWidth: 940 }}>
          <thead>
            <tr>
              <th>Pesanan</th>
              <th>Customer</th>
              <th>Item</th>
              <th>Total</th>
              <th>Status</th>
              <th>Pembayaran</th>
              <th className="right">Aksi berikutnya</th>
            </tr>
          </thead>
          <tbody>
            {pesanan.map((o) => (
              <tr key={o.id}>
                <td>
                  <div className="strong">{o.order_code}</div>
                  <div className="tiny muted">{tanggalJam(o.created_at)}</div>
                </td>

                <td>
                  <div className="strong">{o.customer_name}</div>
                  <div className="tiny muted">{o.phone}</div>
                </td>

                <td style={{ maxWidth: 220 }}>
                  <div className="tiny">
                    {o.ringkasan_item?.length
                      ? o.ringkasan_item.join(", ")
                      : `${o.total_item} bungkus`}
                  </div>
                </td>

                <td>
                  <div className="strong">{rupiah(o.total_price)}</div>
                  <div className="tiny muted">
                    {LABEL_METODE[o.payment_method] ?? o.payment_method}
                  </div>
                </td>

                <td>
                  <StatusBadge status={o.status} />
                  {o.staff_name && (
                    <div className="tiny muted mt-8">oleh {o.staff_name}</div>
                  )}
                </td>

                <td>
                  <PaymentBadge status={o.payment_status} />
                </td>

                <td className="right">
                  <div className="row gap-8 wrap" style={{ justifyContent: "flex-end" }}>
                    {o.payment_status === "menunggu_verifikasi" && (
                      <button
                        type="button"
                        className="btn btn-sm btn-success"
                        disabled={prosesId === o.id}
                        onClick={() => jalankan(o.id, () => orderApi.konfirmasi(o.id))}
                      >
                        Sahkan bayar
                      </button>
                    )}

                    {o.next_action && (
                      <button
                        type="button"
                        className="btn btn-sm"
                        disabled={prosesId === o.id}
                        onClick={() =>
                          jalankan(o.id, () =>
                            orderApi.setStatus(o.id, o.next_action.status),
                          )
                        }
                      >
                        {o.next_action.label}
                      </button>
                    )}

                    <button
                      type="button"
                      className="btn btn-outline btn-sm"
                      onClick={() => setDetailId(o.id)}
                    >
                      Detail
                    </button>

                    {bolehBatal &&
                      !["selesai", "dibatalkan"].includes(o.status) && (
                        <button
                          type="button"
                          className="btn btn-outline btn-sm"
                          disabled={prosesId === o.id}
                          onClick={() => {
                            const alasan = window.prompt(
                              `Alasan pembatalan ${o.order_code}?`,
                              "Stok habis",
                            );
                            if (alasan === null) return;
                            jalankan(o.id, () => orderApi.cancel(o.id, alasan));
                          }}
                        >
                          Batalkan
                        </button>
                      )}
                  </div>
                  {o.umur_menit !== undefined && (
                    <div className="tiny muted mt-8">masuk {sejak(o.umur_menit)}</div>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {detailId && (
        <OrderDetailModal orderId={detailId} onClose={() => setDetailId(null)} />
      )}
    </>
  );
};

export default OrderTable;
