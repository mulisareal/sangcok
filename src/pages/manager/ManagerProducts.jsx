import React, { useCallback, useEffect, useState } from "react";
import { categoryApi, productApi } from "../../api/client";
import { Loading, Modal, StockBadge } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import { rupiah } from "../../utils/format";
import { emojiKategori, gambarProduk, warnaKategori } from "../../utils/gambar";

const FORM_KOSONG = {
  id: null,
  name: "",
  variant: "",
  weight: 250,
  category_id: "",
  price: "",
  cost_price: "",
  stock: "",
  min_stock: 10,
  image: "",
  description: "",
  is_active: 1,
};

const ManagerProducts = () => {
  const { toast } = useApp();
  const [produk, setProduk] = useState([]);
  const [kategori, setKategori] = useState([]);
  const [memuat, setMemuat] = useState(true);
  const [kataKunci, setKataKunci] = useState("");
  const [cari, setCari] = useState("");
  const [form, setForm] = useState(null);
  const [simpan, setSimpan] = useState(false);

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      const [p, k] = await Promise.all([
        productApi.kelola({ q: cari, sort: "nama" }),
        categoryApi.list(),
      ]);
      setProduk(p.data ?? []);
      setKategori(k.data ?? []);
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [cari, toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  const ubah = (e) => {
    const { name, value, type, checked } = e.target;
    setForm((p) => ({ ...p, [name]: type === "checkbox" ? (checked ? 1 : 0) : value }));
  };

  const kirim = async (e) => {
    e.preventDefault();
    setSimpan(true);

    const payload = {
      ...form,
      price: Number(form.price),
      cost_price: Number(form.cost_price || 0),
      stock: Number(form.stock || 0),
      min_stock: Number(form.min_stock || 0),
      weight: Number(form.weight || 250),
      category_id: Number(form.category_id || 0),
    };

    try {
      const res = form.id
        ? await productApi.update(payload)
        : await productApi.create(payload);
      toast(res.message, "success");
      setForm(null);
      await muat();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setSimpan(false);
    }
  };

  const toggle = async (p) => {
    try {
      const res = await productApi.toggle(p.id);
      toast(res.message, "success");
      await muat();
    } catch (err) {
      toast(err.message, "error");
    }
  };

  const hapus = async (p) => {
    if (!window.confirm(`Hapus produk ${p.name}?`)) return;
    try {
      const res = await productApi.remove(p.id);
      toast(res.message, "success");
      await muat();
    } catch (err) {
      toast(err.message, "error");
    }
  };

  const totalNilaiStok = produk.reduce((s, p) => s + p.price * p.stock, 0);

  return (
    <>
      <DashboardHeader
        judul="Kelola produk"
        deskripsi="Tambah varian baru, atur harga modal, dan pantau nilai stok yang tersimpan."
        aksi={
          <button type="button" className="btn btn-sm" onClick={() => setForm(FORM_KOSONG)}>
            + Produk baru
          </button>
        }
      />

      <div className="dash-body">
        <div className="card">
          <div className="row between gap-12 wrap">
            <form
              className="row gap-8"
              onSubmit={(e) => {
                e.preventDefault();
                setCari(kataKunci.trim());
              }}
            >
              <input
                className="input"
                style={{ minWidth: 220 }}
                placeholder="Cari produk"
                value={kataKunci}
                onChange={(e) => setKataKunci(e.target.value)}
              />
              <button type="submit" className="btn btn-sm btn-outline">
                Cari
              </button>
            </form>

            <div className="row gap-16 wrap small muted">
              <span>{produk.length} produk</span>
              <span>Nilai stok {rupiah(totalNilaiStok)}</span>
            </div>
          </div>
        </div>

        {memuat ? (
          <Loading />
        ) : (
          <div className="table-wrap">
            <table style={{ minWidth: 980 }}>
              <thead>
                <tr>
                  <th>Produk</th>
                  <th>Kategori</th>
                  <th>Harga jual</th>
                  <th>Modal</th>
                  <th>Margin</th>
                  <th>Stok</th>
                  <th>Terjual</th>
                  <th className="right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                {produk.map((p) => {
                  const gambar = gambarProduk(p.image);
                  return (
                    <tr key={p.id}>
                      <td>
                        <div className="row gap-12">
                          {gambar ? (
                            <img
                              src={gambar}
                              alt=""
                              style={{ width: 44, height: 44, borderRadius: 10, objectFit: "cover" }}
                            />
                          ) : (
                            <span
                              className="cart-thumb"
                              style={{ width: 44, height: 44, background: warnaKategori(p.category) }}
                            >
                              {emojiKategori(p.category)}
                            </span>
                          )}
                          <div>
                            <div className="strong">{p.name}</div>
                            <div className="tiny muted">
                              {p.weight} gram · {p.is_active ? "Tayang di katalog" : "Disembunyikan"}
                            </div>
                          </div>
                        </div>
                      </td>
                      <td className="small">{p.category}</td>
                      <td>{rupiah(p.price)}</td>
                      <td className="small muted">{rupiah(p.cost_price)}</td>
                      <td className="small">{rupiah(p.margin)}</td>
                      <td>
                        <div className="row gap-8">
                          <span className="strong">{p.stock}</span>
                          <StockBadge status={p.stock_status} />
                        </div>
                      </td>
                      <td>{p.sold}</td>
                      <td className="right">
                        <div className="row gap-8 wrap" style={{ justifyContent: "flex-end" }}>
                          <button
                            type="button"
                            className="btn btn-sm btn-outline"
                            onClick={() =>
                              setForm({
                                id: p.id,
                                name: p.name,
                                variant: p.variant ?? "",
                                weight: p.weight ?? 250,
                                category_id: p.category_id ?? "",
                                price: p.price,
                                cost_price: p.cost_price,
                                stock: p.stock,
                                min_stock: p.min_stock,
                                image: p.image ?? "",
                                description: p.description ?? "",
                                is_active: p.is_active ? 1 : 0,
                              })
                            }
                          >
                            Edit
                          </button>
                          <button
                            type="button"
                            className="btn btn-sm btn-outline"
                            onClick={() => toggle(p)}
                          >
                            {p.is_active ? "Sembunyikan" : "Tayangkan"}
                          </button>
                          <button
                            type="button"
                            className="btn btn-sm btn-danger"
                            onClick={() => hapus(p)}
                          >
                            Hapus
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {form && (
        <Modal
          lebar
          judul={form.id ? `Edit ${form.name}` : "Tambah produk baru"}
          deskripsi="Harga modal dipakai untuk menghitung estimasi laba di dashboard."
          onClose={() => setForm(null)}
        >
          <form className="stack gap-16" onSubmit={kirim}>
            <div className="form-grid">
              <label className="field full">
                <span>Nama produk</span>
                <input name="name" value={form.name} onChange={ubah} required />
              </label>

              <label className="field">
                <span>Kategori</span>
                <select name="category_id" value={form.category_id} onChange={ubah}>
                  <option value="">Tanpa kategori</option>
                  {kategori.map((k) => (
                    <option key={k.id} value={k.id}>
                      {k.name}
                    </option>
                  ))}
                </select>
              </label>

              <label className="field">
                <span>Varian rasa</span>
                <input
                  name="variant"
                  value={form.variant}
                  onChange={ubah}
                  placeholder="Contoh: Coklat, Balado"
                />
              </label>

              <label className="field">
                <span>Berat (gram)</span>
                <input
                  type="number"
                  name="weight"
                  min="1"
                  value={form.weight}
                  onChange={ubah}
                />
              </label>

              <label className="field">
                <span>Gambar (opsional)</span>
                <input
                  name="image"
                  value={form.image}
                  onChange={ubah}
                  placeholder="URL gambar, kosongkan untuk pakai kartu warna"
                />
              </label>

              <label className="field">
                <span>Harga jual (Rp)</span>
                <input
                  type="number"
                  name="price"
                  min="0"
                  value={form.price}
                  onChange={ubah}
                  required
                />
              </label>

              <label className="field">
                <span>Harga modal (Rp)</span>
                <input
                  type="number"
                  name="cost_price"
                  min="0"
                  value={form.cost_price}
                  onChange={ubah}
                />
              </label>

              <label className="field">
                <span>Stok tersedia</span>
                <input
                  type="number"
                  name="stock"
                  min="0"
                  value={form.stock}
                  onChange={ubah}
                />
              </label>

              <label className="field">
                <span>Batas stok menipis</span>
                <input
                  type="number"
                  name="min_stock"
                  min="0"
                  value={form.min_stock}
                  onChange={ubah}
                />
              </label>

              <label className="field full">
                <span>Deskripsi</span>
                <textarea
                  name="description"
                  value={form.description}
                  onChange={ubah}
                  placeholder="Ceritakan singkat isi menunya"
                />
              </label>
            </div>

            {form.image && gambarProduk(form.image) && (
              <img
                src={gambarProduk(form.image)}
                alt="pratinjau"
                style={{ width: 120, height: 90, objectFit: "cover", borderRadius: 12 }}
              />
            )}

            <label className="row gap-8 small">
              <input
                type="checkbox"
                name="is_active"
                checked={Boolean(Number(form.is_active))}
                onChange={ubah}
              />
              Tampilkan produk ini di katalog customer
            </label>

            <button type="submit" className="btn btn-block" disabled={simpan}>
              {simpan ? <span className="spinner" /> : form.id ? "Simpan perubahan" : "Tambah produk"}
            </button>
          </form>
        </Modal>
      )}
    </>
  );
};

export default ManagerProducts;
