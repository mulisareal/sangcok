import React, { useState } from "react";
import { Link } from "react-router-dom";
import { useApp } from "../../context/AppContext";
import {
  IKON_TINGKAT,
  LABEL_TINGKAT,
  LAPISAN,
  desimalCf,
  infoLapisan,
  nadaCf,
  pecahSaran,
  persenCf,
  tautanUntukPeran,
} from "./esUtil";

/**
 * Bagian bersama tab-tab Sistem Pakar.
 *
 * Mesin inferensi berjalan di server (api/lib/es.php). Komponen di sini
 * hanya menampilkan kesimpulan beserta rantai penalarannya, karena sistem
 * pakar yang tidak bisa menjelaskan dirinya sama saja dengan tebakan.
 */

export { Muat, Kosong } from "../mis/komponen";
export { PenjelasanModel } from "../dss/komponen";

/* -------------------------------------------------- meter keyakinan */

export const MeterCf = ({ cf, label, batasAtas }) => (
  <div className="es-meter-wrap">
    <div className="es-meter">
      {batasAtas !== undefined && (
        <i
          className="es-meter-batas"
          style={{ width: `${Math.min(100, batasAtas * 100)}%` }}
          title={`Paling tinggi bisa mencapai ${persenCf(batasAtas)}`}
        />
      )}
      <i
        className={`es-meter-isi nada-${nadaCf(cf)}`}
        style={{ width: `${Math.max(2, Math.min(100, cf * 100))}%` }}
      />
    </div>
    <b className="es-meter-angka">{persenCf(cf)}</b>
    {label && <span className="tiny muted">{label}</span>}
  </div>
);

/* --------------------------------------------------- lencana lapisan */

export const LencanaLapisan = ({ kode }) => {
  const l = infoLapisan(kode);
  return (
    <span className={`es-lapisan l-${kode.toLowerCase()}`} title={l.nama}>
      {l.ikon} {kode}
    </span>
  );
};

export const LencanaTingkat = ({ tingkat }) => (
  <span className={`es-tingkat ${tingkat}`}>
    {IKON_TINGKAT[tingkat]} {LABEL_TINGKAT[tingkat] ?? tingkat}
  </span>
);

/* ----------------------------------------------------- peta integrasi */

/**
 * Gambar kecil yang menunjukkan kelima sistem mengalirkan fakta ke mesin
 * inferensi. `hitung` berisi { TPS: { terdeteksi, diperiksa }, ... }.
 */
export const PetaIntegrasi = ({ hitung = {} }) => (
  <div className="es-peta">
    <div className="es-peta-sumber">
      {LAPISAN.filter((l) => l.kode !== "TANYA").map((l) => {
        const h = hitung[l.kode] ?? { terdeteksi: 0, diperiksa: 0 };
        return (
          <div
            key={l.kode}
            className={`es-peta-node${h.terdeteksi > 0 ? " menyala" : ""}`}
            title={`${l.nama}: ${l.arti}`}
          >
            <span className="es-peta-ikon">{l.ikon}</span>
            <b>{l.kode}</b>
            <span className="tiny muted">{l.label}</span>
            <span className="es-peta-hitung">
              {h.terdeteksi}/{h.diperiksa} gejala
            </span>
          </div>
        );
      })}
    </div>
    <div className="es-peta-panah" aria-hidden="true">
      ▼ fakta ▼
    </div>
    <div className="es-peta-mesin">
      <span>🧠</span>
      <div>
        <b>Mesin inferensi</b>
        <div className="tiny">Aturan JIKA-MAKA + faktor kepastian (MYCIN)</div>
      </div>
    </div>
  </div>
);

/* --------------------------------------------------- tabel penalaran */

/**
 * Tiap baris adalah satu aturan yang menyala.
 * CF aturan = CF fakta x CF pakar, lalu digabung dengan CF sebelumnya:
 *   CF baru = CF lama + CF aturan x (1 - CF lama)
 */
export const TabelPenalaran = ({ penalaran = [] }) => {
  if (!penalaran.length) {
    return <p className="small muted">Tidak ada aturan yang menyala.</p>;
  }

  return (
    <div className="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Langkah</th>
            <th>JIKA gejala</th>
            <th className="right" title="Seberapa pasti gejala ini ada">CF fakta</th>
            <th className="right" title="Bobot yang diberikan pakar pada aturan">CF pakar</th>
            <th className="right" title="CF fakta × CF pakar">CF aturan</th>
            <th className="right" title="Keyakinan gabungan sesudah aturan ini">Gabungan</th>
          </tr>
        </thead>
        <tbody>
          {penalaran.map((p, i) => (
            <tr key={p.kode_gejala}>
              <td className="muted">{i + 1}</td>
              <td>
                <div className="row gap-8 wrap">
                  <LencanaLapisan kode={p.lapisan} />
                  <span>{p.gejala}</span>
                </div>
              </td>
              <td className="right">{desimalCf(p.cf_fakta)}</td>
              <td className="right">{desimalCf(p.cf_pakar)}</td>
              <td className="right">{desimalCf(p.cf_aturan)}</td>
              <td className="right bold">
                <span className="muted">{desimalCf(p.cf_sebelum)} → </span>
                {desimalCf(p.cf_sesudah)}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
};

/* -------------------------------------------------- kartu kesimpulan */

export const KartuKesimpulan = ({ k, terbuka: bukaAwal = false }) => {
  const { user } = useApp();
  const [terbuka, setTerbuka] = useState(bukaAwal);

  const saran = pecahSaran(k.saran);
  const tautan = tautanUntukPeran(k.tautan_panel, user?.role);
  const lapisanTerlibat = [...new Set((k.penalaran ?? []).map((p) => p.lapisan))];

  return (
    <article className={`es-kesimpulan ${k.tingkat}`}>
      <div className="row between gap-12 wrap" style={{ alignItems: "flex-start" }}>
        <div style={{ flex: 1, minWidth: 240 }}>
          <div className="row gap-8 wrap">
            <LencanaTingkat tingkat={k.tingkat} />
            <span className="tiny muted">{k.kode}</span>
          </div>
          <h3 className="es-kesimpulan-judul">{k.nama}</h3>
          {k.penjelasan && (
            <p className="small muted mt-8" style={{ lineHeight: 1.75 }}>
              {k.penjelasan}
            </p>
          )}
        </div>

        <div style={{ minWidth: 200 }}>
          <div className="tiny muted mb-8">Keyakinan sistem</div>
          <MeterCf cf={k.cf} label={k.keyakinan?.label} />
        </div>
      </div>

      {lapisanTerlibat.length > 0 && (
        <div className="row gap-8 wrap mt-16">
          <span className="tiny muted">Bukti dari:</span>
          {lapisanTerlibat.map((l) => (
            <LencanaLapisan key={l} kode={l} />
          ))}
        </div>
      )}

      {saran.length > 0 && (
        <div className="es-saran">
          <div className="bold small mb-8">👉 Langkah penanganan</div>
          <ol>
            {saran.map((s) => (
              <li key={s}>{s}</li>
            ))}
          </ol>
        </div>
      )}

      <div className="row gap-8 wrap mt-16">
        <button
          type="button"
          className="btn btn-sm btn-outline"
          onClick={() => setTerbuka((v) => !v)}
          aria-expanded={terbuka}
        >
          {terbuka ? "Sembunyikan penalaran" : "🔍 Kenapa sistem menyimpulkan ini?"}
        </button>
        {tautan && (
          <Link className="btn btn-sm" to={tautan}>
            Buka halaman terkait →
          </Link>
        )}
        {k.panduan && (
          <Link className="btn btn-sm btn-ghost" to={`/pengetahuan/${k.panduan.slug}`}>
            📚 {k.panduan.judul}
          </Link>
        )}
      </div>

      {terbuka && (
        <div className="mt-16">
          <TabelPenalaran penalaran={k.penalaran} />
          <p className="tiny muted mt-8">
            CF aturan = CF fakta × CF pakar. Aturan yang menunjuk kesimpulan sama saling
            menguatkan: CF baru = CF lama + CF aturan × (1 − CF lama).
          </p>
        </div>
      )}
    </article>
  );
};
