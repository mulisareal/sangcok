import React from "react";
import { Link } from "react-router-dom";
import { eisApi } from "../../api/client";
import { rupiahSingkat } from "../../utils/format";
import { CincinSkor, Delta, Lampu, Muat, PeringatanDataBasi, Sparkline } from "./komponen";
import { angka, formatEis, persen, useEis, useTautanPeran } from "./eisUtil";

/**
 * Kokpit: satu layar yang bisa dibaca pimpinan dalam satu menit.
 *
 *   1. skor kesehatan + ringkasan dalam kalimat
 *   2. empat KPI utama dengan proyeksi akhir bulan dan tren 12 bulan
 *   3. kartu skor berimbang (keuangan, pelanggan, proses, tim)
 *      + posisi di pasar dari DATA EKSTERNAL (pembeda dari MIS)
 *   4. status tiap lapisan sistem + sorotan dari sistem pakar
 */

const LABEL_KEYAKINAN_PROYEKSI = {
  rendah: "masih goyah, baru beberapa hari",
  sedang: "cukup bisa dipegang",
  tinggi: "sudah stabil",
};

const KartuKpi = ({ kpi, label }) => {
  const format = kpi.satuan === "rupiah" ? rupiahSingkat : angka;

  return (
    <div className={`card eis-kpi eis-kpi-${kpi.lampu}`}>
      <div className="row between gap-8">
        <span className="stat-label">
          {kpi.ikon} {kpi.label}
        </span>
        <Lampu lampu={kpi.lampu} kecil />
      </div>

      <div className="eis-kpi-nilai">{formatEis(kpi.nilai, kpi.satuan)}</div>

      <div className="eis-banding">
        <span className="muted">vs bulan lalu</span>
        <Delta delta={kpi.mom} satuan={kpi.satuan} />
        <span className="muted">vs tahun lalu</span>
        {kpi.yoy ? <Delta delta={kpi.yoy} satuan={kpi.satuan} /> : <span className="tiny muted">belum ada data</span>}
      </div>

      {kpi.proyeksi && (
        <div className="eis-proyeksi">
          <div className="row between tiny">
            <span className="muted">Proyeksi akhir bulan</span>
            <strong>{format(kpi.proyeksi.nilai)}</strong>
          </div>
          {kpi.capaian_proyeksi !== null && (
            <>
              <div className={`progress eis-progress-${kpi.lampu}`}>
                <span style={{ width: `${Math.min(kpi.capaian_proyeksi, 100)}%` }} />
              </div>
              <div className="tiny muted">
                {persen(kpi.capaian_proyeksi)} dari target {format(kpi.target)}
              </div>
            </>
          )}
        </div>
      )}

      <div className="eis-spark-wrap">
        <Sparkline data={kpi.spark} label={label} format={format} />
        <div className="row between tiny muted">
          <span>{label[0]}</span>
          <span>{label[label.length - 1]}</span>
        </div>
      </div>
    </div>
  );
};

const KartuPerspektif = ({ p, tautan }) => (
  <div className={`card eis-perspektif${p.eksternal ? " eis-perspektif-luar" : ""}`}>
    <div className="card-head">
      <div>
        <h3>
          {p.ikon} {p.label}
          {p.eksternal && <span className="eis-tanda-luar">Data luar toko · tidak ada di MIS</span>}
        </h3>
        <p className="small muted">{p.pertanyaan}</p>
      </div>
      <div className={`eis-skor-mini eis-isi-teks-${p.status.kode}`}>
        <strong>{p.skor ?? "–"}</strong>
        <span className="tiny">{p.status.label}</span>
      </div>
    </div>

    <ul className="eis-indikator-list">
      {p.indikator.map((i) => {
        const ke = tautan(i.tautan);
        return (
          <li key={i.kode} className="eis-indikator">
            <Lampu lampu={i.lampu} label={false} />
            <div className="eis-indikator-isi">
              <div className="row between gap-8">
                <span className="bold small">{i.label}</span>
                <span className="eis-indikator-nilai">{formatEis(i.nilai, i.satuan)}</span>
              </div>
              <div className="tiny muted">{i.keterangan}</div>
              <div className="row between gap-8 tiny">
                <span className="muted">
                  Sasaran: {i.sasaran} · <span className="eis-sumber">{i.lapisan}</span>
                </span>
                {ke && (
                  <Link to={ke} className="link-btn tiny">
                    Telusuri →
                  </Link>
                )}
              </div>
            </div>
          </li>
        );
      })}
    </ul>
  </div>
);

const Kokpit = ({ pindahTab }) => {
  const status = useEis(eisApi.kokpit);
  const tautan = useTautanPeran();

  return (
    <Muat status={status} pesan="Merangkum seluruh lapisan sistem...">
      {(data) => {
        const P = data.periode;
        const proyeksiOmzet = data.kpi[0]?.proyeksi;

        return (
          <>
            <PeringatanDataBasi kesegaran={data.kesegaran} />

            {/* ------------------------------------------- pokok */}
            <div className={`card eis-hero eis-hero-${data.kesehatan.kode}`}>
              <CincinSkor skor={data.kesehatan.skor} kode={data.kesehatan.kode} />
              <div className="eis-hero-isi">
                <div className="tiny muted eis-eyebrow">
                  {P.label} · hari ke-{P.hari_berjalan} dari {P.hari_bulan}
                </div>
                <h2 className="eis-hero-judul">
                  Kondisi bisnis: {data.kesehatan.label}
                </h2>
                <ul className="eis-kalimat">
                  {data.ringkasan_eksekutif.map((k) => (
                    <li key={k}>{k}</li>
                  ))}
                </ul>
                {proyeksiOmzet && (
                  <p className="tiny muted mt-8">
                    Proyeksi memakai laju harian {P.hari_berjalan} hari pertama, keyakinannya{" "}
                    {LABEL_KEYAKINAN_PROYEKSI[proyeksiOmzet.keyakinan]}.
                    {!data.target && (
                      <>
                        {" "}
                        Target bulan ini belum ada,{" "}
                        <Link to={tautan("/manager/mis?tab=target") ?? "#"} className="link-btn tiny">
                          tetapkan di Pusat MIS
                        </Link>
                        .
                      </>
                    )}
                  </p>
                )}
              </div>
            </div>

            {/* ------------------------------------------- KPI */}
            <div className="grid grid-4">
              {data.kpi.map((k) => (
                <KartuKpi key={k.kode} kpi={k} label={data.spark_label} />
              ))}
            </div>
            <p className="tiny muted" style={{ marginTop: -8 }}>
              Semua pembanding dipotong pada tanggal yang sama: 1–{P.hari_berjalan} bulan lalu dan
              1–{P.hari_berjalan} {P.label.split(" ")[0]} tahun lalu.{" "}
              <button type="button" className="link-btn tiny" onClick={() => pindahTab("tren")}>
                Lihat tren bulanan →
              </button>
            </p>

            {/* ------------------------------------ kartu skor */}
            <div>
              <h3 className="mb-8">Kartu skor berimbang</h3>
              <p className="small muted mb-16">
                Empat sudut pandang dari dalam toko, ditambah satu dari luar (posisi di pasar), supaya
                keputusan tidak hanya mengejar omzet. Hijau dapat nilai penuh, kuning setengah, merah
                nol; indikator yang belum ada datanya tidak ikut dihitung.
              </p>
              <div className="grid grid-2">
                {data.perspektif.map((p) => (
                  <KartuPerspektif key={p.kode} p={p} tautan={tautan} />
                ))}
              </div>
            </div>

            {/* ------------------------- lapisan + sistem pakar */}
            <div className="grid grid-main">
              <div className="card">
                <div className="card-head">
                  <div>
                    <h3>Kesehatan tiap lapisan sistem</h3>
                    <p className="small muted">
                      EIS duduk di atas semua lapisan. Klik untuk turun ke lapisannya.
                    </p>
                  </div>
                </div>
                <div className="eis-lapisan-grid">
                  {data.lapisan.map((l) => {
                    const ke = tautan(l.tautan);
                    const isi = (
                      <>
                        <div className="row between gap-8">
                          <span className="bold small">
                            {l.ikon} {l.kode}
                          </span>
                          <Lampu lampu={l.lampu} kecil />
                        </div>
                        <div className="tiny muted">{l.label}</div>
                        <div className="small mt-8">{l.ringkas}</div>
                      </>
                    );
                    return ke ? (
                      <Link key={l.kode} to={ke} className={`eis-lapisan eis-garis-${l.lampu}`}>
                        {isi}
                      </Link>
                    ) : (
                      <div key={l.kode} className={`eis-lapisan eis-garis-${l.lampu}`}>
                        {isi}
                      </div>
                    );
                  })}
                </div>
              </div>

              <div className="card">
                <div className="card-head">
                  <div>
                    <h3>🧠 Kata sistem pakar</h3>
                    <p className="small muted">Kesimpulan teratas dari 30 hari terakhir.</p>
                  </div>
                  {tautan("/manager/pakar") && (
                    <Link to={tautan("/manager/pakar")} className="link-btn">
                      Buka
                    </Link>
                  )}
                </div>

                {data.sorotan.galat && (
                  <p className="small muted">Sistem pakar gagal dijalankan: {data.sorotan.galat}</p>
                )}
                {!data.sorotan.siap && !data.sorotan.galat && (
                  <p className="small muted">
                    Basis pengetahuan masih kosong. Isi lewat <code>api/seed_es.php</code>.
                  </p>
                )}
                {data.sorotan.siap && data.sorotan.daftar.length === 0 && (
                  <p className="small muted">Tidak ada masalah yang terdeteksi. 👍</p>
                )}

                <div className="stack gap-12">
                  {data.sorotan.daftar.map((s) => (
                    <div key={s.kode} className={`mis-alert-mini ${s.tingkat}`}>
                      <div className="row between gap-8">
                        <span className="bold small">{s.nama}</span>
                        <span className={`mis-tingkat ${s.tingkat}`}>{s.tingkat}</span>
                      </div>
                      <div className="tiny muted mt-8">
                        {s.keyakinan.label} ({s.keyakinan.persen}%) dari {s.jumlah_bukti} bukti
                      </div>
                      {s.langkah_pertama && <div className="tiny mt-8">→ {s.langkah_pertama}</div>}
                    </div>
                  ))}
                </div>
              </div>
            </div>
          </>
        );
      }}
    </Muat>
  );
};

export default Kokpit;
