-- Create Database
CREATE DATABASE IF NOT EXISTS `ismail_electronics`;
USE `ismail_electronics`;

-- Products Table
CREATE TABLE `products` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `product_name` VARCHAR(255) NOT NULL,
    `category` VARCHAR(100),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Stock Batches Table (Track different purchase prices)
CREATE TABLE `stock_batches` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `product_id` INT NOT NULL,
    `invoice_rate` DECIMAL(10,2) NOT NULL,
    `retail_rate` DECIMAL(10,2),
    `quantity` INT NOT NULL,
    `remaining_quantity` INT NOT NULL,
    `purchase_date` DATE NOT NULL,
    `invoice_no` VARCHAR(100),
    `supplier_name` VARCHAR(255),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
);

-- Sales Table
CREATE TABLE `sales` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `invoice_no` VARCHAR(50) UNIQUE NOT NULL,
    `customer_name` VARCHAR(255),
    `customer_phone` VARCHAR(20),
    `total_amount` DECIMAL(10,2) NOT NULL,
    `discount` DECIMAL(10,2) DEFAULT 0,
    `net_amount` DECIMAL(10,2) NOT NULL,
    `payment_method` ENUM('cash', 'bank', 'easypaisa', 'jazzcash') DEFAULT 'cash',
    `sale_date` DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Sale Items Table (Track which batch item was sold)
CREATE TABLE `sale_items` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `sale_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `batch_id` INT NOT NULL,
    `quantity` INT NOT NULL,
    `purchase_price` DECIMAL(10,2) NOT NULL,
    `selling_price` DECIMAL(10,2) NOT NULL,
    `discount_percent` DECIMAL(5,2) DEFAULT 0,
    `total_price` DECIMAL(10,2) NOT NULL,
    `profit` DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (`sale_id`) REFERENCES `sales`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`),
    FOREIGN KEY (`batch_id`) REFERENCES `stock_batches`(`id`)
);

-- Expenses Table
CREATE TABLE `expenses` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `expense_category` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `amount` DECIMAL(10,2) NOT NULL,
    `expense_date` DATE NOT NULL,
    `payment_method` VARCHAR(50),
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Cash Flow Table
CREATE TABLE `cash_flow` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `transaction_type` ENUM('income', 'expense') NOT NULL,
    `reference_id` INT,
    `reference_table` VARCHAR(50),
    `amount` DECIMAL(10,2) NOT NULL,
    `payment_method` VARCHAR(50),
    `transaction_date` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `notes` TEXT
);

-- Create Indexes for better performance
CREATE INDEX idx_product_id ON stock_batches(product_id);
CREATE INDEX idx_batch_id ON sale_items(batch_id);
CREATE INDEX idx_sale_date ON sales(sale_date);
CREATE INDEX idx_expense_date ON expenses(expense_date);

-- Run this SQL to add brand and model functionality

-- Create brands table
CREATE TABLE IF NOT EXISTS `brands` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `brand_name` VARCHAR(100) NOT NULL UNIQUE,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Create product_models table
CREATE TABLE IF NOT EXISTS `product_models` (
    `id` INT PRIMARY KEY AUTO_INCREMENT,
    `product_id` INT NOT NULL,
    `brand_id` INT NOT NULL,
    `model_name` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`brand_id`) REFERENCES `brands`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_model` (`product_id`, `brand_id`, `model_name`)
);

-- Add model_id to stock_batches
ALTER TABLE `stock_batches` 
ADD COLUMN `model_id` INT AFTER `product_id`,
ADD FOREIGN KEY (`model_id`) REFERENCES `product_models`(`id`) ON DELETE CASCADE;

-- Add model_id to sale_items (for tracking which model was sold)
ALTER TABLE `sale_items` 
ADD COLUMN `model_id` INT AFTER `product_id`,
ADD FOREIGN KEY (`model_id`) REFERENCES `product_models`(`id`) ON DELETE SET NULL;

-- Insert sample brands
INSERT INTO `brands` (`brand_name`) VALUES
('Haier'),
('Samsung'),
('LG'),
('Dawlance'),
('Kenwood'),
('Panasonic'),
('TCL'),
('Orient');

-- Insert sample models for Refrigerator (product_id = 1)
INSERT INTO `product_models` (`product_id`, `brand_id`, `model_name`) VALUES
(1, 1, 'HRF-578 TSG'),
(1, 1, 'HRF-368 TSG'),
(1, 2, 'RT28K3020S8'),
(1, 3, 'GL-288RPZU'),
(1, 4, 'GR-277L');