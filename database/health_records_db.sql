-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 02, 2026 at 06:43 PM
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
-- Database: `health_records_db`
--

CREATE DATABASE IF NOT EXISTS health_records_db;
USE health_records_db;

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `performed_by` varchar(50) NOT NULL,
  `action` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE IF NOT EXISTS `admins` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `username`, `password`, `created_at`) VALUES
(1, 'admin', '$2y$10$TIZsd2qtB.J7uaxya0EcP.q1ueyH3NL0PSO1WYq1vfaeBLObkHRqy', '2026-10-26 13:05:05');

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE IF NOT EXISTS `appointments` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `account_id` int(11) NOT NULL,
  `starts_at` datetime NOT NULL,
  `duration_minutes` smallint(5) UNSIGNED NOT NULL DEFAULT 30,
  `appointment_type` enum('Face-to-face','Follow-up') NOT NULL DEFAULT 'Face-to-face',
  `reason` text NOT NULL,
  `status` enum('Scheduled','Completed','Cancelled') NOT NULL DEFAULT 'Scheduled',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `doctor_availability`
--

CREATE TABLE IF NOT EXISTS `doctor_availability` (
  `doctor_id` int(11) NOT NULL,
  `status` enum('At clinic','Available','Unavailable') NOT NULL DEFAULT 'Unavailable',
  `clinic_location` varchar(150) DEFAULT NULL,
  `weekly_schedule` text DEFAULT NULL,
  `status_message` varchar(255) DEFAULT NULL,
  `unavailable_from` date DEFAULT NULL,
  `unavailable_to` date DEFAULT NULL,
  `unavailable_note` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `lab_requests`
--

CREATE TABLE IF NOT EXISTS `lab_requests` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `consultation` text NOT NULL,
  `tests` text NOT NULL,
  `requested_by` varchar(100) NOT NULL,
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('Requested','Completed','Cancelled') NOT NULL DEFAULT 'Requested'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `medical_certificates`
--

CREATE TABLE IF NOT EXISTS `medical_certificates` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `account_id` int(11) NOT NULL,
  `examination_date` date NOT NULL,
  `purpose` varchar(150) NOT NULL,
  `findings` text NOT NULL,
  `recommendation` text NOT NULL,
  `leave_from` date DEFAULT NULL,
  `leave_to` date DEFAULT NULL,
  `clinician_name` varchar(100) NOT NULL,
  `license_number` varchar(50) DEFAULT NULL,
  `issued_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `patients`
--

CREATE TABLE IF NOT EXISTS `patients` (
  `id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `date_of_birth` date NOT NULL,
  `gender` enum('Male','Female','Other') NOT NULL,
  `contact_number` varchar(20) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `blood_type` varchar(5) DEFAULT NULL,
  `diagnosis` text DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `medications` text DEFAULT NULL,
  `doctor_name` varchar(100) DEFAULT NULL,
  `admission_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `record_status` enum('Valid','Invalid') NOT NULL DEFAULT 'Valid'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `patients`
--

INSERT INTO `patients` (`id`, `full_name`, `date_of_birth`, `gender`, `contact_number`, `address`, `blood_type`, `diagnosis`, `allergies`, `medications`, `doctor_name`, `admission_date`, `notes`, `created_at`, `updated_at`, `record_status`) VALUES
(1, 'Demo Patient 2', '2008-06-18', 'Male', '123456', 'Bakakeng, Baguio City', 'O+', 'flu', 'None', 'multivitamins\nAmoxicillin - 500mg - every 8 hours - for 7 days\nbioflu - 50mg - every 6hrs - for 5 days', 'Dr. Mia Kyla', '2026-12-03', 'Chief Complaint:\ncough and cold', '2026-12-02 15:14:35', '2026-12-02 16:23:45', 'Valid'),
(2, 'demo patient 3', '2016-02-09', 'Female', '56789', 'Monticello Rd, Lower West', 'B+', 'ulcer', 'None', 'yakult - 100ml - every 4 hrs - for 14 days', 'Dr. Mia Kyla', '2026-12-03', 'Chief Complaint:\npersistent stomachache', '2026-12-02 16:25:53', '2026-12-02 16:25:53', 'Valid');

-- --------------------------------------------------------

--
-- Table structure for table `patient_accounts`
--

CREATE TABLE IF NOT EXISTS `patient_accounts` (
  `user_id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `linked_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `patient_accounts`
--

INSERT INTO `patient_accounts` (`user_id`, `patient_id`, `linked_at`) VALUES
(14, 2, '2026-12-02 16:25:53');

-- --------------------------------------------------------

--
-- Table structure for table `patient_doctors`
--

CREATE TABLE IF NOT EXISTS `patient_doctors` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `doctor_user_id` int(11) NOT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `patient_doctors`
--

INSERT INTO `patient_doctors` (`id`, `patient_id`, `doctor_user_id`, `assigned_by`, `assigned_at`) VALUES
(1, 1, 6, 6, '2026-12-02 15:14:35'),
(2, 2, 6, 6, '2026-12-02 16:25:53');

-- --------------------------------------------------------

--
-- Table structure for table `patient_history`
--

CREATE TABLE IF NOT EXISTS `patient_history` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `snapshot` longtext NOT NULL,
  `changed_by` varchar(50) NOT NULL,
  `changed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `patient_history`
--

INSERT INTO `patient_history` (`id`, `patient_id`, `snapshot`, `changed_by`, `changed_at`) VALUES
(1, 1, '{\"event\":\"prescription_update\",\"diagnosis\":\"Overfatigue\",\"allergies\":\"None\",\"medications\":\"multivitamins\\nimmune booster\",\"removed_medications\":[\"vitamin c\"],\"removed_at\":\"2026-12-02 16:50:09\"}', 'Dr. Mia Kyla', '2026-12-02 15:50:09'),
(2, 1, '{\"event\":\"new_visit\",\"visit_date\":\"2026-12-02\",\"chief_complaint\":\"wheezing, shortness of breath\",\"diagnosis\":\"acute bronchitis\",\"medications\":\"Amoxicillin - 500mg - every 8 hours - for 7 days\",\"notes\":\"follow-up checkup after 7 days\"}', 'Dr. Mia Kyla', '2026-12-02 15:59:09'),
(3, 1, '{\"event\":\"new_visit\",\"visit_date\":\"2026-12-03\",\"chief_complaint\":\"headache\",\"diagnosis\":\"Migraine\",\"medications\":\"Paracetamol - 100mg - before headache starts - when needed\",\"notes\":\"\"}', 'Dr. Mia Kyla', '2026-12-02 16:15:20'),
(4, 1, '{\"event\":\"prescription_update\",\"diagnosis\":\"Migraine\",\"allergies\":\"None\",\"medications\":\"multivitamins\\nimmune booster\\nAmoxicillin - 500mg - every 8 hours - for 7 days\",\"removed_medications\":[\"Paracetamol - 100mg - before headache starts - when needed\"],\"removed_at\":\"2026-12-03 00:20:15\"}', 'Dr. Mia Kyla', '2026-12-02 16:20:15'),
(5, 1, '{\"event\":\"prescription_update\",\"diagnosis\":\"Migraine\",\"allergies\":\"None\",\"medications\":\"multivitamins\\nAmoxicillin - 500mg - every 8 hours - for 7 days\",\"removed_medications\":[\"immune booster\"],\"removed_at\":\"2026-12-03 00:23:08\"}', 'Dr. Mia Kyla', '2026-12-02 16:23:08'),
(6, 1, '{\"event\":\"new_visit\",\"visit_date\":\"2026-12-03\",\"chief_complaint\":\"cough and cold\",\"diagnosis\":\"flu\",\"medications\":\"bioflu - 50mg - every 6hrs - for 5 days\",\"notes\":\"\"}', 'Dr. Mia Kyla', '2026-12-02 16:23:45');

-- --------------------------------------------------------

--
-- Table structure for table `patient_visits`
--

CREATE TABLE IF NOT EXISTS `patient_visits` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `doctor_user_id` int(11) NOT NULL,
  `doctor_name` varchar(100) NOT NULL,
  `visit_date` date NOT NULL,
  `chief_complaint` text NOT NULL,
  `diagnosis` varchar(255) NOT NULL,
  `clinical_notes` text DEFAULT NULL,
  `medications_prescribed` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `patient_visits`
--

INSERT INTO `patient_visits` (`id`, `patient_id`, `doctor_user_id`, `doctor_name`, `visit_date`, `chief_complaint`, `diagnosis`, `clinical_notes`, `medications_prescribed`, `created_at`) VALUES
(1, 1, 6, 'Dr. Mia Kyla', '2026-12-02', 'wheezing, shortness of breath', 'acute bronchitis', 'follow-up checkup after 7 days', 'Amoxicillin - 500mg - every 8 hours - for 7 days', '2026-12-02 15:59:09'),
(2, 1, 6, 'Dr. Mia Kyla', '2026-12-03', 'headache', 'Migraine', '', 'multivitamins\nAmoxicillin - 500mg - every 8 hours - for 7 days', '2026-12-02 16:15:20'),
(3, 1, 6, 'Dr. Mia Kyla', '2026-12-03', 'cough and cold', 'flu', '', 'bioflu - 50mg - every 6hrs - for 5 days', '2026-12-02 16:23:45');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE IF NOT EXISTS `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('User','Admin','Doctor') NOT NULL DEFAULT 'User',
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `reset_token` varchar(255) DEFAULT NULL,
  `reset_expires_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `email`, `username`, `password`, `role`, `status`, `created_at`, `updated_at`, `reset_token`, `reset_expires_at`) VALUES
(1, 'Sample User', 'user@example.com', 'user', '$2y$10$fffibGCBhp3cyAlO0UM3IeuQZWzdgG.HadZi77A.j/dDtIhxyuNYi', 'Admin', 'Active', '2026-10-26 13:05:05', '2026-10-28 15:02:09', NULL, NULL),
(6, 'Mia Kyla', 'miaky@ub.com', 'miaky', '$2y$10$wPenYRicgITh7LA0q2RoyO0FKrmKiUG/7JuDSxKvhTBNDHVgImdJS', 'Doctor', 'Active', '2026-10-28 15:29:58', '2026-12-02 14:56:05', NULL, NULL),
(7, 'Kimberly De Leon', 'kim@gmail.com', 'Kimberly', '$2y$10$kHCXtMZ3yKcQiPTP9tJi8u0zHA.WputHwNYRgVlwcSW8pFGLkl8mW', 'User', 'Active', '2026-10-28 15:55:36', '2026-10-28 15:55:36', NULL, NULL),
(8, 'Rieci Estimada', 'rieci@gmail.com', 'Rieci', '$2y$10$.HkgLj8i4nJWJSu/UAoClOScUYOFgasy57YwI2ncre3t5dGMXQWEO', 'User', 'Active', '2026-10-28 15:56:50', '2026-10-28 15:56:50', NULL, NULL),
(9, 'Barbie Doll', 'barbie@barbie.com', 'Barbie', '$2y$10$sQ5d7u7f.C8lSsKTwsa9ze1hVewOHNDpTJ4U28Q7BTKXs8PbKUIpS', 'User', 'Active', '2026-10-28 15:59:09', '2026-10-28 15:59:09', NULL, NULL),
(12, 'demo_patient', 'demopatient@gmail.com', 'demo_patient', '$2y$10$Wa7wxTr0QSpws8n2jiAY1.o3UwZiDl/tHcA7CtvwT7H93ZHk88tdq', 'User', 'Active', '2026-12-02 11:42:44', '2026-12-02 11:42:44', NULL, NULL),
(13, 'Demo Doctor', 'demodoc@gmail.com', 'demo_doctor', '$2y$10$uBj7wHUZ3/DHkfGyzkXZkOh6pHOFLyhjhVYPhw.tJKTBhhUqT2wpS', 'Doctor', 'Active', '2026-12-02 13:55:42', '2026-12-02 13:55:42', NULL, NULL),
(14, 'demo patient 3', 'demopatient320160209@carestash.local', 'demopatient320160209', '$2y$10$VyeEdZG7OwbDRabwWLoGD.8B.720jXQCaOcY1B8Rrgv3U8dFAhdU6', 'User', 'Active', '2026-12-02 16:25:53', '2026-12-02 16:25:53', NULL, NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_appointments_account_start` (`account_id`,`starts_at`),
  ADD KEY `idx_appointments_patient_start` (`patient_id`,`starts_at`);

--
-- Indexes for table `doctor_availability`
--
ALTER TABLE `doctor_availability`
  ADD PRIMARY KEY (`doctor_id`);

--
-- Indexes for table `lab_requests`
--
ALTER TABLE `lab_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_lab_requests_patient_requested` (`patient_id`,`requested_at`);

--
-- Indexes for table `medical_certificates`
--
ALTER TABLE `medical_certificates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_certificates_patient_issued` (`patient_id`,`issued_at`),
  ADD KEY `idx_certificates_account_issued` (`account_id`,`issued_at`);

--
-- Indexes for table `patients`
--
ALTER TABLE `patients`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `patient_accounts`
--
ALTER TABLE `patient_accounts`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `patient_id` (`patient_id`);

--
-- Indexes for table `patient_doctors`
--
ALTER TABLE `patient_doctors`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_patient_doctor` (`patient_id`,`doctor_user_id`),
  ADD KEY `idx_pd_doctor` (`doctor_user_id`),
  ADD KEY `idx_pd_patient` (`patient_id`);

--
-- Indexes for table `patient_history`
--
ALTER TABLE `patient_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_patient_history_patient_changed` (`patient_id`,`changed_at`);

--
-- Indexes for table `patient_visits`
--
ALTER TABLE `patient_visits`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pv_patient_date` (`patient_id`,`visit_date`),
  ADD KEY `idx_pv_doctor` (`doctor_user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `lab_requests`
--
ALTER TABLE `lab_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `medical_certificates`
--
ALTER TABLE `medical_certificates`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `patients`
--
ALTER TABLE `patients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `patient_doctors`
--
ALTER TABLE `patient_doctors`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `patient_history`
--
ALTER TABLE `patient_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `patient_visits`
--
ALTER TABLE `patient_visits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `fk_appointments_account` FOREIGN KEY (`account_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_appointments_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `doctor_availability`
--
ALTER TABLE `doctor_availability`
  ADD CONSTRAINT `fk_doctor_availability_user` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `lab_requests`
--
ALTER TABLE `lab_requests`
  ADD CONSTRAINT `fk_lab_requests_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `medical_certificates`
--
ALTER TABLE `medical_certificates`
  ADD CONSTRAINT `fk_certificates_account` FOREIGN KEY (`account_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_certificates_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `patient_accounts`
--
ALTER TABLE `patient_accounts`
  ADD CONSTRAINT `fk_patient_accounts_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_patient_accounts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `patient_doctors`
--
ALTER TABLE `patient_doctors`
  ADD CONSTRAINT `fk_pd_doctor` FOREIGN KEY (`doctor_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pd_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `patient_history`
--
ALTER TABLE `patient_history`
  ADD CONSTRAINT `fk_patient_history_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `patient_visits`
--
ALTER TABLE `patient_visits`
  ADD CONSTRAINT `fk_pv_doctor` FOREIGN KEY (`doctor_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_pv_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
