import React, { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { useApp } from "../context/AppContext";
import { adalahPegawai, berandaPeran } from "../utils/peran";
import { Modal } from "./ui";

const kosong = { name: "", email: "", password: "", phone: "", address: "" };

/** Akun contoh, dipakai tombol isi cepat di bawah form. */
const DEMO = [
  { label: "Customer", email: "nadia@gmail.com", password: "pembeli123" },
  { label: "Staff", email: "staff@sangcok.id", password: "staff123" },
  { label: "Manager", email: "manager@sangcok.id", password: "manager123" },
  { label: "Admin", email: "admin@sangcok.id", password: "admin123" },
];

const AuthModal = () => {
  const { authModal, tutupAuth, login, register } = useApp();
  const [mode, setMode] = useState("login");
  const [form, setForm] = useState(kosong);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  const navigate = useNavigate();

  useEffect(() => {
    if (authModal) {
      setMode(authModal);
      setError("");
      setForm(kosong);
    }
  }, [authModal]);

  if (!authModal) return null;

  const ubah = (e) => setForm((p) => ({ ...p, [e.target.name]: e.target.value }));

  const kirim = async (e) => {
    e.preventDefault();
    setLoading(true);
    setError("");

    try {
      const user =
        mode === "login"
          ? await login(form.email, form.password)
          : await register(form);

      tutupAuth();

      // Pembeli tetap di halaman yang sedang dibuka, orang kantor langsung
      // dibawa ke panel kerjanya.
      if (adalahPegawai(user.role)) navigate(berandaPeran(user.role));
    } catch (err) {
      setError(err.message);
    } finally {
      setLoading(false);
    }
  };

  const isiCepat = (email, password) => {
    setMode("login");
    setError("");
    setForm({ ...kosong, email, password });
  };

  return (
    <Modal
      judul={mode === "login" ? "Masuk ke Sangcok" : "Buat akun baru"}
      deskripsi={
        mode === "login"
          ? "Satu form untuk semua: pembeli belanja, staff/manager/admin masuk ke dashboard."
          : "Akun baru otomatis terdaftar sebagai customer."
      }
      onClose={tutupAuth}
    >
      <form className="stack gap-16" onSubmit={kirim}>
        {mode === "register" && (
          <label className="field">
            <span>Nama lengkap</span>
            <input
              name="name"
              value={form.name}
              onChange={ubah}
              placeholder="Nama kamu"
              required
            />
          </label>
        )}

        <label className="field">
          <span>Email</span>
          <input
            type="email"
            name="email"
            value={form.email}
            onChange={ubah}
            placeholder="nama@email.com"
            required
          />
        </label>

        <label className="field">
          <span>Password</span>
          <input
            type="password"
            name="password"
            value={form.password}
            onChange={ubah}
            placeholder="Minimal 6 karakter"
            required
          />
        </label>

        {mode === "register" && (
          <div className="form-grid">
            <label className="field">
              <span>Nomor HP</span>
              <input
                name="phone"
                value={form.phone}
                onChange={ubah}
                placeholder="08xxxxxxxxxx"
              />
            </label>
            <label className="field">
              <span>Alamat</span>
              <input
                name="address"
                value={form.address}
                onChange={ubah}
                placeholder="Alamat pengiriman"
              />
            </label>
          </div>
        )}

        {error && <div className="alert alert-error">{error}</div>}

        <button type="submit" className="btn btn-block" disabled={loading}>
          {loading ? <span className="spinner" /> : mode === "login" ? "Masuk" : "Daftar sekarang"}
        </button>

        <p className="center small muted">
          {mode === "login" ? "Belum punya akun? " : "Sudah punya akun? "}
          <button
            type="button"
            className="link-btn"
            onClick={() => {
              setMode(mode === "login" ? "register" : "login");
              setError("");
            }}
          >
            {mode === "login" ? "Daftar" : "Masuk"}
          </button>
        </p>

        <div className="card" style={{ background: "var(--brand-softer)", padding: 14 }}>
          <div className="tiny bold mb-8">Akun demo (klik untuk mengisi)</div>
          <div className="row gap-8 wrap">
            {DEMO.map((d) => (
              <button
                key={d.email}
                type="button"
                className="btn btn-outline btn-sm"
                onClick={() => isiCepat(d.email, d.password)}
              >
                {d.label}
              </button>
            ))}
          </div>
        </div>
      </form>
    </Modal>
  );
};

export default AuthModal;
