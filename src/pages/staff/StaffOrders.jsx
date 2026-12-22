import React from "react";
import OrdersBrowser from "../../components/OrdersBrowser";
import { DashboardHeader } from "../../layouts/DashboardLayout";

const StaffOrders = () => (
  <>
    <DashboardHeader
      judul="Antrian pesanan"
      deskripsi="Tekan tombol aksi di kolom kanan untuk memajukan status pesanan."
    />
    <div className="dash-body">
      <OrdersBrowser statusAwal="aktif" />
    </div>
  </>
);

export default StaffOrders;
