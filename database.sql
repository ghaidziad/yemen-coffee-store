-- للجهاز المحلي (XAMPP): ينشئ القاعدة تلقائياً
CREATE DATABASE IF NOT EXISTS yemen_coffee_store_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE yemen_coffee_store_db;
SET NAMES utf8mb4;
-- تنبيه: إعادة الاستيراد تحذف الجداول السابقة وبياناتها
DROP TABLE IF EXISTS order_items, orders, messages, products, users;
-- المستخدمون: role يحدد مدير أم زبون
CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL,
 phone VARCHAR(20), role ENUM('admin','customer') NOT NULL DEFAULT 'customer') ENGINE=InnoDB CHARSET=utf8mb4;
CREATE TABLE products (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, description TEXT,
 price DECIMAL(10,2) NOT NULL, stock INT NOT NULL DEFAULT 0, image VARCHAR(255)) ENGINE=InnoDB CHARSET=utf8mb4;
CREATE TABLE orders (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, address VARCHAR(255) NOT NULL, phone VARCHAR(20) NOT NULL,
 total DECIMAL(10,2) NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'جديد', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB CHARSET=utf8mb4;
-- نحفظ الاسم والسعر وقت الشراء حتى لا يتغير السجل القديم
CREATE TABLE order_items (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, product_id INT NULL, name VARCHAR(100) NOT NULL, price DECIMAL(10,2) NOT NULL,
 qty INT NOT NULL, FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
 FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL) ENGINE=InnoDB CHARSET=utf8mb4;
-- حساب المدير (كلمة المرور مشفرة)
INSERT INTO users (username,password,role) VALUES ('ghyad','$6$HvqsJ0Qm6PFnage1$c.y3mSnKEL2g3R2imOP71BEUjarqUvMOv.ZZW7rHzcMUFX8OASHm2RIelb0So9hOKErFlobeaUL2u7uyKsLyQ0','admin');
INSERT INTO products (name,description,price,stock,image) VALUES
('بن مطري','قهوة يمنية أصيلة بطعم غني — 1 كجم',25,50,'images/beans.jpg'),
('بن حرازي','من أشهر أنواع البن اليمني عالي الجودة — 1 كجم',22,50,'images/farm.jpg'),
('بن خولاني','نكهة مميزة ورائحة قوية — 1 كجم',20,50,'images/cup.jpg');
-- رسائل واستفسارات الزوار
CREATE TABLE messages (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, phone VARCHAR(20) NOT NULL, body TEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB CHARSET=utf8mb4;
