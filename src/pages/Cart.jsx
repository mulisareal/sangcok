import React from "react";
import { useNavigate } from "react-router-dom";
import { EmptyState } from "../components/ui";
import { useApp } from "../context/AppContext";
import { rupiah } from "../utils/format";
import { emojiKategori, gambarProduk } from "../utils/gambar";

const Cart = () => {
  const {
    cart,
    ubahJumlah,
    hapusDariKeranjang,
    kosongkanKeranjang,
    subtotal,
    ongkir,
    total,
    jumlahItem,
    user,
    bukaAuth,
  } = useApp();
  const navigate = useNavigate();

  const lanjut = () => {
    if (!user) {
      bukaAuth("login");
      return;
    }
    navigate("/checkout");
  };

  if (cart.length === 0) {
    return (
      <div className="container page">
        <EmptyState
          emoji="🛒"
          judul="Keranjang kamu masih kosong"
          pesan="Pilih rasa favorit dulu, nanti totalnya muncul di sini."
          aksi={
            <button type="button" className="btn" onClick={() => navigate("/menu")}>
              Mulai pilih produk
            </button>
          }
        />
      </div>
    );
  }

  const kurangDariGratis = Math.max(150000 - subtotal, 0);

  return (
    <div className="container page">
      <div className="page-head">
        <div>
          <span className="eyebrow">Langkah 1 dari 3</span>
          <h1>Keranjang belanja</h1>
          <p>{jumlahItem} bungkus siap dipesan.</p>
        </div>
        <button type="button" className="link-btn" onClick={kosongkanKeranjang}>
          Kosongkan keranjang
        </button>
      </div>

      <div className="grid grid-main">
        <div className="card">
          {cart.map((item) => {
            const gambar = gambarProduk(item.image);
            return (
              <div key={item.id} className="cart-item">
                {gambar ? (
                  <img src={gambar} alt={item.name} />
                ) : (
                  <div className="cart-thumb">{emojiKategori(item.category)}</div>
                )}

                <div className="cart-info">
                  <div className="bold">{item.name}</div>
                  <div className="small muted">{item.category}</div>
                  <div className="small">{rupiah(item.price)} / bungkus</div>
                </div>

                <div className="cart-qty qty-control">
                  <button type="button" onClick={() => ubahJumlah(item.id, -1)}>
                    −
                  </button>
                  <span>{item.qty}</span>
                  <button
                    type="button"
                    onClick={() => ubahJumlah(item.id, 1)}
                    disabled={item.qty >= (item.stock ?? 99)}
                  >
                    +
                  </button>
                </div>

                <div className="cart-sub bold">{rupiah(item.price * item.qty)}</div>

                <button
                  type="button"
                  className="cart-del icon-btn"
                  onClick={() => hapusDariKeranjang(item.id)}
                  title="Hapus dari keranjang"
                >
                  🗑
                </button>
              </div>
            );
          })}

          <button
            type="button"
            className="btn btn-outline btn-sm mt-16"
            onClick={() => navigate("/menu")}
          >
            + Tambah produk lain
          </button>
        </div>

        <div className="card sticky">
          <h3 className="mb-16">Ringkasan belanja</h3>

          <div className="summary-row">
            <span className="muted">Subtotal ({jumlahItem} bungkus)</span>
            <span>{rupiah(subtotal)}</span>
          </div>
          <div className="summary-row">
            <span className="muted">Ongkos kirim</span>
            <span>{ongkir === 0 ? "Gratis" : rupiah(ongkir)}</span>
          </div>

          {kurangDariGratis > 0 && (
            <div className="alert alert-info small mt-8">
              Belanja {rupiah(kurangDariGratis)} lagi untuk dapat gratis ongkir.
            </div>
          )}

          <div className="summary-total">
            <span>Total</span>
            <span>{rupiah(total)}</span>
          </div>

          <button type="button" className="btn btn-block mt-16" onClick={lanjut}>
            {user ? "Lanjut ke pembayaran" : "Masuk untuk melanjutkan"}
          </button>

          <p className="tiny muted center mt-8">
            Stok dikunci saat pesanan dibuat, bukan saat masuk keranjang.
          </p>
        </div>
      </div>
    </div>
  );
};

export default Cart;
