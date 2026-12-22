import React from "react";
import { esApi } from "../../api/client";
import { Kosong, Muat } from "./komponen";
import { persenCf, useEs, waktuPendek } from "./esUtil";

/**
 * Riwayat konsultasi. Admin melihat milik semua orang, selain itu hanya
 * milik sendiri; penyaringannya di server.
 */

const ringkasHasil = (k) => {
  if (!k.hasil) return k.selesai ? "Tidak ada kesimpulan" : "Belum selesai";
  if (Array.isArray(k.hasil)) {
    return k.hasil.length
      ? k.hasil.map((h) => `${h.kode} (${persenCf(h.cf)})`).join(", ")
      : "Tidak ada kesimpulan";
  }
  return `${k.hasil.kode} (${persenCf(k.hasil.cf)})`;
};

const Riwayat = () => {
  const status = useEs(esApi.riwayat);

  return (
    <Muat status={status} pesan="Memuat riwayat konsultasi...">
      {(data) => (
        <div className="card">
          <div className="row between gap-12 wrap mb-16">
            <h3>Riwayat konsultasi</h3>
            <button type="button" className="btn btn-sm btn-outline" onClick={status.muatUlang}>
              ↻ Muat ulang
            </button>
          </div>

          {data.data.length ? (
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Waktu</th>
                    <th>Jenis</th>
                    <th>Dugaan</th>
                    <th>Hasil</th>
                    <th className="right">CF tertinggi</th>
                    <th>Oleh</th>
                  </tr>
                </thead>
                <tbody>
                  {data.data.map((k) => (
                    <tr key={k.id}>
                      <td className="muted">{k.id}</td>
                      <td>{waktuPendek(k.waktu)}</td>
                      <td>
                        <span className={`badge ${k.jenis === "otomatis" ? "badge-internal" : "badge-abu"}`}>
                          {k.jenis === "otomatis" ? "Runut maju" : "Runut balik"}
                        </span>
                      </td>
                      <td>{k.nama_tujuan ?? <span className="muted">Semua</span>}</td>
                      <td className="small">{ringkasHasil(k)}</td>
                      <td className="right bold">
                        {k.cf_tertinggi === null ? "-" : persenCf(k.cf_tertinggi)}
                      </td>
                      <td>{k.oleh ?? "-"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : (
            <Kosong>Belum ada konsultasi.</Kosong>
          )}
        </div>
      )}
    </Muat>
  );
};

export default Riwayat;
