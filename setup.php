-- ═══════════════════════════════════════════════════════════
-- ShopNest — Complete Database Setup SQL
-- Run this file in phpMyAdmin → SQL tab
-- ═══════════════════════════════════════════════════════════

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+05:00";

-- ───────────────────────────────────────
-- TABLE: admin
-- ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `admin` (
  `id`         INT(11) NOT NULL AUTO_INCREMENT,
  `username`   VARCHAR(100) NOT NULL,
  `password`   VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default admin: username = admin | password = admin123
INSERT INTO `admin` (`username`, `password`) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- ───────────────────────────────────────
-- TABLE: users
-- ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`         INT(11) NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(150) NOT NULL,
  `email`      VARCHAR(200) NOT NULL,
  `phone`      VARCHAR(20)  NOT NULL,
  `password`   VARCHAR(255) NOT NULL,
  `address`    TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ───────────────────────────────────────
-- TABLE: categories
-- ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `categories` (
  `id`         INT(11) NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(100) NOT NULL,
  `slug`       VARCHAR(100) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default categories
INSERT INTO `categories` (`name`, `slug`) VALUES
('Electronics',  'electronics'),
('Beauty',       'beauty'),
('Fashion',      'fashion'),
('Home & Living','home'),
('Sports',       'sports'),
('Toys & Kids',  'toys'),
('Books',        'books'),
('Food & Health','food');

-- ───────────────────────────────────────
-- TABLE: products
-- ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `products` (
  `id`           INT(11) NOT NULL AUTO_INCREMENT,
  `name`         VARCHAR(255) NOT NULL,
  `description`  TEXT,
  `price`        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `category_id`  INT(11),
  `product_link` TEXT NOT NULL,
  `image`        TEXT,
  `status`       ENUM('active','inactive') DEFAULT 'active',
  `created_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `fk_product_category` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ───────────────────────────────────────
-- TABLE: orders
-- ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `orders` (
  `id`              INT(11) NOT NULL AUTO_INCREMENT,
  `user_id`         INT(11) NOT NULL,
  `product_id`      INT(11),
  `address`         TEXT NOT NULL,
  `phone`           VARCHAR(20) NOT NULL,
  `advance_amount`  DECIMAL(10,2) DEFAULT 250.00,
  `total_amount`    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `txn_id`          VARCHAR(200) DEFAULT NULL,
  `tracking_number` VARCHAR(200) DEFAULT NULL,
  `payment_status`  ENUM('unpaid','verifying','paid','rejected') DEFAULT 'unpaid',
  `status`          ENUM('pending','confirmed','dispatched','delivered','cancelled') DEFAULT 'pending',
  `created_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id`    (`user_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `fk_order_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`(`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_order_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ───────────────────────────────────────
-- TABLE: settings
-- ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `settings` (
  `id`            INT(11) NOT NULL AUTO_INCREMENT,
  `setting_key`   VARCHAR(100) NOT NULL,
  `setting_value` TEXT,
  `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default settings
INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('site_name',     'ShopNest'),
('easypaisa_num', '03001234567'),
('announcement',  'Free delivery on orders above Rs. 2000! Order now.');

SET FOREIGN_KEY_CHECKS = 1;

-- ═══════════════════════════════════════════════════════════
-- SETUP COMPLETE
-- Admin Login: username = admin | password = admin123
-- Admin URL:   yoursite.com/admin.php
-- Store URL:   yoursite.com/index.php
-- ═══════════════════════════════════════════════════════════
