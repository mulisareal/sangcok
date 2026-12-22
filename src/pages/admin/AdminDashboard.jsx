import React, { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { dashboardApi } from "../../api/client";
import { BarRow, EmptyState, Loading, StatCard, StatusBadge } from "../../components/ui";
import { useApp } from "../../context/AppContext";
import { DashboardHeader } from "../../layouts/DashboardLayout";
import { inisial, rupiah, tanggal, tanggalJam } from "../../utils/format";
import { INFO_PERAN, PERAN, jabatanPeran, labelPeran } from "../../utils/peran";

/**
 * Panel admin: melihat kantor sebagai organisasi, bukan sebagai toko.
 * Angka penjualan tetap ada sekilas, tapi fokusnya pada siapa bekerja
 * sebagai apa dan apa yang mereka kerjakan belakangan ini.
 */

const PERAN_KANTOR = [PERAN.ADMIN, PERAN.MANAGER, PERAN.STAFF];

const AdminDashboard = () => {
  const { user, toast } = useApp();
  const [data, setData] = useState(null);
  const [memuat, setMemuat] = useState(true);

  const muat = useCallback(async () => {
    setMemuat(true);
    try {
      setData(await dashboardApi.load());
    } catch (err) {
      toast(err.message, "error");
    } finally {
      setMemuat(false);
    }
  }, [toast]);

  useEffect(() => {
    muat();
  }, [muat]);

  if (memuat || !data) {
    return (
      <>
        <DashboardHeader judul="Ringkasan kantor" />
        <div className="dash-body">
          <Loading />
        </div>
      </>
    );
  }

  const r = data.ringkasan;
  const org = data.organisasi ?? { jumlah_akun: {}, pegawai: [], aktivitas: [] };
  const jumlah = org.jumlah_akun ?? {};
  const pegawai = org.pegawai ?? [];
  const aktivitas = org.aktivitas ?? [];
  const artikel = org.pengetahuan ?? { diajukan: 0, antre: [] };

  const maksBeban = Math.max(...pegawai.map((p) => p.order_ditangani), 1);
  const belumPernahLogin = pegawai.filter((p) => !p.last_login_at).length;

  return (
    <>
      <DashboardHeader
        judul="Ringkasan kantor"
        deskripsi={`Halo ${user?.name}. Kamu masuk sebagai ${jabatanPeran(user?.role)}, wewenang tertinggi di sistem ini.`}
        aksi={
          <button type="button" className="btn btn-sm" onClick={muat}>
            Muat ulang
          </button>
        }
      />

      <div className="dash-body">
        {/* ------------------------------------- susunan orang kantor */}
        <div className="grid grid-4">
          {PERAN_KANTOR.map((peran) => (
            <StatCard
              key={peran}
              icon={INFO_PERAN[peran].ikon}
              tone={INFO_PERAN[peran].warna}
              label={jabatanPeran(peran)}
              value={jumlah[peran] ?? 0}
              foot={INFO_PERAN[peran].deskripsi}
            />
          ))}
          <StatCard
            icon="🙋"
            tone="green"
            label="Customer terdaftar"
            value={jumlah.customer ?? 0}
            foot="Pembeli, login lewat halaman yang sama"
          />
        </div>

        {/* -------------------------------------- kondisi akun & bisnis */}
        <div className="grid grid-4">
          <StatCard
            icon="✅"
            label="Akun kantor aktif"
            value={`${jumlah.pegawai_aktif ?? 0} / ${jumlah.pegawai_total ?? 0}`}
            foot="Yang bisa masuk ke dashboard"
          />
          <StatCard
            icon="🚫"
            tone="red"
            label="Akun nonaktif"
            value={jumlah.nonaktif ?? 0}
            foot="Token login langsung dicabut"
          />
          <StatCard
            icon="🕰️"
            tone="blue"
            label="Belum pernah login"
            value={belumPernahLogin}
            foot="Akun kantor yang masih menganggur"
          />
          <StatCard
            icon="💰"
            tone="purple"
            label="Omzet bulan ini"
            value={rupiah(r.omzet_bulan_ini)}
            foot={`${r.total_order} pesanan sepanjang sejarah toko`}
          />
        </div>

        {/* -------------------------- panduan yang menunggu keputusan */}
        <div className="card">
          <div className="row between gap-12 wrap">
            <div>
              <h2 style={{ fontSize: 18 }}>Panduan menunggu keputusan kamu</h2>
              <p className="small muted mt-8">
                Ditulis tim, tapi hanya kamu yang boleh menentukan apakah panduan ini
                sampai ke customer.
              </p>
            </div>
            <div className="row gap-8 wrap">
              <span className="badge badge-menunggu">{artikel.diajukan ?? 0} menunggu</span>
              <Link className="btn btn-sm btn-outline" to="/admin/pengetahuan">
                Buka pusat pengetahuan
              </Link>
            </div>
          </div>

          {(artikel.antre ?? []).length === 0 ? (
            <p className="small muted mt-16">
              Antrean kosong. {artikel.terbit ?? 0} panduan sedang tayang untuk customer
              dan sudah dibaca {artikel.dibaca ?? 0} kali.
            </p>
          ) : (
            <div className="stack gap-12 mt-16">
              {artikel.antre.map((a) => (
                <Link key={a.id} to="/admin/pengetahuan" className="antrean-baris">
                  <div style={{ minWidth: 240, flex: 1 }}>
                    <div className="row gap-8 wrap">
                      <span>{a.icon}</span>
                      <span className="bold">{a.title}</span>
                    </div>
                    <p className="small muted mt-8" style={{ lineHeight: 1.7 }}>
                      {a.summary}
                    </p>
                    <div className="tiny muted mt-8">
                      {a.category_label} · diajukan {a.author_name}
                      {a.author_role ? ` (${a.author_role})` : ""} ·{" "}
                      {tanggal(a.updated_at)}
                    </div>
                  </div>
                  <span className="btn btn-sm">Putuskan</span>
                </Link>
              ))}
            </div>
          )}
        </div>

        {/* ----------------------------------------------- daftar tim */}
        <div className="card">
          <div className="row between wrap gap-12">
            <div>
              <h2 style={{ fontSize: 18 }}>Susunan tim</h2>
              <p className="small muted mt-8">
                Beban kerja dihitung dari pesanan yang ditangani tiap orang.
              </p>
            </div>
            <Link className="btn btn-sm btn-outline" to="/admin/akun">
              Kelola akun
            </Link>
          </div>

          {pegawai.length === 0 ? (
            <EmptyState
              emoji="👥"
              judul="Belum ada akun kantor"
              pesan="Buat akun manager atau staff lebih dulu lewat halaman Kelola Akun."
            />
          ) : (
            <div className="table-wrap mt-16">
              <table style={{ minWidth: 820 }}>
                <thead>
                  <tr>
                    <th>Nama</th>
                    <th>Jabatan</th>
                    <th>Beban kerja</th>
                    <th>Terakhir login</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  {pegawai.map((p) => (
                    <tr key={p.id}>
                      <td>
                        <div className="row gap-12">
                          <span className="avatar">{inisial(p.name)}</span>
                          <div>
                            <div className="strong">
                              {p.name}
                              {p.id === user?.id && (
                                <span className="tiny muted"> · akun kamu</span>
                              )}
                            </div>
                            <div className="tiny muted">{p.email}</div>
                          </div>
                        </div>
                      </td>

                      <td>
                        <div className="strong small">
                          {INFO_PERAN[p.role]?.ikon} {labelPeran(p.role)}
                        </div>
                        <div className="tiny muted">bergabung {tanggal(p.joined_at)}</div>
                      </td>

                      <td style={{ minWidth: 220 }}>
                        <BarRow
                          label={`${p.order_ditangani} pesanan`}
                          nilai={p.order_ditangani}
                          maks={maksBeban}
                          keterangan={`${p.order_selesai} selesai`}
                        />
                      </td>

                      <td className="small muted">
                        {p.last_login_at ? tanggalJam(p.last_login_at) : "belum pernah"}
                      </td>

                      <td>
                        <span className={`badge badge-${p.is_active ? "aktif" : "nonaktif"}`}>
                          {p.is_active ? "Aktif" : "Nonaktif"}
                        </span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        {/* ------------------------------------------- jejak aktivitas */}
        <div className="card">
          <h2 style={{ fontSize: 18 }}>Aktivitas terakhir tim</h2>
          <p className="small muted mt-8">
            Setiap perubahan status pesanan tercatat lengkap dengan pelakunya.
          </p>

          {aktivitas.length === 0 ? (
            <EmptyState
              emoji="🗒️"
              judul="Belum ada aktivitas"
              pesan="Catatan muncul begitu staff mulai memproses pesanan."
            />
          ) : (
            <div className="stack gap-12 mt-16">
              {aktivitas.map((a) => (
                <div key={a.id} className="row between gap-12 wrap">
                  <div className="row gap-12">
                    <span className="avatar">{inisial(a.by_name)}</span>
                    <div>
                      <div className="small strong">
                        {a.by_name}{" "}
                        <span className="tiny muted">· {labelPeran(a.by_role)}</span>
                      </div>
                      <div className="tiny muted">
                        Pesanan {a.order_code} → {a.status_label}
                        {a.note ? ` · ${a.note}` : ""}
                      </div>
                    </div>
                  </div>

                  <div className="row gap-12">
                    <StatusBadge status={a.status} />
                    <span className="tiny muted">{tanggalJam(a.at)}</span>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>

        {/* -------------------------------------------- pintasan kerja */}
        <div className="card">
          <h2 style={{ fontSize: 18 }}>Pintasan</h2>
          <p className="small muted mt-8">
            Admin boleh membuka semua panel: halaman manager dan halaman staff.
          </p>
          <div className="row gap-8 wrap mt-16">
            <Link className="btn btn-sm btn-outline" to="/admin/akun">
              👥 Kelola akun
            </Link>
            <Link className="btn btn-sm btn-outline" to="/admin/pengetahuan">
              📚 Pusat pengetahuan
            </Link>
            <Link className="btn btn-sm btn-outline" to="/admin/pesanan">
              🧾 Semua pesanan
            </Link>
            <Link className="btn btn-sm btn-outline" to="/admin/produk">
              🍔 Kelola produk
            </Link>
            <Link className="btn btn-sm btn-outline" to="/admin/laporan">
              📊 Laporan penjualan
            </Link>
            <Link className="btn btn-sm btn-outline" to="/manager">
              📈 Panel manager
            </Link>
            <Link className="btn btn-sm btn-outline" to="/staff">
              📋 Panel staff
            </Link>
          </div>
        </div>
      </div>
    </>
  );
};

export default AdminDashboard;
