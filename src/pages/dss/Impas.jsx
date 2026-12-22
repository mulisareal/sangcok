import React, { useState } from "react";
import { dssApi } from "../../api/client";
import { StatCard } from "../../components/ui";
import { rupiah } from "../../utils/format";
import { AngkaBesar, Kosong, MeterCapaian, Muat, PenjelasanModel } from "./komponen";
import { angka, persen, useDss } from "./dssUtil";

/**
 * Analisis titik impas.
 *
 * Menjawab satu pertanyaan sederhana yang sering ditanya pemilik toko:
 * berapa yang harus terjual supaya semua biaya tertutup dan mulai untung.
 */

const Impas = ({ params }) => {
  const [biaya, setBiaya] = useState("");
  const [draft, setDraft] = useState("");

  const status = useDss(dssApi.impas, { ...params, biaya_tetap: biaya || undefined });

  const terapkan = (e) => {
    e.preventDefault();
    setBiaya(draft);
  };

  return (
    <Muat status={status} pesan="Menghitung titik impas...">
      {(data) => {
        const h = data.hasil;
        const a = data.asumsi;

        if (!h.bep_unit) {
          return (
            <>
              <PenjelasanModel ikon="⚖️">{data.penjelasan_model}</PenjelasanModel>
              <div className="card">
                <Kosong>{h.pesan ?? "Titik impas belum bisa dihitung."}</Kosong>
              </div>
            </>
          );
        }

        return (
          <>
            <PenjelasanModel ikon="⚖️" judul="Cara titik impas dihitung">
              {data.penjelasan_model}
            </PenjelasanModel>

            <div className="card">
              <form className="row between gap-12 wrap" onSubmit={terapkan}>
                <div>
                  <h2 style={{ fontSize: 17 }}>Biaya tetap</h2>
                  <p className="small muted mt-8" style={{ maxWidth: "58ch" }}>
                    Sewa, listrik, gaji tetap, dan pengeluaran lain yang jumlahnya sama
                    tiap bulan berapa pun yang terjual. Ubah di sini untuk melihat
                    pengaruhnya, atau setel permanen di tab Asumsi.
                  </p>
                </div>

                <label className="field" style={{ margin: 0, maxWidth: 240 }}>
                  <span>Biaya tetap per bulan</span>
                  <div className="row gap-8">
                    <input
                      type="number"
                      min="0"
                      step="100000"
                      value={draft}
                      onChange={(e) => setDraft(e.target.value)}
                      placeholder={String(a.biaya_tetap_bulanan)}
                    />
                    <button type="submit" className="btn btn-sm">
                      Hitung
                    </button>
                  </div>
                </label>
              </form>
            </div>

            <div className="grid grid-4">
              <StatCard
                icon="🎯"
                label="Titik impas"
                value={`${angka(h.bep_unit)} unit`}
                foot={rupiah(h.bep_rupiah)}
              />
              <StatCard
                icon="📦"
                tone="blue"
                label="Sudah terjual"
                value={`${angka(h.volume_sekarang)} unit`}
                foot={`${persen(h.capaian_persen)} dari titik impas`}
              />
              <StatCard
                icon={h.tercapai ? "✅" : "⏳"}
                tone={h.tercapai ? "green" : "amber"}
                label={h.tercapai ? "Sudah melewati impas" : "Kurang untuk impas"}
                value={`${angka(Math.abs(h.selisih_unit))} unit`}
                foot={h.tercapai ? "Kelebihan di atas titik impas" : "Masih perlu terjual"}
              />
              <StatCard
                icon="💵"
                tone={h.laba_perkiraan >= 0 ? "green" : "red"}
                label="Perkiraan laba periode ini"
                value={rupiah(h.laba_perkiraan)}
                foot="Setelah biaya tetap dipotong"
              />
            </div>

            <div className="card">
              <div className="card-head">
                <h3>Jarak ke titik impas</h3>
              </div>
              <MeterCapaian
                persenCapai={h.capaian_persen}
                keterangan={
                  h.tercapai
                    ? `Biaya tetap sudah tertutup. Setiap unit berikutnya menyumbang ${rupiah(h.margin_kontribusi)} langsung ke laba.`
                    : data.hari_lagi
                      ? `Kalau kecepatan jual tetap seperti sekarang, titik impas diperkirakan tercapai sekitar ${data.hari_lagi} hari lagi.`
                      : "Belum ada penjualan yang cukup untuk memperkirakan kapan impas tercapai."
                }
              />
            </div>

            <div className="card">
              <div className="card-head">
                <h3>Dari mana angkanya</h3>
              </div>
              <div className="row gap-24 wrap" style={{ alignItems: "flex-start" }}>
                <AngkaBesar label="Harga jual rata-rata" nilai={rupiah(a.harga_jual_rata)} nada="ink" />
                <AngkaBesar label="Harga modal rata-rata" nilai={rupiah(a.harga_modal_rata)} nada="muted" />
                <AngkaBesar
                  label="Margin kontribusi per unit"
                  nilai={rupiah(h.margin_kontribusi)}
                  nada="green"
                />
                <AngkaBesar
                  label="Biaya tetap periode ini"
                  nilai={rupiah(a.biaya_tetap_periode)}
                  nada="red"
                />
              </div>

              <p className="small muted mt-16" style={{ maxWidth: "76ch", lineHeight: 1.8 }}>
                Titik impas = biaya tetap periode ini dibagi margin kontribusi per unit,
                yaitu {rupiah(a.biaya_tetap_periode)} ÷ {rupiah(h.margin_kontribusi)} ={" "}
                <b>{angka(h.bep_unit)} unit</b>. Biaya tetap bulanan sebesar{" "}
                {rupiah(a.biaya_tetap_bulanan)} disetarakan dulu ke panjang rentang yang
                sedang kamu lihat, supaya sebanding dengan volume penjualannya.
              </p>
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Impas;
