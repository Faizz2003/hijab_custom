-- Create database
CREATE DATABASE IF NOT EXISTS event_order;
USE event_order;

-- Create products table
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(255) UNIQUE NOT NULL,
    name VARCHAR(150) NOT NULL,
    image_path VARCHAR(255) DEFAULT NULL,
    stock INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Create orders table
CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_no VARCHAR(50) UNIQUE NOT NULL,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    email VARCHAR(150) NOT NULL,
    member_id VARCHAR(50) NULL,
    -- Address components collected at checkout
    address VARCHAR(255) NULL,
    postcode VARCHAR(20) NULL,
    state VARCHAR(100) NULL,
    country VARCHAR(100) NULL,
    sku VARCHAR(255) NOT NULL,
    quantity INT DEFAULT 1,
    -- store subtotal before discount, discount amount/percent, and final total
    subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    -- PV tracking for reporting and discount calculation
    pv_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    pv_calculated_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('PENDING','PAID','COLLECTED') DEFAULT 'PENDING',
    paid_method VARCHAR(50) NULL,
    paid_ref_last4 VARCHAR(10) NULL,
    paid_time DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL
);

-- Create crystals table for crystal types with images
CREATE TABLE IF NOT EXISTS crystals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    image_path VARCHAR(255) DEFAULT NULL,
    description TEXT,
    display_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert 7 crystal types
INSERT INTO crystals (name, image_path, description, display_order) VALUES
('Crystal', 'uploads/Crystal.jpg', 'Premium crystal type 1', 1),
('Denim Blue', 'uploads/Denim_Blue.jpg', 'Premium crystal type 2', 2),
('Gold Quartz', 'uploads/Gold_Quartz.jpg', 'Premium crystal type 3', 3),
('Light Peach', 'uploads/Light_Peach.jpg', 'Premium crystal type 4', 4),
('Rose', 'uploads/Rose.jpg', 'Premium crystal type 5', 5),
('Ruby', 'uploads/Ruby.jpg', 'Premium crystal type 6', 6),
('Vintage Rose', 'uploads/Vintage_Rose.jpg', 'Premium crystal type 7', 7);

-- Example products seed (replace image_path values with your uploaded images)
INSERT INTO products (sku, name, image_path, stock) VALUES
('TUDUNG_BLACK', 'Tudung Premium Black', 'uploads/tudung_black.jpg', 50),
('TUDUNG_NAVY', 'Tudung Premium Navy', 'uploads/tudung_navy.jpg', 40),
('TUDUNG_MAROON', 'Tudung Premium Maroon', 'uploads/tudung_maroon.jpg', 30),
('TUDUNG_PINK', 'Tudung Premium Pink', 'uploads/tudung_pink.jpg', 20),
('TUDUNG_PURPLE', 'Tudung Premium Purple', 'uploads/tudung_purple.jpg', 15);

-- Create order_items table to store multiple items per order
CREATE TABLE IF NOT EXISTS order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    sku VARCHAR(255) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    -- package_qty stores which package (60/120/180) was selected for this item when applicable
    package_qty INT DEFAULT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

-- Table to store crystal breakdown per order item
CREATE TABLE IF NOT EXISTS order_item_stones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_item_id INT NOT NULL,
    stone_type VARCHAR(100) NOT NULL,
    qty INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE
);

-- Create indexes for better performance
CREATE INDEX idx_order_no ON orders(order_no);
CREATE INDEX idx_status ON orders(status);
CREATE INDEX idx_phone ON orders(phone);
CREATE INDEX idx_email ON orders(email);
CREATE INDEX idx_member_id ON orders(member_id);
CREATE INDEX idx_created_at ON orders(created_at);
CREATE INDEX idx_order_items_order_id ON order_items(order_id);
CREATE INDEX idx_order_item_stones_order_item_id ON order_item_stones(order_item_id);
