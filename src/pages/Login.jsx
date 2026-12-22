import React, { useState } from "react";
import { Link, Navigate, useLocation, useNavigate } from "react-router-dom";
import { useApp } from "../context/AppContext";
import { INFO_PERAN, PERAN, berandaPeran } from "../utils/peran";

/**
 * Akun contoh untuk mencoba tiap peran. Semuanya masuk lewat form yang
 * sama di halaman ini, karena memang hanya ada satu sistem login.
 */
const DEMO = [
  { peran: PERAN.CUSTOMER, email: "nadia@gmail.com", password: "pembeli123" },
  { peran: PERAN.STAFF, email: "staff@sangcok.id", password: "staff123" },
  { peran: PERAN.MANAGER, email: "manager@sangcok.id", password: "manager123" },
  { peran: PERAN.ADMIN, email: "admin@sangcok.id", password: "admin123" },
];

const Login = () => {
  const { login, user } = useApp();
  const navigate = useNavigate();
  const location = useLocation();

  const [form, setForm] = useState({ email: "", password: "" });
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);

  // Customer dikembalikan ke halaman yang tadi ingin dibuka, pegawai kantor
  // langsung dibawa ke panel kerjanya masing-masing.
  const tujuanSetelahLogin = (peran) =>
    peran === PERAN.CUSTOMER ? (location.state?.dari ?? "/") : berandaPeran(peran);

  // Sudah login? langsung lempar ke halaman sesuai peran.
  if (user) {
    return <Navigate to={tujuanSetelahLogin(user.role)} replace />;
  }

  const kirim = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError("");

    try {
      const hasil = await login(form.email, form.password);
      navigate(tujuanSetelahLogin(hasil.role), { replace: true });
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="container page">
      <div
        className="grid"
        style={{ gridTemplateColumns: "minmax(0,1fr) minmax(0,420px)", alignItems: "center", gap: 40 }}
      >
        <div>
          <span className="eyebrow">Satu pintu masuk</span>
          <h1 style={{ fontSize: 38, letterSpacing: "-1px", lineHeight: 1.1, marginTop: 8 }}>
            Masuk sesuai peran kamu di Sangcok
          </h1>
          <p className="muted mt-16" style={{ maxWidth: "48ch", lineHeight: 1.75 }}>
            Pembeli dan orang kantor memakai form yang sama persis. Sistem mengenali
            peran dari akun, lalu mengarahkan ke halaman yang tepat: customer ke
            katalog belanja, staff ke antrian pesanan, manager ke ringkasan bisnis,
            admin ke pengaturan seluruh akun.
          </p>

          <div className="stack gap-12 mt-24" style={{ maxWidth: 440 }}>
            {DEMO.map((d) => {
              const info = INFO_PERAN[d.peran];

              return (
                <button
                  key={d.email}
                  type="button"
                  className="pay-option"
                  onClick={() => setForm({ email: d.email, password: d.password })}
                >
                  <span className="pay-icon">{info.ikon}</span>
                  <span className="stack" style={{ textAlign: "left" }}>
                    <span className="bold">Akun demo {info.jabatan}</span>
                    <span className="small muted">{info.deskripsi}</span>
                    <span className="tiny muted">
                      {d.email} · {d.password}
                    </span>
                  </span>
                </button>
              );
            })}
          </div>
        </div>

        <div className="card" style={{ padding: 28 }}>
          <h2 style={{ fontSize: 22 }}>Masuk</h2>
          <p className="small muted mt-8 mb-24">
            Belum punya akun?{" "}
            <Link to="/" className="link-btn">
              daftar lewat tombol Daftar di beranda
            </Link>
            . Akun kantor hanya bisa dibuatkan oleh manager atau admin.
          </p>

          <form className="stack gap-16" onSubmit={kirim}>
            <label className="field">
              <span>Email</span>
              <input
                type="email"
                value={form.email}
                onChange={(e) => setForm((p) => ({ ...p, email: e.target.value }))}
                placeholder="nama@email.com"
                required
              />
            </label>

            <label className="field">
              <span>Password</span>
              <input
                type="password"
                value={form.password}
                onChange={(e) => setForm((p) => ({ ...p, password: e.target.value }))}
                placeholder="Password akun"
                required
              />
            </label>

            {error && <div className="alert alert-error">{error}</div>}

            <button type="submit" className="btn btn-block" disabled={loading}>
              {loading ? <span className="spinner" /> : "Masuk"}
            </button>
          </form>
        </div>
      </div>
    </div>
  );
};

export default Login;
