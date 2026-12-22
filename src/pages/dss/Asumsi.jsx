import React, { useState } from "react";
import { dssApi } from "../../api/client";
import { Loading } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { tanggalJam } from "../../utils/format";
import { Kosong, Muat, PenjelasanModel } from "./komponen";
import { desimal, useDss } from "./dssUtil";

/**
 * Asumsi model dan skenario tersimpan.
 *
 * Inilah yang membedakan DSS dari laporan: dasar perhitungannya tidak
 * dipaku di dalam kode, tapi dipegang orang yang memutuskan. Mengubah satu
 * angka di sini mengubah hasil seluruh laporan DSS.
 */

const SATUAN = {
  hari: "hari",
  persen: "%",
  rupiah: "Rp",
  koefisien: "",
};

/** Satu kartu asumsi dengan isian angkanya. */
const KartuAsumsi = ({ p, onSimpan, sedangSimpan }) => {
  // Isian tidak disinkronkan lewat effect. Induknya memberi key yang memuat
  // nilai dari server, jadi begitu nilainya berubah komponen ini dipasang
  // ulang dan isiannya ikut segar dengan sendirinya.
  const [nilai, setNilai] = useState(String(p.nilai));

  const berubah = Number(nilai) !== Number(p.nilai);
  const bedaDariAwal = Number(p.nilai) !== Number(p.nilai_awal);

  const kirim = (e) => {
    e.preventDefault();
    onSimpan(p.kode, Number(nilai));
  };

  return (
    <form className={`dss-asumsi-kartu${berubah ? " berubah" : ""}`} onSubmit={kirim}>
      <div className="row between gap-8 wrap">
        <span className="bold small">{p.label}</span>
        {bedaDariAwal && (
          <span className="tiny muted" title={`Nilai awal: ${p.nilai_awal}`}>
            diubah dari {desimal(p.nilai_awal)}
          </span>
        )}
      </div>

      <p className="tiny muted" style={{ lineHeight: 1.65, minHeight: 34 }}>
        {p.keterangan}
      </p>

      <div className="input-baris">
        {p.satuan === "rupiah" && <span className="small muted">Rp</span>}
        <input
          type="number"
          step={p.satuan === "koefisien" ? "0.1" : p.satuan === "rupiah" ? "1000" : "1"}
          value={nilai}
          onChange={(e) => setNilai(e.target.value)}
          aria-label={p.label}
        />
        {p.satuan !== "rupiah" && <span className="small muted">{SATUAN[p.satuan] ?? p.satuan}</span>}
        <button type="submit" className="btn btn-sm" disabled={!berubah || sedangSimpan}>
          Simpan
        </button>
      </div>

      {p.diubah_oleh && (
        <span className="tiny muted">
          Terakhir diubah {p.diubah_oleh} · {tanggalJam(p.waktu_diubah)}
        </span>
      )}
    </form>
  );
};

const Asumsi = () => {
  const { user, toast } = useApp();
  const status = useDss(dssApi.parameter, {});
  const skenario = useDss(dssApi.skenario, {});
  const [sedangSimpan, setSedangSimpan] = useState(false);

  const jalankan = async (fn) => {
    setSedangSimpan(true);
    try {
      const res = await fn();
      toast(res.message, "success");
      status.muatUlang();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setSedangSimpan(false);
    }
  };

  const simpan = (kode, nilai) => jalankan(() => dssApi.simpanParameter(kode, nilai));

  const kembalikan = () => {
    if (!window.confirm("Kembalikan semua asumsi ke nilai awal? Hasil seluruh laporan DSS akan ikut berubah.")) {
      return;
    }
    jalankan(() => dssApi.resetParameter());
  };

  const hapusSkenario = async (s) => {
    if (!window.confirm(`Hapus skenario "${s.nama}"?`)) return;
    try {
      const res = await dssApi.hapusSkenario(s.id);
      toast(res.message, "success");
      skenario.muatUlang();
    } catch (err) {
      toast(err.message, "error");
    }
  };

  return (
    <>
      <PenjelasanModel ikon="🎛️" judul="Kenapa angka ini bisa diubah">
        Model DSS berdiri di atas asumsi. Lama pengadaan di tokomu belum tentu sama
        dengan toko lain, begitu juga biaya tetap dan seberapa peka pembeli terhadap
        harga. Mengubah satu angka di sini langsung mengubah hasil seluruh laporan
        DSS, dan itu memang maksudnya: modelnya mengikuti pertimbanganmu, bukan
        sebaliknya.
      </PenjelasanModel>

      <Muat status={status} pesan="Memuat asumsi model...">
        {(data) => (
          <>
            <div className="card">
              <div className="row between gap-12 wrap">
                <div>
                  <h2 style={{ fontSize: 17 }}>Asumsi model</h2>
                  <p className="small muted mt-8" style={{ maxWidth: "64ch" }}>
                    {data.catatan}
                  </p>
                </div>
                <button
                  type="button"
                  className="btn btn-sm btn-outline"
                  onClick={kembalikan}
                  disabled={sedangSimpan}
                >
                  Kembalikan semua ke awal
                </button>
              </div>
            </div>

            <div className="dss-asumsi">
              {data.data.map((p) => (
                <KartuAsumsi
                  key={`${p.kode}:${p.nilai}`}
                  p={p}
                  onSimpan={simpan}
                  sedangSimpan={sedangSimpan}
                />
              ))}
            </div>
          </>
        )}
      </Muat>

      <div className="card">
        <div className="card-head">
          <h3>Skenario tersimpan</h3>
        </div>
        <p className="small muted mb-16">
          Simulasi yang pernah disimpan, supaya beberapa pilihan bisa dibandingkan
          lintas waktu. Manager hanya bisa menghapus skenario buatannya sendiri,
          admin bisa menghapus semuanya.
        </p>

        {skenario.memuat ? (
          <Loading pesan="Memuat skenario..." />
        ) : skenario.error ? (
          <Kosong>{skenario.error}</Kosong>
        ) : (skenario.data?.data ?? []).length === 0 ? (
          <Kosong>
            Belum ada skenario tersimpan. Jalankan simulasi di tab Simulasi, lalu simpan
            hasilnya kalau ingin dibandingkan nanti.
          </Kosong>
        ) : (
          <div className="table-wrap">
            <table style={{ minWidth: 720 }}>
              <thead>
                <tr>
                  <th>Nama</th>
                  <th>Jenis</th>
                  <th>Catatan</th>
                  <th>Dibuat</th>
                  <th className="right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                {skenario.data.data.map((s) => (
                  <tr key={s.id}>
                    <td className="strong">{s.nama}</td>
                    <td>
                      <span className="badge badge-abu">{s.jenis}</span>
                    </td>
                    <td className="small muted">{s.catatan ?? "-"}</td>
                    <td className="small muted">
                      {s.dibuat_oleh ?? "-"}
                      <div className="tiny muted">{tanggalJam(s.waktu_dibuat)}</div>
                    </td>
                    <td className="right">
                      <button
                        type="button"
                        className="btn btn-sm btn-outline"
                        onClick={() => hapusSkenario(s)}
                        disabled={user?.role !== "admin" && s.dibuat_oleh !== user?.name}
                        title={
                          user?.role !== "admin" && s.dibuat_oleh !== user?.name
                            ? "Skenario ini dibuat orang lain"
                            : undefined
                        }
                      >
                        Hapus
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </>
  );
};

export default Asumsi;
