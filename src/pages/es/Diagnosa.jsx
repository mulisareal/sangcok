import React from "react";
import { esApi } from "../../api/client";
import { StatCard } from "../../components/ui";
import { KartuKesimpulan, Kosong, Muat, PenjelasanModel, PetaIntegrasi } from "./komponen";
import { hitungPerLapisan, useEs } from "./esUtil";

/**
 * Tab pembuka: diagnosa otomatis (runut maju).
 *
 * Sistem membaca keadaan toko dari kelima lapisan tanpa ditanya, lalu
 * menyodorkan kesimpulan dari yang paling gawat.
 */

const NADA_KEADAAN = {
  "perlu tindakan hari ini": "alert-error",
  "perlu dipantau": "alert-warn",
  terkendali: "alert-success",
};

const Diagnosa = ({ params, pindahTab }) => {
  const status = useEs(esApi.diagnosa, params);

  return (
    <Muat status={status} pesan="Mengumpulkan fakta dari TPS, OAS, KMS, MIS, dan DSS...">
      {(data) => {
        const r = data.ringkasan;

        return (
          <>
            <div className={`alert ${NADA_KEADAAN[r.keadaan_umum] ?? "alert-info"}`}>
              <b>Keadaan toko: {r.keadaan_umum}.</b> {r.gejala_terdeteksi} dari{" "}
              {r.gejala_diperiksa} gejala terdeteksi, menghasilkan {r.kesimpulan} kesimpulan.
            </div>

            <div className="grid grid-4">
              <StatCard
                icon="🚨"
                tone="red"
                label="Kritis"
                value={r.kritis}
                foot="Perlu tindakan hari ini"
              />
              <StatCard
                icon="⚠️"
                tone="amber"
                label="Perlu perhatian"
                value={r.perhatian}
                foot="Pantau dalam beberapa hari"
              />
              <StatCard icon="💡" tone="blue" label="Informasi" value={r.info} foot="Bahan perbaikan" />
              <StatCard
                icon="📋"
                tone="purple"
                label="Aturan di basis"
                value={r.aturan_dipakai}
                foot={`${r.gejala_terdeteksi}/${r.gejala_diperiksa} gejala menyala`}
              />
            </div>

            <div className="card">
              <div className="row between gap-12 wrap mb-16">
                <div>
                  <h3>Integrasi lima sistem</h3>
                  <p className="small muted mt-8">
                    Simpul yang menyala berarti lapisan itu menyumbang gejala pada periode ini.
                  </p>
                </div>
                <button type="button" className="btn btn-sm btn-outline" onClick={() => pindahTab("fakta")}>
                  Lihat semua fakta →
                </button>
              </div>
              <PetaIntegrasi hitung={hitungPerLapisan(data.fakta)} />
            </div>

            <PenjelasanModel ikon="🧠" judul={data.metode.nama}>
              {data.metode.cara}
            </PenjelasanModel>

            <div className="row between gap-12 wrap">
              <h3>Kesimpulan</h3>
              <button type="button" className="btn btn-sm btn-outline" onClick={status.muatUlang}>
                ↻ Diagnosa ulang
              </button>
            </div>

            {data.kesimpulan.length ? (
              <div className="stack gap-16">
                {data.kesimpulan.map((k, i) => (
                  <KartuKesimpulan key={k.kode} k={k} terbuka={i === 0 && k.tingkat === "kritis"} />
                ))}
              </div>
            ) : (
              <div className="card">
                <Kosong>
                  Tidak ada masalah yang cukup diyakini pada periode ini. Kalau kamu merasakan
                  sesuatu yang tidak tercatat sistem, coba{" "}
                  <button type="button" className="link-btn" onClick={() => pindahTab("konsultasi")}>
                    konsultasi terpandu
                  </button>
                  .
                </Kosong>
              </div>
            )}
          </>
        );
      }}
    </Muat>
  );
};

export default Diagnosa;
