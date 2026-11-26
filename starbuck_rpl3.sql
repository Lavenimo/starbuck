-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 26, 2026 at 10:28 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.1.25

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `starbuck_rpl3`
--

-- --------------------------------------------------------

--
-- Table structure for table `detail_transaksi`
--

CREATE TABLE `detail_transaksi` (
  `id_detail_transaksi` int(11) NOT NULL,
  `id_kasir` int(11) DEFAULT NULL,
  `id_produk` int(11) DEFAULT NULL,
  `id_nota` varchar(50) DEFAULT NULL,
  `id_transaksi` int(11) DEFAULT NULL,
  `kategori` varchar(50) DEFAULT NULL,
  `kuantitas` int(11) DEFAULT NULL,
  `kuantitas_harga` decimal(12,2) DEFAULT NULL,
  `harga` decimal(12,2) DEFAULT NULL,
  `nama_produk` varchar(150) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `detail_transaksi`
--

INSERT INTO `detail_transaksi` (`id_detail_transaksi`, `id_kasir`, `id_produk`, `id_nota`, `id_transaksi`, `kategori`, `kuantitas`, `kuantitas_harga`, `harga`, `nama_produk`) VALUES
(1, NULL, 7, NULL, 1, NULL, NULL, NULL, 27000.00, 'Americano'),
(2, NULL, 2, NULL, 2, NULL, NULL, NULL, 12465.00, 'Oat Milk'),
(3, NULL, 6, NULL, 3, NULL, NULL, NULL, 30000.00, 'Matcha Latte'),
(4, 1004, 2, NULL, 4, NULL, NULL, NULL, 12465.00, 'Oat Milk'),
(5, 1005, 6, NULL, 5, NULL, NULL, NULL, 30000.00, 'Matcha Latte'),
(6, 1005, 5, NULL, 5, NULL, NULL, NULL, 57876.00, 'Tall Pike Place Roast'),
(7, 1005, 2, NULL, 5, NULL, NULL, NULL, 12465.00, 'Oat Milk'),
(8, 1005, 4, NULL, 6, NULL, NULL, NULL, 14246.00, 'Extra Shot');

-- --------------------------------------------------------

--
-- Table structure for table `kasir`
--

CREATE TABLE `kasir` (
  `id_kasir` int(11) NOT NULL,
  `nama_kasir` varchar(50) DEFAULT NULL,
  `no_telp` varchar(20) DEFAULT NULL,
  `alamat` varchar(50) DEFAULT NULL,
  `email` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kasir`
--

INSERT INTO `kasir` (`id_kasir`, `nama_kasir`, `no_telp`, `alamat`, `email`) VALUES
(1002, 'Olivia', '08912313131231', 'Jalan Bypass Ngurah Rai', 'Oliv@gmail.com'),
(1003, 'Dilla', '08912313131232', 'Jalan Pulau Sailus', 'dilla21@gmail.com'),
(1004, 'Nitha', '08912313131233', 'Jalan Taman Pancing', 'nit24@yahoo.com'),
(1005, 'Ade', '08912313131234', 'Jalan Danau Tempe', 'ade788@email.com'),
(1006, 'Magnum', '08912313131235', 'Jalan Monang Maning', 'mag@gmail.com');

-- --------------------------------------------------------

--
-- Table structure for table `produk`
--

CREATE TABLE `produk` (
  `id_produk` int(11) NOT NULL,
  `nama_produk` varchar(50) DEFAULT NULL,
  `harga` decimal(12,0) DEFAULT NULL,
  `gambar` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `produk`
--

INSERT INTO `produk` (`id_produk`, `nama_produk`, `harga`, `gambar`) VALUES
(1, 'Venti Mocha Latte', 123765, 'prod_20261118_045759_c6945125.jpg'),
(2, 'Oat Milk', 12465, 'prod_20261118_045652_9447e292.jpg'),
(3, 'Grande Caramel Macchiato', 105957, 'prod_20261118_045602_a110e411.png'),
(4, 'Extra Shot', 14246, 'prod_20261118_045524_2047b0bd.jpg'),
(5, 'Tall Pike Place Roast', 57876, 'prod_20261118_045426_937e430c.jpg'),
(6, 'Matcha Latte', 30000, 'prod_20261118_043120_ca1ec62f.jpg'),
(7, 'Americano', 27000, 'prod_20261118_042955_dc910c1e.jpg');

-- --------------------------------------------------------

--
-- Table structure for table `transaksi`
--

CREATE TABLE `transaksi` (
  `id_transaksi` int(11) NOT NULL,
  `nama_produk` varchar(255) DEFAULT NULL,
  `harga` decimal(12,0) DEFAULT NULL,
  `jumlah` int(11) DEFAULT NULL,
  `subtotal` decimal(12,0) DEFAULT NULL,
  `pajak` decimal(12,0) DEFAULT NULL,
  `total` decimal(12,0) DEFAULT NULL,
  `tanggal` date DEFAULT NULL,
  `waktu` time DEFAULT NULL,
  `nama_kasir` varchar(100) DEFAULT NULL,
  `id_kasir` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `transaksi`
--

INSERT INTO `transaksi` (`id_transaksi`, `nama_produk`, `harga`, `jumlah`, `subtotal`, `pajak`, `total`, `tanggal`, `waktu`, `nama_kasir`, `id_kasir`) VALUES
(1, 'Americano', 27000, 2, 54000, 5400, 59400, '2026-11-16', '17:19:40', NULL, NULL),
(2, 'Oat Milk', 12465, 9, 112185, 11219, 123404, '2026-11-16', '17:24:50', NULL, NULL),
(3, 'Matcha Latte', 30000, 1, 30000, 3000, 33000, '2026-11-16', '17:38:01', NULL, NULL),
(4, 'Oat Milk', 12465, 2, 24930, 2493, 27423, '2026-11-18', '04:58:21', 'Nitha', 1004),
(5, 'Matcha Latte (1), Tall Pike Place Roast (1), Oat Milk (2)', 30000, 4, 112806, 11281, 124087, '2026-11-23', '08:18:00', 'Ade', 1005),
(6, 'Extra Shot', 14246, 1, 14246, 1425, 15671, '2026-11-26', '08:31:02', 'Ade', 1005);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `detail_transaksi`
--
ALTER TABLE `detail_transaksi`
  ADD PRIMARY KEY (`id_detail_transaksi`),
  ADD KEY `fk_detail_kasir` (`id_kasir`),
  ADD KEY `id_produk` (`id_produk`),
  ADD KEY `id_transaksi` (`id_transaksi`);

--
-- Indexes for table `kasir`
--
ALTER TABLE `kasir`
  ADD PRIMARY KEY (`id_kasir`);

--
-- Indexes for table `produk`
--
ALTER TABLE `produk`
  ADD PRIMARY KEY (`id_produk`);

--
-- Indexes for table `transaksi`
--
ALTER TABLE `transaksi`
  ADD PRIMARY KEY (`id_transaksi`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `kasir`
--
ALTER TABLE `kasir`
  MODIFY `id_kasir` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1007;

--
-- AUTO_INCREMENT for table `produk`
--
ALTER TABLE `produk`
  MODIFY `id_produk` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `detail_transaksi`
--
ALTER TABLE `detail_transaksi`
  ADD CONSTRAINT `detail_transaksi_ibfk_2` FOREIGN KEY (`id_transaksi`) REFERENCES `transaksi` (`id_transaksi`),
  ADD CONSTRAINT `fk_detail_kasir` FOREIGN KEY (`id_kasir`) REFERENCES `kasir` (`id_kasir`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
