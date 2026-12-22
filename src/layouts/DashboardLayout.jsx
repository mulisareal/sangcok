import React from "react";
import { NavLink, Outlet, useNavigate } from "react-router-dom";
import { useApp } from "../context/AppContext";
import { inisial } from "../utils/format";
import { ikonPeran, jabatanPeran, menuPeran } from "../utils/peran";

const DashboardLayout = () => {
  const { user, logout } = useApp();
  const navigate = useNavigate();
  // Sidebar mengikuti peran, jadi satu layout dipakai staff, manager, admin.
  const menu = menuPeran(user?.role);

  const keluar = async () => {
    await logout();
    navigate("/");
  };

  return (
    <div className="dash">
      <aside className="sidebar">
        <NavLink to="/" className="brand">
          <span className="brand-mark">🥘</span>
          Sangcok
        </NavLink>

        <div>
          <div className="side-role mb-8">
            {ikonPeran(user?.role)} {jabatanPeran(user?.role)}
          </div>
          <nav className="side-nav">
            {menu.map((item) => (
              <NavLink key={item.to} to={item.to} end={item.end}>
                <span>{item.icon}</span>
                {item.label}
              </NavLink>
            ))}
          </nav>
        </div>

        <div className="side-foot">
          <div className="row gap-12">
            <span className="avatar">{inisial(user?.name)}</span>
            <span className="stack">
              <span className="small bold" style={{ color: "#fff" }}>
                {user?.name}
              </span>
              <span className="tiny" style={{ color: "#c9a894" }}>
                {user?.email}
              </span>
            </span>
          </div>
          <button type="button" className="btn btn-outline btn-sm" onClick={keluar}>
            Keluar
          </button>
        </div>
      </aside>

      <main className="dash-main">
        <Outlet />
      </main>
    </div>
  );
};

/** Header standar di dalam dashboard. */
export const DashboardHeader = ({ judul, deskripsi, aksi }) => {
  const { user, logout } = useApp();
  const navigate = useNavigate();

  return (
    <div className="topbar">
      <div>
        <h1 style={{ fontSize: 21, letterSpacing: "-0.4px" }}>{judul}</h1>
        {deskripsi && <p className="small muted mt-8">{deskripsi}</p>}
      </div>

      <div className="row gap-12 wrap">
        {aksi}
        <button
          type="button"
          className="btn btn-outline btn-sm"
          onClick={() => navigate("/")}
        >
          Lihat toko
        </button>
        <button
          type="button"
          className="btn btn-outline btn-sm"
          onClick={async () => {
            await logout();
            navigate("/");
          }}
          title={`Keluar dari akun ${user?.name}`}
        >
          Keluar
        </button>
      </div>
    </div>
  );
};

export default DashboardLayout;
