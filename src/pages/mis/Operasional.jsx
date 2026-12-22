import React from "react";
import { misApi } from "../../api/client";
import { BarRow, StatCard } from "../../components/ui";
import { LABEL_STATUS, rupiah } from "../../utils/format";
import { Kosong, Muat, PeriodeInfo } from "./komponen";
import { angka, durasiJam, durasiMenit, persen, useMis } from "./misUtil";

/** "dikonfirmasi → diproses" jadi "Dikonfirmasi → Sedang Dikemas" */
const labelPerpindahan = (teks) =>
  teks
    .split(" → ")
    .map((s) => LABEL_STATUS[s] ?? s)
    .join(" → ");

const Operasional = ({ params }) => {
  const status = useMis(misApi.operasional, params);

  return (
    <Muat status={status}>
      {(data) => {
        const s = data.siklus_pesanan;
        const berjalan = data.corong.filter((c) => !["selesai", "dibatalkan"].includes(c.status));
        const maksCorong = Math.max(...data.corong.map((c) => c.jumlah), 1);
        const tahapTerlama = data.lama_tahap[0];

        return (
          <>
            <PeriodeInfo periode={data.periode} banding={false} />

            <div className="grid grid-4">
              <StatCard
                icon="⏱️"
                label="Rata-rata pesanan selesai"
                value={durasiJam(s.rata_jam)}
                foot={`Dari ${s.jumlah_dinilai} pesanan selesai`}
              />
              <StatCard icon="⚡" tone="green" label="Tercepat" value={durasiJam(s.tercepat_jam)} />
              <StatCard icon="🐢" tone="red" label="Terlama" value={durasiJam(s.terlama_jam)} />
              <StatCard
                icon="📥"
                tone="amber"
                label="Pesanan masih berjalan"
                value={angka(berjalan.reduce((t, c) => t + c.jumlah, 0))}
                foot={rupiah(berjalan.reduce((t, c) => t + c.nilai, 0))}
              />
            </div>

            <div className="grid grid-2">
              <div className="card">
                <div className="card-head">
                  <div>
                    <h3>Corong status pesanan</h3>
                    <p className="small muted">Posisi seluruh pesanan saat ini, semua waktu.</p>
                  </div>
                </div>
                <div className="stack gap-4">
                  {data.corong.map((c) => (
                    <BarRow
                      key={c.status}
                      label={c.status_label}
                      nilai={c.jumlah}
                      maks={maksCorong}
                      keterangan={`${angka(c.jumlah)} · ${rupiah(c.nilai)}`}
                    />
                  ))}
                </div>
              </div>

              <div className="card">
                <div className="card-head">
                  <div>
                    <h3>Lama tiap tahap</h3>
                    <p className="small muted">
                      {tahapTerlama
                        ? `Paling lama menggantung: ${labelPerpindahan(tahapTerlama.perpindahan)}.`
                        : "Dihitung dari riwayat perubahan status pesanan."}
                    </p>
                  </div>
                </div>
                {data.lama_tahap.length === 0 ? (
                  <Kosong>Belum ada riwayat perubahan status pada periode ini.</Kosong>
                ) : (
                  <div className="table-wrap">
                    <table style={{ minWidth: 460 }}>
                      <thead>
                        <tr>
                          <th>Perpindahan</th>
                          <th className="right">Rata-rata</th>
                          <th className="right">Median</th>
                          <th className="right">Terlama</th>
                        </tr>
                      </thead>
                      <tbody>
                        {data.lama_tahap.map((t) => (
                          <tr key={t.perpindahan}>
                            <td>
                              <div className="small strong">{labelPerpindahan(t.perpindahan)}</div>
                              <div className="tiny muted">{t.jumlah} kejadian</div>
                            </td>
                            <td className="right">{durasiMenit(t.rata_menit)}</td>
                            <td className="right muted">{durasiMenit(t.median_menit)}</td>
                            <td className="right muted">{durasiMenit(t.paling_lama_menit)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
              </div>
            </div>

            <div className="card">
              <div className="card-head">
                <div>
                  <h3>Kinerja tim</h3>
                  <p className="small muted">Pesanan yang ditangani tiap orang pada periode ini.</p>
                </div>
              </div>
              <div className="table-wrap">
                <table style={{ minWidth: 720 }}>
                  <thead>
                    <tr>
                      <th>Nama</th>
                      <th>Peran</th>
                      <th className="right">Ditangani</th>
                      <th className="right">Selesai</th>
                      <th>Rasio selesai</th>
                      <th className="right">Nilai pesanan</th>
                      <th className="right">Rata-rata selesai</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.kinerja_tim.map((k) => (
                      <tr key={k.id}>
                        <td className="strong">{k.nama}</td>
                        <td className="muted">{k.peran_label}</td>
                        <td className="right">{k.ditangani}</td>
                        <td className="right">{k.selesai}</td>
                        <td style={{ minWidth: 140 }}>
                          <div className="row gap-8">
                            <div className="progress" style={{ flex: 1 }}>
                              <span style={{ width: `${k.rasio_selesai_persen}%` }} />
                            </div>
                            <span className="tiny">{persen(k.rasio_selesai_persen)}</span>
                          </div>
                        </td>
                        <td className="right">{rupiah(k.nilai)}</td>
                        <td className="right">{durasiJam(k.rata_jam)}</td>
                      </tr>
                    ))}
                    {data.kinerja_tim.length === 0 && (
                      <tr>
                        <td colSpan={7} className="center muted">
                          Belum ada akun tim.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              </div>
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Operasional;
