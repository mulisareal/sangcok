import React from "react";
import { useSearchParams } from "react-router-dom";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import Kokpit from "./Kokpit";
import Pasar from "./Pasar";
import Telusur from "./Telusur";
import Tren from "./Tren";
import "../mis/mis.css";
import "./eis.css";

/**
 * Pusat EIS (Executive Information System): layar pimpinan.
 *
 * Tiga tab mengikuti cara pimpinan membaca bisnis:
 *   Kokpit   -> sehat atau tidak, sekarang juga
 *   Tren     -> ke mana arahnya beberapa bulan ini
 *   Telusur  -> kalau ada yang janggal, dari mana asalnya
 *   Pasar    -> DATA EKSTERNAL: posisi toko dibanding pesaing & pasar.
 *               Inilah pembeda paling tegas dari MIS, yang hanya membaca
 *               data dari dalam toko.
 *
 * Semua pilihan disimpan di query string, jadi tautan ke satu tampilan
 * (misalnya produk kategori Rasa Manis bulan Oktober) bisa dibagikan.
 */

const TAB = [
  { kunci: "kokpit", label: "Kokpit", ikon: "🛫" },
  { kunci: "tren", label: "Tren Bulanan", ikon: "📈" },
  { kunci: "telusur", label: "Telusur", ikon: "🔍" },
  { kunci: "pasar", label: "Pasar & Pesaing", ikon: "🌍" },
];

/** Bulan menurut jam lokal, bukan UTC, supaya tanggal 1 dini hari tidak jatuh ke bulan lalu. */
const bulanIni = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
};

const EisPage = () => {
  const [query, setQuery] = useSearchParams();

  const tab = TAB.find((t) => t.kunci === query.get("tab"))?.kunci ?? "kokpit";

  const ubahQuery = (ubah) => {
    const baru = new URLSearchParams(query);
    Object.entries(ubah).forEach(([k, v]) =>
      v === "" || v === null || v === undefined ? baru.delete(k) : baru.set(k, String(v)),
    );
    setQuery(baru, { replace: true });
  };

  const pindahTab = (kunci) => ubahQuery({ tab: kunci === "kokpit" ? "" : kunci });

  const jumlahBulan = Number(query.get("n") ?? 12);
  const bulan = query.get("bulan") ?? bulanIni();
  const dimensi = query.get("dimensi") ?? "kategori";
  const kategori = query.get("kategori") ?? "";

  return (
    <>
      <DashboardHeader
        judul="Sistem Informasi Eksekutif"
        deskripsi="Layar pimpinan. Bedanya dengan MIS: selain merangkum semua lapisan sistem jadi beberapa angka kunci, layar ini juga membaca data dari LUAR toko (harga pesaing, harga bahan baku, pertumbuhan pasar), jadi pimpinan tahu posisi Sangcok di pasar, bukan cuma angka penjualannya sendiri."
      />

      <div className="dash-body">
        <nav className="mis-tabs" aria-label="Tampilan EIS">
          {TAB.map((t) => (
            <button
              key={t.kunci}
              type="button"
              className={`mis-tab${t.kunci === tab ? " aktif" : ""}`}
              onClick={() => pindahTab(t.kunci)}
            >
              <span>{t.ikon}</span>
              {t.label}
            </button>
          ))}
        </nav>

        {tab === "kokpit" && <Kokpit pindahTab={pindahTab} />}

        {tab === "tren" && (
          <Tren
            jumlahBulan={[6, 12, 24].includes(jumlahBulan) ? jumlahBulan : 12}
            ubahJumlahBulan={(n) => ubahQuery({ n: n === 12 ? "" : n })}
            telusuri={(b) => ubahQuery({ tab: "telusur", bulan: b, dimensi: "", kategori: "" })}
          />
        )}

        {tab === "pasar" && <Pasar />}

        {tab === "telusur" && (
          <Telusur
            bulan={bulan}
            dimensi={dimensi}
            kategori={kategori}
            ubah={(u) => ubahQuery({ ...u, ...(u.dimensi === "kategori" ? { dimensi: "" } : {}) })}
          />
        )}
      </div>
    </>
  );
};

export default EisPage;
