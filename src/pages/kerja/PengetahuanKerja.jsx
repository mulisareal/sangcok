import React, { useCallback, useEffect, useMemo, useState } from "react";
import { knowledgeApi } from "../../api/client";
import IsiArtikel from "../../components/IsiArtikel";
import { EmptyState, Loading, Modal, StatCard } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import { tanggal, tanggalJam } from "../../utils/format";
import { PERAN } from "../../utils/peran";
import {
  DAFTAR_KATEGORI,
  ikonKategori,
  labelKategori,
  labelStatus,
  lamaBaca,
  warnaStatus,
} from "../../utils/pengetahuan";

/**
 * Panel pengetahuan untuk staff, manager, dan admin.
 *
 * Satu halaman dipakai bertiga karena pekerjaannya memang sama: menulis
 * dan menyunting panduan. Yang berbeda cuma satu hal, dan itu dikunci di
 * server juga: hanya admin yang melihat antrean keputusan dan bisa
 * menentukan sebuah artikel tayang untuk customer atau tidak.
 */

const FORM_KOSONG = {
  title: "",
  summary: "",
  body: "",
  category: "panduan_belanja",
};

const CONTOH_ISI = `Tulis pembuka singkat di sini.

## Subjudul pakai dua pagar

Paragraf biasa cukup ditulis apa adanya.

- Baris diawali tanda minus jadi daftar bertitik
- Pakai **dua bintang** untuk menebalkan kata penting

1. Baris diawali angka dan titik jadi daftar bernomor
2. Cocok untuk langkah yang harus berurutan`;

const PengetahuanKerja = () => {
  const { user, toast } = useApp();

  const [isi, setIsi] = useState({ data: [], ringkasan: {}, saya: {} });
  const [memuat, setMemuat] = useState(true);
  const [saring, setSaring] = useState("all");
  const [kategori, setKategori] = useState("all");

  const [editor, setEditor] = useState(null); // { mode, id, ...form }
  const [pratinjau, setPratinjau] = useState(false);
  const [simpan, setSimpan] = useState(false);
  const [lihat, setLihat] = useState(null); // detail artikel + riwayat
  const [tolak, setTolak] = useState(null); // artikel yang akan dikembalikan
  const [alasan, setAlasan] = useState("");

  const sayaAdmin = user?.role === PERAN.ADMIN;

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      setIsi(await knowledgeApi.list({ status: saring, kategori }));
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [saring, kategori, toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  const artikel = isi.data ?? [];
  const r = isi.ringkasan ?? {};

  // Antrean hanya berisi artikel yang menunggu keputusan, dan hanya admin
  // yang melihatnya. Peran lain tidak punya tombol untuk memutuskan.
  const antrean = useMemo(
    () => (sayaAdmin ? (isi.data ?? []).filter((a) => a.status === "diajukan") : []),
    [isi.data, sayaAdmin],
  );

  const SARINGAN = [
    { value: "all", label: "Semua" },
    { value: "milik_saya", label: "Tulisan saya" },
    { value: "diajukan", label: `Menunggu admin${r.diajukan ? ` (${r.diajukan})` : ""}` },
    { value: "terbit", label: "Tayang" },
    { value: "internal", label: "Internal" },
    { value: "draft", label: "Draf" },
    { value: "ditolak", label: "Dikembalikan" },
  ];

  /* ------------------------------------------------------- aksi */

  const jalankan = async (fn, sesudah) => {
    try {
      const res = await fn();
      toast(res.message, "success");
      await muat();
      sesudah?.();
      return true;
    } catch (err) {
      toast(err.message, "error");
      return false;
    }
  };

  const kirimEditor = async (e) => {
    e.preventDefault();
    setSimpan(true);
    const payload = {
      title: editor.title,
      summary: editor.summary,
      body: editor.body,
      category: editor.category,
    };
    const berhasil = await jalankan(() =>
      editor.mode === "baru"
        ? knowledgeApi.create(payload)
        : knowledgeApi.update({ id: editor.id, ...payload }),
    );
    setSimpan(false);
    if (berhasil) {
      setEditor(null);
      setPratinjau(false);
    }
  };

  const bukaSunting = async (a) => {
    try {
      const res = await knowledgeApi.detail(a.id);
      const d = res.artikel;
      setEditor({
        mode: "sunting",
        id: d.id,
        title: d.title,
        summary: d.summary,
        body: d.body,
        category: d.category,
        status: d.status,
      });
      setPratinjau(false);
    } catch (err) {
      toast(err.message, "error");
    }
  };

  const bukaDetail = async (a) => {
    try {
      setLihat(await knowledgeApi.detail(a.id));
    } catch (err) {
      toast(err.message, "error");
    }
  };

  const putuskan = (a, keputusan) =>
    jalankan(() => knowledgeApi.putuskan(a.id, keputusan), () => setLihat(null));

  const kirimPenolakan = async (e) => {
    e.preventDefault();
    setSimpan(true);
    const berhasil = await jalankan(() => knowledgeApi.putuskan(tolak.id, "ditolak", alasan));
    setSimpan(false);
    if (berhasil) {
      setTolak(null);
      setAlasan("");
      setLihat(null);
    }
  };

  const hapus = (a) => {
    if (!window.confirm(`Hapus artikel "${a.title}"? Tindakan ini tidak bisa dibatalkan.`)) {
      return;
    }
    jalankan(() => knowledgeApi.hapus(a.id), () => setLihat(null));
  };

  /* ----------------------------------------------------- tampilan */

  return (
    <>
      <DashboardHeader
        judul="Pusat pengetahuan"
        deskripsi={
          sayaAdmin
            ? "Tulis panduan, lalu putuskan mana yang layak dibaca customer. Artikel yang kamu tayangkan langsung muncul di halaman Panduan."
            : "Tulis dan sunting panduan di sini. Setelah diajukan, admin yang memutuskan apakah panduan itu ditayangkan untuk customer."
        }
        aksi={
          <button
            type="button"
            className="btn btn-sm"
            onClick={() => {
              setEditor({ mode: "baru", ...FORM_KOSONG });
              setPratinjau(false);
            }}
          >
            + Tulis artikel
          </button>
        }
      />

      <div className="dash-body">
        {/* ------------------------------------------------ angka ringkas */}
        <div className="grid grid-4">
          <StatCard
            icon="🌐"
            tone="green"
            label="Tayang untuk customer"
            value={r.terbit ?? 0}
            foot={`${r.total_dibaca ?? 0}x dibaca seluruhnya`}
          />
          <StatCard
            icon="⏳"
            tone="amber"
            label="Menunggu keputusan admin"
            value={r.diajukan ?? 0}
            foot={sayaAdmin ? "Perlu kamu putuskan" : "Sedang dinilai admin"}
          />
          <StatCard
            icon="🔒"
            tone="blue"
            label="Khusus tim kantor"
            value={r.internal ?? 0}
            foot="Tidak terlihat customer"
          />
          <StatCard
            icon="📝"
            label="Tulisan saya"
            value={r.milik_saya ?? 0}
            foot={`${r.draft ?? 0} draf · ${r.ditolak ?? 0} dikembalikan`}
          />
        </div>

        {/* ------------------------------- antrean keputusan, admin saja */}
        {sayaAdmin && (
          <div className="card">
            <div className="row between gap-12 wrap">
              <div>
                <h2 style={{ fontSize: 18 }}>Antrean keputusan</h2>
                <p className="small muted mt-8">
                  Kamu satu-satunya yang boleh menentukan artikel tampil ke customer
                  atau cukup jadi acuan tim kantor.
                </p>
              </div>
              <span className="badge badge-menunggu">{antrean.length} menunggu</span>
            </div>

            {antrean.length === 0 ? (
              <p className="small muted mt-16">
                Tidak ada yang menunggu. Semua artikel yang diajukan tim sudah kamu putuskan.
              </p>
            ) : (
              <div className="stack gap-12 mt-16">
                {antrean.map((a) => (
                  <div key={a.id} className="antrean-baris">
                    <div style={{ minWidth: 240, flex: 1 }}>
                      <div className="row gap-8 wrap">
                        <span>{a.icon}</span>
                        <span className="bold">{a.title}</span>
                      </div>
                      <p className="small muted mt-8" style={{ lineHeight: 1.7 }}>
                        {a.summary}
                      </p>
                      <div className="tiny muted mt-8">
                        {labelKategori(a.category)} · diajukan {a.author_name}
                        {a.author_role_label ? ` (${a.author_role_label})` : ""} ·
                        diperbarui {tanggal(a.updated_at)}
                      </div>
                    </div>

                    <div className="row gap-8 wrap">
                      <button
                        type="button"
                        className="btn btn-sm btn-outline"
                        onClick={() => bukaDetail(a)}
                      >
                        Baca dulu
                      </button>
                      <button
                        type="button"
                        className="btn btn-sm btn-success"
                        onClick={() => putuskan(a, "terbit")}
                      >
                        Tayangkan ke customer
                      </button>
                      <button
                        type="button"
                        className="btn btn-sm btn-outline"
                        onClick={() => putuskan(a, "internal")}
                      >
                        Simpan untuk tim
                      </button>
                      <button
                        type="button"
                        className="btn btn-sm btn-outline"
                        onClick={() => {
                          setTolak(a);
                          setAlasan("");
                        }}
                      >
                        Kembalikan
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </div>
        )}

        {/* ---------------------------------------------------- saringan */}
        <div className="card">
          <div className="stack gap-12">
            <div className="row gap-8 wrap">
              {SARINGAN.map((f) => (
                <button
                  key={f.value}
                  type="button"
                  className={`btn btn-sm ${saring === f.value ? "" : "btn-outline"}`}
                  onClick={() => setSaring(f.value)}
                >
                  {f.label}
                </button>
              ))}
            </div>

            <div className="row gap-8 wrap">
              <button
                type="button"
                className={`btn btn-sm ${kategori === "all" ? "" : "btn-outline"}`}
                onClick={() => setKategori("all")}
              >
                Semua kategori
              </button>
              {DAFTAR_KATEGORI.map((k) => (
                <button
                  key={k.value}
                  type="button"
                  className={`btn btn-sm ${kategori === k.value ? "" : "btn-outline"}`}
                  onClick={() => setKategori(k.value)}
                >
                  {k.ikon} {k.label}
                </button>
              ))}
            </div>
          </div>
        </div>

        {/* ----------------------------------------------- daftar artikel */}
        {memuat ? (
          <Loading />
        ) : artikel.length === 0 ? (
          <EmptyState
            emoji="📚"
            judul="Belum ada artikel di sini"
            pesan="Coba ganti saringan, atau mulai tulis panduan pertama untuk kategori ini."
            aksi={
              <button
                type="button"
                className="btn"
                onClick={() => setEditor({ mode: "baru", ...FORM_KOSONG })}
              >
                Tulis artikel
              </button>
            }
          />
        ) : (
          <div className="table-wrap">
            <table style={{ minWidth: 940 }}>
              <thead>
                <tr>
                  <th>Artikel</th>
                  <th>Penulis</th>
                  <th>Status</th>
                  <th>Dibaca</th>
                  <th className="right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                {artikel.map((a) => (
                  <tr key={a.id}>
                    <td style={{ maxWidth: 420 }}>
                      <div className="row gap-12">
                        <span>{a.icon ?? ikonKategori(a.category)}</span>
                        <div>
                          <div className="strong">{a.title}</div>
                          <div className="tiny muted" style={{ lineHeight: 1.6 }}>
                            {a.summary}
                          </div>
                          <div className="tiny muted mt-8">{labelKategori(a.category)}</div>
                        </div>
                      </div>
                    </td>

                    <td className="small">
                      {a.author_name ?? "-"}
                      <div className="tiny muted">
                        {a.author_role_label ?? ""} · {tanggal(a.updated_at)}
                      </div>
                    </td>

                    <td>
                      <span className={`badge badge-${warnaStatus(a.status)}`}>
                        {labelStatus(a.status)}
                      </span>
                      {a.status === "ditolak" && a.admin_note && (
                        <div className="tiny muted mt-8" style={{ maxWidth: 200 }}>
                          {a.admin_note}
                        </div>
                      )}
                    </td>

                    <td className="small muted">{a.views}x</td>

                    <td className="right">
                      <div className="row gap-8 wrap" style={{ justifyContent: "flex-end" }}>
                        <button
                          type="button"
                          className="btn btn-sm btn-outline"
                          onClick={() => bukaDetail(a)}
                        >
                          Baca
                        </button>

                        {a.can_edit && (
                          <button
                            type="button"
                            className="btn btn-sm btn-outline"
                            onClick={() => bukaSunting(a)}
                          >
                            Sunting
                          </button>
                        )}

                        {a.can_edit && (a.status === "draft" || a.status === "ditolak") && (
                          <button
                            type="button"
                            className="btn btn-sm"
                            onClick={() => jalankan(() => knowledgeApi.ajukan(a.id))}
                          >
                            Ajukan ke admin
                          </button>
                        )}

                        {sayaAdmin && a.status === "terbit" && (
                          <button
                            type="button"
                            className="btn btn-sm btn-outline"
                            onClick={() => jalankan(() => knowledgeApi.visibilitas(a.id))}
                          >
                            Tarik dari customer
                          </button>
                        )}

                        {sayaAdmin && a.status === "internal" && (
                          <button
                            type="button"
                            className="btn btn-sm btn-success"
                            onClick={() => jalankan(() => knowledgeApi.visibilitas(a.id))}
                          >
                            Tayangkan
                          </button>
                        )}

                        {a.can_edit && (
                          <button
                            type="button"
                            className="btn btn-sm btn-outline"
                            onClick={() => hapus(a)}
                          >
                            Hapus
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* ------------------------------------------------------ editor */}
      {editor && (
        <Modal
          lebar
          judul={editor.mode === "baru" ? "Tulis artikel baru" : "Sunting artikel"}
          deskripsi={
            editor.mode === "baru"
              ? "Tersimpan sebagai draf dulu. Ajukan ke admin kalau sudah siap dinilai."
              : editor.status === "terbit" && !sayaAdmin
                ? "Artikel ini sedang dibaca customer. Setelah disimpan, admin perlu meninjaunya lagi."
                : "Perubahan langsung tersimpan."
          }
          onClose={() => {
            setEditor(null);
            setPratinjau(false);
          }}
        >
          <form className="stack gap-16" onSubmit={kirimEditor}>
            <label className="field">
              <span>Judul</span>
              <input
                value={editor.title}
                maxLength={160}
                onChange={(e) => setEditor((p) => ({ ...p, title: e.target.value }))}
                placeholder="Mis. Cara menyimpan keripik supaya tetap renyah"
                required
              />
            </label>

            <div className="form-grid">
              <label className="field">
                <span>Kategori</span>
                <select
                  value={editor.category}
                  onChange={(e) => setEditor((p) => ({ ...p, category: e.target.value }))}
                >
                  {DAFTAR_KATEGORI.map((k) => (
                    <option key={k.value} value={k.value}>
                      {k.ikon} {k.label}
                    </option>
                  ))}
                </select>
                <span className="tiny muted">
                  {editor.category === "operasional"
                    ? "Kategori ini biasanya disimpan untuk tim kantor saja."
                    : "Kategori ini cocok ditayangkan untuk customer."}
                </span>
              </label>

              <label className="field">
                <span>Ringkasan</span>
                <input
                  value={editor.summary}
                  maxLength={300}
                  onChange={(e) => setEditor((p) => ({ ...p, summary: e.target.value }))}
                  placeholder="Satu atau dua kalimat yang muncul di kartu artikel"
                  required
                />
                <span className="tiny muted">{editor.summary.length}/300 karakter</span>
              </label>
            </div>

            <div className="field">
              <div className="row between gap-12 wrap">
                <span>Isi artikel</span>
                <div className="row gap-8">
                  {editor.body.trim() === "" && (
                    <button
                      type="button"
                      className="link-btn small"
                      onClick={() => setEditor((p) => ({ ...p, body: CONTOH_ISI }))}
                    >
                      Isi contoh format
                    </button>
                  )}
                  <button
                    type="button"
                    className="link-btn small"
                    onClick={() => setPratinjau((v) => !v)}
                  >
                    {pratinjau ? "Kembali menulis" : "Pratinjau"}
                  </button>
                </div>
              </div>

              {pratinjau ? (
                <div
                  className="card"
                  style={{ maxHeight: 340, overflowY: "auto", background: "var(--brand-softer)" }}
                >
                  {editor.body.trim() === "" ? (
                    <p className="small muted">Belum ada isi untuk dipratinjau.</p>
                  ) : (
                    <IsiArtikel teks={editor.body} />
                  )}
                </div>
              ) : (
                <textarea
                  value={editor.body}
                  rows={14}
                  onChange={(e) => setEditor((p) => ({ ...p, body: e.target.value }))}
                  placeholder={CONTOH_ISI}
                  required
                  style={{ fontFamily: "inherit", lineHeight: 1.7 }}
                />
              )}

              <span className="tiny muted">
                Pakai <b>##</b> untuk subjudul, <b>-</b> untuk daftar bertitik, angka dan
                titik untuk daftar bernomor, dan <b>**teks**</b> untuk menebalkan.
                Sekitar {lamaBaca(editor.body)} menit baca.
              </span>
            </div>

            <button type="submit" className="btn btn-block" disabled={simpan}>
              {simpan ? (
                <span className="spinner" />
              ) : editor.mode === "baru" ? (
                "Simpan sebagai draf"
              ) : (
                "Simpan perubahan"
              )}
            </button>
          </form>
        </Modal>
      )}

      {/* ------------------------------------------- baca + riwayat status */}
      {lihat && (
        <Modal
          lebar
          judul={lihat.artikel.title}
          deskripsi={`${labelKategori(lihat.artikel.category)} · ditulis ${
            lihat.artikel.author_name ?? "-"
          }`}
          onClose={() => setLihat(null)}
        >
          <div className="stack gap-16">
            <div className="row gap-8 wrap">
              <span className={`badge badge-${warnaStatus(lihat.artikel.status)}`}>
                {labelStatus(lihat.artikel.status)}
              </span>
              <span className="tiny muted">{lihat.artikel.status_hint}</span>
            </div>

            {lihat.artikel.admin_note && (
              <div className="alert alert-error">
                <b>Catatan admin:</b> {lihat.artikel.admin_note}
              </div>
            )}

            <div style={{ maxHeight: 360, overflowY: "auto" }}>
              <IsiArtikel teks={lihat.artikel.body} />
            </div>

            {sayaAdmin && (
              <div className="card" style={{ background: "var(--brand-softer)" }}>
                <div className="bold small mb-8">Keputusan kamu</div>
                <div className="row gap-8 wrap">
                  <button
                    type="button"
                    className="btn btn-sm btn-success"
                    disabled={lihat.artikel.status === "terbit"}
                    onClick={() => putuskan(lihat.artikel, "terbit")}
                  >
                    Tayangkan ke customer
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline"
                    disabled={lihat.artikel.status === "internal"}
                    onClick={() => putuskan(lihat.artikel, "internal")}
                  >
                    Simpan untuk tim
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline"
                    onClick={() => {
                      setTolak(lihat.artikel);
                      setAlasan(lihat.artikel.admin_note ?? "");
                    }}
                  >
                    Kembalikan ke penulis
                  </button>
                </div>
              </div>
            )}

            <div>
              <div className="bold small mb-8">Riwayat</div>
              <div className="stack gap-8">
                {(lihat.riwayat ?? []).map((h, i) => (
                  <div key={i} className="row between gap-12 wrap">
                    <div className="small">
                      <span className={`badge badge-${warnaStatus(h.status)}`}>
                        {labelStatus(h.status)}
                      </span>
                      {h.note && <span className="tiny muted"> · {h.note}</span>}
                    </div>
                    <span className="tiny muted">
                      {h.by_name ?? "-"}
                      {h.by_role ? ` (${h.by_role})` : ""} · {tanggalJam(h.at)}
                    </span>
                  </div>
                ))}
              </div>
            </div>
          </div>
        </Modal>
      )}

      {/* ------------------------------------------------ alasan penolakan */}
      {tolak && (
        <Modal
          judul={`Kembalikan "${tolak.title}"`}
          deskripsi="Penulis akan melihat catatan ini di panelnya, jadi tulis yang jelas supaya bisa langsung diperbaiki."
          onClose={() => setTolak(null)}
        >
          <form className="stack gap-16" onSubmit={kirimPenolakan}>
            <label className="field">
              <span>Alasan pengembalian</span>
              <textarea
                value={alasan}
                rows={4}
                maxLength={255}
                onChange={(e) => setAlasan(e.target.value)}
                placeholder="Mis. Angka harga di paragraf kedua sudah tidak berlaku, tolong disesuaikan."
                required
                style={{ fontFamily: "inherit", lineHeight: 1.7 }}
              />
              <span className="tiny muted">{alasan.length}/255 karakter</span>
            </label>

            <button type="submit" className="btn btn-block" disabled={simpan}>
              {simpan ? <span className="spinner" /> : "Kembalikan ke penulis"}
            </button>
          </form>
        </Modal>
      )}
    </>
  );
};

export default PengetahuanKerja;
