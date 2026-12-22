import React from "react";
import OrdersBrowser from "../../components/OrdersBrowser";
import { DashboardHeader } from "../../layouts/DashboardLayout";

const ManagerOrders = () => (
  <>
    <DashboardHeader
      judul="Semua pesanan"
      deskripsi="Manager bisa memajukan status dan membatalkan pesanan pada tahap mana pun."
    />
    <div className="dash-body">
      <OrdersBrowser statusAwal="all" />
    </div>
  </>
);

export default ManagerOrders;
