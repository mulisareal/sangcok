import React from "react";
import { useSearchParams } from "react-router-dom";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import Basis from "./Basis";
import Diagnosa from "./Diagnosa";
import Fakta from "./Fakta";
import Konsultasi from "./Konsultasi";
import Riwayat from "./Riwayat";
import "../dss/dss.css";
import "./es.css";

/**
 * Pusat Sistem Pakar: satu halaman untuk semua yang ada di api/es.php.
 *
 * Tab dan rentang disimpan di query string seperti Pusat DSS, supaya
 * tautan ke satu diagnosa tertentu bisa dibagikan.
 *
 * Halaman ini terbuka untuk staff ke atas. Isi yang berbeda per peran
 * (riwayat milik siapa, boleh ubah aturan atau tidak) diputuskan server.
 */

const TAB = [
  { kunci: "diagnosa", label: "Diagnosa Otomatis", ikon: "🩺", isi: Diagnosa, pakaiRentang: true },
  { kunci: "fakta", label: "Fakta Lintas Sistem", ikon: "🔗", isi: Fakta, pakaiRentang: true },
  { kunci: "konsultasi", label: "Konsultasi", ikon: "💬", isi: Konsultasi },
  { kunci: "riwayat", label: "Riwayat", ikon: "🕘", isi: Riwayat },
  { kunci: "basis", label: "Basis Pengetahuan", ikon: "📖", isi: Basis },
];

const RENTANG = [7, 30, 60, 90];

const hariLalu = (n) => {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return d.toISOString().slice(0, 10);
};

const EsPage = () => {
  const [query, setQuery] = useSearchParams();

  const tab = TAB.find((t) => t.kunci === query.get("tab")) ?? TAB[0];
  const hari = Number(query.get("hari") ?? 30);
  const params = { dari: hariLalu(hari - 1), sampai: hariLalu(0) };

  const ubahQuery = (ubah) => {
    const baru = new URLSearchParams(query);
    Object.entries(ubah).forEach(([k, v]) => (v ? baru.set(k, v) : baru.delete(k)));
    setQuery(baru, { replace: true });
  };

  const pindahTab = (kunci) => ubahQuery({ tab: kunci === "diagnosa" ? "" : kunci });

  const Isi = tab.isi;

  return (
    <>
      <DashboardHeader
        judul="Sistem Pakar"
        deskripsi="Lapisan paling atas: membaca fakta dari TPS, OAS, KMS, MIS, dan DSS, lalu menalar seperti pakar untuk menjawab apa masalahnya, kenapa, dan harus berbuat apa."
      />

      <div className="dash-body">
        <nav className="dss-tabs" aria-label="Fitur sistem pakar">
          {TAB.map((t) => (
            <button
              key={t.kunci}
              type="button"
              className={`dss-tab${t.kunci === tab.kunci ? " aktif" : ""}`}
              onClick={() => pindahTab(t.kunci)}
            >
              <span>{t.ikon}</span>
              {t.label}
            </button>
          ))}
        </nav>

        {tab.pakaiRentang && (
          <div className="row gap-12 wrap">
            <span className="small muted">Data MIS &amp; DSS dibaca dari</span>
            <div className="dss-tabs" role="group" aria-label="Rentang data">
              {RENTANG.map((n) => (
                <button
                  key={n}
                  type="button"
                  className={`dss-tab${hari === n ? " aktif" : ""}`}
                  onClick={() => ubahQuery({ hari: n === 30 ? "" : String(n) })}
                >
                  {n} hari
                </button>
              ))}
            </div>
          </div>
        )}

        <Isi key={tab.kunci} params={params} pindahTab={pindahTab} />
      </div>
    </>
  );
};

export default EsPage;
