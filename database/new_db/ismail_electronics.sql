-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jul 15, 2026 at 09:29 AM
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
-- Database: `ismail_electronics`
--

-- --------------------------------------------------------

--
-- Table structure for table `account_balances`
--

CREATE TABLE `account_balances` (
  `id` int(11) NOT NULL,
  `account_type` enum('cash','bank','easypaisa','jazzcash') NOT NULL,
  `balance` decimal(10,2) DEFAULT 0.00,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `account_balances`
--

INSERT INTO `account_balances` (`id`, `account_type`, `balance`, `updated_at`) VALUES
(1, 'cash', 0.00, '2026-05-23 07:15:19'),
(2, 'bank', 0.00, '2026-05-23 07:15:19'),
(3, 'easypaisa', 0.00, '2026-05-23 07:15:19'),
(4, 'jazzcash', 0.00, '2026-05-23 07:15:19');

-- --------------------------------------------------------

--
-- Table structure for table `account_ledger`
--

CREATE TABLE `account_ledger` (
  `id` int(11) NOT NULL,
  `transaction_type` enum('sale','expense','payment_received','payment_made','capital_added','withdrawal') NOT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `reference_table` varchar(50) DEFAULT NULL,
  `account_type` enum('cash','bank','easypaisa','jazzcash') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `balance_after` decimal(10,2) NOT NULL,
  `transaction_date` datetime DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `brands`
--

CREATE TABLE `brands` (
  `id` int(11) NOT NULL,
  `brand_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cash_flow`
--

CREATE TABLE `cash_flow` (
  `id` int(11) NOT NULL,
  `transaction_type` enum('income','expense') NOT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `reference_table` varchar(50) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `transaction_date` datetime DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `name`, `description`, `created_at`) VALUES
(1, 'LED TV', 'LED/LCD Televisions', '2026-05-23 07:20:31'),
(2, 'Refrigerator', 'Refrigerators & Freezers', '2026-05-23 07:20:31'),
(3, 'Air Conditioner', 'ACs & Cooling Systems', '2026-05-23 07:20:31'),
(4, 'Washing Machine', 'Washing Machines & Dryers', '2026-05-23 07:20:31'),
(5, 'Mobile Phones', 'Smartphones & Tablets', '2026-05-23 07:20:31'),
(6, 'Audio System', 'Speakers, Headphones, Soundbars', '2026-05-23 07:20:31'),
(7, 'Deep Freezers', 'INVERTER SERIES, REGULAR', '2026-05-23 07:20:31');

-- --------------------------------------------------------

--
-- Table structure for table `credit_payments`
--

CREATE TABLE `credit_payments` (
  `id` int(11) NOT NULL,
  `credit_sale_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','bank','easypaisa','jazzcash','credit') DEFAULT 'cash',
  `payment_date` datetime DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `credit_sales`
--

CREATE TABLE `credit_sales` (
  `id` int(11) NOT NULL,
  `sale_id` int(11) NOT NULL,
  `customer_name` varchar(255) NOT NULL,
  `customer_phone` varchar(20) DEFAULT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `paid_amount` decimal(10,2) DEFAULT 0.00,
  `due_amount` decimal(10,2) NOT NULL,
  `status` varchar(20) DEFAULT 'pending',
  `total_profit` decimal(10,2) DEFAULT 0.00,
  `payment_status` enum('pending','partial','paid') DEFAULT 'pending',
  `due_date` date DEFAULT NULL,
  `sale_date` datetime DEFAULT current_timestamp(),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `original_profit` decimal(10,2) DEFAULT 0.00,
  `collected_profit` decimal(10,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `opening_balance` decimal(10,2) DEFAULT 0.00,
  `current_balance` decimal(10,2) DEFAULT 0.00,
  `credit_limit` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`id`, `name`, `phone`, `email`, `address`, `opening_balance`, `current_balance`, `credit_limit`, `created_at`) VALUES
(1, 'Walk-in Customer', '', NULL, '', 0.00, 0.00, 0.00, '2026-05-23 07:20:31'),
(2, 'Muhammad Ahmed', '03001234567', NULL, 'Main Faisalabad Road, Dijkot', 0.00, 0.00, 100000.00, '2026-05-23 07:20:31');

-- --------------------------------------------------------

--
-- Table structure for table `expenses`
--

CREATE TABLE `expenses` (
  `id` int(11) NOT NULL,
  `expense_category` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `expense_date` date NOT NULL,
  `payment_method` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `expenses`
--

INSERT INTO `expenses` (`id`, `expense_category`, `description`, `amount`, `expense_date`, `payment_method`, `created_at`) VALUES
(1, 'Electricity Bill', '', 1200.00, '2026-06-22', 'cash', '2026-06-22 12:20:08'),
(2, 'Rent', 'SHOP RENT', 5000.00, '2026-06-30', 'easypaisa', '2026-06-30 06:16:52');

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `product_name` varchar(255) NOT NULL,
  `brand` varchar(100) DEFAULT NULL,
  `model` varchar(100) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `product_name`, `brand`, `model`, `category`, `description`, `created_at`) VALUES
(1, 'Washing Machine (Semi Auto)', '', 'HWS 60-50:Cyan Black', 'Washing Machine', '', '2026-05-23 11:00:30'),
(2, 'Washing Machine (Semi Auto)', '', 'HWS 80-60 (New Spinner)', 'Washing Machine', '', '2026-05-23 11:00:30'),
(3, 'Washing Machine (Semi Auto)', '', 'HWM180-1217 E (New)', 'Washing Machine', '', '2026-05-23 11:00:30'),
(4, 'Washing Machine (Semi Auto)', '', 'HWM 120-35FF:White', 'Washing Machine', '', '2026-05-23 11:00:30'),
(5, 'Washing Machine (Semi Auto)', '', 'HWM 80-1217', 'Washing Machine', '', '2026-05-23 11:00:30'),
(6, 'Washing Machine (Semi Auto)', '', 'HWM130-1217 E', 'Washing Machine', '', '2026-05-23 11:06:57'),
(7, 'Washing Machine (Semi Auto)', '', 'HTW100-196E (New)', 'Washing Machine', '', '2026-05-23 11:14:19'),
(8, 'Washing Machine (Semi Auto)', '', 'HTW100-1217 WB', 'Washing Machine', '', '2026-05-23 11:16:11'),
(9, 'Washing Machine (Fully Auto)', '', 'HWM85-1269S6', 'Washing Machine', '', '2026-05-23 11:17:08'),
(10, 'Washing Machine (Fully Auto)', '', 'HWM90-826E', 'Washing Machine', '', '2026-05-23 11:17:27'),
(11, 'Washing Machine (Fully Auto)', '', 'HWM100-316S6', 'Washing Machine', '', '2026-05-23 11:18:06'),
(12, 'REFRIGERATOR', 'E Star', 'HRF-538 EPR/EPG/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(13, 'REFRIGERATOR-SMART INVERTER', '', 'HRF-458 IPRA/IPGA/IPPA (N', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(14, 'REFRIGERATOR-Inverter Digital', '', 'HRF-316 IAPA+/IARA', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(15, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-316 IFGA/IFRA', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(16, 'REFRIGERATOR- Inverter Fresh', '', 'HRF-538 IFGA/IFRA/IFPA', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(17, 'REFRIGERATOR- Inverter IOT', '', 'HRF-538 TIFG1U1/TIFB1U1 (', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(18, 'REFRIGERATOR- Single Door', '', 'HR-66 B', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(19, 'REFRIGERATOR- T- Door', '', 'HRF-518 WIFFBGU1', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(20, 'REFRIGERATOR -TM No Frost', '', 'HRF-518 IFFB', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(21, 'REFRIGERATOR- SBS', '', 'HRF-622 IBG', 'REFRIGERATOR', '', '2026-05-23 12:07:41'),
(22, 'Solar Hybrid AC', '', 'Solar Hybrid-III(OW)-T3', 'Air Conditioner', '', '2026-05-23 12:07:41'),
(23, 'AC 12000 BTU Series', '', 'HSU-13HFCS/CA/CP013/33/23USDC(W)-SG', 'Air Conditioner', '', '2026-05-23 12:07:41'),
(24, 'AC 18000 BTU Series', '', 'HSU-19HFCS/CA/CP/013/23WDC(W)-SG', 'Air Conditioner', '', '2026-05-23 12:07:41'),
(25, 'DEEP FREEZER - REGULAR SERIES', '', 'HDF-385', 'Other', '', '2026-05-23 12:07:41'),
(26, 'DEEP FREEZER - INVERTER SERIES', '', 'HDF-405 Inverter Grey', 'Other', '', '2026-05-23 12:07:41'),
(27, 'REFRIGERATOR', 'E Star', 'HRF-186 EBS/EBD', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(28, 'REFRIGERATOR', 'E Star', 'HRF-216 EBS/EBD', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(29, 'REFRIGERATOR', 'E Star', 'HRF 216 EPR/EPB/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(30, 'REFRIGERATOR', 'E Star', 'HRF-246 EBS/EBD', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(31, 'REFRIGERATOR', 'E Star', 'HRF 246 EPR/EPB/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(32, 'REFRIGERATOR', 'E Star', 'HRF-276 EBS/EBD', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(33, 'REFRIGERATOR', 'E Star', 'HRF 276 EPR/EPB/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(34, 'REFRIGERATOR', 'E Star', 'HRF-316 EPR/EPB/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(35, 'REFRIGERATOR', 'E Star', 'HRF-346 EPR/EPB/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(36, 'REFRIGERATOR', 'E Star', 'HRF-368 EPR/EPB/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(37, 'REFRIGERATOR', 'E Star', 'HRF-398 EPR/EPB/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(38, 'REFRIGERATOR', 'E Star', 'HRF-438 EPR/EPB/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(39, 'REFRIGERATOR', 'E Star', 'HRF-538 EPR/EPG/EPCG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(40, 'REFRIGERATOR-SMART INVERTER', '', 'HRF-246 IPRA/IPGA/IPPA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(41, 'REFRIGERATOR-SMART INVERTER', '', 'HRF-276 IPRA/IPGA/IPPA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(42, 'REFRIGERATOR-SMART INVERTER', '', 'HRF-316 IPRA/IPGA/IPPA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(43, 'REFRIGERATOR-SMART INVERTER', '', 'HRF-346 IPRA/IPGA/IPPA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(44, 'REFRIGERATOR-SMART INVERTER', '', 'HRF-418 IPRA/IPGA/IPPA (N', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(45, 'REFRIGERATOR-SMART INVERTER', '', 'HRF-458 IPRA/IPGA/IPPA (N', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(46, 'REFRIGERATOR-Inverter Digital', '', 'HRF-316 IDGA/IDRGA (New)', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(47, 'REFRIGERATOR-Inverter Digital', '', 'HRF-346 IDGA/IDRGA (New)', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(48, 'REFRIGERATOR-Inverter Digital', '', 'HRF-418 IDGA/IDRGA (New)', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(49, 'REFRIGERATOR-Inverter Digital', '', 'HRF-458 IDGA/IDRGA (New)', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(50, 'REFRIGERATOR-Inverter Digital', '', 'HRF-316 IAPA+/IARA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(51, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-346 IAPA+/IARA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(52, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-368 IAPA+/IARA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(53, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-398 IAPA+/IARA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(54, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-418 IAPA+/IARA (New)', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(55, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-438 IAPA+/IARA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(56, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-458 IAPA+/IARA (New)', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(57, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-538 IAPA+/IARA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(58, 'REFRIGERATOR-Inverter Anti-Bacterial+', '', 'HRF-316 IFGA/IFRA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(59, 'REFRIGERATOR- Inverter Fresh', '', 'HRF-346 IFGA/IFRA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(60, 'REFRIGERATOR- Inverter Fresh', '', 'HRF-368 IFGA/IFRA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(61, 'REFRIGERATOR- Inverter Fresh', '', 'HRF-398 IFGA/IFRA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(62, 'REFRIGERATOR- Inverter Fresh', '', 'HRF-418 IFGA/IFRA/IFPA (N', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(63, 'REFRIGERATOR- Inverter Fresh', '', 'HRF-438 IFGA/IFRA/IFPA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(64, 'REFRIGERATOR- Inverter Fresh', '', 'HRF-458 IFGA/IFRA/IFPA (N', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(65, 'REFRIGERATOR- Inverter Fresh', '', 'HRF-538 IFGA/IFRA/IFPA', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(66, 'REFRIGERATOR- Inverter IOT', '', 'HRF-418 TIFG1U1/TIFB1U1 (', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(67, 'REFRIGERATOR- Inverter IOT', '', 'HRF-458 TIFG1U1/TIFB1U1 (', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(68, 'REFRIGERATOR- Inverter IOT', '', 'HRF-538 TIFG1U1/TIFB1U1 (', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(69, 'REFRIGERATOR- Single Door', '', 'HR-66 B', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(70, 'REFRIGERATOR- T- Door', '', 'HRF-578 TSG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(71, 'REFRIGERATOR- T- Door', '', 'HRF-578 TBG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(72, 'REFRIGERATOR- T- Door', '', 'HRF-578 TBGU1 (IOT)', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(73, 'REFRIGERATOR- T- Door', '', 'HRF-578 TGGU1 (IOT)', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(74, 'REFRIGERATOR -TM No Frost', '', 'HRF-678 TGG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(75, 'REFRIGERATOR- T- Door', '', 'HRF-488 IFFB', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(76, 'REFRIGERATOR -TM No Frost', '', 'HRF-518 IFFB', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(77, 'REFRIGERATOR- T- Door', '', 'HRF-518 WIFFBGU1', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(78, 'REFRIGERATOR- SBS', '', 'HRF-622 IBS', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(79, 'REFRIGERATOR- SBS', '', 'HRF-622 ICG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(80, 'REFRIGERATOR- SBS', '', 'HRF-622 IBG', 'REFRIGERATOR', '', '2026-05-23 12:25:36'),
(81, 'Solar Hybrid AC', '', 'Solar Hybrid-III(OW)-T3', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(82, 'AC 12000 BTU Series', '', 'HSU-13HFAB/013WUSDC(W)-T3', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(83, 'AC 12000 BTU Series', '', 'HSU-13HFAB/013WUSDC(Grey)-T3', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(84, 'AC 12000 BTU Series', '', 'HSU-13HFCS/CA/CP013/33/23USDC(W)-SG', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(85, 'AC 18000 BTU Series', '', 'HSU-20HFTEX/013WUSDC(OW)-T3', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(86, 'AC 18000 BTU Series', '', 'HSU-19HFAB/013WUSDC(W)-T3', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(87, 'AC 18000 BTU Series', '', 'HSU-19HFAB/013WUSDC(Grey)-T3', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(88, 'AC 18000 BTU Series', '', 'HSU-19HFPAA/013/23/43WUSDC(G,S,B)-SG', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(89, 'AC 18000 BTU Series', '', 'HSU-19HFCS/CA/CP/013/23WDC(W)-SG', 'Air Conditioner', '', '2026-05-23 12:25:36'),
(90, 'DEEP FREEZER - REGULAR SERIES', '', 'HDF-405', 'Other', '', '2026-05-23 12:25:36'),
(91, 'DEEP FREEZER - REGULAR SERIES', '', 'HDF-385', 'Other', '', '2026-05-23 12:25:36'),
(92, 'DEEP FREEZER - INVERTER SERIES', '', 'HDF-285 Inverter', 'Other', '', '2026-05-23 12:25:36'),
(93, 'DEEP FREEZER - INVERTER SERIES', '', 'HDF-405 Inverter', 'Other', '', '2026-05-23 12:25:36'),
(94, 'DEEP FREEZER - INVERTER SERIES', '', 'HDF-320 Inverter', 'Other', '', '2026-05-23 12:25:36'),
(95, 'DEEP FREEZER - INVERTER SERIES', '', 'HDF-535 Inverter (New)', 'Other', '', '2026-05-23 12:25:36'),
(96, 'DEEP FREEZER - INVERTER SERIES', '', 'HDF-405 Inverter Grey', 'Other', '', '2026-05-23 12:25:36'),
(97, 'LED 120 Inches', 'Orient', '2026led', 'LED TV', '', '2026-05-25 08:45:22'),
(98, 'Testing Product', 'Test', 'test123', 'Other', '', '2026-06-22 08:59:41');

-- --------------------------------------------------------

--
-- Table structure for table `product_models`
--

CREATE TABLE `product_models` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `brand_id` int(11) NOT NULL,
  `model_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `product_variants`
--

CREATE TABLE `product_variants` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `brand` varchar(100) NOT NULL,
  `model_number` varchar(100) NOT NULL,
  `specifications` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`specifications`)),
  `selling_price` decimal(10,2) NOT NULL,
  `cost_price` decimal(10,2) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sales`
--

CREATE TABLE `sales` (
  `id` int(11) NOT NULL,
  `invoice_no` varchar(50) NOT NULL,
  `customer_name` varchar(255) DEFAULT NULL,
  `customer_phone` varchar(20) DEFAULT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `discount` decimal(10,2) DEFAULT 0.00,
  `net_amount` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','bank','easypaisa','jazzcash') DEFAULT 'cash',
  `sale_date` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `sales`
--

INSERT INTO `sales` (`id`, `invoice_no`, `customer_name`, `customer_phone`, `total_amount`, `discount`, `net_amount`, `payment_method`, `sale_date`) VALUES
(2, 'INV-20260525-4976', 'Walk-in Customer', '', 48000.00, 0.00, 48000.00, 'cash', '2026-05-25 14:22:18'),
(3, 'INV-20260622-2893', 'ALI', '0300020332', 47800.00, 0.00, 47800.00, 'cash', '2026-06-22 17:17:10'),
(4, 'INV-20260630-1911', 'ALI', '1234556', 47000.00, 0.00, 47000.00, 'cash', '2026-06-30 11:15:32');

-- --------------------------------------------------------

--
-- Table structure for table `sales_returns`
--

CREATE TABLE `sales_returns` (
  `id` int(11) NOT NULL,
  `original_sale_id` int(11) NOT NULL,
  `original_invoice_no` varchar(50) NOT NULL,
  `return_date` datetime DEFAULT current_timestamp(),
  `customer_name` varchar(255) DEFAULT NULL,
  `customer_phone` varchar(20) DEFAULT NULL,
  `total_return_amount` decimal(10,2) NOT NULL,
  `reason` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'approved',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `sales_returns`
--

INSERT INTO `sales_returns` (`id`, `original_sale_id`, `original_invoice_no`, `return_date`, `customer_name`, `customer_phone`, `total_return_amount`, `reason`, `status`, `created_at`) VALUES
(3, 2, 'INV-20260525-4976', '2026-05-25 14:23:22', 'Walk-in Customer', '', 48000.00, 'change', 'approved', '2026-05-25 09:23:22');

-- --------------------------------------------------------

--
-- Table structure for table `sales_return_items`
--

CREATE TABLE `sales_return_items` (
  `id` int(11) NOT NULL,
  `return_id` int(11) NOT NULL,
  `sale_item_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `return_price` decimal(10,2) NOT NULL,
  `total_return` decimal(10,2) NOT NULL,
  `reason` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `sales_return_items`
--

INSERT INTO `sales_return_items` (`id`, `return_id`, `sale_item_id`, `product_id`, `batch_id`, `quantity`, `return_price`, `total_return`, `reason`) VALUES
(3, 3, 2, 83, 1, 1, 48000.00, 48000.00, '44556');

-- --------------------------------------------------------

--
-- Table structure for table `sale_items`
--

CREATE TABLE `sale_items` (
  `id` int(11) NOT NULL,
  `sale_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `batch_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `purchase_price` decimal(10,2) NOT NULL,
  `selling_price` decimal(10,2) NOT NULL,
  `discount_percent` decimal(5,2) DEFAULT 0.00,
  `total_price` decimal(10,2) NOT NULL,
  `profit` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `sale_items`
--

INSERT INTO `sale_items` (`id`, `sale_id`, `product_id`, `batch_id`, `quantity`, `purchase_price`, `selling_price`, `discount_percent`, `total_price`, `profit`) VALUES
(2, 2, 83, 1, 1, 44556.00, 48000.00, 0.00, 48000.00, 3444.00),
(3, 3, 83, 1, 1, 44556.00, 47800.00, 0.00, 47800.00, 3244.00),
(4, 4, 83, 1, 1, 44556.00, 47000.00, 0.00, 47000.00, 2444.00);

-- --------------------------------------------------------

--
-- Table structure for table `stock_batches`
--

CREATE TABLE `stock_batches` (
  `id` int(11) NOT NULL,
  `batch_no` varchar(100) DEFAULT NULL,
  `product_id` int(11) NOT NULL,
  `variant_id` int(11) DEFAULT NULL,
  `model_id` int(11) DEFAULT NULL,
  `invoice_rate` decimal(10,2) NOT NULL,
  `retail_rate` decimal(10,2) DEFAULT NULL,
  `quantity` int(11) NOT NULL,
  `remaining_quantity` int(11) NOT NULL,
  `purchase_date` date NOT NULL,
  `invoice_no` varchar(100) DEFAULT NULL,
  `supplier_name` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

--
-- Dumping data for table `stock_batches`
--

INSERT INTO `stock_batches` (`id`, `batch_no`, `product_id`, `variant_id`, `model_id`, `invoice_rate`, `retail_rate`, `quantity`, `remaining_quantity`, `purchase_date`, `invoice_no`, `supplier_name`, `created_at`) VALUES
(1, NULL, 83, NULL, NULL, 44556.00, 48000.00, 5, 3, '2026-05-23', '23 may', 'PEL LIMITED', '2026-05-23 13:04:16'),
(2, NULL, 83, NULL, NULL, 135900.00, 140000.00, 3, 3, '2026-05-25', '25 May Invoice no 12342', 'Dawlance', '2026-05-25 08:46:59'),
(3, NULL, 84, NULL, NULL, 143000.00, 146000.00, 5, 5, '2026-05-25', '25/05/2026', '', '2026-05-25 09:13:59'),
(4, NULL, 84, NULL, NULL, 145000.00, 148000.00, 2, 2, '2026-05-25', '25/05/2026', '', '2026-05-25 09:14:44'),
(5, NULL, 84, NULL, NULL, 113000.00, 115000.00, 2, 2, '2026-05-26', '26 may', 'ABC', '2026-05-26 12:27:38');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `account_balances`
--
ALTER TABLE `account_balances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `account_type` (`account_type`);

--
-- Indexes for table `account_ledger`
--
ALTER TABLE `account_ledger`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `brands`
--
ALTER TABLE `brands`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `brand_name` (`brand_name`);

--
-- Indexes for table `cash_flow`
--
ALTER TABLE `cash_flow`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `credit_payments`
--
ALTER TABLE `credit_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `credit_sale_id` (`credit_sale_id`);

--
-- Indexes for table `credit_sales`
--
ALTER TABLE `credit_sales`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sale_id` (`sale_id`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `expenses`
--
ALTER TABLE `expenses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_expense_date` (`expense_date`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `product_models`
--
ALTER TABLE `product_models`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_model` (`product_id`,`brand_id`,`model_name`),
  ADD KEY `brand_id` (`brand_id`);

--
-- Indexes for table `product_variants`
--
ALTER TABLE `product_variants`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_no` (`invoice_no`),
  ADD KEY `idx_sale_date` (`sale_date`);

--
-- Indexes for table `sales_returns`
--
ALTER TABLE `sales_returns`
  ADD PRIMARY KEY (`id`),
  ADD KEY `original_sale_id` (`original_sale_id`);

--
-- Indexes for table `sales_return_items`
--
ALTER TABLE `sales_return_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `return_id` (`return_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `batch_id` (`batch_id`);

--
-- Indexes for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sale_id` (`sale_id`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `idx_batch_id` (`batch_id`);

--
-- Indexes for table `stock_batches`
--
ALTER TABLE `stock_batches`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_product_id` (`product_id`),
  ADD KEY `model_id` (`model_id`),
  ADD KEY `variant_id` (`variant_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `account_balances`
--
ALTER TABLE `account_balances`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `account_ledger`
--
ALTER TABLE `account_ledger`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `brands`
--
ALTER TABLE `brands`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `cash_flow`
--
ALTER TABLE `cash_flow`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `credit_payments`
--
ALTER TABLE `credit_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `credit_sales`
--
ALTER TABLE `credit_sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=100;

--
-- AUTO_INCREMENT for table `product_models`
--
ALTER TABLE `product_models`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_variants`
--
ALTER TABLE `product_variants`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sales`
--
ALTER TABLE `sales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `sales_returns`
--
ALTER TABLE `sales_returns`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `sales_return_items`
--
ALTER TABLE `sales_return_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `sale_items`
--
ALTER TABLE `sale_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `stock_batches`
--
ALTER TABLE `stock_batches`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `credit_payments`
--
ALTER TABLE `credit_payments`
  ADD CONSTRAINT `credit_payments_ibfk_1` FOREIGN KEY (`credit_sale_id`) REFERENCES `credit_sales` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `credit_sales`
--
ALTER TABLE `credit_sales`
  ADD CONSTRAINT `credit_sales_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `product_models`
--
ALTER TABLE `product_models`
  ADD CONSTRAINT `product_models_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `product_models_ibfk_2` FOREIGN KEY (`brand_id`) REFERENCES `brands` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `product_variants`
--
ALTER TABLE `product_variants`
  ADD CONSTRAINT `product_variants_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `sales_returns`
--
ALTER TABLE `sales_returns`
  ADD CONSTRAINT `sales_returns_ibfk_1` FOREIGN KEY (`original_sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `sales_return_items`
--
ALTER TABLE `sales_return_items`
  ADD CONSTRAINT `sales_return_items_ibfk_1` FOREIGN KEY (`return_id`) REFERENCES `sales_returns` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `sales_return_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  ADD CONSTRAINT `sales_return_items_ibfk_3` FOREIGN KEY (`batch_id`) REFERENCES `stock_batches` (`id`);

--
-- Constraints for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD CONSTRAINT `sale_items_ibfk_1` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `sale_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  ADD CONSTRAINT `sale_items_ibfk_3` FOREIGN KEY (`batch_id`) REFERENCES `stock_batches` (`id`);

--
-- Constraints for table `stock_batches`
--
ALTER TABLE `stock_batches`
  ADD CONSTRAINT `stock_batches_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `stock_batches_ibfk_2` FOREIGN KEY (`model_id`) REFERENCES `product_models` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `stock_batches_ibfk_3` FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
