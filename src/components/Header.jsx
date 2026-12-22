import React from "react";
import { useNavigate } from "react-router-dom";
import { useApp } from "../context/AppContext";

/**
 * Banner besar di beranda.
 * Tulisan dan tombolnya tersembunyi, lalu muncul saat kursor diarahkan
 * ke gambar. Di layar sentuh yang tidak punya hover, tulisan langsung tampil.
 */
const Header = () => {
  const navigate = useNavigate();
  const { user, bukaAuth } = useApp();

  return (
    <section className="hero" aria-label="Sorotan Sangcok">
      <div className="hero-contents">
        <span className="hero-pill">🍌 Keripik pisang khas Lampung</span>
        <h1>Renyahnya Sangcok, teman ngemil sepanjang hari</h1>
        <p>
          Digoreng dalam batch kecil setiap hari, dikemas rapat supaya tetap
          garing sampai di tangan kamu. Ada rasa manis, gurih, pedas, sampai
          paket bundling untuk oleh-oleh.
        </p>

        <div className="hero-actions">
          <button
            type="button"
            className="btn"
            onClick={() => navigate("/menu")}
          >
            Lihat semua rasa
          </button>
          {!user && (
            <button
              type="button"
              className="btn btn-kaca"
              onClick={() => bukaAuth("register")}
            >
              Buat akun
            </button>
          )}
        </div>
      </div>
    </section>
  );
};

export default Header;
