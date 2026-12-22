import React, { useEffect, useRef, useState } from "react";
import { NavLink, useNavigate } from "react-router-dom";
import { useApp } from "../context/AppContext";
import { inisial } from "../utils/format";
import { adalahPegawai, berandaPeran, ikonPeran, jabatanPeran } from "../utils/peran";

const Navbar = () => {
  const { user, jumlahItem, bukaAuth, logout } = useApp();
  const [menuTerbuka, setMenuTerbuka] = useState(false);
  const [dropdown, setDropdown] = useState(false);
  const navigate = useNavigate();
  const wrapRef = useRef(null);

  useEffect(() => {
    const klikLuar = (e) => {
      if (wrapRef.current && !wrapRef.current.contains(e.target)) {
        setDropdown(false);
      }
    };
    document.addEventListener("mousedown", klikLuar);
    return () => document.removeEventListener("mousedown", klikLuar);
  }, []);

  // Hanya orang kantor yang punya dashboard. Pembeli tidak melihat tautan ini.
  const tautanDashboard = adalahPegawai(user?.role) ? berandaPeran(user.role) : null;

  return (
    <header className="navbar">
      <div className="container navbar-inner" style={{ position: "relative" }}>
        <NavLink to="/" className="brand">
          <span className="brand-mark">🥘</span>
          Sangcok
        </NavLink>

        <ul className={`nav-links${menuTerbuka ? " open" : ""}`}>
          <li>
            <NavLink to="/" end onClick={() => setMenuTerbuka(false)}>
              Beranda
            </NavLink>
          </li>
          <li>
            <NavLink to="/menu" onClick={() => setMenuTerbuka(false)}>
              Menu
            </NavLink>
          </li>
          <li>
            <NavLink to="/keranjang" onClick={() => setMenuTerbuka(false)}>
              Keranjang
            </NavLink>
          </li>
          <li>
            <NavLink to="/pengetahuan" onClick={() => setMenuTerbuka(false)}>
              Panduan
            </NavLink>
          </li>
          {/* Halaman ini khusus pembeli, jadi disembunyikan dari orang kantor. */}
          {!adalahPegawai(user?.role) && (
            <li>
              <NavLink to="/pesanan" onClick={() => setMenuTerbuka(false)}>
                Pesanan Saya
              </NavLink>
            </li>
          )}
        </ul>

        <div className="nav-right" ref={wrapRef}>
          <button
            type="button"
            className="cart-button"
            onClick={() => navigate("/keranjang")}
            aria-label="Buka keranjang"
          >
            🛒
            {jumlahItem > 0 && <span className="cart-dot">{jumlahItem}</span>}
          </button>

          {user ? (
            <div className="user-menu">
              <button
                type="button"
                className="user-chip"
                onClick={() => setDropdown((v) => !v)}
              >
                <span className="avatar">{inisial(user.name)}</span>
                <span className="stack" style={{ alignItems: "flex-start" }}>
                  <span className="small bold">{user.name.split(" ")[0]}</span>
                  <span className="tiny muted">{jabatanPeran(user.role)}</span>
                </span>
              </button>

              {dropdown && (
                <div className="dropdown">
                  <div className="dropdown-head">
                    <div className="bold small">{user.name}</div>
                    <div className="tiny muted">{user.email}</div>
                  </div>

                  {tautanDashboard && (
                    <button
                      type="button"
                      onClick={() => {
                        setDropdown(false);
                        navigate(tautanDashboard);
                      }}
                    >
                      {ikonPeran(user.role)} Panel {jabatanPeran(user.role)}
                    </button>
                  )}

                  {!tautanDashboard && (
                    <button
                      type="button"
                      onClick={() => {
                        setDropdown(false);
                        navigate("/pesanan");
                      }}
                    >
                      🧾 Pesanan saya
                    </button>
                  )}

                  <button
                    type="button"
                    onClick={() => {
                      setDropdown(false);
                      logout();
                      navigate("/");
                    }}
                  >
                    🚪 Keluar
                  </button>
                </div>
              )}
            </div>
          ) : (
            <>
              <button
                type="button"
                className="btn btn-outline btn-sm"
                onClick={() => bukaAuth("login")}
              >
                Masuk
              </button>
              <button
                type="button"
                className="btn btn-sm"
                onClick={() => bukaAuth("register")}
              >
                Daftar
              </button>
            </>
          )}

          <button
            type="button"
            className="nav-toggle"
            onClick={() => setMenuTerbuka((v) => !v)}
            aria-label="Buka navigasi"
          >
            ☰
          </button>
        </div>
      </div>
    </header>
  );
};

export default Navbar;
