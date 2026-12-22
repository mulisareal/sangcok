import React, { useState } from "react";
import { esApi } from "../../api/client";
import { useApp } from "../../context/AppContext";
import { KartuKesimpulan, LencanaTingkat, Kosong, MeterCf, Muat, PenjelasanModel } from "./komponen";
import { PILIHAN_JAWABAN, persenCf, useEs } from "./esUtil";

/**
 * Konsultasi terpandu (runut balik).
 *
 * Pengguna memilih satu dugaan, lalu sistem hanya menanyakan gejala yang
 * paling menentukan. Pertanyaan berhenti sendiri begitu jawabannya sudah
 * cukup, keputusan berhentinya ada di server.
 */

const PilihDugaan = ({ diagnosa, mulai, memulai }) => {
  const bisa = diagnosa.filter((d) => d.jumlah_aturan > 0);

  if (!bisa.length) {
    return <Kosong>Belum ada dugaan yang punya aturan. Isi basis pengetahuan dulu.</Kosong>;
  }

  return (
    <div className="grid grid-3">
      {bisa.map((d) => (
        <button
          key={d.kode}
          type="button"
          className={`es-dugaan ${d.tingkat}`}
          disabled={Boolean(memulai)}
          onClick={() => mulai(d.kode)}
        >
          <div className="row between gap-8">
            <LencanaTingkat tingkat={d.tingkat} />
            <span className="tiny muted">{d.kode}</span>
          </div>
          <b className="mt-8">{d.nama}</b>
          <span className="tiny muted mt-8">
            {memulai === d.kode ? "Membuka konsultasi..." : `${d.jumlah_aturan} aturan terkait`}
          </span>
        </button>
      ))}
    </div>
  );
};

const Konsultasi = () => {
  const { toast } = useApp();
  const basis = useEs(esApi.basis);

  const [sesi, setSesi] = useState(null);
  const [memulai, setMemulai] = useState("");
  const [mengirim, setMengirim] = useState(false);

  const mulai = async (kode) => {
    setMemulai(kode);
    try {
      const res = await esApi.mulai(kode);
      setSesi({
        id: res.id_konsultasi,
        tujuan: res.tujuan,
        metode: res.metode,
        pertanyaan: res.pertanyaan,
        jawaban: [],
        cf: 0,
        batasAtas: 1,
        selesai: false,
        kesimpulan: null,
      });
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemulai("");
    }
  };

  const jawab = async (pilihan) => {
    const tanya = sesi.pertanyaan;
    setMengirim(true);
    try {
      const res = await esApi.jawab(sesi.id, tanya.kode, pilihan.cf);
      setSesi((s) => ({
        ...s,
        pertanyaan: res.pertanyaan ?? null,
        jawaban: [...s.jawaban, { ...tanya, pilihan }],
        cf: res.cf_sementara,
        batasAtas: res.batas_atas,
        selesai: res.selesai,
        kesimpulan: res.kesimpulan,
      }));
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMengirim(false);
    }
  };

  if (!sesi) {
    return (
      <>
        <PenjelasanModel ikon="💬" judul="Konsultasi terpandu">
          Pilih masalah yang kamu curigai. Sistem akan bertanya beberapa hal yang tidak bisa
          dibaca dari data, misalnya keluhan pembeli atau keadaan gudang, lalu menggabungkannya
          dengan aturan pakar untuk memutuskan apakah dugaanmu terbukti.
        </PenjelasanModel>

        <Muat status={basis} pesan="Memuat daftar dugaan...">
          {(data) => <PilihDugaan diagnosa={data.diagnosa} mulai={mulai} memulai={memulai} />}
        </Muat>
      </>
    );
  }

  return (
    <>
      <div className="card">
        <div className="row between gap-12 wrap">
          <div>
            <div className="tiny muted">Memeriksa dugaan · konsultasi #{sesi.id}</div>
            <h3 className="mt-8">{sesi.tujuan.nama}</h3>
          </div>
          <button type="button" className="btn btn-sm btn-outline" onClick={() => setSesi(null)}>
            {sesi.selesai ? "Konsultasi lain" : "Batalkan"}
          </button>
        </div>

        <div className="mt-16">
          <div className="tiny muted mb-8">
            Keyakinan sementara · batas tertinggi yang masih mungkin {persenCf(sesi.batasAtas)}
          </div>
          <MeterCf cf={sesi.cf} batasAtas={sesi.batasAtas} />
        </div>
      </div>

      {!sesi.selesai && sesi.pertanyaan && (
        <div className="card es-tanya">
          <div className="tiny muted">
            Pertanyaan {sesi.jawaban.length + 1} · {sesi.pertanyaan.kode}
          </div>
          <h3 className="mt-8" style={{ lineHeight: 1.5 }}>
            {sesi.pertanyaan.teks}
          </h3>
          {sesi.pertanyaan.keterangan && (
            <p className="small muted mt-8">{sesi.pertanyaan.keterangan}</p>
          )}

          <div className="es-pilihan mt-16">
            {PILIHAN_JAWABAN.map((p) => (
              <button
                key={p.cf}
                type="button"
                className="es-pilih"
                disabled={mengirim}
                onClick={() => jawab(p)}
              >
                <span>{p.ikon}</span>
                {p.label}
              </button>
            ))}
          </div>
        </div>
      )}

      {sesi.selesai && sesi.kesimpulan && (
        <>
          <div className={`alert ${sesi.kesimpulan.terbukti ? "alert-warn" : "alert-success"}`}>
            <b>
              {sesi.kesimpulan.terbukti
                ? "Dugaan terbukti."
                : "Dugaan tidak cukup terbukti."}
            </b>{" "}
            {sesi.kesimpulan.alasan_berhenti}
          </div>
          {sesi.kesimpulan.terbukti && <KartuKesimpulan k={sesi.kesimpulan} terbuka />}
        </>
      )}

      {sesi.jawaban.length > 0 && (
        <div className="card">
          <h3 className="mb-16">Jawabanmu</h3>
          <div className="stack gap-8">
            {sesi.jawaban.map((j, i) => (
              <div key={j.kode} className="row between gap-12 small es-jawaban">
                <span>
                  <span className="muted">{i + 1}.</span> {j.teks}
                </span>
                <b>
                  {j.pilihan.ikon} {j.pilihan.label}
                </b>
              </div>
            ))}
          </div>
        </div>
      )}

      <PenjelasanModel ikon="🧠" judul={sesi.metode.nama}>
        {sesi.metode.cara}
      </PenjelasanModel>
    </>
  );
};

export default Konsultasi;
