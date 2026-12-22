import React, { useState } from "react";
import { useSearchParams } from "react-router-dom";
import { dssApi } from "../../api/client";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import Asumsi from "./Asumsi";
import Impas from "./Impas";
import Pengadaan from "./Pengadaan";
import Peramalan from "./Peramalan";
import Ringkasan from "./Ringkasan";
import Saw from "./Saw";
import Simulasi from "./Simulasi";
import { useDss } from "./dssUtil";
import "./dss.css";

/**
 * Pusat DSS: satu halaman untuk semua model keputusan di api/dss.php.
 *
 * Tab pertama adalah INTI-nya: pembobotan SAW untuk prioritas produk dan
 * peringkat pegawai, lengkap dengan bobot kriteria dan setiap langkah
 * perhitungannya. Tab lain adalah model pendukung.
 *
 * Tab dan rentang tanggal disimpan di query string, jadi tautan ke satu
 * analisis tertentu bisa langsung dibagikan ke rekan kerja.
 *
 * Bedanya dengan Pusat MIS: MIS memakai periode siap pakai seperti "bulan
 * ini", sedangkan DSS memakai rentang hari ke belakang. Model peramalan
 * dan EOQ butuh deret waktu yang menyambung sampai hari ini, bukan
 * potongan bulan kalender.
 */

const TAB = [
  { kunci: "saw", label: "Pembobotan SAW", ikon: "🧮", isi: Saw },
  { kunci: "ringkasan", label: "Ringkasan", ikon: "🧭", isi: Ringkasan },
  { kunci: "peramalan", label: "Peramalan", ikon: "📉", isi: Peramalan },
  { kunci: "pengadaan", label: "Pengadaan", ikon: "📦", isi: Pengadaan },
  { kunci: "simulasi", label: "Simulasi Harga", ikon: "💸", isi: Simulasi },
  { kunci: "impas", label: "Titik Impas", ikon: "⚖️", isi: Impas },
  { kunci: "asumsi", label: "Asumsi & Skenario", ikon: "🎛️", isi: Asumsi },
];

const RENTANG = [
  { hari: 30, label: "30 hari" },
  { hari: 60, label: "60 hari" },
  { hari: 90, label: "90 hari" },
  { hari: 180, label: "180 hari" },
];

const hariLalu = (n) => {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return d.toISOString().slice(0, 10);
};

const DssPage = () => {
  const [query, setQuery] = useSearchParams();

  // Tautan lama ?tab=prioritas (misalnya dari sistem pakar) diarahkan ke tab SAW.
  const kunciTab = query.get("tab") === "prioritas" ? "saw" : query.get("tab");
  const tab = TAB.find((t) => t.kunci === kunciTab) ?? TAB[0];
  const keTab = (kunci) => ({ tab: kunci === TAB[0].kunci ? "" : kunci === "prioritas" ? "saw" : kunci });
  const dari = query.get("dari") ?? "";
  const sampai = query.get("sampai") ?? "";
  const custom = Boolean(dari || sampai);

  // Tanpa rentang di URL, backend memakai asumsi hari_analisis miliknya.
  const hari = Number(query.get("hari") ?? 0);
  const params = custom
    ? { dari, sampai }
    : hari
      ? { dari: hariLalu(hari - 1), sampai: hariLalu(0) }
      : {};

  const [draftDari, setDraftDari] = useState(dari || hariLalu(29));
  const [draftSampai, setDraftSampai] = useState(sampai || hariLalu(0));
  const [bukaRentang, setBukaRentang] = useState(custom);

  const ubahQuery = (ubah) => {
    const baru = new URLSearchParams(query);
    Object.entries(ubah).forEach(([k, v]) => (v ? baru.set(k, v) : baru.delete(k)));
    setQuery(baru, { replace: true });
  };

  const pilihRentang = (n) => {
    setBukaRentang(false);
    ubahQuery({ hari: String(n), dari: "", sampai: "" });
  };

  const terapkanRentang = (e) => {
    e.preventDefault();
    ubahQuery({ hari: "", dari: draftDari, sampai: draftSampai });
  };

  // Jumlah tindakan mendesak ditempel di tab Ringkasan supaya terlihat
  // dari tab mana pun, sama seperti lonceng peringatan di MIS.
  const ringkas = useDss(dssApi.ringkasan, params);
  const jumlahGawat = ringkas.data
    ? ringkas.data.ringkasan.kritis + ringkas.data.ringkasan.perhatian
    : 0;

  const Isi = tab.isi;

  return (
    <>
      <DashboardHeader
        judul="Sistem Pendukung Keputusan"
        deskripsi="Kalau MIS menjawab apa yang terjadi, halaman ini menjawab sebaiknya berbuat apa. Intinya pembobotan SAW: kriteria diberi bobot oleh manajer, lalu produk dan pegawai dinilai dan diperingkat. Peramalan, pengadaan, simulasi harga, dan titik impas mendukung keputusan turunannya."
      />

      <div className="dash-body">
        {tab.kunci !== "asumsi" && (
          <div className="card">
            <div className="row between gap-12 wrap">
              <div className="dss-tabs" role="group" aria-label="Rentang data">
                {RENTANG.map((r) => (
                  <button
                    key={r.hari}
                    type="button"
                    className={`dss-tab${!bukaRentang && hari === r.hari ? " aktif" : ""}`}
                    onClick={() => pilihRentang(r.hari)}
                  >
                    {r.label}
                  </button>
                ))}
                <button
                  type="button"
                  className={`dss-tab${bukaRentang ? " aktif" : ""}`}
                  onClick={() => setBukaRentang(true)}
                >
                  Rentang...
                </button>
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

            {!custom && !hari && (
              <p className="tiny muted mt-8">
                Memakai rentang bawaan dari asumsi model. Ubah di tab Asumsi &amp;
                Skenario, atau pilih rentang lain di atas.
              </p>
            )}
          </div>
        )}

        <nav className="dss-tabs" aria-label="Model keputusan">
          {TAB.map((t) => (
            <button
              key={t.kunci}
              type="button"
              className={`dss-tab${t.kunci === tab.kunci ? " aktif" : ""}`}
              onClick={() => ubahQuery(keTab(t.kunci))}
            >
              <span>{t.ikon}</span>
              {t.label}
              {t.kunci === "ringkasan" && jumlahGawat > 0 && (
                <span className="dss-hitung">{jumlahGawat}</span>
              )}
            </button>
          ))}
        </nav>

        <Isi
          key={tab.kunci}
          params={params}
          pindahTab={(kunci) => ubahQuery(keTab(kunci))}
          keputusan={query.get("keputusan") ?? "produk"}
          pilihKeputusan={(k) => ubahQuery({ keputusan: k === "produk" ? "" : k })}
        />
      </div>
    </>
  );
};

export default DssPage;
