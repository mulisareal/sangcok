import React, { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { categoryApi, productApi } from "../api/client";
import Header from "../components/Header";
import ProductCard from "../components/ProductCard";
import { SkeletonGrid } from "../components/ui";
import { useApp } from "../context/AppContext";
import { rupiah } from "../utils/format";

const LANGKAH = [
  {
    judul: "Pilih rasa",
    teks: "Telusuri katalog per kategori, lengkap dengan sisa stok hari ini.",
  },
  {
    judul: "Isi keranjang",
    teks: "Atur jumlah bungkus, ongkir gratis untuk belanja mulai Rp 150.000.",
  },
  {
    judul: "Bayar",
    teks: "Transfer bank, e-wallet, QRIS, atau bayar di tempat saat paket tiba.",
  },
  {
    judul: "Lacak paket",
    teks: "Ikuti prosesnya dari pengemasan sampai kurir berangkat.",
  },
];

const Home = () => {
  const { user } = useApp();
  const navigate = useNavigate();
  const [produk, setProduk] = useState([]);
  const [kategori, setKategori] = useState([]);
  const [memuat, setMemuat] = useState(true);

  useEffect(() => {
    Promise.all([productApi.list({ sort: "terlaris" }), categoryApi.list()])
      .then(([p, c]) => {
        setProduk(p.data ?? []);
        setKategori(c.data ?? []);
      })
      .catch(() => setProduk([]))
      .finally(() => setMemuat(false));
  }, []);

  const unggulan = produk.slice(0, 8);
  const totalTerjual = produk.reduce((sum, p) => sum + (p.sold ?? 0), 0);
  const termurah = produk.length
    ? Math.min(...produk.map((p) => p.price))
    : 0;

  return (
    <div className="container page">
      {/* ------------------- gambar besar dengan tulisan saat disorot */}
      <Header />

      {/* ------------------------------- angka ringkas di bawah gambar */}
      <section className="strip-angka">
        <div>
          <span>{produk.length}</span>
          <small>varian tersedia</small>
        </div>
        <div>
          <span>{kategori.length}</span>
          <small>kategori rasa</small>
        </div>
        <div>
          <span>{totalTerjual}</span>
          <small>bungkus terjual</small>
        </div>
        <div>
          <span>{termurah ? rupiah(termurah) : "-"}</span>
          <small>mulai dari</small>
        </div>
      </section>

      {/* --------------------------------------------------- kategori */}
      <section className="mt-24">
        <div className="page-head">
          <div>
            <span className="eyebrow">Kategori</span>
            <h2 className="section-title">Mau rasa yang mana?</h2>
          </div>
          <Link to="/menu" className="link-btn">
            Lihat semua produk →
          </Link>
        </div>

        <div className="grid grid-4">
          {kategori.map((k) => (
            <button
              key={k.id}
              type="button"
              className="kategori-kartu"
              onClick={() => navigate(`/menu?kategori=${encodeURIComponent(k.name)}`)}
            >
              <span className="kategori-ikon">{k.icon}</span>
              <span className="stack" style={{ textAlign: "left", gap: 4 }}>
                <strong>{k.name}</strong>
                <span className="tiny muted">{k.jumlah_produk} varian</span>
              </span>
            </button>
          ))}
        </div>
      </section>

      {/* -------------------------------------------------- unggulan */}
      <section className="mt-24">
        <div className="page-head">
          <div>
            <span className="eyebrow">Paling dicari</span>
            <h2 className="section-title">Rasa terlaris bulan ini</h2>
          </div>
        </div>

        {memuat ? (
          <SkeletonGrid jumlah={8} />
        ) : (
          <div className="product-grid">
            {unggulan.map((p) => (
              <ProductCard key={p.id} produk={p} />
            ))}
          </div>
        )}
      </section>

      {/* ------------------------------------------------ cara pesan */}
      <section className="mt-24" id="cara">
        <div className="page-head">
          <div>
            <span className="eyebrow">Alurnya</span>
            <h2 className="section-title">Empat langkah sampai paket tiba</h2>
          </div>
        </div>

        <div className="grid grid-4">
          {LANGKAH.map((l, i) => (
            <div key={l.judul} className="step">
              <div className="step-no">{i + 1}</div>
              <h3 style={{ fontSize: 16, marginBottom: 6 }}>{l.judul}</h3>
              <p className="small muted" style={{ lineHeight: 1.6 }}>
                {l.teks}
              </p>
            </div>
          ))}
        </div>
      </section>

      {/* ----------------------------------------------------- ajakan */}
      <section className="card mt-24" id="tentang" style={{ padding: 34 }}>
        <div className="row between gap-24 wrap">
          <div style={{ maxWidth: "52ch" }}>
            <span className="eyebrow">Untuk tim Sangcok</span>
            <h2 className="section-title mt-8">
              Staff dan manager punya halaman kerjanya sendiri
            </h2>
            <p className="muted mt-8" style={{ lineHeight: 1.7 }}>
              Staff melihat antrian pesanan beserta aksi berikutnya, sedangkan
              manager memantau omzet, jumlah produk terjual, kinerja staff, dan
              stok yang menipis. Masuk dengan akun masing-masing untuk membuka
              panelnya.
            </p>
          </div>
          <button
            type="button"
            className="btn btn-dark"
            onClick={() => navigate(user ? "/pesanan" : "/masuk")}
          >
            {user ? "Buka pesanan saya" : "Masuk sebagai staff / manager"}
          </button>
        </div>
      </section>
    </div>
  );
};

export default Home;
