-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 09, 2025 at 10:10 AM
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
-- Database: `ticketing_gourmet`
--

-- --------------------------------------------------------

--
-- Table structure for table `global_solutions`
--

CREATE TABLE `global_solutions` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `content` text NOT NULL,
  `keywords` varchar(255) DEFAULT NULL,
  `category` varchar(50) DEFAULT NULL,
  `media` text DEFAULT NULL,
  `created_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `global_solutions`
--

INSERT INTO `global_solutions` (`id`, `title`, `description`, `content`, `keywords`, `category`, `media`, `created_by`, `created_at`) VALUES
(1, 'Testing', 'mic test', '123123', '', 'Technical', '[\"uploads\\/solutions\\/67f5f9d57c0bb_Screenshot (1).png\"]', 1, '2025-04-09 04:38:45');

-- --------------------------------------------------------

--
-- Table structure for table `knowledge_base`
--

CREATE TABLE `knowledge_base` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `solution` text NOT NULL,
  `department` varchar(100) NOT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `created_by` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `views` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `knowledge_base`
--

INSERT INTO `knowledge_base` (`id`, `title`, `description`, `solution`, `department`, `file_path`, `created_by`, `created_at`, `views`) VALUES
(1, 'Test', 'mic test', '', 'IT', 'uploads/solutions/1744174707_Screenshot (1).png', 'David', '2025-04-09 04:58:27', 0),
(2, 'testing', '123123123', '', 'Marketing', 'uploads/solutions/1744174796_Screenshot (2).png', 'David', '2025-04-09 04:59:56', 0),
(3, 'Computer is not opening', '1. Check Power\r\nEnsure the power cable is plugged in and the outlet works.\r\n\r\nIf using a power strip, check it\'s turned on.\r\n\r\n2. Inspect Power Supply (Desktop)\r\nMake sure the PSU switch is on.\r\n\r\nTry a paperclip test (for desktop) to check if the PSU works.\r\n\r\n3. Reseat Components (Desktop)\r\nOpen the case and check if RAM or the graphics card is loose. Reseat them.\r\n\r\n4. Hard Reset\r\nFor laptops, remove the battery (if possible) and hold the power button for 15–30 seconds.\r\n\r\nFor desktops, unplug and press the power button for 10-15 seconds.\r\n\r\n5. Check for Lights or Beeps\r\nLook for lights or listen for beeps. These can indicate a hardware issue.\r\n\r\n6. Test with Minimal Components (Desktop)\r\nDisconnect all peripherals and try booting with just the motherboard, CPU, RAM, and PSU connected.\r\n\r\n7. Check Display\r\nEnsure your screen is on and the cable is connected properly.\r\n\r\n8. Listen for Hard Drive Sounds\r\nIf you hear clicking or no sound from the HDD, it may be damaged.\r\n\r\n9. Reset BIOS/UEFI\r\nIf the PC powers on but doesn’t boot, reset BIOS settings by removing the CMOS battery for 10 minutes.\r\n\r\n10. Test with Spare Parts\r\nIf possible, swap out components like RAM or PSU to check for faulty hardware.\r\n\r\n11. Seek Professional Help\r\nIf nothing works, take your PC to a technician for further diagnosis.', '', 'Marketing', '', 'David', '2025-04-09 05:58:27', 0);

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `system_name` varchar(100) NOT NULL,
  `logo_url` varchar(255) NOT NULL,
  `timezone` varchar(50) NOT NULL,
  `ticket_priority` enum('Low','Medium','High') NOT NULL DEFAULT 'Medium',
  `notification_email` varchar(100) NOT NULL,
  `maintenance_mode` tinyint(1) NOT NULL DEFAULT 0,
  `max_ticket_limit` int(11) NOT NULL DEFAULT 5,
  `password_policy` int(11) NOT NULL DEFAULT 8,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `system_name`, `logo_url`, `timezone`, `ticket_priority`, `notification_email`, `maintenance_mode`, `max_ticket_limit`, `password_policy`, `updated_at`) VALUES
(1, '', '', '', 'Medium', '', 0, 5, 8, '2025-04-02 15:31:40');

-- --------------------------------------------------------

--
-- Table structure for table `tickets`
--

CREATE TABLE `tickets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `status` enum('open','pending','in_progress','resolved') NOT NULL DEFAULT 'open',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `first_name` varchar(255) NOT NULL,
  `last_name` varchar(255) NOT NULL,
  `department` varchar(255) NOT NULL,
  `priority` enum('Low','Normal','High','Urgent') NOT NULL DEFAULT 'Normal',
  `deadline` datetime DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `issue_type` varchar(255) DEFAULT NULL,
  `solution` varchar(255) NOT NULL,
  `solution_file_path` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `tickets`
--

INSERT INTO `tickets` (`id`, `user_id`, `subject`, `description`, `status`, `created_at`, `updated_at`, `first_name`, `last_name`, `department`, `priority`, `deadline`, `file_path`, `issue_type`, `solution`, `solution_file_path`) VALUES
(86, 112, '', 'testing', 'resolved', '2025-04-06 05:28:39', '2025-04-07 01:40:29', '', '', '', 'Normal', NULL, NULL, NULL, '', ''),
(87, 112, '', 'testing', 'pending', '2025-04-07 03:21:27', '2025-04-07 07:31:34', '', '', '', 'Urgent', '2025-04-15 00:00:00', '1743996087_Screenshot1.png', NULL, '', ''),
(88, 112, '', 'a', 'pending', '2025-04-08 14:17:08', '2025-04-08 14:17:08', '', '', '', 'Normal', NULL, NULL, NULL, '', '');

-- --------------------------------------------------------

--
-- Table structure for table `ticket_messages`
--

CREATE TABLE `ticket_messages` (
  `id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_read` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ticket_messages`
--

INSERT INTO `ticket_messages` (`id`, `ticket_id`, `user_id`, `message`, `file_path`, `created_at`, `is_read`) VALUES
(32, 87, 1, 'lnhijnlk', NULL, '2025-04-07 03:23:14', 1),
(33, 87, 1, 'test test', NULL, '2025-04-07 07:28:59', 1),
(34, 87, 112, 'test back!', NULL, '2025-04-07 07:29:16', 1),
(35, 87, 112, 'a', NULL, '2025-04-07 07:30:35', 1),
(36, 87, 112, 'a', NULL, '2025-04-07 07:31:34', 1);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `fname` varchar(50) NOT NULL,
  `lname` varchar(50) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','employee') NOT NULL,
  `department` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `fname`, `lname`, `first_name`, `last_name`, `username`, `password`, `role`, `department`) VALUES
(1, 'David', 'Rosanes', '', '', 'David', '$2y$10$0UdqCj/wMuifRueF2d/ubuXPsSakDM8vHedjuoadUkySfipJiguuS', 'admin', 'General'),
(112, '', '', 'angie', 'sama', 'manya', '$2y$10$/iTp77rEkv8hI2XMmnU6fOWVqVcE6AWyt0l0NmiUZZkQYRLmNCMwG', 'employee', 'Marketing'),
(2001, '', '', 'david', 'jonathan', 'djr', '$2y$10$R5g8oSvbmbsn5L.ZiGfP.utjqXvWJuCUxd6asSwht53/filsd6BGy', 'employee', 'IT'),
(4567, '', '', 'ella', 'bagtong', 'ella', '$2y$10$9qDNLL7zvRstaUbToylegu2ascDM4QkK7HF3HyE9sufpefZUSG2Qy', 'employee', 'Sales'),
(123458, '', '', 'Hunzel', 'Posillo', 'Hunzel', '$2y$10$/.FZxufX.254NDmTlCIiTu0QnteMk9itkHEDIG0qKB8FxU758gW4u', 'admin', 'Operations');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `global_solutions`
--
ALTER TABLE `global_solutions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `knowledge_base`
--
ALTER TABLE `knowledge_base`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `ticket_messages`
--
ALTER TABLE `ticket_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ticket_id` (`ticket_id`),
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
-- AUTO_INCREMENT for table `global_solutions`
--
ALTER TABLE `global_solutions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `knowledge_base`
--
ALTER TABLE `knowledge_base`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `tickets`
--
ALTER TABLE `tickets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=90;

--
-- AUTO_INCREMENT for table `ticket_messages`
--
ALTER TABLE `ticket_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=52;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=123459;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `global_solutions`
--
ALTER TABLE `global_solutions`
  ADD CONSTRAINT `global_solutions_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `fk_tickets_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `tickets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `ticket_messages`
--
ALTER TABLE `ticket_messages`
  ADD CONSTRAINT `ticket_messages_ibfk_1` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`),
  ADD CONSTRAINT `ticket_messages_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
