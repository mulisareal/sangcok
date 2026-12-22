import React from "react";
import { Navigate, Outlet, Route, Routes } from "react-router-dom";
import AuthModal from "./components/AuthModal";
import Footer from "./components/Footer";
import Navbar from "./components/Navbar";
import { EmptyState, ToastStack } from "./components/ui";
import { useApp } from "./context/AppContext";
import DashboardLayout from "./layouts/DashboardLayout";
import Cart from "./pages/Cart";
import Checkout from "./pages/Checkout";
import Home from "./pages/Home";
import Login from "./pages/Login";
import Menu from "./pages/Menu";
import MyOrders from "./pages/MyOrders";
import Pengetahuan from "./pages/Pengetahuan";
import PengetahuanDetail from "./pages/PengetahuanDetail";
import AdminDashboard from "./pages/admin/AdminDashboard";
import PengetahuanKerja from "./pages/kerja/PengetahuanKerja";
import DssPage from "./pages/dss/DssPage";
import EisPage from "./pages/eis/EisPage";
import EsPage from "./pages/es/EsPage";
import MisPage from "./pages/mis/MisPage";
import ManagerDashboard from "./pages/manager/ManagerDashboard";
import ManagerOrders from "./pages/manager/ManagerOrders";
import ManagerProducts from "./pages/manager/ManagerProducts";
import ManagerReports from "./pages/manager/ManagerReports";
import ManagerStaff from "./pages/manager/ManagerStaff";
import StaffDashboard from "./pages/staff/StaffDashboard";
import StaffOrders from "./pages/staff/StaffOrders";
import StaffStock from "./pages/staff/StaffStock";
import ProtectedRoute from "./routes/ProtectedRoute";

/** Kerangka halaman publik: navbar di atas, footer di bawah. */
const PublicLayout = () => (
  <>
    <Navbar />
    <Outlet />
    <Footer />
  </>
);

const App = () => {
  const { toasts } = useApp();

  return (
    <>
      <Routes>
        {/* ------------------------------------------- halaman publik */}
        <Route element={<PublicLayout />}>
          <Route path="/" element={<Home />} />
          <Route path="/menu" element={<Menu />} />
          <Route path="/keranjang" element={<Cart />} />
          <Route path="/pengetahuan" element={<Pengetahuan />} />
          <Route path="/pengetahuan/:slug" element={<PengetahuanDetail />} />
          <Route path="/masuk" element={<Login />} />
          <Route
            path="/checkout"
            element={
              <ProtectedRoute roles={["customer"]}>
                <Checkout />
              </ProtectedRoute>
            }
          />
          <Route
            path="/pesanan"
            element={
              <ProtectedRoute roles={["customer"]}>
                <MyOrders />
              </ProtectedRoute>
            }
          />
        </Route>

        {/* -------------------------------------------- panel staff
            minimal="staff" berarti staff ke atas: staff, manager, admin. */}
        <Route
          path="/staff"
          element={
            <ProtectedRoute minimal="staff">
              <DashboardLayout />
            </ProtectedRoute>
          }
        >
          <Route index element={<StaffDashboard />} />
          <Route path="pesanan" element={<StaffOrders />} />
          <Route path="stok" element={<StaffStock />} />
          <Route path="pengetahuan" element={<PengetahuanKerja />} />
          <Route path="pakar" element={<EsPage />} />
        </Route>

        {/* ------------------------------------------ panel manager
            Admin ikut boleh masuk karena wewenangnya di atas manager. */}
        <Route
          path="/manager"
          element={
            <ProtectedRoute minimal="manager">
              <DashboardLayout />
            </ProtectedRoute>
          }
        >
          <Route index element={<ManagerDashboard />} />
          <Route path="pesanan" element={<ManagerOrders />} />
          <Route path="produk" element={<ManagerProducts />} />
          <Route path="tim" element={<ManagerStaff />} />
          <Route path="pengetahuan" element={<PengetahuanKerja />} />
          <Route path="laporan" element={<ManagerReports />} />
          <Route path="eis" element={<EisPage />} />
          <Route path="mis" element={<MisPage />} />
          <Route path="dss" element={<DssPage />} />
          <Route path="pakar" element={<EsPage />} />
        </Route>

        {/* -------------------------------------------- panel admin
            Halaman kerjanya sebagian sama dengan manager, bedanya admin
            juga boleh mengangkat dan menonaktifkan akun manager. */}
        <Route
          path="/admin"
          element={
            <ProtectedRoute roles={["admin"]}>
              <DashboardLayout />
            </ProtectedRoute>
          }
        >
          <Route index element={<AdminDashboard />} />
          <Route path="akun" element={<ManagerStaff />} />
          <Route path="pengetahuan" element={<PengetahuanKerja />} />
          <Route path="pesanan" element={<ManagerOrders />} />
          <Route path="produk" element={<ManagerProducts />} />
          <Route path="laporan" element={<ManagerReports />} />
          <Route path="eis" element={<EisPage />} />
          <Route path="mis" element={<MisPage />} />
          <Route path="dss" element={<DssPage />} />
          <Route path="pakar" element={<EsPage />} />
        </Route>

        {/* ------------------------------------------------ fallback */}
        <Route
          path="*"
          element={
            <>
              <Navbar />
              <div className="container page">
                <EmptyState
                  emoji="🧭"
                  judul="Halaman tidak ditemukan"
                  pesan="Tautan yang kamu buka tidak ada di sistem Sangcok."
                  aksi={
                    <a className="btn" href="/">
                      Kembali ke beranda
                    </a>
                  }
                />
              </div>
            </>
          }
        />

        <Route path="/order" element={<Navigate to="/checkout" replace />} />
        <Route path="/cart" element={<Navigate to="/keranjang" replace />} />
      </Routes>

      <AuthModal />
      <ToastStack toasts={toasts} />
    </>
  );
};

export default App;
