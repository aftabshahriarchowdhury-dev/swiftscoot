DROP DATABASE IF EXISTS swiftscoot;
CREATE DATABASE swiftscoot;
USE swiftscoot;

-- 1. USERS
CREATE TABLE USERS (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('customer', 'agent', 'admin') NOT NULL DEFAULT 'customer',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. SCOOTER_MODELS
CREATE TABLE SCOOTER_MODELS (
    model_id INT AUTO_INCREMENT PRIMARY KEY,
    brand VARCHAR(50) NOT NULL,
    model_name VARCHAR(50) NOT NULL,
    fuel_type ENUM('Electric', 'Petrol') NOT NULL,
    top_speed_kmh INT NOT NULL CHECK (top_speed_kmh > 0),
    base_hourly_rate DECIMAL(10,2) NOT NULL CHECK (base_hourly_rate > 0)
);

-- 3. SCOOTERS
CREATE TABLE SCOOTERS (
    scooter_id INT AUTO_INCREMENT PRIMARY KEY,
    model_id INT NOT NULL,
    plate_no VARCHAR(25) NOT NULL UNIQUE,
    status ENUM('available', 'rented', 'maintenance') NOT NULL DEFAULT 'available',
    FOREIGN KEY (model_id) REFERENCES SCOOTER_MODELS(model_id) ON UPDATE CASCADE
);

-- 4. RENTAL_PACKAGES
CREATE TABLE RENTAL_PACKAGES (
    package_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    duration_hours INT NOT NULL CHECK (duration_hours > 0),
    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00 CHECK (discount_percent BETWEEN 0 AND 100)
);

-- 5. PROMO_CODES
CREATE TABLE PROMO_CODES (
    promo_id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    discount_type ENUM('percent', 'flat') NOT NULL,
    discount_value DECIMAL(10,2) NOT NULL CHECK (discount_value > 0),
    min_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    valid_from DATE NOT NULL,
    valid_to DATE NOT NULL,
    usage_limit INT NOT NULL DEFAULT 100,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
);

-- 6. CANCELLATION_POLICIES
CREATE TABLE CANCELLATION_POLICIES (
    policy_id INT AUTO_INCREMENT PRIMARY KEY,
    min_hours_before INT NOT NULL CHECK (min_hours_before >= 0),
    refund_percent DECIMAL(5,2) NOT NULL CHECK (refund_percent BETWEEN 0 AND 100)
);

-- 7. RESERVATIONS
CREATE TABLE RESERVATIONS (
    reservation_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    scooter_id INT NOT NULL,
    package_id INT NOT NULL,
    promo_id INT NULL,
    quantity INT NOT NULL DEFAULT 1 CHECK (quantity >= 1),
    start_time DATETIME NOT NULL,
    d_time DATETIME NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'confirmed',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES USERS(user_id),
    FOREIGN KEY (scooter_id) REFERENCES SCOOTERS(scooter_id),
    FOREIGN KEY (package_id) REFERENCES RENTAL_PACKAGES(package_id),
    FOREIGN KEY (promo_id) REFERENCES PROMO_CODES(promo_id)
);

-- 8. CANCELLATIONS
CREATE TABLE CANCELLATIONS (
    reservation_id INT PRIMARY KEY,
    policy_id INT NOT NULL,
    cancelled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reason VARCHAR(255),
    refund_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    FOREIGN KEY (reservation_id) REFERENCES RESERVATIONS(reservation_id),
    FOREIGN KEY (policy_id) REFERENCES CANCELLATION_POLICIES(policy_id)
);

-- 9. TRANSACTIONS
CREATE TABLE TRANSACTIONS (
    txn_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    reservation_id INT NOT NULL,
    type ENUM('payment', 'refund') NOT NULL,
    amount DECIMAL(10,2) NOT NULL CHECK (amount >= 0),
    method ENUM('bKash', 'Nagad', 'Card', 'Cash') NOT NULL,
    status ENUM('paid', 'pending', 'refunded') NOT NULL DEFAULT 'paid',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES USERS(user_id),
    FOREIGN KEY (reservation_id) REFERENCES RESERVATIONS(reservation_id)
);

-- 10. NOTIFICATIONS
CREATE TABLE NOTIFICATIONS (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    reservation_id INT NULL,
    type VARCHAR(50) NOT NULL,
    message VARCHAR(255) NOT NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES USERS(user_id),
    FOREIGN KEY (reservation_id) REFERENCES RESERVATIONS(reservation_id)
);

-- 11. MAINTENANCE_LOGS
CREATE TABLE MAINTENANCE_LOGS (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    scooter_id INT NOT NULL,
    admin_id INT NOT NULL,
    issue VARCHAR(255) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    FOREIGN KEY (scooter_id) REFERENCES SCOOTERS(scooter_id),
    FOREIGN KEY (admin_id) REFERENCES USERS(user_id)
);

-- 12. EMERGENCY_REPORTS
CREATE TABLE EMERGENCY_REPORTS (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    scooter_id INT NOT NULL,
    type ENUM('Breakdown', 'Accident', 'Battery Dead', 'Flat Tire', 'Other') NOT NULL,
    description TEXT NOT NULL,
    latitude DECIMAL(10,7) NULL,
    longitude DECIMAL(10,7) NULL,
    status ENUM('open', 'in_progress', 'resolved') NOT NULL DEFAULT 'open',
    handled_by INT NULL,
    reported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES USERS(user_id),
    FOREIGN KEY (scooter_id) REFERENCES SCOOTERS(scooter_id),
    FOREIGN KEY (handled_by) REFERENCES USERS(user_id)
);

-- ==========================================
-- SAMPLE DATA (DHAKA USERS, SCOOTERS & OPERATIONS)
-- ==========================================

INSERT INTO USERS (name, email, phone, password_hash, role, is_active) VALUES
('Aftab Shahriar', 'admin@swiftscoot.bd', '01711000001', 'admin123', 'admin', TRUE),
('Nusrat Jahan', 'nusrat.dhanmondi@gmail.com', '01812000002', 'pass123', 'customer', TRUE),
('Tanvir Ahmed', 'tanvir.uttara@gmail.com', '01913000003', 'pass123', 'customer', TRUE),
('Rafiul Islam', 'rafiul.agent@swiftscoot.bd', '01614000004', 'agent123', 'agent', TRUE),
('Sajib Hossain', 'sajib.rider@swiftscoot.bd', '01515000005', 'agent123', 'agent', TRUE);

INSERT INTO SCOOTER_MODELS (brand, model_name, fuel_type, top_speed_kmh, base_hourly_rate) VALUES
('Akij', 'Duronto E-Scooter', 'Electric', 55, 120.00),
('Walton', 'Takjon Fusion', 'Electric', 60, 140.00),
('Honda', 'Dio 110', 'Petrol', 83, 180.00),
('TVS', 'Ntorq 125', 'Petrol', 95, 220.00),
('NIU', 'NQi Sport', 'Electric', 70, 160.00);

INSERT INTO SCOOTERS (model_id, plate_no, status) VALUES
(1, 'DHAKA-METRO-HA-11-2041', 'available'),
(1, 'DHAKA-METRO-HA-11-2042', 'rented'),
(2, 'DHAKA-METRO-HA-12-3085', 'available'),
(3, 'DHAKA-METRO-HA-14-5510', 'available'),
(3, 'DHAKA-METRO-HA-14-5519', 'maintenance'),
(4, 'DHAKA-METRO-HA-15-8821', 'available'),
(5, 'DHAKA-METRO-HA-13-4409', 'rented'),
(5, 'DHAKA-METRO-HA-13-4412', 'available');

-- Realistic Dhaka package discounts (keeps 24h near ~1.5k and 30d near ~8k without price caps)
INSERT INTO RENTAL_PACKAGES (name, duration_hours, discount_percent) VALUES
('Hourly Express', 1, 0.00),
('Daily Commuter (24h)', 24, 65.00),
('Weekly Delivery Pro (7d)', 168, 80.00),
('Monthly Fleet Pass (30d)', 720, 93.00);

INSERT INTO PROMO_CODES (code, discount_type, discount_value, min_amount, valid_from, valid_to, usage_limit, is_active) VALUES
('DHAKA20', 'percent', 20.00, 300.00, '2026-01-01', '2027-12-31', 500, TRUE),
('BRACU100', 'flat', 100.00, 500.00, '2026-01-01', '2027-12-31', 200, TRUE),
('DELIVERY50', 'flat', 50.00, 250.00, '2026-01-01', '2027-12-31', 300, TRUE);

INSERT INTO CANCELLATION_POLICIES (min_hours_before, refund_percent) VALUES
(24, 100.00),
(6, 50.00),
(0, 0.00);

-- Seeded reservations aligned with updated package discounts:
-- #1: 3x Akij (120/hr * 1h * 3) = 360.00, no promo -> 360.00
-- #2: 1x Akij (120/hr * 168h * 0.20) = 4032.00, DHAKA20 (20% off) -> 3225.60
-- #3: 2x NIU (160/hr * 24h * 2 * 0.35) = 2688.00, DELIVERY50 (50 flat) -> 2638.00
-- #4: 1x Honda (180/hr * 24h * 0.35) = 1512.00, BRACU100 (100 flat) -> 1412.00
INSERT INTO RESERVATIONS (customer_id, scooter_id, package_id, promo_id, quantity, start_time, d_time, subtotal, total_amount, status) VALUES
(2, 1, 1, NULL, 3, '2026-12-10 09:00:00', '2026-12-10 12:00:00', 360.00, 360.00, 'completed'),
(4, 2, 3, 1, 1, '2026-12-14 08:00:00', '2026-12-21 08:00:00', 4032.00, 3225.60, 'confirmed'),
(5, 7, 2, 3, 2, '2026-12-15 07:00:00', '2026-12-17 07:00:00', 2688.00, 2638.00, 'confirmed'),
(3, 4, 2, 2, 1, '2026-12-12 10:00:00', '2026-12-13 10:00:00', 1512.00, 1412.00, 'cancelled');

INSERT INTO CANCELLATIONS (reservation_id, policy_id, reason, refund_amount) VALUES
(4, 1, 'Plan changed due to heavy rain in Uttara', 1412.00);

INSERT INTO TRANSACTIONS (user_id, reservation_id, type, amount, method, status) VALUES
(2, 1, 'payment', 360.00, 'bKash', 'paid'),
(4, 2, 'payment', 3225.60, 'Nagad', 'paid'),
(5, 3, 'payment', 2638.00, 'bKash', 'paid'),
(3, 4, 'payment', 1412.00, 'Card', 'refunded'),
(3, 4, 'refund', 1412.00, 'Card', 'refunded');

INSERT INTO NOTIFICATIONS (user_id, reservation_id, type, message, is_read) VALUES
(2, 1, 'Trip Completed', 'Thank you for riding Duronto E-Scooter from Dhanmondi to Gulshan.', TRUE),
(4, 2, 'Booking Confirmed', 'Your Weekly Delivery Pro booking #2 is active until Dec 21.', FALSE),
(5, 3, 'Booking Confirmed', 'Your Daily Commuter booking #3 is active. Ride safely in Dhaka traffic!', FALSE),
(3, 4, 'Refund Processed', 'Your booking #4 was cancelled and 1412.00 BDT has been refunded.', FALSE);

INSERT INTO MAINTENANCE_LOGS (scooter_id, admin_id, issue, start_date, end_date, cost) VALUES
(5, 1, 'Front disc brake pad replacement and engine oil service at Tejgaon workshop', '2026-12-14', NULL, 1850.00);

INSERT INTO EMERGENCY_REPORTS (user_id, scooter_id, type, description, latitude, longitude, status, handled_by) VALUES
(4, 2, 'Flat Tire', 'Rear tire punctured near Asad Gate, Mohammadpur while on delivery.', 23.7603000, 90.3725000, 'open', NULL);