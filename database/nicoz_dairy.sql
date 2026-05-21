CREATE DATABASE IF NOT EXISTS nicoz_dairy;
USE nicoz_dairy;

CREATE TABLE IF NOT EXISTS villages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    location VARCHAR(180) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS farmers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    village_id INT NOT NULL,
    farmer_name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    gender ENUM('Male','Female') NULL,
    address TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_farmers_village FOREIGN KEY (village_id) REFERENCES villages(id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS vehicles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_number VARCHAR(60) NOT NULL UNIQUE,
    driver_name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NULL,
    capacity_litres DECIMAL(10,0) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS companies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) NOT NULL UNIQUE,
    contact_person VARCHAR(150) NULL,
    phone VARCHAR(30) NULL,
    address TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS expense_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    username VARCHAR(80) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('Admin','Manager','Clerk') NOT NULL DEFAULT 'Clerk',
    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS milk_received (
    id INT AUTO_INCREMENT PRIMARY KEY,
    date_received DATE NOT NULL,
    farmer_id INT NOT NULL,
    village_id INT NOT NULL,
    vehicle_id INT NULL,
    litres_received DECIMAL(10,0) NOT NULL,
    price_per_litre DECIMAL(10,0) NOT NULL,
    total_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
    remarks TEXT NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_received_farmer FOREIGN KEY (farmer_id) REFERENCES farmers(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_received_village FOREIGN KEY (village_id) REFERENCES villages(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_received_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_received_user FOREIGN KEY (created_by) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS milk_supplied (
    id INT AUTO_INCREMENT PRIMARY KEY,
    date_supplied DATE NOT NULL,
    company_id INT NOT NULL,
    vehicle_id INT NULL,
    litres_supplied DECIMAL(10,0) NOT NULL,
    price_per_litre DECIMAL(10,0) NOT NULL,
    total_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
    remarks TEXT NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_supplied_company FOREIGN KEY (company_id) REFERENCES companies(id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_supplied_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_supplied_user FOREIGN KEY (created_by) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    expense_date DATE NOT NULL,
    category VARCHAR(80) NOT NULL,
    description TEXT NOT NULL,
    amount DECIMAL(12,0) NOT NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_expenses_user FOREIGN KEY (created_by) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE users ADD COLUMN IF NOT EXISTS status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active' AFTER role;

INSERT INTO users (full_name, username, password, role, status)
VALUES ('System Administrator', 'admin', '$2y$12$LNEHrxJNs/GL8WeAFRKxfO4N/PkTV6pDkLhcE2Osuj3pNcn5O/Ooi', 'Admin', 'Active')
ON DUPLICATE KEY UPDATE username = username;

INSERT INTO villages (name, location)
VALUES ('Central Collection Centre', 'Nicoz Collection Area')
ON DUPLICATE KEY UPDATE name = name;

INSERT INTO expense_categories (name)
VALUES ('Fuel'), ('Salaries'), ('Vehicle Repair'), ('Utilities'), ('Other')
ON DUPLICATE KEY UPDATE name = name;

INSERT INTO app_settings (setting_key, setting_value)
VALUES
('company_name', 'Nicoz Dairy'),
('app_name', 'Nicoz Dairy Management System'),
('tagline', 'Milk Supply System'),
('welcome_message', 'Welcome to Nicoz Dairy Management System'),
('phone', ''),
('email', ''),
('address', ''),
('currency', 'UGX'),
('language', 'en'),
('default_buying_price', ''),
('default_selling_price', '')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

INSERT INTO farmers (village_id, farmer_name)
SELECT v.id, v.name
FROM villages v
WHERE NOT EXISTS (
    SELECT 1
    FROM farmers f
    WHERE f.village_id = v.id
      AND f.farmer_name = v.name
);
