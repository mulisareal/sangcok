import React, { useState } from "react";
import { eisApi } from "../../api/client";
import { rupiah, rupiahSingkat } from "../../utils/format";
import { Delta, Muat, PeringatanDataBasi } from "./komponen";
import { angka, persen, useEis } from "./eisUtil";

/**
 * Tren jangka panjang per bulan.
 *
 * Satu sumbu saja (rupiah): batang = omzet, garis = laba kotor, tanda abu
 * = omzet bulan yang sama tahun lalu. Klik satu bulan untuk menelusuri
 * isinya di tab Telusur.
 */

const PILIHAN_BULAN = [6, 12, 24];

const batasAtas = (nilai) => {
  if (nilai <= 0) return 1;
  const pangkat = 10 ** Math.floor(Math.log10(nilai));
  for (const kali of [1, 2, 2.5, 5, 10]) {
    if (kali * pangkat >= nilai) return kali * pangkat;
  }
  return 10 * pangkat;
};

const GrafikBulanan = ({ deret, onPilih }) => {
  const [sorot, setSorot] = useState(null);

  const lebar = 820;
  const tinggi = 280;
  const pad = { kiri: 60, kanan: 12, atas: 14, bawah: 30 };
  const w = lebar - pad.kiri - pad.kanan;
  const h = tinggi - pad.atas - pad.bawah;

  const maks = batasAtas(Math.max(...deret.map((b) => Math.max(b.omzet, b.omzet_tahun_lalu, b.laba_kotor)), 1));
  const kolom = w / deret.length;
  const tengah = (i) => pad.kiri + kolom * i + kolom / 2;
  const y = (v) => pad.atas + h - (v / maks) * h;
  const lebarBatang = Math.min(kolom * 0.56, 34);

  const garisLaba = deret
    .map((b, i) => `${i ? "L" : "M"}${tengah(i).toFixed(1)},${y(b.laba_kotor).toFixed(1)}`)
    .join("");

  const aktif = deret[sorot ?? deret.length - 1];
  const adaTahunLalu = deret.some((b) => b.omzet_tahun_lalu > 0);
  const lompat = Math.ceil(deret.length / 12);

  return (
    <div className="mis-chart">
      <div className="eis-legenda">
        <span>
          <i className="eis-swatch omzet" /> Omzet
        </span>
        <span>
          <i className="eis-swatch laba" /> Laba kotor
        </span>
        {adaTahunLalu && (
          <span>
            <i className="eis-swatch lalu" /> Omzet tahun lalu
          </span>
        )}
      </div>

      <div className="mis-readout">
        <strong>
          {aktif.label}
          {aktif.berjalan && " (berjalan)"}
        </strong>
        <span>Omzet {rupiah(aktif.omzet)}</span>
        <span>Laba {rupiah(aktif.laba_kotor)}</span>
        <span>{angka(aktif.jumlah_order)} pesanan</span>
        {aktif.omzet_tahun_lalu > 0 && <span>Tahun lalu {rupiah(aktif.omzet_tahun_lalu)}</span>}
      </div>

      <svg
        viewBox={`0 0 ${lebar} ${tinggi}`}
        width="100%"
        role="img"
        aria-label="Grafik omzet dan laba kotor per bulan"
        onMouseLeave={() => setSorot(null)}
      >
        {[0, 0.25, 0.5, 0.75, 1].map((f) => (
          <g key={f}>
            <line x1={pad.kiri} x2={lebar - pad.kanan} y1={y(maks * f)} y2={y(maks * f)} className="mis-grid" />
            <text x={pad.kiri - 8} y={y(maks * f) + 4} textAnchor="end" className="mis-axis">
              {f === 0 ? "0" : rupiahSingkat(maks * f).replace("Rp ", "")}
            </text>
          </g>
        ))}

        {deret.map((b, i) => {
          const tb = b.omzet > 0 ? Math.max((b.omzet / maks) * h, 2) : 0;
          const x = tengah(i) - lebarBatang / 2;
          const r = Math.min(4, tb / 2, lebarBatang / 2);
          const dasar = pad.atas + h;
          return (
            <g key={b.bulan}>
              {tb > 0 && (
                <path
                  // Ujung atas membulat 4px, kaki tetap rata di garis dasar.
                  d={`M${x},${dasar} V${dasar - tb + r} q0,-${r} ${r},-${r} H${x + lebarBatang - r} q${r},0 ${r},${r} V${dasar} Z`}
                  className={`eis-batang${b.berjalan ? " berjalan" : ""}${sorot === i ? " aktif" : ""}`}
                />
              )}
              {b.omzet_tahun_lalu > 0 && (
                <line
                  x1={x - 3}
                  x2={x + lebarBatang + 3}
                  y1={y(b.omzet_tahun_lalu)}
                  y2={y(b.omzet_tahun_lalu)}
                  className="eis-tanda-lalu"
                />
              )}
              {i % lompat === 0 && (
                <text x={tengah(i)} y={tinggi - 10} textAnchor="middle" className="mis-axis">
                  {b.label}
                </text>
              )}
            </g>
          );
        })}

        <path d={garisLaba} className="eis-garis-laba" fill="none" pointerEvents="none" />
        {deret.map((b, i) => (
          <circle
            key={b.bulan}
            cx={tengah(i)}
            cy={y(b.laba_kotor)}
            r={sorot === i ? 5 : 3.5}
            className="eis-titik-laba"
            pointerEvents="none"
          />
        ))}

        {sorot !== null && (
          <line
            x1={tengah(sorot)}
            x2={tengah(sorot)}
            y1={pad.atas}
            y2={pad.atas + h}
            className="eis-crosshair"
            pointerEvents="none"
          />
        )}

        {/* Area sorot dan klik selebar kolom. */}
        {deret.map((b, i) => (
          <rect
            key={b.bulan}
            x={pad.kiri + kolom * i}
            y={pad.atas}
            width={kolom}
            height={h}
            fill="transparent"
            style={{ cursor: "pointer" }}
            onMouseEnter={() => setSorot(i)}
            onClick={() => onPilih(b.bulan)}
          >
            <title>{`${b.label}: klik untuk menelusuri`}</title>
          </rect>
        ))}
      </svg>
    </div>
  );
};

const LABEL_YTD = {
  omzet: { label: "Omzet", rupiah: true },
  laba_kotor: { label: "Laba kotor", rupiah: true },
  jumlah_order: { label: "Pesanan" },
  pelanggan: { label: "Pelanggan unik" },
};

const LABEL_ARAH = {
  naik: { ikon: "↗", teks: "Naik" },
  turun: { ikon: "↘", teks: "Turun" },
  stabil: { ikon: "→", teks: "Stabil" },
};

const Tren = ({ jumlahBulan, ubahJumlahBulan, telusuri }) => {
  const status = useEis(eisApi.tren, { bulan: jumlahBulan });

  return (
    <>
      <div className="row between gap-12 wrap">
        <p className="small muted">
          Pimpinan menilai arah beberapa bulan, bukan satu minggu. Klik batang untuk menelusuri bulan itu.
        </p>
        <div className="mis-periode" role="group" aria-label="Panjang tren">
          {PILIHAN_BULAN.map((n) => (
            <button
              key={n}
              type="button"
              className={jumlahBulan === n ? "aktif" : ""}
              onClick={() => ubahJumlahBulan(n)}
            >
              {n} bulan
            </button>
          ))}
        </div>
      </div>

      <Muat status={status} pesan="Menyusun tren bulanan...">
        {(data) => {
          const a = data.analisis;
          return (
            <>
              <PeringatanDataBasi kesegaran={data.kesegaran} />

              {/* ---------------------------------- tahun berjalan */}
              <div>
                <h3 className="mb-8">Tahun {data.ytd.tahun} sampai hari ini</h3>
                <div className="grid grid-4">
                  {Object.entries(LABEL_YTD).map(([kunci, def]) => {
                    const u = data.ytd.ukuran[kunci];
                    const tampil = def.rupiah ? rupiahSingkat : angka;
                    return (
                      <div key={kunci} className="card eis-ytd">
                        <div className="stat-label">{def.label}</div>
                        <div className="eis-kpi-nilai">{tampil(u.nilai)}</div>
                        <div className="row gap-8 wrap tiny">
                          <span className="muted">vs periode sama tahun lalu</span>
                          {u.delta ? <Delta delta={u.delta} /> : <span className="muted">belum ada data</span>}
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>

              {/* ------------------------------------- analisis */}
              <div className="eis-analisis">
                <div>
                  <div className="tiny muted">Arah tren omzet</div>
                  {a.arah ? (
                    <>
                      <div className={`eis-analisis-nilai eis-arah-${a.arah.kode}`}>
                        {LABEL_ARAH[a.arah.kode].ikon} {LABEL_ARAH[a.arah.kode].teks}
                      </div>
                      <div className="tiny muted">
                        {a.arah.persen_per_bulan > 0 ? "+" : ""}
                        {persen(a.arah.persen_per_bulan)} per bulan dari {a.arah.dasar_bulan} bulan lengkap
                        {a.arah.dipotong_sampai && `, dihitung sampai ${a.arah.dipotong_sampai} karena data sesudahnya belum masuk`}
                      </div>
                    </>
                  ) : (
                    <div className="tiny muted mt-8">Butuh minimal 3 bulan lengkap.</div>
                  )}
                </div>
                <div>
                  <div className="tiny muted">Bulan terbaik</div>
                  <div className="eis-analisis-nilai">{a.bulan_terbaik?.label ?? "–"}</div>
                  {a.bulan_terbaik && <div className="tiny muted">{rupiah(a.bulan_terbaik.omzet)}</div>}
                </div>
                <div>
                  <div className="tiny muted">Rata-rata per bulan</div>
                  <div className="eis-analisis-nilai">{rupiahSingkat(a.rata_rata_bulanan)}</div>
                  <div className="tiny muted">dari {a.bulan_berisi} bulan yang ada penjualan</div>
                </div>
                <div>
                  <div className="tiny muted">Proyeksi bulan ini</div>
                  <div className="eis-analisis-nilai">{rupiahSingkat(a.proyeksi_bulan_ini.nilai)}</div>
                  <div className="tiny muted">
                    laju {rupiahSingkat(a.proyeksi_bulan_ini.laju_harian)}/hari · keyakinan{" "}
                    {a.proyeksi_bulan_ini.keyakinan}
                  </div>
                </div>
              </div>

              {/* ---------------------------------------- grafik */}
              <div className="card">
                <div className="card-head">
                  <div>
                    <h3>Omzet dan laba per bulan</h3>
                    <p className="small muted">{data.jumlah_bulan} bulan terakhir, bulan berjalan tampil lebih pucat.</p>
                  </div>
                </div>
                <GrafikBulanan deret={data.deret} onPilih={telusuri} />
              </div>

              {/* ------------------------------------- tabel */}
              <div className="card">
                <div className="card-head">
                  <h3>Rincian per bulan</h3>
                </div>
                <div className="table-wrap">
                  <table className="eis-tabel" style={{ minWidth: 860 }}>
                    <thead>
                      <tr>
                        <th>Bulan</th>
                        <th className="right">Omzet</th>
                        <th className="right">vs bln lalu</th>
                        <th className="right">vs thn lalu</th>
                        <th className="right">Laba kotor</th>
                        <th className="right">Margin</th>
                        <th className="right">Pesanan</th>
                        <th className="right">Pelanggan</th>
                        <th className="right">Baru</th>
                        <th />
                      </tr>
                    </thead>
                    <tbody>
                      {[...data.deret].reverse().map((b) => (
                        <tr key={b.bulan}>
                          <td className="strong">
                            {b.label}
                            {b.berjalan && <span className="badge badge-abu" style={{ marginLeft: 6 }}>berjalan</span>}
                          </td>
                          <td className="right">{rupiah(b.omzet)}</td>
                          <td className="right">{b.mom ? <Delta delta={b.mom} /> : "–"}</td>
                          <td className="right">{b.yoy ? <Delta delta={b.yoy} /> : "–"}</td>
                          <td className="right">{rupiah(b.laba_kotor)}</td>
                          <td className="right">{persen(b.margin_persen)}</td>
                          <td className="right">{angka(b.jumlah_order)}</td>
                          <td className="right">{angka(b.pelanggan)}</td>
                          <td className="right">{angka(b.pelanggan_baru)}</td>
                          <td className="right">
                            <button type="button" className="link-btn tiny" onClick={() => telusuri(b.bulan)}>
                              Telusuri
                            </button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <p className="tiny muted mt-8">
                  Perbandingan bulan berjalan pada tabel ini memakai angka sebulan penuh bulan lalu. Untuk
                  pembanding yang adil (tanggal yang sama), lihat tab Kokpit.
                </p>
              </div>
            </>
          );
        }}
      </Muat>
    </>
  );
};

export default Tren;
