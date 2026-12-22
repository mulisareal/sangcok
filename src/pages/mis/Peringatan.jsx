import React, { useState } from "react";
import { misApi } from "../../api/client";
import { EmptyState } from "../../components/ui";
import { rupiah, tanggal } from "../../utils/format";
import { Muat, PeriodeInfo } from "./komponen";
import { durasiJam, persen, useMis } from "./misUtil";

const LABEL_TINGKAT = { kritis: "Kritis", perhatian: "Perhatian", info: "Info" };

const LABEL_KOLOM = {
  nama: "Nama",
  kode: "Kode pesanan",
  status: "Status",
  stok: "Stok",
  minimum: "Minimum",
  nilai: "Nilai",
  umur_jam: "Umur",
  harga: "Harga jual",
  modal: "Harga modal",
  margin: "Margin",
  email: "Email",
  terakhir: "Terakhir belanja",
  hari_sejak: "Tidak kembali",
  frekuensi: "Frekuensi",
  omzet_kini: "Omzet periode ini",
  omzet_sebelum: "Omzet periode lalu",
  batal: "Pesanan batal",
  total: "Total pesanan",
  rasio: "Rasio batal",
  terkumpul: "Terkumpul",
  proyeksi: "Proyeksi akhir bulan",
  target: "Target",
  capaian_persen: "Proyeksi capaian",
};

const KOLOM_RUPIAH = ["nilai", "harga", "modal", "omzet_kini", "omzet_sebelum", "terkumpul", "proyeksi", "target"];
const KOLOM_PERSEN = ["margin", "rasio", "capaian_persen"];

const formatKolom = (kunci, nilai) => {
  if (KOLOM_RUPIAH.includes(kunci)) return rupiah(nilai);
  if (KOLOM_PERSEN.includes(kunci)) return persen(nilai);
  if (kunci === "umur_jam") return durasiJam(nilai);
  if (kunci === "hari_sejak") return `${nilai} hari`;
  if (kunci === "frekuensi") return `${nilai}x`;
  if (kunci === "terakhir") return tanggal(nilai);
  return nilai;
};

/** Data peringatan bisa berupa daftar baris atau satu objek angka. */
const Rincian = ({ data }) => {
  if (Array.isArray(data)) {
    if (data.length === 0) return null;
    const kolom = Object.keys(data[0]);
    return (
      <div className="table-wrap mt-16">
        <table style={{ minWidth: 120 * kolom.length }}>
          <thead>
            <tr>
              {kolom.map((k) => (
                <th key={k}>{LABEL_KOLOM[k] ?? k}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {data.map((baris, i) => (
              <tr key={i}>
                {kolom.map((k) => (
                  <td key={k}>{formatKolom(k, baris[k])}</td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    );
  }

  return (
    <div className="mis-angka-grid mt-16">
      {Object.entries(data ?? {}).map(([k, v]) => (
        <div key={k}>
          <div className="tiny muted">{LABEL_KOLOM[k] ?? k}</div>
          <div className="bold">{formatKolom(k, v)}</div>
        </div>
      ))}
    </div>
  );
};

const KartuPeringatan = ({ p }) => {
  const [buka, setBuka] = useState(p.tingkat === "kritis");
  const jumlahBaris = Array.isArray(p.data) ? p.data.length : 0;

  return (
    <div className={`mis-alert ${p.tingkat}`}>
      <div className="row between gap-12 wrap">
        <span className={`mis-tingkat ${p.tingkat}`}>{LABEL_TINGKAT[p.tingkat]}</span>
        <button type="button" className="link-btn small" onClick={() => setBuka(!buka)}>
          {buka ? "Sembunyikan rincian" : `Lihat rincian${jumlahBaris ? ` (${jumlahBaris})` : ""}`}
        </button>
      </div>
      <h3 className="mt-8">{p.judul}</h3>
      <p className="small muted mt-8">{p.pesan}</p>
      <p className="mis-saran small mt-8">
        <strong>Saran:</strong> {p.saran}
      </p>
      {buka && <Rincian data={p.data} />}
    </div>
  );
};

const Peringatan = ({ params }) => {
  const status = useMis(misApi.peringatan, params);
  const [saring, setSaring] = useState("semua");

  return (
    <Muat status={status} pesan="Memeriksa hal yang menyimpang...">
      {(data) => {
        const r = data.ringkasan;
        const daftar = data.peringatan.filter((p) => saring === "semua" || p.tingkat === saring);

        return (
          <>
            <PeriodeInfo periode={data.periode} />

            <div className={`mis-banner ${r.kritis > 0 ? "kritis" : r.perhatian > 0 ? "perhatian" : "aman"}`}>
              <div>
                <div className="tiny bold" style={{ textTransform: "uppercase", letterSpacing: 0.6 }}>
                  Status umum
                </div>
                <div className="mis-banner-judul">{r.status_umum}</div>
                <p className="small mt-8">
                  Laporan pengecualian hanya memuat hal yang menyimpang dari normal, diurutkan dari yang
                  paling mendesak.
                </p>
              </div>
              <div className="row gap-8 wrap">
                {[
                  ["semua", `Semua (${r.total})`],
                  ["kritis", `Kritis (${r.kritis})`],
                  ["perhatian", `Perhatian (${r.perhatian})`],
                  ["info", `Info (${r.info})`],
                ].map(([k, label]) => (
                  <button
                    key={k}
                    type="button"
                    className={saring === k ? "btn btn-sm btn-dark" : "btn btn-sm btn-outline"}
                    onClick={() => setSaring(k)}
                  >
                    {label}
                  </button>
                ))}
              </div>
            </div>

            {daftar.length === 0 ? (
              <EmptyState
                emoji="✅"
                judul="Tidak ada peringatan"
                pesan="Tidak ada yang menyimpang pada kelompok ini."
              />
            ) : (
              <div className="stack gap-16">
                {daftar.map((p) => (
                  <KartuPeringatan key={p.kode} p={p} />
                ))}
              </div>
            )}
          </>
        );
      }}
    </Muat>
  );
};

export default Peringatan;
