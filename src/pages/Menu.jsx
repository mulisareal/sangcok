import React, { useCallback, useEffect, useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { categoryApi, productApi } from "../api/client";
import ProductCard from "../components/ProductCard";
import { EmptyState, SkeletonGrid } from "../components/ui";
import { useApp } from "../context/AppContext";
import { rupiah } from "../utils/format";


const URUT = [
  { value: "nama", label: "Nama A-Z" },
  { value: "terlaris", label: "Paling laris" },
  { value: "termurah", label: "Harga terendah" },
  { value: "termahal", label: "Harga tertinggi" },
  { value: "terbaru", label: "Produk terbaru" },
];

const Menu = () => {
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const { jumlahItem, subtotal } = useApp();

  const kategoriAktif = params.get("kategori") ?? "all";
  const cari = params.get("q") ?? "";
  const urut = params.get("sort") ?? "nama";

  const [produk, setProduk] = useState([]);
  const [kategori, setKategori] = useState([]);
  const [memuat, setMemuat] = useState(true);
  const [kataKunci, setKataKunci] = useState(cari);

  useEffect(() => {
    categoryApi
      .list()
      .then((res) => setKategori(res.data ?? []))
      .catch(() => setKategori([]));
  }, []);

  const muatProduk = useCallback(async () => {
    setMemuat(true);
    try {
      const res = await productApi.list({
        category: kategoriAktif,
        q: cari,
        sort: urut,
      });
      setProduk(res.data ?? []);
    } catch {
      setProduk([]);
    } finally {
      setMemuat(false);
    }
  }, [kategoriAktif, cari, urut]);

  useEffect(() => {
    muatProduk();
  }, [muatProduk]);

  const ubahParam = (kunci, nilai) => {
    const baru = new URLSearchParams(params);
    if (!nilai || nilai === "all") baru.delete(kunci);
    else baru.set(kunci, nilai);
    setParams(baru, { replace: true });
  };

  return (
    <div className="container page">
      <div className="page-head">
        <div>
          <span className="eyebrow">Katalog</span>
          <h1>Semua produk Sangcok</h1>
          <p>Semua keripik dikemas 250 gram, kecuali paket bundling. Stok diperbarui otomatis tiap pesanan masuk.</p>
        </div>

        <form
          className="row gap-8"
          onSubmit={(e) => {
            e.preventDefault();
            ubahParam("q", kataKunci.trim());
          }}
        >
          <input
            className="input"
            style={{ minWidth: 220 }}
            placeholder="Cari rasa atau nama produk..."
            value={kataKunci}
            onChange={(e) => setKataKunci(e.target.value)}
          />
          <button type="submit" className="btn btn-sm">
            Cari
          </button>
        </form>
      </div>

      {/* --------------------------------------------------- kategori */}
      <div className="grid grid-5 mb-16">
        <button
          type="button"
          className={`kategori-kartu${kategoriAktif === "all" ? " active" : ""}`}
          onClick={() => ubahParam("kategori", "all")}
        >
          <span className="kategori-ikon">🍌</span>
          <span className="stack" style={{ gap: 4 }}>
            <strong>Semua rasa</strong>
            <span className="tiny muted">Tampilkan semua</span>
          </span>
        </button>

        {kategori.map((k) => (
          <button
            key={k.id}
            type="button"
            className={`kategori-kartu${kategoriAktif === k.name ? " active" : ""}`}
            onClick={() => ubahParam("kategori", kategoriAktif === k.name ? "all" : k.name)}
          >
            <span className="kategori-ikon">{k.icon}</span>
            <span className="stack" style={{ gap: 4 }}>
              <strong>{k.name}</strong>
              <span className="tiny muted">{k.jumlah_produk} varian</span>
            </span>
          </button>
        ))}
      </div>

      <div className="row between wrap gap-12 mb-16">
        <span className="small muted">
          {memuat ? "Memuat produk..." : `${produk.length} produk ditemukan`}
          {cari && ` untuk "${cari}"`}
        </span>

        <label className="row gap-8 small">
          <span className="muted">Urutkan</span>
          <select
            className="input"
            style={{ width: "auto" }}
            value={urut}
            onChange={(e) => ubahParam("sort", e.target.value)}
          >
            {URUT.map((u) => (
              <option key={u.value} value={u.value}>
                {u.label}
              </option>
            ))}
          </select>
        </label>
      </div>

      {memuat ? (
        <SkeletonGrid jumlah={8} />
      ) : produk.length === 0 ? (
        <EmptyState
          emoji="🔍"
          judul="Produk tidak ditemukan"
          pesan="Coba kata kunci lain atau pilih kategori berbeda."
          aksi={
            <button
              type="button"
              className="btn btn-outline"
              onClick={() => {
                setKataKunci("");
                setParams({}, { replace: true });
              }}
            >
              Reset pencarian
            </button>
          }
        />
      ) : (
        <div className="product-grid">
          {produk.map((p) => (
            <ProductCard key={p.id} produk={p} />
          ))}
        </div>
      )}

      {/* ---------------------------------------------- keranjang mini */}
      {jumlahItem > 0 && (
        <div
          className="card"
          style={{
            position: "sticky",
            bottom: 20,
            marginTop: 26,
            display: "flex",
            alignItems: "center",
            justifyContent: "space-between",
            gap: 16,
            flexWrap: "wrap",
            boxShadow: "var(--shadow)",
          }}
        >
          <div className="row gap-12">
            <span className="brand-mark">🛒</span>
            <div>
              <div className="bold">{jumlahItem} bungkus di keranjang</div>
              <div className="small muted">Subtotal {rupiah(subtotal)}</div>
            </div>
          </div>
          <button type="button" className="btn" onClick={() => navigate("/keranjang")}>
            Lihat keranjang
          </button>
        </div>
      )}
    </div>
  );
};

export default Menu;
