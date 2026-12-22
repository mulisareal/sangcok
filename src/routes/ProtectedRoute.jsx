import React from "react";
import { Navigate, useLocation } from "react-router-dom";
import { useApp } from "../context/AppContext";
import { Loading } from "../components/ui";
import { berandaPeran, punyaWewenang } from "../utils/peran";

/**
 * Membungkus halaman yang butuh login.
 *
 * Dua cara membatasi akses:
 *   roles={["customer"]}   -> hanya peran yang disebut
 *   minimal="manager"      -> peran itu ke atas, jadi admin ikut lolos
 *
 * Ini hanya penjaga tampilan. Pengecekan yang sesungguhnya tetap di server
 * (api/lib/auth.php), karena URL bisa diketik langsung oleh siapa saja.
 */
const ProtectedRoute = ({ roles, minimal, children }) => {
  const { user, memuatSesi } = useApp();
  const location = useLocation();

  if (memuatSesi) {
    return <Loading pesan="Memeriksa sesi login..." />;
  }

  if (!user) {
    return <Navigate to="/masuk" state={{ dari: location.pathname }} replace />;
  }

  const ditolakKarenaRole = roles && !roles.includes(user.role);
  const ditolakKarenaTingkat = minimal && !punyaWewenang(user.role, minimal);

  if (ditolakKarenaRole || ditolakKarenaTingkat) {
    return <Navigate to={berandaPeran(user.role)} replace />;
  }

  return children;
};

export default ProtectedRoute;
