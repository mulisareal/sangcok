import React, { useState } from "react";
import { useNavigate } from "react-router-dom";
import { orderApi } from "../api/client";
import { EmptyState } from "../components/ui";
import { useApp } from "../context/AppContext";
import { rupiah } from "../utils/format";

/** Nilainya mengikuti ENUM kolom pembayaran.metode_bayar. */
const METODE = [
  {
    value: "transfer_bank",
    icon: "🏦",
    judul: "Transfer Bank",
    teks: "BCA 1234567890 a.n. Sangcok Nusantara",
  },
  {
    value: "e_wallet",
    icon: "📱",
    judul: "E-Wallet",
    teks: "GoPay, OVO, atau Dana ke 0812-0000-0000",
  },
  {
    value: "qris",
    icon: "🔳",
    judul: "QRIS",
    teks: "Pindai kode QR dari semua aplikasi pembayaran",
  },
  {
    value: "cod",
    icon: "💵",
    judul: "Bayar di Tempat",
    teks: "Siapkan uang pas saat kurir tiba",
  },
];

const Checkout = () => {
  const { cart, subtotal, ongkir, total, jumlahItem, user, kosongkanKeranjang, toast } =
    useApp();
  const navigate = useNavigate();

  const [form, setForm] = useState({
    phone: user?.phone ?? "",
    address: user?.address ?? "",
    note: "",
    payment_method: "transfer_bank",
  });
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const [berhasil, setBerhasil] = useState(null);

  const ubah = (e) => setForm((p) => ({ ...p, [e.target.name]: e.target.value }));

  const kirim = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError("");

    try {
      const res = await orderApi.create({
        ...form,
        items: cart.map((item) => ({ id: item.id, qty: item.qty })),
      });
      setBerhasil(res.order);
      kosongkanKeranjang();
      toast("Pesanan berhasil dibuat", "success");
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  if (berhasil) {
    const metode = METODE.find((m) => m.value === form.payment_method);

    return (
      <div className="container page">
        <div className="card" style={{ maxWidth: 620, margin: "0 auto", textAlign: "center" }}>
          <div style={{ fontSize: 52 }}>🎉</div>
          <h1 className="mt-8">Pesanan diterima</h1>
          <p className="muted mt-8">
            Nomor pesanan kamu <strong>{berhasil.order_code}</strong>. Staff akan
            mengonfirmasi sebentar lagi.
          </p>

          <div className="card mt-16" style={{ background: "var(--brand-softer)", textAlign: "left" }}>
            <div className="summary-row">
              <span className="muted">Subtotal</span>
              <span>{rupiah(berhasil.subtotal)}</span>
            </div>
            <div className="summary-row">
              <span className="muted">Ongkos kirim</span>
              <span>{berhasil.shipping_fee === 0 ? "Gratis" : rupiah(berhasil.shipping_fee)}</span>
            </div>
            <div className="summary-total">
              <span>Total bayar</span>
              <span>{rupiah(berhasil.total_price)}</span>
            </div>
            <div className="alert alert-info mt-16 small">
              <strong>{metode?.judul}:</strong> {metode?.teks}
              {form.payment_method !== "cod" &&
                " Setelah transfer, tekan tombol Sudah bayar di halaman pesanan supaya staff bisa memverifikasi."}
            </div>
          </div>

          <div className="row gap-12 mt-24" style={{ justifyContent: "center" }}>
            <button type="button" className="btn" onClick={() => navigate("/pesanan")}>
              Lacak pesanan
            </button>
            <button
              type="button"
              className="btn btn-outline"
              onClick={() => navigate("/menu")}
            >
              Pesan lagi
            </button>
          </div>
        </div>
      </div>
    );
  }

  if (cart.length === 0) {
    return (
      <div className="container page">
        <EmptyState
          emoji="🧾"
          judul="Belum ada yang dibayar"
          pesan="Keranjang kosong, pilih produk dulu ya."
          aksi={
            <button type="button" className="btn" onClick={() => navigate("/menu")}>
              Ke halaman produk
            </button>
          }
        />
      </div>
    );
  }

  return (
    <div className="container page">
      <div className="page-head">
        <div>
          <span className="eyebrow">Langkah 2 dari 3</span>
          <h1>Pembayaran</h1>
          <p>Periksa alamat pengiriman lalu pilih cara membayar.</p>
        </div>
      </div>

      <form className="grid grid-main" onSubmit={kirim}>
        <div className="stack gap-16">
          <div className="card">
            <h3 className="mb-16">Data pengiriman</h3>

            <div className="form-grid">
              <label className="field">
                <span>Nama penerima</span>
                <input value={user?.name ?? ""} disabled />
              </label>

              <label className="field">
                <span>Nomor HP</span>
                <input
                  name="phone"
                  value={form.phone}
                  onChange={ubah}
                  placeholder="08xxxxxxxxxx"
                  required
                />
              </label>

              <label className="field full">
                <span>Alamat lengkap</span>
                <textarea
                  name="address"
                  value={form.address}
                  onChange={ubah}
                  placeholder="Nama jalan, nomor rumah, patokan, kecamatan"
                  required
                />
              </label>

              <label className="field full">
                <span>Catatan untuk penjual (opsional)</span>
                <input
                  name="note"
                  value={form.note}
                  onChange={ubah}
                  placeholder="Contoh: tambah bubble wrap, titip di pos satpam"
                />
              </label>
            </div>
          </div>

          <div className="card">
            <h3 className="mb-16">Metode pembayaran</h3>

            <div className="stack gap-12">
              {METODE.map((m) => (
                <label
                  key={m.value}
                  className={`pay-option${form.payment_method === m.value ? " active" : ""}`}
                >
                  <input
                    type="radio"
                    name="payment_method"
                    value={m.value}
                    checked={form.payment_method === m.value}
                    onChange={ubah}
                  />
                  <span className="pay-icon">{m.icon}</span>
                  <span className="stack">
                    <span className="bold">{m.judul}</span>
                    <span className="small muted">{m.teks}</span>
                  </span>
                </label>
              ))}
            </div>
          </div>
        </div>

        <div className="card sticky">
          <h3 className="mb-16">Ringkasan pesanan</h3>

          <div className="stack gap-8" style={{ maxHeight: 240, overflowY: "auto" }}>
            {cart.map((item) => (
              <div key={item.id} className="row between gap-12 small">
                <span>
                  {item.name} <span className="muted">×{item.qty}</span>
                </span>
                <span className="bold">{rupiah(item.price * item.qty)}</span>
              </div>
            ))}
          </div>

          <div className="mt-16">
            <div className="summary-row">
              <span className="muted">Subtotal ({jumlahItem} bungkus)</span>
              <span>{rupiah(subtotal)}</span>
            </div>
            <div className="summary-row">
              <span className="muted">Ongkos kirim</span>
              <span>{ongkir === 0 ? "Gratis" : rupiah(ongkir)}</span>
            </div>
            <div className="summary-total">
              <span>Total</span>
              <span>{rupiah(total)}</span>
            </div>
          </div>

          {error && <div className="alert alert-error mt-16">{error}</div>}

          <button type="submit" className="btn btn-block mt-16" disabled={loading}>
            {loading ? <span className="spinner" /> : "Buat pesanan"}
          </button>

          <p className="tiny muted center mt-8">
            Dengan menekan tombol ini, stok produk langsung dikunci atas nama kamu.
          </p>
        </div>
      </form>
    </div>
  );
};

export default Checkout;
