-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 23, 2026 at 11:07 PM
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
-- Database: `school_lost_found_portal`
--

-- --------------------------------------------------------

--
-- Table structure for table `auth_otps`
--

CREATE TABLE `auth_otps` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `user_id` int(11) NOT NULL,
  `otp_hash` varchar(255) NOT NULL,
  `purpose` varchar(30) NOT NULL DEFAULT 'login',
  `attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `auth_otps`
--

INSERT INTO `auth_otps` (`id`, `user_id`, `otp_hash`, `purpose`, `attempts`, `expires_at`, `used_at`, `created_at`) VALUES
(6, 29, '$2y$10$tnWXvJkF2.UEw3Q7gLxLWuk/M1vt4dAjqytqycNdusXsHxsvo8aKC', 'activation', 0, '2026-11-23 22:28:28', '2026-11-23 21:23:53', '2026-11-23 21:23:28'),
(7, 29, '$2y$10$o6NU.q42LEZzVs68fBtp1ugQd5GTWd6yW23Sul23W78YXstPOxBiG', 'password_reset', 1, '2026-11-23 22:49:08', '2026-11-23 21:45:00', '2026-11-23 21:44:08');

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `category_name`, `description`, `created_at`) VALUES
(1, 'Phone', 'Mobile phones', '2026-11-07 18:24:10'),
(2, 'Laptop', 'Laptop computers', '2026-11-07 18:24:10'),
(3, 'Wallet', 'Wallets', '2026-11-07 18:24:10'),
(4, 'Keys', 'House and vehicle keys', '2026-11-07 18:24:10'),
(5, 'Bag', 'School bags', '2026-11-07 18:24:10'),
(6, 'Books', 'Books and notebooks', '2026-11-07 18:24:10'),
(7, 'ID Card', 'Student or staff IDs', '2026-11-07 18:24:10'),
(8, 'Electronics', 'Electronic devices', '2026-11-07 18:24:10'),
(9, 'Clothing', 'Clothing and accessories', '2026-11-07 18:24:10'),
(10, 'Others', 'Miscellaneous items', '2026-11-07 18:24:10');

-- --------------------------------------------------------

--
-- Table structure for table `claims`
--

CREATE TABLE `claims` (
  `id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `claimant_id` int(11) NOT NULL,
  `claim_message` text NOT NULL,
  `owner_response` enum('Pending','Approved','Rejected') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `items`
--

CREATE TABLE `items` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `description` text NOT NULL,
  `item_type` enum('Lost','Found') NOT NULL,
  `color` varchar(50) DEFAULT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `location` varchar(150) NOT NULL,
  `date_lost_found` date NOT NULL,
  `image` varchar(255) DEFAULT 'default-item.png',
  `status` enum('Open','Claimed','Returned') DEFAULT 'Open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(11) NOT NULL,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `student_staff_id` varchar(30) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','student','staff','user') NOT NULL DEFAULT 'student',
  `profile_picture` varchar(255) DEFAULT 'default.png',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `account_status` enum('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `student_staff_id`, `email`, `phone`, `password`, `role`, `profile_picture`, `created_at`, `updated_at`, `must_change_password`, `account_status`) VALUES
(8, 'Abraham Mensah', 'Admin2026', 'abrahamadmin2026@gmail.com', '0501051181', '$2y$10$pkux9U4ZqnPdrKdmNgX3XeKg8MiRMUVtST9dafqBedFmEdxZbxdAO', 'admin', 'default_profile.jpg', '2026-11-21 16:23:34', '2026-11-21 16:23:34', 0, 'active'),
(9, 'Kwame Mensah', '5000000001', 'student01@example.com', '0000000000', '$2y$10$Z.jTP0fFtPvsSrjjfZFkNeTrbTxd0U7XMGtiD/XAwJu7213av8uL6', 'student', 'default.png', '2026-11-21 17:43:35', '2026-11-21 17:45:25', 0, 'active'),
(10, 'Ama Serwaa Boateng', '5000000002', 'student02@example.com', '0000000000', '$2y$10$lnt.wcLn08f3zJNQ6kEuN.z.ergppZJhpkdz1mfHvbnp4AcLUJpqq', 'student', 'default.png', '2026-11-21 17:43:35', '2026-11-21 17:43:35', 1, 'active'),
(11, 'Kofi Asare', '5000000003', 'student03@example.com', '0000000000', '$2y$10$aYnpRKnRMKQ1uk8VuxTbNeY2rPUx6XmibfDnujHENbKDq4icS7Lh2', 'student', 'default.png', '2026-11-21 17:43:35', '2026-11-21 17:43:35', 1, 'active'),
(12, 'Abena Osei', '5000000004', 'student04@example.com', '0000000000', '$2y$10$Vcml/RhSPxmyiAmHNbx6JOf7aJh3uLWRAUebx0XA9syShwZK9BYLu', 'student', 'default.png', '2026-11-21 17:43:35', '2026-11-21 17:43:35', 1, 'active'),
(13, 'Yaw Opoku', '5000000005', 'student05@example.com', '0000000000', '$2y$10$toPMAzzQg8OAc4Ktnv.SyeTXMWnvsOJnQTdRkFBDrW2ThKSFWOQSu', 'student', 'default.png', '2026-11-21 17:43:36', '2026-11-21 17:43:36', 1, 'active'),
(14, 'Akosua Nyarko', '5000000006', 'student06@example.com', '0000000000', '$2y$10$sQ2acgD79g0b6ySOU8bXw.aTeIjnPkJFAqvUXSX8fS8MvlxfoxqlG', 'student', 'default.png', '2026-11-21 17:43:36', '2026-11-21 17:43:36', 1, 'active'),
(15, 'Kojo Appiah', '5000000007', 'student07@example.com', '0000000000', '$2y$10$1XQeoNG1i1x8OiXxcGWn9ezYqLgyJEc90jqaB4Kkkkj/NX.tBSFlG', 'student', 'default.png', '2026-11-21 17:43:36', '2026-11-21 17:43:36', 1, 'active'),
(16, 'Esi Agyeman', '5000000008', 'student08@example.com', '0000000000', '$2y$10$cBRlm5UqAFaknBxQcwLK2.jVzgg5ZVx7JcYtm4OZzCfZr6D3KfgLa', 'student', 'default.png', '2026-11-21 17:43:36', '2026-11-21 17:43:36', 1, 'active'),
(17, 'Nana Ama Kwarteng', '5000000009', 'student09@example.com', '0000000000', '$2y$10$4XZMAsKikV0xMyCbFTQipu0IcudNsDFvrhmEY1r7BMWzxTBVtRItu', 'student', 'default.png', '2026-11-21 17:43:36', '2026-11-21 17:43:36', 1, 'active'),
(18, 'Kwabena Owusu', '5000000010', 'student10@example.com', '0000000000', '$2y$10$1KMhfY9Zx7FUyUDBkTUlRe8wotIe.1ZldcNfX/ddbN4KkdZn.osYG', 'student', 'default.png', '2026-11-21 17:43:36', '2026-11-21 17:43:36', 1, 'active'),
(24, 'Dr. Kofi Antwi', 'STF0001', 'staff01@example.com', '0000000000', '$2y$10$us66aoFTfg1ynic.RTVGke/P3cIlJvSi6trS8CD5werL9fQdVOhEK', 'staff', 'default.png', '2026-11-22 17:32:06', '2026-11-22 17:32:06', 1, 'active'),
(25, 'Mrs. Akua Frimpong', 'STF0002', 'staff02@example.com', '0000000000', '$2y$10$QpDbTNgVTe99AiZSUgn4Ce/CZARwsKMMxRSRSEStrDNAG3WMIC9CK', 'staff', 'default.png', '2026-11-22 17:32:06', '2026-11-22 17:32:06', 1, 'active'),
(26, 'Mr. Daniel Tetteh', 'STF0003', 'staff03@example.com', '0000000000', '$2y$10$Gvai9QU/PJkCtZzCy5bGY.yTAs9e40hm8qbwYoJkBJMWkfpdgijjm', 'staff', 'default.png', '2026-11-22 17:32:07', '2026-11-22 17:32:07', 1, 'active'),
(27, 'Ms. Adwoa Sarpong', 'STF0004', 'staff04@example.com', '0000000000', '$2y$10$mbG7DTCu5R9p28zrthVN6.RNFA5Bm9C4b/gFJLxI0/agB05rHavpe', 'staff', 'default.png', '2026-11-22 17:32:07', '2026-11-22 17:32:07', 1, 'active'),
(28, 'Mr. Kwesi Baah', 'STF0005', 'staff05@example.com', '0000000000', '$2y$10$yS1IZpk.3Uyc1gMbcQ44MuyDQsN4VyQkQGBKG34t2qBsHF09SHdV6', 'staff', 'default.png', '2026-11-22 17:32:07', '2026-11-22 17:32:07', 1, 'active'),
(29, 'Abdul Tawaab', '5240101245', 'abdultawaab93@gmail.com', '0531691093', '$2y$10$2hxd.ddOPlN4ON7dXJIQ7evsTQLX0hwl7EAJiZ1R9ZSoUeFJpv752', 'student', 'default.png', '2026-11-23 21:08:57', '2026-11-23 21:45:28', 0, 'active');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `auth_otps`
--
ALTER TABLE `auth_otps`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_expiry` (`expires_at`),
  ADD KEY `idx_user_created` (`user_id`,`created_at`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `category_name` (`category_name`);

--
-- Indexes for table `claims`
--
ALTER TABLE `claims`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_claim_user` (`claimant_id`),
  ADD KEY `idx_claims_item` (`item_id`);

--
-- Indexes for table `items`
--
ALTER TABLE `items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_items_type` (`item_type`),
  ADD KEY `idx_items_status` (`status`),
  ADD KEY `idx_items_location` (`location`),
  ADD KEY `idx_items_category` (`category_id`),
  ADD KEY `idx_items_user` (`user_id`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_message_item` (`item_id`),
  ADD KEY `idx_messages_sender` (`sender_id`),
  ADD KEY `idx_messages_receiver` (`receiver_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `student_staff_id` (`student_staff_id`),
  ADD KEY `idx_users_role` (`role`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `auth_otps`
--
ALTER TABLE `auth_otps`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `claims`
--
ALTER TABLE `claims`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `items`
--
ALTER TABLE `items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `claims`
--
ALTER TABLE `claims`
  ADD CONSTRAINT `fk_claim_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_claim_user` FOREIGN KEY (`claimant_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `items`
--
ALTER TABLE `items`
  ADD CONSTRAINT `fk_items_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  ADD CONSTRAINT `fk_items_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `fk_message_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_receiver` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
