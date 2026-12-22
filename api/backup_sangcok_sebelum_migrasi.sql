-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: localhost    Database: sangcok
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `detail_transaksi`
--

DROP TABLE IF EXISTS `detail_transaksi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `detail_transaksi` (
  `id_detail` int(11) NOT NULL AUTO_INCREMENT,
  `id_transaksi` int(11) NOT NULL,
  `id_produk` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL,
  `harga_satuan` decimal(12,2) NOT NULL,
  `subtotal` decimal(14,2) GENERATED ALWAYS AS (`jumlah` * `harga_satuan`) STORED,
  PRIMARY KEY (`id_detail`),
  UNIQUE KEY `uq_detail_item` (`id_transaksi`,`id_produk`),
  KEY `idx_detail_produk` (`id_produk`),
  CONSTRAINT `fk_detail_produk` FOREIGN KEY (`id_produk`) REFERENCES `produk` (`id_produk`) ON UPDATE CASCADE,
  CONSTRAINT `fk_detail_transaksi` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi` (`id_transaksi`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_detail_jumlah` CHECK (`jumlah` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `detail_transaksi`
--

LOCK TABLES `detail_transaksi` WRITE;
/*!40000 ALTER TABLE `detail_transaksi` DISABLE KEYS */;
INSERT INTO `detail_transaksi` VALUES (1,1,1,2,22000.00,44000.00),(2,1,6,1,25000.00,25000.00),(3,2,11,1,60000.00,60000.00),(4,2,8,2,21000.00,42000.00),(5,3,5,3,18000.00,54000.00),(6,3,2,1,22000.00,22000.00),(7,4,12,1,95000.00,95000.00),(8,5,3,2,24000.00,48000.00),(9,5,7,1,23000.00,23000.00),(10,5,10,1,23000.00,23000.00),(11,6,9,2,24000.00,48000.00),(12,6,1,1,22000.00,22000.00),(13,7,11,2,60000.00,120000.00),(14,7,4,1,23000.00,23000.00),(15,8,6,1,25000.00,25000.00),(16,8,8,1,21000.00,21000.00);
/*!40000 ALTER TABLE `detail_transaksi` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_kurangi_stok
AFTER INSERT ON detail_transaksi
FOR EACH ROW
    UPDATE produk SET stok = stok - NEW.jumlah
    WHERE id_produk = NEW.id_produk */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_tambah_total
AFTER INSERT ON detail_transaksi
FOR EACH ROW
    UPDATE transaksi SET total_bayar = total_bayar + (NEW.jumlah * NEW.harga_satuan)
    WHERE id_transaksi = NEW.id_transaksi */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `kategori`
--

DROP TABLE IF EXISTS `kategori`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_kategori`),
  UNIQUE KEY `uq_kategori_nama` (`nama_kategori`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kategori`
--

LOCK TABLES `kategori` WRITE;
/*!40000 ALTER TABLE `kategori` DISABLE KEYS */;
INSERT INTO `kategori` VALUES (1,'Rasa Manis','Keripik pisang dengan lapisan manis: coklat, susu, karamel, buah'),(2,'Rasa Gurih','Keripik pisang asin dan gurih: original, keju, jagung bakar'),(3,'Rasa Pedas','Keripik pisang pedas: balado, daun jeruk, barbeque'),(4,'Paket Bundling','Paket isi beberapa rasa sekaligus, cocok untuk oleh-oleh');
/*!40000 ALTER TABLE `kategori` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `log_login`
--

DROP TABLE IF EXISTS `log_login`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `log_login` (
  `id_log` int(11) NOT NULL AUTO_INCREMENT,
  `id_pengguna` int(11) NOT NULL,
  `waktu_login` datetime NOT NULL DEFAULT current_timestamp(),
  `ip_address` varchar(45) DEFAULT NULL,
  `status_login` enum('berhasil','gagal') NOT NULL,
  PRIMARY KEY (`id_log`),
  KEY `idx_log_pengguna` (`id_pengguna`),
  CONSTRAINT `fk_log_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `log_login`
--

LOCK TABLES `log_login` WRITE;
/*!40000 ALTER TABLE `log_login` DISABLE KEYS */;
INSERT INTO `log_login` VALUES (1,2,'2026-06-10 09:05:00','182.253.14.21','berhasil'),(2,3,'2026-06-18 13:30:00','114.79.55.100','berhasil'),(3,4,'2026-07-05 09:58:00','36.72.110.9','berhasil'),(4,2,'2026-07-14 16:15:00','182.253.14.21','berhasil'),(5,5,'2026-07-23 08:40:00','103.10.66.4','gagal'),(6,5,'2026-07-23 08:42:00','103.10.66.4','berhasil'),(7,6,'2026-08-08 19:00:00','125.160.20.77','berhasil'),(8,3,'2026-08-16 11:25:00','114.79.55.100','berhasil'),(9,4,'2026-08-22 19:50:00','36.72.110.9','berhasil'),(10,1,'2026-08-25 07:45:00','192.168.1.10','berhasil');
/*!40000 ALTER TABLE `log_login` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `menus`
--

DROP TABLE IF EXISTS `menus`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `menus` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `category` varchar(50) NOT NULL,
  `price` int(11) NOT NULL,
  `description` text DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `menus`
--

LOCK TABLES `menus` WRITE;
/*!40000 ALTER TABLE `menus` DISABLE KEYS */;
INSERT INTO `menus` VALUES (1,'Greek salad','Salad',12000,'Menu salad favorit pelanggan.','menu_1.png'),(2,'Veg salad','Salad',18000,'Menu salad vegan yang sehat.','menu_2.png'),(3,'Clover Salad','Salad',16000,'Salad dengan bahan segar.','menu_3.png'),(4,'Chicken Salad','Salad',24000,'Salad kombinasi ayam dan sayur.','menu_4.png'),(5,'Lasagna Rolls','Rolls',14000,'Rolls dengan isian lasagna.','menu_5.png'),(6,'Peri Peri Rolls','Rolls',12000,'Rolls pedas dengan rasa khas.','menu_6.png');
/*!40000 ALTER TABLE `menus` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_items`
--

DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `menu_id` int(11) NOT NULL,
  `menu_name` varchar(100) NOT NULL,
  `qty` int(11) NOT NULL,
  `price` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_items`
--

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
INSERT INTO `order_items` VALUES (1,1,1,'Greek salad',1,12000),(2,2,2,'Veg salad',3,18000),(3,3,2,'Veg salad',1,18000),(4,3,3,'Clover Salad',2,16000),(5,3,4,'Chicken Salad',1,24000);
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `address` text NOT NULL,
  `payment_method` varchar(50) NOT NULL,
  `total_price` int(11) NOT NULL,
  `status_order` varchar(30) DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
INSERT INTO `orders` VALUES (1,1,'Admin Sangcok','08123456789','Jl. Test Sangcok','cash_on_delivery',12000,'pending','2026-09-02 08:50:22'),(2,1,'Admin Sangcok','0895380143158','ADA','e_wallet',54000,'pending','2026-09-02 08:52:24'),(3,1,'Admin Sangcok','0895380143158','ADA','cash_on_delivery',74000,'pending','2026-09-02 08:57:39');
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pembayaran`
--

DROP TABLE IF EXISTS `pembayaran`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pembayaran` (
  `id_pembayaran` int(11) NOT NULL AUTO_INCREMENT,
  `id_transaksi` int(11) NOT NULL,
  `metode_bayar` enum('transfer_bank','e_wallet','qris','cod') NOT NULL,
  `jumlah_bayar` decimal(12,2) NOT NULL,
  `tanggal_bayar` datetime DEFAULT NULL,
  `status_bayar` enum('belum_bayar','lunas','gagal') NOT NULL DEFAULT 'belum_bayar',
  PRIMARY KEY (`id_pembayaran`),
  UNIQUE KEY `uq_pembayaran_transaksi` (`id_transaksi`),
  CONSTRAINT `fk_pembayaran_transaksi` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi` (`id_transaksi`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pembayaran`
--

LOCK TABLES `pembayaran` WRITE;
/*!40000 ALTER TABLE `pembayaran` DISABLE KEYS */;
INSERT INTO `pembayaran` VALUES (1,1,'transfer_bank',84000.00,'2026-06-10 09:35:00','lunas'),(2,2,'qris',122000.00,'2026-06-18 13:58:00','lunas'),(3,3,'e_wallet',94000.00,'2026-07-05 10:25:00','lunas'),(4,4,'transfer_bank',110000.00,'2026-07-14 16:44:00','lunas'),(5,5,'qris',119000.00,'2026-07-23 09:10:00','lunas'),(6,6,'cod',87000.00,'2026-08-08 19:40:00','lunas'),(7,7,'transfer_bank',163000.00,'2026-08-16 12:00:00','lunas'),(8,8,'transfer_bank',64000.00,NULL,'belum_bayar');
/*!40000 ALTER TABLE `pembayaran` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pengguna`
--

DROP TABLE IF EXISTS `pengguna`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pengguna` (
  `id_pengguna` int(11) NOT NULL AUTO_INCREMENT,
  `nama_lengkap` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `no_hp` varchar(20) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `role` enum('pembeli','admin') NOT NULL DEFAULT 'pembeli',
  `status_akun` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `tanggal_daftar` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_pengguna`),
  UNIQUE KEY `uq_pengguna_email` (`email`),
  UNIQUE KEY `uq_pengguna_username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pengguna`
--

LOCK TABLES `pengguna` WRITE;
/*!40000 ALTER TABLE `pengguna` DISABLE KEYS */;
INSERT INTO `pengguna` VALUES (1,'Muulisa Kusuma','admin_sangcok','admin@sangcok.id','admin','081234567890','Jl. Pisang Raya No. 1, Bandar Lampung','admin','aktif','2026-05-02 08:00:00'),(2,'Nadia Puspita','nadiapus','nadia@gmail.com','efaafd2c613374435551ab84f380c7e426d4beed2584c87fc9825fa86d2ac44c','081298765432','Jl. Kenanga No. 12, Jakarta Selatan','pembeli','aktif','2026-05-15 09:30:00'),(3,'Rian Hidayat','rianhdy','rian@gmail.com','4fc0fd566fc8f835d3b92d7f9788dc04bd279076887061fbd06be84b17c00296','085711223344','Jl. Diponegoro No. 30, Semarang','pembeli','aktif','2026-05-24 14:10:00'),(4,'Melati Kusuma','melatik','melati@yahoo.com','a73a57e9a7717fe3255286846388156ee9d1ce8207901e2037631c387b655303','087855667788','Jl. Melati No. 7, Surabaya','pembeli','aktif','2026-06-06 11:45:00'),(5,'Fajar Nugroho','fajarng','fajar@gmail.com','f14bfc3957cc08992e42f28e0167ffc65bac0633c69f1aaf0d378dcacfdd9114','089612345678','Jl. Sudirman No. 45, Yogyakarta','pembeli','aktif','2026-06-20 16:20:00'),(6,'Anisa Rahma','anisarhm','anisa@gmail.com','069e4d8d486205f7ac250d210bb31065804e811ee4520578f8b5b916b2f7a2e0','082199887766','Jl. Cendrawasih No. 3, Makassar','pembeli','aktif','2026-07-08 10:05:00');
/*!40000 ALTER TABLE `pengguna` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `produk`
--

DROP TABLE IF EXISTS `produk`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `produk` (
  `id_produk` int(11) NOT NULL AUTO_INCREMENT,
  `id_kategori` int(11) NOT NULL,
  `nama_produk` varchar(120) NOT NULL,
  `varian_rasa` varchar(50) DEFAULT NULL,
  `berat_gram` int(11) NOT NULL DEFAULT 250,
  `deskripsi` text DEFAULT NULL,
  `harga` decimal(12,2) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `tanggal_input` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_produk`),
  KEY `idx_produk_kategori` (`id_kategori`),
  CONSTRAINT `fk_produk_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE,
  CONSTRAINT `chk_produk_harga` CHECK (`harga` >= 0),
  CONSTRAINT `chk_produk_stok` CHECK (`stok` >= 0)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `produk`
--

LOCK TABLES `produk` WRITE;
/*!40000 ALTER TABLE `produk` DISABLE KEYS */;
INSERT INTO `produk` VALUES (1,1,'Keripik Pisang Coklat','Coklat',250,'Pisang kepok pilihan dilapis coklat premium',22000.00,120,'2026-08-26 15:44:02'),(2,1,'Keripik Pisang Susu','Susu',250,'Manis lembut dengan taburan susu bubuk',22000.00,95,'2026-08-26 15:44:02'),(3,1,'Keripik Pisang Karamel','Karamel',250,'Karamel gula aren, renyah dan legit',24000.00,60,'2026-08-26 15:44:02'),(4,1,'Keripik Pisang Strawberry','Strawberry',250,'Rasa buah strawberry, favorit anak-anak',23000.00,45,'2026-08-26 15:44:02'),(5,2,'Keripik Pisang Original Asin','Original Asin',250,'Rasa asli pisang, gurih tanpa tambahan perasa',18000.00,150,'2026-08-26 15:44:02'),(6,2,'Keripik Pisang Keju','Keju',250,'Taburan keju cheddar asli',25000.00,80,'2026-08-26 15:44:02'),(7,2,'Keripik Pisang Jagung Bakar','Jagung Bakar',250,'Gurih manis khas jagung bakar',23000.00,55,'2026-08-26 15:44:02'),(8,3,'Keripik Pisang Balado','Balado',250,'Pedas balado khas Sumatera',21000.00,100,'2026-08-26 15:44:02'),(9,3,'Keripik Pisang Pedas Daun Jeruk','Pedas Daun Jeruk',250,'Pedas wangi dengan irisan daun jeruk',24000.00,35,'2026-08-26 15:44:02'),(10,3,'Keripik Pisang Barbeque','Barbeque',250,'Pedas asap ala barbeque',23000.00,18,'2026-08-26 15:44:02'),(11,4,'Paket Hemat 3 Rasa','Campur 3 Rasa',750,'Isi 3 bungkus rasa pilihan, lebih hemat',60000.00,25,'2026-08-26 15:44:02'),(12,4,'Paket Oleh-oleh 5 Rasa','Campur 5 Rasa',1250,'Isi 5 bungkus dalam kardus, siap jadi oleh-oleh',95000.00,8,'2026-08-26 15:44:02');
/*!40000 ALTER TABLE `produk` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `transaksi`
--

DROP TABLE IF EXISTS `transaksi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `transaksi` (
  `id_transaksi` int(11) NOT NULL AUTO_INCREMENT,
  `kode_transaksi` varchar(25) NOT NULL,
  `id_pengguna` int(11) NOT NULL,
  `tanggal_transaksi` datetime NOT NULL DEFAULT current_timestamp(),
  `alamat_kirim` text NOT NULL,
  `ongkir` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_bayar` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status_transaksi` enum('menunggu_pembayaran','diproses','dikirim','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu_pembayaran',
  PRIMARY KEY (`id_transaksi`),
  UNIQUE KEY `uq_transaksi_kode` (`kode_transaksi`),
  KEY `idx_transaksi_pengguna` (`id_pengguna`),
  CONSTRAINT `fk_transaksi_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `transaksi`
--

LOCK TABLES `transaksi` WRITE;
/*!40000 ALTER TABLE `transaksi` DISABLE KEYS */;
INSERT INTO `transaksi` VALUES (1,'SNG-20260610-001',2,'2026-06-10 09:20:00','Jl. Kenanga No. 12, Jakarta Selatan',15000.00,84000.00,'selesai'),(2,'SNG-20260618-002',3,'2026-06-18 13:45:00','Jl. Diponegoro No. 30, Semarang',20000.00,122000.00,'selesai'),(3,'SNG-20260705-003',4,'2026-07-05 10:10:00','Jl. Melati No. 7, Surabaya',18000.00,94000.00,'selesai'),(4,'SNG-20260714-004',2,'2026-07-14 16:30:00','Jl. Kenanga No. 12, Jakarta Selatan',15000.00,110000.00,'selesai'),(5,'SNG-20260723-005',5,'2026-07-23 08:55:00','Jl. Sudirman No. 45, Yogyakarta',25000.00,119000.00,'dikirim'),(6,'SNG-20260808-006',6,'2026-08-08 19:15:00','Jl. Cendrawasih No. 3, Makassar',17000.00,87000.00,'selesai'),(7,'SNG-20260816-007',3,'2026-08-16 11:40:00','Jl. Diponegoro No. 30, Semarang',20000.00,163000.00,'diproses'),(8,'SNG-20260822-008',4,'2026-08-22 20:05:00','Jl. Melati No. 7, Surabaya',18000.00,64000.00,'menunggu_pembayaran');
/*!40000 ALTER TABLE `transaksi` ENABLE KEYS */;
UNLOCK TABLES;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_unicode_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER trg_transaksi_baru
BEFORE INSERT ON transaksi
FOR EACH ROW
    SET NEW.total_bayar = NEW.ongkir */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `NAME` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `PASSWORD` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Admin Sangcok','admin@sangcok.id','$2y$10$rQ5EGy.p7AVlMgamvVqv0eRNPA.LPjDGN2nshVDd0nWMFUrDUUxZ6',NULL,'2026-09-02 08:43:40');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `v_riwayat_transaksi`
--

DROP TABLE IF EXISTS `v_riwayat_transaksi`;
/*!50001 DROP VIEW IF EXISTS `v_riwayat_transaksi`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_riwayat_transaksi` AS SELECT
 1 AS `id_transaksi`,
  1 AS `kode_transaksi`,
  1 AS `nama_pembeli`,
  1 AS `email`,
  1 AS `tanggal_transaksi`,
  1 AS `jenis_barang`,
  1 AS `total_qty`,
  1 AS `total_bayar`,
  1 AS `status_transaksi`,
  1 AS `metode_bayar`,
  1 AS `status_bayar` */;
SET character_set_client = @saved_cs_client;

--
-- Dumping routines for database 'sangcok'
--

--
-- Final view structure for view `v_riwayat_transaksi`
--

/*!50001 DROP VIEW IF EXISTS `v_riwayat_transaksi`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_unicode_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `v_riwayat_transaksi` AS select `t`.`id_transaksi` AS `id_transaksi`,`t`.`kode_transaksi` AS `kode_transaksi`,`u`.`nama_lengkap` AS `nama_pembeli`,`u`.`email` AS `email`,`t`.`tanggal_transaksi` AS `tanggal_transaksi`,count(`d`.`id_detail`) AS `jenis_barang`,coalesce(sum(`d`.`jumlah`),0) AS `total_qty`,`t`.`total_bayar` AS `total_bayar`,`t`.`status_transaksi` AS `status_transaksi`,`p`.`metode_bayar` AS `metode_bayar`,`p`.`status_bayar` AS `status_bayar` from (((`transaksi` `t` join `pengguna` `u` on(`u`.`id_pengguna` = `t`.`id_pengguna`)) left join `detail_transaksi` `d` on(`d`.`id_transaksi` = `t`.`id_transaksi`)) left join `pembayaran` `p` on(`p`.`id_transaksi` = `t`.`id_transaksi`)) group by `t`.`id_transaksi`,`t`.`kode_transaksi`,`u`.`nama_lengkap`,`u`.`email`,`t`.`tanggal_transaksi`,`t`.`total_bayar`,`t`.`status_transaksi`,`p`.`metode_bayar`,`p`.`status_bayar` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-09-09 15:23:24
