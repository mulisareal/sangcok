import React, { useCallback, useEffect, useState } from "react";
import { orderApi } from "../api/client";
import { useApp } from "../context/AppContext";
import { rupiah } from "../utils/format";
import OrderTable from "./OrderTable";
import { Loading } from "./ui";

const FILTER = [
  { value: "aktif", label: "Perlu diproses" },
  { value: "menunggu_pembayaran", label: "Baru masuk" },
  { value: "diproses", label: "Sedang dikemas" },
  { value: "siap_kirim", label: "Siap dikirim" },
  { value: "dikirim", label: "Dalam pengiriman" },
  { value: "selesai", label: "Selesai" },
  { value: "dibatalkan", label: "Dibatalkan" },
  { value: "all", label: "Semua" },
];

/** Panel daftar pesanan lengkap dengan filter, dipakai staff dan manager. */
const OrdersBrowser = ({ statusAwal = "aktif", bolehBatal = true }) => {
  const { toast } = useApp();
  const [status, setStatus] = useState(statusAwal);
  const [kataKunci, setKataKunci] = useState("");
  const [cari, setCari] = useState("");
  const [hanyaHariIni, setHanyaHariIni] = useState(false);
  const [pesanan, setPesanan] = useState([]);
  const [memuat, setMemuat] = useState(true);

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      const res = await orderApi.list({
        status,
        q: cari,
        periode: hanyaHariIni ? "hari_ini" : "",
      });
      setPesanan(res.data ?? []);
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [status, cari, hanyaHariIni, toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  const totalNilai = pesanan.reduce((sum, o) => sum + o.total_price, 0);

  return (
    <div className="stack gap-16">
      <div className="card">
        <div className="row between gap-12 wrap">
          <div className="row gap-8 wrap">
            {FILTER.map((f) => (
              <button
                key={f.value}
                type="button"
                className={`btn btn-sm ${status === f.value ? "" : "btn-outline"}`}
                onClick={() => setStatus(f.value)}
              >
                {f.label}
              </button>
            ))}
          </div>

          <form
            className="row gap-8"
            onSubmit={(e) => {
              e.preventDefault();
              setCari(kataKunci.trim());
            }}
          >
            <input
              className="input"
              style={{ minWidth: 200 }}
              placeholder="Cari kode / nama / telepon"
              value={kataKunci}
              onChange={(e) => setKataKunci(e.target.value)}
            />
            <button type="submit" className="btn btn-sm btn-outline">
              Cari
            </button>
          </form>
        </div>

        <div className="row between gap-12 wrap mt-16">
          <label className="row gap-8 small">
            <input
              type="checkbox"
              checked={hanyaHariIni}
              onChange={(e) => setHanyaHariIni(e.target.checked)}
            />
            Tampilkan hanya pesanan hari ini
          </label>

          <span className="small muted">
            {pesanan.length} pesanan · nilai {rupiah(totalNilai)}
          </span>
        </div>
      </div>

      {memuat ? (
        <Loading pesan="Mengambil daftar pesanan..." />
      ) : (
        <OrderTable pesanan={pesanan} onRefresh={muat} bolehBatal={bolehBatal} />
      )}
    </div>
  );
};

export default OrdersBrowser;
