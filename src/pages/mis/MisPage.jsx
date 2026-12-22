import React, { useState } from "react";
import { useSearchParams } from "react-router-dom";
import { misApi } from "../../api/client";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import Eksekutif from "./Eksekutif";
import Operasional from "./Operasional";
import Pelanggan from "./Pelanggan";
import Penjualan from "./Penjualan";
import Peringatan from "./Peringatan";
import Produk from "./Produk";
import Target from "./Target";
import { useMis } from "./misUtil";
import "./mis.css";

/**
 * Pusat MIS: satu halaman untuk semua laporan manajemen di api/mis.php.
 *
 * Tab dan periode disimpan di query string (?tab=produk&periode=tahunan),
 * jadi tautan laporan tertentu bisa langsung dibagikan ke rekan kerja.
 */

const TAB = [
  { kunci: "eksekutif", label: "Eksekutif", ikon: "🎯", isi: Eksekutif },
  { kunci: "penjualan", label: "Penjualan", ikon: "📈", isi: Penjualan },
  { kunci: "produk", label: "Produk", ikon: "🍌", isi: Produk },
  { kunci: "pelanggan", label: "Pelanggan", ikon: "👥", isi: Pelanggan },
  { kunci: "operasional", label: "Operasional", ikon: "⚙️", isi: Operasional },
  { kunci: "peringatan", label: "Peringatan", ikon: "🚨", isi: Peringatan },
  { kunci: "target", label: "Target & Data", ikon: "🗂️", isi: Target },
];

const PERIODE = [
  { kunci: "harian", label: "Hari ini" },
  { kunci: "mingguan", label: "Minggu ini" },
  { kunci: "bulanan", label: "Bulan ini" },
  { kunci: "tahunan", label: "Tahun ini" },
  { kunci: "custom", label: "Rentang..." },
];

const hariLalu = (n) => {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return d.toISOString().slice(0, 10);
};

const MisPage = () => {
  const [query, setQuery] = useSearchParams();

  const tab = TAB.find((t) => t.kunci === query.get("tab")) ?? TAB[0];
  const dari = query.get("dari") ?? "";
  const sampai = query.get("sampai") ?? "";
  const custom = Boolean(dari || sampai);
  const periode = custom ? "custom" : (query.get("periode") ?? "bulanan");

  // Backend memakai dari/sampai kalau dikirim, jadi keduanya tidak dicampur.
  const params = custom ? { dari, sampai } : { periode };

  const [draftDari, setDraftDari] = useState(dari || hariLalu(29));
  const [draftSampai, setDraftSampai] = useState(sampai || hariLalu(0));
  const [bukaRentang, setBukaRentang] = useState(custom);

  const ubahQuery = (ubah) => {
    const baru = new URLSearchParams(query);
    Object.entries(ubah).forEach(([k, v]) => (v ? baru.set(k, v) : baru.delete(k)));
    setQuery(baru, { replace: true });
  };

  const pilihPeriode = (kunci) => {
    if (kunci === "custom") {
      setBukaRentang(true);
      return;
    }
    setBukaRentang(false);
    ubahQuery({ periode: kunci === "bulanan" ? "" : kunci, dari: "", sampai: "" });
  };

  const terapkanRentang = (e) => {
    e.preventDefault();
    ubahQuery({ periode: "", dari: draftDari, sampai: draftSampai });
  };

  // Jumlah peringatan ditampilkan di tab supaya terlihat dari tab mana pun.
  const alarm = useMis(misApi.peringatan, params);
  const jumlahGawat = alarm.data ? alarm.data.ringkasan.kritis + alarm.data.ringkasan.perhatian : 0;

  const Isi = tab.isi;

  return (
    <>
      <DashboardHeader
        judul="Sistem Informasi Manajemen"
        deskripsi="Ringkasan transaksi menjadi bahan keputusan: tren, produk, pelanggan, operasional, dan hal yang perlu ditindak."
      />

      <div className="dash-body">
        <div className="card mis-filter">
          <div className="row between gap-12 wrap">
            <div className="mis-periode" role="group" aria-label="Pilih periode">
              {PERIODE.map((p) => (
                <button
                  key={p.kunci}
                  type="button"
                  className={(bukaRentang ? p.kunci === "custom" : periode === p.kunci) ? "aktif" : ""}
                  onClick={() => pilihPeriode(p.kunci)}
                >
                  {p.label}
                </button>
              ))}
            </div>

            {bukaRentang && (
              <form className="row gap-8 wrap" onSubmit={terapkanRentang}>
                <input
                  type="date"
                  className="input"
                  value={draftDari}
                  onChange={(e) => setDraftDari(e.target.value)}
                  aria-label="Dari tanggal"
                />
                <span className="muted small">sampai</span>
                <input
                  type="date"
                  className="input"
                  value={draftSampai}
                  onChange={(e) => setDraftSampai(e.target.value)}
                  aria-label="Sampai tanggal"
                />
                <button type="submit" className="btn btn-sm">
                  Terapkan
                </button>
              </form>
            )}
          </div>
        </div>

        <nav className="mis-tabs" aria-label="Laporan MIS">
          {TAB.map((t) => (
            <button
              key={t.kunci}
              type="button"
              className={`mis-tab${t.kunci === tab.kunci ? " aktif" : ""}`}
              onClick={() => ubahQuery({ tab: t.kunci === "eksekutif" ? "" : t.kunci })}
            >
              <span>{t.ikon}</span>
              {t.label}
              {t.kunci === "peringatan" && jumlahGawat > 0 && (
                <span className="mis-hitung">{jumlahGawat}</span>
              )}
            </button>
          ))}
        </nav>

        <Isi
          key={tab.kunci}
          params={params}
          pindahTab={(kunci) => ubahQuery({ tab: kunci === "eksekutif" ? "" : kunci })}
        />
      </div>
    </>
  );
};

export default MisPage;
