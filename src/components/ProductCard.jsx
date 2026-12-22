import React from "react";
import { useApp } from "../context/AppContext";
import { rupiah } from "../utils/format";
import { emojiKategori, gambarProduk, warnaKategori } from "../utils/gambar";

const ProductCard = ({ produk }) => {
  const { cart, tambahKeKeranjang, ubahJumlah } = useApp();
  const diKeranjang = cart.find((item) => item.id === produk.id);
  const gambar = gambarProduk(produk.image);
  const habis = produk.stock <= 0;

  return (
    <article className="product-card">
      <div className="product-media">
        {gambar ? (
          <img src={gambar} alt={produk.name} loading="lazy" />
        ) : (
          <div className="ph" style={{ background: warnaKategori(produk.category) }}>
            <span style={{ fontSize: 40 }}>{emojiKategori(produk.category)}</span>
            <span className="ph-teks">{produk.variant ?? produk.category}</span>
          </div>
        )}

        {habis ? (
          <span className="product-flag">Stok habis</span>
        ) : produk.stock_status === "menipis" ? (
          <span className="product-flag">Sisa {produk.stock}</span>
        ) : produk.sold >= 3 ? (
          <span className="product-flag hot">Terlaris</span>
        ) : null}
      </div>

      <div className="product-body">
        <div className="row between gap-8">
          <span className="tiny muted bold">{produk.category}</span>
          <span className="tiny muted">{produk.weight} gram</span>
        </div>

        <h3>{produk.name}</h3>
        <p className="product-desc">{produk.description}</p>

        <div className="product-foot">
          <div>
            <span className="price">{rupiah(produk.price)}</span>
            <div className="tiny muted">{produk.sold} terjual</div>
          </div>

          {habis ? (
            <span className="badge badge-dibatalkan">Habis</span>
          ) : diKeranjang ? (
            <div className="qty-control">
              <button type="button" onClick={() => ubahJumlah(produk.id, -1)}>
                −
              </button>
              <span>{diKeranjang.qty}</span>
              <button
                type="button"
                onClick={() => ubahJumlah(produk.id, 1)}
                disabled={diKeranjang.qty >= produk.stock}
              >
                +
              </button>
            </div>
          ) : (
            <button
              type="button"
              className="btn btn-sm"
              onClick={() => tambahKeKeranjang(produk)}
            >
              Tambah
            </button>
          )}
        </div>
      </div>
    </article>
  );
};

export default ProductCard;
