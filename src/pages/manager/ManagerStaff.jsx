import React, { useCallback, useEffect, useMemo, useState } from "react";
import { userApi } from "../../api/client";
import { Loading, Modal, StatCard } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import { inisial, rupiah, tanggal } from "../../utils/format";
import {
  INFO_PERAN,
  PERAN,
  adalahPegawai,
  bolehBeriPeran,
  bolehKelolaAkun,
  jabatanPeran,
  labelPeran,
} from "../../utils/peran";

/**
 * Halaman kelola akun. Dipakai dua kali:
 *   /manager/tim  -> manager mengurus staff & customer
 *   /admin/akun   -> admin mengurus semua, termasuk manager
 *
 * Yang membedakan hanya wewenang peran yang sedang login. Aturannya sama
 * seperti di server: hanya boleh mengurus akun yang tingkatnya di bawah
 * diri sendiri (lihat api/users.php).
 */

const FILTER = [
  { value: "all", label: "Semua akun" },
  { value: "pegawai", label: "Orang kantor" },
  { value: PERAN.ADMIN, label: "Admin" },
  { value: PERAN.MANAGER, label: "Manager" },
  { value: PERAN.STAFF, label: "Staff" },
  { value: PERAN.CUSTOMER, label: "Customer" },
];

const URUTAN_PERAN = [PERAN.ADMIN, PERAN.MANAGER, PERAN.STAFF, PERAN.CUSTOMER];

const ManagerStaff = () => {
  const { user, toast } = useApp();
  const [role, setRole] = useState("all");
  const [akun, setAkun] = useState([]);
  const [memuat, setMemuat] = useState(true);
  const [form, setForm] = useState(null);
  const [resetTarget, setResetTarget] = useState(null);
  const [passwordBaru, setPasswordBaru] = useState("");
  const [simpan, setSimpan] = useState(false);

  const saya = user?.role;
  const sayaAdmin = saya === PERAN.ADMIN;

  /** Peran yang boleh diberikan: paling tinggi sejajar dengan peran sendiri. */
  const peranBolehDiberikan = useMemo(
    () => URUTAN_PERAN.filter((p) => bolehBeriPeran(saya, p)),
    [saya],
  );

  /** Peran pegawai yang boleh dibuatkan akunnya dari halaman ini. */
  const peranBolehDibuat = useMemo(
    () => peranBolehDiberikan.filter(adalahPegawai),
    [peranBolehDiberikan],
  );

  const formKosong = useMemo(
    () => ({
      name: "",
      email: "",
      password: "",
      phone: "",
      role: peranBolehDibuat[peranBolehDibuat.length - 1] ?? PERAN.STAFF,
    }),
    [peranBolehDibuat],
  );

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      const res = await userApi.list(role);
      setAkun(res.data ?? []);
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [role, toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  const buat = async (e) => {
    e.preventDefault();
    setSimpan(true);
    try {
      const res = await userApi.create(form);
      toast(res.message, "success");
      setForm(null);
      await muat();
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setSimpan(false);
    }
  };

  const gantiPassword = async (e) => {
    e.preventDefault();
    setSimpan(true);
    try {
      const res = await userApi.resetPassword(resetTarget.id, passwordBaru);
      toast(res.message, "success");
      setResetTarget(null);
      setPasswordBaru("");
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setSimpan(false);
    }
  };

  const toggle = async (a) => {
    try {
      const res = await userApi.toggle(a.id);
      toast(res.message, "success");
      await muat();
    } catch (err) {
      toast(err.message, "error");
    }
  };

  const ubahRole = async (a, roleBaru) => {
    try {
      const res = await userApi.update({
        id: a.id,
        role: roleBaru,
        name: a.name,
        phone: a.phone ?? "",
      });
      toast(res.message, "success");
      await muat();
    } catch (err) {
      toast(err.message, "error");
    }
  };

  const hitung = (peran) => akun.filter((a) => a.role === peran).length;
  const jumlahPegawai = akun.filter((a) => adalahPegawai(a.role)).length;
  const nonaktif = akun.filter((a) => !a.is_active).length;

  /**
   * Boleh diubah kalau bukan akun sendiri dan tingkatnya di bawah saya.
   * Server memakai penilaian yang sama lewat field `dapat_dikelola`.
   */
  const dapatDikelola = (a) =>
    a.id !== user?.id && (a.dapat_dikelola ?? bolehKelolaAkun(saya, a.role));

  return (
    <>
      <DashboardHeader
        judul={sayaAdmin ? "Kelola akun kantor" : "Akun & tim"}
        deskripsi={
          sayaAdmin
            ? "Sebagai Admin kamu boleh mengangkat admin, manager, dan staff, serta menonaktifkan akun siapa pun kecuali akunmu sendiri."
            : "Buat akun staff dan manager, lalu atur peran atau nonaktifkan akun yang sudah tidak dipakai. Akun manager dan admin yang sudah ada hanya bisa diubah oleh Admin."
        }
        aksi={
          peranBolehDibuat.length > 0 && (
            <button type="button" className="btn btn-sm" onClick={() => setForm(formKosong)}>
              + Akun baru
            </button>
          )
        }
      />

      <div className="dash-body">
        <div className="grid grid-4">
          <StatCard
            icon="👥"
            label="Total akun"
            value={akun.length}
            foot="Sesuai filter aktif"
          />
          <StatCard
            icon="🏢"
            tone="purple"
            label="Orang kantor"
            value={jumlahPegawai}
            foot={`${hitung(PERAN.ADMIN)} admin · ${hitung(PERAN.MANAGER)} manager · ${hitung(PERAN.STAFF)} staff`}
          />
          <StatCard
            icon="🙋"
            tone="green"
            label="Customer"
            value={hitung(PERAN.CUSTOMER)}
            foot="Akun pembeli"
          />
          <StatCard
            icon="🚫"
            tone="red"
            label="Nonaktif"
            value={nonaktif}
            foot="Tidak bisa login"
          />
        </div>

        <div className="card">
          <div className="row gap-8 wrap">
            {FILTER.map((f) => (
              <button
                key={f.value}
                type="button"
                className={`btn btn-sm ${role === f.value ? "" : "btn-outline"}`}
                onClick={() => setRole(f.value)}
              >
                {f.label}
              </button>
            ))}
          </div>
        </div>

        {memuat ? (
          <Loading />
        ) : (
          <div className="table-wrap">
            <table style={{ minWidth: 900 }}>
              <thead>
                <tr>
                  <th>Nama</th>
                  <th>Peran</th>
                  <th>Aktivitas</th>
                  <th>Bergabung</th>
                  <th>Status</th>
                  <th className="right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                {akun.map((a) => {
                  const bolehUbah = dapatDikelola(a);
                  // Peran sekarang selalu ikut ditampilkan, walau tidak boleh dipilih.
                  const pilihanPeran = Array.from(
                    new Set([a.role, ...peranBolehDiberikan]),
                  ).sort((x, y) => URUTAN_PERAN.indexOf(x) - URUTAN_PERAN.indexOf(y));

                  return (
                    <tr key={a.id}>
                      <td>
                        <div className="row gap-12">
                          <span className="avatar">{inisial(a.name)}</span>
                          <div>
                            <div className="strong">
                              {a.name}
                              {a.id === user?.id && (
                                <span className="tiny muted"> · akun kamu</span>
                              )}
                            </div>
                            <div className="tiny muted">{a.email}</div>
                          </div>
                        </div>
                      </td>

                      <td>
                        <select
                          className="input"
                          style={{ width: 140, padding: "6px 10px" }}
                          value={a.role}
                          disabled={!bolehUbah}
                          title={
                            bolehUbah
                              ? `Ubah peran ${a.name}`
                              : a.id === user?.id
                                ? "Peran akun sendiri tidak bisa diubah."
                                : `${labelPeran(saya)} tidak berwenang mengubah akun ${labelPeran(a.role)}.`
                          }
                          onChange={(e) => ubahRole(a, e.target.value)}
                        >
                          {pilihanPeran.map((p) => (
                            <option key={p} value={p}>
                              {INFO_PERAN[p]?.ikon} {labelPeran(p)}
                            </option>
                          ))}
                        </select>
                        <div className="tiny muted mt-8">{jabatanPeran(a.role)}</div>
                      </td>

                      <td className="small">
                        {a.role === PERAN.CUSTOMER ? (
                          <>
                            {a.jumlah_order} pesanan
                            <div className="tiny muted">{rupiah(a.nilai_order)}</div>
                          </>
                        ) : (
                          <>
                            {a.order_ditangani} pesanan ditangani
                            <div className="tiny muted">
                              {a.last_login_at
                                ? `login ${tanggal(a.last_login_at)}`
                                : "belum pernah login"}
                            </div>
                          </>
                        )}
                      </td>

                      <td className="small muted">{tanggal(a.created_at)}</td>

                      <td>
                        <span className={`badge badge-${a.is_active ? "aktif" : "nonaktif"}`}>
                          {a.is_active ? "Aktif" : "Nonaktif"}
                        </span>
                      </td>

                      <td className="right">
                        <div className="row gap-8 wrap" style={{ justifyContent: "flex-end" }}>
                          <button
                            type="button"
                            className="btn btn-sm btn-outline"
                            disabled={!bolehUbah && a.id !== user?.id}
                            onClick={() => {
                              setResetTarget(a);
                              setPasswordBaru("");
                            }}
                          >
                            Reset password
                          </button>
                          <button
                            type="button"
                            className={`btn btn-sm ${a.is_active ? "btn-outline" : "btn-success"}`}
                            disabled={!bolehUbah}
                            onClick={() => toggle(a)}
                          >
                            {a.is_active ? "Nonaktifkan" : "Aktifkan"}
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {form && (
        <Modal
          judul="Buat akun kantor baru"
          deskripsi="Akun langsung bisa dipakai login lewat halaman yang sama dengan pembeli."
          onClose={() => setForm(null)}
        >
          <form className="stack gap-16" onSubmit={buat}>
            <label className="field">
              <span>Nama lengkap</span>
              <input
                value={form.name}
                onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))}
                required
              />
            </label>

            <label className="field">
              <span>Email</span>
              <input
                type="email"
                value={form.email}
                onChange={(e) => setForm((p) => ({ ...p, email: e.target.value }))}
                required
              />
            </label>

            <div className="form-grid">
              <label className="field">
                <span>Password awal</span>
                <input
                  type="text"
                  value={form.password}
                  onChange={(e) => setForm((p) => ({ ...p, password: e.target.value }))}
                  placeholder="Minimal 6 karakter"
                  required
                />
              </label>

              <label className="field">
                <span>Nomor HP</span>
                <input
                  value={form.phone}
                  onChange={(e) => setForm((p) => ({ ...p, phone: e.target.value }))}
                />
              </label>
            </div>

            <label className="field">
              <span>Peran</span>
              <select
                value={form.role}
                onChange={(e) => setForm((p) => ({ ...p, role: e.target.value }))}
              >
                {peranBolehDibuat.map((p) => (
                  <option key={p} value={p}>
                    {INFO_PERAN[p]?.ikon} {jabatanPeran(p)}
                  </option>
                ))}
              </select>
              <span className="tiny muted">{INFO_PERAN[form.role]?.deskripsi}</span>
            </label>

            <button type="submit" className="btn btn-block" disabled={simpan}>
              {simpan ? <span className="spinner" /> : "Buat akun"}
            </button>
          </form>
        </Modal>
      )}

      {resetTarget && (
        <Modal
          judul={`Reset password ${resetTarget.name}`}
          deskripsi="Sesi login akun ini akan diputus setelah password diganti."
          onClose={() => setResetTarget(null)}
        >
          <form className="stack gap-16" onSubmit={gantiPassword}>
            <label className="field">
              <span>Password baru</span>
              <input
                value={passwordBaru}
                onChange={(e) => setPasswordBaru(e.target.value)}
                placeholder="Minimal 6 karakter"
                required
              />
            </label>
            <button type="submit" className="btn btn-block" disabled={simpan}>
              {simpan ? <span className="spinner" /> : "Simpan password"}
            </button>
          </form>
        </Modal>
      )}
    </>
  );
};

export default ManagerStaff;
