import React, { useCallback, useEffect, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { knowledgeApi } from "../api/client";
import IsiArtikel from "../components/IsiArtikel";
import { EmptyState, Loading } from "../components/ui";
import { tanggal } from "../utils/format";
import { lamaBaca } from "../utils/pengetahuan";

/**
 * Satu artikel panduan, dibaca customer maupun pengunjung biasa.
 * Halaman ini murni bacaan: tidak ada tombol yang mengubah isinya.
 */
const PengetahuanDetail = () => {
  const { slug } = useParams();
  const navigate = useNavigate();
  const [data, setData] = useState(null);
  const [memuat, setMemuat] = useState(true);
  const [error, setError] = useState("");

  const muat = useCallback(async () => {
    setMemuat(true);
    setError("");
    try {
      setData(await knowledgeApi.baca(slug));
    } catch (err) {
      setError(err.message);
    } finally {
      setMemuat(false);
    }
  }, [slug]);

  useEffect(() => {
    muat();
    window.scrollTo({ top: 0 });
  }, [muat]);

  if (memuat) {
    return (
      <div className="container page">
        <Loading pesan="Membuka panduan..." />
      </div>
    );
  }

  if (error || !data) {
    return (
      <div className="container page">
        <EmptyState
          emoji="📄"
          judul="Panduan tidak ditemukan"
          pesan={error || "Artikel ini mungkin sudah tidak ditayangkan."}
          aksi={
            <button
              type="button"
              className="btn"
              onClick={() => navigate("/pengetahuan")}
            >
              Kembali ke daftar panduan
            </button>
          }
        />
      </div>
    );
  }

  const a = data.artikel;
  const lainnya = data.lainnya ?? [];

  return (
    <div className="container page">
      <Link to="/pengetahuan" className="link-btn small">
        ← Semua panduan
      </Link>

      <article className="card mt-16" style={{ padding: 32 }}>
        <div className="row gap-12 wrap">
          <span className="artikel-ikon">{a.icon}</span>
          <div>
            <div className="tiny muted">{a.category_label}</div>
            <h1
              style={{ fontSize: 30, letterSpacing: "-0.8px", lineHeight: 1.2 }}
            >
              {a.title}
            </h1>
          </div>
        </div>

        <p
          className="muted mt-16"
          style={{ maxWidth: "68ch", lineHeight: 1.8, fontSize: 17 }}
        >
          {a.summary}
        </p>

        <div className="row gap-12 wrap tiny muted mt-16 mb-24">
          <span>
            Ditulis oleh {a.author_name || "Tim Sangcok"}
            {a.author_role_label ? ` · ${a.author_role_label}` : ""}
          </span>
          {a.decided_at && <span>· Ditayangkan {tanggal(a.decided_at)}</span>}
          <span>· {lamaBaca(a.body)} menit baca</span>
          <span>· {a.views}x dibaca</span>
        </div>

        <hr
          className="mb-24"
          style={{ border: 0, borderTop: "1px solid var(--line)" }}
        />

        <IsiArtikel teks={a.body} />
      </article>

      {lainnya.length > 0 && (
        <>
          <h2 style={{ fontSize: 20 }} className="mt-24 mb-16">
            Bacaan lain soal {a.category_label.toLowerCase()}
          </h2>
          <div className="grid grid-3">
            {lainnya.map((l) => (
              <Link
                key={l.id}
                to={`/pengetahuan/${l.slug}`}
                className="artikel-kartu"
              >
                <span className="artikel-ikon">{l.icon}</span>
                <span className="tiny muted">
                  Ditulis oleh {l.author_name || "Tim Sangcok"}
                  {l.author_role_label ? ` · ${l.author_role_label}` : ""}
                </span>
                <h3>{l.title}</h3>
                <p className="small muted" style={{ lineHeight: 1.7 }}>
                  {l.summary}
                </p>
              </Link>
            ))}
          </div>
        </>
      )}

      <div className="card mt-24">
        <div className="row between gap-12 wrap">
          <div>
            <div className="bold">Belum terjawab di panduan ini?</div>
            <p className="small muted mt-8">
              Tim kami menambah panduan baru dari pertanyaan yang sering masuk.
            </p>
          </div>
          <Link className="btn" to="/menu">
            Lihat katalog produk
          </Link>
        </div>
      </div>
    </div>
  );
};

export default PengetahuanDetail;
