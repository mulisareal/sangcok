/* eslint-disable react-refresh/only-export-components -- provider dan hook useApp sengaja disatukan */
import React, {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
} from "react";
import { authApi, getToken, setToken } from "../api/client";

const AppContext = createContext(null);

const KUNCI_KERANJANG = "sangcok_cart";

const bacaKeranjang = () => {
  try {
    const isi = JSON.parse(localStorage.getItem(KUNCI_KERANJANG) || "[]");
    return Array.isArray(isi) ? isi : [];
  } catch {
    return [];
  }
};

export const AppProvider = ({ children }) => {
  const [user, setUser] = useState(null);
  const [memuatSesi, setMemuatSesi] = useState(Boolean(getToken()));
  const [cart, setCart] = useState(bacaKeranjang);
  const [toasts, setToasts] = useState([]);
  const [authModal, setAuthModal] = useState(null); // null | "login" | "register"

  /* ------------------------------------------------------- toast */
  const toast = useCallback((pesan, tipe = "info") => {
    const id = Date.now() + Math.random();
    setToasts((prev) => [...prev, { id, pesan, tipe }]);
    setTimeout(() => {
      setToasts((prev) => prev.filter((t) => t.id !== id));
    }, 3200);
  }, []);

  /* --------------------------------------------- pulihkan sesi */
  useEffect(() => {
    if (!getToken()) return;

    authApi
      .me()
      .then((res) => setUser(res.user))
      .catch(() => {
        setToken("");
        setUser(null);
      })
      .finally(() => setMemuatSesi(false));
  }, []);

  /* ------------------------------------------- simpan keranjang */
  useEffect(() => {
    try {
      localStorage.setItem(KUNCI_KERANJANG, JSON.stringify(cart));
    } catch {
      /* diabaikan */
    }
  }, [cart]);

  /* ---------------------------------------------------- auth */
  const login = useCallback(
    async (email, password) => {
      const res = await authApi.login(email, password);
      setToken(res.user.token);
      setUser(res.user);
      toast(`Selamat datang, ${res.user.name}!`, "success");
      return res.user;
    },
    [toast],
  );

  const register = useCallback(
    async (payload) => {
      const res = await authApi.register(payload);
      setToken(res.user.token);
      setUser(res.user);
      toast("Akun berhasil dibuat. Selamat berbelanja!", "success");
      return res.user;
    },
    [toast],
  );

  const logout = useCallback(async () => {
    try {
      await authApi.logout();
    } catch {
      /* token mungkin sudah kedaluwarsa, tetap lanjut keluar */
    }
    setToken("");
    setUser(null);
    toast("Kamu sudah keluar dari akun.");
  }, [toast]);

  const perbaruiUser = useCallback((data) => setUser(data), []);

  /* ------------------------------------------------- keranjang */
  const tambahKeKeranjang = useCallback(
    (produk, jumlah = 1) => {
      setCart((prev) => {
        const ada = prev.find((item) => item.id === produk.id);
        const batas = produk.stock ?? 99;

        if (ada) {
          return prev.map((item) =>
            item.id === produk.id
              ? { ...item, qty: Math.min(item.qty + jumlah, batas) }
              : item,
          );
        }

        return [
          ...prev,
          {
            id: produk.id,
            name: produk.name,
            price: produk.price,
            image: produk.image,
            category: produk.category,
            stock: batas,
            qty: Math.min(jumlah, batas),
          },
        ];
      });
      toast(`${produk.name} masuk keranjang`, "success");
    },
    [toast],
  );

  const ubahJumlah = useCallback((id, selisih) => {
    setCart((prev) =>
      prev
        .map((item) =>
          item.id === id
            ? { ...item, qty: Math.min(Math.max(item.qty + selisih, 0), item.stock ?? 99) }
            : item,
        )
        .filter((item) => item.qty > 0),
    );
  }, []);

  const hapusDariKeranjang = useCallback((id) => {
    setCart((prev) => prev.filter((item) => item.id !== id));
  }, []);

  const kosongkanKeranjang = useCallback(() => setCart([]), []);

  const jumlahItem = useMemo(
    () => cart.reduce((total, item) => total + item.qty, 0),
    [cart],
  );

  const subtotal = useMemo(
    () => cart.reduce((total, item) => total + item.price * item.qty, 0),
    [cart],
  );

  const ongkir = cart.length === 0 ? 0 : subtotal >= 150000 ? 0 : 15000;
  const total = subtotal + ongkir;

  const value = useMemo(
    () => ({
      user,
      memuatSesi,
      login,
      register,
      logout,
      perbaruiUser,
      authModal,
      bukaAuth: (mode = "login") => setAuthModal(mode),
      tutupAuth: () => setAuthModal(null),
      cart,
      tambahKeKeranjang,
      ubahJumlah,
      hapusDariKeranjang,
      kosongkanKeranjang,
      jumlahItem,
      subtotal,
      ongkir,
      total,
      toast,
      toasts,
    }),
    [
      user,
      memuatSesi,
      login,
      register,
      logout,
      perbaruiUser,
      authModal,
      cart,
      tambahKeKeranjang,
      ubahJumlah,
      hapusDariKeranjang,
      kosongkanKeranjang,
      jumlahItem,
      subtotal,
      ongkir,
      total,
      toast,
      toasts,
    ],
  );

  return <AppContext.Provider value={value}>{children}</AppContext.Provider>;
};

export const useApp = () => {
  const ctx = useContext(AppContext);
  if (!ctx) throw new Error("useApp harus dipakai di dalam AppProvider");
  return ctx;
};
