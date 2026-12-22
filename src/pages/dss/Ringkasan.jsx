import React from "react";
import { dssApi } from "../../api/client";
import { StatCard } from "../../components/ui";
import { rupiah } from "../../utils/format";
import { KartuTindakan, Kosong, Muat, PenjelasanModel, PeringatanDataBasi } from "./komponen";
import { IKON_TINDAKAN, angka, useDss } from "./dssUtil";

/**
 * Tab pembuka: semua model dijalankan sekaligus, hasilnya diringkas jadi
 * daftar tindakan berurutan dari yang paling mendesak.
 *
 * Ini halaman yang dibuka manajer kalau cuma punya waktu satu menit.
 */

/** Rincian kecil di bawah tiap kartu, bentuknya menyesuaikan jenis tindakan. */
const RincianTindakan = ({ t }) => {
  if (t.kode === "pengadaan_mendesak" && Array.isArray(t.data)) {
    return (
      <div className="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Produk</th>
              <th className="right">Sisa stok</th>
              <th className="right">Habis dalam</th>
              <th className="right">Pesan</th>
              <th className="right">Perkiraan biaya</th>
            </tr>
          </thead>
          <tbody>
            {t.data.map((d) => (
              <tr key={d.nama}>
                <td className="strong">{d.nama}</td>
                <td className="right">{angka(d.stok)}</td>
                <td className="right">
                  {d.habis_dalam_hari === null ? "-" : `±${d.habis_dalam_hari} hari`}
                </td>
                <td className="right bold">{angka(d.pesan)}</td>
                <td className="right">{rupiah(d.biaya)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    );
  }

  if ((t.kode === "produk_andalan" || t.kode === "produk_ditinjau") && Array.isArray(t.data)) {
    return (
      <div className="row gap-8 wrap">
        {t.data.map((d) => (
          <span key={d.nama} className="badge badge-abu">
            {d.peringkat ? `#${d.peringkat} ` : ""}
            {d.nama}
          </span>
        ))}
      </div>
    );
  }

  if (t.kode === "titik_impas" && t.data) {
    return (
      <div className="row gap-16 wrap small">
        <span>
          Butuh <b>{angka(t.data.bep_unit)}</b> unit
        </span>
        <span>
          Terjual <b>{angka(t.data.volume_sekarang)}</b> unit
        </span>
        <span>
          Perkiraan laba <b>{rupiah(t.data.laba_perkiraan)}</b>
        </span>
      </div>
    );
  }

  if (t.kode === "ramalan_permintaan" && t.data) {
    return (
      <div className="row gap-16 wrap small">
        <span>
          7 hari ke depan <b>{angka(Math.round(t.data.perkiraan))}</b> unit
        </span>
        <span>
          7 hari terakhir <b>{angka(Math.round(t.data.minggu_lalu))}</b> unit
        </span>
      </div>
    );
  }

  return null;
};

const Ringkasan = ({ params, pindahTab }) => {
  const status = useDss(dssApi.ringkasan, params);

  return (
    <Muat status={status} pesan="Menjalankan semua model keputusan...">
      {(data) => {
        const r = data.ringkasan;

        return (
          <>
            <PeringatanDataBasi kesegaran={data.kesegaran} />

            <PenjelasanModel ikon="🧭" judul="Cara daftar ini disusun">
              Empat model dijalankan sekaligus di atas data penjualanmu, lalu hasilnya
              digabung jadi daftar tindakan dan diurutkan dari yang paling mendesak.
              Angkanya perkiraan untuk membantu memutuskan, bukan kepastian.
            </PenjelasanModel>

            <div className="grid grid-4">
              <StatCard
                icon="🚨"
                tone="red"
                label="Perlu tindakan hari ini"
                value={r.kritis}
                foot="Kalau dibiarkan, ada akibat langsung"
              />
              <StatCard
                icon="⚠️"
                tone="amber"
                label="Perlu dipantau"
                value={r.perhatian}
                foot="Belum mendesak, tapi jangan dilupakan"
              />
              <StatCard
                icon="💡"
                tone="blue"
                label="Bahan pertimbangan"
                value={r.info}
                foot="Informasi untuk rencana berikutnya"
              />
              <StatCard
                icon="🧮"
                label="Model dijalankan"
                value={data.model_dipakai.length}
                foot="Peramalan, EOQ, SAW, titik impas"
              />
            </div>

            {data.tindakan.length === 0 ? (
              <div className="card">
                <Kosong>
                  Tidak ada yang perlu ditindak pada rentang ini. Semua model berjalan
                  dan tidak menemukan hal yang menyimpang.
                </Kosong>
              </div>
            ) : (
              <div className="stack gap-12">
                {data.tindakan.map((t) => (
                  <KartuTindakan
                    key={t.kode}
                    tingkat={t.tingkat}
                    ikon={IKON_TINDAKAN[t.tingkat] ?? "•"}
                    judul={t.judul}
                    pesan={t.pesan}
                    langkah={t.tindakan}
                  >
                    <RincianTindakan t={t} />
                  </KartuTindakan>
                ))}
              </div>
            )}

            <div className="card">
              <h2 style={{ fontSize: 17 }}>Telusuri lebih dalam</h2>
              <p className="small muted mt-8">
                Tiap tindakan di atas berasal dari satu model. Buka tabnya untuk melihat
                perhitungan lengkap dan mengubah asumsinya.
              </p>
              <div className="row gap-8 wrap mt-16">
                <button type="button" className="btn btn-sm btn-outline" onClick={() => pindahTab("peramalan")}>
                  📉 Peramalan permintaan
                </button>
                <button type="button" className="btn btn-sm btn-outline" onClick={() => pindahTab("pengadaan")}>
                  📦 Saran pengadaan
                </button>
                <button type="button" className="btn btn-sm btn-outline" onClick={() => pindahTab("saw")}>
                  🧮 Pembobotan SAW
                </button>
                <button type="button" className="btn btn-sm btn-outline" onClick={() => pindahTab("simulasi")}>
                  💸 Simulasi harga
                </button>
                <button type="button" className="btn btn-sm btn-outline" onClick={() => pindahTab("impas")}>
                  ⚖️ Titik impas
                </button>
                <button type="button" className="btn btn-sm btn-outline" onClick={() => pindahTab("asumsi")}>
                  🎛️ Ubah asumsi model
                </button>
              </div>
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Ringkasan;
