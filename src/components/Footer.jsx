import React from "react";
import { Link } from "react-router-dom";

const Footer = () => (
  <footer className="footer">
    <div className="container">
      <div className="grid grid-4">
        <div>
          <div className="brand" style={{ color: "#fff" }}>
            <span className="brand-mark">🥘</span> Sangcok
          </div>
          <p className="small mt-16" style={{ maxWidth: "34ch", lineHeight: 1.7 }}>
            Dapur rumahan yang melayani pesan antar sejak 2021. Semua menu dimasak
            setelah pesanan masuk, jadi selalu hangat saat sampai.
          </p>
        </div>

        <div>
          <h4>Belanja</h4>
          <Link to="/menu">Semua menu</Link>
          <Link to="/keranjang">Keranjang</Link>
          <Link to="/pesanan">Lacak pesanan</Link>
        </div>

        <div>
          <h4>Perusahaan</h4>
          <a href="#tentang">Tentang kami</a>
          <a href="#cara">Cara pesan</a>
          <a href="#karier">Karier</a>
        </div>

        <div>
          <h4>Kontak</h4>
          <a href="tel:+62812000000">0812-0000-0000</a>
          <a href="mailto:halo@sangcok.id">halo@sangcok.id</a>
          <span className="small">Jl. Merdeka No. 10, Yogyakarta</span>
        </div>
      </div>

      <div className="footer-bottom">
        <span>© {new Date().getFullYear()} Sangcok. Semua hak dilindungi.</span>
        <span>Dibuat dengan React, PHP, dan MySQL.</span>
      </div>
    </div>
  </footer>
);

export default Footer;
