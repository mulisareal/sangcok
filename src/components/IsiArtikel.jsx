import React, { useMemo } from "react";
import { uraikanIsi } from "../utils/pengetahuan";

/**
 * Menampilkan isi artikel pengetahuan.
 *
 * Teksnya dirender sebagai teks biasa, bukan HTML, jadi apa pun yang
 * ditulis penulis tidak bisa menyuntikkan markup ke halaman. Satu-satunya
 * penandaan yang dikenali ada di uraikanIsi(): subjudul, daftar, paragraf.
 */
const IsiArtikel = ({ teks }) => {
  const blok = useMemo(() => uraikanIsi(teks), [teks]);

  return (
    <div className="artikel-isi">
      {blok.map((b, i) => {
        if (b.tipe === "judul") {
          return <h2 key={i}>{b.isi}</h2>;
        }

        if (b.tipe === "poin") {
          return (
            <ul key={i}>
              {b.item.map((item, j) => (
                <li key={j}>
                  <Penebalan teks={item} />
                </li>
              ))}
            </ul>
          );
        }

        if (b.tipe === "nomor") {
          return (
            <ol key={i}>
              {b.item.map((item, j) => (
                <li key={j}>
                  <Penebalan teks={item} />
                </li>
              ))}
            </ol>
          );
        }

        return (
          <p key={i}>
            <Penebalan teks={b.isi} />
          </p>
        );
      })}
    </div>
  );
};

/** Mengubah **kata penting** jadi tebal, sisanya tetap teks apa adanya. */
const Penebalan = ({ teks }) => {
  const potongan = String(teks).split(/(\*\*[^*]+\*\*)/g);

  return potongan.map((p, i) =>
    p.startsWith("**") && p.endsWith("**") && p.length > 4 ? (
      <strong key={i}>{p.slice(2, -2)}</strong>
    ) : (
      <React.Fragment key={i}>{p}</React.Fragment>
    ),
  );
};

export default IsiArtikel;
