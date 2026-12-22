import React, { useCallback, useEffect, useState } from "react";
import { productApi } from "../../api/client";
import { Loading, Modal, StockBadge } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import { rupiah } from "../../utils/format";

const StaffStock = () => {
  const { toast } = useApp();
  const [produk, setProduk] = useState([]);
  const [memuat, setMemuat] = useState(true);
  const [hanyaMenipis, setHanyaMenipis] = useState(false);
  const [kataKunci, setKataKunci] = useState("");
  const [target, setTarget] = useState(null);
  const [form, setForm] = useState({ type: "in", qty: 10, note: "" });
  const [simpan, setSimpan] = useState(false);

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      const res = await productApi.kelola({
        stok: hanyaMenipis ? "menipis" : "",
        q: kataKunci,
      });
      setProduk(res.data ?? []);
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [hanyaMenipis, kataKunci, toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  const kirim = async (e) => {
    e.preventDefault();
    setSimpan(true);

    try {
      const res = await productApi.stock({
        id: target.id,
        type: form.type,
        qty: Number(form.qty),
        note: form.note,
      });
      toast(res.message, "success");
      setTarget(null);
      await muat();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setSimpan(false);
    }
  };

  const menipis = produk.filter((p) => p.stock_status !== "aman").length;

  return (
    <>
      <DashboardHeader
        judul="Stok produk"
        deskripsi="Tambah stok saat produksi masuk, atau koreksi kalau ada selisih hitungan."
        aksi={
          <span className="badge badge-menipis">{menipis} produk perlu diisi</span>
        }
      />

      <div className="dash-body">
        <div className="card">
          <div className="row between gap-12 wrap">
            <form
              className="row gap-8"
              onSubmit={(e) => {
                e.preventDefault();
                muat();
              }}
            >
              <input
                className="input"
                style={{ minWidth: 220 }}
                placeholder="Cari nama produk"
                value={kataKunci}
                onChange={(e) => setKataKunci(e.target.value)}
              />
              <button type="submit" className="btn btn-sm btn-outline">
                Cari
              </button>
            </form>

            <label className="row gap-8 small">
              <input
                type="checkbox"
                checked={hanyaMenipis}
                onChange={(e) => setHanyaMenipis(e.target.checked)}
              />
              Tampilkan hanya stok menipis
            </label>
          </div>
        </div>

        {memuat ? (
          <Loading />
        ) : (
          <div className="table-wrap">
            <table style={{ minWidth: 760 }}>
              <thead>
                <tr>
                  <th>Produk</th>
                  <th>Kategori</th>
                  <th>Harga</th>
                  <th>Stok</th>
                  <th>Batas aman</th>
                  <th>Terjual</th>
                  <th className="right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                {produk.map((p) => (
                  <tr key={p.id}>
                    <td>
                      <div className="strong">{p.name}</div>
                      {!p.is_active && (
                        <span className="tiny muted">tidak ditayangkan</span>
                      )}
                    </td>
                    <td className="small">{p.category}</td>
                    <td>{rupiah(p.price)}</td>
                    <td>
                      <div className="row gap-8">
                        <span className="strong">{p.stock}</span>
                        <StockBadge status={p.stock_status} />
                      </div>
                    </td>
                    <td>{p.min_stock}</td>
                    <td>{p.sold}</td>
                    <td className="right">
                      <button
                        type="button"
                        className="btn btn-sm"
                        onClick={() => {
                          setTarget(p);
                          setForm({ type: "in", qty: 10, note: "" });
                        }}
                      >
                        Ubah stok
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {target && (
        <Modal
          judul={`Ubah stok ${target.name}`}
          deskripsi={`Stok sekarang ${target.stock} bungkus.`}
          onClose={() => setTarget(null)}
        >
          <form className="stack gap-16" onSubmit={kirim}>
            <label className="field">
              <span>Jenis perubahan</span>
              <select
                value={form.type}
                onChange={(e) => setForm((p) => ({ ...p, type: e.target.value }))}
              >
                <option value="in">Tambah stok (bahan datang)</option>
                <option value="adjust">Koreksi jadi jumlah tertentu</option>
              </select>
            </label>

            <label className="field">
              <span>{form.type === "in" ? "Jumlah tambahan" : "Jumlah stok akhir"}</span>
              <input
                type="number"
                min="1"
                value={form.qty}
                onChange={(e) => setForm((p) => ({ ...p, qty: e.target.value }))}
                required
              />
            </label>

            <label className="field">
              <span>Catatan (opsional)</span>
              <input
                value={form.note}
                onChange={(e) => setForm((p) => ({ ...p, note: e.target.value }))}
                placeholder="Contoh: hasil produksi pagi"
              />
            </label>

            <div className="alert alert-info small">
              Setiap perubahan stok tercatat di tabel <b>stock_movements</b> lengkap
              dengan nama petugasnya.
            </div>

            <button type="submit" className="btn btn-block" disabled={simpan}>
              {simpan ? <span className="spinner" /> : "Simpan perubahan"}
            </button>
          </form>
        </Modal>
      )}
    </>
  );
};

export default StaffStock;
