-- ============================================================
-- BrewHaus Coffee Shop -- Complete Database Schema
-- Fixed Version: All foreign key constraints corrected
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `brewhaus`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `brewhaus`;

-- ============================================================
-- TABLE: users
-- ============================================================
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
    `id`              INT AUTO_INCREMENT PRIMARY KEY,
    `name`            VARCHAR(100)  NOT NULL,
    `email`           VARCHAR(150)  NOT NULL,
    `password`        VARCHAR(255)  NOT NULL,
    `role`            ENUM('customer','cashier','owner') NOT NULL DEFAULT 'customer',
    `email_verified`  TINYINT(1)    NOT NULL DEFAULT 0,
    `otp_code`        VARCHAR(10)   DEFAULT NULL,
    `otp_expires_at`  DATETIME      DEFAULT NULL,
    `avatar`          VARCHAR(255)  DEFAULT NULL,
    `is_active`       TINYINT(1)    NOT NULL DEFAULT 1,
    `last_login`      DATETIME      DEFAULT NULL,
    `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: products
-- ============================================================
DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
    `id`              INT AUTO_INCREMENT PRIMARY KEY,
    `name`            VARCHAR(150)  NOT NULL,
    `category`        ENUM('Coffee','Non-Coffee','Iced-Coffee','Milk-Tea') NOT NULL,
    `description`     TEXT,
    `price`           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `image`           VARCHAR(255)  DEFAULT NULL,
    `is_best_seller`  TINYINT(1)    NOT NULL DEFAULT 0,
    `is_customizable` TINYINT(1)    NOT NULL DEFAULT 1,
    `stock`           INT           NOT NULL DEFAULT 0,
    `is_active`       TINYINT(1)    NOT NULL DEFAULT 1,
    `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: product_customizations
-- ============================================================
DROP TABLE IF EXISTS `product_customizations`;
CREATE TABLE `product_customizations` (
    `id`                  INT AUTO_INCREMENT PRIMARY KEY,
    `product_id`          INT          NOT NULL,
    `customization_type`  VARCHAR(50)  NOT NULL DEFAULT 'sugar_level',
    `options`             JSON,
    CONSTRAINT `fk_pc_product`
        FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: cart
-- ============================================================
DROP TABLE IF EXISTS `cart`;
CREATE TABLE `cart` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`     INT          NOT NULL,
    `product_id`  INT          NOT NULL,
    `quantity`    INT          NOT NULL DEFAULT 1,
    `sugar_level` VARCHAR(20)  DEFAULT NULL,
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cart_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_cart_product`
        FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: favorites
-- ============================================================
DROP TABLE IF EXISTS `favorites`;
CREATE TABLE `favorites` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`     INT      NOT NULL,
    `product_id`  INT      NOT NULL,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_fav` (`user_id`, `product_id`),
    CONSTRAINT `fk_fav_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_fav_product`
        FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: orders
-- ============================================================
DROP TABLE IF EXISTS `orders`;
CREATE TABLE `orders` (
    `id`                INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`           INT            NOT NULL,
    `total_amount`      DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    `payment_method`    ENUM('gcash','paymaya','cash','bank_transfer','other') NOT NULL DEFAULT 'gcash',
    `payment_status`    ENUM('pending','receipt_uploaded','verified','rejected') NOT NULL DEFAULT 'pending',
    `payment_reference` VARCHAR(255)   DEFAULT NULL,
    `receipt_image`     VARCHAR(255)   DEFAULT NULL,
    `receipt_note`      VARCHAR(500)   DEFAULT NULL,
    `order_status`      ENUM('waiting','preparing','in_transit','delivered','rejected') NOT NULL DEFAULT 'waiting',
    `rejection_reason`  TEXT           DEFAULT NULL,
    `proof_image`       VARCHAR(255)   DEFAULT NULL,
    `notes`             TEXT           DEFAULT NULL,
    `created_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_orders_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: order_items
-- FIX: product_id is NULL-able so ON DELETE SET NULL works.
--      product_name snapshots the name at time of order so
--      order history is preserved even if a product is deleted.
-- ============================================================
DROP TABLE IF EXISTS `order_items`;
CREATE TABLE `order_items` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `order_id`     INT           NOT NULL,
    `product_id`   INT           DEFAULT NULL,
    `product_name` VARCHAR(150)  NOT NULL DEFAULT '',
    `quantity`     INT           NOT NULL DEFAULT 1,
    `sugar_level`  VARCHAR(20)   DEFAULT NULL,
    `price`        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT `fk_oi_order`
        FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_oi_product`
        FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: notifications
-- ============================================================
DROP TABLE IF EXISTS `notifications`;
CREATE TABLE `notifications` (
    `id`         INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`    INT          NOT NULL,
    `title`      VARCHAR(200) NOT NULL,
    `message`    TEXT         NOT NULL,
    `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
    `order_id`   INT          DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_notif_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: reviews
-- ============================================================
DROP TABLE IF EXISTS `reviews`;
CREATE TABLE `reviews` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`      INT          NOT NULL,
    `display_name` VARCHAR(100) NOT NULL,
    `rating`       TINYINT(1)   NOT NULL DEFAULT 5,
    `comment`      TEXT         NOT NULL,
    `status`       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_review_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: carousel_images
-- ============================================================
DROP TABLE IF EXISTS `carousel_images`;
CREATE TABLE `carousel_images` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `image_path`  VARCHAR(255) NOT NULL,
    `caption`     VARCHAR(255) DEFAULT NULL,
    `uploaded_by` INT          NOT NULL,
    `sort_order`  INT          NOT NULL DEFAULT 0,
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_carousel_user`
        FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- TABLE: store_settings
-- FIX: TEXT columns cannot have DEFAULT '' in MySQL 5.x
--      Changed google_maps_embed to TEXT NULL (no default)
-- ============================================================
DROP TABLE IF EXISTS `store_settings`;
CREATE TABLE `store_settings` (
    `id`                INT          NOT NULL DEFAULT 1,
    `store_name`        VARCHAR(150) NOT NULL DEFAULT 'BrewHaus',
    `owner_name`        VARCHAR(100) NOT NULL DEFAULT 'The Owner',
    `address`           VARCHAR(255) NOT NULL DEFAULT '',
    `phone`             VARCHAR(50)  NOT NULL DEFAULT '',
    `email`             VARCHAR(150) NOT NULL DEFAULT '',
    `google_maps_embed` TEXT                  DEFAULT NULL,
    `facebook_url`      VARCHAR(255) NOT NULL DEFAULT '',
    `instagram_url`     VARCHAR(255) NOT NULL DEFAULT '',
    `twitter_url`       VARCHAR(255) NOT NULL DEFAULT '',
    `logo`              VARCHAR(255)          DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


SET FOREIGN_KEY_CHECKS = 1;


-- ============================================================
-- SEED DATA
-- ============================================================

INSERT INTO `store_settings`
    (`id`, `store_name`, `owner_name`, `address`, `phone`, `email`)
VALUES
    (1, 'BrewHaus', 'Juan dela Cruz', 'Davao City, Philippines', '+63 912 345 6789', 'hello@brewhaus.ph')
ON DUPLICATE KEY UPDATE `id` = `id`;


-- ============================================================
-- Default accounts  |  Password = Admin@1234
-- Hash = password_hash('Admin@1234', PASSWORD_BCRYPT, ['cost'=>10])
-- ============================================================
INSERT INTO `users` (`name`, `email`, `password`, `role`, `email_verified`) VALUES
('Store Owner',  'owner@brewhaus.ph',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'owner',   1),
('Main Cashier', 'cashier@brewhaus.ph', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'cashier', 1)
ON DUPLICATE KEY UPDATE `id` = `id`;


-- ============================================================
-- Sample Products - Coffee
-- ============================================================
INSERT INTO `products` (`name`, `category`, `description`, `price`, `is_best_seller`, `is_customizable`, `stock`) VALUES
('Espresso',          'Coffee', 'Rich, bold single shot of pure espresso with a smooth crema finish.',         85.00,  0, 1, 50),
('Americano',         'Coffee', 'Espresso diluted with hot water for a clean, sharp coffee experience.',       95.00,  1, 1, 50),
('Cappuccino',        'Coffee', 'Perfectly balanced espresso, steamed milk, and velvety foam in every sip.',  120.00, 1, 1, 50),
('Caffe Latte',       'Coffee', 'Smooth espresso with generous steamed milk and a light foam layer.',         130.00, 0, 1, 50),
('Caramel Macchiato', 'Coffee', 'Espresso marked with vanilla syrup, milk, and drizzled with caramel.',      145.00, 1, 1, 50);

-- Sample Products - Non-Coffee
INSERT INTO `products` (`name`, `category`, `description`, `price`, `is_best_seller`, `is_customizable`, `stock`) VALUES
('Hot Chocolate', 'Non-Coffee', 'Rich and creamy Belgian chocolate blended with steamed milk.',         110.00, 0, 1, 40),
('Matcha Latte',  'Non-Coffee', 'Premium Japanese matcha whisked with silky steamed milk.',             135.00, 1, 1, 40),
('Chai Latte',    'Non-Coffee', 'Aromatic spiced tea blend with warm steamed milk and cinnamon dust.',  125.00, 0, 1, 40);

-- Sample Products - Iced Coffee
INSERT INTO `products` (`name`, `category`, `description`, `price`, `is_best_seller`, `is_customizable`, `stock`) VALUES
('Iced Americano', 'Iced-Coffee', 'Bold espresso shots poured over ice for a crisp, refreshing kick.',         105.00, 1, 1, 60),
('Iced Latte',     'Iced-Coffee', 'Smooth espresso and cold milk over ice — simple, elegant, perfect.',        125.00, 1, 1, 60),
('Iced Mocha',     'Iced-Coffee', 'Espresso, chocolate sauce, and cold milk swirled over crushed ice.',        140.00, 0, 1, 60),
('Cold Brew',      'Iced-Coffee', '20-hour steeped coffee, served chilled for a naturally smooth taste.',      150.00, 1, 1, 60);

-- Sample Products - Milk Tea
INSERT INTO `products` (`name`, `category`, `description`, `price`, `is_best_seller`, `is_customizable`, `stock`) VALUES
('Classic Milk Tea',     'Milk-Tea', 'Traditional black tea with creamy milk and chewy tapioca pearls.',            99.00,  0, 1, 80),
('Taro Milk Tea',        'Milk-Tea', 'Earthy purple taro blended with milk tea and soft boba pearls.',             115.00, 1, 1, 80),
('Brown Sugar Milk Tea', 'Milk-Tea', 'Rich brown sugar syrup swirled into fresh milk over tiger pearls.',         125.00, 1, 1, 80),
('Matcha Milk Tea',      'Milk-Tea', 'Premium matcha meets creamy milk tea with silky smooth texture.',            120.00, 0, 1, 80),
('Wintermelon',          'Milk-Tea', 'Delicately sweet wintermelon tea with a refreshing, floral finish.',         105.00, 0, 1, 80);


-- Sugar level customizations for all customizable products
INSERT INTO `product_customizations` (`product_id`, `customization_type`, `options`)
SELECT `id`, 'sugar_level', '["0%","25%","50%","75%","100%"]'
FROM `products` WHERE `is_customizable` = 1;


-- Sample approved reviews
INSERT INTO `reviews` (`user_id`, `display_name`, `rating`, `comment`, `status`) VALUES
(1, 'Maria Santos', 5, 'Best coffee shop in Davao! The Caramel Macchiato is absolutely divine. Will definitely come back!', 'approved'),
(1, 'Carlo Reyes',  4, 'Love the Brown Sugar Milk Tea here. The ambiance is great and staff is very friendly.',             'approved'),
(1, 'Ana Lim',      5, 'The Cold Brew is perfection. Rich, smooth, and never bitter. My daily go-to!',                     'approved');
