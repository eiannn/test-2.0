-- Create database
CREATE DATABASE IF NOT EXISTS pinball_finder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pinball_finder;

-- Users table
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('user', 'admin') DEFAULT 'user',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    login_attempts INT DEFAULT 0
);

-- Login attempts tracking
CREATE TABLE login_attempts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL,
    attempts INT DEFAULT 1,
    last_attempt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    INDEX idx_username (username),
    INDEX idx_last_attempt (last_attempt)
);

-- User sessions table
CREATE TABLE user_sessions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    session_id VARCHAR(128) NOT NULL,
    login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ip_address VARCHAR(45),
    user_agent TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_session_id (session_id),
    INDEX idx_user_id (user_id)
);

-- Security logs table
CREATE TABLE security_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NULL,
    event_type VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event_type (event_type),
    INDEX idx_created_at (created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Pinball locations table
CREATE TABLE locations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    lat DECIMAL(10, 8) NOT NULL,
    lng DECIMAL(11, 8) NOT NULL,
    address TEXT NOT NULL,
    hours VARCHAR(255),
    phone VARCHAR(20),
    website VARCHAR(255),
    is_active BOOLEAN DEFAULT TRUE,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_location (lat, lng)
);

-- Machines table
CREATE TABLE machines (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    year INT,
    manufacturer VARCHAR(100),
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_name (name)
);

-- Location machines junction table
CREATE TABLE location_machines (
    id INT PRIMARY KEY AUTO_INCREMENT,
    location_id INT NOT NULL,
    machine_id INT NOT NULL,
    condition ENUM('excellent', 'good', 'fair', 'poor') DEFAULT 'good',
    is_working BOOLEAN DEFAULT TRUE,
    notes TEXT,
    added_by INT,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE,
    FOREIGN KEY (machine_id) REFERENCES machines(id) ON DELETE CASCADE,
    FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL,
    UNIQUE KEY unique_location_machine (location_id, machine_id)
);

-- User favorites table
CREATE TABLE user_favorites (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    location_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_favorite (user_id, location_id)
);

-- Insert sample admin user (password: admin123)
INSERT INTO users (username, email, password_hash, role) VALUES 
('admin', 'admin@pinballfinder.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- Insert sample locations
INSERT INTO locations (name, lat, lng, address, hours, phone, website) VALUES 
('Barcade Manhattan', 40.7211, -73.9573, '148 West 24th St, New York, NY 10011', 'Mon-Fri: 4pm-12am, Sat-Sun: 12pm-2am', '(212) 582-4575', 'www.barcade.com'),
('Modern Pinball NYC', 40.7589, -73.9851, '362 8th Ave, New York, NY 10001', 'Daily: 11am-11pm', '(212) 904-1543', 'www.modernpinballnyc.com'),
('Four Quarters East London', 51.5238, -0.0765, '187 Rivington St, London EC2A 3EY, UK', 'Mon-Sat: 10am-10pm, Sun: 12pm-8pm', '+44 20 7729 4782', 'www.fourquarters.bar'),
('Pinball Republic Tokyo', 35.6895, 139.6917, '1 Chome-16-5 Kabukicho, Shinjuku City, Tokyo 160-0021, Japan', 'Tue-Sun: 12pm-10pm', '+81 3-6457-5843', 'www.pinballrepublic.jp');

-- Insert sample machines
INSERT INTO machines (name, year, manufacturer) VALUES 
('The Addams Family', 1992, 'Bally'),
('Medieval Madness', 1997, 'Williams'),
('Attack from Mars', 1995, 'Bally'),
('Star Wars', 2017, 'Stern'),
('The Avengers', 2012, 'Stern'),
('Iron Maiden: Legacy of the Beast', 2018, 'Stern'),
('Deadpool', 2018, 'Stern');

-- Insert location machines
INSERT INTO location_machines (location_id, machine_id) VALUES 
(1, 1), (1, 2), (1, 3),
(2, 4), (2, 5),
(3, 1), (3, 3),
(4, 6), (4, 7);

-- Create indexes for performance
CREATE INDEX idx_locations_active ON locations(is_active);
CREATE INDEX idx_machines_year ON machines(year);
CREATE INDEX idx_user_favorites_user ON user_favorites(user_id);
CREATE INDEX idx_security_logs_user ON security_logs(user_id);