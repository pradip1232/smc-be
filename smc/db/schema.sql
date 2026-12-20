-- SQL schema for schoolbags    _db
CREATE DATABASE IF NOT EXISTS `schoolbags_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `schoolbags_db`;

-- Admins table
CREATE TABLE IF NOT EXISTS `admins` (
    id INT AUTO_INCREMENT PRIMARY KEY,

    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,

    role ENUM('admin', 'super_admin') DEFAULT 'admin',

    is_active BOOLEAN DEFAULT TRUE,

    last_login TIMESTAMP NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT INTO admins
(
    admin_id,
    name,
    email,
    password,
    role,
    is_active
)
VALUES
(
    'SMC-ADM-0001',
    'Super Admin',
    'superadmin@shreemahaveercollections.com',
    'Admin@123',
    'super_admin',
    1
),
(
    'SMC-ADM-0002',
    'Rajesh Sharma',
    'rajesh@shreemahaveercollections.com',
    'Admin@123',
    'admin',
    1
),
(
    'SMC-ADM-0003',
    'Priya Singh',
    'priya@shreemahaveercollections.com',
    'Admin@123',
    'admin',
    1
),
(
    'SMC-ADM-0004',
    'Amit Patel',
    'amit@shreemahaveercollections.com',
    'Admin@123',
    'admin',
    1
),
(
    'SMC-ADM-0005',
    'Neha Verma',
    'neha@shreemahaveercollections.com',
    'Admin@123',
    'admin',
    1
);

-- Users table
-- CREATE TABLE IF NOT EXISTS `users` (
--   `id` INT AUTO_INCREMENT PRIMARY KEY,
--   `name` VARCHAR(150) NOT NULL,
--   `email` VARCHAR(200) NOT NULL UNIQUE,
--   `password` VARCHAR(255) NOT NULL,
--   `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
-- );

-- Sample stored procedure: get user by email
DELIMITER $$
CREATE PROCEDURE `usp_get_user_by_email`(IN in_email VARCHAR(200))
BEGIN
  SELECT id, name, email, created_at FROM users WHERE email = in_email LIMIT 1;
END$$
DELIMITER ;

-- Insert a demo admin (password = demo123)
-- Note: run and then update password using PHP's password_hash value
-- INSERT INTO admins (username, password) VALUES ('admin', '$2y$10$...');




CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id VARCHAR(100) UNIQUE NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);




CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id VARCHAR(100) UNIQUE NOT NULL,
    product_name VARCHAR(255) NOT NULL,
    generic_name VARCHAR(150),
    brand VARCHAR(100),

    category_id INT,

    color VARCHAR(50),
    material VARCHAR(100),
    pattern VARCHAR(100),
    character_name VARCHAR(100),

    gender VARCHAR(50),
    class_type VARCHAR(100),
    backpack_style VARCHAR(100),

    capacity VARCHAR(50),
    net_quantity INT,

    recommended_age VARCHAR(50),
    size VARCHAR(50),

    country_of_origin VARCHAR(100),
    net_weight VARCHAR(50),

    price DECIMAL(10,2) NOT NULL,
    discount_price DECIMAL(10,2),

    stock INT DEFAULT 0,

    description TEXT,

    status ENUM('draft','published') DEFAULT 'draft',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
);



CREATE TABLE product_images (
    id INT AUTO_INCREMENT PRIMARY KEY,

    product_id INT NOT NULL,

    image_url VARCHAR(255) NOT NULL,

    is_main BOOLEAN DEFAULT FALSE,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);



CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,

    user_unique_id VARCHAR(20) UNIQUE NOT NULL,  -- e.g. SMC-0001

   

    first_name VARCHAR(100),
    last_name VARCHAR(100),

    email VARCHAR(150) UNIQUE NOT NULL,
    phone_number VARCHAR(15) UNIQUE NOT NULL,

    city VARCHAR(100),
    state VARCHAR(100),
    country VARCHAR(100),

    landmark_address TEXT,

    password VARCHAR(255) NOT NULL,

    status BOOLEAN DEFAULT TRUE,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);









-- order table 

CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,

    order_id VARCHAR(100) UNIQUE NOT NULL,

    user_id INT NOT NULL,

    total_amount DECIMAL(10,2) NOT NULL,

    payment_method ENUM('COD') DEFAULT 'COD',
    payment_status ENUM('pending','paid') DEFAULT 'pending',

    order_status ENUM('pending','confirmed','shipped','delivered','cancelled') DEFAULT 'pending',

    customer_name VARCHAR(150),
    phone VARCHAR(15),

    shipping_address TEXT,
    city VARCHAR(100),
    state VARCHAR(100),
    country VARCHAR(100),
    pincode VARCHAR(10),

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,

    order_id INT NOT NULL,
    product_id INT NOT NULL,

    quantity INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);







SELECT 
    o.order_id,
    o.customer_name,
    o.total_amount,
    o.order_status,

    p.product_name,
    oi.quantity,
    oi.price

FROM orders o
JOIN order_items oi ON o.id = oi.order_id
JOIN products p ON oi.product_id = p.id

WHERE o.id = 1;