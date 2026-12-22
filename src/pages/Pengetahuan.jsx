import React, { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { knowledgeApi } from "../api/client";
import { EmptyState, Loading } from "../components/ui";
import { useApp } from "../context/AppContext";
import { lamaBaca } from "../utils/pengetahuan";

/**
 * Halaman Panduan untuk customer.
 *
 * Isinya hanya artikel yang sudah ditayangkan admin. Tidak ada tombol
 * tulis, sunting, atau hapus di sini, dan memang tidak ada endpoint yang
 * bisa dipanggil customer untuk mengubah apa pun.
 */
const Pengetahuan = () => {
  const { toast } = useApp();
  const [data, setData] = useState({ data: [], kategori: [] });
  const [kategori, setKategori] = useState("all");
  const [cari, setCari] = useState("");
  const [memuat, setMemuat] = useState(true);

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      setData(await knowledgeApi.publik({ kategori, q: cari }));
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [kategori, cari, toast]);

  // Pencarian diberi jeda supaya tidak memanggil API tiap ketukan huruf.
  useEffect(() => {
    const timer = setTimeout(muat, cari ? 350 : 0);
    return () => clearTimeout(timer);
  }, [muat, cari]);

  const artikel = data.data ?? [];
  const filter = [
    { value: "all", label: "Semua", icon: "📚" },
    ...(data.kategori ?? []),
  ];

  return (
    <div className="container page">
      <div className="page-head">
        <span className="eyebrow">Pusat panduan</span>
        <h1>Yang perlu kamu tahu sebelum dan sesudah belanja</h1>
        <p>
          Kumpulan panduan yang ditulis tim Sangcok, mulai dari cara memilih
          varian sampai cara menyimpan supaya tetap renyah. Semua artikel di
          sini sudah disetujui admin sebelum ditayangkan.
        </p>
      </div>

      <div className="card mb-24">
        <div className="row between gap-12 wrap">
          <div className="row gap-8 wrap">
            {filter.map((f) => (
              <button
                key={f.value}
                type="button"
                className={`btn btn-sm ${kategori === f.value ? "" : "btn-outline"}`}
                onClick={() => setKategori(f.value)}
              >
                {f.icon} {f.label}
                {f.jumlah ? ` (${f.jumlah})` : ""}
              </button>
            ))}
          </div>

          <label className="field" style={{ minWidth: 240, margin: 0 }}>
            <input
              value={cari}
              onChange={(e) => setCari(e.target.value)}
              placeholder="Cari panduan..."
            />
          </label>
        </div>
      </div>

      {memuat ? (
        <Loading pesan="Memuat panduan..." />
      ) : artikel.length === 0 ? (
        <EmptyState
          emoji="🔍"
          judul="Belum ada panduan yang cocok"
          pesan={
            cari
              ? `Tidak ada panduan yang judulnya mengandung "${cari}". Coba kata lain.`
              : "Belum ada panduan di kategori ini. Coba kategori lain atau kembali lagi nanti."
          }
          aksi={
            (cari || kategori !== "all") && (
              <button
                type="button"
                className="btn"
                onClick={() => {
                  setCari("");
                  setKategori("all");
                }}
              >
                Tampilkan semua
              </button>
            )
          }
        />
      ) : (
        <div className="grid grid-3">
          {artikel.map((a) => (
            <Link
              key={a.id}
              to={`/pengetahuan/${a.slug}`}
              className="artikel-kartu"
            >
              <span className="artikel-ikon">{a.icon}</span>
              <span className="tiny muted">{a.category_label}</span>
              <span className="tiny muted mt-8">
                Ditulis oleh {a.author_name || "Tim Sangcok"}
                {a.author_role_label ? ` · ${a.author_role_label}` : ""}
              </span>
              <h3>{a.title}</h3>
              <p className="small muted" style={{ lineHeight: 1.7 }}>
                {a.summary}
              </p>
              <span className="tiny muted mt-8">
                {lamaBaca(a.summary) + 2} menit baca · {a.views}x dibaca
              </span>
            </Link>
          ))}
        </div>
      )}
    </div>
  );
};

export default Pengetahuan;
