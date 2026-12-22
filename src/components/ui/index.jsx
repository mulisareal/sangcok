import React from "react";
import { LABEL_BAYAR, LABEL_STATUS, rupiah } from "../../utils/format";

/* ---------------------------------------------------- kartu statistik */
export const StatCard = ({
  icon,
  label,
  value,
  foot,
  tone = "brand",
  delta,
}) => (
  <div className={`stat tone-${tone}`}>
    {icon && <div className="stat-icon">{icon}</div>}
    <div className="stat-label">{label}</div>
    <div className="row gap-8 wrap">
      <div className="stat-value">{value}</div>
      {delta !== undefined && delta !== null && (
        <span className={`delta ${delta >= 0 ? "up" : "down"}`}>
          {delta >= 0 ? "▲" : "▼"} {Math.abs(delta)}%
        </span>
      )}
    </div>
    {foot && <div className="stat-foot">{foot}</div>}
  </div>
);

/* ------------------------------------------------------------ badge */
export const StatusBadge = ({ status }) => (
  <span className={`badge badge-${status}`}>
    {LABEL_STATUS[status] ?? status}
  </span>
);

export const PaymentBadge = ({ status }) => (
  <span className={`badge badge-${status}`}>
    {LABEL_BAYAR[status] ?? status}
  </span>
);

export const StockBadge = ({ status }) => (
  <span className={`badge badge-${status}`}>
    {status === "aman" ? "Stok aman" : status === "menipis" ? "Stok menipis" : "Habis"}
  </span>
);

/* ------------------------------------------------------- empty state */
export const EmptyState = ({ emoji = "🍽️", judul, pesan, aksi }) => (
  <div className="empty">
    <div className="emoji">{emoji}</div>
    <h3>{judul}</h3>
    {pesan && <p>{pesan}</p>}
    {aksi && <div className="mt-16">{aksi}</div>}
  </div>
);

/* ------------------------------------------------------------ loader */
export const Loading = ({ pesan = "Memuat data..." }) => (
  <div className="empty">
    <div className="emoji">⏳</div>
    <p>{pesan}</p>
  </div>
);

export const SkeletonGrid = ({ jumlah = 8, tinggi = 240 }) => (
  <div className="product-grid">
    {Array.from({ length: jumlah }).map((_, i) => (
      <div key={i} className="skeleton" style={{ height: tinggi }} />
    ))}
  </div>
);

/* ------------------------------------------------------------- modal */
export const Modal = ({ judul, deskripsi, onClose, children, lebar = false }) => (
  <div className="modal-backdrop" onClick={onClose}>
    <div
      className={`modal${lebar ? " wide" : ""}`}
      onClick={(e) => e.stopPropagation()}
    >
      <div className="modal-head">
        <div>
          <h3>{judul}</h3>
          {deskripsi && <p className="muted small mt-8">{deskripsi}</p>}
        </div>
        <button type="button" className="close-btn" onClick={onClose}>
          ×
        </button>
      </div>
      {children}
    </div>
  </div>
);

/* -------------------------------------------------- grafik batang SVG */
export const BarChart = ({ data = [], tinggi = 190 }) => {
  const maks = Math.max(...data.map((d) => d.omzet), 1);

  return (
    <div className="row gap-12" style={{ alignItems: "flex-end", height: tinggi }}>
      {data.map((d) => {
        const persen = Math.round((d.omzet / maks) * 100);
        return (
          <div
            key={d.tanggal ?? d.label}
            className="stack"
            style={{ flex: 1, height: "100%", justifyContent: "flex-end", gap: 8 }}
            title={`${d.label}: ${rupiah(d.omzet)} dari ${d.jumlah_order ?? d.jumlah ?? 0} order`}
          >
            <div className="tiny center bold" style={{ color: "var(--muted)" }}>
              {d.omzet > 0 ? Math.round(d.omzet / 1000) + "rb" : ""}
            </div>
            <div
              style={{
                height: `${Math.max(persen, 3)}%`,
                borderRadius: "10px 10px 4px 4px",
                background:
                  persen === 100
                    ? "linear-gradient(180deg, #f2622a, #ff9a3c)"
                    : "linear-gradient(180deg, #fbc9ab, #f7a877)",
                transition: "height .3s ease",
              }}
            />
            <div className="tiny center muted">{d.label}</div>
          </div>
        );
      })}
    </div>
  );
};

/* ---------------------------------------------------- grafik donat SVG */
export const DonutChart = ({ data = [], ukuran = 168 }) => {
  const total = data.reduce((sum, d) => sum + d.nilai, 0);
  const jari = ukuran / 2 - 16;
  const keliling = 2 * Math.PI * jari;
  let offset = 0;

  return (
    <div className="row gap-24 wrap">
      <svg width={ukuran} height={ukuran} viewBox={`0 0 ${ukuran} ${ukuran}`}>
        <g transform={`rotate(-90 ${ukuran / 2} ${ukuran / 2})`}>
          <circle
            cx={ukuran / 2}
            cy={ukuran / 2}
            r={jari}
            fill="none"
            stroke="#f4ece7"
            strokeWidth="18"
          />
          {total > 0 &&
            data.map((d) => {
              const panjang = (d.nilai / total) * keliling;
              const lingkaran = (
                <circle
                  key={d.label}
                  cx={ukuran / 2}
                  cy={ukuran / 2}
                  r={jari}
                  fill="none"
                  stroke={d.warna}
                  strokeWidth="18"
                  strokeDasharray={`${panjang} ${keliling - panjang}`}
                  strokeDashoffset={-offset}
                  strokeLinecap="butt"
                />
              );
              offset += panjang;
              return lingkaran;
            })}
        </g>
        <text
          x="50%"
          y="47%"
          textAnchor="middle"
          fontSize="22"
          fontWeight="700"
          fill="#241a14"
        >
          {total}
        </text>
        <text x="50%" y="60%" textAnchor="middle" fontSize="11" fill="#8b7566">
          pesanan
        </text>
      </svg>

      <div className="stack gap-8" style={{ flex: 1, minWidth: 150 }}>
        {data.map((d) => (
          <div key={d.label} className="row between gap-12">
            <span className="row gap-8 small">
              <i
                style={{
                  width: 10,
                  height: 10,
                  borderRadius: 3,
                  background: d.warna,
                  display: "inline-block",
                }}
              />
              {d.label}
            </span>
            <span className="small bold">{d.nilai}</span>
          </div>
        ))}
      </div>
    </div>
  );
};

/* ----------------------------------------------------- baris progres */
export const BarRow = ({ label, nilai, maks, keterangan }) => (
  <div className="bar-row">
    <span className="bold" style={{ overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" }}>
      {label}
    </span>
    <span className="bar-track">
      <span
        className="bar-fill"
        style={{ width: `${maks > 0 ? Math.max((nilai / maks) * 100, 4) : 0}%` }}
      />
    </span>
    <span className="right muted">{keterangan ?? nilai}</span>
  </div>
);

/* ------------------------------------------------------------ toast */
export const ToastStack = ({ toasts }) => (
  <div className="toast-wrap">
    {toasts.map((t) => (
      <div key={t.id} className={`toast ${t.tipe}`}>
        {t.pesan}
      </div>
    ))}
  </div>
);
