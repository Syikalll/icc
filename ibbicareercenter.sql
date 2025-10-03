-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Oct 02, 2025 at 08:50 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ibbicareercenter`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `jabatan` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lamaran`
--

CREATE TABLE `lamaran` (
  `id` int(11) NOT NULL,
  `pekerjaan_id` int(11) NOT NULL,
  `perusahaan_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `file` varchar(255) NOT NULL,
  `tanggal` datetime DEFAULT current_timestamp(),
  `status` varchar(50) DEFAULT 'Pending',
  `interview_datetime` datetime DEFAULT NULL,
  `interview_info` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `lamaran`
--

INSERT INTO `lamaran` (`id`, `pekerjaan_id`, `perusahaan_id`, `user_id`, `file`, `tanggal`, `status`, `interview_datetime`, `interview_info`) VALUES
(1, 1, 2, 7, '1758289414_861-Article Text-3129-1-10-20230713.pdf', '2025-09-19 20:43:34', 'Pending', NULL, NULL),
(3, 1, 2, 7, '1758294088_861-Article Text-3129-1-10-20230713.pdf', '2025-09-19 22:01:28', 'Diterima', NULL, NULL),
(4, 1, 2, 7, '1758710061_11-Article Text-32-2-10-20170905.pdf', '2025-09-24 17:34:21', 'Diterima', '2025-10-10 23:33:00', 'httpajwekqwakh'),
(5, 3, 2, 7, '1759315045_1758710061_11-Article Text-32-2-10-20170905.pdf', '2025-10-01 17:37:25', 'Diundang', '2025-10-04 14:38:00', 'jl sei deli'),
(6, 1, 2, 7, '1759335256_5222-Article Text-11799-1-10-20241012.pdf', '2025-10-01 23:14:16', 'Pending', NULL, NULL),
(7, 3, 2, 7, '1759335521_1758710061_11-Article Text-32-2-10-20170905.pdf', '2025-10-01 23:18:41', 'Pending', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `mahasiswa`
--

CREATE TABLE `mahasiswa` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `nim` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `no_telepon` varchar(20) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `nama` varchar(150) NOT NULL,
  `tanggal_lahir` date NOT NULL,
  `jurusan` varchar(100) NOT NULL,
  `angkatan` year(4) NOT NULL,
  `status` enum('mahasiswa','alumni') NOT NULL DEFAULT 'mahasiswa',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `mahasiswa`
--

INSERT INTO `mahasiswa` (`id`, `user_id`, `nim`, `email`, `no_telepon`, `alamat`, `nama`, `tanggal_lahir`, `jurusan`, `angkatan`, `status`, `created_at`) VALUES
(1, 6, '20230123', NULL, NULL, NULL, 'Budi Santoso', '2002-05-14', 'Teknik Informatika', '2023', 'mahasiswa', '2025-09-18 05:11:14'),
(2, 7, '20180111', NULL, NULL, NULL, 'Siti Aminah', '1999-09-20', 'Manajemen', '2018', 'alumni', '2025-09-18 05:11:30'),
(3, 10, '201112012003', 'andrian@gmail.com', '0812456587', 'sunggal', 'Andrian', '2003-12-11', 'Manajemen', '2020', 'alumni', '2025-10-01 16:59:56');

-- --------------------------------------------------------

--
-- Table structure for table `pekerjaan`
--

CREATE TABLE `pekerjaan` (
  `ID` int(11) NOT NULL,
  `Perusahaan_ID` int(11) NOT NULL,
  `Pekerjaan` varchar(200) NOT NULL,
  `Deskripsi` text NOT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `lokasi` varchar(200) DEFAULT NULL,
  `gaji` varchar(100) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `gaji_min` int(11) DEFAULT NULL,
  `gaji_max` int(11) DEFAULT NULL,
  `deadline` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pekerjaan`
--

INSERT INTO `pekerjaan` (`ID`, `Perusahaan_ID`, `Pekerjaan`, `Deskripsi`, `gambar`, `lokasi`, `gaji`, `updated_at`, `created_at`, `gaji_min`, `gaji_max`, `deadline`) VALUES
(1, 2, 'Desain Grafis', 'Jagi PSD, AI, AE', NULL, 'Medan', '5000000', '2025-09-18 06:12:44', '2025-09-18 06:12:44', NULL, NULL, NULL),
(2, 2, 'Content Creator', 'bisa capcut dll', 'uploads/pekerjaan/poster_2_20250930_073835_784badfb.jpg', 'Jl. Jalan', NULL, '2025-09-30 05:38:35', '2025-09-30 05:38:35', 2000000, 3500000, '2025-10-03'),
(3, 2, 'staff', 'bisa excel', 'uploads/pekerjaan/poster_2_20251001_123605_bff023d9.png', 'jl sei deli', NULL, '2025-10-01 10:36:05', '2025-10-01 10:36:05', 2000000, 3000000, '2025-10-31');

-- --------------------------------------------------------

--
-- Table structure for table `perusahaan`
--

CREATE TABLE `perusahaan` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `nama_perusahaan` varchar(200) NOT NULL,
  `bidang` varchar(150) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `no_telepon` varchar(20) DEFAULT NULL,
  `email` varchar(150) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `perusahaan`
--

INSERT INTO `perusahaan` (`id`, `user_id`, `nama_perusahaan`, `bidang`, `alamat`, `no_telepon`, `email`, `created_at`) VALUES
(2, 5, 'PT Maju Jaya', 'Teknologi', 'Jl. Sudirman No. 10', '08123456789', 'hrd@majujaya.com', '2025-09-18 05:11:01'),
(4, 9, 'ibbi', 'akademin', 'sei deli', '098823764234', 'ibbi@gmail.com', '2025-10-01 16:51:19');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(100) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `role` enum('admin','perusahaan','mahasiswa','alumni') NOT NULL,
  `related_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `password`, `role`, `related_id`, `created_at`) VALUES
(4, 'admin1', NULL, 'admin123', 'admin', NULL, '2025-09-18 05:10:45'),
(5, NULL, 'hrd@majujaya.com', 'perusahaan123', 'perusahaan', NULL, '2025-09-18 05:11:01'),
(6, '20230123', NULL, NULL, 'mahasiswa', NULL, '2025-09-18 05:11:14'),
(7, '20180111', NULL, '19990920', 'alumni', NULL, '2025-09-18 05:11:29'),
(8, 'admin2', NULL, 'admin1234', 'admin', NULL, '2025-09-21 14:22:18'),
(9, 'ibbi123', 'ibbi@gmail.com', '', 'perusahaan', 4, '2025-10-01 16:51:19'),
(10, '201112012003', 'andrian@gmail.com', '$2y$10$aGhPmWwjitsmev374Bf49.PeJbmcXN6yBhu.GnWCFdwxA7r7WJsqG', 'alumni', 3, '2025-10-01 16:59:56');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `lamaran`
--
ALTER TABLE `lamaran`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pekerjaan_id` (`pekerjaan_id`),
  ADD KEY `perusahaan_id` (`perusahaan_id`);

--
-- Indexes for table `mahasiswa`
--
ALTER TABLE `mahasiswa`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nim` (`nim`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `pekerjaan`
--
ALTER TABLE `pekerjaan`
  ADD PRIMARY KEY (`ID`),
  ADD KEY `Perusahaan_ID` (`Perusahaan_ID`);

--
-- Indexes for table `perusahaan`
--
ALTER TABLE `perusahaan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `lamaran`
--
ALTER TABLE `lamaran`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `mahasiswa`
--
ALTER TABLE `mahasiswa`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `pekerjaan`
--
ALTER TABLE `pekerjaan`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `perusahaan`
--
ALTER TABLE `perusahaan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin`
--
ALTER TABLE `admin`
  ADD CONSTRAINT `admin_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `lamaran`
--
ALTER TABLE `lamaran`
  ADD CONSTRAINT `lamaran_ibfk_1` FOREIGN KEY (`pekerjaan_id`) REFERENCES `pekerjaan` (`ID`),
  ADD CONSTRAINT `lamaran_ibfk_2` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`);

--
-- Constraints for table `mahasiswa`
--
ALTER TABLE `mahasiswa`
  ADD CONSTRAINT `mahasiswa_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `pekerjaan`
--
ALTER TABLE `pekerjaan`
  ADD CONSTRAINT `pekerjaan_ibfk_1` FOREIGN KEY (`Perusahaan_ID`) REFERENCES `perusahaan` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `perusahaan`
--
ALTER TABLE `perusahaan`
  ADD CONSTRAINT `perusahaan_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
