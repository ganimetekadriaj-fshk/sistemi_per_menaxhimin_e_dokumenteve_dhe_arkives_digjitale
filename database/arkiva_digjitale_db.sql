-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 09, 2026 at 12:12 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `arkiva_digjitale_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `dokumentet`
--

CREATE TABLE `dokumentet` (
  `id` int(11) NOT NULL,
  `titulli` varchar(180) NOT NULL,
  `numri_protokollit` varchar(50) NOT NULL,
  `kategoria_id` int(11) NOT NULL,
  `owner_id` int(11) NOT NULL,
  `statusi` enum('Aktiv','Ne shqyrtim','I arkivuar') NOT NULL DEFAULT 'Aktiv',
  `versioni` varchar(20) NOT NULL DEFAULT 'v1.0',
  `pershkrimi` text DEFAULT NULL,
  `foto_path` varchar(255) DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `dokumentet`
--

INSERT INTO `dokumentet` (`id`, `titulli`, `numri_protokollit`, `kategoria_id`, `owner_id`, `statusi`, `versioni`, `pershkrimi`, `foto_path`, `file_path`, `created_at`, `updated_at`) VALUES
(1, 'Faturë shërbimi mujor', 'FIN-2026-005', 3, 1, 'I arkivuar', 'v1.0', 'Fatura e sherbimit mujor te perfunduara dhe te paguara.', 'uploads/doc_6b06e385e545a3.69731197.webp', NULL, '2026-11-25 13:32:53', '2026-11-25 13:40:25'),
(2, 'Kontratë Pengu Mbi Kuotat', 'REP-2933-2019', 1, 3, 'Aktiv', 'v1.0', NULL, 'uploads/doc_6b07542e998637.84542704.webp', NULL, '2026-11-25 21:33:34', '2026-11-25 21:33:34'),
(3, 'Rregullore për të Drejtën e Autorit', 'KPM-2012-02', 2, 3, 'Aktiv', 'v1.0', NULL, 'uploads/doc_6b07549ca75c75.26119146.webp', NULL, '2026-11-25 21:35:24', '2026-11-25 21:35:24'),
(4, 'Foto testimi', 'DOK-2026-3309', 1, 3, 'Aktiv', 'v1.0', 'testim per web aplikacionin', 'uploads/doc_20261126_175945_d8690bf0.jpg', NULL, '2026-11-26 16:59:45', '2026-11-26 16:59:45'),
(5, 'JDBC USHTRIME-6', 'DOK-2026-6159', 4, 4, 'Aktiv', 'v1.0', 'Nje ushtrim dokumentimi per detyra.', 'uploads/doc_20261126_180513_f9dbaed2.pdf', NULL, '2026-11-26 17:05:13', '2026-11-26 17:05:13');

-- --------------------------------------------------------

--
-- Table structure for table `kategorite`
--

CREATE TABLE `kategorite` (
  `id` int(11) NOT NULL,
  `emri` varchar(100) NOT NULL,
  `kodi` varchar(20) NOT NULL,
  `pershkrimi` varchar(255) DEFAULT NULL,
  `foto_path` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kategorite`
--

INSERT INTO `kategorite` (`id`, `emri`, `kodi`, `pershkrimi`, `foto_path`) VALUES
(1, 'Kontrata & Marrëveshje', 'KTR', 'Kontrata zyrtare, anekse dhe marrëveshje bashkëpunimi', 'uploads/cat_6b0753592ebd76.82321211.webp'),
(2, 'Vendime & Rregullore', 'VND', 'Akta normative, vendime administrative dhe rregullore', 'uploads/cat_6b0753a56a91e7.10471449.webp'),
(3, 'Fatura & Financa', 'FIN', 'Dokumentacion financiar, raporte buxhetore dhe faturim', NULL),
(4, 'Arkiv Historik', 'ARK', 'Dosje të digjitalizuara me vlerë afatgjatë arkivore', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `kerkesat_kontakt`
--

CREATE TABLE `kerkesat_kontakt` (
  `id` int(11) NOT NULL,
  `emri` varchar(120) NOT NULL,
  `email` varchar(120) NOT NULL,
  `departamenti` varchar(100) DEFAULT NULL,
  `mesazhi` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `te_preferuara_dok`
--

CREATE TABLE `te_preferuara_dok` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `dokument_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `username` varchar(60) NOT NULL,
  `email` varchar(120) NOT NULL,
  `department` varchar(100) DEFAULT 'Arkiv & Administratë',
  `password_hash` varchar(255) NOT NULL,
  `role` enum('user','admin') NOT NULL DEFAULT 'user',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `username`, `email`, `department`, `password_hash`, `role`, `created_at`) VALUES
(1, 'Getuart Kicaj', 'Kicaj', 'getuartkicaj@gmail.com', 'Financa', '$2y$10$XoNRSZjTpdsqBrC1VNRIdeeu3CpfF/ays4NtnxGwphWsA13DvnJ3e', 'user', '2026-11-25 13:00:34'),
(3, 'Ganimete Kadriaj', 'ganimete.kadriaj', 'ganimetekadriaj@arkiva.com', 'Arkiv', '$2y$10$nFk6yn/b5PXZfvckv0BxTus0eS6RimHY5Nkqg4oqhDqF.dSSdOGvC', 'admin', '2026-11-25 13:13:07'),
(4, 'Altin Kadriaj', 'altinkadriaj419', 'altinkadriaj@gmail.com', 'Arkiv', '$2y$10$KVRSC1H15Lu06WJrgQxoPeMLt6B1uX0eNJUHioU088GvY0okYMqee', 'user', '2026-11-26 17:03:42');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `dokumentet`
--
ALTER TABLE `dokumentet`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `numri_protokollit` (`numri_protokollit`),
  ADD KEY `kategoria_id` (`kategoria_id`),
  ADD KEY `owner_id` (`owner_id`);

--
-- Indexes for table `kategorite`
--
ALTER TABLE `kategorite`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `emri` (`emri`),
  ADD UNIQUE KEY `kodi` (`kodi`);

--
-- Indexes for table `kerkesat_kontakt`
--
ALTER TABLE `kerkesat_kontakt`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `te_preferuara_dok`
--
ALTER TABLE `te_preferuara_dok`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_doc` (`user_id`,`dokument_id`),
  ADD KEY `dokument_id` (`dokument_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `dokumentet`
--
ALTER TABLE `dokumentet`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `kategorite`
--
ALTER TABLE `kategorite`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `kerkesat_kontakt`
--
ALTER TABLE `kerkesat_kontakt`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `te_preferuara_dok`
--
ALTER TABLE `te_preferuara_dok`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `dokumentet`
--
ALTER TABLE `dokumentet`
  ADD CONSTRAINT `dokumentet_ibfk_1` FOREIGN KEY (`kategoria_id`) REFERENCES `kategorite` (`id`),
  ADD CONSTRAINT `dokumentet_ibfk_2` FOREIGN KEY (`owner_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `te_preferuara_dok`
--
ALTER TABLE `te_preferuara_dok`
  ADD CONSTRAINT `te_preferuara_dok_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `te_preferuara_dok_ibfk_2` FOREIGN KEY (`dokument_id`) REFERENCES `dokumentet` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
